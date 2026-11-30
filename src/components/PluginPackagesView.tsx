import { useEffect, useState } from 'react';
import { Check, Copy, Download, FileCode2, FolderArchive, Package } from 'lucide-react';
import type { PluginPackageMeta } from '../types/storepilot';

export function PluginPackagesView() {
  const [plugins, setPlugins] = useState<PluginPackageMeta[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [selectedSlug, setSelectedSlug] = useState<string>('storepilot-core');
  const [selectedFile, setSelectedFile] = useState<string>('storepilot-core.php');
  const [fileContent, setFileContent] = useState<string>('');
  const [loadingFile, setLoadingFile] = useState<boolean>(false);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    let cancelled = false;
    fetch('/api/plugins')
      .then((res) => res.json())
      .then((data: { ok: boolean; plugins?: PluginPackageMeta[] }) => {
        if (cancelled) return;
        if (data.ok && Array.isArray(data.plugins)) {
          setPlugins(data.plugins);
          const first = data.plugins[0];
          if (first && first.files.length > 0) {
            setSelectedSlug(first.slug);
            setSelectedFile(first.files[0].relativePath);
          }
        } else {
          setError('دریافت فهرست افزونه‌ها با خطا مواجه شد.');
        }
      })
      .catch(() => {
        if (!cancelled) setError('امکان ارتباط با سرور برای خواندن فایل‌های افزونه وجود ندارد.');
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, []);

  useEffect(() => {
    if (!selectedSlug || !selectedFile) return;
    let cancelled = false;
    setLoadingFile(true);
    fetch(`/api/plugins/${encodeURIComponent(selectedSlug)}/file?path=${encodeURIComponent(selectedFile)}`)
      .then((res) => res.json())
      .then((data: { ok: boolean; content?: string; error?: string }) => {
        if (cancelled) return;
        if (data.ok && typeof data.content === 'string') {
          setFileContent(data.content);
        } else {
          setFileContent(data.error || 'خطا در خواندن فایل');
        }
      })
      .catch(() => {
        if (!cancelled) setFileContent('خطا در بارگذاری محتوای فایل');
      })
      .finally(() => {
        if (!cancelled) setLoadingFile(false);
      });

    return () => {
      cancelled = true;
    };
  }, [selectedSlug, selectedFile]);

  const activePlugin = plugins.find((p) => p.slug === selectedSlug) ?? plugins[0];

  const handleSelectPlugin = (plugin: PluginPackageMeta) => {
    setSelectedSlug(plugin.slug);
    if (plugin.files.length > 0) {
      const mainFile =
        plugin.files.find((f) => f.relativePath === `${plugin.slug}.php`) ?? plugin.files[0];
      setSelectedFile(mainFile.relativePath);
    }
  };

  const handleCopyCode = async () => {
    try {
      await navigator.clipboard.writeText(fileContent);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2000);
    } catch {
      setCopied(false);
    }
  };

  return (
    <div className="space-y-8">
      {/* Header & All-in-One Download Action */}
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-slate-900">بسته‌های قابل نصب افزونه‌های وردپرس</h2>
          <p className="text-sm text-slate-500 mt-1">
            هر چهار افزونه مستقل با کد کامل PHP آماده نصب مستقیم در وردپرس (افزونه‌ها ← افزودن افزونه تازه ← بارگذاری افزونه).
          </p>
        </div>
        <a
          href="/api/plugins/all/download"
          className="px-4 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors inline-flex items-center gap-2 whitespace-nowrap shrink-0"
        >
          <FolderArchive className="w-4 h-4" aria-hidden="true" />
          <span>دانلود هر ۴ افزونه یکجا (Bundle ZIP)</span>
        </a>
      </div>

      {error && (
        <div className="p-4 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">
          {error}
        </div>
      )}

      {/* 4 Plugin Download Cards */}
      {loading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {[1, 2, 3, 4].map((i) => (
            <div key={i} className="h-40 bg-white border border-slate-200 rounded-xl animate-pulse" />
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {plugins.map((plugin) => {
            const isSelected = plugin.slug === selectedSlug;
            return (
              <article
                key={plugin.slug}
                className={`bg-white border rounded-xl p-5 flex flex-col justify-between gap-4 transition-colors ${
                  isSelected ? 'border-indigo-500' : 'border-slate-200'
                }`}
              >
                <div className="space-y-2">
                  <div className="flex items-center justify-between gap-2 text-xs text-slate-500">
                    <span className="font-mono font-semibold text-slate-700">{plugin.slug}/</span>
                    <div className="flex items-center gap-2">
                      <span>{plugin.phase}</span>
                      <span aria-hidden="true">·</span>
                      <span className="font-mono tabular-nums">v{plugin.version}</span>
                      <span aria-hidden="true">·</span>
                      <span className="font-mono tabular-nums">{plugin.fileCount} فایل</span>
                    </div>
                  </div>
                  <h3 className="text-base font-bold text-slate-900">{plugin.persianName}</h3>
                  <p className="text-xs text-slate-600 leading-6">{plugin.description}</p>
                </div>

                <div className="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                  <button
                    type="button"
                    onClick={() => handleSelectPlugin(plugin)}
                    className="px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg transition-colors inline-flex items-center gap-1.5 cursor-pointer"
                  >
                    <FileCode2 className="w-3.5 h-3.5" aria-hidden="true" />
                    <span>مشاهده سورس کد</span>
                  </button>

                  <a
                    href={`/api/plugins/${plugin.slug}/download`}
                    className="px-3.5 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors inline-flex items-center gap-1.5"
                  >
                    <Download className="w-3.5 h-3.5" aria-hidden="true" />
                    <span>دانلود {plugin.slug}.zip</span>
                  </a>
                </div>
              </article>
            );
          })}
        </div>
      )}

      {/* Interactive Source Code Inspector */}
      {activePlugin && (
        <section className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50/70">
            <div className="flex items-center gap-2.5">
              <Package className="w-4 h-4 text-indigo-600" aria-hidden="true" />
              <h3 className="text-sm font-bold text-slate-900">
                مرورگر سورس کد: <span className="font-mono">{activePlugin.slug}</span>
              </h3>
            </div>

            <div className="flex items-center gap-2">
              <span className="text-xs font-mono text-slate-500">{selectedFile}</span>
              <button
                type="button"
                onClick={handleCopyCode}
                className="px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg inline-flex items-center gap-1.5 cursor-pointer"
              >
                {copied ? (
                  <>
                    <Check className="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                    <span>کپی شد</span>
                  </>
                ) : (
                  <>
                    <Copy className="w-3.5 h-3.5" aria-hidden="true" />
                    <span>کپی فایل</span>
                  </>
                )}
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-12 min-h-[460px]">
            {/* File List */}
            <aside className="lg:col-span-4 border-b lg:border-b-0 lg:border-l border-slate-200 bg-slate-50/40 p-3 space-y-1 max-h-[540px] overflow-y-auto">
              {activePlugin.files.map((file) => {
                const active = file.relativePath === selectedFile;
                return (
                  <button
                    key={file.relativePath}
                    type="button"
                    onClick={() => setSelectedFile(file.relativePath)}
                    className={`w-full text-left px-3 py-2 rounded-lg font-mono text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer ${
                      active
                        ? 'bg-indigo-50 text-indigo-800 font-semibold'
                        : 'text-slate-600 hover:bg-slate-100'
                    }`}
                    dir="ltr"
                  >
                    <span className="truncate">{file.relativePath}</span>
                    <span className="text-[11px] text-slate-400 shrink-0 tabular-nums">
                      {(file.size / 1024).toFixed(1)} KB
                    </span>
                  </button>
                );
              })}
            </aside>

            {/* Code Viewport */}
            <div className="lg:col-span-8 bg-slate-950 text-slate-100 p-4 overflow-auto max-h-[540px]" dir="ltr">
              {loadingFile ? (
                <p className="text-xs font-mono text-slate-400">Loading source file...</p>
              ) : (
                <pre className="text-xs font-mono leading-6 m-0 whitespace-pre">
                  <code>{fileContent}</code>
                </pre>
              )}
            </div>
          </div>
        </section>
      )}

      {/* Installation & Acceptance Testing Guide */}
      <section className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
        <h3 className="text-base font-bold text-slate-900">راهنمای نصب و آزمایش در وردپرس واقعی</h3>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs text-slate-600 leading-6">
          <div className="space-y-2">
            <h4 className="text-sm font-bold text-slate-900">مراحل نصب و فعال‌سازی</h4>
            <ol className="list-decimal pr-5 space-y-1.5">
              <li>ابتدا <code className="font-mono">storepilot-core.zip</code> را بارگذاری و فعال کنید و مطمئن شوید داشبورد بدون خطا باز می‌شود.</li>
              <li>در ادامه <code className="font-mono">storepilot-telegram.zip</code> را نصب و فعال کنید (در صورت نبود Core هشدار فارسی بدون خطای PHP نمایش می‌دهد).</li>
              <li>در صورت تمایل، پوسته‌های <code className="font-mono">storepilot-content.zip</code> و <code className="font-mono">storepilot-ai-assistant.zip</code> را نصب کنید تا ثبت مستقل ماژول‌ها را ببینید.</li>
              <li>اختیاری: برای امنیت بیشتر می‌توانید ثابت <code className="font-mono">STOREPILOT_TELEGRAM_BOT_TOKEN</code> را در <code className="font-mono">wp-config.php</code> تعریف کنید.</li>
            </ol>
          </div>
          <div className="space-y-2">
            <h4 className="text-sm font-bold text-slate-900">چک‌لیست پذیرش (Acceptance Testing)</h4>
            <ul className="list-disc pr-5 space-y-1.5">
              <li>ذخیره توکن و بررسی ماسک شدن آن پس از بارگذاری مجدد صفحه (عدم حضور توکن در HTML/JS).</li>
              <li>کلیک روی «بررسی اتصال ربات» و «ارسال پیام آزمایشی» و مشاهده ثبت نتیجه در «گزارش رویدادها».</li>
              <li>ثبت یک سفارش آزمایشی ووکامرس، تایید پرداخت، لغو و بازپرداخت و بررسی عدم ارسال پیام تکراری.</li>
              <li>کاهش موجودی یک محصول به آستانه کمبود و صفر برای بررسی هشدارهای موجودی.</li>
            </ul>
          </div>
        </div>
      </section>
    </div>
  );
}
