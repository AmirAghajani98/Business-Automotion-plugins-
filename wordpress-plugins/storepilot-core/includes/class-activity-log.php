<?php
/**
 * Unified Activity Log Storage for StorePilot.
 *
 * Uses a dedicated custom table (`{$wpdb->prefix}storepilot_activity_log`) created on
 * plugin activation and maintained via daily WP-Cron retention pruning.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activity_Log {

	public const CLEANUP_CRON_HOOK = 'storepilot_daily_log_cleanup';
	public const TABLE_SUFFIX      = 'storepilot_activity_log';

	public function register_hooks(): void {
		add_action( self::CLEANUP_CRON_HOOK, array( $this, 'prune_old_logs' ) );
		add_action( 'admin_post_storepilot_clear_logs', array( $this, 'handle_clear_logs' ) );
	}

	/**
	 * Return full prefixed database table name.
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Check whether the custom activity log table currently exists.
	 */
	public static function table_exists(): bool {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return $found === $table;
	}

	/**
	 * Create or upgrade the custom activity log table on plugin activation.
	 */
	public static function create_table(): void {
		global $wpdb;

		$table           = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			module_id varchar(64) NOT NULL,
			event_type varchar(64) NOT NULL,
			object_id bigint(20) unsigned DEFAULT NULL,
			status varchar(24) NOT NULL DEFAULT 'sent',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 1,
			error_summary varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_module_created (module_id, created_at),
			KEY idx_status (status),
			KEY idx_object_id (object_id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Record a sanitized activity log entry from Core or any registered module.
	 * Never persists tokens, passwords, or unnecessary personal customer data.
	 *
	 * @param array<string, mixed> $entry Activity payload.
	 * @return int|false Inserted row ID or false on failure.
	 */
	public function record( array $entry ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return false;
		}

		$allowed_statuses = array( 'sent', 'failed', 'retrying', 'info' );
		$status           = isset( $entry['status'] ) ? sanitize_key( (string) $entry['status'] ) : 'info';
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = 'info';
		}

		$module_id     = sanitize_key( (string) ( $entry['module_id'] ?? 'core' ) );
		$event_type    = sanitize_key( (string) ( $entry['event_type'] ?? 'general' ) );
		$object_id     = isset( $entry['object_id'] ) && is_numeric( $entry['object_id'] ) && (int) $entry['object_id'] > 0
			? absint( $entry['object_id'] )
			: null;
		$attempts      = max( 1, min( 10, absint( $entry['attempts'] ?? 1 ) ) );
		$error_summary = $this->sanitize_error_summary( (string) ( $entry['error_summary'] ?? '' ) );

		$data = array(
			'module_id'     => substr( $module_id, 0, 64 ),
			'event_type'    => substr( $event_type, 0, 64 ),
			'object_id'     => $object_id,
			'status'        => $status,
			'attempts'      => $attempts,
			'error_summary' => $error_summary,
			'created_at'    => current_time( 'mysql' ),
		);

		$formats = array(
			'%s',
			'%s',
			null === $object_id ? null : '%d',
			'%s',
			'%d',
			'%s',
			'%s',
		);

		if ( null === $object_id ) {
			unset( $data['object_id'] );
			$formats = array( '%s', '%s', '%s', '%d', '%s', '%s' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( self::get_table_name(), $data, $formats );
		return false !== $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Query recent activity logs with parameterized filters.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return array();
		}

		$defaults = array(
			'module_id'  => '',
			'status'     => '',
			'event_type' => '',
			'object_id'  => 0,
			'limit'      => 20,
			'offset'     => 0,
		);
		$args     = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['module_id'] ) {
			$where[]  = 'module_id = %s';
			$params[] = sanitize_key( (string) $args['module_id'] );
		}
		if ( '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}
		if ( '' !== $args['event_type'] ) {
			$where[]  = 'event_type = %s';
			$params[] = sanitize_key( (string) $args['event_type'] );
		}
		if ( absint( $args['object_id'] ) > 0 ) {
			$where[]  = 'object_id = %d';
			$params[] = absint( $args['object_id'] );
		}

		$limit    = max( 1, min( 100, absint( $args['limit'] ) ) );
		$offset   = max( 0, absint( $args['offset'] ) );
		$table    = self::get_table_name();
		$sql      = "SELECT id, module_id, event_type, object_id, status, attempts, error_summary, created_at FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$params[] = $limit;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count total matching log rows for pagination.
	 *
	 * @param array<string, mixed> $args Filter arguments.
	 */
	public function count( array $args = array() ): int {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return 0;
		}

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['module_id'] ) ) {
			$where[]  = 'module_id = %s';
			$params[] = sanitize_key( (string) $args['module_id'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}
		if ( ! empty( $args['object_id'] ) && absint( $args['object_id'] ) > 0 ) {
			$where[]  = 'object_id = %d';
			$params[] = absint( $args['object_id'] );
		}

		$table = self::get_table_name();
		$sql   = "SELECT COUNT(*) FROM {$table} WHERE " . implode( ' AND ', $where );

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Enforce retention limits by age (days) and maximum row cap.
	 */
	public function prune_old_logs(): void {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return;
		}

		$settings       = Settings::get_all();
		$retention_days = max( 1, min( 365, absint( $settings['log_retention_days'] ?? 30 ) ) );
		$max_rows       = max( 100, min( 10000, absint( $settings['log_max_rows'] ?? 1000 ) ) );
		$table          = self::get_table_name();

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );

		// Enforce maximum row cap by deleting oldest overflow rows.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$threshold_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d",
				$max_rows
			)
		);

		if ( null !== $threshold_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", absint( $threshold_id ) ) );
		}
	}

	/**
	 * Handle admin manual clear-logs action with strict capability and nonce validation.
	 */
	public function handle_clear_logs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'storepilot-core' ), 403 );
		}
		check_admin_referer( 'storepilot_clear_logs' );

		global $wpdb;
		if ( self::table_exists() ) {
			$table = self::get_table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "TRUNCATE TABLE {$table}" );
		}

		set_transient(
			'storepilot_admin_flash_' . get_current_user_id(),
			array(
				'type'    => 'success',
				'message' => __( 'گزارش رویدادها با موفقیت پاکسازی شد.', 'storepilot-core' ),
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=storepilot&tab=activity' ) );
		exit;
	}

	/**
	 * Strip any accidental Telegram bot token patterns or long raw payloads from error summaries.
	 */
	private function sanitize_error_summary( string $summary ): string {
		$clean = wp_strip_all_tags( $summary );
		// Redact Telegram bot token patterns (e.g., 123456789:AAH...) if ever present in HTTP errors.
		$clean = (string) preg_replace( '/\b\d{6,15}:[A-Za-z0-9_-]{20,}\b/', '[REDACTED_TOKEN]', $clean );
		$clean = trim( (string) preg_replace( '/\s+/', ' ', $clean ) );
		return mb_substr( $clean, 0, 240 );
	}

	/**
	 * Translate internal event keys into clear Persian labels for store owners.
	 */
	public static function get_event_label( string $event_type ): string {
		$labels = array(
			'new_order'        => __( 'سفارش جدید', 'storepilot-core' ),
			'payment_complete' => __( 'پرداخت موفق', 'storepilot-core' ),
			'order_cancelled'  => __( 'لغو سفارش', 'storepilot-core' ),
			'order_refunded'   => __( 'بازپرداخت سفارش', 'storepilot-core' ),
			'low_stock'        => __( 'هشدار کمبود موجودی', 'storepilot-core' ),
			'out_of_stock'     => __( 'اتمام موجودی محصول', 'storepilot-core' ),
			'test_message'     => __( 'ارسال پیام آزمایشی', 'storepilot-core' ),
			'test_connection'  => __( 'بررسی اتصال تلگرام', 'storepilot-core' ),
		);

		/**
		 * Allow future modules to register readable Persian event labels.
		 */
		$labels = (array) apply_filters( 'storepilot_activity_event_labels', $labels );

		return (string) ( $labels[ $event_type ] ?? $event_type );
	}
}
