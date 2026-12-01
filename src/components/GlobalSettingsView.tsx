import { useState } from 'react';
import type {
  CoreSettingsState,
  ModuleId,
  ModuleLifecycleState,
  ModuleRecord,
} from '../types/storepilot';

interface GlobalSettingsViewProps {
  coreSettings: CoreSettingsState;
  modules: ModuleRecord[];
  onSaveCoreSettings: (next: CoreSettingsState) => void;
  onChangeModuleState: (id: ModuleId, state: ModuleLifecycleState) => void;
}

const STATE_OPTIONS: Array<{ value: ModuleLifecycleState; label: string }> = [
  { value: 'active', label: 'فعال (Active)' },
  { value: 'inactive', label: 'نصب‌شده ولی غیرفعال (Inactive)' },
  { value: 'not_installed', label: 'نصب نشده (Not Installed)' },
  { value: 'incompatible', label: 'نسخه ناسازگار (Incompatible)' },
  { value: 'error', label: 'خطای اتصال به هسته (Error)' },
];

export function GlobalSettingsView({
  coreSettings,
  modules,
  onSaveCoreSettings,
  onChangeModuleState,
}: GlobalSettingsViewProps) {
  const [storeDisplayName, setStoreDisplayName] = useState(coreSettings.storeDisplayName);
  const [logRetentionDays, setLogRetentionDays] = useState(coreSettings.logRetentionDays);
  const [logMaxRows, setLogMaxRows] = useState(coreSettings.logMaxRows);
  const [showWcNotice, setShowWcNotice] = useState(coreSettings.showWcNotice);

  const [acEnabled, setAcEnabled] = useState(coreSettings.actionCenter.enabled);
  const [weightCritical, setWeightCritical] = useState(coreSettings.actionCenter.healthWeightCritical);
  const [weightWarning, setWeightWarning] = useState(coreSettings.actionCenter.healthWeightWarning);
  const [weightInfo, setWeightInfo] = useState(coreSettings.actionCenter.healthWeightInfo);
  const [retentionResolvedDays, setRetentionResolvedDays] = useState(
    coreSettings.actionCenter.retentionResolvedDays
  );

  const [savedFeedback, setSavedFeedback] = useState(false);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    onSaveCoreSettings({
      ...coreSettings,
      storeDisplayName: storeDisplayName.trim() || 'فروشگاه آنلاین نمونه',
      logRetentionDays: Math.max(7, Math.min(365, Number(logRetentionDays) || 30)),
      logMaxRows: Math.max(100, Math.min(5000, Number(logMaxRows) || 1000)),
      showWcNotice,
      actionCenter: {
        enabled: acEnabled,
        healthWeightCritical: Math.max(1, Math.min(50, Number(weightCritical) || 10)),
        healthWeightWarning: Math.max(1, Math.min(30, Number(weightWarning) || 4)),
        healthWeightInfo: Math.max(0, Math.min(10, Number(weightInfo) || 1)),
        retentionResolvedDays: Math.max(7, Math.min(365, Number(retentionResolvedDays) || 90)),
      },
    });
    setSavedFeedback(true);
    window.setTimeout(() => setSavedFeedback(false), 3000);
  };

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {/* Global Platform & Action Center Settings */}
        <section className="xl:col-span-7 bg-white border border-slate-200 rounded-xl p-6 space-y-5">
          <div>
            <h2 className="text-lg font-bold text-slate-900">تنظیمات عمومی پلتفرم و مرکز اقدامات</h2>
            <p className="text-sm text-slate-500 mt-1">
              تنظیمات مشترک StorePilot Core و وزن‌دهی امتیاز سلامت فروشگاه در مرکز اقدامات؛ تنظیمات هر ماژول مستقل داخل همان ماژول نگهداری می‌شود.
            </p>
          </div>

          {savedFeedback && (
            <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-medium">
              تنظیمات عمومی و مرکز اقدامات با موفقیت ذخیره شد.
            </div>
          )}

          <form onSubmit={handleSubmit} className="space-y-5">
            <div className="space-y-1.5">
              <label htmlFor="core-store-name" className="text-sm font-semibold text-slate-800">
                نام نمایشی فروشگاه در داشبورد و پیام‌ها
              </label>
              <input
                id="core-store-name"
                type="text"
                value={storeDisplayName}
                onChange={(e) => setStoreDisplayName(e.target.value)}
                className="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <label htmlFor="core-retention" className="text-sm font-semibold text-slate-800">
                  مدت نگهداری گزارش رویدادها (روز)
                </label>
                <input
                  id="core-retention"
                  type="number"
                  min={7}
                  max={365}
                  value={logRetentionDays}
                  onChange={(e) => setLogRetentionDays(Number(e.target.value))}
                  className="w-full px-3.5 py-2.5 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>

              <div className="space-y-1.5">
                <label htmlFor="core-max-rows" className="text-sm font-semibold text-slate-800">
                  حداکثر رکوردهای گزارش
                </label>
                <input
                  id="core-max-rows"
                  type="number"
                  min={100}
                  max={5000}
                  value={logMaxRows}
                  onChange={(e) => setLogMaxRows(Number(e.target.value))}
                  className="w-full px-3.5 py-2.5 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>
            </div>

            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={showWcNotice}
                onChange={(e) => setShowWcNotice(e.target.checked)}
                className="w-4 h-4 rounded border-slate-300 text-indigo-600"
              />
              <span className="text-sm text-slate-700">
                نمایش هشدار نبود ووکامرس در صفحه افزونه‌های وردپرس
              </span>
            </label>

            {/* Native Action Center Settings */}
            <div className="pt-5 border-t border-slate-200 space-y-4">
              <div>
                <h3 className="text-sm font-bold text-slate-900">تنظیمات مرکز اقدامات (Action Center)</h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  کنترل دریافت رویداد از ماژول‌ها و وزن هر سطح اهمیت در محاسبه امتیاز سلامت فروشگاه (۰ تا ۱۰۰).
                </p>
              </div>

              <label className="flex items-center gap-2.5 cursor-pointer">
                <input
                  type="checkbox"
                  checked={acEnabled}
                  onChange={(e) => setAcEnabled(e.target.checked)}
                  className="w-4 h-4 rounded border-slate-300 text-indigo-600"
                />
                <span className="text-sm text-slate-700">
                  ثبت خودکار رویدادهای جدید در مرکز اقدامات فعال باشد
                </span>
              </label>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div className="space-y-1.5">
                  <label htmlFor="ac-w-crit" className="text-xs font-semibold text-slate-800">
                    وزن کسر امتیاز «فوری»
                  </label>
                  <input
                    id="ac-w-crit"
                    type="number"
                    min={1}
                    max={50}
                    value={weightCritical}
                    onChange={(e) => setWeightCritical(Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  />
                </div>

                <div className="space-y-1.5">
                  <label htmlFor="ac-w-warn" className="text-xs font-semibold text-slate-800">
                    وزن کسر امتیاز «نیازمند بررسی»
                  </label>
                  <input
                    id="ac-w-warn"
                    type="number"
                    min={1}
                    max={30}
                    value={weightWarning}
                    onChange={(e) => setWeightWarning(Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  />
                </div>

                <div className="space-y-1.5">
                  <label htmlFor="ac-w-info" className="text-xs font-semibold text-slate-800">
                    وزن کسر امتیاز «اطلاع‌رسانی»
                  </label>
                  <input
                    id="ac-w-info"
                    type="number"
                    min={0}
                    max={10}
                    value={weightInfo}
                    onChange={(e) => setWeightInfo(Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                  />
                </div>
              </div>

              <div className="space-y-1.5 max-w-xs">
                <label htmlFor="ac-retention" className="text-xs font-semibold text-slate-800">
                  مدت نگهداری سوابق موارد حل‌شده (روز)
                </label>
                <input
                  id="ac-retention"
                  type="number"
                  min={7}
                  max={365}
                  value={retentionResolvedDays}
                  onChange={(e) => setRetentionResolvedDays(Number(e.target.value))}
                  className="w-full px-3 py-2 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
                />
              </div>
            </div>

            <div className="pt-2">
              <button
                type="submit"
                className="px-5 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer"
              >
                ذخیره تنظیمات عمومی و مرکز اقدامات
              </button>
            </div>
          </form>
        </section>

        {/* System Information */}
        <section className="xl:col-span-5 bg-white border border-slate-200 rounded-xl p-6 space-y-4">
          <div>
            <h2 className="text-lg font-bold text-slate-900">اطلاعات فنی سیستم</h2>
            <p className="text-xs text-slate-500 mt-1">وضعیت سازگاری محیط وردپرس، جداول دیتابیس و ووکامرس</p>
          </div>

          <dl className="divide-y divide-slate-100 text-sm">
            {[
              { label: 'نسخه هسته StorePilot', value: '1.1.0', mono: true },
              { label: 'نسخه وردپرس هدف', value: '6.2+ / 6.7', mono: true },
              { label: 'نسخه PHP هدف', value: '7.4+ / 8.2', mono: true },
              {
                label: 'وضعیت ووکامرس',
                value: coreSettings.wcActive ? 'فعال (نسخه 9.4)' : 'غیرفعال',
              },
              {
                label: 'ذخیره‌سازی سفارش‌ها (HPOS)',
                value: coreSettings.wcActive
                  ? coreSettings.hposEnabled
                    ? 'فعال (سازگار)'
                    : 'حالت کلاسیک (سازگار)'
                  : 'نامشخص',
              },
              { label: 'جدول مشکلات مرکز اقدامات', value: 'wp_storepilot_issues', mono: true },
              { label: 'جدول تاریخچه تغییرات', value: 'wp_storepilot_issue_logs', mono: true },
              { label: 'جدول گزارش رویدادها', value: 'wp_storepilot_activity_log', mono: true },
              { label: 'صف اسکن پس‌زمینه کاتالوگ', value: 'Action Scheduler + WP-Cron' },
              { label: 'رمزنگاری توکن تلگرام', value: 'AES-256-GCM + wp-config' },
            ].map((row) => (
              <div key={row.label} className="py-2.5 flex items-center justify-between gap-4">
                <dt className="text-slate-500 text-xs">{row.label}</dt>
                <dd
                  className={`font-semibold text-slate-900 text-xs ${
                    row.mono ? 'font-mono tabular-nums-ltr' : ''
                  }`}
                >
                  {row.value}
                </dd>
              </div>
            ))}
          </dl>
        </section>
      </div>

      {/* Interactive WordPress Module Lifecycle Simulator */}
      <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-5">
        <div className="flex flex-wrap items-end justify-between gap-4 pb-4 border-b border-slate-100">
          <div>
            <h2 className="text-lg font-bold text-slate-900">شبیه‌ساز چرخه حیات افزونه‌ها و ووکامرس</h2>
            <p className="text-sm text-slate-500 mt-1">
              وضعیت نصب و فعال‌سازی هر افزونه یا ووکامرس را تغییر دهید تا استقلال ماژول‌ها و واکنش هسته StorePilot Core را ببینید.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-4">
            <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={coreSettings.wcActive}
                onChange={(e) =>
                  onSaveCoreSettings({ ...coreSettings, wcActive: e.target.checked })
                }
                className="w-4 h-4 rounded border-slate-300 text-indigo-600"
              />
              <span>ووکامرس فعال است</span>
            </label>
            <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={coreSettings.hposEnabled}
                onChange={(e) =>
                  onSaveCoreSettings({ ...coreSettings, hposEnabled: e.target.checked })
                }
                className="w-4 h-4 rounded border-slate-300 text-indigo-600"
              />
              <span>HPOS فعال است</span>
            </label>
          </div>
        </div>

        <div className="divide-y divide-slate-100">
          {modules.map((mod) => (
            <div
              key={mod.id}
              className="py-3.5 flex flex-wrap items-center justify-between gap-4"
            >
              <div>
                <p className="text-sm font-bold text-slate-900">{mod.name}</p>
                <p className="text-xs font-mono text-slate-500 mt-0.5">{mod.pluginFile}</p>
              </div>
              <select
                aria-label={`وضعیت افزونه ${mod.name}`}
                value={mod.state}
                onChange={(e) =>
                  onChangeModuleState(mod.id, e.target.value as ModuleLifecycleState)
                }
                className="px-3 py-2 text-xs font-medium bg-white border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:border-indigo-600"
              >
                {STATE_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </div>
          ))}
        </div>
      </section>
    </div>
  );
}
