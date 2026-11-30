export type ModuleLifecycleState =
  | 'not_installed'
  | 'inactive'
  | 'active'
  | 'incompatible'
  | 'error';

export type ModuleId = 'telegram' | 'content' | 'ai_assistant';

export interface ModuleRecord {
  id: ModuleId;
  name: string;
  navLabel: string;
  description: string;
  pluginSlug: string;
  pluginFile: string;
  version: string;
  minCoreVersion: string;
  isComingSoon: boolean;
  requiresWc: boolean;
  state: ModuleLifecycleState;
}

export type TelegramEventKey =
  | 'new_order'
  | 'payment_complete'
  | 'order_cancelled'
  | 'order_refunded'
  | 'low_stock'
  | 'out_of_stock';

export interface TelegramSettingsState {
  enabled: boolean;
  hasToken: boolean;
  maskedToken: string;
  /** Held strictly in browser memory when live API test mode is enabled; never saved to localStorage. */
  liveBotToken: string;
  isConstantOverride: boolean;
  chatId: string;
  connectionVerified: boolean;
  verifiedBotUsername: string;
  useLiveTelegramApi: boolean;
  simulateTransientError: boolean;
  events: Record<TelegramEventKey, boolean>;
}

export interface CoreSettingsState {
  storeDisplayName: string;
  logRetentionDays: number;
  logMaxRows: number;
  showWcNotice: boolean;
  wcActive: boolean;
  hposEnabled: boolean;
}

export type ActivityStatus = 'sent' | 'failed' | 'retrying' | 'info';

export interface ActivityLogEntry {
  id: number;
  moduleId: string;
  eventType: string;
  objectId: number | null;
  status: ActivityStatus;
  attempts: number;
  errorSummary: string;
  createdAt: string;
}

export type ActiveTab =
  | { kind: 'overview' }
  | { kind: 'activity' }
  | { kind: 'settings' }
  | { kind: 'packages' }
  | { kind: 'module'; moduleId: ModuleId };

export interface PluginFileMeta {
  relativePath: string;
  size: number;
  language: string;
}

export interface PluginPackageMeta {
  slug: string;
  name: string;
  persianName: string;
  version: string;
  phase: string;
  description: string;
  fileCount: number;
  totalBytes: number;
  files: PluginFileMeta[];
}
