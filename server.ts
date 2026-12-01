import express from 'express';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import JSZip from 'jszip';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PLUGINS_ROOT = path.resolve(__dirname, 'wordpress-plugins');
const PORT = 3000;

const ALLOWED_PLUGINS = [
  {
    slug: 'storepilot-core',
    name: 'StorePilot Core',
    persianName: 'هسته مرکزی StorePilot + مرکز اقدامات',
    version: '1.1.0',
    phase: 'عملیاتی (هسته + مرکز اقدامات)',
    description: 'داشبورد یکپارچه، مرکز اقدامات بومی با جداول اختصاصی و امتیاز سلامت فروشگاه، قرارداد ثبت ماژول‌ها و گزارش رویدادها.',
  },
  {
    slug: 'storepilot-catalog-checker',
    name: 'StorePilot Catalog Checker',
    persianName: 'بررسی سلامت محصولات',
    version: '1.0.0',
    phase: 'عملیاتی (ماژول مستقل)',
    description: 'بررسی ۹ گروه استاندارد کیفیت محصولات ووکامرس (تصویر، قیمت، موجودی، SKU، تنوع) با اسکن دسته‌ای پس‌زمینه و ارسال به مرکز اقدامات.',
  },
  {
    slug: 'storepilot-telegram',
    name: 'StorePilot Telegram',
    persianName: 'اتوماسیون تلگرام فروشگاه',
    version: '1.0.0',
    phase: 'عملیاتی (ماژول مستقل)',
    description: 'اتصال امن به Telegram Bot API، ۶ رویداد ووکامرس با جلوگیری از تکرار و صف تلاش مجدد WP-Cron.',
  },
  {
    slug: 'storepilot-content',
    name: 'StorePilot Content',
    persianName: 'استودیو محتوا (پوسته فاز بعدی)',
    version: '0.1.0',
    phase: 'پوسته آماده',
    description: 'افزونه مستقل برای ثبت متادیتای ماژول استودیو محتوا بدون وابستگی به هوش مصنوعی.',
  },
  {
    slug: 'storepilot-ai-assistant',
    name: 'StorePilot AI Assistant',
    persianName: 'دستیار هوشمند مشتریان (پوسته فاز بعدی)',
    version: '0.1.0',
    phase: 'پوسته آماده',
    description: 'افزونه مستقل برای ثبت متادیتای ماژول دستیار هوشمند.',
  },
] as const;

const ALLOWED_SLUGS = new Set<string>(ALLOWED_PLUGINS.map((p) => p.slug));

interface PluginFileEntry {
  relativePath: string;
  size: number;
  language: string;
}

function detectLanguage(filePath: string): string {
  const ext = path.extname(filePath).toLowerCase();
  if (ext === '.php') return 'php';
  if (ext === '.css') return 'css';
  if (ext === '.js') return 'javascript';
  return 'text';
}

function collectFilesRecursive(dir: string, baseDir: string, acc: PluginFileEntry[] = []): PluginFileEntry[] {
  if (!fs.existsSync(dir)) return acc;
  const entries = fs.readdirSync(dir, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name));
  for (const entry of entries) {
    const full = path.resolve(dir, entry.name);
    if (!full.startsWith(baseDir + path.sep)) continue;
    if (entry.isDirectory()) {
      collectFilesRecursive(full, baseDir, acc);
    } else if (entry.isFile()) {
      const stat = fs.statSync(full);
      acc.push({
        relativePath: path.relative(baseDir, full).split(path.sep).join('/'),
        size: stat.size,
        language: detectLanguage(full),
      });
    }
  }
  return acc;
}

function addPluginDirToZip(zip: JSZip, pluginSlug: string): void {
  const pluginDir = path.resolve(PLUGINS_ROOT, pluginSlug);
  if (!pluginDir.startsWith(PLUGINS_ROOT + path.sep) || !fs.existsSync(pluginDir)) {
    return;
  }
  const files = collectFilesRecursive(pluginDir, pluginDir);
  for (const file of files) {
    const absPath = path.resolve(pluginDir, file.relativePath);
    if (!absPath.startsWith(pluginDir + path.sep)) continue;
    const content = fs.readFileSync(absPath);
    zip.file(`${pluginSlug}/${file.relativePath}`, content);
  }
}

function redactToken(text: string, token: string): string {
  let clean = text;
  if (token) {
    clean = clean.split(token).join('[REDACTED]');
    clean = clean.split(encodeURIComponent(token)).join('[REDACTED]');
  }
  return clean.replace(/\b\d{6,15}:[A-Za-z0-9_-]{20,}\b/g, '[REDACTED]');
}

async function startServer() {
  const app = express();
  app.use(express.json({ limit: '100kb' }));

  // 1. List all 4 WordPress plugins and their complete file trees.
  app.get('/api/plugins', (_req, res) => {
    const plugins = ALLOWED_PLUGINS.map((meta) => {
      const dir = path.resolve(PLUGINS_ROOT, meta.slug);
      const files = collectFilesRecursive(dir, dir);
      const totalBytes = files.reduce((sum, f) => sum + f.size, 0);
      return {
        ...meta,
        fileCount: files.length,
        totalBytes,
        files,
      };
    });

    res.json({ ok: true, plugins });
  });

  // 2. Read individual plugin source file safely (path-confined to PLUGINS_ROOT).
  app.get('/api/plugins/:slug/file', (req, res) => {
    const slug = String(req.params.slug || '');
    const relPath = String(req.query.path || '');

    if (!ALLOWED_SLUGS.has(slug)) {
      res.status(404).json({ ok: false, error: 'افزونه مورد نظر یافت نشد.' });
      return;
    }

    if (!relPath || relPath.includes('\0')) {
      res.status(400).json({ ok: false, error: 'مسیر فایل نامعتبر است.' });
      return;
    }

    const pluginDir = path.resolve(PLUGINS_ROOT, slug);
    const resolvedFile = path.resolve(pluginDir, relPath);

    if (!resolvedFile.startsWith(pluginDir + path.sep) || !fs.existsSync(resolvedFile) || !fs.statSync(resolvedFile).isFile()) {
      res.status(404).json({ ok: false, error: 'فایل مورد نظر یافت نشد.' });
      return;
    }

    const content = fs.readFileSync(resolvedFile, 'utf8');
    res.json({
      ok: true,
      slug,
      relativePath: path.relative(pluginDir, resolvedFile).split(path.sep).join('/'),
      language: detectLanguage(resolvedFile),
      content,
    });
  });

  // 3. Download all 4 plugins bundled together or a single installable WordPress plugin ZIP.
  app.get('/api/plugins/:slug/download', async (req, res) => {
    const slug = String(req.params.slug || '');

    try {
      const zip = new JSZip();

      if (slug === 'all') {
        for (const meta of ALLOWED_PLUGINS) {
          const singleZip = new JSZip();
          addPluginDirToZip(singleZip, meta.slug);
          const singleBuf = await singleZip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });
          zip.file(`${meta.slug}.zip`, singleBuf);
        }
        const bundleBuf = await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });
        res.setHeader('Content-Type', 'application/zip');
        res.setHeader('Content-Disposition', 'attachment; filename="storepilot-wordpress-plugins-bundle.zip"');
        res.send(bundleBuf);
        return;
      }

      if (!ALLOWED_SLUGS.has(slug)) {
        res.status(404).json({ ok: false, error: 'افزونه مورد نظر یافت نشد.' });
        return;
      }

      addPluginDirToZip(zip, slug);
      const buffer = await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });
      res.setHeader('Content-Type', 'application/zip');
      res.setHeader('Content-Disposition', `attachment; filename="${slug}.zip"`);
      res.send(buffer);
    } catch {
      res.status(500).json({ ok: false, error: 'خطا در ساخت بسته ZIP افزونه.' });
    }
  });

  // 4. Safe server-side proxy for optional real Telegram Bot API testing (strictly api.telegram.org).
  app.post('/api/telegram/test', async (req, res) => {
    const action = typeof req.body?.action === 'string' ? req.body.action : '';
    const botToken = typeof req.body?.botToken === 'string' ? req.body.botToken.trim() : '';
    const chatId = typeof req.body?.chatId === 'string' ? req.body.chatId.trim() : '';
    const message = typeof req.body?.message === 'string' ? req.body.message.slice(0, 4000) : '';

    if (action !== 'getMe' && action !== 'sendMessage') {
      res.status(400).json({ ok: false, error: 'عملیات درخواستی معتبر نیست.' });
      return;
    }

    if (!/^\d{6,15}:[A-Za-z0-9_-]{20,100}$/.test(botToken)) {
      res.status(400).json({ ok: false, error: 'قالب توکن ربات تلگرام معتبر نیست.' });
      return;
    }

    if (action === 'sendMessage' && !/^(-?\d{4,20}|@[A-Za-z0-9_]{5,64})$/.test(chatId)) {
      res.status(400).json({ ok: false, error: 'شناسه چت (Chat ID) معتبر نیست.' });
      return;
    }

    const endpoint = `https://api.telegram.org/bot${encodeURIComponent(botToken)}/${action}`;

    try {
      const response = await fetch(endpoint, {
        method: action === 'sendMessage' ? 'POST' : 'GET',
        headers: action === 'sendMessage' ? { 'Content-Type': 'application/json; charset=utf-8' } : undefined,
        body:
          action === 'sendMessage'
            ? JSON.stringify({
                chat_id: chatId,
                text: message || 'پیام آزمایشی StorePilot — اتصال فروشگاه به تلگرام با موفقیت برقرار شد.',
                parse_mode: 'HTML',
                disable_web_page_preview: true,
              })
            : undefined,
        signal: AbortSignal.timeout(8000),
      });

      const data = (await response.json()) as {
        ok?: boolean;
        description?: string;
        result?: { username?: string; first_name?: string };
      };

      if (!data.ok) {
        const desc = redactToken(String(data.description || 'خطای تلگرام'), botToken);
        res.status(400).json({ ok: false, error: desc });
        return;
      }

      if (action === 'getMe') {
        res.json({
          ok: true,
          botUsername: String(data.result?.username || ''),
          botName: String(data.result?.first_name || ''),
        });
        return;
      }

      res.json({ ok: true, delivered: true });
    } catch (err) {
      const msg = err instanceof Error ? redactToken(err.message, botToken) : 'خطا در اتصال به سرور تلگرام';
      res.status(502).json({ ok: false, error: `خطا در ارتباط با api.telegram.org: ${msg}` });
    }
  });

  if (process.env.NODE_ENV !== 'production') {
    const { createServer: createViteServer } = await import('vite');
    const vite = await createViteServer({
      server: { middlewareMode: true },
      appType: 'spa',
    });
    app.use(vite.middlewares);
  } else {
    const distDir = path.resolve(__dirname, 'dist');
    app.use(express.static(distDir));
    app.get('*', (_req, res) => {
      res.sendFile(path.join(distDir, 'index.html'));
    });
  }

  app.listen(PORT, '0.0.0.0', () => {
    console.log(`StorePilot workspace server running on http://0.0.0.0:${PORT}`);
  });
}

startServer();
