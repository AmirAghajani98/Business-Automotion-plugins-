<?php
/**
 * StorePilot Core — Native Action Center (مرکز اقدامات) Dashboard & Issue Detail View.
 *
 * Variables injected by Dashboard::render_page():
 * - \StorePilot\Core\Core $core
 * - string $base_url
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use StorePilot\Core\ActionCenter\Issue_Lifecycle;
use StorePilot\Core\Settings;

$ac       = $core->action_center();
$repo     = $ac->get_repository();
$settings = Settings::get_all();
$ac_url   = add_query_arg( 'tab', 'action_center', $base_url );

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$detail_id = isset( $_GET['issue_id'] ) ? absint( $_GET['issue_id'] ) : 0;
// phpcs:enable

if ( $detail_id > 0 ) {
	$issue = $repo->find_by_id( $detail_id );
	if ( null === $issue ) {
		?>
		<section class="sp-panel sp-empty-panel">
			<h2><?php esc_html_e( 'مشکل مورد نظر یافت نشد', 'storepilot-core' ); ?></h2>
			<p><?php esc_html_e( 'این مورد ممکن است حذف شده باشد یا شناسه آن معتبر نباشد.', 'storepilot-core' ); ?></p>
			<a class="sp-btn sp-btn-primary" href="<?php echo esc_url( $ac_url ); ?>">
				<?php esc_html_e( 'بازگشت به مرکز اقدامات', 'storepilot-core' ); ?>
			</a>
		</section>
		<?php
		return;
	}

	$logs       = $repo->get_logs( $detail_id );
	$sev        = (string) $issue['severity'];
	$st         = (string) $issue['status'];
	$sev_cls    = 'critical' === $sev ? 'sp-status-error' : ( 'warning' === $sev ? 'sp-status-warning' : 'sp-status-muted' );
	$why_text   = isset( $issue['metadata']['why_it_matters'] ) ? (string) $issue['metadata']['why_it_matters'] : __( 'رسیدگی به این مورد به بهبود تجربه خرید مشتریان و جلوگیری از خطا در سفارش‌ها کمک می‌کند.', 'storepilot-core' );
	$action_url = (string) $issue['action_url'];
	?>
	<div class="sp-section">
		<div class="sp-section-header">
			<div>
				<p class="sp-kicker">
					<a href="<?php echo esc_url( $ac_url ); ?>" style="text-decoration:none;color:inherit;">
						&rarr; <?php esc_html_e( 'بازگشت به مرکز اقدامات', 'storepilot-core' ); ?>
					</a>
				</p>
				<h2><?php echo esc_html( (string) $issue['title'] ); ?></h2>
				<p>
					<span class="sp-status-text <?php echo esc_attr( $sev_cls ); ?>"><?php echo esc_html( Issue_Lifecycle::get_severity_label( $sev ) ); ?></span>
					&middot;
					<?php echo esc_html( Issue_Lifecycle::get_status_label( $st ) ); ?>
					&middot;
					<?php echo esc_html( Issue_Lifecycle::get_source_label( (string) $issue['source_module'] ) ); ?>
				</p>
			</div>

			<?php if ( '' !== $action_url ) : ?>
				<a class="sp-btn sp-btn-primary" href="<?php echo esc_url( $action_url ); ?>">
					<?php echo 'product' === $issue['object_type'] || 'variation' === $issue['object_type'] ? esc_html__( 'ویرایش محصول', 'storepilot-core' ) : esc_html__( 'مشاهده مورد مرتبط', 'storepilot-core' ); ?>
				</a>
			<?php endif; ?>
		</div>

		<div class="sp-two-col">
			<section class="sp-panel sp-form">
				<div>
					<h3 style="margin:0 0 6px;font-size:15px;"><?php esc_html_e( 'شرح مشکل', 'storepilot-core' ); ?></h3>
					<p style="margin:0;line-height:1.8;color:#334155;font-size:14px;"><?php echo esc_html( (string) $issue['message'] ); ?></p>
				</div>

				<div class="sp-guide-box" style="margin-top:0;">
					<h3 style="margin:0 0 6px;font-size:15px;"><?php esc_html_e( 'چرا این مورد اهمیت دارد؟', 'storepilot-core' ); ?></h3>
					<p style="margin:0;line-height:1.8;color:#475569;font-size:13px;"><?php echo esc_html( $why_text ); ?></p>
				</div>

				<div class="sp-guide-box" style="margin-top:0;">
					<h3 style="margin:0 0 6px;font-size:15px;"><?php esc_html_e( 'راهکار پیشنهادی', 'storepilot-core' ); ?></h3>
					<p style="margin:0;line-height:1.8;color:#0f172a;font-size:14px;font-weight:500;"><?php echo esc_html( (string) $issue['recommended_action'] ); ?></p>
				</div>

				<div class="sp-guide-box" style="margin-top:0;">
					<h3 style="margin:0 0 10px;font-size:15px;"><?php esc_html_e( 'تغییر وضعیت مشکل', 'storepilot-core' ); ?></h3>
					<div class="sp-form-actions">
						<?php
						$transitions = array(
							Issue_Lifecycle::STATUS_IN_PROGRESS => __( 'در حال بررسی', 'storepilot-core' ),
							Issue_Lifecycle::STATUS_RESOLVED    => __( 'تأیید رفع مشکل', 'storepilot-core' ),
							Issue_Lifecycle::STATUS_DISMISSED   => __( 'نادیده گرفتن', 'storepilot-core' ),
							Issue_Lifecycle::STATUS_OPEN        => __( 'بازگشایی مجدد', 'storepilot-core' ),
						);
						foreach ( $transitions as $target_status => $btn_label ) :
							if ( $target_status === $st ) {
								continue;
							}
							?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<input type="hidden" name="action" value="storepilot_ac_transition" />
								<input type="hidden" name="issue_id" value="<?php echo esc_attr( (string) $detail_id ); ?>" />
								<input type="hidden" name="new_status" value="<?php echo esc_attr( $target_status ); ?>" />
								<input type="hidden" name="return_detail" value="1" />
								<?php wp_nonce_field( 'storepilot_ac_transition_' . $detail_id ); ?>
								<button type="submit" class="sp-btn <?php echo Issue_Lifecycle::STATUS_RESOLVED === $target_status ? 'sp-btn-primary' : 'sp-btn-secondary'; ?>">
									<?php echo esc_html( $btn_label ); ?>
								</button>
							</form>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<aside class="sp-panel">
				<h2><?php esc_html_e( 'اطلاعات و تاریخچه پیگیری', 'storepilot-core' ); ?></h2>
				<dl class="sp-info-list">
					<div class="sp-info-item">
						<dt><?php esc_html_e( 'ماژول گزارش‌دهنده', 'storepilot-core' ); ?></dt>
						<dd><?php echo esc_html( Issue_Lifecycle::get_source_label( (string) $issue['source_module'] ) ); ?></dd>
					</div>
					<div class="sp-info-item">
						<dt><?php esc_html_e( 'بخش مرتبط', 'storepilot-core' ); ?></dt>
						<dd class="sp-num"><?php echo ! empty( $issue['object_id'] ) ? esc_html( '#' . (string) $issue['object_id'] ) : '—'; ?></dd>
					</div>
					<div class="sp-info-item">
						<dt><?php esc_html_e( 'اولین شناسایی', 'storepilot-core' ); ?></dt>
						<dd class="sp-num"><?php echo esc_html( (string) $issue['first_seen'] ); ?></dd>
					</div>
					<div class="sp-info-item">
						<dt><?php esc_html_e( 'آخرین مشاهده', 'storepilot-core' ); ?></dt>
						<dd class="sp-num"><?php echo esc_html( (string) $issue['last_seen'] ); ?></dd>
					</div>
				</dl>

				<div class="sp-guide-box">
					<h3 style="margin:0 0 10px;font-size:14px;"><?php esc_html_e( 'تاریخچه تغییرات وضعیت', 'storepilot-core' ); ?></h3>
					<?php if ( empty( $logs ) ) : ?>
						<p class="sp-help"><?php esc_html_e( 'هنوز سابقه‌ای ثبت نشده است.', 'storepilot-core' ); ?></p>
					<?php else : ?>
						<ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:10px;">
							<?php foreach ( $logs as $entry ) : ?>
								<li style="padding-bottom:10px;border-bottom:1px solid #f1f5f9;font-size:12px;">
									<strong style="display:block;color:#0f172a;"><?php echo esc_html( (string) $entry['description'] ); ?></strong>
									<span class="sp-num" style="color:#64748b;"><?php echo esc_html( (string) $entry['created_at'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</aside>
		</div>
	</div>
	<?php
	return;
}

// Main Action Center List & Health Score View.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$filter_severity = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '';
$filter_status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
$filter_source   = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
$filter_from     = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
$filter_to       = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
$orderby         = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : (string) ( $settings['ac_default_sort'] ?? 'priority' );
$paged           = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// phpcs:enable

$per_page = 20;
$stats    = $repo->get_overview_stats();
$health   = $ac->get_health_score()->calculate( $stats );
$sources  = $repo->get_distinct_sources();

$query_args = array(
	'severity'      => $filter_severity,
	'status'        => $filter_status,
	'source_module' => $filter_source,
	'date_from'     => $filter_from,
	'date_to'       => $filter_to,
	'orderby'       => $orderby,
	'limit'         => $per_page,
	'offset'        => ( $paged - 1 ) * $per_page,
);

$issues      = $repo->query_issues( $query_args );
$total_count = $repo->count_issues( $query_args );
$total_pages = max( 1, (int) ceil( $total_count / $per_page ) );
?>

<section class="sp-panel sp-health-card">
	<div class="sp-health-head">
		<div>
			<h2><?php esc_html_e( 'شاخص سلامت عملیاتی فروشگاه', 'storepilot-core' ); ?></h2>
			<p class="sp-panel-desc" style="margin-bottom:0;"><?php echo esc_html( $health['label'] ); ?></p>
		</div>
		<div class="sp-health-score sp-num sp-status-<?php echo esc_attr( $health['tone'] ); ?>">
			<?php echo esc_html( (string) $health['score'] ); ?><span>/100</span>
		</div>
	</div>
	<div class="sp-progress-track" aria-hidden="true">
		<div class="sp-progress-fill sp-fill-<?php echo esc_attr( $health['tone'] ); ?>" style="width: <?php echo esc_attr( (string) $health['score'] ); ?>%;"></div>
	</div>
	<p class="sp-help" style="margin-top:8px;">
		<?php esc_html_e( 'این امتیاز یک شاخص عملیاتی بر اساس مشکلات باز شناسایی‌شده است (تضمین عملکرد مالی نیست). موارد تکراری فقط یک‌بار محاسبه می‌شوند.', 'storepilot-core' ); ?>
	</p>
</section>

<section class="sp-kpi-grid sp-kpi-grid-6">
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'مشکلات نیازمند رسیدگی', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num"><?php echo esc_html( (string) $stats['open_total'] ); ?></strong>
	</article>
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'بحرانی', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num sp-status-error"><?php echo esc_html( (string) $stats['critical'] ); ?></strong>
	</article>
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'هشدار', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num sp-status-warning"><?php echo esc_html( (string) $stats['warning'] ); ?></strong>
	</article>
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'اطلاع‌رسانی', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num"><?php echo esc_html( (string) $stats['info'] ); ?></strong>
	</article>
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'برطرف شده', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num sp-status-success"><?php echo esc_html( (string) $stats['resolved'] ); ?></strong>
	</article>
	<article class="sp-kpi">
		<span class="sp-kpi-label"><?php esc_html_e( 'شناسایی‌شده امروز', 'storepilot-core' ); ?></span>
		<strong class="sp-kpi-value sp-num"><?php echo esc_html( (string) $stats['detected_today'] ); ?></strong>
	</article>
</section>

<section class="sp-section">
	<div class="sp-section-header">
		<div>
			<h2><?php esc_html_e( 'فهرست موارد نیازمند اقدام', 'storepilot-core' ); ?></h2>
			<p><?php esc_html_e( 'روی هر مورد کلیک کنید تا جزئیات کامل، علت اهمیت و مسیر سریع اصلاح آن را ببینید.', 'storepilot-core' ); ?></p>
		</div>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="sp-filter-bar">
		<input type="hidden" name="page" value="storepilot" />
		<input type="hidden" name="tab" value="action_center" />

		<select name="severity" aria-label="<?php esc_attr_e( 'شدت', 'storepilot-core' ); ?>">
			<option value=""><?php esc_html_e( 'همه شدت‌ها', 'storepilot-core' ); ?></option>
			<option value="critical" <?php selected( $filter_severity, 'critical' ); ?>><?php esc_html_e( 'بحرانی', 'storepilot-core' ); ?></option>
			<option value="warning" <?php selected( $filter_severity, 'warning' ); ?>><?php esc_html_e( 'هشدار', 'storepilot-core' ); ?></option>
			<option value="info" <?php selected( $filter_severity, 'info' ); ?>><?php esc_html_e( 'اطلاع‌رسانی', 'storepilot-core' ); ?></option>
		</select>

		<select name="status" aria-label="<?php esc_attr_e( 'وضعیت', 'storepilot-core' ); ?>">
			<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'storepilot-core' ); ?></option>
			<option value="open" <?php selected( $filter_status, 'open' ); ?>><?php esc_html_e( 'در انتظار رسیدگی', 'storepilot-core' ); ?></option>
			<option value="in_progress" <?php selected( $filter_status, 'in_progress' ); ?>><?php esc_html_e( 'در حال بررسی', 'storepilot-core' ); ?></option>
			<option value="resolved" <?php selected( $filter_status, 'resolved' ); ?>><?php esc_html_e( 'برطرف شده', 'storepilot-core' ); ?></option>
			<option value="dismissed" <?php selected( $filter_status, 'dismissed' ); ?>><?php esc_html_e( 'نادیده گرفته شده', 'storepilot-core' ); ?></option>
		</select>

		<select name="source" aria-label="<?php esc_attr_e( 'ماژول منبع', 'storepilot-core' ); ?>">
			<option value=""><?php esc_html_e( 'همه ماژول‌ها', 'storepilot-core' ); ?></option>
			<?php foreach ( $sources as $src ) : ?>
				<option value="<?php echo esc_attr( $src ); ?>" <?php selected( $filter_source, $src ); ?>>
					<?php echo esc_html( Issue_Lifecycle::get_source_label( $src ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<select name="orderby" aria-label="<?php esc_attr_e( 'مرتب‌سازی', 'storepilot-core' ); ?>">
			<option value="priority" <?php selected( $orderby, 'priority' ); ?>><?php esc_html_e( 'مرتب‌سازی: اولویت', 'storepilot-core' ); ?></option>
			<option value="newest" <?php selected( $orderby, 'newest' ); ?>><?php esc_html_e( 'جدیدترین', 'storepilot-core' ); ?></option>
			<option value="oldest" <?php selected( $orderby, 'oldest' ); ?>><?php esc_html_e( 'قدیمی‌ترین', 'storepilot-core' ); ?></option>
		</select>

		<button type="submit" class="sp-btn sp-btn-primary"><?php esc_html_e( 'اعمال فیلتر', 'storepilot-core' ); ?></button>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sp-ac-bulk-form">
		<input type="hidden" name="action" value="storepilot_ac_bulk_action" />
		<?php wp_nonce_field( 'storepilot_ac_bulk_action' ); ?>

		<?php if ( ! empty( $issues ) ) : ?>
			<div class="sp-filter-bar" style="margin-bottom:12px;">
				<select name="bulk_status" id="sp-ac-bulk-select" aria-label="<?php esc_attr_e( 'عملیات گروهی', 'storepilot-core' ); ?>">
					<option value=""><?php esc_html_e( 'عملیات گروهی...', 'storepilot-core' ); ?></option>
					<option value="resolved"><?php esc_html_e( 'تغییر به برطرف شده', 'storepilot-core' ); ?></option>
					<option value="in_progress"><?php esc_html_e( 'تغییر به در حال بررسی', 'storepilot-core' ); ?></option>
					<option value="dismissed"><?php esc_html_e( 'نادیده گرفتن موارد انتخاب‌شده', 'storepilot-core' ); ?></option>
				</select>
				<button type="submit" class="sp-btn sp-btn-secondary" id="sp-ac-bulk-submit">
					<?php esc_html_e( 'اجرا روی انتخاب‌شده‌ها', 'storepilot-core' ); ?>
				</button>
				<span id="sp-ac-bulk-confirm-hint" class="sp-help" style="display:none;color:#b45309;">
					<?php esc_html_e( 'این عملیات موارد انتخاب‌شده را پنهان یا بسته می‌کند. برای تایید دوباره روی دکمه کلیک کنید.', 'storepilot-core' ); ?>
				</span>
			</div>
		<?php endif; ?>

		<div class="sp-panel sp-table-wrap">
			<?php if ( empty( $issues ) ) : ?>
				<div class="sp-empty-state">
					<p><?php esc_html_e( 'هیچ مشکل بازی در این بخش وجود ندارد. فروشگاه شما از نظر بررسی‌های انجام‌شده در وضعیت مطلوب است.', 'storepilot-core' ); ?></p>
				</div>
			<?php else : ?>
				<table class="sp-table">
					<thead>
						<tr>
							<th style="width:32px;"><input type="checkbox" id="sp-ac-check-all" aria-label="<?php esc_attr_e( 'انتخاب همه', 'storepilot-core' ); ?>" /></th>
							<th><?php esc_html_e( 'عنوان مشکل و اقدام پیشنهادی', 'storepilot-core' ); ?></th>
							<th><?php esc_html_e( 'شدت', 'storepilot-core' ); ?></th>
							<th><?php esc_html_e( 'ماژول', 'storepilot-core' ); ?></th>
							<th><?php esc_html_e( 'وضعیت', 'storepilot-core' ); ?></th>
							<th><?php esc_html_e( 'تاریخ شناسایی', 'storepilot-core' ); ?></th>
							<th><?php esc_html_e( 'اقدام', 'storepilot-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $issues as $item ) : ?>
							<?php
							$sev        = (string) $item['severity'];
							$st         = (string) $item['status'];
							$sev_cls    = 'critical' === $sev ? 'sp-status-error' : ( 'warning' === $sev ? 'sp-status-warning' : 'sp-status-muted' );
							$detail_url = add_query_arg( 'issue_id', (int) $item['id'], $ac_url );
							?>
							<tr>
								<td><input type="checkbox" name="issue_ids[]" value="<?php echo esc_attr( (string) $item['id'] ); ?>" class="sp-ac-row-check" /></td>
								<td>
									<strong><a href="<?php echo esc_url( $detail_url ); ?>" style="text-decoration:none;color:#0f172a;"><?php echo esc_html( (string) $item['title'] ); ?></a></strong>
									<div style="font-size:12px;color:#475569;margin-top:2px;"><?php echo esc_html( (string) $item['recommended_action'] ); ?></div>
								</td>
								<td><span class="sp-status-text <?php echo esc_attr( $sev_cls ); ?>"><?php echo esc_html( Issue_Lifecycle::get_severity_label( $sev ) ); ?></span></td>
								<td><?php echo esc_html( Issue_Lifecycle::get_source_label( (string) $item['source_module'] ) ); ?></td>
								<td><?php echo esc_html( Issue_Lifecycle::get_status_label( $st ) ); ?></td>
								<td class="sp-num"><?php echo esc_html( (string) $item['first_seen'] ); ?></td>
								<td>
									<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( $detail_url ); ?>">
										<?php esc_html_e( 'مشاهده جزئیات', 'storepilot-core' ); ?>
									</a>
								</td>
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
								<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1, $ac_url ) ); ?>"><?php esc_html_e( 'صفحه قبل', 'storepilot-core' ); ?></a>
							<?php endif; ?>
							<?php if ( $paged < $total_pages ) : ?>
								<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $ac_url ) ); ?>"><?php esc_html_e( 'صفحه بعد', 'storepilot-core' ); ?></a>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</form>
</section>
