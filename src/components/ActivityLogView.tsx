import { useState } from 'react';
import { Search, Trash2 } from 'lucide-react';
import type { ActivityLogEntry, ActivityStatus } from '../types/storepilot';
import { EVENT_LABELS } from '../utils/telegramFormat';

interface ActivityLogViewProps {
  logs: ActivityLogEntry[];
  onClearLogs: () => void;
}

export function ActivityLogView({ logs, onClearLogs }: ActivityLogViewProps) {
  const [statusFilter, setStatusFilter] = useState<'all' | ActivityStatus>('all');
  const [searchOrder, setSearchOrder] = useState('');
  const [confirmClear, setConfirmClear] = useState(false);

  const filtered = logs.filter((entry) => {
    if (statusFilter !== 'all' && entry.status !== statusFilter) {
      return false;
    }
    if (searchOrder.trim() !== '') {
      const needle = searchOrder.trim().replace('#', '');
      const idStr = entry.objectId ? String(entry.objectId) : '';
      const eventLabel = EVENT_LABELS[entry.eventType] ?? entry.eventType;
      if (!idStr.includes(needle) && !eventLabel.includes(needle)) {
        return false;
      }
    }
    return true;
  });

  const handleClear = () => {
    if (!confirmClear) {
      setConfirmClear(true);
      return;
    }
    onClearLogs();
    setConfirmClear(false);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-slate-900">گزارش رویدادها و ارسال اعلان‌ها</h2>
          <p className="text-sm text-slate-500 mt-1">
            جدول یکپارچه <code className="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded">wp_storepilot_activity_log</code> — بدون ذخیره توکن یا اطلاعات شخصی مشتریان.
          </p>
        </div>

        {logs.length > 0 && (
          <div className="flex items-center gap-2">
            {confirmClear && (
              <button
                type="button"
                onClick={() => setConfirmClear(false)}
                className="px-3 py-2 text-xs font-medium text-slate-600 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 cursor-pointer"
              >
                انصراف
              </button>
            )}
            <button
              type="button"
              onClick={handleClear}
              className={`px-4 py-2 text-xs font-semibold rounded-lg border inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                confirmClear
                  ? 'bg-rose-600 border-rose-600 text-white hover:bg-rose-700'
                  : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'
              }`}
            >
              <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
              <span>{confirmClear ? 'تایید پاکسازی همه گزارش‌ها' : 'پاکسازی گزارش‌ها'}</span>
            </button>
          </div>
        )}
      </div>

      {/* Filter Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="inline-flex items-center gap-1 p-1 bg-slate-100 rounded-lg">
          {(
            [
              { id: 'all', label: 'همه' },
              { id: 'sent', label: 'ارسال موفق' },
              { id: 'retrying', label: 'تلاش مجدد' },
              { id: 'failed', label: 'ناموفق' },
            ] as const
          ).map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setStatusFilter(item.id)}
              className={`px-3 py-1.5 text-xs font-medium rounded-md transition-colors whitespace-nowrap cursor-pointer ${
                statusFilter === item.id
                  ? 'bg-white text-slate-900 shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              {item.label}
            </button>
          ))}
        </div>

        <div className="relative w-full sm:w-64">
          <Search
            className="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"
            aria-hidden="true"
          />
          <input
            type="text"
            value={searchOrder}
            onChange={(e) => setSearchOrder(e.target.value)}
            placeholder="جستجو با شماره سفارش یا رویداد..."
            className="w-full pr-9 pl-3 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-indigo-600"
          />
        </div>
      </div>

      {/* Table Container */}
      <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
        {filtered.length === 0 ? (
          <div className="px-6 py-14 text-center text-sm text-slate-500">
            {logs.length === 0
              ? 'هنوز هیچ رویدادی ثبت نشده است. با ارسال پیام آزمایشی یا اجرای رویداد سفارش در بخش تلگرام، گزارش‌ها اینجا ثبت می‌شوند.'
              : 'موردی مطابق با فیلتر انتخاب‌شده یافت نشد.'}
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-right text-sm">
              <thead>
                <tr className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500 font-semibold">
                  <th className="py-3 px-4">ماژول</th>
                  <th className="py-3 px-4">نوع رویداد</th>
                  <th className="py-3 px-4">شناسه مرتبط</th>
                  <th className="py-3 px-4">وضعیت</th>
                  <th className="py-3 px-4">تعداد تلاش</th>
                  <th className="py-3 px-4">تاریخ و ساعت</th>
                  <th className="py-3 px-4">خلاصه خطا / نتیجه</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filtered.map((row) => (
                  <tr key={row.id} className="hover:bg-slate-50/70 transition-colors">
                    <td className="py-3 px-4 font-mono text-xs text-slate-500">{row.moduleId}</td>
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
                            ? 'تلاش مجدد'
                            : row.status === 'failed'
                              ? 'ناموفق'
                              : 'اطلاع'}
                      </span>
                    </td>
                    <td className="py-3 px-4 font-mono tabular-nums text-slate-600">{row.attempts}</td>
                    <td className="py-3 px-4 font-mono text-xs tabular-nums-ltr text-slate-500">
                      {row.createdAt}
                    </td>
                    <td className="py-3 px-4 text-xs text-slate-600 max-w-md">
                      {row.errorSummary || '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}
