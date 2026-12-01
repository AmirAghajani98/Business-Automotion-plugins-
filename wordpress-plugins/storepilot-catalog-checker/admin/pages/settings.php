<?php
/**
 * StorePilot Catalog Checker — Validation Rules & Scan Settings View.
 *
 * @package StorePilot\CatalogChecker
 *
 * @var string               $base_mod_url
 * @var array<string, mixed> $settings
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings_url = add_query_arg( 'view', 'settings', $base_mod_url );
?>

<div class="sp-section">
	<div class="sp-section-header">
		<div>
			<h2><?php esc_html_e( 'تنظیمات بررسی سلامت محصولات', 'storepilot-catalog-checker' ); ?></h2>
			<p><?php esc_html_e( 'قوانین بررسی کاتالوگ، زمان‌بندی اسکن خودکار و اندازه هر دسته بررسی را متناسب با فروشگاه خود تنظیم کنید.', 'storepilot-catalog-checker' ); ?></p>
		</div>
		<div class="sp-form-actions" style="padding-top: 0;">
			<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( $base_mod_url ); ?>">
				<?php esc_html_e( 'بازگشت به نمای کلی بررسی', 'storepilot-catalog-checker' ); ?>
			</a>
			<a class="sp-btn sp-btn-primary" href="<?php echo esc_url( $settings_url ); ?>">
				<?php esc_html_e( 'تنظیمات قوانین بررسی', 'storepilot-catalog-checker' ); ?>
			</a>
		</div>
	</div>

	<section class="sp-panel">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-form">
			<?php wp_nonce_field( 'storepilot_cc_save_settings' ); ?>
			<input type="hidden" name="action" value="storepilot_cc_save_settings" />

			<div class="sp-toggle-list">
				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۱. بررسی تصویر اصلی و سالم بودن فایل تصویر', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصولات بدون تصویر شاخص یا دارای فایل تصویر خراب و حذف‌شده را گزارش می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_missing_image" value="1" <?php checked( ! empty( $settings['check_missing_image'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( 'اطلاع‌رسانی نبود تصاویر گالری محصول (اختیاری)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'در صورت نبود تصویر گالری، یک پیشنهاد اطلاع‌رسانی ثبت می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_gallery_info" value="1" <?php checked( ! empty( $settings['check_gallery_info'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۲. بررسی عنوان محصول (خالی یا خیلی کوتاه)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصولاتی که عنوان خالی یا کوتاه‌تر از حداقل مجاز دارند را مشخص می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_title" value="1" <?php checked( ! empty( $settings['check_title'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۳. بررسی توضیحات محصول', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصولاتی که هیچ توضیح اصلی یا توضیح کوتاهی ندارند را هشدار می‌دهد.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_description" value="1" <?php checked( ! empty( $settings['check_description'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( 'بررسی جداگانه نبود توضیح کوتاه محصول (اختیاری)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'در صورت خالی بودن توضیح کوتاه، یک پیشنهاد اطلاع‌رسانی ثبت می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_short_description" value="1" <?php checked( ! empty( $settings['check_short_description'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۴. بررسی نبود کد کالا (SKU)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصولات فاقد شناسه یکتا برای انبارداری را مشخص می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_missing_sku" value="1" <?php checked( ! empty( $settings['check_missing_sku'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( 'بررسی کد کالای تکراری (Duplicate SKU)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'کدهای کالای تکراری بین محصولات یا تنوع‌ها را با اولویت فوری گزارش می‌دهد.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_duplicate_sku" value="1" <?php checked( ! empty( $settings['check_duplicate_sku'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۵. بررسی قیمت‌گذاری (خالی، منفی، تخفیف نامعتبر)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'قیمت خالی، صفر، منفی یا قیمت تخفیف بزرگ‌تر از قیمت اصلی را تشخیص می‌دهد (محصولات متغیر از طریق تنوع‌ها بررسی می‌شوند).', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_prices" value="1" <?php checked( ! empty( $settings['check_prices'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۶. بررسی ناسازگاری موجودی انبار', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'وضعیت «موجود» با تعداد صفر، «ناموجود» با تعداد مثبت و موجودی منفی را گزارش می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_stock" value="1" <?php checked( ! empty( $settings['check_stock'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۷. بررسی دسته‌بندی محصول', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصولات بدون دسته‌بندی را مشخص می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_categories" value="1" <?php checked( ! empty( $settings['check_categories'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( 'هشدار دسته‌بندی پیش‌فرض (دسته‌بندی نشده)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصولاتی که فقط در دسته «دسته‌بندی نشده» قرار دارند را گزارش می‌دهد.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_default_category" value="1" <?php checked( ! empty( $settings['check_default_category'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۸. بررسی سلامت محصولات متغیر و تنوع‌ها', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'محصول متغیر بدون تنوع فعال، تنوع بدون قیمت و تنوع بدون ویژگی را شناسایی می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_variations" value="1" <?php checked( ! empty( $settings['check_variations'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( 'بررسی تصویر اختصاصی هر تنوع (اختیاری)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'در صورت نداشتن تصویر اختصاصی برای تنوع، اطلاع‌رسانی ثبت می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_variation_image" value="1" <?php checked( ! empty( $settings['check_variation_image'] ) ); ?> />
				</div>

				<div class="sp-toggle-item">
					<div>
						<span class="sp-toggle-title"><?php esc_html_e( '۹. بررسی ویژگی‌های خالی محصول (اختیاری)', 'storepilot-catalog-checker' ); ?></span>
						<span class="sp-toggle-desc"><?php esc_html_e( 'ویژگی‌های ثبت‌شده بدون مقدار را گزارش می‌کند.', 'storepilot-catalog-checker' ); ?></span>
					</div>
					<input type="checkbox" name="check_attributes" value="1" <?php checked( ! empty( $settings['check_attributes'] ) ); ?> />
				</div>
			</div>

			<div class="sp-form-row">
				<div class="sp-field">
					<label for="sp-cc-min-title"><?php esc_html_e( 'حداقل طول مجاز عنوان محصول (کاراکتر)', 'storepilot-catalog-checker' ); ?></label>
					<input
						type="number"
						id="sp-cc-min-title"
						name="min_title_length"
						min="2"
						max="50"
						value="<?php echo esc_attr( (string) absint( $settings['min_title_length'] ?? 5 ) ); ?>"
					/>
				</div>

				<div class="sp-field">
					<label for="sp-cc-batch-size"><?php esc_html_e( 'تعداد محصول در هر دسته بررسی (۱۰ تا ۱۰۰)', 'storepilot-catalog-checker' ); ?></label>
					<input
						type="number"
						id="sp-cc-batch-size"
						name="batch_size"
						min="10"
						max="100"
						value="<?php echo esc_attr( (string) absint( $settings['batch_size'] ?? 50 ) ); ?>"
					/>
				</div>
			</div>

			<div class="sp-field">
				<label for="sp-cc-auto-scan"><?php esc_html_e( 'زمان‌بندی بررسی خودکار فروشگاه', 'storepilot-catalog-checker' ); ?></label>
				<select id="sp-cc-auto-scan" name="auto_scan_frequency">
					<option value="disabled" <?php selected( (string) ( $settings['auto_scan_frequency'] ?? 'daily' ), 'disabled' ); ?>>
						<?php esc_html_e( 'غیرفعال (فقط بررسی دستی و هنگام ذخیره محصول)', 'storepilot-catalog-checker' ); ?>
					</option>
					<option value="daily" <?php selected( (string) ( $settings['auto_scan_frequency'] ?? 'daily' ), 'daily' ); ?>>
						<?php esc_html_e( 'روزانه (توصیه‌شده)', 'storepilot-catalog-checker' ); ?>
					</option>
					<option value="weekly" <?php selected( (string) ( $settings['auto_scan_frequency'] ?? 'daily' ), 'weekly' ); ?>>
						<?php esc_html_e( 'هفتگی', 'storepilot-catalog-checker' ); ?>
					</option>
				</select>
			</div>

			<div class="sp-form-actions">
				<button type="submit" class="sp-btn sp-btn-primary">
					<?php esc_html_e( 'ذخیره تنظیمات بررسی محصولات', 'storepilot-catalog-checker' ); ?>
				</button>
			</div>
		</form>

		<!-- Reset to Defaults with safe inline confirmation -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #f1f5f9;" data-sp-cc-reset-form>
			<?php wp_nonce_field( 'storepilot_cc_reset_settings' ); ?>
			<input type="hidden" name="action" value="storepilot_cc_reset_settings" />
			<div class="sp-form-actions" style="padding-top: 0;">
				<button type="button" class="sp-btn sp-btn-secondary" data-sp-cc-reset-trigger>
					<?php esc_html_e( 'بازگردانی به تنظیمات پیش‌فرض', 'storepilot-catalog-checker' ); ?>
				</button>
				<span data-sp-cc-reset-confirm style="display: none; align-items: center; gap: 8px;">
					<span class="sp-help"><?php esc_html_e( 'آیا تنظیمات به حالت پیش‌فرض بازگردد؟', 'storepilot-catalog-checker' ); ?></span>
					<button type="submit" class="sp-btn sp-btn-primary">
						<?php esc_html_e( 'بله، بازگردانی شود', 'storepilot-catalog-checker' ); ?>
					</button>
					<button type="button" class="sp-btn sp-btn-secondary" data-sp-cc-reset-cancel>
						<?php esc_html_e( 'انصراف', 'storepilot-catalog-checker' ); ?>
					</button>
				</span>
			</div>
		</form>
	</section>
</div>
