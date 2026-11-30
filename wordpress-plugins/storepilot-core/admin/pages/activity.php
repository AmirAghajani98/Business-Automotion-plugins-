<?php
/**
 * StorePilot Core — Unified Activity Log Page.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use StorePilot\Core\Activity_Log;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$filter_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
$filter_order  = isset( $_GET['object_id'] ) ? absint( $_GET['object_id'] ) : 0;
$paged         = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// phpcs:enable

$per_page = 20;
$offset   = ( $paged - 1 ) * $per_page;

$query_args = array(
	'status'    => $filter_status,
	'object_id' => $filter_order,
	'limit'     => $per_page,
	'offset'    => $offset,
);

$logs        = $core->get_activity_log()->query( $query_args );
$total_count = $core->get_activity_log()->count( $query_args );
$total_pages = max( 1, (int) ceil( $total_count / $per_page ) );
?>

<section class="sp-section">
	<div class="sp-section-header">
		<div>
			<h2><?php esc_html_e( 'گزارش رویدادها و ارسال اعلان‌ها', 'storepilot-core' ); ?></h2>
			<p><?php esc_html_e( 'تاریخچه ارسال اعلان‌های فروشگاه بدون ذخیره اطلاعات حساس مشتریان یا توکن ربات.', 'storepilot-core' ); ?></p>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-clear-logs-form">
			<input type="hidden" name="action" value="storepilot_clear_logs" />
			<?php wp_nonce_field( 'storepilot_clear_logs' ); ?>
			<button type="submit" class="sp-btn sp-btn-secondary">
				<?php esc_html_e( 'پاکسازی گزارش‌ها', 'storepilot-core' ); ?>
			</button>
		</form>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="sp-filter-bar">
		<input type="hidden" name="page" value="storepilot" />
		<input type="hidden" name="tab" value="activity" />

		<label class="sp-field-inline">
			<span><?php esc_html_e( 'وضعیت:', 'storepilot-core' ); ?></span>
			<select name="status">
				<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'storepilot-core' ); ?></option>
				<option value="sent" <?php selected( $filter_status, 'sent' ); ?>><?php esc_html_e( 'ارسال موفق', 'storepilot-core' ); ?></option>
				<option value="retrying" <?php selected( $filter_status, 'retrying' ); ?>><?php esc_html_e( 'در صف تلاش مجدد', 'storepilot-core' ); ?></option>
				<option value="failed" <?php selected( $filter_status, 'failed' ); ?>><?php esc_html_e( 'ناموفق', 'storepilot-core' ); ?></option>
			</select>
		</label>

		<label class="sp-field-inline">
			<span><?php esc_html_e( 'شماره سفارش:', 'storepilot-core' ); ?></span>
			<input type="number" name="object_id" min="1" value="<?php echo $filter_order > 0 ? esc_attr( (string) $filter_order ) : ''; ?>" placeholder="<?php esc_attr_e( 'مثلاً 1042', 'storepilot-core' ); ?>" />
		</label>

		<button type="submit" class="sp-btn sp-btn-primary"><?php esc_html_e( 'اعمال فیلتر', 'storepilot-core' ); ?></button>
	</form>

	<div class="sp-panel sp-table-wrap">
		<?php if ( empty( $logs ) ) : ?>
			<div class="sp-empty-state">
				<p><?php esc_html_e( 'موردی مطابق با فیلتر انتخاب‌شده یافت نشد.', 'storepilot-core' ); ?></p>
			</div>
		<?php else : ?>
			<table class="sp-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ماژول', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'رویداد', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'شناسه مرتبط', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'وضعیت', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'تلاش', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'تاریخ و ساعت', 'storepilot-core' ); ?></th>
						<th><?php esc_html_e( 'خلاصه خطا / نتیجه', 'storepilot-core' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $logs as $row ) : ?>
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
							$status_label = __( 'تلاش مجدد', 'storepilot-core' );
							$status_cls   = 'sp-status-warning';
						}
						?>
						<tr>
							<td><?php echo esc_html( (string) $row['module_id'] ); ?></td>
							<td><?php echo esc_html( Activity_Log::get_event_label( (string) $row['event_type'] ) ); ?></td>
							<td class="sp-num"><?php echo ! empty( $row['object_id'] ) ? esc_html( '#' . (string) $row['object_id'] ) : '—'; ?></td>
							<td><span class="sp-status-text <?php echo esc_attr( $status_cls ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
							<td class="sp-num"><?php echo esc_html( (string) $row['attempts'] ); ?></td>
							<td class="sp-num"><?php echo esc_html( (string) $row['created_at'] ); ?></td>
							<td><?php echo '' !== (string) $row['error_summary'] ? esc_html( (string) $row['error_summary'] ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="sp-pagination">
					<span class="sp-num">
						<?php
						printf(
							/* translators: 1: current page, 2: total pages */
							esc_html__( 'صفحه %1$d از %2$d', 'storepilot-core' ),
							(int) $paged,
							(int) $total_pages
						);
						?>
					</span>
					<div class="sp-pagination-links">
						<?php if ( $paged > 1 ) : ?>
							<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'activity', 'paged' => $paged - 1, 'status' => $filter_status ), $base_url ) ); ?>">
								<?php esc_html_e( 'صفحه قبل', 'storepilot-core' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( $paged < $total_pages ) : ?>
							<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'activity', 'paged' => $paged + 1, 'status' => $filter_status ), $base_url ) ); ?>">
								<?php esc_html_e( 'صفحه بعد', 'storepilot-core' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</section>
