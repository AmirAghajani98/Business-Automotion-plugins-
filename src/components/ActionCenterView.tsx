import { useMemo, useState } from 'react';
import {
  AlertCircle,
  AlertTriangle,
  CheckCircle2,
  ClipboardCheck,
  Clock,
  ExternalLink,
  History,
  Info,
  RefreshCw,
  Search,
  X,
} from 'lucide-react';
import type {
  ActionCenterIssue,
  ActionCenterSettingsState,
  ActiveTab,
  IssueSeverity,
  IssueStatus,
} from '../types/storepilot';
import {
  SEVERITY_LABELS,
  SOURCE_LABELS,
  STATUS_LABELS,
  computeStoreHealthScore,
  countIssueStats,
  filterAndSortIssues,
} from '../utils/actionCenterEngine';

interface ActionCenterViewProps {
  issues: ActionCenterIssue[];
  settings: ActionCenterSettingsState;
  initialSourceFilter?: string;
  onTransitionStatus: (issueId: number, nextStatus: IssueStatus, note?: string) => void;
  onBulkTransition: (issueIds: number[], nextStatus: IssueStatus) => void;
  onEditProduct: (productId: number) => void;
  onRecheckProduct: (productId: number) => void;
  onNavigate: (tab: ActiveTab) => void;
}

function formatDateTime(iso: string): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString('fa-IR', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function SeverityIcon({ severity }: { severity: IssueSeverity }) {
  if (severity === 'critical') {
    return <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" aria-hidden="true" />;
  }
  if (severity === 'warning') {
    return <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true" />;
  }
  return <Info className="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true" />;
}

export function ActionCenterView({
  issues,
  settings,
  initialSourceFilter = 'all',
  onTransitionStatus,
  onBulkTransition,
  onEditProduct,
  onRecheckProduct,
  onNavigate,
}: ActionCenterViewProps) {
  const [severityFilter, setSeverityFilter] = useState<IssueSeverity | 'all'>('all');
  const [statusFilter, setStatusFilter] = useState<IssueStatus | 'active' | 'all'>('active');
  const [sourceFilter, setSourceFilter] = useState<string>(initialSourceFilter);
  const [dateRange, setDateRange] = useState<'all' | 'today' | '7d' | '30d'>('all');
  const [sortBy, setSortBy] = useState<'priority' | 'newest' | 'oldest'>('priority');
  const [search, setSearch] = useState('');

  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [pendingBulkAction, setPendingBulkAction] = useState<IssueStatus | null>(null);
  const [selectedIssueId, setSelectedIssueId] = useState<number | null>(null);

  const stats = useMemo(() => countIssueStats(issues), [issues]);
  const health = useMemo(() => computeStoreHealthScore(issues, settings), [issues, settings]);

  const filteredIssues = useMemo(
    () =>
      filterAndSortIssues(issues, {
        severity: severityFilter,
        status: statusFilter,
        source: sourceFilter,
        dateRange,
        search,
        sortBy,
      }),
    [issues, severityFilter, statusFilter, sourceFilter, dateRange, search, sortBy]
  );

  const selectedIssue = useMemo(
    () => issues.find((i) => i.id === selectedIssueId) ?? null,
    [issues, selectedIssueId]
  );

  const visibleIds = filteredIssues.map((i) => i.id);
  const allVisibleSelected =
    visibleIds.length > 0 && visibleIds.every((id) => selectedIds.includes(id));

  const toggleSelectAll = () => {
    if (allVisibleSelected) {
      setSelectedIds([]);
    } else {
      setSelectedIds(visibleIds);
    }
    setPendingBulkAction(null);
  };

  const toggleSelectOne = (id: number) => {
    setSelectedIds((prev) =>
      prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]
    );
    setPendingBulkAction(null);
  };

  const confirmBulkAction = () => {
    if (!pendingBulkAction || selectedIds.length === 0) return;
    onBulkTransition(selectedIds, pendingBulkAction);
    setSelectedIds([]);
    setPendingBulkAction(null);
  };

  const availableSources = useMemo(() => {
    const set = new Set<string>(['catalog_checker', 'telegram', 'core']);
    for (const issue of issues) set.add(issue.source);
    return Array.from(set);
  }, [issues]);

  return (
    <div className="space-y-6">
      {!settings.enabled && (
        <div
          role="alert"
          className="p-4 rounded-xl bg-amber-50 border border-amber-200 text-sm text-amber-900"
        >
          ثبت رویدادهای جدید در مرکز اقدامات از طریق «تنظیمات عمومی» موقتاً غیرفعال شده است. موارد قبلی همچنان قابل مشاهده و مدیریت هستند.
        </div>
      )}

      {/* Store Health Score Card */}
      <section
        aria-label="امتیاز سلامت فروشگاه"
        className="bg-white border border-slate-200 rounded-xl p-6 space-y-4"
      >
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div className="space-y-1 max-w-2xl">
            <h2 className="text-lg font-bold text-slate-900">امتیاز سلامت فروشگاه</h2>
            <p className="text-xs text-slate-500 leading-6">
              این امتیاز یک شاخص عملیاتی بر اساس مشکلات فعال شناسایی‌شده در فروشگاه است (فوری: کسر{' '}
              <span className="font-mono tabular-nums">{settings.healthWeightCritical}</span>، نیازمند بررسی: کسر{' '}
              <span className="font-mono tabular-nums">{settings.healthWeightWarning}</span>، اطلاع‌رسانی: کسر{' '}
              <span className="font-mono tabular-nums">{settings.healthWeightInfo}</span>) و به معنای گزارش فروش یا درآمد نیست.
            </p>
          </div>
          <div className="text-left shrink-0">
            <div className="flex items-baseline gap-1.5 justify-end">
              <strong
                className={`text-3xl font-bold font-mono tabular-nums ${
                  health.tone === 'success'
                    ? 'text-emerald-700'
                    : health.tone === 'warning'
                      ? 'text-amber-700'
                      : 'text-rose-700'
                }`}
              >
                {health.score}
              </strong>
              <span className="text-sm text-slate-400 font-mono">/ 100</span>
            </div>
            <p
              className={`text-xs font-semibold mt-0.5 ${
                health.tone === 'success'
                  ? 'text-emerald-700'
                  : health.tone === 'warning'
                    ? 'text-amber-700'
                    : 'text-rose-700'
              }`}
            >
              {health.label}
            </p>
          </div>
        </div>

        <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
          <div
            className={`h-full rounded-full transition-all duration-300 ${
              health.tone === 'success'
                ? 'bg-emerald-600'
                : health.tone === 'warning'
                  ? 'bg-amber-500'
                  : 'bg-rose-600'
            }`}
            style={{ width: `${health.score}%` }}
          />
        </div>
      </section>

      {/* 6 Operational KPI Summary Cards */}
      <section
        aria-label="آمار مشکلات مرکز اقدامات"
        className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3.5"
      >
        <article className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col gap-1">
          <span className="text-xs font-medium text-slate-500">مشکلات فعال</span>
          <strong className="text-2xl font-bold text-slate-900 font-mono tabular-nums">
            {stats.active}
          </strong>
          <span className="text-[11px] text-slate-400">از {stats.total} مورد کل</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col gap-1">
          <span className="text-xs font-medium text-slate-500">فوری</span>
          <strong className="text-2xl font-bold text-rose-700 font-mono tabular-nums">
            {stats.critical}
          </strong>
          <span className="text-[11px] text-slate-400">اولویت بالا</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col gap-1">
          <span className="text-xs font-medium text-slate-500">نیازمند بررسی</span>
          <strong className="text-2xl font-bold text-amber-700 font-mono tabular-nums">
            {stats.warning}
          </strong>
          <span className="text-[11px] text-slate-400">اصلاح توصیه‌شده</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col gap-1">
          <span className="text-xs font-medium text-slate-500">اطلاع‌رسانی</span>
          <strong className="text-2xl font-bold text-indigo-700 font-mono tabular-nums">
            {stats.info}
          </strong>
          <span className="text-[11px] text-slate-400">بهبود کیفیت</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col gap-1">
          <span className="text-xs font-medium text-slate-500">در حال پیگیری</span>
          <strong className="text-2xl font-bold text-slate-800 font-mono tabular-nums">
            {stats.inProgress}
          </strong>
          <span className="text-[11px] text-slate-400">در دست اقدام</span>
        </article>

        <article className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col gap-1">
          <span className="text-xs font-medium text-slate-500">برطرف شده</span>
          <strong className="text-2xl font-bold text-emerald-700 font-mono tabular-nums">
            {stats.resolved}
          </strong>
          <span className="text-[11px] text-slate-400">تاریخچه محفوظ است</span>
        </article>
      </section>

      {/* Filters, Search & Sort Controls */}
      <section className="bg-white border border-slate-200 rounded-xl p-4 space-y-4">
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
          <div className="relative lg:col-span-2">
            <Search
              className="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"
              aria-hidden="true"
            />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="جستجو در عنوان مشکل یا نام محصول..."
              className="w-full pr-9 pl-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
            />
          </div>

          <select
            aria-label="فیلتر بر اساس سطح اهمیت"
            value={severityFilter}
            onChange={(e) => setSeverityFilter(e.target.value as IssueSeverity | 'all')}
            className="px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:border-indigo-600"
          >
            <option value="all">همه سطوح اهمیت</option>
            <option value="critical">فوری</option>
            <option value="warning">نیازمند بررسی</option>
            <option value="info">اطلاع‌رسانی</option>
          </select>

          <select
            aria-label="فیلتر بر اساس وضعیت"
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value as IssueStatus | 'active' | 'all')}
            className="px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:border-indigo-600"
          >
            <option value="active">موارد فعال (باز و در حال پیگیری)</option>
            <option value="all">همه وضعیت‌ها</option>
            <option value="open">باز</option>
            <option value="in_progress">در حال پیگیری</option>
            <option value="resolved">برطرف شده</option>
            <option value="dismissed">نادیده گرفته شده</option>
          </select>

          <select
            aria-label="فیلتر بر اساس منبع ماژول"
            value={sourceFilter}
            onChange={(e) => setSourceFilter(e.target.value)}
            className="px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:border-indigo-600"
          >
            <option value="all">همه منابع ماژول</option>
            {availableSources.map((src) => (
              <option key={src} value={src}>
                {SOURCE_LABELS[src] ?? src}
              </option>
            ))}
          </select>

          <select
            aria-label="مرتب‌سازی فهرست مشکلات"
            value={sortBy}
            onChange={(e) => setSortBy(e.target.value as 'priority' | 'newest' | 'oldest')}
            className="px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:border-indigo-600"
          >
            <option value="priority">مرتب‌سازی: اولویت اهمیت</option>
            <option value="newest">مرتب‌سازی: جدیدترین</option>
            <option value="oldest">مرتب‌سازی: قدیمی‌ترین</option>
          </select>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="text-slate-500">بازه زمانی:</span>
            {(
              [
                ['all', 'همه زمان‌ها'],
                ['today', 'امروز'],
                ['7d', '۷ روز اخیر'],
                ['30d', '۳۰ روز اخیر'],
              ] as const
            ).map(([val, label]) => (
              <button
                key={val}
                type="button"
                onClick={() => setDateRange(val)}
                className={`px-2.5 py-1 rounded-md font-medium transition-colors cursor-pointer ${
                  dateRange === val
                    ? 'bg-indigo-50 text-indigo-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100'
                }`}
              >
                {label}
              </button>
            ))}
          </div>

          {/* Bulk Actions with Safe Inline Confirmation */}
          {selectedIds.length > 0 && (
            <div className="flex flex-wrap items-center gap-2 text-xs">
              <span className="font-semibold text-slate-700 font-mono tabular-nums">
                {selectedIds.length} مورد انتخاب‌شده:
              </span>
              {pendingBulkAction ? (
                <div className="flex items-center gap-2 bg-amber-50 border border-amber-200 px-3 py-1 rounded-lg">
                  <span className="text-amber-900 font-medium">
                    تغییر وضعیت به «{STATUS_LABELS[pendingBulkAction]}»؟
                  </span>
                  <button
                    type="button"
                    onClick={confirmBulkAction}
                    className="px-2.5 py-1 bg-indigo-600 text-white rounded font-semibold hover:bg-indigo-700 cursor-pointer"
                  >
                    تایید
                  </button>
                  <button
                    type="button"
                    onClick={() => setPendingBulkAction(null)}
                    className="px-2.5 py-1 bg-white border border-slate-300 text-slate-700 rounded hover:bg-slate-50 cursor-pointer"
                  >
                    انصراف
                  </button>
                </div>
              ) : (
                <>
                  <button
                    type="button"
                    onClick={() => setPendingBulkAction('in_progress')}
                    className="px-2.5 py-1.5 bg-white border border-slate-300 text-slate-700 rounded-lg hover:bg-slate-50 font-medium cursor-pointer"
                  >
                    در حال پیگیری
                  </button>
                  <button
                    type="button"
                    onClick={() => setPendingBulkAction('resolved')}
                    className="px-2.5 py-1.5 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 font-medium cursor-pointer"
                  >
                    برطرف شده
                  </button>
                  <button
                    type="button"
                    onClick={() => setPendingBulkAction('dismissed')}
                    className="px-2.5 py-1.5 bg-white border border-slate-300 text-slate-600 rounded-lg hover:bg-slate-50 font-medium cursor-pointer"
                  >
                    نادیده گرفتن
                  </button>
                </>
              )}
            </div>
          )}
        </div>
      </section>

      {/* Main Master-Detail Layout */}
      <div className="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {/* Issues Table / List */}
        <section
          className={`${
            selectedIssue ? 'xl:col-span-7' : 'xl:col-span-12'
          } bg-white border border-slate-200 rounded-xl overflow-hidden`}
        >
          {issues.length === 0 ? (
            <div className="px-6 py-14 text-center space-y-3">
              <CheckCircle2 className="w-10 h-10 text-emerald-600 mx-auto" aria-hidden="true" />
              <h3 className="text-base font-bold text-slate-900">
                هیچ مشکلی در مرکز اقدامات ثبت نشده است
              </h3>
              <p className="text-sm text-slate-500 max-w-lg mx-auto leading-7">
                برای شناسایی خودکار مشکلات محصولات فروشگاه (مانند نبود تصویر، قیمت نامعتبر یا ناسازگاری موجودی)، ماژول «بررسی سلامت محصولات» را اجرا کنید.
              </p>
              <button
                type="button"
                onClick={() => onNavigate({ kind: 'module', moduleId: 'catalog_checker' })}
                className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer"
              >
                <ClipboardCheck className="w-4 h-4" aria-hidden="true" />
                <span>رفتن به بررسی سلامت محصولات</span>
              </button>
            </div>
          ) : filteredIssues.length === 0 ? (
            <div className="px-6 py-12 text-center space-y-2">
              <p className="text-sm font-medium text-slate-700">
                هیچ موردی با فیلترهای انتخاب‌شده یافت نشد.
              </p>
              <button
                type="button"
                onClick={() => {
                  setSeverityFilter('all');
                  setStatusFilter('all');
                  setSourceFilter('all');
                  setDateRange('all');
                  setSearch('');
                }}
                className="text-xs font-semibold text-indigo-600 hover:text-indigo-700 cursor-pointer"
              >
                پاک کردن همه فیلترها
              </button>
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-right text-sm">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500 font-semibold">
                    <th className="py-3 px-4 w-10">
                      <input
                        type="checkbox"
                        aria-label="انتخاب همه موارد قابل مشاهده"
                        checked={allVisibleSelected}
                        onChange={toggleSelectAll}
                        className="w-4 h-4 rounded border-slate-300 text-indigo-600"
                      />
                    </th>
                    <th className="py-3 px-4">اهمیت</th>
                    <th className="py-3 px-4">مشکل و اقدام پیشنهادی</th>
                    <th className="py-3 px-4">وضعیت</th>
                    <th className="py-3 px-4">منبع</th>
                    <th className="py-3 px-4">اقدام</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredIssues.map((issue) => {
                    const isSelected = selectedIssue?.id === issue.id;
                    const sevColor =
                      issue.severity === 'critical'
                        ? 'text-rose-700'
                        : issue.severity === 'warning'
                          ? 'text-amber-700'
                          : 'text-indigo-700';
                    const statusColor =
                      issue.status === 'resolved'
                        ? 'text-emerald-700'
                        : issue.status === 'in_progress'
                          ? 'text-indigo-700'
                          : issue.status === 'dismissed'
                            ? 'text-slate-400'
                            : 'text-slate-800';

                    return (
                      <tr
                        key={issue.id}
                        className={`transition-colors ${
                          isSelected ? 'bg-indigo-50/50' : 'hover:bg-slate-50/70'
                        }`}
                      >
                        <td className="py-3.5 px-4 align-top">
                          <input
                            type="checkbox"
                            aria-label={`انتخاب ${issue.title}`}
                            checked={selectedIds.includes(issue.id)}
                            onChange={() => toggleSelectOne(issue.id)}
                            className="w-4 h-4 rounded border-slate-300 text-indigo-600 mt-0.5"
                          />
                        </td>
                        <td className="py-3.5 px-4 align-top whitespace-nowrap">
                          <span className={`inline-flex items-center gap-1.5 text-xs font-semibold ${sevColor}`}>
                            <SeverityIcon severity={issue.severity} />
                            <span>{SEVERITY_LABELS[issue.severity]}</span>
                          </span>
                        </td>
                        <td className="py-3.5 px-4 align-top">
                          <button
                            type="button"
                            onClick={() => setSelectedIssueId(issue.id)}
                            className="text-right font-semibold text-slate-900 hover:text-indigo-700 cursor-pointer block"
                          >
                            {issue.title}
                          </button>
                          <p className="text-xs text-slate-500 mt-1 leading-5">
                            {issue.description}
                          </p>
                          <div className="flex flex-wrap items-center gap-2 mt-1.5 text-[11px] text-slate-400">
                            <span className="font-mono tabular-nums">
                              شناسه محصول #{issue.objectId}
                            </span>
                            <span aria-hidden="true">·</span>
                            <span>آخرین مشاهده: {formatDateTime(issue.lastSeen)}</span>
                          </div>
                        </td>
                        <td className="py-3.5 px-4 align-top whitespace-nowrap">
                          <span className={`text-xs font-semibold ${statusColor}`}>
                            {STATUS_LABELS[issue.status]}
                          </span>
                        </td>
                        <td className="py-3.5 px-4 align-top whitespace-nowrap text-xs text-slate-600">
                          {SOURCE_LABELS[issue.source] ?? issue.source}
                        </td>
                        <td className="py-3.5 px-4 align-top whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <button
                              type="button"
                              onClick={() => setSelectedIssueId(issue.id)}
                              className="px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors cursor-pointer"
                            >
                              جزئیات
                            </button>
                            {issue.objectType === 'product' && (
                              <button
                                type="button"
                                onClick={() => onEditProduct(issue.objectId)}
                                className="px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors cursor-pointer"
                              >
                                ویرایش محصول
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </section>

        {/* Issue Detail & Immutable Audit History Panel */}
        {selectedIssue && (
          <aside
            aria-label="جزئیات مشکل و تاریخچه تغییرات"
            className="xl:col-span-5 bg-white border border-slate-200 rounded-xl p-5 space-y-5"
          >
            <div className="flex items-start justify-between gap-3 pb-4 border-b border-slate-100">
              <div className="space-y-1">
                <div className="flex items-center gap-2 text-xs">
                  <SeverityIcon severity={selectedIssue.severity} />
                  <span className="font-semibold text-slate-700">
                    {SEVERITY_LABELS[selectedIssue.severity]}
                  </span>
                  <span aria-hidden="true" className="text-slate-300">
                    ·
                  </span>
                  <span className="font-semibold text-indigo-700">
                    {STATUS_LABELS[selectedIssue.status]}
                  </span>
                </div>
                <h3 className="text-base font-bold text-slate-900 leading-7">
                  {selectedIssue.title}
                </h3>
              </div>
              <button
                type="button"
                onClick={() => setSelectedIssueId(null)}
                className="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg cursor-pointer"
                aria-label="بستن جزئیات"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="space-y-4 text-sm">
              <div>
                <h4 className="text-xs font-bold text-slate-500 mb-1">شرح مشکل</h4>
                <p className="text-slate-700 leading-6">{selectedIssue.description}</p>
              </div>

              {selectedIssue.whyItMatters && (
                <div>
                  <h4 className="text-xs font-bold text-slate-500 mb-1">چرا این موضوع مهم است؟</h4>
                  <p className="text-slate-700 leading-6">{selectedIssue.whyItMatters}</p>
                </div>
              )}

              {selectedIssue.suggestedAction && (
                <div className="p-3.5 rounded-lg bg-slate-50 border border-slate-200 space-y-1">
                  <h4 className="text-xs font-bold text-slate-900">اقدام پیشنهادی برای رفع مشکل</h4>
                  <p className="text-xs text-slate-700 leading-6">
                    {selectedIssue.suggestedAction}
                  </p>
                </div>
              )}

              <dl className="grid grid-cols-2 gap-3 text-xs pt-2 border-t border-slate-100">
                <div>
                  <dt className="text-slate-400">موجودیت مرتبط</dt>
                  <dd className="font-semibold text-slate-800 mt-0.5">
                    {selectedIssue.objectTitle || `شناسه #${selectedIssue.objectId}`}
                  </dd>
                </div>
                <div>
                  <dt className="text-slate-400">ماژول گزارش‌دهنده</dt>
                  <dd className="font-semibold text-slate-800 mt-0.5">
                    {SOURCE_LABELS[selectedIssue.source] ?? selectedIssue.source}
                  </dd>
                </div>
                <div>
                  <dt className="text-slate-400">اولین مشاهده</dt>
                  <dd className="font-mono text-slate-700 mt-0.5">
                    {formatDateTime(selectedIssue.firstSeen)}
                  </dd>
                </div>
                <div>
                  <dt className="text-slate-400">آخرین مشاهده</dt>
                  <dd className="font-mono text-slate-700 mt-0.5">
                    {formatDateTime(selectedIssue.lastSeen)}
                  </dd>
                </div>
              </dl>

              {/* Direct Repair & Recheck Actions */}
              {selectedIssue.objectType === 'product' && (
                <div className="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
                  <button
                    type="button"
                    onClick={() => onEditProduct(selectedIssue.objectId)}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer"
                  >
                    <ExternalLink className="w-3.5 h-3.5" aria-hidden="true" />
                    <span>ویرایش محصول</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => onRecheckProduct(selectedIssue.objectId)}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg transition-colors cursor-pointer"
                  >
                    <RefreshCw className="w-3.5 h-3.5" aria-hidden="true" />
                    <span>بررسی مجدد محصول</span>
                  </button>
                </div>
              )}

              {/* Lifecycle Status Transitions */}
              <div className="space-y-2 pt-3 border-t border-slate-100">
                <h4 className="text-xs font-bold text-slate-500">تغییر وضعیت پیگیری</h4>
                <div className="flex flex-wrap gap-2">
                  {selectedIssue.status !== 'in_progress' && (
                    <button
                      type="button"
                      onClick={() => onTransitionStatus(selectedIssue.id, 'in_progress')}
                      className="px-3 py-1.5 text-xs font-medium text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg cursor-pointer"
                    >
                      شروع پیگیری
                    </button>
                  )}
                  {selectedIssue.status !== 'resolved' && (
                    <button
                      type="button"
                      onClick={() => onTransitionStatus(selectedIssue.id, 'resolved')}
                      className="px-3 py-1.5 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg cursor-pointer"
                    >
                      علامت‌گذاری به‌عنوان برطرف شده
                    </button>
                  )}
                  {selectedIssue.status !== 'dismissed' && (
                    <button
                      type="button"
                      onClick={() => onTransitionStatus(selectedIssue.id, 'dismissed')}
                      className="px-3 py-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
                    >
                      نادیده گرفتن
                    </button>
                  )}
                  {(selectedIssue.status === 'resolved' || selectedIssue.status === 'dismissed') && (
                    <button
                      type="button"
                      onClick={() => onTransitionStatus(selectedIssue.id, 'open')}
                      className="px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer"
                    >
                      بازگشایی مجدد
                    </button>
                  )}
                </div>
              </div>

              {/* Immutable Audit History */}
              <div className="space-y-2.5 pt-3 border-t border-slate-100">
                <h4 className="text-xs font-bold text-slate-500 flex items-center gap-1.5">
                  <History className="w-3.5 h-3.5" aria-hidden="true" />
                  <span>تاریخچه تغییرات ({selectedIssue.history.length})</span>
                </h4>
                <ol className="space-y-2.5">
                  {[...selectedIssue.history].reverse().map((entry) => (
                    <li
                      key={entry.id}
                      className="p-2.5 rounded-lg bg-slate-50 border border-slate-100 text-xs space-y-1"
                    >
                      <div className="flex items-center justify-between gap-2">
                        <span className="font-semibold text-slate-800">
                          {STATUS_LABELS[entry.toStatus]}
                        </span>
                        <span className="text-[11px] text-slate-400 inline-flex items-center gap-1">
                          <Clock className="w-3 h-3" aria-hidden="true" />
                          {formatDateTime(entry.createdAt)}
                        </span>
                      </div>
                      <p className="text-slate-600 leading-5">{entry.note}</p>
                      <p className="text-[11px] text-slate-400">
                        توسط: {SOURCE_LABELS[entry.actor] ?? entry.actor}
                      </p>
                    </li>
                  ))}
                </ol>
              </div>
            </div>
          </aside>
        )}
      </div>
    </div>
  );
}
