<?php
/**
 * StorePilot Core — Global Settings & System Information Page.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings    = $core->get_settings()::get_all();
$system_info = $core->get_system_info();
?>

<div class="sp-two-col">
	<section class="sp-panel">
		<h2><?php esc_html_e( 'تنظیمات عمومی پلتفرم', 'storepilot-core' ); ?></h2>
		<p class="sp-panel-desc"><?php esc_html_e( 'تنظیمات مشترک داشبورد و نگهداری گزارش‌ها در این بخش ذخیره می‌شوند. تنظیمات اختصاصی تلگرام داخل صفحه همان ماژول قرار دارد.', 'storepilot-core' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-form">
			<input type="hidden" name="action" value="storepilot_save_core_settings" />
			<?php wp_nonce_field( 'storepilot_save_core_settings' ); ?>

			<div class="sp-field">
				<label for="sp_store_display_name"><?php esc_html_e( 'نام نمایشی فروشگاه در داشبورد', 'storepilot-core' ); ?></label>
				<input
					type="text"
					id="sp_store_display_name"
					name="store_display_name"
					value="<?php echo esc_attr( (string) $settings['store_display_name'] ); ?>"
					placeholder="<?php echo esc_attr( (string) get_bloginfo( 'name' ) ); ?>"
				/>
				<p class="sp-help"><?php esc_html_e( 'در صورت خالی ماندن، عنوان سایت وردپرس نمایش داده می‌شود.', 'storepilot-core' ); ?></p>
			</div>

			<div class="sp-form-row">
				<div class="sp-field">
					<label for="sp_log_retention_days"><?php esc_html_e( 'مدت نگهداری گزارش‌ها (روز)', 'storepilot-core' ); ?></label>
					<input
						type="number"
						id="sp_log_retention_days"
						name="log_retention_days"
						min="7"
						max="365"
						value="<?php echo esc_attr( (string) $settings['log_retention_days'] ); ?>"
					/>
				</div>

				<div class="sp-field">
					<label for="sp_log_max_rows"><?php esc_html_e( 'حداکثر تعداد رکوردهای گزارش', 'storepilot-core' ); ?></label>
					<input
						type="number"
						id="sp_log_max_rows"
						name="log_max_rows"
						min="100"
						max="5000"
						value="<?php echo esc_attr( (string) $settings['log_max_rows'] ); ?>"
					/>
				</div>
			</div>

			<label class="sp-checkbox">
				<input type="checkbox" name="show_wc_notice" value="1" <?php checked( ! empty( $settings['show_wc_notice'] ) ); ?> />
				<span><?php esc_html_e( 'نمایش هشدار نبود ووکامرس در صفحه افزونه‌های وردپرس', 'storepilot-core' ); ?></span>
			</label>

			<div class="sp-form-actions">
				<button type="submit" class="sp-btn sp-btn-primary">
					<?php esc_html_e( 'ذخیره تنظیمات عمومی', 'storepilot-core' ); ?>
				</button>
			</div>
		</form>
	</section>

	<section class="sp-panel">
		<h2><?php esc_html_e( 'اطلاعات فنی و وضعیت سیستم', 'storepilot-core' ); ?></h2>
		<p class="sp-panel-desc"><?php esc_html_e( 'بررسی سریع سازگاری وردپرس، ووکامرس و جدول گزارش‌گیری.', 'storepilot-core' ); ?></p>

		<dl class="sp-info-list">
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'نسخه هسته StorePilot', 'storepilot-core' ); ?></dt>
				<dd class="sp-num"><?php echo esc_html( $system_info['core_version'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'نسخه وردپرس', 'storepilot-core' ); ?></dt>
				<dd class="sp-num"><?php echo esc_html( $system_info['wp_version'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'نسخه PHP', 'storepilot-core' ); ?></dt>
				<dd class="sp-num"><?php echo esc_html( $system_info['php_version'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'وضعیت ووکامرس', 'storepilot-core' ); ?></dt>
				<dd><?php echo esc_html( $system_info['wc_status'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'ذخیره‌سازی سفارش‌ها (HPOS)', 'storepilot-core' ); ?></dt>
				<dd><?php echo esc_html( $system_info['hpos_status'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'جدول اختصاصی گزارش‌ها', 'storepilot-core' ); ?></dt>
				<dd><?php echo esc_html( $system_info['log_table'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'زمان‌بند وردپرس (WP-Cron)', 'storepilot-core' ); ?></dt>
				<dd><?php echo esc_html( $system_info['wp_cron'] ); ?></dd>
			</div>
			<div class="sp-info-item">
				<dt><?php esc_html_e( 'رمزنگاری OpenSSL', 'storepilot-core' ); ?></dt>
				<dd><?php echo esc_html( $system_info['openssl_support'] ); ?></dd>
			</div>
		</dl>
	</section>
</div>
