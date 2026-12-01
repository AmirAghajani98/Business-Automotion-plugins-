import type { ModuleLifecycleState, TelegramEventKey } from '../types/storepilot';

export const EVENT_DEFINITIONS: Array<{
  key: TelegramEventKey;
  label: string;
  description: string;
  sampleObjectId: number;
  isStock?: boolean;
}> = [
  {
    key: 'new_order',
    label: 'سفارش جدید',
    description: 'ارسال جزئیات کامل سفارش بلافاصله پس از ثبت توسط مشتری.',
    sampleObjectId: 1048,
  },
  {
    key: 'payment_complete',
    label: 'پرداخت موفق',
    description: 'اطلاع‌رسانی تایید پرداخت و آماده شدن سفارش برای پردازش.',
    sampleObjectId: 1048,
  },
  {
    key: 'order_cancelled',
    label: 'لغو سفارش',
    description: 'اطلاع‌رسانی هنگام تغییر وضعیت سفارش به لغو شده.',
    sampleObjectId: 1047,
  },
  {
    key: 'order_refunded',
    label: 'بازپرداخت سفارش',
    description: 'اطلاع‌رسانی ثبت بازپرداخت کامل یا جزئی برای یک سفارش.',
    sampleObjectId: 1045,
  },
  {
    key: 'low_stock',
    label: 'هشدار کمبود موجودی',
    description: 'هشدار هنگام رسیدن موجودی محصول به آستانه کمبود ووکامرس.',
    sampleObjectId: 312,
    isStock: true,
  },
  {
    key: 'out_of_stock',
    label: 'اتمام موجودی محصول',
    description: 'هشدار فوری هنگام صفر شدن موجودی انبار یک محصول.',
    sampleObjectId: 318,
    isStock: true,
  },
];

export const EVENT_LABELS: Record<string, string> = {
  new_order: 'سفارش جدید',
  payment_complete: 'پرداخت موفق',
  order_cancelled: 'لغو سفارش',
  order_refunded: 'بازپرداخت سفارش',
  low_stock: 'هشدار کمبود موجودی',
  out_of_stock: 'اتمام موجودی محصول',
  test_message: 'ارسال پیام آزمایشی',
  test_connection: 'بررسی اتصال تلگرام',
  catalog_scan_completed: 'تکمیل بررسی سلامت محصولات',
};

export function maskBotToken(token: string): string {
  const trimmed = token.trim();
  if (!trimmed) return '';
  if (trimmed.length <= 10) return '*'.repeat(trimmed.length);
  return `${trimmed.slice(0, 5)}••••••••••••${trimmed.slice(-4)}`;
}

export function getModuleStateLabel(state: ModuleLifecycleState, isComingSoon: boolean): string {
  if (isComingSoon && state === 'not_installed') {
    return 'به‌زودی';
  }
  switch (state) {
    case 'active':
      return isComingSoon ? 'به‌زودی (نصب‌شده)' : 'فعال';
    case 'inactive':
      return 'نیاز به فعال‌سازی';
    case 'incompatible':
      return 'نسخه ناسازگار';
    case 'error':
      return 'خطا در اتصال';
    case 'not_installed':
    default:
      return 'نصب نشده';
  }
}

export function getModuleStateMessage(state: ModuleLifecycleState, isComingSoon: boolean, minCore: string): string {
  switch (state) {
    case 'active':
      return isComingSoon
        ? 'نصب شده — قابلیت‌های این بخش در فازهای بعدی منتشر می‌شود.'
        : 'فعال و آماده استفاده';
    case 'inactive':
      return 'افزونه در وردپرس نصب شده اما هنوز فعال نشده است.';
    case 'incompatible':
      return `این افزونه به نسخه ${minCore} یا بالاتر از هسته StorePilot نیاز دارد.`;
    case 'error':
      return 'افزونه در وردپرس فعال است اما به داشبورد مرکزی متصل نشد. نسخه افزونه را بررسی کنید.';
    case 'not_installed':
    default:
      return 'برای استفاده از این بخش، ابتدا افزونه مربوطه را نصب کنید.';
  }
}

export function formatNowStamp(): string {
  const now = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${now.getFullYear()}/${pad(now.getMonth() + 1)}/${pad(now.getDate())} - ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
}

export function buildPersianTelegramPreview(
  eventKey: TelegramEventKey,
  storeName: string,
  objectId: number
): { html: string; plainLines: string[] } {
  const dateStr = formatNowStamp().slice(0, 18);

  if (eventKey === 'low_stock' || eventKey === 'out_of_stock') {
    const isOut = eventKey === 'out_of_stock';
    const title = isOut ? 'هشدار اتمام موجودی محصول' : 'هشدار کمبود موجودی محصول';
    const productName = isOut ? 'کیف چرم دست‌دوز کلاسیک (مشکی)' : 'کفش ورزشی رانینگ مدل Pro';
    const sku = isOut ? 'BAG-CL-09' : 'SHOE-PRO-42';
    const qty = isOut ? '0' : '2';

    const plainLines = [
      title,
      storeName,
      '───────────────',
      `نام محصول: ${productName}`,
      `شناسه کالا (SKU): ${sku}`,
      `موجودی فعلی: ${qty} عدد`,
      `شناسه محصول: #${objectId}`,
      `زمان ثبت: ${dateStr}`,
    ];

    const html = [
      `<b>${title}</b>`,
      storeName,
      '───────────────',
      `نام محصول: ${productName}`,
      `شناسه کالا (SKU): <code>${sku}</code>`,
      `موجودی فعلی: <b>${qty} عدد</b>`,
      `زمان ثبت: ${dateStr}`,
    ].join('\n');

    return { html, plainLines };
  }

  const headings: Record<string, { title: string; status: string }> = {
    new_order: { title: 'سفارش جدید ثبت شد', status: 'در حال انجام' },
    payment_complete: { title: 'پرداخت سفارش با موفقیت تایید شد', status: 'پرداخت شده' },
    order_cancelled: { title: 'سفارش لغو شد', status: 'لغو شده' },
    order_refunded: { title: 'بازپرداخت سفارش ثبت شد', status: 'بازپرداخت شده' },
  };

  const meta = headings[eventKey] ?? headings.new_order;

  const plainLines = [
    meta.title,
    storeName,
    '───────────────',
    `شماره سفارش: #${objectId}`,
    `وضعیت: ${meta.status}`,
    `تاریخ: ${dateStr}`,
    'مشتری: سارا احمدی',
    'مبلغ کل: ۳,۴۸۰,۰۰۰ تومان',
    'روش پرداخت: درگاه پرداخت آنلاین زرین‌پال',
    '',
    'اقلام سفارش:',
    '• کفش ورزشی رانینگ مدل Pro × 1',
    '• جوراب ورزشی پنبه‌ای (بسته ۳ عددی) × 2',
    '',
    'اطلاعات ارسال:',
    'روش ارسال: پست پیشتاز',
    'شهر مقصد: تهران',
  ];

  const html = [
    `<b>${meta.title}</b>`,
    storeName,
    '───────────────',
    `شماره سفارش: <code>#${objectId}</code>`,
    `وضعیت: ${meta.status}`,
    `تاریخ: ${dateStr}`,
    'مشتری: سارا احمدی',
    'مبلغ کل: <b>۳,۴۸۰,۰۰۰ تومان</b>',
    'روش پرداخت: درگاه پرداخت آنلاین زرین‌پال',
    '',
    '<b>اقلام سفارش:</b>',
    '• کفش ورزشی رانینگ مدل Pro × 1',
    '• جوراب ورزشی پنبه‌ای (بسته ۳ عددی) × 2',
    '',
    '<b>اطلاعات ارسال:</b>',
    'روش ارسال: پست پیشتاز',
    'شهر مقصد: تهران',
  ].join('\n');

  return { html, plainLines };
}
