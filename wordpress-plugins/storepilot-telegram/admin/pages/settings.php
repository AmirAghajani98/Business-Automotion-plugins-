<?php
/**
 * StorePilot Telegram — Persian RTL Configuration & Notification Management Page.
 *
 * Variables injected by Telegram::render_admin_page():
 * - array $view_settings
 * - array $event_definitions
 * - bool  $wc_active
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_ready = ! empty( $view_settings['enabled'] ) && ! empty( $view_settings['has_token'] ) && '' !== (string) $view_settings['chat_id'];
?>

<div class="sp-two-col">
	<section class="sp-panel">
		<div class="sp-section-header" style="margin-bottom: 16px;">
			<div>
				<h2><?php esc_html_e( 'اتصال فروشگاه به تلگرام', 'storepilot-telegram' ); ?></h2>
				<p><?php esc_html_e( 'اطلاعات ربات تلگرام خود را وارد کنید تا گزارش سفارش‌ها و وضعیت موجودی را به‌صورت لحظه‌ای دریافت کنید.', 'storepilot-telegram' ); ?></p>
			</div>
			<span class="sp-status-text <?php echo $is_ready ? 'sp-status-success' : 'sp-status-warning'; ?>">
				<?php
				if ( $is_ready && ! empty( $view_settings['connection_verified'] ) ) {
					echo esc_html(
						sprintf(
							/* translators: %s: bot username */
							__( 'متصل (@%s)', 'storepilot-telegram' ),
							(string) $view_settings['verified_bot_username']
						)
					);
				} elseif ( $is_ready ) {
					esc_html_e( 'آماده بررسی اتصال', 'storepilot-telegram' );
				} else {
					esc_html_e( 'پیکربندی نشده', 'storepilot-telegram' );
				}
				?>
			</span>
		</div>

		<div id="sp-tg-feedback" class="sp-alert" style="display: none; margin-bottom: 16px;" role="status">
			<p id="sp-tg-feedback-text"></p>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-form">
			<input type="hidden" name="action" value="storepilot_telegram_save_settings" />
			<?php wp_nonce_field( 'storepilot_telegram_save_settings' ); ?>

			<label class="sp-checkbox">
				<input type="checkbox" name="sp_tg_enabled" value="1" <?php checked( ! empty( $view_settings['enabled'] ) ); ?> />
				<span><strong><?php esc_html_e( 'فعال‌سازی ارسال اعلان‌های تلگرام برای این فروشگاه', 'storepilot-telegram' ); ?></strong></span>
			</label>

			<div class="sp-field">
				<label for="sp_tg_bot_token"><?php esc_html_e( 'توکن ربات تلگرام (Bot Token)', 'storepilot-telegram' ); ?></label>
				<?php if ( ! empty( $view_settings['is_constant_override'] ) ) : ?>
					<input
						type="text"
						id="sp_tg_bot_token"
						value="<?php echo esc_attr( (string) $view_settings['masked_token'] ); ?>"
						disabled
						class="sp-num"
					/>
					<p class="sp-help"><?php esc_html_e( 'توکن از طریق فایل wp-config.php (ثابت STOREPILOT_TELEGRAM_BOT_TOKEN) تنظیم شده و به‌صورت امن قفل است.', 'storepilot-telegram' ); ?></p>
				<?php else : ?>
					<input
						type="password"
						id="sp_tg_bot_token"
						name="sp_tg_bot_token"
						autocomplete="new-password"
						class="sp-num"
						placeholder="<?php echo ! empty( $view_settings['has_token'] ) ? esc_attr( (string) $view_settings['masked_token'] ) : esc_attr__( 'مثال: 123456789:AAH...', 'storepilot-telegram' ); ?>"
					/>
					<?php if ( ! empty( $view_settings['has_token'] ) ) : ?>
						<p class="sp-help">
							<?php esc_html_e( 'توکن به‌صورت رمزنگاری‌شده ذخیره شده است. اگر قصد تغییر آن را ندارید، این فیلد را خالی بگذارید.', 'storepilot-telegram' ); ?>
						</p>
						<label class="sp-checkbox" style="margin-top: 4px; font-size: 13px;">
							<input type="checkbox" name="sp_tg_clear_token" value="1" />
							<span><?php esc_html_e( 'حذف توکن ذخیره‌شده فعلی', 'storepilot-telegram' ); ?></span>
						</label>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<div class="sp-field">
				<label for="sp_tg_chat_id"><?php esc_html_e( 'شناسه چت مقصد (Chat ID)', 'storepilot-telegram' ); ?></label>
				<input
					type="text"
					id="sp_tg_chat_id"
					name="sp_tg_chat_id"
					class="sp-num"
					value="<?php echo esc_attr( (string) $view_settings['chat_id'] ); ?>"
					placeholder="<?php esc_attr_e( 'مثال: 123456789 یا -1001234567890', 'storepilot-telegram' ); ?>"
				/>
				<p class="sp-help"><?php esc_html_e( 'می‌تواند شناسه عددی اکانت تلگرام مدیر فروشگاه یا شناسه گروه/کانال مدیریت باشد.', 'storepilot-telegram' ); ?></p>
			</div>

			<hr style="border: none; border-top: 1px solid #f1f5f9; margin: 8px 0;" />

			<div>
				<h3 style="margin: 0 0 4px; font-size: 15px;"><?php esc_html_e( 'مدیریت اعلان‌های فروشگاه', 'storepilot-telegram' ); ?></h3>
				<p class="sp-help" style="margin-bottom: 12px;"><?php esc_html_e( 'انتخاب کنید کدام رویدادهای ووکامرس به تلگرام ارسال شوند.', 'storepilot-telegram' ); ?></p>

				<div class="sp-toggle-list">
					<?php foreach ( $event_definitions as $event_key => $meta ) : ?>
						<label class="sp-toggle-item">
							<span>
								<span class="sp-toggle-title"><?php echo esc_html( $meta['label'] ); ?></span>
								<span class="sp-toggle-desc"><?php echo esc_html( $meta['description'] ); ?></span>
							</span>
							<input
								type="checkbox"
								name="sp_tg_events[<?php echo esc_attr( $event_key ); ?>]"
								value="1"
								<?php checked( ! empty( $view_settings['events'][ $event_key ] ) ); ?>
							/>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="sp-form-actions">
				<button type="submit" class="sp-btn sp-btn-primary">
					<?php esc_html_e( 'ذخیره تنظیمات', 'storepilot-telegram' ); ?>
				</button>
				<button type="button" id="sp-tg-test-conn" class="sp-btn sp-btn-secondary">
					<?php esc_html_e( 'بررسی اتصال ربات', 'storepilot-telegram' ); ?>
				</button>
				<button type="button" id="sp-tg-send-test" class="sp-btn sp-btn-secondary">
					<?php esc_html_e( 'ارسال پیام آزمایشی', 'storepilot-telegram' ); ?>
				</button>
			</div>
		</form>
	</section>

	<aside class="sp-panel">
		<h2><?php esc_html_e( 'راهنمای سریع اتصال به تلگرام', 'storepilot-telegram' ); ?></h2>
		<p class="sp-panel-desc"><?php esc_html_e( 'در کمتر از ۲ دقیقه ربات اختصاصی فروشگاه خود را متصل کنید:', 'storepilot-telegram' ); ?></p>

		<ol style="margin: 0; padding-right: 18px; line-height: 2; font-size: 13px; color: #334155;">
			<li><?php esc_html_e( 'در تلگرام وارد ربات رسمی @BotFather شوید و دستور /newbot را ارسال کنید.', 'storepilot-telegram' ); ?></li>
			<li><?php esc_html_e( 'یک نام و یک نام کاربری (منتهی به bot) برای ربات فروشگاه انتخاب کنید و توکن دریافتی را کپی نمایید.', 'storepilot-telegram' ); ?></li>
			<li><?php esc_html_e( 'وارد ربات جدید خود شوید و دکمه Start را بزنید تا ربات اجازه ارسال پیام به شما را داشته باشد.', 'storepilot-telegram' ); ?></li>
			<li><?php esc_html_e( 'برای دریافت شناسه چت (Chat ID)، در تلگرام به رباتی مانند @userinfobot پیام دهید و عدد Id خود را کپی کنید.', 'storepilot-telegram' ); ?></li>
			<li><?php esc_html_e( 'توکن و شناسه چت را در فرم مقابل وارد کرده، ذخیره کنید و دکمه «ارسال پیام آزمایشی» را بزنید.', 'storepilot-telegram' ); ?></li>
		</ol>

		<div class="sp-guide-box">
			<h3><?php esc_html_e( 'تضمین پایداری فروشگاه', 'storepilot-telegram' ); ?></h3>
			<p class="sp-help" style="line-height: 1.8;">
				<?php esc_html_e( 'اگر تلگرام موقتاً در دسترس نباشد، ثبت سفارش مشتریان در ووکامرس به هیچ وجه متوقف نمی‌شود. ارسال پیام به‌صورت خودکار تا ۳ بار در صف پس‌زمینه تلاش مجدد قرار می‌گیرد و نتیجه در گزارش رویدادها ثبت می‌شود.', 'storepilot-telegram' ); ?>
			</p>
		</div>
	</aside>
</div>
