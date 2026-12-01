export type ModuleLifecycleState =
  | 'not_installed'
  | 'inactive'
  | 'active'
  | 'incompatible'
  | 'error';

export type ModuleId = 'catalog_checker' | 'telegram' | 'content' | 'ai_assistant';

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

export interface ActionCenterSettingsState {
  enabled: boolean;
  healthWeightCritical: number;
  healthWeightWarning: number;
  healthWeightInfo: number;
  retentionResolvedDays: number;
}

export interface CoreSettingsState {
  storeDisplayName: string;
  logRetentionDays: number;
  logMaxRows: number;
  showWcNotice: boolean;
  wcActive: boolean;
  hposEnabled: boolean;
  actionCenter: ActionCenterSettingsState;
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

export type IssueSeverity = 'critical' | 'warning' | 'info';
export type IssueStatus = 'open' | 'in_progress' | 'resolved' | 'dismissed';

export interface IssueAuditLog {
  id: number;
  issueId: number;
  action: 'created' | 'status_changed' | 'reopened' | 'auto_resolved' | 'bulk_status_changed';
  fromStatus: IssueStatus | null;
  toStatus: IssueStatus;
  actor: string;
  note: string;
  createdAt: string;
}

export interface ActionCenterIssue {
  id: number;
  source: string;
  type: string;
  title: string;
  description: string;
  whyItMatters: string;
  severity: IssueSeverity;
  status: IssueStatus;
  objectType: string;
  objectId: number;
  objectTitle: string;
  actionUrl: string;
  suggestedAction: string;
  dedupeKey: string;
  metadata: Record<string, unknown>;
  firstSeen: string;
  lastSeen: string;
  resolvedAt: string | null;
  history: IssueAuditLog[];
}

export interface ActionCenterEventInput {
  source: string;
  type: string;
  title: string;
  description: string;
  whyItMatters?: string;
  severity: IssueSeverity;
  objectType: string;
  objectId: number;
  objectTitle?: string;
  actionUrl?: string;
  suggestedAction?: string;
  dedupeKey: string;
  metadata?: Record<string, unknown>;
}

export interface ActionCenterStoreState {
  issues: ActionCenterIssue[];
  nextIssueId: number;
  nextLogId: number;
}

export type ProductType = 'simple' | 'variable' | 'grouped' | 'external';
export type ProductStockStatus = 'instock' | 'outofstock' | 'onbackorder';

export interface ProductVariation {
  id: number;
  label: string;
  sku: string;
  regularPrice: number | null;
  salePrice: number | null;
  hasImage: boolean;
  attributes: Record<string, string>;
  manageStock: boolean;
  stockQuantity: number | null;
  stockStatus: ProductStockStatus;
}

export interface ProductAttributeItem {
  name: string;
  options: string[];
}

export interface CatalogProduct {
  id: number;
  name: string;
  type: ProductType;
  status: 'publish' | 'draft';
  sku: string;
  hasImage: boolean;
  imageBroken: boolean;
  galleryCount: number;
  description: string;
  shortDescription: string;
  regularPrice: number | null;
  salePrice: number | null;
  manageStock: boolean;
  stockQuantity: number | null;
  stockStatus: ProductStockStatus;
  categories: string[];
  variations: ProductVariation[];
  attributes: ProductAttributeItem[];
  updatedAt: string;
}

export type CatalogCategoryKey =
  | 'missing_image'
  | 'description'
  | 'sku'
  | 'invalid_price'
  | 'category'
  | 'stock'
  | 'variation';

export interface CatalogCheckerSettings {
  checkMissingImage: boolean;
  checkGalleryInfo: boolean;
  checkTitle: boolean;
  minTitleLength: number;
  checkDescription: boolean;
  checkShortDescription: boolean;
  checkMissingSku: boolean;
  checkDuplicateSku: boolean;
  checkPrices: boolean;
  checkStock: boolean;
  checkCategories: boolean;
  checkDefaultCategory: boolean;
  checkVariations: boolean;
  checkVariationImage: boolean;
  checkAttributes: boolean;
  autoScanFrequency: 'disabled' | 'daily' | 'weekly';
  batchSize: number;
  weights: Record<CatalogCategoryKey, number>;
}

export type ScanStatus =
  | 'idle'
  | 'queued'
  | 'running'
  | 'paused'
  | 'completed'
  | 'failed'
  | 'cancelled';

export interface CatalogScanState {
  scanId: string;
  status: ScanStatus;
  mode: 'full' | 'incremental';
  totalProducts: number;
  scannedProducts: number;
  lastProductId: number;
  issuesDetected: number;
  productsWithIssues: number;
  healthyProducts: number;
  startedAt: string;
  updatedAt: string;
  finishedAt: string;
  lastError: string;
  categoryCounts: Record<CatalogCategoryKey, number>;
}

export type ActiveTab =
  | { kind: 'overview' }
  | { kind: 'action_center' }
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
