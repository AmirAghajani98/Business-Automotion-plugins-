import type { ActiveTab, ModuleId, ModuleRecord } from '../types/storepilot';
import { getModuleStateLabel, getModuleStateMessage } from '../utils/telegramFormat';

interface ModuleFallbackViewProps {
  module: ModuleRecord;
  onActivateModule: (id: ModuleId) => void;
  onNavigate: (tab: ActiveTab) => void;
}

const ROADMAP_ITEMS: Record<'content' | 'ai_assistant', string[]> = {
  content: [
    'تعریف پروفایل برند و لحن ارتباطی فروشگاه',
    'تقویم محتوای ماهانه شبکه‌های اجتماعی',
    'ایده‌های پست، استوری و سناریوی ریلز اینستاگرام بر اساس محصولات ووکامرس',
    'کپشن‌نویسی و فراخوان اقدام (CTA) همراه با فرآیند بازبینی و تایید انسانی',
  ],
  ai_assistant: [
    'پاسخ‌گویی به سوالات مشتریان بر اساس اطلاعات واقعی محصولات ووکامرس',
    'پیشنهاد و مقایسه هوشمند محصولات متناسب با نیاز خریدار',
    'پاسخ‌های آگاه از موجودی لحظه‌ای انبار و سوالات متداول فروشگاه',
    'ارجاع مکالمه به پشتیبان انسانی در موارد حساس',
  ],
};

export function ModuleFallbackView({
  module,
  onActivateModule,
  onNavigate,
}: ModuleFallbackViewProps) {
  const stateLabel = getModuleStateLabel(module.state, module.isComingSoon);
  const stateMessage = getModuleStateMessage(
    module.state,
    module.isComingSoon,
    module.minCoreVersion
  );

  // Active Coming-Soon module shell (Content Studio or AI Customer Assistant)
  if (module.state === 'active' && module.isComingSoon && (module.id === 'content' || module.id === 'ai_assistant')) {
    const items = ROADMAP_ITEMS[module.id];
    return (
      <section className="bg-white border border-slate-200 rounded-xl p-6 sm:p-8 max-w-3xl space-y-6">
        <div className="space-y-2">
          <p className="text-xs font-semibold text-indigo-600">
            {module.id === 'content' ? 'به‌زودی — فاز ۲' : 'به‌زودی — فاز ۳'}
          </p>
          <h2 className="text-xl font-bold text-slate-900">{module.name}</h2>
          <p className="text-sm text-slate-600 leading-7">
            این افزونه با موفقیت از طریق قرارداد <code className="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded">storepilot_register_modules</code> به هسته مرکزی متصل شده است. طبق معماری فاز ۱، قابلیت‌های هوش مصنوعی در این مرحله غیرفعال هستند و در فازهای بعدی اضافه می‌شوند.
          </p>
        </div>

        <div className="pt-5 border-t border-slate-100 space-y-3">
          <h3 className="text-sm font-bold text-slate-900">قابلیت‌های برنامه‌ریزی‌شده برای این ماژول:</h3>
          <ul className="space-y-2 text-sm text-slate-600 list-disc pr-5 leading-7">
            {items.map((item) => (
              <li key={item}>{item}</li>
            ))}
          </ul>
        </div>

        <div className="pt-4 border-t border-slate-100 flex items-center gap-3">
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'overview' })}
            className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors cursor-pointer"
          >
            بازگشت به نمای کلی
          </button>
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'packages' })}
            className="px-4 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 rounded-lg hover:bg-indigo-100 transition-colors cursor-pointer"
          >
            مشاهده کد PHP این افزونه
          </button>
        </div>
      </section>
    );
  }

  return (
    <section className="bg-white border border-slate-200 rounded-xl p-6 sm:p-8 max-w-3xl space-y-6">
      <div className="space-y-2">
        <p className="text-xs font-semibold text-amber-700">{stateLabel}</p>
        <h2 className="text-xl font-bold text-slate-900">{module.name}</h2>
        <p className="text-sm text-slate-600 leading-7">{stateMessage}</p>
      </div>

      {module.state === 'inactive' && (
        <div className="flex flex-wrap items-center gap-3">
          <button
            type="button"
            onClick={() => onActivateModule(module.id)}
            className="px-4 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer"
          >
            فعال‌سازی افزونه در وردپرس
          </button>
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'overview' })}
            className="px-4 py-2.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors cursor-pointer"
          >
            بازگشت به نمای کلی
          </button>
        </div>
      )}

      {module.state === 'not_installed' && (
        <div className="pt-5 border-t border-slate-100 space-y-4">
          <h3 className="text-sm font-bold text-slate-900">راهنمای نصب دستی افزونه در وردپرس</h3>
          <ol className="list-decimal pr-5 space-y-2 text-sm text-slate-600 leading-7">
            <li>
              فایل <code className="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded">{module.pluginSlug}.zip</code> را از بخش «بسته افزونه‌های وردپرس» دانلود کنید.
            </li>
            <li>در پیشخوان وردپرس به مسیر «افزونه‌ها ← افزودن افزونه تازه ← بارگذاری افزونه» بروید.</li>
            <li>فایل ZIP را بارگذاری، نصب و فعال کنید؛ سپس به همین داشبورد بازگردید.</li>
          </ol>
          <div className="flex flex-wrap items-center gap-3 pt-2">
            <a
              href={`/api/plugins/${module.pluginSlug}/download`}
              className="px-4 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors inline-flex items-center"
            >
              دانلود {module.pluginSlug}.zip
            </a>
            <button
              type="button"
              onClick={() => onNavigate({ kind: 'settings' })}
              className="px-4 py-2.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors cursor-pointer"
            >
              تغییر وضعیت شبیه‌سازی در تنظیمات
            </button>
          </div>
        </div>
      )}

      {(module.state === 'incompatible' || module.state === 'error') && (
        <div className="pt-4 border-t border-slate-100 flex flex-wrap items-center gap-3">
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'settings' })}
            className="px-4 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer"
          >
            بررسی وضعیت سیستم و شبیه‌ساز
          </button>
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'overview' })}
            className="px-4 py-2.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors cursor-pointer"
          >
            بازگشت به نمای کلی
          </button>
        </div>
      )}
    </section>
  );
}
