<?php
/**
 * StorePilot Core — Main Overview View.
 *
 * Variables injected by Dashboard::render_page():
 * - \StorePilot\Core\Core $core
 * - array $modules
 * - array $summary
 * - bool  $wc_active
 * - string $base_url
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use StorePilot\Core\Activity_Log;
use StorePilot\Core\Module_Manager;

$recent_logs = $core->get_activity_log()->query( array( 'limit' => 8 ) );
?>

<section class="sp-kpi-grid" aria-label="<?php esc_attr_e( 'خلاصه وضعیت سیستم', 'storepilot-core' ); ?>">
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'کل ابزارها', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num"><?php echo esc_html( (string) $summary['total'] ); ?></strong>
		<span class="sp-kpi-note"><?php esc_html_e( 'ابزارهای تعریف‌شده در پلتفرم', 'storepilot-core' ); ?></span>
	</article>

	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'ابزارهای فعال', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num"><?php echo esc_html( (string) $summary['active'] ); ?></strong>
		<span class="sp-kpi-note"><?php esc_html_e( 'آماده اجرا در فروشگاه', 'storepilot-core' ); ?></span>
	</article>

	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'نیازمند نصب یا فعال‌سازی', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num"><?php echo esc_html( (string) ( $summary['needs_install'] + $summary['inactive'] ) ); ?></strong>
		<span class="sp-kpi-note"><?php esc_html_e( 'ابزارهای آماده افزودن به داشبورد', 'storepilot-core' ); ?></span>
	</article>

	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'وضعیت اتصال فروشگاه', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value <?php echo $wc_active ? 'sp-text-success' : 'sp-text-warning'; ?>">
			<?php echo $wc_active ? esc_html__( 'متصل', 'storepilot-core' ) : esc_html__( 'نیاز به ووکامرس', 'storepilot-core' ); ?>
		</strong>
		<span class="sp-kpi-note">
			<?php
			echo $wc_active
				? esc_html__( 'سفارش‌ها و موجودی قابل رصد هستند', 'storepilot-core' )
				: esc_html__( 'ووکامرس فعال نیست', 'storepilot-core' );
			?>
		</span>
	</article>
</section>

<section class="sp-section">
	<div class="sp-section-header">
		<div>
			<h2><?php esc_html_e( 'ابزارهای مدیریت فروشگاه', 'storepilot-core' ); ?></h2>
			<p><?php esc_html_e( 'هر بخش به‌صورت مستقل نصب می‌شود و به‌طور خودکار در همین داشبورد نمایش داده می‌شود.', 'storepilot-core' ); ?></p>
		</div>
	</div>

	<div class="sp-module-grid">
		<?php foreach ( $modules as $mod ) : ?>
			<?php
			$state          = (string) $mod['state'];
			$is_coming_soon = ! empty( $mod['is_coming_soon'] );
			$mod_url        = add_query_arg(
				array(
					'tab'    => 'module',
					'module' => $mod['id'],
				),
				$base_url
			);

			$status_class = 'sp-status-muted';
			if ( Module_Manager::STATE_ACTIVE === $state && ! $is_coming_soon ) {
				$status_class = 'sp-status-success';
			} elseif ( Module_Manager::STATE_INACTIVE === $state || Module_Manager::STATE_INCOMPATIBLE === $state ) {
				$status_class = 'sp-status-warning';
			} elseif ( Module_Manager::STATE_ERROR === $state ) {
				$status_class = 'sp-status-error';
			}
			?>
			<article class="sp-module-card">
				<div class="sp-module-meta">
					<span class="sp-status-text <?php echo esc_attr( $status_class ); ?>">
						<?php echo esc_html( (string) $mod['state_label'] ); ?>
					</span>
					<?php if ( ! empty( $mod['version'] ) ) : ?>
						<span aria-hidden="true">&middot;</span>
						<span class="sp-num"><?php echo esc_html( 'v' . (string) $mod['version'] ); ?></span>
					<?php endif; ?>
				</div>

				<h3><?php echo esc_html( (string) $mod['name'] ); ?></h3>
				<p class="sp-module-desc"><?php echo esc_html( (string) $mod['description'] ); ?></p>

				<div class="sp-module-footer">
					<?php if ( Module_Manager::STATE_ACTIVE === $state && ! $is_coming_soon ) : ?>
						<a class="sp-btn sp-btn-primary" href="<?php echo esc_url( $mod_url ); ?>">
							<?php esc_html_e( 'مدیریت تنظیمات', 'storepilot-core' ); ?>
						</a>
					<?php elseif ( Module_Manager::STATE_ACTIVE === $state && $is_coming_soon ) : ?>
						<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( $mod_url ); ?>">
							<?php esc_html_e( 'مشاهده اطلاعات', 'storepilot-core' ); ?>
						</a>
					<?php elseif ( Module_Manager::STATE_INACTIVE === $state ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="storepilot_activate_module" />
							<input type="hidden" name="module_id" value="<?php echo esc_attr( (string) $mod['id'] ); ?>" />
							<?php wp_nonce_field( 'storepilot_activate_module_' . $mod['id'] ); ?>
							<button type="submit" class="sp-btn sp-btn-primary">
								<?php esc_html_e( 'فعال‌سازی افزونه', 'storepilot-core' ); ?>
							</button>
						</form>
					<?php elseif ( $is_coming_soon ) : ?>
						<span class="sp-coming-soon-note"><?php esc_html_e( 'در فازهای بعدی ارائه می‌شود', 'storepilot-core' ); ?></span>
					<?php else : ?>
						<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( $mod_url ); ?>">
							<?php esc_html_e( 'راهنمای نصب', 'storepilot-core' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
</section>

<section class="sp-section">
	<div class="sp-section-header">
		<div>
			<h2><?php esc_html_e( 'فعالیت‌های اخیر فروشگاه', 'storepilot-core' ); ?></h2>
			<p><?php esc_html_e( 'آخرین اعلان‌های ارسال‌شده و وضعیت تحویل آن‌ها.', 'storepilot-core' ); ?></p>
		</div>
		<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( add_query_arg( 'tab', 'activity', $base_url ) ); ?>">
			<?php esc_html_e( 'مشاهده همه گزارش‌ها', 'storepilot-core' ); ?>
		</a>
	</div>

	<div class="sp-panel sp-table-wrap">
		<?php if ( empty( $recent_logs ) ) : ?>
			<div class="sp-empty-state">
				<p><?php esc_html_e( 'هنوز هیچ رویدادی ثبت نشده است. پس از فعال‌سازی اتصال تلگرام و ثبت اولین سفارش یا ارسال پیام آزمایشی، گزارش‌ها در اینجا نمایش داده می‌شوند.', 'storepilot-core' ); ?></p>
			</div>
		<?php else : ?>
			<table class="sp-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'نوع رویداد', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'شناسه سفارش / محصول', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'وضعیت تحویل', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'زمان ثبت', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'توضیحات', 'storepilot-core' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $recent_logs as $row ) : ?>
						<?php
						$row_status   = (string) $row['status'];
						$status_label = __( 'ثبت‌شده', 'storepilot-core' );
						$status_cls   = 'sp-status-muted';
						if ( 'sent' === $row_status ) {
							$status_label = __( 'ارسال موفق', 'storepilot-core' );
							$status_cls   = 'sp-status-success';
						} elseif ( 'failed' === $row_status ) {
							$status_label = __( 'ناموفق', 'storepilot-core' );
							$status_cls   = 'sp-status-error';
						} elseif ( 'retrying' === $row_status ) {
							$status_label = __( 'در صف تلاش مجدد', 'storepilot-core' );
							$status_cls   = 'sp-status-warning';
						}
						?>
						<tr>
							<td><?php echo esc_html( Activity_Log::get_event_label( (string) $row['event_type'] ) ); ?></td>
							<td class="sp-num"><?php echo ! empty( $row['object_id'] ) ? esc_html( '#' . (string) $row['object_id'] ) : '—'; ?></td>
							<td><span class="sp-status-text <?php echo esc_attr( $status_cls ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
							<td class="sp-num"><?php echo esc_html( (string) $row['created_at'] ); ?></td>
							<td><?php echo '' !== (string) $row['error_summary'] ? esc_html( (string) $row['error_summary'] ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</section>
