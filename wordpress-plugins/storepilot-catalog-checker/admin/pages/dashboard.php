<?php
/**
 * StorePilot Catalog Checker — RTL Dashboard View.
 *
 * Rendered inside StorePilot Core's unified admin shell.
 *
 * @package StorePilot\CatalogChecker
 *
 * @var \StorePilot\Core\Core $core
 * @var array<string, mixed>  $module
 * @var string                $base_mod_url
 * @var array<string, mixed>  $settings
 * @var array<string, mixed>  $scan_state
 * @var array{total: int, publish: int, draft: int} $counts
 * @var bool                  $wc_active
 */

declare(strict_types=1);

use StorePilot\CatalogChecker\Scan_Manager;
use StorePilot\CatalogChecker\Validation_Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$status          = (string) ( $scan_state['status'] ?? Scan_Manager::STATUS_IDLE );
$total_products  = max( absint( $scan_state['total_products'] ?? 0 ), absint( $counts['total'] ?? 0 ) );
$scanned         = absint( $scan_state['scanned_products'] ?? 0 );
$healthy         = absint( $scan_state['healthy_products'] ?? 0 );
$with_issues     = absint( $scan_state['products_with_iss'] ?? 0 );
$issues_detected = absint( $scan_state['issues_detected'] ?? 0 );

$progress_pct = 0;
if ( $total_products > 0 && $scanned > 0 ) {
	$progress_pct = min( 100, (int) round( ( $scanned / $total_products ) * 100 ) );
} elseif ( Scan_Manager::STATUS_COMPLETED === $status && 0 === $total_products ) {
	$progress_pct = 100;
}

$health_score = Validation_Rules::compute_catalog_health_score(
	array_merge(
		is_array( $scan_state['category_counts'] ?? null ) ? $scan_state['category_counts'] : array(),
		array( 'total_products' => max( 1, $scanned > 0 ? $scanned : $total_products ) )
	),
	$settings['weights']
);

$health_tone = 'success';
if ( $health_score < 60 ) {
	$health_tone = 'error';
} elseif ( $health_score < 85 ) {
	$health_tone = 'warning';
}

$status_labels = array(
	Scan_Manager::STATUS_IDLE      => __( 'آماده برای بررسی', 'storepilot-catalog-checker' ),
	Scan_Manager::STATUS_QUEUED    => __( 'در صف اجرا', 'storepilot-catalog-checker' ),
	Scan_Manager::STATUS_RUNNING   => __( 'در حال بررسی محصولات...', 'storepilot-catalog-checker' ),
	Scan_Manager::STATUS_PAUSED    => __( 'متوقف‌شده', 'storepilot-catalog-checker' ),
	Scan_Manager::STATUS_COMPLETED => __( 'بررسی تکمیل شد', 'storepilot-catalog-checker' ),
	Scan_Manager::STATUS_FAILED    => __( 'متوقف به دلیل خطا', 'storepilot-catalog-checker' ),
	Scan_Manager::STATUS_CANCELLED => __( 'لغوشده', 'storepilot-catalog-checker' ),
);

$is_running  = in_array( $status, array( Scan_Manager::STATUS_QUEUED, Scan_Manager::STATUS_RUNNING ), true );
$is_paused   = in_array( $status, array( Scan_Manager::STATUS_PAUSED, Scan_Manager::STATUS_FAILED ), true );
$action_url  = admin_url( 'admin.php?page=storepilot&tab=action_center&source=catalog_checker' );
$settings_url = add_query_arg( 'view', 'settings', $base_mod_url );
?>

<div class="sp-section" data-sp-cc-root data-sp-cc-status="<?php echo esc_attr( $status ); ?>">
	<div class="sp-section-header">
		<div>
			<h2><?php esc_html_e( 'بررسی سلامت محصولات', 'storepilot-catalog-checker' ); ?></h2>
			<p><?php esc_html_e( 'محصولات فروشگاه از نظر تصویر، قیمت، موجودی، کد کالا، دسته‌بندی و تنوع بررسی می‌شوند و موارد نیازمند اصلاح در مرکز اقدامات ثبت می‌گردند.', 'storepilot-catalog-checker' ); ?></p>
		</div>
		<div class="sp-form-actions" style="padding-top: 0;">
			<a class="sp-btn sp-btn-primary" href="<?php echo esc_url( $base_mod_url ); ?>">
				<?php esc_html_e( 'نمای کلی بررسی', 'storepilot-catalog-checker' ); ?>
			</a>
			<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( $settings_url ); ?>">
				<?php esc_html_e( 'تنظیمات قوانین بررسی', 'storepilot-catalog-checker' ); ?>
			</a>
		</div>
	</div>

	<?php if ( ! $wc_active ) : ?>
		<div class="sp-alert sp-alert-warning" role="alert">
			<p><?php esc_html_e( 'افزونه ووکامرس فعال نیست. برای اسکن محصولات فروشگاه ابتدا ووکامرس را فعال کنید.', 'storepilot-catalog-checker' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="sp-alert" id="sp-cc-feedback" role="status" style="display: none;">
		<p></p>
	</div>

	<!-- Catalog Health Score Card -->
	<section class="sp-panel" aria-label="<?php esc_attr_e( 'امتیاز سلامت کاتالوگ محصولات', 'storepilot-catalog-checker' ); ?>">
		<div class="sp-health-head">
			<div>
				<h2><?php esc_html_e( 'امتیاز سلامت محصولات فروشگاه', 'storepilot-catalog-checker' ); ?></h2>
				<p class="sp-panel-desc" style="margin-bottom: 0;">
					<?php esc_html_e( 'شاخص عملیاتی بر اساس کیفیت اطلاعات محصولات (قیمت، موجودی، تصویر، کد کالا، توضیحات و تنوع‌ها). این ابزار هیچ تغییری به‌صورت خودکار روی محصولات شما اعمال نمی‌کند.', 'storepilot-catalog-checker' ); ?>
				</p>
			</div>
			<div class="sp-health-score sp-status-<?php echo esc_attr( $health_tone ); ?> sp-num" data-sp-cc-health-score>
				<?php echo esc_html( (string) $health_score ); ?> <span>/ 100</span>
			</div>
		</div>
		<div class="sp-progress-track">
			<div
				class="sp-progress-fill sp-fill-<?php echo esc_attr( $health_tone ); ?>"
				data-sp-cc-health-bar
				style="width: <?php echo esc_attr( (string) $health_score ); ?>%;"
			></div>
		</div>
	</section>

	<!-- Overview KPI Strip -->
	<section class="sp-kpi-grid" aria-label="<?php esc_attr_e( 'آمار بررسی کاتالوگ', 'storepilot-catalog-checker' ); ?>">
		<article class="sp-kpi">
			<span class="sp-kpi-label"><?php esc_html_e( 'کل محصولات فروشگاه', 'storepilot-catalog-checker' ); ?></span>
			<strong class="sp-kpi-value sp-num" data-sp-cc-total><?php echo esc_html( (string) $total_products ); ?></strong>
			<span class="sp-kpi-note">
				<?php
				printf(
					/* translators: 1: published count, 2: draft count */
					esc_html__( '%1$d منتشرشده · %2$d پیش‌نویس', 'storepilot-catalog-checker' ),
					absint( $counts['publish'] ?? 0 ),
					absint( $counts['draft'] ?? 0 )
				);
				?>
			</span>
		</article>

		<article class="sp-kpi">
			<span class="sp-kpi-label"><?php esc_html_e( 'محصولات بررسی‌شده', 'storepilot-catalog-checker' ); ?></span>
			<strong class="sp-kpi-value sp-num" data-sp-cc-scanned><?php echo esc_html( (string) $scanned ); ?></strong>
			<span class="sp-kpi-note"><?php esc_html_e( 'در آخرین بررسی انجام‌شده', 'storepilot-catalog-checker' ); ?></span>
		</article>

		<article class="sp-kpi">
			<span class="sp-kpi-label"><?php esc_html_e( 'محصولات سالم', 'storepilot-catalog-checker' ); ?></span>
			<strong class="sp-kpi-value sp-num sp-status-success" data-sp-cc-healthy><?php echo esc_html( (string) $healthy ); ?></strong>
			<span class="sp-kpi-note"><?php esc_html_e( 'بدون خطای ثبت‌شده در قوانین فعال', 'storepilot-catalog-checker' ); ?></span>
		</article>

		<article class="sp-kpi">
			<span class="sp-kpi-label"><?php esc_html_e( 'مشکلات شناسایی‌شده', 'storepilot-catalog-checker' ); ?></span>
			<strong class="sp-kpi-value sp-num <?php echo $issues_detected > 0 ? 'sp-status-warning' : 'sp-status-success'; ?>" data-sp-cc-issues><?php echo esc_html( (string) $issues_detected ); ?></strong>
			<span class="sp-kpi-note">
				<?php
				printf(
					/* translators: %d: products with issues count */
					esc_html__( 'در %d محصول دارای مشکل', 'storepilot-catalog-checker' ),
					$with_issues
				);
				?>
			</span>
		</article>
	</section>

	<!-- Batch Scan Control & Progress Panel -->
	<div class="sp-two-col">
		<section class="sp-panel">
			<h2><?php esc_html_e( 'اجرای بررسی دسته‌ای محصولات', 'storepilot-catalog-checker' ); ?></h2>
			<p class="sp-panel-desc">
				<?php
				printf(
					/* translators: %d: batch size */
					esc_html__( 'بررسی به‌صورت پس‌زمینه و در دسته‌های %d محصولی اجرا می‌شود تا سرعت فروشگاه و پیشخوان شما کاهش نیابد.', 'storepilot-catalog-checker' ),
					absint( $settings['batch_size'] ?? 50 )
				);
				?>
			</p>

			<div style="margin-bottom: 14px;">
				<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-size: 13px;">
					<span>
						<strong><?php esc_html_e( 'وضعیت فعلی:', 'storepilot-catalog-checker' ); ?></strong>
						<span data-sp-cc-status-label><?php echo esc_html( $status_labels[ $status ] ?? $status ); ?></span>
					</span>
					<span class="sp-num" data-sp-cc-progress-text><?php echo esc_html( $progress_pct . '%' ); ?></span>
				</div>
				<div class="sp-progress-track">
					<div
						class="sp-progress-fill sp-fill-primary"
						data-sp-cc-progress-bar
						style="width: <?php echo esc_attr( (string) $progress_pct ); ?>%;"
					></div>
				</div>
				<?php if ( ! empty( $scan_state['finished_at'] ) ) : ?>
					<p class="sp-help" style="margin-top: 8px;">
						<?php
						printf(
							/* translators: %s: finished datetime */
							esc_html__( 'زمان آخرین بررسی تکمیل‌شده: %s', 'storepilot-catalog-checker' ),
							esc_html( (string) $scan_state['finished_at'] )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $scan_state['last_error'] ) ) : ?>
					<p class="sp-help sp-status-error" style="margin-top: 6px;">
						<?php echo esc_html( (string) $scan_state['last_error'] ); ?>
					</p>
				<?php endif; ?>
			</div>

			<div class="sp-form-actions">
				<button
					type="button"
					class="sp-btn sp-btn-primary"
					data-sp-cc-command="start"
					<?php disabled( ! $wc_active || $is_running ); ?>
				>
					<?php echo Scan_Manager::STATUS_COMPLETED === $status ? esc_html__( 'اسکن مجدد', 'storepilot-catalog-checker' ) : esc_html__( 'شروع بررسی', 'storepilot-catalog-checker' ); ?>
				</button>

				<?php if ( $is_running ) : ?>
					<button type="button" class="sp-btn sp-btn-secondary" data-sp-cc-command="pause">
						<?php esc_html_e( 'توقف بررسی', 'storepilot-catalog-checker' ); ?>
					</button>
				<?php endif; ?>

				<?php if ( $is_paused ) : ?>
					<button type="button" class="sp-btn sp-btn-primary" data-sp-cc-command="resume">
						<?php esc_html_e( 'ادامه بررسی', 'storepilot-catalog-checker' ); ?>
					</button>
				<?php endif; ?>

				<?php if ( $is_running || $is_paused ) : ?>
					<button type="button" class="sp-btn sp-btn-secondary" data-sp-cc-command="cancel">
						<?php esc_html_e( 'لغو بررسی', 'storepilot-catalog-checker' ); ?>
					</button>
				<?php endif; ?>

				<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( $action_url ); ?>">
					<?php esc_html_e( 'مشاهده مشکلات در مرکز اقدامات', 'storepilot-catalog-checker' ); ?>
				</a>
			</div>
		</section>

		<!-- Single-Product Instant Recheck -->
		<section class="sp-panel">
			<h2><?php esc_html_e( 'بررسی مجدد یک محصول', 'storepilot-catalog-checker' ); ?></h2>
			<p class="sp-panel-desc">
				<?php esc_html_e( 'پس از ویرایش یک محصول در ووکامرس، می‌توانید شناسه آن را اینجا وارد کنید تا بلافاصله دوباره بررسی شود و موارد برطرف‌شده در مرکز اقدامات بسته شوند.', 'storepilot-catalog-checker' ); ?>
			</p>

			<form class="sp-form" data-sp-cc-recheck-form>
				<div class="sp-field">
					<label for="sp-cc-product-id"><?php esc_html_e( 'شناسه محصول ووکامرس (Product ID)', 'storepilot-catalog-checker' ); ?></label>
					<input
						type="number"
						id="sp-cc-product-id"
						name="product_id"
						min="1"
						required
						placeholder="مثلاً 1042"
						class="sp-num"
					/>
				</div>
				<div class="sp-form-actions">
					<button type="submit" class="sp-btn sp-btn-primary" <?php disabled( ! $wc_active ); ?>>
						<?php esc_html_e( 'بررسی مجدد محصول', 'storepilot-catalog-checker' ); ?>
					</button>
				</div>
			</form>
		</section>
	</div>
</div>
