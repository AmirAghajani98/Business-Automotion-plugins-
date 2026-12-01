import { useEffect, useMemo, useState } from 'react';
import {
  ArrowLeft,
  CheckCircle2,
  Edit3,
  Pause,
  Play,
  RefreshCw,
  RotateCcw,
  Settings2,
  Square,
  X,
} from 'lucide-react';
import type {
  ActionCenterIssue,
  ActiveTab,
  CatalogCheckerSettings,
  CatalogProduct,
  CatalogScanState,
  ProductStockStatus,
} from '../types/storepilot';
import {
  DEFAULT_CATALOG_CHECKER_SETTINGS,
  computeCatalogHealthScore,
} from '../utils/catalogCheckerEngine';

interface CatalogCheckerViewProps {
  wcActive: boolean;
  products: CatalogProduct[];
  scanState: CatalogScanState;
  settings: CatalogCheckerSettings;
  issues: ActionCenterIssue[];
  editingProductId: number | null;
  onStartScan: () => void;
  onPauseScan: () => void;
  onResumeScan: () => void;
  onCancelScan: () => void;
  onRecheckProduct: (productId: number) => void;
  onOpenEditProduct: (productId: number | null) => void;
  onSaveProductEdits: (updated: CatalogProduct) => void;
  onSaveSettings: (next: CatalogCheckerSettings) => void;
  onResetSettings: () => void;
  onNavigate: (tab: ActiveTab) => void;
}

const SCAN_STATUS_LABELS: Record<CatalogScanState['status'], string> = {
  idle: 'آماده برای بررسی',
  queued: 'در صف اجرا',
  running: 'در حال بررسی محصولات...',
  paused: 'متوقف‌شده',
  completed: 'بررسی تکمیل شد',
  failed: 'متوقف به دلیل خطا',
  cancelled: 'لغوشده',
};

const PRODUCT_TYPE_LABELS: Record<CatalogProduct['type'], string> = {
  simple: 'ساده',
  variable: 'متغیر',
  grouped: 'گروهی',
  external: 'خارجی',
};

export function CatalogCheckerView({
  wcActive,
  products,
  scanState,
  settings,
  issues,
  editingProductId,
  onStartScan,
  onPauseScan,
  onResumeScan,
  onCancelScan,
  onRecheckProduct,
  onOpenEditProduct,
  onSaveProductEdits,
  onSaveSettings,
  onResetSettings,
  onNavigate,
}: CatalogCheckerViewProps) {
  const [subTab, setSubTab] = useState<'dashboard' | 'settings'>('dashboard');
  const [draftSettings, setDraftSettings] = useState<CatalogCheckerSettings>(settings);
  const [confirmReset, setConfirmReset] = useState(false);

  useEffect(() => {
    setDraftSettings(settings);
  }, [settings]);

  const editingProduct = useMemo(
    () => products.find((p) => p.id === editingProductId) ?? null,
    [products, editingProductId]
  );

  // Local editable form state for the WooCommerce product quick-editor modal
  const [editForm, setEditForm] = useState<CatalogProduct | null>(null);
  useEffect(() => {
    if (editingProduct) {
      setEditForm(JSON.parse(JSON.stringify(editingProduct)) as CatalogProduct);
    } else {
      setEditForm(null);
    }
  }, [editingProduct]);

  const activeIssuesByProduct = useMemo(() => {
    const map = new Map<number, ActionCenterIssue[]>();
    for (const issue of issues) {
      if (
        issue.source === 'catalog_checker' &&
        issue.objectType === 'product' &&
        (issue.status === 'open' || issue.status === 'in_progress')
      ) {
        const arr = map.get(issue.objectId) ?? [];
        arr.push(issue);
        map.set(issue.objectId, arr);
      }
    }
    return map;
  }, [issues]);

  const totalProducts = products.length;
  const publishedCount = products.filter((p) => p.status === 'publish').length;
  const draftCount = totalProducts - publishedCount;
  const progressPct =
    scanState.totalProducts > 0
      ? Math.min(100, Math.round((scanState.scannedProducts / scanState.totalProducts) * 100))
      : scanState.status === 'completed'
        ? 100
        : 0;

  const isRunning = scanState.status === 'queued' || scanState.status === 'running';
  const isPaused = scanState.status === 'paused' || scanState.status === 'failed';

  const catalogHealth = useMemo(
    () =>
      computeCatalogHealthScore(
        scanState.categoryCounts,
        Math.max(1, scanState.scannedProducts || totalProducts),
        settings.weights
      ),
    [scanState.categoryCounts, scanState.scannedProducts, totalProducts, settings.weights]
  );

  const handleSettingsSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    onSaveSettings({
      ...draftSettings,
      minTitleLength: Math.max(2, Math.min(50, Number(draftSettings.minTitleLength) || 5)),
      batchSize: Math.max(10, Math.min(100, Number(draftSettings.batchSize) || 50)),
    });
  };

  const handleSaveModal = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editForm) return;
    onSaveProductEdits(editForm);
    onOpenEditProduct(null);
  };

  return (
    <div className="space-y-6">
      {/* Sub-navigation Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-slate-900">بررسی سلامت محصولات فروشگاه</h2>
          <p className="text-xs text-slate-500 mt-1">
            بررسی خودکار کیفیت اطلاعات محصولات (تصویر، قیمت، موجودی، SKU، دسته‌بندی و تنوع‌ها) بدون هیچ تغییر خودکار روی محصولات شما.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setSubTab('dashboard')}
            className={`px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors cursor-pointer ${
              subTab === 'dashboard'
                ? 'bg-indigo-600 text-white'
                : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'
            }`}
          >
            نمای کلی و اجرای بررسی
          </button>
          <button
            type="button"
            onClick={() => setSubTab('settings')}
            className={`inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-lg transition-colors cursor-pointer ${
              subTab === 'settings'
                ? 'bg-indigo-600 text-white'
                : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'
            }`}
          >
            <Settings2 className="w-3.5 h-3.5" aria-hidden="true" />
            <span>تنظیمات قوانین بررسی</span>
          </button>
        </div>
      </div>

      {subTab === 'dashboard' ? (
        <>
          {/* Weighted Catalog Health Score */}
          <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
              <div className="space-y-1 max-w-2xl">
                <h3 className="text-base font-bold text-slate-900">امتیاز سلامت کاتالوگ محصولات</h3>
                <p className="text-xs text-slate-500 leading-6">
                  محاسبه‌شده با وزن‌دهی عملیاتی: قیمت نامعتبر (۵)، ناسازگاری موجودی (۴)، نبود تصویر و خطای تنوع (۳)، توضیحات، کد کالا و دسته‌بندی (۲).
                </p>
              </div>
              <div className="text-left shrink-0">
                <div className="flex items-baseline gap-1.5 justify-end">
                  <strong
                    className={`text-3xl font-bold font-mono tabular-nums ${
                      catalogHealth.tone === 'success'
                        ? 'text-emerald-700'
                        : catalogHealth.tone === 'warning'
                          ? 'text-amber-700'
                          : 'text-rose-700'
                    }`}
                  >
                    {catalogHealth.score}
                  </strong>
                  <span className="text-sm text-slate-400 font-mono">/ 100</span>
                </div>
                <p
                  className={`text-xs font-semibold mt-0.5 ${
                    catalogHealth.tone === 'success'
                      ? 'text-emerald-700'
                      : catalogHealth.tone === 'warning'
                        ? 'text-amber-700'
                        : 'text-rose-700'
                  }`}
                >
                  {catalogHealth.label}
                </p>
              </div>
            </div>

            <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
              <div
                className={`h-full rounded-full transition-all duration-300 ${
                  catalogHealth.tone === 'success'
                    ? 'bg-emerald-600'
                    : catalogHealth.tone === 'warning'
                      ? 'bg-amber-500'
                      : 'bg-rose-600'
                }`}
                style={{ width: `${catalogHealth.score}%` }}
              />
            </div>
          </section>

          {/* 4 KPI Summary Cards */}
          <section className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1">
              <span className="text-xs font-medium text-slate-500">کل محصولات فروشگاه</span>
              <strong className="text-2xl font-bold text-slate-900 font-mono tabular-nums">
                {totalProducts}
              </strong>
              <span className="text-xs text-slate-400">
                {publishedCount} منتشرشده · {draftCount} پیش‌نویس
              </span>
            </article>

            <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1">
              <span className="text-xs font-medium text-slate-500">محصولات بررسی‌شده</span>
              <strong className="text-2xl font-bold text-slate-900 font-mono tabular-nums">
                {scanState.scannedProducts}
              </strong>
              <span className="text-xs text-slate-400">
                دسته بررسی: {settings.batchSize} محصولی
              </span>
            </article>

            <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1">
              <span className="text-xs font-medium text-slate-500">محصولات سالم</span>
              <strong className="text-2xl font-bold text-emerald-700 font-mono tabular-nums">
                {scanState.healthyProducts}
              </strong>
              <span className="text-xs text-slate-400">بدون خطا در قوانین فعال</span>
            </article>

            <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1">
              <span className="text-xs font-medium text-slate-500">مشکلات شناسایی‌شده</span>
              <strong
                className={`text-2xl font-bold font-mono tabular-nums ${
                  scanState.issuesDetected > 0 ? 'text-amber-700' : 'text-emerald-700'
                }`}
              >
                {scanState.issuesDetected}
              </strong>
              <span className="text-xs text-slate-400">
                در {scanState.productsWithIssues} محصول دارای مشکل
              </span>
            </article>
          </section>

          {/* Non-blocking Batch Scan Control Card */}
          <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-bold text-slate-900">کنترل بررسی دسته‌ای محصولات</h3>
                <p className="text-xs text-slate-500 mt-1">
                  اسکن در پس‌زمینه و بدون مسدود کردن پیشخوان اجرا می‌شود و تمام موارد شناسایی‌شده را به «مرکز اقدامات» ارسال می‌کند.
                </p>
              </div>
              <span className="text-xs font-semibold text-indigo-700">
                {SCAN_STATUS_LABELS[scanState.status]}
              </span>
            </div>

            <div className="space-y-2">
              <div className="flex items-center justify-between text-xs text-slate-600">
                <span>
                  پیشرفت بررسی:{' '}
                  <strong className="font-mono tabular-nums">
                    {scanState.scannedProducts} / {scanState.totalProducts || totalProducts}
                  </strong>
                </span>
                <span className="font-mono tabular-nums font-semibold">{progressPct}%</span>
              </div>
              <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                <div
                  className="h-full bg-indigo-600 rounded-full transition-all duration-300"
                  style={{ width: `${progressPct}%` }}
                />
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2.5 pt-1">
              <button
                type="button"
                disabled={!wcActive || isRunning}
                onClick={onStartScan}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
              >
                <Play className="w-3.5 h-3.5" aria-hidden="true" />
                <span>{scanState.status === 'completed' ? 'اسکن مجدد' : 'شروع بررسی'}</span>
              </button>

              {isRunning && (
                <button
                  type="button"
                  onClick={onPauseScan}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer"
                >
                  <Pause className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>توقف بررسی</span>
                </button>
              )}

              {isPaused && (
                <button
                  type="button"
                  onClick={onResumeScan}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg cursor-pointer"
                >
                  <Play className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>ادامه بررسی</span>
                </button>
              )}

              {(isRunning || isPaused) && (
                <button
                  type="button"
                  onClick={onCancelScan}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-white border border-rose-200 hover:bg-rose-50 rounded-lg cursor-pointer"
                >
                  <Square className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>لغو بررسی</span>
                </button>
              )}

              <button
                type="button"
                onClick={() => onNavigate({ kind: 'action_center' })}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg cursor-pointer mr-auto"
              >
                <span>مشاهده مشکلات در مرکز اقدامات</span>
                <ArrowLeft className="w-3.5 h-3.5" aria-hidden="true" />
              </button>
            </div>
          </section>

          {/* Interactive WooCommerce Product Catalog Table (Preview & Recheck) */}
          <section className="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-bold text-slate-900">
                  فهرست محصولات فروشگاه ({products.length} محصول)
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  هر محصول را می‌توانید مستقیماً ویرایش و سپس «بررسی مجدد محصول» را بزنید تا بسته شدن خودکار مشکلات برطرف‌شده را در مرکز اقدامات ببینید.
                </p>
              </div>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-right text-sm">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500 font-semibold">
                    <th className="py-3 px-4">شناسه</th>
                    <th className="py-3 px-4">نام محصول</th>
                    <th className="py-3 px-4">نوع</th>
                    <th className="py-3 px-4">کد کالا (SKU)</th>
                    <th className="py-3 px-4">قیمت</th>
                    <th className="py-3 px-4">موجودی</th>
                    <th className="py-3 px-4">وضعیت سلامت</th>
                    <th className="py-3 px-4">اقدام</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {products.map((product) => {
                    const productIssues = activeIssuesByProduct.get(product.id) ?? [];
                    const hasCritical = productIssues.some((i) => i.severity === 'critical');

                    return (
                      <tr key={product.id} className="hover:bg-slate-50/70 transition-colors">
                        <td className="py-3 px-4 font-mono tabular-nums text-xs text-slate-500">
                          #{product.id}
                        </td>
                        <td className="py-3 px-4">
                          <span className="font-semibold text-slate-900 block">
                            {product.name || '(بدون عنوان)'}
                          </span>
                          <span className="text-[11px] text-slate-400">
                            {product.categories.length > 0
                              ? product.categories.join('، ')
                              : 'بدون دسته‌بندی'}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-600 whitespace-nowrap">
                          {PRODUCT_TYPE_LABELS[product.type]}
                          {product.type === 'variable' && (
                            <span className="text-slate-400 mr-1 font-mono">
                              ({product.variations.length})
                            </span>
                          )}
                        </td>
                        <td className="py-3 px-4 font-mono text-xs text-slate-600">
                          {product.sku || '—'}
                        </td>
                        <td className="py-3 px-4 font-mono tabular-nums text-xs text-slate-700 whitespace-nowrap">
                          {product.type === 'variable'
                            ? 'بر اساس تنوع'
                            : product.type === 'grouped'
                              ? 'محصول گروهی'
                              : product.regularPrice !== null
                                ? `${product.regularPrice.toLocaleString('fa-IR')} تومان`
                                : 'ثبت نشده'}
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-600 whitespace-nowrap">
                          {product.manageStock
                            ? `${product.stockQuantity ?? 0} عدد (${
                                product.stockStatus === 'instock' ? 'موجود' : 'ناموجود'
                              })`
                            : product.stockStatus === 'instock'
                              ? 'موجود'
                              : 'ناموجود'}
                        </td>
                        <td className="py-3 px-4 whitespace-nowrap">
                          {productIssues.length === 0 ? (
                            <span className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700">
                              <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                              <span>سالم</span>
                            </span>
                          ) : (
                            <span
                              className={`text-xs font-semibold ${
                                hasCritical ? 'text-rose-700' : 'text-amber-700'
                              }`}
                            >
                              {productIssues.length} مشکل فعال
                            </span>
                          )}
                        </td>
                        <td className="py-3 px-4 whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <button
                              type="button"
                              onClick={() => onOpenEditProduct(product.id)}
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg cursor-pointer"
                            >
                              <Edit3 className="w-3.5 h-3.5" aria-hidden="true" />
                              <span>ویرایش محصول</span>
                            </button>
                            <button
                              type="button"
                              disabled={!wcActive}
                              onClick={() => onRecheckProduct(product.id)}
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 disabled:opacity-50 rounded-lg cursor-pointer"
                            >
                              <RefreshCw className="w-3.5 h-3.5" aria-hidden="true" />
                              <span>بررسی مجدد</span>
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </section>
        </>
      ) : (
        /* Configurable Rules & Scheduling Settings Sub-tab */
        <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-6">
          <form onSubmit={handleSettingsSubmit} className="space-y-6">
            <div className="divide-y divide-slate-100">
              {(
                [
                  ['checkMissingImage', '۱. بررسی تصویر اصلی و سالم بودن فایل تصویر', 'محصولات بدون تصویر شاخص یا دارای فایل تصویر خراب را گزارش می‌کند.'],
                  ['checkGalleryInfo', 'اطلاع‌رسانی نبود تصاویر گالری (اختیاری)', 'پیشنهاد افزودن تصویر گالری با سطح اطلاع‌رسانی ثبت می‌کند.'],
                  ['checkTitle', '۲. بررسی عنوان محصول (خالی یا خیلی کوتاه)', 'عناوین خالی یا کوتاه‌تر از حداقل مجاز را مشخص می‌کند.'],
                  ['checkDescription', '۳. بررسی توضیحات محصول', 'محصولات بدون توضیح اصلی و بدون توضیح کوتاه را هشدار می‌دهد.'],
                  ['checkShortDescription', 'بررسی جداگانه نبود توضیح کوتاه (اختیاری)', 'در صورت خالی بودن توضیح کوتاه اطلاع‌رسانی ثبت می‌کند.'],
                  ['checkMissingSku', '۴. بررسی نبود کد کالا (SKU)', 'محصولات فاقد کد انبارداری یکتا را مشخص می‌کند.'],
                  ['checkDuplicateSku', 'بررسی کد کالای تکراری (Duplicate SKU)', 'کدهای کالای مشترک بین محصولات یا تنوع‌ها را با اولویت فوری گزارش می‌دهد.'],
                  ['checkPrices', '۵. بررسی قیمت‌گذاری (خالی، منفی، تخفیف نامعتبر)', 'قیمت خالی، صفر، منفی یا تخفیف اشتباه را در محصولات ساده و خارجی بررسی می‌کند.'],
                  ['checkStock', '۶. بررسی ناسازگاری موجودی انبار', 'موجود با عدد صفر، ناموجود با عدد مثبت و موجودی منفی را شناسایی می‌کند.'],
                  ['checkCategories', '۷. بررسی دسته‌بندی محصول', 'محصولات بدون دسته‌بندی را گزارش می‌دهد.'],
                  ['checkDefaultCategory', 'هشدار دسته‌بندی پیش‌فرض (دسته‌بندی نشده)', 'محصولاتی که فقط در دسته پیش‌فرض هستند را مشخص می‌کند.'],
                  ['checkVariations', '۸. بررسی محصولات متغیر و تنوع‌ها', 'محصول متغیر بدون تنوع، تنوع بدون قیمت و تنوع بدون ویژگی را بررسی می‌کند.'],
                  ['checkVariationImage', 'بررسی تصویر اختصاصی تنوع‌ها (اختیاری)', 'در صورت نبود تصویر اختصاصی برای تنوع اطلاع‌رسانی ثبت می‌کند.'],
                  ['checkAttributes', '۹. بررسی ویژگی‌های خالی محصول (اختیاری)', 'ویژگی‌های ثبت‌شده بدون مقدار را گزارش می‌کند.'],
                ] as const
              ).map(([key, title, desc]) => (
                <label
                  key={key}
                  className="py-3.5 flex items-start justify-between gap-4 cursor-pointer"
                >
                  <div>
                    <span className="text-sm font-semibold text-slate-900 block">{title}</span>
                    <span className="text-xs text-slate-500 block mt-0.5">{desc}</span>
                  </div>
                  <input
                    type="checkbox"
                    checked={Boolean(draftSettings[key])}
                    onChange={(e) =>
                      setDraftSettings((prev) => ({ ...prev, [key]: e.target.checked }))
                    }
                    className="w-4 h-4 mt-1 rounded border-slate-300 text-indigo-600 shrink-0"
                  />
                </label>
              ))}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 border-t border-slate-100">
              <div className="space-y-1.5">
                <label htmlFor="cc-min-title" className="text-xs font-semibold text-slate-800">
                  حداقل طول مجاز عنوان (کاراکتر)
                </label>
                <input
                  id="cc-min-title"
                  type="number"
                  min={2}
                  max={50}
                  value={draftSettings.minTitleLength}
                  onChange={(e) =>
                    setDraftSettings((prev) => ({
                      ...prev,
                      minTitleLength: Number(e.target.value),
                    }))
                  }
                  className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="cc-batch-size" className="text-xs font-semibold text-slate-800">
                  تعداد محصول در هر دسته (۱۰ تا ۱۰۰)
                </label>
                <input
                  id="cc-batch-size"
                  type="number"
                  min={10}
                  max={100}
                  value={draftSettings.batchSize}
                  onChange={(e) =>
                    setDraftSettings((prev) => ({
                      ...prev,
                      batchSize: Number(e.target.value),
                    }))
                  }
                  className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="cc-auto-freq" className="text-xs font-semibold text-slate-800">
                  زمان‌بندی اسکن خودکار
                </label>
                <select
                  id="cc-auto-freq"
                  value={draftSettings.autoScanFrequency}
                  onChange={(e) =>
                    setDraftSettings((prev) => ({
                      ...prev,
                      autoScanFrequency: e.target.value as CatalogCheckerSettings['autoScanFrequency'],
                    }))
                  }
                  className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                >
                  <option value="disabled">غیرفعال</option>
                  <option value="daily">روزانه (توصیه‌شده)</option>
                  <option value="weekly">هفتگی</option>
                </select>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
              <button
                type="submit"
                className="px-5 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg cursor-pointer"
              >
                ذخیره تنظیمات قوانین بررسی
              </button>

              {confirmReset ? (
                <div className="flex items-center gap-2 text-xs bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg">
                  <span className="text-amber-900 font-medium">
                    تنظیمات به حالت پیش‌فرض بازگردد؟
                  </span>
                  <button
                    type="button"
                    onClick={() => {
                      setDraftSettings(DEFAULT_CATALOG_CHECKER_SETTINGS);
                      onResetSettings();
                      setConfirmReset(false);
                    }}
                    className="px-2.5 py-1 bg-indigo-600 text-white rounded font-semibold cursor-pointer"
                  >
                    بله، بازگردانی شود
                  </button>
                  <button
                    type="button"
                    onClick={() => setConfirmReset(false)}
                    className="px-2.5 py-1 bg-white border border-slate-300 text-slate-700 rounded cursor-pointer"
                  >
                    انصراف
                  </button>
                </div>
              ) : (
                <button
                  type="button"
                  onClick={() => setConfirmReset(true)}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer"
                >
                  <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>بازگردانی به تنظیمات پیش‌فرض</span>
                </button>
              )}
            </div>
          </form>
        </section>
      )}

      {/* WooCommerce Product Quick-Edit Modal (Manual user repair — never automatic!) */}
      {editForm && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/40 flex items-center justify-center p-4"
          role="dialog"
          aria-modal="true"
          aria-label={`ویرایش محصول ${editForm.name}`}
        >
          <div className="bg-white border border-slate-200 rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-5">
            <div className="flex items-start justify-between gap-3 pb-4 border-b border-slate-100">
              <div>
                <h3 className="text-base font-bold text-slate-900">
                  ویرایش اطلاعات محصول #{editForm.id}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  پس از ذخیره تغییرات، محصول به‌صورت خودکار دوباره بررسی می‌شود و مشکلات برطرف‌شده در مرکز اقدامات بسته خواهند شد.
                </p>
              </div>
              <button
                type="button"
                onClick={() => onOpenEditProduct(null)}
                className="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg cursor-pointer"
                aria-label="بستن پنجره ویرایش"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSaveModal} className="space-y-4 text-sm">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-1">
                  <label className="text-xs font-semibold text-slate-800">نام محصول</label>
                  <input
                    type="text"
                    value={editForm.name}
                    onChange={(e) => setEditForm({ ...editForm, name: e.target.value })}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-semibold text-slate-800">کد کالا (SKU)</label>
                  <input
                    type="text"
                    value={editForm.sku}
                    onChange={(e) => setEditForm({ ...editForm, sku: e.target.value })}
                    className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  />
                </div>
              </div>

              {(editForm.type === 'simple' || editForm.type === 'external') && (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="space-y-1">
                    <label className="text-xs font-semibold text-slate-800">قیمت اصلی (تومان)</label>
                    <input
                      type="number"
                      value={editForm.regularPrice ?? ''}
                      onChange={(e) =>
                        setEditForm({
                          ...editForm,
                          regularPrice: e.target.value === '' ? null : Number(e.target.value),
                        })
                      }
                      className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="text-xs font-semibold text-slate-800">قیمت فروش ویژه (اختیاری)</label>
                    <input
                      type="number"
                      value={editForm.salePrice ?? ''}
                      onChange={(e) =>
                        setEditForm({
                          ...editForm,
                          salePrice: e.target.value === '' ? null : Number(e.target.value),
                        })
                      }
                      className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                    />
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-1">
                  <label className="text-xs font-semibold text-slate-800">وضعیت موجودی</label>
                  <select
                    value={editForm.stockStatus}
                    onChange={(e) =>
                      setEditForm({
                        ...editForm,
                        stockStatus: e.target.value as ProductStockStatus,
                      })
                    }
                    className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  >
                    <option value="instock">موجود در انبار</option>
                    <option value="outofstock">ناموجود</option>
                    <option value="onbackorder">پیش‌خرید</option>
                  </select>
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-semibold text-slate-800">تعداد موجودی انبار</label>
                  <input
                    type="number"
                    value={editForm.stockQuantity ?? 0}
                    onChange={(e) =>
                      setEditForm({
                        ...editForm,
                        manageStock: true,
                        stockQuantity: Number(e.target.value),
                      })
                    }
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  />
                </div>
              </div>

              <div className="space-y-1">
                <label className="text-xs font-semibold text-slate-800">دسته‌بندی‌ها (جداشده با ویرگول)</label>
                <input
                  type="text"
                  value={editForm.categories.join('، ')}
                  onChange={(e) =>
                    setEditForm({
                      ...editForm,
                      categories: e.target.value
                        .split(/[،,]/)
                        .map((s) => s.trim())
                        .filter(Boolean),
                    })
                  }
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>

              <div className="space-y-1">
                <label className="text-xs font-semibold text-slate-800">توضیحات محصول</label>
                <textarea
                  rows={3}
                  value={editForm.description}
                  onChange={(e) => setEditForm({ ...editForm, description: e.target.value })}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>

              <div className="flex flex-wrap items-center gap-5 pt-1">
                <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={editForm.hasImage && !editForm.imageBroken}
                    onChange={(e) =>
                      setEditForm({
                        ...editForm,
                        hasImage: e.target.checked,
                        imageBroken: false,
                      })
                    }
                    className="w-4 h-4 rounded border-slate-300 text-indigo-600"
                  />
                  <span>دارای تصویر شاخص سالم</span>
                </label>
              </div>

              {editForm.type === 'variable' && (
                <div className="space-y-2.5 pt-3 border-t border-slate-100">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-slate-800">
                      تنوع‌های محصول ({editForm.variations.length})
                    </span>
                    <button
                      type="button"
                      onClick={() =>
                        setEditForm({
                          ...editForm,
                          variations: [
                            ...editForm.variations,
                            {
                              id: editForm.id * 10 + editForm.variations.length + 1,
                              label: `تنوع جدید ${editForm.variations.length + 1}`,
                              sku: `${editForm.sku || 'VAR'}-${editForm.variations.length + 1}`,
                              regularPrice: 850000,
                              salePrice: null,
                              hasImage: true,
                              attributes: { سایز: 'L' },
                              manageStock: true,
                              stockQuantity: 10,
                              stockStatus: 'instock',
                            },
                          ],
                        })
                      }
                      className="text-xs font-semibold text-indigo-600 hover:text-indigo-700 cursor-pointer"
                    >
                      + افزودن تنوع سالم
                    </button>
                  </div>
                  {editForm.variations.map((v, idx) => (
                    <div
                      key={v.id}
                      className="p-3 rounded-lg bg-slate-50 border border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-3"
                    >
                      <div className="space-y-1">
                        <span className="text-xs font-semibold text-slate-700 block">
                          {v.label}
                        </span>
                        <span className="text-[11px] font-mono text-slate-400">{v.sku}</span>
                      </div>
                      <div className="space-y-1">
                        <label className="text-[11px] text-slate-500">قیمت تنوع (تومان)</label>
                        <input
                          type="number"
                          value={v.regularPrice ?? ''}
                          onChange={(e) => {
                            const nextVars = [...editForm.variations];
                            nextVars[idx] = {
                              ...v,
                              regularPrice: e.target.value === '' ? null : Number(e.target.value),
                            };
                            setEditForm({ ...editForm, variations: nextVars });
                          }}
                          className="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg"
                        />
                      </div>
                    </div>
                  ))}
                </div>
              )}

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => onOpenEditProduct(null)}
                  className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 cursor-pointer"
                >
                  انصراف
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg cursor-pointer"
                >
                  ذخیره محصول و بررسی مجدد
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
