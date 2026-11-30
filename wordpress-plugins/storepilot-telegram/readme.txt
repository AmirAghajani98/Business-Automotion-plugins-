=== StorePilot Telegram ===
Contributors: storepilot
Tags: woocommerce, telegram, notifications, orders, persian, rtl
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

ماژول اتوماسیون تلگرام فروشگاه برای پلتفرم StorePilot — ارسال فوری اعلان‌های ووکامرس به تلگرام.

== Description ==

StorePilot Telegram اولین ماژول عملیاتی در اکوسیستم StorePilot است که با استفاده از Telegram Bot API (ربات ساخته شده در BotFather)، اعلان‌های مهم فروشگاه ووکامرس را در لحظه برای مدیر فروشگاه ارسال می‌کند.

رویدادهای پشتیبانی‌شده:
* ثبت سفارش جدید (سازگار با چک‌اوت کلاسیک، بلاک و HPOS)
* تایید پرداخت موفق
* لغو سفارش
* بازپرداخت کامل یا جزئی
* هشدار کمبود موجودی محصول
* هشدار اتمام موجودی محصول

ویژگی‌های امنیتی و فنی:
* رمزنگاری AES-256-GCM توکن ربات و پشتیبانی از ثابت `STOREPILOT_TELEGRAM_BOT_TOKEN` در `wp-config.php`
* جلوگیری از ارسال پیام‌های تکراری (Deduplication)
* صف تلاش مجدد غیرمسدودکننده با WP-Cron (حداکثر ۳ تلاش) بدون ایجاد اختلال در ثبت سفارش مشتریان
* ثبت کامل گزارش ارسال در جدول یکپارچه StorePilot Core

== Installation ==

1. ابتدا افزونه «StorePilot Core» و «WooCommerce» را نصب و فعال کنید.
2. فایل `storepilot-telegram.zip` را از بخش «افزونه‌ها ← افزودن افزونه تازه» بارگذاری و فعال کنید.
3. از منوی «StorePilot ← اتصال به تلگرام» توکن ربات و شناسه چت را وارد و آزمایش کنید.

== Changelog ==

= 1.0.0 =
* انتشار اولیه ماژول اتوماسیون تلگرام فروشگاه (فاز ۱).
