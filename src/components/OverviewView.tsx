import { Calendar, MessageSquare, Send } from 'lucide-react';
import type { ActiveTab, ActivityLogEntry, ModuleId, ModuleRecord } from '../types/storepilot';
import { EVENT_LABELS, getModuleStateLabel } from '../utils/telegramFormat';

interface OverviewViewProps {
  modules: ModuleRecord[];
  wcActive: boolean;
  logs: ActivityLogEntry[];
  onNavigate: (tab: ActiveTab) => void;
  onActivateModule: (id: ModuleId) => void;
}

function ModuleIcon({ id }: { id: ModuleId }) {
  if (id === 'telegram') {
    return <Send className="w-5 h-5 text-indigo-600" aria-hidden="true" />;
  }
  if (id === 'content') {
    return <Calendar className="w-5 h-5 text-slate-600" aria-hidden="true" />;
  }
  return <MessageSquare className="w-5 h-5 text-slate-600" aria-hidden="true" />;
}

export function OverviewView({
  modules,
  wcActive,
  logs,
  onNavigate,
  onActivateModule,
}: OverviewViewProps) {
  const totalModules = modules.length;
  const activeOperational = modules.filter((m) => m.state === 'active' && !m.isComingSoon).length;
  const needsAction = modules.filter(
    (m) => m.state === 'not_installed' || m.state === 'inactive'
  ).length;
  const recentLogs = logs.slice(0, 6);

  return (
    <div className="space-y-8">
      {/* Real-Data Overview KPI Strip */}
      <section aria-label="خلاصه وضعیت سیستم" className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1.5">
          <span className="text-xs font-medium text-slate-500">کل ابزارها</span>
          <strong className="text-2xl font-bold text-slate-900 font-mono tabular-nums">
            {totalModules}
          </strong>
          <span className="text-xs text-slate-500">ابزارهای تعریف‌شده در پلتفرم</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1.5">
          <span className="text-xs font-medium text-slate-500">ابزارهای فعال</span>
          <strong className="text-2xl font-bold text-slate-900 font-mono tabular-nums">
            {activeOperational}
          </strong>
          <span className="text-xs text-slate-500">آماده اجرا در فروشگاه</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1.5">
          <span className="text-xs font-medium text-slate-500">نیازمند نصب یا فعال‌سازی</span>
          <strong className="text-2xl font-bold text-slate-900 font-mono tabular-nums">
            {needsAction}
          </strong>
          <span className="text-xs text-slate-500">ابزارهای آماده افزودن به داشبورد</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col gap-1.5">
          <span className="text-xs font-medium text-slate-500">وضعیت اتصال فروشگاه</span>
          <strong
            className={`text-xl font-bold ${
              wcActive ? 'text-emerald-700' : 'text-amber-700'
            }`}
          >
            {wcActive ? 'متصل به ووکامرس' : 'نیاز به ووکامرس'}
          </strong>
          <span className="text-xs text-slate-500">
            {wcActive ? 'سفارش‌ها و موجودی قابل رصد هستند' : 'ووکامرس در محیط فعال نیست'}
          </span>
        </article>
      </section>

      {/* Modules Section */}
      <section className="space-y-4">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 className="text-lg font-bold text-slate-900">ابزارهای مدیریت فروشگاه</h2>
            <p className="text-sm text-slate-500 mt-1">
              هر بخش به‌صورت افزونه مستقل وردپرس نصب می‌شود و از طریق قرارداد مرکزی در همین داشبورد نمایش داده می‌شود.
            </p>
          </div>
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'packages' })}
            className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0 cursor-pointer"
          >
            دریافت بسته ZIP افزونه‌ها
          </button>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
          {modules.map((mod) => {
            const stateLabel = getModuleStateLabel(mod.state, mod.isComingSoon);
            const stateTone =
              mod.state === 'active' && !mod.isComingSoon
                ? 'text-emerald-700'
                : mod.state === 'inactive' || mod.state === 'incompatible'
                  ? 'text-amber-700'
                  : mod.state === 'error'
                    ? 'text-rose-700'
                    : 'text-slate-500';

            return (
              <article
                key={mod.id}
                className="bg-white border border-slate-200 rounded-xl p-6 flex flex-col justify-between gap-5"
              >
                <div className="space-y-3">
                  <div className="flex items-center justify-between gap-3">
                    <div className="w-10 h-10 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-center shrink-0">
                      <ModuleIcon id={mod.id} />
                    </div>
                    <div className="flex items-center gap-2 text-xs text-slate-500">
                      <span className={`font-semibold ${stateTone}`}>{stateLabel}</span>
                      <span aria-hidden="true">·</span>
                      <span className="font-mono tabular-nums">v{mod.version}</span>
                    </div>
                  </div>

                  <div>
                    <h3 className="text-base font-bold text-slate-900">{mod.name}</h3>
                    <p className="text-sm text-slate-600 leading-7 mt-1.5">{mod.description}</p>
                  </div>
                </div>

                <div className="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                  {mod.state === 'active' && !mod.isComingSoon ? (
                    <button
                      type="button"
                      onClick={() => onNavigate({ kind: 'module', moduleId: mod.id })}
                      className="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                    >
                      مدیریت تنظیمات
                    </button>
                  ) : mod.state === 'active' && mod.isComingSoon ? (
                    <button
                      type="button"
                      onClick={() => onNavigate({ kind: 'module', moduleId: mod.id })}
                      className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                    >
                      مشاهده جزئیات فاز بعدی
                    </button>
                  ) : mod.state === 'inactive' ? (
                    <button
                      type="button"
                      onClick={() => onActivateModule(mod.id)}
                      className="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                    >
                      فعال‌سازی افزونه
                    </button>
                  ) : mod.isComingSoon ? (
                    <span className="text-xs font-medium text-slate-500">
                      در فازهای بعدی ارائه می‌شود
                    </span>
                  ) : (
                    <button
                      type="button"
                      onClick={() => onNavigate({ kind: 'module', moduleId: mod.id })}
                      className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                    >
                      راهنمای نصب
                    </button>
                  )}

                  <span className="text-xs text-slate-400 whitespace-nowrap">
                    {mod.isComingSoon ? 'غيرفعال در فاز ۱' : 'عملیاتی در فاز ۱'}
                  </span>
                </div>
              </article>
            );
          })}
        </div>
      </section>

      {/* Unified Recent Activity Section (Real Events Only — Zero Fabricated Logs) */}
      <section className="space-y-4">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 className="text-lg font-bold text-slate-900">فعالیت‌های اخیر فروشگاه</h2>
            <p className="text-sm text-slate-500 mt-1">
              رویدادهای واقعی ثبت‌شده از ارسال اعلان‌ها و آزمایش اتصال (هیچ داده ساختگی نمایش داده نمی‌شود).
            </p>
          </div>
          <button
            type="button"
            onClick={() => onNavigate({ kind: 'activity' })}
            className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0 cursor-pointer"
          >
            مشاهده همه گزارش‌ها
          </button>
        </div>

        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {recentLogs.length === 0 ? (
            <div className="px-6 py-12 text-center space-y-3">
              <p className="text-sm text-slate-600 max-w-xl mx-auto leading-7">
                هنوز هیچ رویدادی ثبت نشده است. وارد بخش «اتصال به تلگرام» شوید، یک پیام آزمایشی ارسال کنید یا یک سفارش آزمایشی ووکامرس ثبت کنید تا گزارش تحویل در اینجا ظاهر شود.
              </p>
              <button
                type="button"
                onClick={() => onNavigate({ kind: 'module', moduleId: 'telegram' })}
                className="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer"
              >
                رفتن به اتصال فروشگاه به تلگرام
              </button>
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-right text-sm">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500 font-semibold">
                    <th className="py-3 px-4">نوع رویداد</th>
                    <th className="py-3 px-4">شناسه مرتبط</th>
                    <th className="py-3 px-4">وضعیت تحویل</th>
                    <th className="py-3 px-4">تلاش</th>
                    <th className="py-3 px-4">زمان ثبت</th>
                    <th className="py-3 px-4">توضیحات</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {recentLogs.map((row) => (
                    <tr key={row.id} className="hover:bg-slate-50/70 transition-colors">
                      <td className="py-3 px-4 font-medium text-slate-900">
                        {EVENT_LABELS[row.eventType] ?? row.eventType}
                      </td>
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-600">
                        {row.objectId ? `#${row.objectId}` : '—'}
                      </td>
                      <td className="py-3 px-4">
                        <span
                          className={`text-xs font-semibold ${
                            row.status === 'sent'
                              ? 'text-emerald-700'
                              : row.status === 'retrying'
                                ? 'text-amber-700'
                                : row.status === 'failed'
                                  ? 'text-rose-700'
                                  : 'text-slate-600'
                          }`}
                        >
                          {row.status === 'sent'
                            ? 'ارسال موفق'
                            : row.status === 'retrying'
                              ? 'در صف تلاش مجدد'
                              : row.status === 'failed'
                                ? 'ناموفق'
                                : 'ثبت‌شده'}
                        </span>
                      </td>
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-600">
                        {row.attempts}
                      </td>
                      <td className="py-3 px-4 font-mono text-xs tabular-nums-ltr text-slate-500">
                        {row.createdAt}
                      </td>
                      <td className="py-3 px-4 text-xs text-slate-600 max-w-xs truncate">
                        {row.errorSummary || '—'}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </section>
    </div>
  );
}
