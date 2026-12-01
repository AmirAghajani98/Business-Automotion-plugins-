import type {
  ActionCenterEventInput,
  ActionCenterStoreState,
  CatalogCategoryKey,
  CatalogCheckerSettings,
  CatalogProduct,
  CatalogScanState,
} from '../types/storepilot';
import { resolveMissingObjectIssues, upsertIssue } from './actionCenterEngine';

export const DEFAULT_CATALOG_CHECKER_SETTINGS: CatalogCheckerSettings = {
  checkMissingImage: true,
  checkGalleryInfo: false,
  checkTitle: true,
  minTitleLength: 5,
  checkDescription: true,
  checkShortDescription: false,
  checkMissingSku: true,
  checkDuplicateSku: true,
  checkPrices: true,
  checkStock: true,
  checkCategories: true,
  checkDefaultCategory: true,
  checkVariations: true,
  checkVariationImage: false,
  checkAttributes: false,
  autoScanFrequency: 'daily',
  batchSize: 50,
  weights: {
    missing_image: 3,
    description: 2,
    sku: 2,
    invalid_price: 5,
    category: 2,
    stock: 4,
    variation: 3,
  },
};

export function createInitialScanState(totalProducts = 0): CatalogScanState {
  return {
    scanId: '',
    status: 'idle',
    mode: 'full',
    totalProducts,
    scannedProducts: 0,
    lastProductId: 0,
    issuesDetected: 0,
    productsWithIssues: 0,
    healthyProducts: 0,
    startedAt: '',
    updatedAt: '',
    finishedAt: '',
    lastError: '',
    categoryCounts: {
      missing_image: 0,
      description: 0,
      sku: 0,
      invalid_price: 0,
      category: 0,
      stock: 0,
      variation: 0,
    },
  };
}

export const INITIAL_CATALOG_PRODUCTS: CatalogProduct[] = [
  {
    id: 1001,
    name: 'کفش چرم طبیعی مردانه مدل آریا',
    type: 'simple',
    status: 'publish',
    sku: 'SH-1001',
    hasImage: true,
    imageBroken: false,
    galleryCount: 4,
    description: 'کفش چرم گاوی طبیعی با کفی طبی و دوخت دست‌دوز مناسب استفاده روزمره و رسمی.',
    shortDescription: 'چرم طبیعی گاوی با ضمانت ۶ ماهه.',
    regularPrice: 2450000,
    salePrice: 2150000,
    manageStock: true,
    stockQuantity: 14,
    stockStatus: 'instock',
    categories: ['کفش مردانه'],
    variations: [],
    attributes: [{ name: 'جنس رویه', options: ['چرم طبیعی'] }],
    updatedAt: '2026-11-29T10:15:00Z',
  },
  {
    id: 1002,
    name: 'کیف دوشی زنانه مدل سارا',
    type: 'simple',
    status: 'publish',
    sku: 'BG-1002',
    hasImage: false,
    imageBroken: false,
    galleryCount: 0,
    description: 'کیف دوشی سبک و جادار مناسب استفاده روزانه با بند قابل تنظیم.',
    shortDescription: 'کیف دوشی روزمره زنانه.',
    regularPrice: 1290000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 8,
    stockStatus: 'instock',
    categories: ['کیف زنانه'],
    variations: [],
    attributes: [{ name: 'رنگ', options: ['مشکی'] }],
    updatedAt: '2026-11-29T11:00:00Z',
  },
  {
    id: 1003,
    name: 'ساعت مچی کلاسیک عقربه‌ای',
    type: 'simple',
    status: 'publish',
    sku: 'WT-1003',
    hasImage: true,
    imageBroken: true,
    galleryCount: 2,
    description: 'ساعت مچی با موتور ژاپنی و بند چرمی ضد حساسیت و شیشه مقاوم.',
    shortDescription: 'موتور ژاپنی با گارانتی یک‌ساله.',
    regularPrice: 3800000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 5,
    stockStatus: 'instock',
    categories: ['ساعت و اکسسوری'],
    variations: [],
    attributes: [{ name: 'ضدآب', options: ['تا ۳۰ متر'] }],
    updatedAt: '2026-11-28T08:40:00Z',
  },
  {
    id: 1004,
    name: 'عینک آفتابی پلاریزه مدل ریبن کلاسیک',
    type: 'simple',
    status: 'publish',
    sku: 'GL-1004',
    hasImage: true,
    imageBroken: false,
    galleryCount: 3,
    description: 'عینک آفتابی با استاندارد UV400 و عدسی پلاریزه ضد خش برای رانندگی.',
    shortDescription: 'استاندارد UV400 واقعی.',
    regularPrice: null,
    salePrice: null,
    manageStock: true,
    stockQuantity: 11,
    stockStatus: 'instock',
    categories: ['ساعت و اکسسوری'],
    variations: [],
    attributes: [{ name: 'فریم', options: ['فلزی'] }],
    updatedAt: '2026-11-29T12:10:00Z',
  },
  {
    id: 1005,
    name: 'کوله‌پشتی لپ‌تاپ ۱۵ اینچ ضدآب',
    type: 'simple',
    status: 'publish',
    sku: 'BP-1005',
    hasImage: true,
    imageBroken: false,
    galleryCount: 3,
    description: 'کوله‌پشتی مقاوم با ضربه‌گیر لپ‌تاپ و پورت شارژ USB مناسب سفر و دانشگاه.',
    shortDescription: 'مناسب لپ‌تاپ تا ۱۵.۶ اینچ.',
    regularPrice: 1650000,
    salePrice: 1890000,
    manageStock: true,
    stockQuantity: 9,
    stockStatus: 'instock',
    categories: ['کیف و کوله'],
    variations: [],
    attributes: [{ name: 'ظرفیت', options: ['۲۵ لیتر'] }],
    updatedAt: '2026-11-29T09:20:00Z',
  },
  {
    id: 1006,
    name: 'کمربند چرم دو رو مردانه',
    type: 'simple',
    status: 'publish',
    sku: 'SH-1001',
    hasImage: true,
    imageBroken: false,
    galleryCount: 2,
    description: 'کمربند چرم طبیعی دو رو مشکی و قهوه‌ای با سگک استیل ضد زنگ.',
    shortDescription: 'کمربند رسمی دو رو.',
    regularPrice: 680000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 0,
    stockStatus: 'instock',
    categories: ['اکسسوری مردانه'],
    variations: [],
    attributes: [{ name: 'رنگ', options: ['مشکی و قهوه‌ای'] }],
    updatedAt: '2026-11-27T14:30:00Z',
  },
  {
    id: 1007,
    name: 'تی‌شرت نخی یقه گرد مردانه',
    type: 'variable',
    status: 'publish',
    sku: 'TS-1007',
    hasImage: true,
    imageBroken: false,
    galleryCount: 5,
    description: 'تی‌شرت ۱۰۰ درصد نخ پنبه با دوخت صنعتی مقاوم در برابر شستشو و تغییر سایز.',
    shortDescription: 'نخ پنبه سوپرکامپکت.',
    regularPrice: null,
    salePrice: null,
    manageStock: false,
    stockQuantity: null,
    stockStatus: 'instock',
    categories: ['پوشاک مردانه'],
    variations: [
      {
        id: 10071,
        label: 'سایز M · سرمه‌ای',
        sku: 'TS-1007-M-NV',
        regularPrice: 490000,
        salePrice: 420000,
        hasImage: true,
        attributes: { سایز: 'M', رنگ: 'سرمه‌ای' },
        manageStock: true,
        stockQuantity: 18,
        stockStatus: 'instock',
      },
      {
        id: 10072,
        label: 'سایز L · سفید',
        sku: 'TS-1007-L-WH',
        regularPrice: 490000,
        salePrice: null,
        hasImage: true,
        attributes: { سایز: 'L', رنگ: 'سفید' },
        manageStock: true,
        stockQuantity: 12,
        stockStatus: 'instock',
      },
    ],
    attributes: [
      { name: 'سایز', options: ['M', 'L'] },
      { name: 'رنگ', options: ['سرمه‌ای', 'سفید'] },
    ],
    updatedAt: '2026-11-29T16:00:00Z',
  },
  {
    id: 1008,
    name: 'پیراهن کتان آستین بلند تابستانی',
    type: 'variable',
    status: 'publish',
    sku: 'SR-1008',
    hasImage: true,
    imageBroken: false,
    galleryCount: 3,
    description: 'پیراهن کتان سبک و خنک مناسب فصل بهار و تابستان در رنگ‌بندی متنوع.',
    shortDescription: 'کتان خنک تنفس‌پذیر.',
    regularPrice: null,
    salePrice: null,
    manageStock: false,
    stockQuantity: null,
    stockStatus: 'instock',
    categories: ['پوشاک مردانه'],
    variations: [
      {
        id: 10081,
        label: 'سایز L · آبی آسمانی',
        sku: 'SR-1008-L-BL',
        regularPrice: 920000,
        salePrice: null,
        hasImage: true,
        attributes: { سایز: 'L', رنگ: 'آبی آسمانی' },
        manageStock: true,
        stockQuantity: 7,
        stockStatus: 'instock',
      },
      {
        id: 10082,
        label: 'سایز XL · کرم',
        sku: 'SR-1008-XL-CR',
        regularPrice: null,
        salePrice: null,
        hasImage: false,
        attributes: { سایز: 'XL' },
        manageStock: true,
        stockQuantity: 4,
        stockStatus: 'instock',
      },
    ],
    attributes: [
      { name: 'سایز', options: ['L', 'XL'] },
      { name: 'رنگ', options: ['آبی آسمانی', 'کرم'] },
    ],
    updatedAt: '2026-11-28T13:15:00Z',
  },
  {
    id: 1009,
    name: 'شلوار جین راسته کلاسیک',
    type: 'variable',
    status: 'publish',
    sku: 'JN-1009',
    hasImage: true,
    imageBroken: false,
    galleryCount: 2,
    description: 'شلوار جین ضخیم با دوخت استاندارد مناسب استفاده روزمره در تمام فصول.',
    shortDescription: 'جین راسته کلاسیک.',
    regularPrice: null,
    salePrice: null,
    manageStock: false,
    stockQuantity: null,
    stockStatus: 'instock',
    categories: ['پوشاک مردانه'],
    variations: [],
    attributes: [{ name: 'سایز', options: ['32', '34'] }],
    updatedAt: '2026-11-26T09:45:00Z',
  },
  {
    id: 1010,
    name: 'ست هدیه کیف و کمربند چرم',
    type: 'grouped',
    status: 'publish',
    sku: 'GP-1010',
    hasImage: true,
    imageBroken: false,
    galleryCount: 3,
    description: 'بسته هدیه شامل کیف پول چرم طبیعی و کمربند رسمی داخل جعبه چوبی شیک.',
    shortDescription: 'مجموعه هدیه چرمی مردانه.',
    regularPrice: null,
    salePrice: null,
    manageStock: false,
    stockQuantity: null,
    stockStatus: 'instock',
    categories: ['ست هدیه'],
    variations: [],
    attributes: [],
    updatedAt: '2026-11-29T07:50:00Z',
  },
  {
    id: 1011,
    name: 'کتاب الکترونیک راهنمای نگهداری چرم',
    type: 'external',
    status: 'publish',
    sku: 'EX-1011',
    hasImage: true,
    imageBroken: false,
    galleryCount: 1,
    description: 'راهنمای کامل تمیزکردن، واکس‌زدن و افزایش طول عمر محصولات چرمی.',
    shortDescription: 'نسخه دیجیتال قابل مطالعه.',
    regularPrice: 120000,
    salePrice: null,
    manageStock: false,
    stockQuantity: null,
    stockStatus: 'instock',
    categories: ['آموزش و راهنما'],
    variations: [],
    attributes: [],
    updatedAt: '2026-11-25T11:30:00Z',
  },
  {
    id: 1012,
    name: 'جوراب',
    type: 'simple',
    status: 'publish',
    sku: '',
    hasImage: true,
    imageBroken: false,
    galleryCount: 1,
    description: '',
    shortDescription: '',
    regularPrice: 95000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 35,
    stockStatus: 'outofstock',
    categories: ['دسته‌بندی نشده'],
    variations: [],
    attributes: [{ name: 'سایز', options: [] }],
    updatedAt: '2026-11-29T17:10:00Z',
  },
  {
    id: 1013,
    name: 'کیف پول جیبی چرم دست‌دوز',
    type: 'simple',
    status: 'publish',
    sku: 'WL-1013',
    hasImage: true,
    imageBroken: false,
    galleryCount: 2,
    description: 'کیف پول باریک و جادار دارای ۶ جای کارت بانکی و محفظه اسکناس.',
    shortDescription: 'چرم طبیعی دست‌دوز.',
    regularPrice: 540000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 22,
    stockStatus: 'instock',
    categories: [],
    variations: [],
    attributes: [{ name: 'جنس', options: ['چرم طبیعی'] }],
    updatedAt: '2026-11-28T15:25:00Z',
  },
  {
    id: 1014,
    name: 'اسپری ضدآب‌کننده کفش و کیف جیر',
    type: 'simple',
    status: 'publish',
    sku: 'SP-1014',
    hasImage: true,
    imageBroken: false,
    galleryCount: 2,
    description: 'محافظ نانو ضدآب و ضد لک برای انواع کفش و کیف جیر و نبوک بدون تغییر رنگ.',
    shortDescription: 'حجم ۲۵۰ میلی‌لیتر.',
    regularPrice: 310000,
    salePrice: 280000,
    manageStock: true,
    stockQuantity: -2,
    stockStatus: 'instock',
    categories: ['مراقبت از کفش'],
    variations: [],
    attributes: [{ name: 'حجم', options: ['۲۵۰ میلی‌لیتر'] }],
    updatedAt: '2026-11-29T13:45:00Z',
  },
  {
    id: 1015,
    name: 'واکس کرمی براق‌کننده چرم طبیعی',
    type: 'simple',
    status: 'publish',
    sku: 'WX-1015',
    hasImage: true,
    imageBroken: false,
    galleryCount: 2,
    description: 'واکس تغذیه‌کننده چرم طبیعی حاوی موم عسل برای جلوگیری از ترک‌خوردگی.',
    shortDescription: 'مناسب چرم مشکی و عسلی.',
    regularPrice: 185000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 42,
    stockStatus: 'instock',
    categories: ['مراقبت از کفش'],
    variations: [],
    attributes: [{ name: 'رنگ', options: ['بی‌رنگ'] }],
    updatedAt: '2026-11-29T12:00:00Z',
  },
  {
    id: 1016,
    name: 'کتانی پیاده‌روی سبک زنانه مدل آوا',
    type: 'simple',
    status: 'publish',
    sku: 'SN-1016',
    hasImage: true,
    imageBroken: false,
    galleryCount: 4,
    description: 'کتانی سبک با زیره EVA انعطاف‌پذیر و رویه تنفس‌پذیر مناسب پیاده‌روی طولانی.',
    shortDescription: 'بسیار سبک و طبی.',
    regularPrice: 1980000,
    salePrice: 1750000,
    manageStock: true,
    stockQuantity: 16,
    stockStatus: 'instock',
    categories: ['کفش زنانه'],
    variations: [],
    attributes: [{ name: 'زیره', options: ['EVA'] }],
    updatedAt: '2026-11-29T14:20:00Z',
  },
  {
    id: 1017,
    name: 'کلاه بافتنی زمستانی پشمی',
    type: 'simple',
    status: 'draft',
    sku: 'HT-1017',
    hasImage: true,
    imageBroken: false,
    galleryCount: 2,
    description: 'کلاه گرم پشمی با بافت نرم و ضد حساسیت برای روزهای سرد زمستان.',
    shortDescription: 'پشم طبیعی نرم.',
    regularPrice: 270000,
    salePrice: null,
    manageStock: true,
    stockQuantity: 19,
    stockStatus: 'instock',
    categories: ['اکسسوری زمستانی'],
    variations: [],
    attributes: [{ name: 'فصل', options: ['زمستان'] }],
    updatedAt: '2026-11-24T10:00:00Z',
  },
  {
    id: 1018,
    name: 'شال‌گردن کشمیر دورو پاییزی',
    type: 'simple',
    status: 'publish',
    sku: 'SC-1018',
    hasImage: true,
    imageBroken: false,
    galleryCount: 3,
    description: 'شال‌گردن نرم و لطیف با ترکیب کشمیر و ویسکوز در طرح کلاسیک چهارخانه.',
    shortDescription: 'مناسب پاییز و زمستان.',
    regularPrice: 440000,
    salePrice: 390000,
    manageStock: true,
    stockQuantity: 10,
    stockStatus: 'instock',
    categories: ['اکسسوری زمستانی'],
    variations: [],
    attributes: [{ name: 'جنس', options: ['کشمیر'] }],
    updatedAt: '2026-11-29T18:05:00Z',
  },
];

export function buildDuplicateSkuMap(products: CatalogProduct[]): Record<string, number[]> {
  const occurrences = new Map<string, number[]>();

  for (const product of products) {
    const cleanSku = product.sku.trim().toLowerCase();
    if (cleanSku) {
      const list = occurrences.get(cleanSku) ?? [];
      list.push(product.id);
      occurrences.set(cleanSku, list);
    }

    for (const variation of product.variations) {
      const varSku = variation.sku.trim().toLowerCase();
      if (varSku) {
        const list = occurrences.get(varSku) ?? [];
        list.push(variation.id);
        occurrences.set(varSku, list);
      }
    }
  }

  const duplicates: Record<string, number[]> = {};
  for (const [sku, ids] of occurrences.entries()) {
    if (ids.length > 1) {
      duplicates[sku] = ids;
    }
  }
  return duplicates;
}

export interface ProductEvaluationResult {
  events: ActionCenterEventInput[];
  categories: CatalogCategoryKey[];
}

/**
 * Pure, non-mutating evaluator mirroring StorePilot\CatalogChecker\Validation_Rules.
 */
export function evaluateCatalogProduct(
  product: CatalogProduct,
  duplicateSkuMap: Record<string, number[]>,
  settings: CatalogCheckerSettings = DEFAULT_CATALOG_CHECKER_SETTINGS
): ProductEvaluationResult {
  const events: ActionCenterEventInput[] = [];
  const categories = new Set<CatalogCategoryKey>();

  const productTitle = product.name.trim() || `محصول #${product.id}`;
  const actionUrl = `#edit-product-${product.id}`;

  const pushEvent = (
    category: CatalogCategoryKey,
    data: {
      type: string;
      title: string;
      description: string;
      whyItMatters: string;
      severity: 'critical' | 'warning' | 'info';
      suggestedAction: string;
      dedupeSuffix: string;
      metadata?: Record<string, unknown>;
    }
  ) => {
    categories.add(category);
    events.push({
      source: 'catalog_checker',
      type: data.type,
      title: data.title,
      description: data.description,
      whyItMatters: data.whyItMatters,
      severity: data.severity,
      objectType: 'product',
      objectId: product.id,
      objectTitle: productTitle,
      actionUrl,
      suggestedAction: data.suggestedAction,
      dedupeKey: `catalog_checker:${data.dedupeSuffix}:product:${product.id}`,
      metadata: data.metadata ?? {},
    });
  };

  // 1. Image rules
  if (settings.checkMissingImage) {
    if (!product.hasImage) {
      pushEvent('missing_image', {
        type: 'missing_product_image',
        title: `محصول «${productTitle}» تصویر اصلی ندارد`,
        description: 'این محصول بدون تصویر شاخص در فروشگاه نمایش داده می‌شود.',
        whyItMatters: 'محصولات بدون تصویر اعتماد خریداران را کاهش می‌دهند و نرخ تبدیل فروش را پایین می‌آورند.',
        severity: 'warning',
        suggestedAction: 'وارد صفحه ویرایش محصول شوید و یک تصویر واضح و باکیفیت به‌عنوان تصویر شاخص انتخاب کنید.',
        dedupeSuffix: 'missing_image',
      });
    } else if (product.imageBroken) {
      pushEvent('missing_image', {
        type: 'broken_product_image',
        title: `فایل تصویر محصول «${productTitle}» خراب یا حذف شده است`,
        description: 'تصویر شاخص محصول ثبت شده اما فایل آن در کتابخانه رسانه قابل دسترس نیست.',
        whyItMatters: 'نمایش تصویر شکسته باعث بی‌اعتمادی مشتریان و کاهش کیفیت ظاهری فروشگاه می‌شود.',
        severity: 'warning',
        suggestedAction: 'تصویر اصلی محصول را دوباره بارگذاری و ذخیره کنید.',
        dedupeSuffix: 'broken_image',
      });
    }
  }

  if (settings.checkGalleryInfo && product.galleryCount === 0) {
    pushEvent('missing_image', {
      type: 'missing_product_gallery',
      title: `محصول «${productTitle}» تصویر گالری ندارد`,
      description: 'هیچ تصویر اضافه‌ای در گالری این محصول ثبت نشده است.',
      whyItMatters: 'تصاویر بیشتر از زوایای مختلف به مشتری کمک می‌کند با اطمینان خرید کند.',
      severity: 'info',
      suggestedAction: 'در صورت امکان ۲ تا ۴ تصویر مکمل به گالری محصول اضافه کنید.',
      dedupeSuffix: 'missing_gallery',
    });
  }

  // 2. Title rules
  if (settings.checkTitle) {
    const trimmedName = product.name.trim();
    if (!trimmedName) {
      pushEvent('description', {
        type: 'missing_product_title',
        title: `محصول #${product.id} عنوان ندارد`,
        description: 'نام این محصول خالی است و در فروشگاه به‌درستی قابل شناسایی نیست.',
        whyItMatters: 'محصول بدون عنوان در جستجو و سبد خرید برای مشتری مبهم است.',
        severity: 'critical',
        suggestedAction: 'یک عنوان دقیق و خوانا برای محصول ثبت کنید.',
        dedupeSuffix: 'missing_title',
      });
    } else if (trimmedName.length < settings.minTitleLength) {
      pushEvent('description', {
        type: 'short_product_title',
        title: `عنوان محصول «${productTitle}» خیلی کوتاه است`,
        description: `عنوان فعلی (${trimmedName.length} کاراکتر) کمتر از حداقل استاندارد (${settings.minTitleLength} کاراکتر) است.`,
        whyItMatters: 'عناوین کوتاه اطلاعات کافی به مشتری و موتورهای جستجو نمی‌دهند.',
        severity: 'warning',
        suggestedAction: 'نام محصول را با ذکر مدل، جنس یا ویژگی کلیدی کامل‌تر کنید.',
        dedupeSuffix: 'short_title',
        metadata: { currentLength: trimmedName.length, minLength: settings.minTitleLength },
      });
    }
  }

  // 3. Description rules
  if (settings.checkDescription) {
    const hasMain = product.description.trim().length > 0;
    const hasShort = product.shortDescription.trim().length > 0;
    if (!hasMain && !hasShort) {
      pushEvent('description', {
        type: 'missing_product_description',
        title: `محصول «${productTitle}» توضیحات ندارد`,
        description: 'نه توضیحات کامل و نه توضیح کوتاه برای این محصول ثبت نشده است.',
        whyItMatters: 'نبود توضیحات باعث پرسش‌های مکرر مشتریان و انصراف از خرید می‌شود.',
        severity: 'warning',
        suggestedAction: 'ویژگی‌های اصلی، ابعاد، جنس و نحوه استفاده محصول را در بخش توضیحات بنویسید.',
        dedupeSuffix: 'missing_description',
      });
    }
  }

  if (settings.checkShortDescription && product.shortDescription.trim().length === 0) {
    pushEvent('description', {
      type: 'missing_short_description',
      title: `توضیح کوتاه محصول «${productTitle}» خالی است`,
      description: 'برای این محصول خلاصه کوتاه کنار دکمه خرید ثبت نشده است.',
      whyItMatters: 'خلاصه کوتاه به تصمیم‌گیری سریع‌تر خریدار کمک می‌کند.',
      severity: 'info',
      suggestedAction: 'دو یا سه نکته کلیدی محصول را در بخش توضیح کوتاه وارد کنید.',
      dedupeSuffix: 'missing_short_description',
    });
  }

  // 4. SKU rules
  const trimmedSku = product.sku.trim();
  if (settings.checkMissingSku && !trimmedSku) {
    pushEvent('sku', {
      type: 'missing_sku',
      title: `محصول «${productTitle}» کد کالا (SKU) ندارد`,
      description: 'کد یکتای انبارداری (SKU) برای این محصول وارد نشده است.',
      whyItMatters: 'نداشتن کد کالا باعث خطا در انبارداری، صدور فاکتور و همگام‌سازی موجودی می‌شود.',
      severity: 'warning',
      suggestedAction: 'یک کد کالای یکتا و منظم در تب انبار محصول ثبت کنید.',
      dedupeSuffix: 'missing_sku',
    });
  }

  if (settings.checkDuplicateSku && trimmedSku) {
    const dupIds = duplicateSkuMap[trimmedSku.toLowerCase()];
    if (dupIds && dupIds.length > 1) {
      pushEvent('sku', {
        type: 'duplicate_sku',
        title: `کد کالای تکراری (${trimmedSku}) در محصول «${productTitle}»`,
        description: `کد کالای «${trimmedSku}» در بیش از یک محصول استفاده شده است.`,
        whyItMatters: 'کد کالای تکراری می‌تواند باعث ثبت سفارش اشتباه یا تداخل در انبارداری شود.',
        severity: 'critical',
        suggestedAction: 'کد کالای یکی از محصولات تکراری را به یک شناسه یکتا تغییر دهید.',
        dedupeSuffix: 'duplicate_sku',
        metadata: { sku: trimmedSku, conflictingIds: dupIds },
      });
    }
  }

  // 5. Price rules (respects Variable & Grouped products — never false-positive parent prices!)
  if (settings.checkPrices && (product.type === 'simple' || product.type === 'external')) {
    const reg = product.regularPrice;
    const sale = product.salePrice;

    if (reg === null && sale === null) {
      pushEvent('invalid_price', {
        type: 'missing_price',
        title: `محصول «${productTitle}» قیمت ندارد`,
        description: 'هیچ قیمتی برای این محصول ثبت نشده و مشتریان امکان خرید آن را ندارند.',
        whyItMatters: 'محصول بدون قیمت عملاً غیرقابل خرید است و فروش مستقیم را متوقف می‌کند.',
        severity: 'critical',
        suggestedAction: 'قیمت اصلی محصول را در بخش اطلاعات محصول وارد و ذخیره کنید.',
        dedupeSuffix: 'missing_price',
      });
    } else if (reg === null && sale !== null) {
      pushEvent('invalid_price', {
        type: 'sale_price_without_regular',
        title: `قیمت تخفیف بدون قیمت اصلی در «${productTitle}»`,
        description: 'برای این محصول قیمت فروش ویژه ثبت شده اما قیمت اصلی خالی است.',
        whyItMatters: 'نمایش تخفیف بدون قیمت اصلی ممکن است در قالب فروشگاه خطای نمایشی ایجاد کند.',
        severity: 'critical',
        suggestedAction: 'ابتدا قیمت اصلی محصول را وارد کنید و سپس قیمت تخفیف را تنظیم نمایید.',
        dedupeSuffix: 'sale_without_regular',
      });
    } else if ((reg !== null && reg <= 0) || (sale !== null && sale <= 0)) {
      pushEvent('invalid_price', {
        type: 'invalid_negative_or_zero_price',
        title: `قیمت صفر یا منفی در محصول «${productTitle}»`,
        description: 'مقدار ثبت‌شده برای قیمت اصلی یا قیمت فروش ویژه صفر یا منفی است.',
        whyItMatters: 'قیمت نامعتبر می‌تواند منجر به ثبت سفارش رایگان یا زیان مالی شود.',
        severity: 'critical',
        suggestedAction: 'قیمت معتبر و مثبت برای محصول ثبت کنید.',
        dedupeSuffix: 'negative_or_zero_price',
      });
    } else if (reg !== null && sale !== null && sale >= reg) {
      pushEvent('invalid_price', {
        type: 'invalid_sale_price',
        title: `قیمت تخفیف در «${productTitle}» از قیمت اصلی بیشتر یا مساوی است`,
        description: `قیمت فروش ویژه (${sale.toLocaleString('fa-IR')}) باید کمتر از قیمت اصلی (${reg.toLocaleString('fa-IR')}) باشد.`,
        whyItMatters: 'قیمت تخفیف اشتباه باعث نمایش تخفیف غیرواقعی و سلب اعتماد مشتریان می‌شود.',
        severity: 'critical',
        suggestedAction: 'قیمت فروش ویژه را کمتر از قیمت اصلی تنظیم یا آن را پاک کنید.',
        dedupeSuffix: 'invalid_sale_price',
        metadata: { regularPrice: reg, salePrice: sale },
      });
    }
  }

  // 6. Stock consistency rules
  if (settings.checkStock && product.manageStock) {
    const qty = product.stockQuantity ?? 0;
    if (qty < 0) {
      pushEvent('stock', {
        type: 'negative_stock',
        title: `موجودی منفی (${qty}) در محصول «${productTitle}»`,
        description: 'تعداد موجودی انبار این محصول به عدد منفی رسیده است.',
        whyItMatters: 'موجودی منفی نشانه ناهماهنگی انبار و احتمال ثبت سفارش بدون موجودی واقعی است.',
        severity: 'critical',
        suggestedAction: 'موجودی واقعی انبار را شمارش و عدد صحیح را در تب انبار محصول ثبت کنید.',
        dedupeSuffix: 'negative_stock',
        metadata: { stockQuantity: qty },
      });
    } else if (product.stockStatus === 'instock' && qty === 0) {
      pushEvent('stock', {
        type: 'stock_in_with_zero_qty',
        title: `ناسازگاری موجودی در «${productTitle}» (موجود با تعداد صفر)`,
        description: 'وضعیت محصول روی «موجود» تنظیم شده اما تعداد موجودی انبار برابر صفر است.',
        whyItMatters: 'مشتری ممکن است محصولی را سفارش دهد که در انبار موجود نیست.',
        severity: 'critical',
        suggestedAction: 'تعداد موجودی انبار را به‌روزرسانی کنید یا وضعیت محصول را به «ناموجود» تغییر دهید.',
        dedupeSuffix: 'stock_in_zero',
      });
    } else if (product.stockStatus === 'outofstock' && qty > 0) {
      pushEvent('stock', {
        type: 'stock_out_with_positive_qty',
        title: `ناسازگاری موجودی در «${productTitle}» (ناموجود با تعداد ${qty})`,
        description: `این محصول ${qty} عدد موجودی دارد اما وضعیت آن روی «ناموجود» قرار گرفته است.`,
        whyItMatters: 'محصولی که در انبار موجود است به‌دلیل وضعیت ناموجود قابل فروش نیست و فرصت فروش از دست می‌رود.',
        severity: 'warning',
        suggestedAction: 'وضعیت موجودی را به «موجود» تغییر دهید یا عدد موجودی را اصلاح کنید.',
        dedupeSuffix: 'stock_out_positive',
      });
    }
  }

  // 7. Category rules
  if (settings.checkCategories) {
    const cats = product.categories.map((c) => c.trim()).filter(Boolean);
    if (cats.length === 0) {
      pushEvent('category', {
        type: 'missing_category',
        title: `محصول «${productTitle}» هیچ دسته‌بندی ندارد`,
        description: 'این محصول در هیچ دسته‌بندی فروشگاهی قرار نگرفته است.',
        whyItMatters: 'مشتریان هنگام مرور دسته‌بندی‌ها نمی‌توانند این محصول را پیدا کنند.',
        severity: 'warning',
        suggestedAction: 'حداقل یک دسته‌بندی مرتبط برای محصول انتخاب کنید.',
        dedupeSuffix: 'missing_category',
      });
    } else if (
      settings.checkDefaultCategory &&
      cats.length === 1 &&
      (cats[0] === 'دسته‌بندی نشده' || cats[0].toLowerCase() === 'uncategorized')
    ) {
      pushEvent('category', {
        type: 'default_category_only',
        title: `محصول «${productTitle}» فقط در دسته پیش‌فرض است`,
        description: 'این محصول هنوز در دسته «دسته‌بندی نشده» باقی مانده است.',
        whyItMatters: 'قرار گرفتن در دسته پیش‌فرض باعث بی‌نظمی فروشگاه و کاهش بازدید محصول می‌شود.',
        severity: 'info',
        suggestedAction: 'محصول را به دسته‌بندی تخصصی مناسب منتقل کنید.',
        dedupeSuffix: 'default_category_only',
      });
    }
  }

  // 8. Variable product & variation rules
  if (settings.checkVariations && product.type === 'variable') {
    if (product.variations.length === 0) {
      pushEvent('variation', {
        type: 'variable_no_variations',
        title: `محصول متغیر «${productTitle}» هیچ تنوع فعالی ندارد`,
        description: 'نوع محصول متغیر انتخاب شده اما هیچ تنوع (رنگ، سایز و...) برای آن تعریف نشده است.',
        whyItMatters: 'مشتری نمی‌تواند هیچ گزینه‌ای را انتخاب یا به سبد خرید اضافه کند.',
        severity: 'critical',
        suggestedAction: 'در بخش تنوع‌های محصول حداقل یک تنوع همراه با قیمت و ویژگی تعریف کنید.',
        dedupeSuffix: 'variable_no_variations',
      });
    } else {
      let missingPriceCount = 0;
      let invalidPriceCount = 0;
      let missingAttrCount = 0;
      let missingVarImageCount = 0;

      for (const variation of product.variations) {
        if (variation.regularPrice === null && variation.salePrice === null) {
          missingPriceCount++;
        } else if (
          (variation.regularPrice !== null && variation.regularPrice <= 0) ||
          (variation.salePrice !== null && variation.salePrice <= 0) ||
          (variation.regularPrice !== null &&
            variation.salePrice !== null &&
            variation.salePrice >= variation.regularPrice)
        ) {
          invalidPriceCount++;
        }

        const attrValues = Object.values(variation.attributes).filter((v) => v.trim().length > 0);
        if (attrValues.length === 0) {
          missingAttrCount++;
        }

        if (settings.checkVariationImage && !variation.hasImage) {
          missingVarImageCount++;
        }
      }

      if (missingPriceCount > 0) {
        pushEvent('variation', {
          type: 'variation_missing_price',
          title: `${missingPriceCount} تنوع بدون قیمت در محصول «${productTitle}»`,
          description: `تعداد ${missingPriceCount} تنوع این محصول فاقد قیمت هستند و قابل خرید نیستند.`,
          whyItMatters: 'تنوع بدون قیمت برای مشتری غیرفعال نمایش داده می‌شود و باعث کاهش فروش می‌گردد.',
          severity: 'critical',
          suggestedAction: 'در تب تنوع‌های محصول برای همه تنوع‌ها قیمت معتبر ثبت کنید.',
          dedupeSuffix: 'variation_missing_price',
          metadata: { missingPriceCount },
        });
      }

      if (invalidPriceCount > 0) {
        pushEvent('variation', {
          type: 'variation_invalid_price',
          title: `قیمت نامعتبر در ${invalidPriceCount} تنوع محصول «${productTitle}»`,
          description: 'در یک یا چند تنوع این محصول، قیمت صفر/منفی یا تخفیف اشتباه ثبت شده است.',
          whyItMatters: 'قیمت اشتباه در تنوع‌ها باعث خطا در محاسبه سبد خرید می‌شود.',
          severity: 'critical',
          suggestedAction: 'قیمت اصلی و قیمت تخفیف تنوع‌های محصول را بازبینی و اصلاح کنید.',
          dedupeSuffix: 'variation_invalid_price',
        });
      }

      if (missingAttrCount > 0) {
        pushEvent('variation', {
          type: 'variation_missing_attributes',
          title: `تنوع بدون ویژگی در محصول «${productTitle}»`,
          description: `${missingAttrCount} تنوع فاقد مقدار ویژگی (مثل رنگ یا سایز) است.`,
          whyItMatters: 'تنوع بدون ویژگی در صفحه محصول به‌درستی انتخاب نمی‌شود.',
          severity: 'warning',
          suggestedAction: 'برای هر تنوع مقدار دقیق ویژگی‌های آن را مشخص کنید.',
          dedupeSuffix: 'variation_missing_attributes',
        });
      }

      if (missingVarImageCount > 0) {
        pushEvent('variation', {
          type: 'variation_missing_image',
          title: `${missingVarImageCount} تنوع بدون تصویر اختصاصی در «${productTitle}»`,
          description: 'برای برخی تنوع‌های این محصول تصویر اختصاصی تنظیم نشده است.',
          whyItMatters: 'نمایش تصویر متناسب با هر رنگ یا مدل، تجربه خرید مشتری را بهتر می‌کند.',
          severity: 'info',
          suggestedAction: 'برای هر تنوع تصویر مرتبط با همان رنگ یا مدل را انتخاب کنید.',
          dedupeSuffix: 'variation_missing_image',
        });
      }
    }
  }

  // 9. Optional attribute hygiene rule
  if (settings.checkAttributes) {
    const emptyAttrs = product.attributes.filter((a) => a.options.length === 0);
    if (emptyAttrs.length > 0) {
      pushEvent('description', {
        type: 'empty_product_attributes',
        title: `ویژگی بدون مقدار در محصول «${productTitle}»`,
        description: `ویژگی «${emptyAttrs.map((a) => a.name).join('، ')}» بدون هیچ مقداری ثبت شده است.`,
        whyItMatters: 'ویژگی‌های خالی در جدول مشخصات فنی ظاهر نامرتبی ایجاد می‌کنند.',
        severity: 'info',
        suggestedAction: 'مقدار ویژگی را وارد کنید یا ویژگی بلااستفاده را حذف نمایید.',
        dedupeSuffix: 'empty_attributes',
      });
    }
  }

  return { events, categories: Array.from(categories) };
}

/**
 * Weighted Catalog Health Score (0–100) mirroring Validation_Rules::compute_catalog_health_score.
 */
export function computeCatalogHealthScore(
  categoryCounts: Record<CatalogCategoryKey, number>,
  totalProducts: number,
  weights: Record<CatalogCategoryKey, number> = DEFAULT_CATALOG_CHECKER_SETTINGS.weights
): { score: number; tone: 'success' | 'warning' | 'error'; label: string } {
  if (totalProducts <= 0) {
    return { score: 100, tone: 'success', label: 'عالی' };
  }

  let penaltyPoints = 0;
  let maxPenaltyPerProduct = 0;

  (Object.keys(weights) as CatalogCategoryKey[]).forEach((key) => {
    const w = weights[key] ?? 0;
    const count = categoryCounts[key] ?? 0;
    penaltyPoints += count * w;
    maxPenaltyPerProduct += w;
  });

  const denom = Math.max(1, totalProducts * Math.max(1, maxPenaltyPerProduct * 0.35));
  const score = Math.max(0, Math.min(100, Math.round(100 - (penaltyPoints / denom) * 100)));

  if (score >= 85) {
    return { score, tone: 'success', label: 'سلامت عالی' };
  }
  if (score >= 60) {
    return { score, tone: 'warning', label: 'نیازمند اصلاح' };
  }
  return { score, tone: 'error', label: 'نیاز به رسیدگی فوری' };
}

/**
 * Check a single product, sync detected issues to Action Center, and auto-resolve verified fixes.
 */
export function checkSingleProductAndSync(
  product: CatalogProduct,
  allProducts: CatalogProduct[],
  actionCenterState: ActionCenterStoreState,
  ccSettings: CatalogCheckerSettings = DEFAULT_CATALOG_CHECKER_SETTINGS,
  options: { now?: string; actionCenterEnabled?: boolean } = {}
): {
  issuesCount: number;
  resolvedCount: number;
  categories: CatalogCategoryKey[];
  actionCenterState: ActionCenterStoreState;
} {
  const duplicateSkuMap = ccSettings.checkDuplicateSku ? buildDuplicateSkuMap(allProducts) : {};
  const evaluation = evaluateCatalogProduct(product, duplicateSkuMap, ccSettings);

  let workingAc = actionCenterState;
  const activeDedupeKeys = new Set<string>();

  for (const ev of evaluation.events) {
    activeDedupeKeys.add(ev.dedupeKey);
    const res = upsertIssue(workingAc, ev, {
      now: options.now,
      actor: 'catalog_checker',
      enabled: options.actionCenterEnabled,
    });
    workingAc = res.state;
  }

  const resolvedRes = resolveMissingObjectIssues(
    workingAc,
    'catalog_checker',
    'product',
    product.id,
    activeDedupeKeys,
    { verified: true, now: options.now }
  );

  return {
    issuesCount: evaluation.events.length,
    resolvedCount: resolvedRes.resolvedCount,
    categories: evaluation.categories,
    actionCenterState: resolvedRes.state,
  };
}

/**
 * Execute one bounded batch step (cursor-paginated by product.id) mirroring Scan_Manager::process_batch.
 */
export function executeCatalogScanBatch(
  scanState: CatalogScanState,
  products: CatalogProduct[],
  actionCenterState: ActionCenterStoreState,
  ccSettings: CatalogCheckerSettings = DEFAULT_CATALOG_CHECKER_SETTINGS,
  options: { now?: string; actionCenterEnabled?: boolean; maxStepSize?: number } = {}
): {
  scanState: CatalogScanState;
  actionCenterState: ActionCenterStoreState;
  processedInBatch: number;
} {
  if (scanState.status !== 'queued' && scanState.status !== 'running') {
    return { scanState, actionCenterState, processedInBatch: 0 };
  }

  const now = options.now ?? new Date().toISOString();
  const configuredBatch = Math.max(1, Math.min(100, ccSettings.batchSize));
  const batchSize =
    options.maxStepSize !== undefined
      ? Math.max(1, Math.min(configuredBatch, options.maxStepSize))
      : configuredBatch;
  const sorted = [...products].sort((a, b) => a.id - b.id);
  const nextBatch = sorted.filter((p) => p.id > scanState.lastProductId).slice(0, batchSize);

  if (nextBatch.length === 0) {
    return {
      scanState: {
        ...scanState,
        status: 'completed',
        updatedAt: now,
        finishedAt: now,
      },
      actionCenterState,
      processedInBatch: 0,
    };
  }

  const duplicateSkuMap = ccSettings.checkDuplicateSku ? buildDuplicateSkuMap(products) : {};
  let workingAc = actionCenterState;
  const nextCategoryCounts = { ...scanState.categoryCounts };
  let scannedProducts = scanState.scannedProducts;
  let issuesDetected = scanState.issuesDetected;
  let productsWithIssues = scanState.productsWithIssues;
  let healthyProducts = scanState.healthyProducts;
  let lastProductId = scanState.lastProductId;

  for (const product of nextBatch) {
    const evaluation = evaluateCatalogProduct(product, duplicateSkuMap, ccSettings);
    const activeKeys = new Set<string>();

    for (const ev of evaluation.events) {
      activeKeys.add(ev.dedupeKey);
      const res = upsertIssue(workingAc, ev, {
        now,
        actor: 'catalog_checker',
        enabled: options.actionCenterEnabled,
      });
      workingAc = res.state;
    }

    const resolvedRes = resolveMissingObjectIssues(
      workingAc,
      'catalog_checker',
      'product',
      product.id,
      activeKeys,
      { verified: true, now }
    );
    workingAc = resolvedRes.state;

    lastProductId = product.id;
    scannedProducts++;

    if (evaluation.events.length > 0) {
      issuesDetected += evaluation.events.length;
      productsWithIssues++;
      for (const cat of evaluation.categories) {
        nextCategoryCounts[cat] = (nextCategoryCounts[cat] ?? 0) + 1;
      }
    } else {
      healthyProducts++;
    }
  }

  const remaining = sorted.some((p) => p.id > lastProductId);
  const nextStatus = remaining ? 'running' : 'completed';

  return {
    scanState: {
      ...scanState,
      status: nextStatus,
      totalProducts: sorted.length,
      scannedProducts,
      lastProductId,
      issuesDetected,
      productsWithIssues,
      healthyProducts,
      updatedAt: now,
      finishedAt: nextStatus === 'completed' ? now : '',
      categoryCounts: nextCategoryCounts,
    },
    actionCenterState: workingAc,
    processedInBatch: nextBatch.length,
  };
}
