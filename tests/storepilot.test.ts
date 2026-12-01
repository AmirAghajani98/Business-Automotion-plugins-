import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import type { CatalogProduct, CatalogScanState } from '../src/types/storepilot';
import {
  DEFAULT_ACTION_CENTER_SETTINGS,
  bulkTransitionIssues,
  computeStoreHealthScore,
  createInitialActionCenterState,
  filterAndSortIssues,
  resolveIssueByDedupeKey,
  transitionIssueStatus,
  upsertIssue,
} from '../src/utils/actionCenterEngine';
import {
  DEFAULT_CATALOG_CHECKER_SETTINGS,
  INITIAL_CATALOG_PRODUCTS,
  buildDuplicateSkuMap,
  checkSingleProductAndSync,
  computeCatalogHealthScore,
  createInitialScanState,
  evaluateCatalogProduct,
  executeCatalogScanBatch,
} from '../src/utils/catalogCheckerEngine';

let passed = 0;
let failed = 0;

function test(name: string, fn: () => void) {
  try {
    fn();
    passed++;
    console.log(`  [PASS] ${name}`);
  } catch (err) {
    failed++;
    console.error(`  [FAIL] ${name}`);
    console.error(err);
  }
}

function makeHealthyProduct(overrides: Partial<CatalogProduct> = {}): CatalogProduct {
  return {
    id: 5001,
    name: 'کفش چرم طبیعی دست‌دوز مردانه',
    type: 'simple',
    status: 'publish',
    sku: 'OK-5001',
    hasImage: true,
    imageBroken: false,
    galleryCount: 3,
    description: 'توضیحات کامل و دقیق محصول برای خریداران فروشگاه.',
    shortDescription: 'خلاصه کوتاه محصول.',
    regularPrice: 1200000,
    salePrice: 990000,
    manageStock: true,
    stockQuantity: 10,
    stockStatus: 'instock',
    categories: ['کفش مردانه'],
    variations: [],
    attributes: [{ name: 'جنس', options: ['چرم'] }],
    updatedAt: '2026-11-30T10:00:00Z',
    ...overrides,
  };
}

function collectPhpFiles(dir: string, acc: string[] = []): string[] {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) collectPhpFiles(full, acc);
    else if (entry.isFile() && entry.name.endsWith('.php')) acc.push(full);
  }
  return acc;
}

console.log('\n=== A. StorePilot Action Center Tests (10) ===');

test('1. Create valid issue with initial audit history', () => {
  const s0 = createInitialActionCenterState();
  const res = upsertIssue(s0, {
    source: 'catalog_checker',
    type: 'missing_price',
    title: 'محصول قیمت ندارد',
    description: 'هیچ قیمتی برای محصول ثبت نشده است.',
    severity: 'critical',
    objectType: 'product',
    objectId: 101,
    dedupeKey: 'catalog_checker:missing_price:product:101',
  });
  assert.equal(res.ok, true);
  assert.equal(res.action, 'created');
  assert.equal(res.state.issues.length, 1);
  assert.equal(res.issue?.status, 'open');
  assert.equal(res.issue?.history.length, 1);
  assert.equal(res.issue?.history[0].action, 'created');
});

test('2. Reject invalid event payloads (missing fields, invalid severity)', () => {
  const s0 = createInitialActionCenterState();
  const bad1 = upsertIssue(s0, {
    source: 'catalog_checker',
    type: 'missing_price',
    title: '',
    description: 'desc',
    severity: 'critical',
    objectType: 'product',
    objectId: 101,
    dedupeKey: 'k1',
  });
  assert.equal(bad1.ok, false);

  const bad2 = upsertIssue(s0, {
    source: 'catalog_checker',
    type: 'missing_price',
    title: 'Valid',
    description: 'desc',
    severity: 'urgent' as never,
    objectType: 'product',
    objectId: 101,
    dedupeKey: 'k2',
  });
  assert.equal(bad2.ok, false);
  assert.equal(bad2.state.issues.length, 0);
});

test('3. Reject invalid object IDs (0, negative, float, NaN)', () => {
  const s0 = createInitialActionCenterState();
  for (const badId of [0, -10, 3.14, Number.NaN]) {
    const res = upsertIssue(s0, {
      source: 'catalog_checker',
      type: 'missing_price',
      title: 'Title',
      description: 'Desc',
      severity: 'warning',
      objectType: 'product',
      objectId: badId,
      dedupeKey: `k:${badId}`,
    });
    assert.equal(res.ok, false);
  }
});

test('4. Reject unauthorized event sources', () => {
  const s0 = createInitialActionCenterState();
  const res = upsertIssue(s0, {
    source: 'untrusted_plugin_xyz',
    type: 'fake_alert',
    title: 'Fake',
    description: 'Injected',
    severity: 'critical',
    objectType: 'product',
    objectId: 55,
    dedupeKey: 'fake:55',
  });
  assert.equal(res.ok, false);
  assert.equal(res.state.issues.length, 0);
});

test('5. Deduplicate repeated events with same dedupeKey & update lastSeen', () => {
  const t1 = '2026-11-29T08:00:00Z';
  const t2 = '2026-11-30T09:30:00Z';
  const r1 = upsertIssue(
    createInitialActionCenterState(),
    {
      source: 'catalog_checker',
      type: 'missing_image',
      title: 'بدون تصویر',
      description: 'توضیح ۱',
      severity: 'warning',
      objectType: 'product',
      objectId: 202,
      dedupeKey: 'catalog_checker:missing_image:product:202',
    },
    { now: t1 }
  );
  const r2 = upsertIssue(
    r1.state,
    {
      source: 'catalog_checker',
      type: 'missing_image',
      title: 'بدون تصویر',
      description: 'توضیح ۲',
      severity: 'warning',
      objectType: 'product',
      objectId: 202,
      dedupeKey: 'catalog_checker:missing_image:product:202',
    },
    { now: t2 }
  );
  assert.equal(r2.ok, true);
  assert.equal(r2.action, 'updated');
  assert.equal(r2.state.issues.length, 1);
  assert.equal(r2.issue?.firstSeen, t1);
  assert.equal(r2.issue?.lastSeen, t2);
});

test('6. Reopen resolved issue when same issue recurs & log reopening', () => {
  const r1 = upsertIssue(createInitialActionCenterState(), {
    source: 'catalog_checker',
    type: 'missing_price',
    title: 'بدون قیمت',
    description: 'قیمت خالی است',
    severity: 'critical',
    objectType: 'product',
    objectId: 303,
    dedupeKey: 'catalog_checker:missing_price:product:303',
  });
  const rResolved = transitionIssueStatus(r1.state, r1.issue!.id, 'resolved');
  assert.equal(rResolved.issue?.status, 'resolved');

  const rRecur = upsertIssue(rResolved.state, {
    source: 'catalog_checker',
    type: 'missing_price',
    title: 'بدون قیمت',
    description: 'قیمت دوباره خالی شد',
    severity: 'critical',
    objectType: 'product',
    objectId: 303,
    dedupeKey: 'catalog_checker:missing_price:product:303',
  });
  assert.equal(rRecur.action, 'reopened');
  assert.equal(rRecur.issue?.status, 'open');
  assert.equal(rRecur.issue?.history.length, 3);
  assert.equal(rRecur.issue?.history[2].action, 'reopened');
});

test('7. Respect dismissed status when recurring event arrives', () => {
  const r1 = upsertIssue(createInitialActionCenterState(), {
    source: 'catalog_checker',
    type: 'default_category_only',
    title: 'دسته پیش‌فرض',
    description: 'فقط در دسته پیش‌فرض است',
    severity: 'info',
    objectType: 'product',
    objectId: 404,
    dedupeKey: 'catalog_checker:default_category_only:product:404',
  });
  const rDismissed = transitionIssueStatus(r1.state, r1.issue!.id, 'dismissed');
  const rRecur = upsertIssue(rDismissed.state, {
    source: 'catalog_checker',
    type: 'default_category_only',
    title: 'دسته پیش‌فرض',
    description: 'فقط در دسته پیش‌فرض است',
    severity: 'info',
    objectType: 'product',
    objectId: 404,
    dedupeKey: 'catalog_checker:default_category_only:product:404',
  });
  assert.equal(rRecur.action, 'kept_dismissed');
  assert.equal(rRecur.issue?.status, 'dismissed');
});

test('8. Status transitions maintain immutable chronological history', () => {
  const r1 = upsertIssue(createInitialActionCenterState(), {
    source: 'catalog_checker',
    type: 'missing_sku',
    title: 'بدون SKU',
    description: 'کد کالا خالی است',
    severity: 'warning',
    objectType: 'product',
    objectId: 505,
    dedupeKey: 'catalog_checker:missing_sku:product:505',
  });
  const s1 = transitionIssueStatus(r1.state, r1.issue!.id, 'in_progress');
  const s2 = transitionIssueStatus(s1.state, r1.issue!.id, 'resolved');
  const s3 = transitionIssueStatus(s2.state, r1.issue!.id, 'open');
  assert.equal(s3.issue?.history.length, 4);
  assert.deepEqual(
    s3.issue?.history.map((h) => h.toStatus),
    ['open', 'in_progress', 'resolved', 'open']
  );
});

test('9. Store Health Score calculation & clamping (0..100)', () => {
  let state = createInitialActionCenterState();
  state = upsertIssue(state, {
    source: 'catalog_checker',
    type: 't1',
    title: 'Crit 1',
    description: 'd',
    severity: 'critical',
    objectType: 'product',
    objectId: 1,
    dedupeKey: 'k1',
  }).state;
  state = upsertIssue(state, {
    source: 'catalog_checker',
    type: 't2',
    title: 'Warn 1',
    description: 'd',
    severity: 'warning',
    objectType: 'product',
    objectId: 2,
    dedupeKey: 'k2',
  }).state;
  state = upsertIssue(state, {
    source: 'catalog_checker',
    type: 't3',
    title: 'Info 1',
    description: 'd',
    severity: 'info',
    objectType: 'product',
    objectId: 3,
    dedupeKey: 'k3',
  }).state;

  // 100 - (10 + 4 + 1) = 85
  const h1 = computeStoreHealthScore(state.issues, DEFAULT_ACTION_CENTER_SETTINGS);
  assert.equal(h1.score, 85);

  // Resolving critical restores +10 -> 95
  const critIssue = state.issues.find((i) => i.dedupeKey === 'k1')!;
  const afterResolve = transitionIssueStatus(state, critIssue.id, 'resolved').state;
  const h2 = computeStoreHealthScore(afterResolve.issues, DEFAULT_ACTION_CENTER_SETTINGS);
  assert.equal(h2.score, 95);
});

test('10. Filtering, priority sorting & bulk status transitions', () => {
  let state = createInitialActionCenterState();
  const items = [
    { sev: 'info' as const, src: 'core', id: 10, key: 'b1' },
    { sev: 'critical' as const, src: 'catalog_checker', id: 11, key: 'b2' },
    { sev: 'warning' as const, src: 'telegram', id: 12, key: 'b3' },
  ];
  for (const item of items) {
    state = upsertIssue(state, {
      source: item.src,
      type: 't',
      title: `Issue ${item.id}`,
      description: 'd',
      severity: item.sev,
      objectType: 'product',
      objectId: item.id,
      dedupeKey: item.key,
    }).state;
  }

  const sorted = filterAndSortIssues(state.issues, { sortBy: 'priority' });
  assert.deepEqual(
    sorted.map((i) => i.severity),
    ['critical', 'warning', 'info']
  );

  const onlyCatalog = filterAndSortIssues(state.issues, { source: 'catalog_checker' });
  assert.equal(onlyCatalog.length, 1);

  const ids = state.issues.map((i) => i.id);
  const bulkRes = bulkTransitionIssues(state, ids, 'in_progress');
  assert.equal(bulkRes.ok, true);
  assert.equal(bulkRes.updatedCount, 3);
  assert.ok(bulkRes.state.issues.every((i) => i.status === 'in_progress'));
});

console.log('\n=== B. StorePilot Catalog Checker Tests (14) ===');

test('11. Detect missing product image', () => {
  const p = makeHealthyProduct({ id: 6001, hasImage: false });
  const res = evaluateCatalogProduct(p, {});
  assert.ok(res.events.some((e) => e.type === 'missing_product_image' && e.severity === 'warning'));
});

test('12. Detect broken product image', () => {
  const p = makeHealthyProduct({ id: 6002, hasImage: true, imageBroken: true });
  const res = evaluateCatalogProduct(p, {});
  assert.ok(res.events.some((e) => e.type === 'broken_product_image'));
});

test('13. Detect missing & short product titles', () => {
  const emptyTitle = makeHealthyProduct({ id: 6003, name: '   ' });
  const shortTitle = makeHealthyProduct({ id: 6004, name: 'کیف' });
  const r1 = evaluateCatalogProduct(emptyTitle, {});
  const r2 = evaluateCatalogProduct(shortTitle, {});
  assert.ok(r1.events.some((e) => e.type === 'missing_product_title' && e.severity === 'critical'));
  assert.ok(r2.events.some((e) => e.type === 'short_product_title' && e.severity === 'warning'));
});

test('14. Detect missing description (when both main & short are empty)', () => {
  const p = makeHealthyProduct({ id: 6005, description: '', shortDescription: '' });
  const res = evaluateCatalogProduct(p, {});
  assert.ok(res.events.some((e) => e.type === 'missing_product_description'));
});

test('15. Detect missing SKU', () => {
  const p = makeHealthyProduct({ id: 6006, sku: '' });
  const res = evaluateCatalogProduct(p, {});
  assert.ok(res.events.some((e) => e.type === 'missing_sku'));
});

test('16. Detect duplicate SKU across catalog', () => {
  const p1 = makeHealthyProduct({ id: 6007, sku: 'DUP-01' });
  const p2 = makeHealthyProduct({ id: 6008, sku: 'dup-01' });
  const dupMap = buildDuplicateSkuMap([p1, p2]);
  const r1 = evaluateCatalogProduct(p1, dupMap);
  const r2 = evaluateCatalogProduct(p2, dupMap);
  assert.ok(r1.events.some((e) => e.type === 'duplicate_sku' && e.severity === 'critical'));
  assert.ok(r2.events.some((e) => e.type === 'duplicate_sku' && e.severity === 'critical'));
});

test('17. Missing price on simple product vs zero false-positive on grouped product', () => {
  const simpleNoPrice = makeHealthyProduct({ id: 6009, regularPrice: null, salePrice: null });
  const groupedNoPrice = makeHealthyProduct({
    id: 6010,
    type: 'grouped',
    regularPrice: null,
    salePrice: null,
  });
  const rSimple = evaluateCatalogProduct(simpleNoPrice, {});
  const rGrouped = evaluateCatalogProduct(groupedNoPrice, {});
  assert.ok(rSimple.events.some((e) => e.type === 'missing_price' && e.severity === 'critical'));
  assert.equal(rGrouped.events.length, 0);
});

test('18. Invalid sale price, sale without regular, and negative/zero price', () => {
  const pSaleHigh = makeHealthyProduct({ id: 6011, regularPrice: 500000, salePrice: 600000 });
  const pSaleOnly = makeHealthyProduct({ id: 6012, regularPrice: null, salePrice: 400000 });
  const pNeg = makeHealthyProduct({ id: 6013, regularPrice: -100, salePrice: null });
  assert.ok(evaluateCatalogProduct(pSaleHigh, {}).events.some((e) => e.type === 'invalid_sale_price'));
  assert.ok(evaluateCatalogProduct(pSaleOnly, {}).events.some((e) => e.type === 'sale_price_without_regular'));
  assert.ok(evaluateCatalogProduct(pNeg, {}).events.some((e) => e.type === 'invalid_negative_or_zero_price'));
});

test('19. Stock inconsistencies (instock+0, outofstock+positive, negative)', () => {
  const pInZero = makeHealthyProduct({ id: 6014, stockStatus: 'instock', stockQuantity: 0 });
  const pOutPos = makeHealthyProduct({ id: 6015, stockStatus: 'outofstock', stockQuantity: 5 });
  const pNegStock = makeHealthyProduct({ id: 6016, stockStatus: 'instock', stockQuantity: -3 });
  assert.ok(evaluateCatalogProduct(pInZero, {}).events.some((e) => e.type === 'stock_in_with_zero_qty'));
  assert.ok(evaluateCatalogProduct(pOutPos, {}).events.some((e) => e.type === 'stock_out_with_positive_qty'));
  assert.ok(evaluateCatalogProduct(pNegStock, {}).events.some((e) => e.type === 'negative_stock'));
});

test('20. Category hygiene (missing category & default uncategorized)', () => {
  const pNoCat = makeHealthyProduct({ id: 6017, categories: [] });
  const pDefaultCat = makeHealthyProduct({ id: 6018, categories: ['دسته‌بندی نشده'] });
  assert.ok(evaluateCatalogProduct(pNoCat, {}).events.some((e) => e.type === 'missing_category'));
  assert.ok(evaluateCatalogProduct(pDefaultCat, {}).events.some((e) => e.type === 'default_category_only'));
});

test('21. Variable product with valid variations has ZERO false-positive parent price errors', () => {
  const healthyVar = INITIAL_CATALOG_PRODUCTS.find((p) => p.id === 1007)!;
  const dupMap = buildDuplicateSkuMap(INITIAL_CATALOG_PRODUCTS);
  const res = evaluateCatalogProduct(healthyVar, dupMap);
  assert.equal(res.events.length, 0);
});

test('22. Variable product detects no variations, missing variation price, and missing attributes', () => {
  const noVars = INITIAL_CATALOG_PRODUCTS.find((p) => p.id === 1009)!;
  const badVar = INITIAL_CATALOG_PRODUCTS.find((p) => p.id === 1008)!;
  const missingAttrVar = makeHealthyProduct({
    id: 6022,
    type: 'variable',
    regularPrice: null,
    salePrice: null,
    variations: [
      {
        id: 60221,
        label: 'بدون ویژگی',
        sku: 'VAR-60221',
        regularPrice: 200000,
        salePrice: null,
        hasImage: true,
        attributes: {},
        manageStock: true,
        stockQuantity: 3,
        stockStatus: 'instock',
      },
    ],
  });
  assert.ok(evaluateCatalogProduct(noVars, {}).events.some((e) => e.type === 'variable_no_variations'));
  assert.ok(evaluateCatalogProduct(badVar, {}).events.some((e) => e.type === 'variation_missing_price'));
  assert.ok(
    evaluateCatalogProduct(missingAttrVar, {}).events.some(
      (e) => e.type === 'variation_missing_attributes'
    )
  );
});

test('23. Fixing product & rechecking auto-resolves verified issues while preserving history', () => {
  const broken = makeHealthyProduct({ id: 6023, hasImage: false, regularPrice: null, salePrice: null });
  const ac0 = createInitialActionCenterState();
  const firstCheck = checkSingleProductAndSync(broken, [broken], ac0);
  assert.equal(firstCheck.issuesCount, 2);
  assert.equal(firstCheck.actionCenterState.issues.length, 2);

  // Fix image and price manually, then recheck
  const fixed = { ...broken, hasImage: true, regularPrice: 750000, salePrice: null };
  const secondCheck = checkSingleProductAndSync(fixed, [fixed], firstCheck.actionCenterState);
  assert.equal(secondCheck.issuesCount, 0);
  assert.equal(secondCheck.resolvedCount, 2);
  assert.equal(secondCheck.actionCenterState.issues.length, 2); // History preserved!
  for (const issue of secondCheck.actionCenterState.issues) {
    assert.equal(issue.status, 'resolved');
    assert.equal(issue.history.length, 2);
    assert.equal(issue.history[1].action, 'auto_resolved');
  }
});

test('24. Non-mutation guarantee, multi-batch cursor pagination, pause/resume, and weighted health score', () => {
  const pOrig = makeHealthyProduct({ id: 6024, hasImage: false });
  const snapshot = JSON.stringify(pOrig);
  evaluateCatalogProduct(pOrig, {});
  assert.equal(JSON.stringify(pOrig), snapshot, 'Catalog Checker must NEVER mutate product data');

  // Batch scan 18 products with batchSize=5 -> should take 4 batches without duplicates
  const settings = { ...DEFAULT_CATALOG_CHECKER_SETTINGS, batchSize: 5 };
  let scan: CatalogScanState = {
    ...createInitialScanState(INITIAL_CATALOG_PRODUCTS.length),
    scanId: 'scan_test',
    status: 'queued',
  };
  let ac = createInitialActionCenterState();

  const b1 = executeCatalogScanBatch(scan, INITIAL_CATALOG_PRODUCTS, ac, settings);
  assert.equal(b1.processedInBatch, 5);
  assert.equal(b1.scanState.status, 'running');

  // Simulate Pause -> batch execution must be a no-op while paused
  const pausedScan = { ...b1.scanState, status: 'paused' as const };
  const whilePaused = executeCatalogScanBatch(pausedScan, INITIAL_CATALOG_PRODUCTS, b1.actionCenterState, settings);
  assert.equal(whilePaused.processedInBatch, 0);

  // Simulate Resume -> continue until completed
  scan = { ...pausedScan, status: 'queued' as const };
  ac = b1.actionCenterState;
  let batches = 1;
  while (scan.status === 'queued' || scan.status === 'running') {
    const step = executeCatalogScanBatch(scan, INITIAL_CATALOG_PRODUCTS, ac, settings);
    scan = step.scanState;
    ac = step.actionCenterState;
    batches++;
    assert.ok(batches <= 10, 'Batch loop must terminate');
  }
  assert.equal(scan.status, 'completed');
  assert.equal(scan.scannedProducts, INITIAL_CATALOG_PRODUCTS.length);

  const catHealth = computeCatalogHealthScore(scan.categoryCounts, scan.scannedProducts, settings.weights);
  assert.ok(catHealth.score >= 0 && catHealth.score <= 100);
});

console.log('\n=== C. Integration & WordPress Plugin Safeguard Tests (6) ===');

test('25. All 5 WordPress plugins exist cleanly and storepilot-telegram remains intact', () => {
  const root = path.resolve(process.cwd(), 'wordpress-plugins');
  const slugs = [
    'storepilot-core',
    'storepilot-catalog-checker',
    'storepilot-telegram',
    'storepilot-content',
    'storepilot-ai-assistant',
  ];
  for (const slug of slugs) {
    const mainFile = path.join(root, slug, `${slug}.php`);
    assert.ok(fs.existsSync(mainFile), `Missing main file for ${slug}`);
    const content = fs.readFileSync(mainFile, 'utf8');
    assert.ok(content.includes('Plugin Name:'), `Missing Plugin Name header in ${slug}`);
  }
  // Telegram plugin must keep its original connection/retry classes intact
  const tgDir = path.join(root, 'storepilot-telegram', 'includes');
  for (const f of [
    'class-telegram.php',
    'class-telegram-api.php',
    'class-telegram-events.php',
    'class-telegram-notifications.php',
    'class-telegram-settings.php',
  ]) {
    assert.ok(fs.existsSync(path.join(tgDir, f)), `Telegram file missing: ${f}`);
  }
});

test('26. Every PHP file in Core & Catalog Checker has ABSPATH guard and safe WP patterns', () => {
  const root = path.resolve(process.cwd(), 'wordpress-plugins');
  const files = [
    ...collectPhpFiles(path.join(root, 'storepilot-core')),
    ...collectPhpFiles(path.join(root, 'storepilot-catalog-checker')),
  ];
  assert.ok(files.length >= 25);

  for (const file of files) {
    const content = fs.readFileSync(file, 'utf8');
    assert.ok(
      content.includes("defined( 'ABSPATH' )"),
      `Missing ABSPATH guard in ${path.relative(root, file)}`
    );
  }
});

test('27. Catalog Checker has ZERO AI calls, ZERO external HTTP calls, and ZERO product mutations', () => {
  const ccRoot = path.resolve(process.cwd(), 'wordpress-plugins', 'storepilot-catalog-checker');
  const files = collectPhpFiles(ccRoot);
  const forbiddenPatterns = [
    /wp_remote_get|wp_remote_post|wp_remote_request|curl_init/i,
    /openai|gemini|anthropic|generativelanguage/i,
    /wp_update_post|wp_delete_post|update_post_meta|->save\s*\(/i,
  ];
  for (const file of files) {
    const content = fs.readFileSync(file, 'utf8');
    for (const pat of forbiddenPatterns) {
      assert.equal(
        pat.test(content),
        false,
        `Forbidden pattern ${pat} found in ${path.relative(ccRoot, file)}`
      );
    }
  }
});

test('28. StorePilot Core exposes required Action Center tables, hooks & global accessors', () => {
  const coreRoot = path.resolve(process.cwd(), 'wordpress-plugins', 'storepilot-core');
  const mainPhp = fs.readFileSync(path.join(coreRoot, 'storepilot-core.php'), 'utf8');
  const repoPhp = fs.readFileSync(
    path.join(coreRoot, 'includes', 'action-center', 'class-issue-repository.php'),
    'utf8'
  );
  const eventPhp = fs.readFileSync(
    path.join(coreRoot, 'includes', 'action-center', 'class-event-manager.php'),
    'utf8'
  );

  assert.ok(mainPhp.includes('function StorePilot('), 'Missing StorePilot() global helper');
  assert.ok(repoPhp.includes('storepilot_issues'), 'Missing storepilot_issues table');
  assert.ok(repoPhp.includes('storepilot_issue_logs'), 'Missing storepilot_issue_logs table');
  assert.ok(eventPhp.includes("'storepilot_event'"), 'Missing storepilot_event action hook');
});

test('29. Catalog Checker integrates exclusively via storepilot_register_modules & Action Center', () => {
  const ccRoot = path.resolve(process.cwd(), 'wordpress-plugins', 'storepilot-catalog-checker');
  const modPhp = fs.readFileSync(path.join(ccRoot, 'includes', 'class-module.php'), 'utf8');
  const repPhp = fs.readFileSync(path.join(ccRoot, 'includes', 'class-issue-reporter.php'), 'utf8');

  assert.ok(modPhp.includes("'storepilot_register_modules'"), 'Must register via Core hook');
  assert.ok(
    repPhp.includes('action_center()') && repPhp.includes("'storepilot_event'"),
    'Must report issues via Action Center API/hook'
  );
  assert.equal(
    repPhp.includes('CREATE TABLE'),
    false,
    'Catalog Checker must NOT create a duplicate issues table'
  );
});

test('30. Action Center respects disabled toggle & refuses unverified auto-resolution', () => {
  const s0 = createInitialActionCenterState();
  const disabledRes = upsertIssue(
    s0,
    {
      source: 'catalog_checker',
      type: 'missing_image',
      title: 'Test',
      description: 'Desc',
      severity: 'warning',
      objectType: 'product',
      objectId: 99,
      dedupeKey: 'k:99',
    },
    { enabled: false }
  );
  assert.equal(disabledRes.ok, false);
  assert.equal(disabledRes.state.issues.length, 0);

  const created = upsertIssue(s0, {
    source: 'catalog_checker',
    type: 'missing_image',
    title: 'Test',
    description: 'Desc',
    severity: 'warning',
    objectType: 'product',
    objectId: 99,
    dedupeKey: 'k:99',
  });
  const unverifiedResolve = resolveIssueByDedupeKey(created.state, 'k:99', { verified: false });
  assert.equal(unverifiedResolve.ok, false);
  assert.equal(unverifiedResolve.resolved, false);
  assert.equal(unverifiedResolve.state.issues[0].status, 'open');
});

console.log(`\nSummary: ${passed} passed, ${failed} failed (total ${passed + failed})\n`);
if (failed > 0) {
  process.exit(1);
}
