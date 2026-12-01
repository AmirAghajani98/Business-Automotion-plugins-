import type {
  ActionCenterEventInput,
  ActionCenterIssue,
  ActionCenterSettingsState,
  ActionCenterStoreState,
  IssueSeverity,
  IssueStatus,
} from '../types/storepilot';

export const DEFAULT_ACTION_CENTER_SETTINGS: ActionCenterSettingsState = {
  enabled: true,
  healthWeightCritical: 10,
  healthWeightWarning: 4,
  healthWeightInfo: 1,
  retentionResolvedDays: 90,
};

export const DEFAULT_AUTHORIZED_SOURCES = new Set<string>([
  'core',
  'catalog_checker',
  'telegram',
  'content',
  'ai_assistant',
  'sync_monitor',
  'profit_monitor',
  'procurement_manager',
]);

export const SEVERITY_LABELS: Record<IssueSeverity, string> = {
  critical: 'فوری',
  warning: 'نیازمند بررسی',
  info: 'اطلاع‌رسانی',
};

export const STATUS_LABELS: Record<IssueStatus, string> = {
  open: 'باز',
  in_progress: 'در حال پیگیری',
  resolved: 'برطرف شده',
  dismissed: 'نادیده گرفته شده',
};

export const SOURCE_LABELS: Record<string, string> = {
  core: 'هسته StorePilot',
  catalog_checker: 'بررسی سلامت محصولات',
  telegram: 'اتوماسیون تلگرام',
  content: 'استودیو محتوا',
  ai_assistant: 'دستیار هوشمند',
  sync_monitor: 'پایش همگام‌سازی',
  profit_monitor: 'پایش سودآوری',
  procurement_manager: 'مدیریت تامین',
};

const VALID_SEVERITIES = new Set<IssueSeverity>(['critical', 'warning', 'info']);
const VALID_STATUSES = new Set<IssueStatus>(['open', 'in_progress', 'resolved', 'dismissed']);

const SEVERITY_RANK: Record<IssueSeverity, number> = {
  critical: 3,
  warning: 2,
  info: 1,
};

function stripHtml(value: string): string {
  return value.replace(/<[^>]*>/g, '').trim();
}

export function createInitialActionCenterState(): ActionCenterStoreState {
  return {
    issues: [],
    nextIssueId: 1,
    nextLogId: 1,
  };
}

export function validateActionCenterEvent(
  event: Partial<ActionCenterEventInput>,
  authorizedSources: Set<string> = DEFAULT_AUTHORIZED_SOURCES
): { valid: true; sanitized: ActionCenterEventInput } | { valid: false; error: string } {
  const source = typeof event.source === 'string' ? stripHtml(event.source).toLowerCase() : '';
  const type = typeof event.type === 'string' ? stripHtml(event.type).toLowerCase() : '';
  const title = typeof event.title === 'string' ? stripHtml(event.title) : '';
  const description = typeof event.description === 'string' ? stripHtml(event.description) : '';
  const whyItMatters = typeof event.whyItMatters === 'string' ? stripHtml(event.whyItMatters) : '';
  const suggestedAction =
    typeof event.suggestedAction === 'string' ? stripHtml(event.suggestedAction) : '';
  const objectType = typeof event.objectType === 'string' ? stripHtml(event.objectType).toLowerCase() : '';
  const objectTitle = typeof event.objectTitle === 'string' ? stripHtml(event.objectTitle) : '';
  const dedupeKey = typeof event.dedupeKey === 'string' ? stripHtml(event.dedupeKey) : '';
  const severity = event.severity as IssueSeverity;
  const objectId = Number(event.objectId);

  if (!source) {
    return { valid: false, error: 'منبع رویداد (source) الزامی است.' };
  }
  if (!authorizedSources.has(source)) {
    return { valid: false, error: `ماژول «${source}» برای ثبت مشکل در مرکز اقدامات مجاز نیست.` };
  }
  if (!type) {
    return { valid: false, error: 'نوع مشکل (type) الزامی است.' };
  }
  if (!title) {
    return { valid: false, error: 'عنوان مشکل (title) الزامی است.' };
  }
  if (!description) {
    return { valid: false, error: 'توضیح مشکل (description) الزامی است.' };
  }
  if (!VALID_SEVERITIES.has(severity)) {
    return { valid: false, error: 'سطح اهمیت (severity) معتبر نیست.' };
  }
  if (!objectType) {
    return { valid: false, error: 'نوع موجودیت مرتبط (objectType) الزامی است.' };
  }
  if (!Number.isInteger(objectId) || objectId <= 0) {
    return { valid: false, error: 'شناسه موجودیت (objectId) باید عدد صحیح مثبت باشد.' };
  }
  if (!dedupeKey) {
    return { valid: false, error: 'کلید یکتای جلوگیری از تکرار (dedupeKey) الزامی است.' };
  }

  let actionUrl = '';
  if (typeof event.actionUrl === 'string' && event.actionUrl.trim()) {
    const trimmed = event.actionUrl.trim();
    // Allow relative admin paths or safe http(s) URLs; reject javascript:/data: protocols.
    if (/^(https?:\/\/|\/|#)/i.test(trimmed)) {
      actionUrl = trimmed;
    }
  }

  return {
    valid: true,
    sanitized: {
      source,
      type,
      title: title.slice(0, 255),
      description,
      whyItMatters,
      severity,
      objectType,
      objectId,
      objectTitle,
      actionUrl,
      suggestedAction,
      dedupeKey: dedupeKey.slice(0, 191),
      metadata: event.metadata && typeof event.metadata === 'object' ? { ...event.metadata } : {},
    },
  };
}

export interface UpsertIssueResult {
  ok: boolean;
  action?: 'created' | 'updated' | 'reopened' | 'kept_dismissed';
  issue?: ActionCenterIssue;
  error?: string;
  state: ActionCenterStoreState;
}

export function upsertIssue(
  state: ActionCenterStoreState,
  event: Partial<ActionCenterEventInput>,
  options: {
    now?: string;
    actor?: string;
    authorizedSources?: Set<string>;
    enabled?: boolean;
  } = {}
): UpsertIssueResult {
  if (options.enabled === false) {
    return { ok: false, error: 'مرکز اقدامات در تنظیمات غیرفعال است.', state };
  }

  const validation = validateActionCenterEvent(event, options.authorizedSources);
  if (!validation.valid) {
    return { ok: false, error: validation.error, state };
  }

  const clean = validation.sanitized;
  const now = options.now ?? new Date().toISOString();
  const actor = options.actor ?? clean.source;

  const existingIndex = state.issues.findIndex((item) => item.dedupeKey === clean.dedupeKey);

  if (existingIndex >= 0) {
    const existing = state.issues[existingIndex];
    const nextIssues = [...state.issues];
    let nextLogId = state.nextLogId;

    if (existing.status === 'dismissed') {
      const updated: ActionCenterIssue = {
        ...existing,
        title: clean.title,
        description: clean.description,
        whyItMatters: clean.whyItMatters ?? existing.whyItMatters,
        suggestedAction: clean.suggestedAction ?? existing.suggestedAction,
        objectTitle: clean.objectTitle || existing.objectTitle,
        actionUrl: clean.actionUrl || existing.actionUrl,
        metadata: clean.metadata ?? existing.metadata,
        lastSeen: now,
      };
      nextIssues[existingIndex] = updated;
      return {
        ok: true,
        action: 'kept_dismissed',
        issue: updated,
        state: { ...state, issues: nextIssues },
      };
    }

    if (existing.status === 'resolved') {
      const logEntry = {
        id: nextLogId++,
        issueId: existing.id,
        action: 'reopened' as const,
        fromStatus: 'resolved' as const,
        toStatus: 'open' as const,
        actor,
        note: 'این مشکل در بررسی جدید دوباره مشاهده شد و مجدداً باز گردید.',
        createdAt: now,
      };
      const reopened: ActionCenterIssue = {
        ...existing,
        title: clean.title,
        description: clean.description,
        whyItMatters: clean.whyItMatters ?? existing.whyItMatters,
        suggestedAction: clean.suggestedAction ?? existing.suggestedAction,
        severity: clean.severity,
        status: 'open',
        objectTitle: clean.objectTitle || existing.objectTitle,
        actionUrl: clean.actionUrl || existing.actionUrl,
        metadata: clean.metadata ?? existing.metadata,
        lastSeen: now,
        resolvedAt: null,
        history: [...existing.history, logEntry],
      };
      nextIssues[existingIndex] = reopened;
      return {
        ok: true,
        action: 'reopened',
        issue: reopened,
        state: { ...state, issues: nextIssues, nextLogId },
      };
    }

    // Active (open / in_progress): deduplicate cleanly by updating lastSeen & details.
    const updated: ActionCenterIssue = {
      ...existing,
      title: clean.title,
      description: clean.description,
      whyItMatters: clean.whyItMatters ?? existing.whyItMatters,
      suggestedAction: clean.suggestedAction ?? existing.suggestedAction,
      severity: clean.severity,
      objectTitle: clean.objectTitle || existing.objectTitle,
      actionUrl: clean.actionUrl || existing.actionUrl,
      metadata: clean.metadata ?? existing.metadata,
      lastSeen: now,
    };
    nextIssues[existingIndex] = updated;
    return {
      ok: true,
      action: 'updated',
      issue: updated,
      state: { ...state, issues: nextIssues },
    };
  }

  // Create new issue + initial creation audit log.
  const issueId = state.nextIssueId;
  const logId = state.nextLogId;
  const newIssue: ActionCenterIssue = {
    id: issueId,
    source: clean.source,
    type: clean.type,
    title: clean.title,
    description: clean.description,
    whyItMatters: clean.whyItMatters ?? '',
    severity: clean.severity,
    status: 'open',
    objectType: clean.objectType,
    objectId: clean.objectId,
    objectTitle: clean.objectTitle ?? '',
    actionUrl: clean.actionUrl ?? '',
    suggestedAction: clean.suggestedAction ?? '',
    dedupeKey: clean.dedupeKey,
    metadata: clean.metadata ?? {},
    firstSeen: now,
    lastSeen: now,
    resolvedAt: null,
    history: [
      {
        id: logId,
        issueId,
        action: 'created',
        fromStatus: null,
        toStatus: 'open',
        actor,
        note: 'مشکل جدید شناسایی و در مرکز اقدامات ثبت شد.',
        createdAt: now,
      },
    ],
  };

  return {
    ok: true,
    action: 'created',
    issue: newIssue,
    state: {
      issues: [newIssue, ...state.issues],
      nextIssueId: issueId + 1,
      nextLogId: logId + 1,
    },
  };
}

export function transitionIssueStatus(
  state: ActionCenterStoreState,
  issueId: number,
  nextStatus: IssueStatus,
  options: {
    actor?: string;
    note?: string;
    now?: string;
    isBulk?: boolean;
  } = {}
): { ok: boolean; issue?: ActionCenterIssue; error?: string; state: ActionCenterStoreState } {
  if (!VALID_STATUSES.has(nextStatus)) {
    return { ok: false, error: 'وضعیت انتخاب‌شده معتبر نیست.', state };
  }

  const idx = state.issues.findIndex((i) => i.id === issueId);
  if (idx < 0) {
    return { ok: false, error: 'مشکل مورد نظر یافت نشد.', state };
  }

  const current = state.issues[idx];
  if (current.status === nextStatus) {
    return { ok: true, issue: current, state };
  }

  const now = options.now ?? new Date().toISOString();
  const actor = options.actor ?? 'مدیر فروشگاه';
  const note =
    options.note ||
    `وضعیت از «${STATUS_LABELS[current.status]}» به «${STATUS_LABELS[nextStatus]}» تغییر یافت.`;

  const nextLogId = state.nextLogId + 1;
  const updated: ActionCenterIssue = {
    ...current,
    status: nextStatus,
    resolvedAt: nextStatus === 'resolved' ? now : nextStatus === 'open' ? null : current.resolvedAt,
    history: [
      ...current.history,
      {
        id: state.nextLogId,
        issueId: current.id,
        action: options.isBulk ? 'bulk_status_changed' : 'status_changed',
        fromStatus: current.status,
        toStatus: nextStatus,
        actor,
        note,
        createdAt: now,
      },
    ],
  };

  const nextIssues = [...state.issues];
  nextIssues[idx] = updated;

  return {
    ok: true,
    issue: updated,
    state: { ...state, issues: nextIssues, nextLogId },
  };
}

export function bulkTransitionIssues(
  state: ActionCenterStoreState,
  issueIds: number[],
  nextStatus: IssueStatus,
  options: { actor?: string; note?: string; now?: string } = {}
): { ok: boolean; updatedCount: number; state: ActionCenterStoreState } {
  if (!VALID_STATUSES.has(nextStatus) || issueIds.length === 0) {
    return { ok: false, updatedCount: 0, state };
  }

  let working = state;
  let updatedCount = 0;

  for (const id of issueIds) {
    const before = working.issues.find((i) => i.id === id);
    if (!before || before.status === nextStatus) continue;
    const res = transitionIssueStatus(working, id, nextStatus, { ...options, isBulk: true });
    if (res.ok) {
      working = res.state;
      updatedCount++;
    }
  }

  return { ok: true, updatedCount, state: working };
}

export function resolveIssueByDedupeKey(
  state: ActionCenterStoreState,
  dedupeKey: string,
  options: { verified: boolean; actor?: string; note?: string; now?: string }
): { ok: boolean; resolved: boolean; state: ActionCenterStoreState } {
  if (!options.verified) {
    // Safety invariant: never auto-resolve without verification.
    return { ok: false, resolved: false, state };
  }

  const idx = state.issues.findIndex((i) => i.dedupeKey === dedupeKey);
  if (idx < 0) {
    return { ok: true, resolved: false, state };
  }

  const current = state.issues[idx];
  if (current.status === 'resolved' || current.status === 'dismissed') {
    return { ok: true, resolved: false, state };
  }

  const now = options.now ?? new Date().toISOString();
  const nextLogId = state.nextLogId + 1;
  const updated: ActionCenterIssue = {
    ...current,
    status: 'resolved',
    resolvedAt: now,
    history: [
      ...current.history,
      {
        id: state.nextLogId,
        issueId: current.id,
        action: 'auto_resolved',
        fromStatus: current.status,
        toStatus: 'resolved',
        actor: options.actor ?? 'catalog_checker',
        note:
          options.note ??
          'پس از بررسی مجدد تایید شد که این مشکل برطرف شده است و به‌صورت خودکار بسته شد.',
        createdAt: now,
      },
    ],
  };

  const nextIssues = [...state.issues];
  nextIssues[idx] = updated;

  return {
    ok: true,
    resolved: true,
    state: { ...state, issues: nextIssues, nextLogId },
  };
}

export function resolveMissingObjectIssues(
  state: ActionCenterStoreState,
  source: string,
  objectType: string,
  objectId: number,
  activeDedupeKeys: Set<string>,
  options: { verified: boolean; now?: string }
): { resolvedCount: number; state: ActionCenterStoreState } {
  if (!options.verified) {
    return { resolvedCount: 0, state };
  }

  let working = state;
  let resolvedCount = 0;

  const candidates = working.issues.filter(
    (issue) =>
      issue.source === source &&
      issue.objectType === objectType &&
      issue.objectId === objectId &&
      (issue.status === 'open' || issue.status === 'in_progress') &&
      !activeDedupeKeys.has(issue.dedupeKey)
  );

  for (const issue of candidates) {
    const res = resolveIssueByDedupeKey(working, issue.dedupeKey, {
      verified: true,
      actor: source,
      now: options.now,
    });
    if (res.resolved) {
      working = res.state;
      resolvedCount++;
    }
  }

  return { resolvedCount, state: working };
}

export function computeStoreHealthScore(
  issues: ActionCenterIssue[],
  settings: ActionCenterSettingsState = DEFAULT_ACTION_CENTER_SETTINGS
): {
  score: number;
  criticalCount: number;
  warningCount: number;
  infoCount: number;
  tone: 'success' | 'warning' | 'error';
  label: string;
} {
  let criticalCount = 0;
  let warningCount = 0;
  let infoCount = 0;

  for (const issue of issues) {
    if (issue.status !== 'open' && issue.status !== 'in_progress') continue;
    if (issue.severity === 'critical') criticalCount++;
    else if (issue.severity === 'warning') warningCount++;
    else infoCount++;
  }

  const deduction =
    criticalCount * settings.healthWeightCritical +
    warningCount * settings.healthWeightWarning +
    infoCount * settings.healthWeightInfo;

  const score = Math.max(0, Math.min(100, Math.round(100 - deduction)));

  if (score >= 85) {
    return { score, criticalCount, warningCount, infoCount, tone: 'success', label: 'عالی' };
  }
  if (score >= 60) {
    return {
      score,
      criticalCount,
      warningCount,
      infoCount,
      tone: 'warning',
      label: 'نیازمند توجه',
    };
  }
  return {
    score,
    criticalCount,
    warningCount,
    infoCount,
    tone: 'error',
    label: 'نیاز به اقدام فوری',
  };
}

export function countIssueStats(issues: ActionCenterIssue[]) {
  let open = 0;
  let inProgress = 0;
  let critical = 0;
  let warning = 0;
  let info = 0;
  let resolved = 0;
  let dismissed = 0;

  for (const issue of issues) {
    if (issue.status === 'open') open++;
    if (issue.status === 'in_progress') inProgress++;
    if (issue.status === 'resolved') resolved++;
    if (issue.status === 'dismissed') dismissed++;

    if (issue.status === 'open' || issue.status === 'in_progress') {
      if (issue.severity === 'critical') critical++;
      else if (issue.severity === 'warning') warning++;
      else info++;
    }
  }

  return {
    total: issues.length,
    active: open + inProgress,
    open,
    inProgress,
    critical,
    warning,
    info,
    resolved,
    dismissed,
  };
}

export interface IssueFilterParams {
  severity?: IssueSeverity | 'all';
  status?: IssueStatus | 'active' | 'all';
  source?: string;
  dateRange?: 'all' | 'today' | '7d' | '30d';
  search?: string;
  sortBy?: 'priority' | 'newest' | 'oldest';
  nowMs?: number;
}

export function filterAndSortIssues(
  issues: ActionCenterIssue[],
  filters: IssueFilterParams
): ActionCenterIssue[] {
  const nowMs = filters.nowMs ?? Date.now();
  const query = (filters.search ?? '').trim().toLowerCase();

  const filtered = issues.filter((issue) => {
    if (filters.severity && filters.severity !== 'all' && issue.severity !== filters.severity) {
      return false;
    }

    if (filters.status && filters.status !== 'all') {
      if (filters.status === 'active') {
        if (issue.status !== 'open' && issue.status !== 'in_progress') return false;
      } else if (issue.status !== filters.status) {
        return false;
      }
    }

    if (filters.source && filters.source !== 'all' && issue.source !== filters.source) {
      return false;
    }

    if (filters.dateRange && filters.dateRange !== 'all') {
      const seenMs = Date.parse(issue.lastSeen);
      if (!Number.isNaN(seenMs)) {
        const diffDays = (nowMs - seenMs) / (1000 * 60 * 60 * 24);
        if (filters.dateRange === 'today' && diffDays > 1) return false;
        if (filters.dateRange === '7d' && diffDays > 7) return false;
        if (filters.dateRange === '30d' && diffDays > 30) return false;
      }
    }

    if (query) {
      const haystack = `${issue.title} ${issue.description} ${issue.objectTitle} ${issue.objectId}`.toLowerCase();
      if (!haystack.includes(query)) return false;
    }

    return true;
  });

  const sortBy = filters.sortBy ?? 'priority';
  return [...filtered].sort((a, b) => {
    if (sortBy === 'newest') {
      return Date.parse(b.lastSeen) - Date.parse(a.lastSeen) || b.id - a.id;
    }
    if (sortBy === 'oldest') {
      return Date.parse(a.firstSeen) - Date.parse(b.firstSeen) || a.id - b.id;
    }
    // Priority: severity DESC -> active before closed -> newest first
    const sevDiff = SEVERITY_RANK[b.severity] - SEVERITY_RANK[a.severity];
    if (sevDiff !== 0) return sevDiff;
    const aActive = a.status === 'open' || a.status === 'in_progress' ? 1 : 0;
    const bActive = b.status === 'open' || b.status === 'in_progress' ? 1 : 0;
    if (bActive !== aActive) return bActive - aActive;
    return Date.parse(b.lastSeen) - Date.parse(a.lastSeen) || b.id - a.id;
  });
}
