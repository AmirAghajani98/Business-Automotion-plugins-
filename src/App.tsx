import { useEffect, useMemo, useRef, useState } from 'react';
import {
  Activity,
  Calendar,
  ClipboardCheck,
  Download,
  LayoutDashboard,
  Menu,
  MessageSquare,
  Package,
  Send,
  Settings,
  ShieldAlert,
  X,
} from 'lucide-react';
import { ActionCenterView } from './components/ActionCenterView';
import { ActivityLogView } from './components/ActivityLogView';
import { CatalogCheckerView } from './components/CatalogCheckerView';
import { GlobalSettingsView } from './components/GlobalSettingsView';
import { ModuleFallbackView } from './components/ModuleFallbackView';
import { OverviewView } from './components/OverviewView';
import { PluginPackagesView } from './components/PluginPackagesView';
import { TelegramModuleView } from './components/TelegramModuleView';
import type {
  ActionCenterStoreState,
  ActiveTab,
  ActivityLogEntry,
  ActivityStatus,
  CatalogCheckerSettings,
  CatalogProduct,
  CatalogScanState,
  CoreSettingsState,
  IssueStatus,
  ModuleId,
  ModuleLifecycleState,
  ModuleRecord,
  TelegramEventKey,
  TelegramSettingsState,
} from './types/storepilot';
import {
  DEFAULT_ACTION_CENTER_SETTINGS,
  bulkTransitionIssues,
  countIssueStats,
  createInitialActionCenterState,
  transitionIssueStatus,
} from './utils/actionCenterEngine';
import {
  DEFAULT_CATALOG_CHECKER_SETTINGS,
  INITIAL_CATALOG_PRODUCTS,
  checkSingleProductAndSync,
  createInitialScanState,
  executeCatalogScanBatch,
} from './utils/catalogCheckerEngine';
import {
  buildPersianTelegramPreview,
  formatNowStamp,
  getModuleStateLabel,
} from './utils/telegramFormat';

const INITIAL_MODULES: ModuleRecord[] = [
  {
    id: 'catalog_checker',
    name: 'بررسی سلامت محصولات',
    navLabel: 'بررسی سلامت محصولات',
    description:
      'محصولات دارای تصویر ناقص، قیمت نامعتبر، موجودی ناسازگار، کد کالای تکراری یا نقص تنوع را شناسایی و در مرکز اقدامات گزارش کنید.',
    pluginSlug: 'storepilot-catalog-checker',
    pluginFile: 'storepilot-catalog-checker/storepilot-catalog-checker.php',
    version: '1.0.0',
    minCoreVersion: '1.1.0',
    isComingSoon: false,
    requiresWc: true,
    state: 'active',
  },
  {
    id: 'telegram',
    name: 'اتوماسیون تلگرام فروشگاه',
    navLabel: 'اتصال به تلگرام',
    description:
      'سفارش‌ها، پرداخت‌ها و هشدارهای موجودی فروشگاه را به‌صورت فوری در تلگرام دریافت کنید.',
    pluginSlug: 'storepilot-telegram',
    pluginFile: 'storepilot-telegram/storepilot-telegram.php',
    version: '1.0.0',
    minCoreVersion: '1.0.0',
    isComingSoon: false,
    requiresWc: true,
    state: 'active',
  },
  {
    id: 'content',
    name: 'استودیو محتوا',
    navLabel: 'استودیو محتوا',
    description:
      'تقویم محتوای شبکه‌های اجتماعی را برنامه‌ریزی کنید و ایده‌های آماده انتشار بسازید.',
    pluginSlug: 'storepilot-content',
    pluginFile: 'storepilot-content/storepilot-content.php',
    version: '0.1.0',
    minCoreVersion: '1.0.0',
    isComingSoon: true,
    requiresWc: false,
    state: 'not_installed',
  },
  {
    id: 'ai_assistant',
    name: 'دستیار هوشمند مشتریان',
    navLabel: 'دستیار هوشمند',
    description:
      'به مشتریان کمک کنید سریع‌تر محصولات مناسب را پیدا کنند و پاسخ سوالات خود را بگیرند.',
    pluginSlug: 'storepilot-ai-assistant',
    pluginFile: 'storepilot-ai-assistant/storepilot-ai-assistant.php',
    version: '0.1.0',
    minCoreVersion: '1.0.0',
    isComingSoon: true,
    requiresWc: true,
    state: 'not_installed',
  },
];

const INITIAL_CORE_SETTINGS: CoreSettingsState = {
  storeDisplayName: 'فروشگاه آنلاین نگار',
  logRetentionDays: 30,
  logMaxRows: 1000,
  showWcNotice: true,
  wcActive: true,
  hposEnabled: true,
  actionCenter: DEFAULT_ACTION_CENTER_SETTINGS,
};

const INITIAL_TELEGRAM_SETTINGS: TelegramSettingsState = {
  enabled: true,
  hasToken: false,
  maskedToken: '',
  liveBotToken: '',
  isConstantOverride: false,
  chatId: '',
  connectionVerified: false,
  verifiedBotUsername: '',
  useLiveTelegramApi: false,
  simulateTransientError: false,
  events: {
    new_order: true,
    payment_complete: true,
    order_cancelled: true,
    order_refunded: true,
    low_stock: true,
    out_of_stock: true,
  },
};

function bootstrapInitialCatalogAndActionCenter(): {
  actionCenter: ActionCenterStoreState;
  scanState: CatalogScanState;
} {
  const now = new Date().toISOString();
  const initialScan: CatalogScanState = {
    ...createInitialScanState(INITIAL_CATALOG_PRODUCTS.length),
    scanId: 'scan_initial',
    status: 'queued',
    startedAt: now,
    updatedAt: now,
  };

  const result = executeCatalogScanBatch(
    initialScan,
    INITIAL_CATALOG_PRODUCTS,
    createInitialActionCenterState(),
    DEFAULT_CATALOG_CHECKER_SETTINGS,
    { now, actionCenterEnabled: true }
  );

  return {
    actionCenter: result.actionCenterState,
    scanState: result.scanState,
  };
}

export default function App() {
  const initialBootstrap = useMemo(() => bootstrapInitialCatalogAndActionCenter(), []);

  const [activeTab, setActiveTab] = useState<ActiveTab>({ kind: 'overview' });
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  const [coreSettings, setCoreSettings] = useState<CoreSettingsState>(INITIAL_CORE_SETTINGS);
  const [modules, setModules] = useState<ModuleRecord[]>(INITIAL_MODULES);
  const [telegramSettings, setTelegramSettings] =
    useState<TelegramSettingsState>(INITIAL_TELEGRAM_SETTINGS);
  const [logs, setLogs] = useState<ActivityLogEntry[]>([]);
  const [banner, setBanner] = useState<{ type: 'success' | 'warning'; message: string } | null>(
    null
  );

  // Action Center + Catalog Checker State
  const [actionCenter, setActionCenter] = useState<ActionCenterStoreState>(
    initialBootstrap.actionCenter
  );
  const [catalogProducts, setCatalogProducts] =
    useState<CatalogProduct[]>(INITIAL_CATALOG_PRODUCTS);
  const [catalogSettings, setCatalogSettings] = useState<CatalogCheckerSettings>(
    DEFAULT_CATALOG_CHECKER_SETTINGS
  );
  const [scanState, setScanState] = useState<CatalogScanState>(initialBootstrap.scanState);
  const [editingProductId, setEditingProductId] = useState<number | null>(null);

  const nextLogIdRef = useRef(1);
  const dedupKeysRef = useRef<Set<string>>(new Set());

  const issueStats = useMemo(
    () => countIssueStats(actionCenter.issues),
    [actionCenter.issues]
  );

  const appendLog = (
    eventType: string,
    status: ActivityStatus,
    objectId: number | null,
    attempts: number,
    errorSummary: string,
    moduleId = 'telegram'
  ) => {
    const entry: ActivityLogEntry = {
      id: nextLogIdRef.current++,
      moduleId,
      eventType,
      objectId,
      status,
      attempts,
      errorSummary,
      createdAt: formatNowStamp(),
    };
    setLogs((prev) => [entry, ...prev].slice(0, coreSettings.logMaxRows));
  };

  const showFlash = (type: 'success' | 'warning', message: string) => {
    setBanner({ type, message });
    window.setTimeout(() => setBanner(null), 4000);
  };

  const navigate = (tab: ActiveTab) => {
    setActiveTab(tab);
    setMobileMenuOpen(false);
  };

  // Non-blocking multi-batch scan interval (steps smoothly so Pause / Resume / Cancel work live)
  useEffect(() => {
    if (scanState.status !== 'queued' && scanState.status !== 'running') {
      return;
    }

    const timer = window.setTimeout(() => {
      let nextAcState = actionCenter;
      const stepRes = executeCatalogScanBatch(
        scanState,
        catalogProducts,
        nextAcState,
        catalogSettings,
        {
          actionCenterEnabled: coreSettings.actionCenter.enabled,
          maxStepSize: 6,
        }
      );
      nextAcState = stepRes.actionCenterState;
      setActionCenter(nextAcState);
      setScanState(stepRes.scanState);

      if (stepRes.scanState.status === 'completed') {
        appendLog(
          'catalog_scan_completed',
          'sent',
          null,
          1,
          `${stepRes.scanState.scannedProducts} محصول بررسی شد (${stepRes.scanState.issuesDetected} مشکل شناسایی شد)`,
          'catalog_checker'
        );
        showFlash(
          'success',
          `بررسی ${stepRes.scanState.scannedProducts} محصول با موفقیت تکمیل شد و نتایج در مرکز اقدامات به‌روزرسانی گردید.`
        );
      }
    }, 320);

    return () => window.clearTimeout(timer);
  }, [
    scanState,
    catalogProducts,
    catalogSettings,
    actionCenter,
    coreSettings.actionCenter.enabled,
  ]);

  const handleStartScan = () => {
    if (!coreSettings.wcActive) {
      showFlash('warning', 'برای شروع بررسی محصولات ابتدا ووکامرس را فعال کنید.');
      return;
    }
    if (scanState.status === 'queued' || scanState.status === 'running') {
      return;
    }
    const now = new Date().toISOString();
    setScanState({
      ...createInitialScanState(catalogProducts.length),
      scanId: `scan_${Date.now()}`,
      status: 'queued',
      startedAt: now,
      updatedAt: now,
    });
    showFlash('success', 'بررسی دسته‌ای محصولات در صف پس‌زمینه قرار گرفت.');
  };

  const handlePauseScan = () => {
    if (scanState.status !== 'queued' && scanState.status !== 'running') return;
    setScanState((prev) => ({
      ...prev,
      status: 'paused',
      updatedAt: new Date().toISOString(),
    }));
    showFlash('warning', 'بررسی محصولات موقتاً متوقف شد. هر زمان مایل بودید می‌توانید ادامه دهید.');
  };

  const handleResumeScan = () => {
    if (scanState.status !== 'paused' && scanState.status !== 'failed') return;
    setScanState((prev) => ({
      ...prev,
      status: 'queued',
      lastError: '',
      updatedAt: new Date().toISOString(),
    }));
    showFlash('success', 'ادامه بررسی از آخرین محصول بررسی‌شده آغاز شد.');
  };

  const handleCancelScan = () => {
    setScanState((prev) => ({
      ...prev,
      status: 'cancelled',
      finishedAt: new Date().toISOString(),
      updatedAt: new Date().toISOString(),
    }));
    showFlash('warning', 'بررسی محصولات لغو شد.');
  };

  const handleRecheckProduct = (productId: number, productsOverride?: CatalogProduct[]) => {
    const list = productsOverride ?? catalogProducts;
    const target = list.find((p) => p.id === productId);
    if (!target) return;

    const res = checkSingleProductAndSync(target, list, actionCenter, catalogSettings, {
      actionCenterEnabled: coreSettings.actionCenter.enabled,
    });
    setActionCenter(res.actionCenterState);

    if (res.issuesCount === 0) {
      showFlash(
        'success',
        `محصول «${target.name}» بررسی شد و کاملاً سالم است (${res.resolvedCount} مورد قبلی به‌صورت خودکار بسته شد).`
      );
    } else {
      showFlash(
        'warning',
        `محصول «${target.name}» بررسی شد: ${res.issuesCount} مشکل فعال و ${res.resolvedCount} مورد برطرف‌شده.`
      );
    }
  };

  const handleSaveProductEdits = (updatedProduct: CatalogProduct) => {
    const nextList = catalogProducts.map((p) =>
      p.id === updatedProduct.id ? { ...updatedProduct, updatedAt: new Date().toISOString() } : p
    );
    setCatalogProducts(nextList);
    // Simulate WooCommerce save_post_product hook triggering instant recheck & verified auto-resolution!
    handleRecheckProduct(updatedProduct.id, nextList);
  };

  const handleEditProductFromAnywhere = (productId: number) => {
    const ccMod = modules.find((m) => m.id === 'catalog_checker');
    if (ccMod && ccMod.state === 'active') {
      setEditingProductId(productId);
      navigate({ kind: 'module', moduleId: 'catalog_checker' });
    } else {
      showFlash(
        'warning',
        'ماژول بررسی سلامت محصولات در حال حاضر فعال نیست؛ ابتدا آن را فعال کنید.'
      );
    }
  };

  const handleTransitionIssueStatus = (issueId: number, nextStatus: IssueStatus, note?: string) => {
    const res = transitionIssueStatus(actionCenter, issueId, nextStatus, {
      actor: 'مدیر فروشگاه',
      note,
    });
    if (res.ok) {
      setActionCenter(res.state);
      showFlash('success', 'وضعیت مشکل در مرکز اقدامات به‌روزرسانی و در تاریخچه ثبت شد.');
    }
  };

  const handleBulkTransitionIssues = (issueIds: number[], nextStatus: IssueStatus) => {
    const res = bulkTransitionIssues(actionCenter, issueIds, nextStatus, {
      actor: 'مدیر فروشگاه',
    });
    if (res.ok) {
      setActionCenter(res.state);
      showFlash('success', `وضعیت ${res.updatedCount} مورد انتخاب‌شده با موفقیت تغییر یافت.`);
    }
  };

  const handleActivateModule = (id: ModuleId) => {
    setModules((prev) => prev.map((m) => (m.id === id ? { ...m, state: 'active' } : m)));
    const target = modules.find((m) => m.id === id);
    showFlash('success', `افزونه «${target?.name ?? id}» با موفقیت در وردپرس فعال شد.`);
  };

  const handleChangeModuleState = (id: ModuleId, state: ModuleLifecycleState) => {
    setModules((prev) => prev.map((m) => (m.id === id ? { ...m, state } : m)));
  };

  // --- Existing StorePilot Telegram Handlers (Unchanged & Fully Preserved) ---
  const handleTestConnection = async (): Promise<{ ok: boolean; message: string }> => {
    if (!telegramSettings.hasToken) {
      const msg =
        'ابتدا توکن ربات تلگرام را وارد و ذخیره کنید (یا گزینه شبیه‌سازی wp-config.php را فعال نمایید).';
      appendLog('test_connection', 'failed', null, 1, msg);
      return { ok: false, message: msg };
    }

    if (telegramSettings.useLiveTelegramApi) {
      if (!telegramSettings.liveBotToken) {
        const msg =
          'برای ارسال واقعی به Telegram Bot API، توکن واقعی BotFather را وارد و ذخیره کنید.';
        appendLog('test_connection', 'failed', null, 1, msg);
        return { ok: false, message: msg };
      }

      try {
        const res = await fetch('/api/telegram/test', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'getMe',
            botToken: telegramSettings.liveBotToken,
          }),
        });
        const data = (await res.json()) as {
          ok: boolean;
          botUsername?: string;
          error?: string;
        };
        if (!data.ok) {
          const err = data.error || 'بررسی اتصال ناموفق بود.';
          setTelegramSettings((prev) => ({
            ...prev,
            connectionVerified: false,
            verifiedBotUsername: '',
          }));
          appendLog('test_connection', 'failed', null, 1, err);
          return { ok: false, message: err };
        }

        const username = data.botUsername || 'StorePilotBot';
        setTelegramSettings((prev) => ({
          ...prev,
          connectionVerified: true,
          verifiedBotUsername: username,
        }));
        appendLog('test_connection', 'sent', null, 1, `تایید واقعی @${username}`);
        return { ok: true, message: `اتصال واقعی با ربات @${username} با موفقیت تایید شد.` };
      } catch {
        const err = 'خطا در برقراری ارتباط با سرور پروکسی تلگرام.';
        appendLog('test_connection', 'failed', null, 1, err);
        return { ok: false, message: err };
      }
    }

    if (telegramSettings.simulateTransientError) {
      const err = 'خطای موقت شبکه (Timeout) در برقراری ارتباط با سرور تلگرام.';
      appendLog('test_connection', 'failed', null, 1, err);
      return { ok: false, message: err };
    }

    const mockUsername = 'NegarShopAlertsBot';
    setTelegramSettings((prev) => ({
      ...prev,
      connectionVerified: true,
      verifiedBotUsername: mockUsername,
    }));
    appendLog('test_connection', 'sent', null, 1, `تایید شبیه‌سازی‌شده @${mockUsername}`);
    return { ok: true, message: `اتصال با ربات @${mockUsername} با موفقیت تایید شد.` };
  };

  const handleSendTestMessage = async (): Promise<{ ok: boolean; message: string }> => {
    if (!telegramSettings.hasToken || !telegramSettings.chatId.trim()) {
      const msg =
        'برای ارسال پیام آزمایشی، هم توکن ربات و هم شناسه چت (Chat ID) باید ذخیره شده باشند.';
      appendLog('test_message', 'failed', null, 1, msg);
      return { ok: false, message: msg };
    }

    if (telegramSettings.useLiveTelegramApi && telegramSettings.liveBotToken) {
      try {
        const text = [
          '<b>پیام آزمایشی StorePilot</b>',
          coreSettings.storeDisplayName,
          '───────────────',
          'اتصال فروشگاه ووکامرس شما به تلگرام با موفقیت برقرار است.',
          `زمان ارسال: ${formatNowStamp()}`,
        ].join('\n');

        const res = await fetch('/api/telegram/test', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'sendMessage',
            botToken: telegramSettings.liveBotToken,
            chatId: telegramSettings.chatId.trim(),
            message: text,
          }),
        });
        const data = (await res.json()) as { ok: boolean; error?: string };
        if (!data.ok) {
          const err = data.error || 'ارسال پیام آزمایشی ناموفق بود.';
          appendLog('test_message', 'failed', null, 1, err);
          return { ok: false, message: err };
        }
        appendLog('test_message', 'sent', null, 1, 'تحویل واقعی به تلگرام');
        return { ok: true, message: 'پیام آزمایشی واقعی با موفقیت به چت تلگرام شما ارسال شد.' };
      } catch {
        const err = 'خطا در برقراری ارتباط با سرور تلگرام.';
        appendLog('test_message', 'failed', null, 1, err);
        return { ok: false, message: err };
      }
    }

    if (telegramSettings.simulateTransientError) {
      const err = 'خطای موقت 429 تلگرام — در محیط واقعی تا ۳ بار تلاش مجدد می‌شود.';
      appendLog('test_message', 'failed', null, 1, err);
      return { ok: false, message: err };
    }

    appendLog('test_message', 'sent', null, 1, '');
    return {
      ok: true,
      message: `پیام آزمایشی با موفقیت به شناسه چت ${telegramSettings.chatId} ارسال شد.`,
    };
  };

  const handleSimulateStoreEvent = async (
    eventKey: TelegramEventKey,
    objectId: number
  ): Promise<{ ok: boolean; message: string }> => {
    if (!coreSettings.wcActive) {
      return {
        ok: false,
        message: 'ووکامرس فعال نیست؛ هیچ رویداد فروشگاهی اجرا نشد.',
      };
    }

    if (!telegramSettings.enabled) {
      return {
        ok: false,
        message: 'ارسال اعلان‌های تلگرام غیرفعال است. سفارش ثبت شد اما پیامی ارسال نگردید.',
      };
    }

    if (!telegramSettings.events[eventKey]) {
      return {
        ok: false,
        message: 'این نوع اعلان در تنظیمات غیرفعال است؛ پیامی ارسال نشد.',
      };
    }

    if (!telegramSettings.hasToken || !telegramSettings.chatId.trim()) {
      const msg = 'توکن ربات یا شناسه چت تنظیم نشده است (سفارش ووکامرس بدون اختلال ثبت شد).';
      appendLog(eventKey, 'failed', objectId, 1, msg);
      return { ok: false, message: msg };
    }

    const dedupKey = `${eventKey}:${objectId}`;
    if (dedupKeysRef.current.has(dedupKey)) {
      return {
        ok: true,
        message: `جلوگیری از پیام تکراری (Deduplication): اعلان این رویداد برای شناسه #${objectId} قبلاً ارسال شده است. برای تست جدید، شناسه سفارش را تغییر دهید.`,
      };
    }

    dedupKeysRef.current.add(dedupKey);

    if (telegramSettings.useLiveTelegramApi && telegramSettings.liveBotToken) {
      const { html } = buildPersianTelegramPreview(
        eventKey,
        coreSettings.storeDisplayName,
        objectId
      );
      try {
        const res = await fetch('/api/telegram/test', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'sendMessage',
            botToken: telegramSettings.liveBotToken,
            chatId: telegramSettings.chatId.trim(),
            message: html,
          }),
        });
        const data = (await res.json()) as { ok: boolean; error?: string };
        if (!data.ok) {
          const err = data.error || 'خطای ارسال به تلگرام';
          appendLog(eventKey, 'failed', objectId, 1, err);
          return {
            ok: false,
            message: `سفارش #${objectId} بدون اختلال ثبت شد اما ارسال تلگرام ناموفق بود: ${err}`,
          };
        }
        appendLog(eventKey, 'sent', objectId, 1, 'ارسال واقعی به تلگرام');
        return {
          ok: true,
          message: `اعلان واقعی برای شناسه #${objectId} به تلگرام ارسال و در گزارش ثبت شد.`,
        };
      } catch {
        const err = 'خطای شبکه هنگام اتصال به تلگرام';
        appendLog(eventKey, 'failed', objectId, 1, err);
        return { ok: false, message: `سفارش #${objectId} ثبت شد اما اتصال تلگرام برقرار نشد.` };
      }
    }

    if (telegramSettings.simulateTransientError) {
      appendLog(
        eventKey,
        'retrying',
        objectId,
        1,
        'خطای موقت تلگرام (503) — تلاش مجدد #2 در WP-Cron زمان‌بندی شد'
      );
      window.setTimeout(() => {
        appendLog(eventKey, 'sent', objectId, 2, 'تحویل موفق در تلاش مجدد WP-Cron');
      }, 2500);

      return {
        ok: true,
        message: `سفارش #${objectId} بدون هیچ اختلالی در ووکامرس ثبت شد. به دلیل اختلال موقت تلگرام، ارسال در صف تلاش مجدد (WP-Cron) قرار گرفت و چند ثانیه بعد مجدداً ارسال می‌شود.`,
      };
    }

    appendLog(eventKey, 'sent', objectId, 1, '');
    return {
      ok: true,
      message: `اعلان رویداد برای شناسه #${objectId} با موفقیت ارسال و در گزارش رویدادها ثبت شد.`,
    };
  };

  const activeModuleRecord =
    activeTab.kind === 'module'
      ? modules.find((m) => m.id === activeTab.moduleId) ?? null
      : null;

  const pageHeading = (() => {
    if (activeTab.kind === 'overview') return 'نمای کلی مدیریت فروشگاه';
    if (activeTab.kind === 'action_center') return 'مرکز اقدامات';
    if (activeTab.kind === 'activity') return 'گزارش رویدادها';
    if (activeTab.kind === 'settings') return 'تنظیمات عمومی و شبیه‌ساز';
    if (activeTab.kind === 'packages') return 'بسته افزونه‌های وردپرس (ZIP)';
    return activeModuleRecord?.name ?? 'ماژول فروشگاه';
  })();

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 flex" dir="rtl">
      {/* Mobile Backdrop */}
      {mobileMenuOpen && (
        <div
          className="fixed inset-0 bg-slate-900/30 z-30 lg:hidden"
          onClick={() => setMobileMenuOpen(false)}
          aria-hidden="true"
        />
      )}

      {/* RTL Sidebar Navigation */}
      <aside
        aria-label="ناوبری اصلی StorePilot"
        className={`fixed lg:static inset-y-0 right-0 z-40 w-[264px] shrink-0 bg-white border-l border-slate-200 flex flex-col justify-between transition-transform duration-150 ${
          mobileMenuOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'
        }`}
      >
        <div className="p-5 space-y-7">
          {/* Brand Wordmark */}
          <div className="flex items-center justify-between gap-2 px-1">
            <button
              type="button"
              onClick={() => navigate({ kind: 'overview' })}
              className="flex items-center gap-2.5 text-right cursor-pointer"
            >
              <span className="w-9 h-9 rounded-lg bg-indigo-600 text-white font-display font-bold text-xs flex items-center justify-center shrink-0">
                SP
              </span>
              <span className="font-display text-base font-bold tracking-tight text-slate-900 whitespace-nowrap">
                StorePilot
              </span>
            </button>
            <button
              type="button"
              onClick={() => setMobileMenuOpen(false)}
              className="lg:hidden p-1.5 text-slate-500 hover:text-slate-900 rounded-lg cursor-pointer"
              aria-label="بستن منو"
            >
              <X className="w-5 h-5" />
            </button>
          </div>

          {/* Core Navigation */}
          <nav className="space-y-6">
            <div className="space-y-1">
              <p className="px-2.5 mb-2 text-xs font-semibold text-slate-400">مدیریت فروشگاه</p>
              <button
                type="button"
                onClick={() => navigate({ kind: 'overview' })}
                className={`w-full flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  activeTab.kind === 'overview'
                    ? 'bg-indigo-50 text-indigo-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <LayoutDashboard className="w-4 h-4 shrink-0" aria-hidden="true" />
                <span className="whitespace-nowrap">نمای کلی</span>
              </button>

              <button
                type="button"
                onClick={() => navigate({ kind: 'action_center' })}
                className={`w-full flex items-center justify-between gap-2 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  activeTab.kind === 'action_center'
                    ? 'bg-indigo-50 text-indigo-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <span className="flex items-center gap-2.5">
                  <ShieldAlert className="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span className="whitespace-nowrap">مرکز اقدامات</span>
                </span>
                {issueStats.active > 0 && (
                  <span
                    className={`text-xs font-mono tabular-nums font-semibold ${
                      issueStats.critical > 0 ? 'text-rose-700' : 'text-slate-500'
                    }`}
                  >
                    {issueStats.active}
                  </span>
                )}
              </button>

              <button
                type="button"
                onClick={() => navigate({ kind: 'activity' })}
                className={`w-full flex items-center justify-between gap-2 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  activeTab.kind === 'activity'
                    ? 'bg-indigo-50 text-indigo-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <span className="flex items-center gap-2.5">
                  <Activity className="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span className="whitespace-nowrap">گزارش رویدادها</span>
                </span>
                {logs.length > 0 && (
                  <span className="text-xs font-mono tabular-nums text-slate-500">
                    {logs.length}
                  </span>
                )}
              </button>

              <button
                type="button"
                onClick={() => navigate({ kind: 'settings' })}
                className={`w-full flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  activeTab.kind === 'settings'
                    ? 'bg-indigo-50 text-indigo-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <Settings className="w-4 h-4 shrink-0" aria-hidden="true" />
                <span className="whitespace-nowrap">تنظیمات عمومی</span>
              </button>
            </div>

            {/* Dynamic Module Navigation */}
            <div className="space-y-1">
              <p className="px-2.5 mb-2 text-xs font-semibold text-slate-400">ابزارهای فروشگاه</p>
              {modules.map((mod) => {
                const isActive =
                  activeTab.kind === 'module' && activeTab.moduleId === mod.id;
                const Icon =
                  mod.id === 'catalog_checker'
                    ? ClipboardCheck
                    : mod.id === 'telegram'
                      ? Send
                      : mod.id === 'content'
                        ? Calendar
                        : MessageSquare;

                return (
                  <button
                    key={mod.id}
                    type="button"
                    onClick={() => navigate({ kind: 'module', moduleId: mod.id })}
                    className={`w-full flex items-center justify-between gap-2 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                      isActive
                        ? 'bg-indigo-50 text-indigo-700 font-semibold'
                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                    }`}
                  >
                    <span className="flex items-center gap-2.5 min-w-0">
                      <Icon className="w-4 h-4 shrink-0" aria-hidden="true" />
                      <span className="truncate">{mod.navLabel}</span>
                    </span>
                    <span className="text-[11px] text-slate-400 whitespace-nowrap shrink-0">
                      {getModuleStateLabel(mod.state, mod.isComingSoon)}
                    </span>
                  </button>
                );
              })}
            </div>

            {/* WordPress Packages & Source Workbench */}
            <div className="space-y-1 pt-4 border-t border-slate-100">
              <p className="px-2.5 mb-2 text-xs font-semibold text-slate-400">خروجی وردپرس</p>
              <button
                type="button"
                onClick={() => navigate({ kind: 'packages' })}
                className={`w-full flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors cursor-pointer ${
                  activeTab.kind === 'packages'
                    ? 'bg-indigo-50 text-indigo-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <Package className="w-4 h-4 shrink-0" aria-hidden="true" />
                <span className="whitespace-nowrap">بسته افزونه‌ها و کد PHP</span>
              </button>
            </div>
          </nav>
        </div>

        <div className="p-4 border-t border-slate-100 text-xs text-slate-400 flex items-center justify-between">
          <span>StorePilot Core</span>
          <span className="font-mono tabular-nums">v1.1.0</span>
        </div>
      </aside>

      {/* Main Content Shell */}
      <div className="flex-1 min-w-0 flex flex-col">
        {/* Clean Top Bar */}
        <header className="sticky top-0 z-20 bg-white border-b border-slate-200 px-4 sm:px-8 py-4 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              onClick={() => setMobileMenuOpen(true)}
              className="lg:hidden p-2 text-slate-600 hover:text-slate-900 border border-slate-200 rounded-lg cursor-pointer"
              aria-label="باز کردن منو"
            >
              <Menu className="w-4 h-4" />
            </button>
            <div className="min-w-0">
              <h1 className="text-base sm:text-lg font-bold text-slate-900 truncate">
                {pageHeading}
              </h1>
              <div className="flex items-center gap-2 text-xs text-slate-500 mt-0.5 truncate">
                <span>{coreSettings.storeDisplayName}</span>
                <span aria-hidden="true">·</span>
                <span
                  className={
                    coreSettings.wcActive
                      ? 'text-emerald-700 font-medium'
                      : 'text-amber-700 font-medium'
                  }
                >
                  {coreSettings.wcActive ? 'ووکامرس متصل است' : 'ووکامرس فعال نیست'}
                </span>
              </div>
            </div>
          </div>

          <div className="flex items-center gap-3 shrink-0">
            <a
              href="/api/plugins/all/download"
              className="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors inline-flex items-center gap-2 whitespace-nowrap shrink-0"
            >
              <Download className="w-3.5 h-3.5" aria-hidden="true" />
              <span className="hidden sm:inline">دانلود افزونه‌های وردپرس</span>
              <span className="sm:hidden">دانلود ZIP</span>
            </a>
          </div>
        </header>

        {/* Main Workspace */}
        <main className="flex-1 p-4 sm:p-8 max-w-7xl w-full mx-auto space-y-6">
          {banner && (
            <div
              role="status"
              className={`p-3.5 rounded-xl border text-sm font-medium ${
                banner.type === 'success'
                  ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                  : 'bg-amber-50 border-amber-200 text-amber-900'
              }`}
            >
              {banner.message}
            </div>
          )}

          {!coreSettings.wcActive && (
            <div
              role="alert"
              className="p-4 rounded-xl bg-amber-50 border border-amber-200 text-sm text-amber-900 flex flex-wrap items-center justify-between gap-3"
            >
              <p>
                <strong>ووکامرس شناسایی نشد:</strong> برای بررسی محصولات و اتصال به سفارش‌ها، لازم است افزونه WooCommerce نصب و فعال باشد. داشبورد مرکزی و مرکز اقدامات بدون خطا در دسترس هستند.
              </p>
              <button
                type="button"
                onClick={() =>
                  setCoreSettings((prev) => ({ ...prev, wcActive: true }))
                }
                className="px-3.5 py-1.5 text-xs font-semibold text-amber-900 bg-white border border-amber-300 rounded-lg hover:bg-amber-100/50 cursor-pointer whitespace-nowrap"
              >
                فعال‌سازی ووکامرس در شبیه‌ساز
              </button>
            </div>
          )}

          {activeTab.kind === 'overview' && (
            <OverviewView
              modules={modules}
              wcActive={coreSettings.wcActive}
              logs={logs}
              issues={actionCenter.issues}
              actionCenterSettings={coreSettings.actionCenter}
              onNavigate={navigate}
              onActivateModule={handleActivateModule}
            />
          )}

          {activeTab.kind === 'action_center' && (
            <ActionCenterView
              issues={actionCenter.issues}
              settings={coreSettings.actionCenter}
              onTransitionStatus={handleTransitionIssueStatus}
              onBulkTransition={handleBulkTransitionIssues}
              onEditProduct={handleEditProductFromAnywhere}
              onRecheckProduct={(pid) => handleRecheckProduct(pid)}
              onNavigate={navigate}
            />
          )}

          {activeTab.kind === 'activity' && (
            <ActivityLogView
              logs={logs}
              onClearLogs={() => {
                setLogs([]);
                dedupKeysRef.current.clear();
                showFlash('success', 'گزارش رویدادها با موفقیت پاکسازی شد.');
              }}
            />
          )}

          {activeTab.kind === 'settings' && (
            <GlobalSettingsView
              coreSettings={coreSettings}
              modules={modules}
              onSaveCoreSettings={setCoreSettings}
              onChangeModuleState={handleChangeModuleState}
            />
          )}

          {activeTab.kind === 'packages' && <PluginPackagesView />}

          {activeTab.kind === 'module' && activeModuleRecord && (
            activeModuleRecord.id === 'catalog_checker' &&
            activeModuleRecord.state === 'active' ? (
              <CatalogCheckerView
                wcActive={coreSettings.wcActive}
                products={catalogProducts}
                scanState={scanState}
                settings={catalogSettings}
                issues={actionCenter.issues}
                editingProductId={editingProductId}
                onStartScan={handleStartScan}
                onPauseScan={handlePauseScan}
                onResumeScan={handleResumeScan}
                onCancelScan={handleCancelScan}
                onRecheckProduct={(pid) => handleRecheckProduct(pid)}
                onOpenEditProduct={setEditingProductId}
                onSaveProductEdits={handleSaveProductEdits}
                onSaveSettings={(next) => {
                  setCatalogSettings(next);
                  showFlash('success', 'تنظیمات بررسی سلامت محصولات با موفقیت ذخیره شد.');
                }}
                onResetSettings={() => {
                  setCatalogSettings(DEFAULT_CATALOG_CHECKER_SETTINGS);
                  showFlash('success', 'تنظیمات بررسی محصولات به حالت پیش‌فرض بازگردانی شد.');
                }}
                onNavigate={navigate}
              />
            ) : activeModuleRecord.id === 'telegram' &&
              activeModuleRecord.state === 'active' ? (
              <TelegramModuleView
                storeName={coreSettings.storeDisplayName}
                wcActive={coreSettings.wcActive}
                settings={telegramSettings}
                onSaveSettings={(next, msg) => {
                  setTelegramSettings(next);
                  showFlash('success', msg);
                }}
                onTestConnection={handleTestConnection}
                onSendTestMessage={handleSendTestMessage}
                onSimulateStoreEvent={handleSimulateStoreEvent}
              />
            ) : (
              <ModuleFallbackView
                module={activeModuleRecord}
                onActivateModule={handleActivateModule}
                onNavigate={navigate}
              />
            )
          )}
        </main>
      </div>
    </div>
  );
}
