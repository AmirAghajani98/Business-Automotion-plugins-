import { useState } from 'react';
import { CheckCircle2, RefreshCw, Send, ShieldCheck, Smartphone, XCircle } from 'lucide-react';
import type { TelegramEventKey, TelegramSettingsState } from '../types/storepilot';
import {
  buildPersianTelegramPreview,
  EVENT_DEFINITIONS,
  maskBotToken,
} from '../utils/telegramFormat';

interface TelegramModuleViewProps {
  storeName: string;
  wcActive: boolean;
  settings: TelegramSettingsState;
  onSaveSettings: (next: TelegramSettingsState, feedbackMessage: string) => void;
  onTestConnection: () => Promise<{ ok: boolean; message: string }>;
  onSendTestMessage: () => Promise<{ ok: boolean; message: string }>;
  onSimulateStoreEvent: (eventKey: TelegramEventKey, objectId: number) => Promise<{ ok: boolean; message: string }>;
}

export function TelegramModuleView({
  storeName,
  wcActive,
  settings,
  onSaveSettings,
  onTestConnection,
  onSendTestMessage,
  onSimulateStoreEvent,
}: TelegramModuleViewProps) {
  const [enabled, setEnabled] = useState(settings.enabled);
  const [tokenInput, setTokenInput] = useState('');
  const [clearToken, setClearToken] = useState(false);
  const [chatId, setChatId] = useState(settings.chatId);
  const [isConstantOverride, setIsConstantOverride] = useState(settings.isConstantOverride);
  const [useLiveApi, setUseLiveApi] = useState(settings.useLiveTelegramApi);
  const [simulateTransientError, setSimulateTransientError] = useState(settings.simulateTransientError);
  const [events, setEvents] = useState<Record<TelegramEventKey, boolean>>(settings.events);

  const [previewEvent, setPreviewEvent] = useState<TelegramEventKey>('new_order');
  const [customOrderId, setCustomOrderId] = useState<string>('1048');
  const [busyAction, setBusyAction] = useState<string | null>(null);
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  const isConfigured = enabled && settings.hasToken && settings.chatId.trim() !== '';

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    setFeedback(null);

    const trimmedChat = chatId.trim();
    if (trimmedChat && !/^(-?\d{4,20}|@[A-Za-z0-9_]{5,64})$/.test(trimmedChat)) {
      setFeedback({
        type: 'error',
        message: 'شناسه چت (Chat ID) معتبر نیست. باید یک عدد (مانند 123456789 یا -100...) یا شناسه کانال با @ باشد.',
      });
      return;
    }

    let nextHasToken = settings.hasToken;
    let nextMasked = settings.maskedToken;
    let nextLiveToken = settings.liveBotToken;
    let nextVerified = settings.connectionVerified;
    let nextBotUsername = settings.verifiedBotUsername;

    const trimmedToken = tokenInput.trim();
    if (!isConstantOverride) {
      if (clearToken) {
        nextHasToken = false;
        nextMasked = '';
        nextLiveToken = '';
        nextVerified = false;
        nextBotUsername = '';
      } else if (trimmedToken) {
        if (!/^\d{6,15}:[A-Za-z0-9_-]{20,100}$/.test(trimmedToken)) {
          setFeedback({
            type: 'error',
            message: 'قالب توکن ربات تلگرام صحیح نیست. توکن دریافتی از BotFather را کامل و بدون فاصله وارد کنید.',
          });
          return;
        }
        nextHasToken = true;
        nextMasked = maskBotToken(trimmedToken);
        nextLiveToken = trimmedToken;
        nextVerified = false;
        nextBotUsername = '';
      }
    } else if (!nextHasToken) {
      nextHasToken = true;
      nextMasked = '71024••••••••••••wpCF';
    }

    onSaveSettings(
      {
        enabled,
        hasToken: nextHasToken,
        maskedToken: nextMasked,
        liveBotToken: nextLiveToken,
        isConstantOverride,
        chatId: trimmedChat,
        connectionVerified: nextVerified,
        verifiedBotUsername: nextBotUsername,
        useLiveTelegramApi: useLiveApi,
        simulateTransientError,
        events,
      },
      'تنظیمات اتصال تلگرام با موفقیت ذخیره و رمزنگاری شد.'
    );

    setTokenInput('');
    setClearToken(false);
    setFeedback({
      type: 'success',
      message: 'تنظیمات اتصال تلگرام با موفقیت ذخیره شد. توکن ربات به‌صورت رمزنگاری‌شده نگهداری می‌شود.',
    });
  };

  const handleTestConnection = async () => {
    setBusyAction('test_connection');
    setFeedback(null);
    const res = await onTestConnection();
    setFeedback({ type: res.ok ? 'success' : 'error', message: res.message });
    setBusyAction(null);
  };

  const handleSendTest = async () => {
    setBusyAction('send_test');
    setFeedback(null);
    const res = await onSendTestMessage();
    setFeedback({ type: res.ok ? 'success' : 'error', message: res.message });
    setBusyAction(null);
  };

  const handleTriggerSimulatedEvent = async (eventKey: TelegramEventKey) => {
    setPreviewEvent(eventKey);
    const parsedId = Math.max(1, parseInt(customOrderId, 10) || 1048);
    setBusyAction(eventKey);
    setFeedback(null);
    const res = await onSimulateStoreEvent(eventKey, parsedId);
    setFeedback({ type: res.ok ? 'success' : 'error', message: res.message });
    setBusyAction(null);
  };

  const previewData = buildPersianTelegramPreview(
    previewEvent,
    storeName,
    Math.max(1, parseInt(customOrderId, 10) || 1048)
  );

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {/* Main Configuration Form */}
        <section className="xl:col-span-7 bg-white border border-slate-200 rounded-xl p-6 space-y-6">
          <div className="flex flex-wrap items-start justify-between gap-4 pb-4 border-b border-slate-100">
            <div>
              <h2 className="text-lg font-bold text-slate-900">اتصال فروشگاه به تلگرام</h2>
              <p className="text-sm text-slate-500 mt-1">
                تنظیمات ربات اختصاصی فروشگاه (BotFather) و انتخاب رویدادهای قابل ارسال.
              </p>
            </div>
            <div className="text-xs font-semibold">
              {isConfigured && settings.connectionVerified ? (
                <span className="text-emerald-700">
                  متصل ({settings.verifiedBotUsername ? `@${settings.verifiedBotUsername}` : 'تاییدشده'})
                </span>
              ) : isConfigured ? (
                <span className="text-amber-700">آماده بررسی اتصال</span>
              ) : (
                <span className="text-slate-500">پیکربندی نشده</span>
              )}
            </div>
          </div>

          {feedback && (
            <div
              role="status"
              className={`flex items-start gap-2.5 p-3.5 rounded-lg border text-sm ${
                feedback.type === 'success'
                  ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                  : 'bg-rose-50 border-rose-200 text-rose-900'
              }`}
            >
              {feedback.type === 'success' ? (
                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" aria-hidden="true" />
              ) : (
                <XCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" aria-hidden="true" />
              )}
              <span>{feedback.message}</span>
            </div>
          )}

          <form onSubmit={handleSave} className="space-y-5">
            <label className="flex items-center gap-3 cursor-pointer">
              <input
                type="checkbox"
                checked={enabled}
                onChange={(e) => setEnabled(e.target.checked)}
                className="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
              />
              <span className="text-sm font-semibold text-slate-900">
                فعال‌سازی ارسال اعلان‌های تلگرام برای این فروشگاه
              </span>
            </label>

            <div className="space-y-2">
              <div className="flex items-center justify-between gap-2">
                <label htmlFor="tg-bot-token" className="text-sm font-semibold text-slate-800">
                  توکن ربات تلگرام (Bot Token)
                </label>
                <label className="inline-flex items-center gap-1.5 text-xs text-slate-500 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={isConstantOverride}
                    onChange={(e) => setIsConstantOverride(e.target.checked)}
                    className="rounded border-slate-300 text-indigo-600"
                  />
                  <span>شبیه‌سازی ثابت wp-config.php</span>
                </label>
              </div>

              {isConstantOverride ? (
                <>
                  <input
                    id="tg-bot-token"
                    type="text"
                    disabled
                    value={settings.maskedToken || '71024••••••••••••wpCF'}
                    className="w-full px-3.5 py-2.5 text-sm font-mono tabular-nums-ltr bg-slate-50 border border-slate-200 rounded-lg text-slate-500"
                  />
                  <p className="text-xs text-slate-500">
                    توکن از طریق ثابت <code className="font-mono">STOREPILOT_TELEGRAM_BOT_TOKEN</code> در فایل <code className="font-mono">wp-config.php</code> قفل شده و در دیتابیس ذخیره نمی‌شود.
                  </p>
                </>
              ) : (
                <>
                  <input
                    id="tg-bot-token"
                    type="password"
                    autoComplete="new-password"
                    value={tokenInput}
                    onChange={(e) => setTokenInput(e.target.value)}
                    placeholder={
                      settings.hasToken
                        ? settings.maskedToken
                        : 'مثال: 7102489123:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxx'
                    }
                    className="w-full px-3.5 py-2.5 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100"
                  />
                  {settings.hasToken && (
                    <div className="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                      <span className="text-xs text-slate-500 flex items-center gap-1.5">
                        <ShieldCheck className="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                        <span>ذخیره‌شده با رمزنگاری AES-256-GCM (نمایش ماسک‌شده: <code className="font-mono">{settings.maskedToken}</code>)</span>
                      </span>
                      <label className="inline-flex items-center gap-1.5 text-xs text-rose-700 cursor-pointer">
                        <input
                          type="checkbox"
                          checked={clearToken}
                          onChange={(e) => setClearToken(e.target.checked)}
                          className="rounded border-slate-300 text-rose-600"
                        />
                        <span>حذف توکن فعلی</span>
                      </label>
                    </div>
                  )}
                </>
              )}
            </div>

            <div className="space-y-1.5">
              <label htmlFor="tg-chat-id" className="text-sm font-semibold text-slate-800">
                شناسه چت مقصد (Chat ID)
              </label>
              <input
                id="tg-chat-id"
                type="text"
                value={chatId}
                onChange={(e) => setChatId(e.target.value)}
                placeholder="مثال: 123456789 یا -1001234567890"
                className="w-full px-3.5 py-2.5 text-sm font-mono tabular-nums-ltr bg-white border border-slate-300 rounded-lg text-slate-900 focus:outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100"
              />
              <p className="text-xs text-slate-500">
                شناسه عددی اکانت مدیر فروشگاه یا گروه/کانال دریافت اعلان‌های سفارش.
              </p>
            </div>

            {/* Delivery Test Mode Options (Preview Workbench Utility) */}
            <div className="pt-4 border-t border-slate-100 space-y-3">
              <p className="text-xs font-semibold text-slate-500">حالت تست در پیش‌نمایش زنده</p>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label className="flex items-start gap-2.5 p-3 rounded-lg border border-slate-200 cursor-pointer hover:bg-slate-50/70">
                  <input
                    type="checkbox"
                    checked={useLiveApi}
                    onChange={(e) => setUseLiveApi(e.target.checked)}
                    className="mt-0.5 rounded border-slate-300 text-indigo-600"
                  />
                  <span className="text-xs leading-5">
                    <strong className="block text-slate-800">ارسال واقعی به Telegram Bot API</strong>
                    <span className="text-slate-500">در صورت وارد کردن توکن و چت واقعی، درخواست از طریق سرور پروکسی ارسال می‌شود.</span>
                  </span>
                </label>

                <label className="flex items-start gap-2.5 p-3 rounded-lg border border-slate-200 cursor-pointer hover:bg-slate-50/70">
                  <input
                    type="checkbox"
                    checked={simulateTransientError}
                    onChange={(e) => setSimulateTransientError(e.target.checked)}
                    className="mt-0.5 rounded border-slate-300 text-indigo-600"
                  />
                  <span className="text-xs leading-5">
                    <strong className="block text-slate-800">شبیه‌سازی اختلال موقت تلگرام</strong>
                    <span className="text-slate-500">برای آزمایش صف تلاش مجدد WP-Cron و اطمینان از عدم توقف ثبت سفارش.</span>
                  </span>
                </label>
              </div>
            </div>

            {/* Granular 6-Event Notification Toggles */}
            <div className="pt-4 border-t border-slate-100 space-y-3">
              <div>
                <h3 className="text-base font-bold text-slate-900">مدیریت اعلان‌های فروشگاه</h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  هر رویداد ووکامرس را به‌صورت جداگانه فعال یا غیرفعال کنید.
                </p>
              </div>

              <div className="divide-y divide-slate-100">
                {EVENT_DEFINITIONS.map((item) => (
                  <label
                    key={item.key}
                    className="py-3 flex items-start justify-between gap-4 cursor-pointer"
                  >
                    <div>
                      <span className="block text-sm font-semibold text-slate-900">{item.label}</span>
                      <span className="block text-xs text-slate-500 mt-0.5">{item.description}</span>
                    </div>
                    <input
                      type="checkbox"
                      checked={events[item.key]}
                      onChange={(e) =>
                        setEvents((prev) => ({
                          ...prev,
                          [item.key]: e.target.checked,
                        }))
                      }
                      className="mt-1 w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 shrink-0"
                    />
                  </label>
                ))}
              </div>
            </div>

            <div className="pt-4 border-t border-slate-100 flex flex-wrap items-center gap-3">
              <button
                type="submit"
                className="px-5 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer"
              >
                ذخیره تنظیمات
              </button>

              <button
                type="button"
                disabled={busyAction !== null}
                onClick={handleTestConnection}
                className="px-4 py-2.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 disabled:opacity-50 rounded-lg transition-colors inline-flex items-center gap-2 whitespace-nowrap shrink-0 cursor-pointer"
              >
                <RefreshCw className={`w-3.5 h-3.5 ${busyAction === 'test_connection' ? 'animate-spin' : ''}`} aria-hidden="true" />
                <span>{busyAction === 'test_connection' ? 'در حال بررسی...' : 'بررسی اتصال ربات'}</span>
              </button>

              <button
                type="button"
                disabled={busyAction !== null}
                onClick={handleSendTest}
                className="px-4 py-2.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 disabled:opacity-50 rounded-lg transition-colors inline-flex items-center gap-2 whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Send className="w-3.5 h-3.5" aria-hidden="true" />
                <span>{busyAction === 'send_test' ? 'در حال ارسال...' : 'ارسال پیام آزمایشی'}</span>
              </button>
            </div>
          </form>
        </section>

        {/* Side Column: Persian BotFather Guide + Live Mobile Preview & Event Tester */}
        <aside className="xl:col-span-5 space-y-6">
          {/* Interactive WooCommerce Event Simulator + Mobile Preview */}
          <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
            <div className="flex items-center justify-between gap-2">
              <div>
                <h3 className="text-base font-bold text-slate-900">آزمایش رویدادهای ووکامرس</h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  رویدادهای واقعی فروشگاه را شبیه‌سازی کنید و جلوگیری از پیام تکراری را بسنجید.
                </p>
              </div>
              <Smartphone className="w-4 h-4 text-slate-400 shrink-0" aria-hidden="true" />
            </div>

            {!wcActive && (
              <p className="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-3">
                ووکامرس در محیط شبیه‌ساز غیرفعال است. برای آزمایش رویدادهای فروشگاهی، آن را در بخش «تنظیمات عمومی» فعال کنید.
              </p>
            )}

            <div className="flex items-center gap-3">
              <label htmlFor="sim-order-id" className="text-xs font-semibold text-slate-700 whitespace-nowrap">
                شناسه سفارش / محصول:
              </label>
              <input
                id="sim-order-id"
                type="number"
                min={1}
                value={customOrderId}
                onChange={(e) => setCustomOrderId(e.target.value)}
                className="w-28 px-3 py-1.5 text-xs font-mono tabular-nums-ltr border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-600"
              />
              <button
                type="button"
                onClick={() => setCustomOrderId(String((parseInt(customOrderId, 10) || 1048) + 1))}
                className="text-xs font-medium text-indigo-600 hover:text-indigo-700 cursor-pointer whitespace-nowrap"
              >
                شناسه جدید +
              </button>
            </div>

            <div className="grid grid-cols-2 gap-2">
              {EVENT_DEFINITIONS.map((ev) => (
                <button
                  key={ev.key}
                  type="button"
                  disabled={!wcActive || busyAction !== null}
                  onClick={() => handleTriggerSimulatedEvent(ev.key)}
                  className={`px-3 py-2 text-xs font-medium rounded-lg border text-right transition-colors disabled:opacity-50 cursor-pointer ${
                    previewEvent === ev.key
                      ? 'bg-indigo-50 border-indigo-200 text-indigo-800'
                      : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'
                  }`}
                >
                  {ev.label}
                </button>
              ))}
            </div>

            {/* Mobile Telegram Message Preview */}
            <div className="pt-3 border-t border-slate-100 space-y-2">
              <div className="flex items-center justify-between text-xs text-slate-500">
                <span>پیش‌نمایش پیام در موبایل تلگرام</span>
                <span className="font-mono">HTML · UTF-8</span>
              </div>
              <div className="bg-slate-900 text-slate-100 rounded-xl p-4 text-xs leading-6 whitespace-pre-line font-sans">
                {previewData.plainLines.join('\n')}
              </div>
            </div>
          </section>

          {/* Persian BotFather Instructions */}
          <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
            <div>
              <h3 className="text-base font-bold text-slate-900">راهنمای سریع اتصال ربات تلگرام</h3>
              <p className="text-xs text-slate-500 mt-1">
                بدون نیاز به دانش برنامه‌نویسی در ۵ مرحله کوتاه متصل شوید:
              </p>
            </div>

            <ol className="list-decimal pr-5 space-y-2.5 text-xs text-slate-600 leading-6">
              <li>
                در تلگرام وارد ربات رسمی <code className="font-mono text-slate-800">@BotFather</code> شوید و دستور <code className="font-mono text-slate-800">/newbot</code> را بفرستید.
              </li>
              <li>
                نام و نام کاربری ربات را وارد کنید و توکن دریافتی (Bot Token) را کپی نمایید.
              </li>
              <li>
                وارد ربات جدید خود شوید و دکمه <strong>Start</strong> را بزنید تا ربات مجاز به ارسال پیام باشد.
              </li>
              <li>
                برای یافتن شناسه چت (Chat ID)، در تلگرام به ربات <code className="font-mono text-slate-800">@userinfobot</code> پیام دهید و عدد <code className="font-mono text-slate-800">Id</code> خود را کپی کنید.
              </li>
              <li>
                توکن و شناسه چت را در فرم مقابل ذخیره کنید و با دکمه «ارسال پیام آزمایشی» از عملکرد آن مطمئن شوید.
              </li>
            </ol>

            <div className="pt-4 border-t border-slate-100 text-xs text-slate-500 leading-6">
              <strong className="text-slate-800 block mb-1">تضمین پایداری سفارش‌ها:</strong>
              در صورت اختلال یا کندی تلگرام، ثبت سفارش در ووکامرس متوقف نمی‌شود. پیام ناموفق حداکثر تا ۳ بار در پس‌زمینه (WP-Cron) تلاش مجدد شده و در گزارش رویدادها ثبت می‌گردد.
            </div>
          </section>
        </aside>
      </div>
    </div>
  );
}
