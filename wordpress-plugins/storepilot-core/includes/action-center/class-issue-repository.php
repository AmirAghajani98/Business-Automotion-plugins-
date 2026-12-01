<?php
/**
 * Action Center Database Schema & Issue Repository.
 *
 * Manages `{$wpdb->prefix}storepilot_issues` and `{$wpdb->prefix}storepilot_issue_logs`
 * with schema versioning, dynamic WordPress prefixes, and parameterized queries.
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Issue_Repository {

	public const DB_VERSION        = '1.1.0';
	public const DB_VERSION_OPTION = 'storepilot_core_db_version';
	public const ISSUES_SUFFIX     = 'storepilot_issues';
	public const LOGS_SUFFIX       = 'storepilot_issue_logs';

	public static function get_issues_table(): string {
		global $wpdb;
		return $wpdb->prefix . self::ISSUES_SUFFIX;
	}

	public static function get_logs_table(): string {
		global $wpdb;
		return $wpdb->prefix . self::LOGS_SUFFIX;
	}

	public static function tables_exist(): bool {
		global $wpdb;
		$issues = self::get_issues_table();
		$logs   = self::get_logs_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$a = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $issues ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$b = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $logs ) );
		return $a === $issues && $b === $logs;
	}

	/**
	 * Run idempotent schema migration when upgrading from an earlier StorePilot Core version.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( self::DB_VERSION_OPTION, '' );
		if ( version_compare( $installed, self::DB_VERSION, '<' ) ) {
			self::create_tables();
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, 'no' );
		}
	}

	/**
	 * Create or update Action Center tables via WordPress dbDelta().
	 */
	public static function create_tables(): void {
		global $wpdb;

		$issues_table    = self::get_issues_table();
		$logs_table      = self::get_logs_table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql_issues = "CREATE TABLE {$issues_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_key varchar(100) NOT NULL,
			source_module varchar(64) NOT NULL,
			severity varchar(20) NOT NULL DEFAULT 'warning',
			object_type varchar(32) NOT NULL DEFAULT 'store',
			object_id bigint(20) unsigned DEFAULT NULL,
			title varchar(255) NOT NULL,
			message text NOT NULL,
			recommended_action text NOT NULL,
			action_url varchar(500) NOT NULL DEFAULT '',
			dedupe_key varchar(191) NOT NULL,
			status varchar(24) NOT NULL DEFAULT 'open',
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			resolved_at datetime DEFAULT NULL,
			dismissed_at datetime DEFAULT NULL,
			metadata longtext DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_dedupe_key (dedupe_key),
			KEY idx_status (status),
			KEY idx_severity (severity),
			KEY idx_source_module (source_module),
			KEY idx_object (object_type, object_id),
			KEY idx_created_at (created_at)
		) {$charset_collate};";

		$sql_logs = "CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			issue_id bigint(20) unsigned NOT NULL,
			action varchar(48) NOT NULL,
			previous_status varchar(24) NOT NULL DEFAULT '',
			new_status varchar(24) NOT NULL DEFAULT '',
			description text NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_issue_id (issue_id),
			KEY idx_created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_issues );
		dbDelta( $sql_logs );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find_by_id( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 || ! self::tables_exist() ) {
			return null;
		}
		$table = self::get_issues_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		return is_array( $row ) ? $this->hydrate_row( $row ) : null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find_by_dedupe_key( string $dedupe_key ): ?array {
		global $wpdb;
		if ( '' === $dedupe_key || ! self::tables_exist() ) {
			return null;
		}
		$table = self::get_issues_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE dedupe_key = %s LIMIT 1", $dedupe_key ), ARRAY_A );
		return is_array( $row ) ? $this->hydrate_row( $row ) : null;
	}

	/**
	 * Insert a new issue record.
	 *
	 * @param array<string, mixed> $data Sanitized fields.
	 * @return int|false Inserted ID or false.
	 */
	public function insert_issue( array $data ) {
		global $wpdb;
		if ( ! self::tables_exist() ) {
			return false;
		}

		$now    = current_time( 'mysql' );
		$insert = array(
			'event_key'          => (string) $data['event_key'],
			'source_module'      => (string) $data['source_module'],
			'severity'           => (string) $data['severity'],
			'object_type'        => (string) $data['object_type'],
			'title'              => (string) $data['title'],
			'message'            => (string) $data['message'],
			'recommended_action' => (string) $data['recommended_action'],
			'action_url'         => (string) $data['action_url'],
			'dedupe_key'         => (string) $data['dedupe_key'],
			'status'             => (string) ( $data['status'] ?? Issue_Lifecycle::STATUS_OPEN ),
			'first_seen'         => $now,
			'last_seen'          => $now,
			'metadata'           => wp_json_encode( $data['metadata'] ?? array() ),
			'created_at'         => $now,
			'updated_at'         => $now,
		);

		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		if ( isset( $data['object_id'] ) && null !== $data['object_id'] ) {
			$insert['object_id'] = absint( $data['object_id'] );
			$formats[]           = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( self::get_issues_table(), $insert, $formats );
		return false !== $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update an existing issue record by ID.
	 *
	 * @param int                  $id   Issue ID.
	 * @param array<string, mixed> $data Fields to update.
	 */
	public function update_issue( int $id, array $data ): bool {
		global $wpdb;
		if ( $id <= 0 || ! self::tables_exist() ) {
			return false;
		}

		$data['updated_at'] = current_time( 'mysql' );

		if ( isset( $data['metadata'] ) && is_array( $data['metadata'] ) ) {
			$data['metadata'] = wp_json_encode( $data['metadata'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$res = $wpdb->update( self::get_issues_table(), $data, array( 'id' => $id ), null, array( '%d' ) );
		return false !== $res;
	}

	/**
	 * Append an immutable audit log entry for an issue. Never deletes historical entries.
	 *
	 * @param array<string, mixed> $entry Log data.
	 * @return int|false
	 */
	public function insert_log( array $entry ) {
		global $wpdb;
		if ( ! self::tables_exist() ) {
			return false;
		}

		$data = array(
			'issue_id'        => absint( $entry['issue_id'] ?? 0 ),
			'action'          => sanitize_key( (string) ( $entry['action'] ?? 'updated' ) ),
			'previous_status' => sanitize_key( (string) ( $entry['previous_status'] ?? '' ) ),
			'new_status'      => sanitize_key( (string) ( $entry['new_status'] ?? '' ) ),
			'description'     => sanitize_text_field( (string) ( $entry['description'] ?? '' ) ),
			'user_id'         => absint( $entry['user_id'] ?? get_current_user_id() ),
			'created_at'      => current_time( 'mysql' ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( self::get_logs_table(), $data, array( '%d', '%s', '%s', '%s', '%s', '%d', '%s' ) );
		return false !== $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch chronological audit history for an issue.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_logs( int $issue_id ): array {
		global $wpdb;
		if ( $issue_id <= 0 || ! self::tables_exist() ) {
			return array();
		}

		$table = self::get_logs_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, issue_id, action, previous_status, new_status, description, user_id, created_at FROM {$table} WHERE issue_id = %d ORDER BY id DESC LIMIT 100",
				$issue_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Query filtered & sorted issues with parameterized SQL.
	 *
	 * @param array<string, mixed> $args Filter parameters.
	 * @return array<int, array<string, mixed>>
	 */
	public function query_issues( array $args = array() ): array {
		global $wpdb;
		if ( ! self::tables_exist() ) {
			return array();
		}

		$built   = $this->build_where_clause( $args );
		$orderby = sanitize_key( (string) ( $args['orderby'] ?? 'priority' ) );
		$limit   = max( 1, min( 100, absint( $args['limit'] ?? 25 ) ) );
		$offset  = max( 0, absint( $args['offset'] ?? 0 ) );

		switch ( $orderby ) {
			case 'oldest':
				$order_sql = 'first_seen ASC, id ASC';
				break;
			case 'newest':
				$order_sql = 'last_seen DESC, id DESC';
				break;
			case 'priority':
			default:
				$order_sql = "FIELD(status, 'open', 'in_progress', 'resolved', 'dismissed') ASC, FIELD(severity, 'critical', 'warning', 'info') ASC, last_seen DESC";
				break;
		}

		$table    = self::get_issues_table();
		$params   = $built['params'];
		$params[] = $limit;
		$params[] = $offset;
		$sql      = "SELECT * FROM {$table} WHERE {$built['where']} ORDER BY {$order_sql} LIMIT %d OFFSET %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'hydrate_row' ), $rows );
	}

	/**
	 * Count issues matching filters.
	 *
	 * @param array<string, mixed> $args Filter parameters.
	 */
	public function count_issues( array $args = array() ): int {
		global $wpdb;
		if ( ! self::tables_exist() ) {
			return 0;
		}

		$built = $this->build_where_clause( $args );
		$table = self::get_issues_table();
		$sql   = "SELECT COUNT(*) FROM {$table} WHERE {$built['where']}";

		if ( ! empty( $built['params'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $built['params'] ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Fetch active issues for a specific source module & object (used during single-product verification).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function find_active_for_object( string $source_module, string $object_type, int $object_id ): array {
		global $wpdb;
		if ( ! self::tables_exist() ) {
			return array();
		}

		$table = self::get_issues_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE source_module = %s AND object_type = %s AND object_id = %d AND status IN ('open', 'in_progress')",
				sanitize_key( $source_module ),
				sanitize_key( $object_type ),
				$object_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate_row' ), $rows ) : array();
	}

	/**
	 * Compute real overview statistics for the Action Center dashboard header.
	 *
	 * @return array<string, int>
	 */
	public function get_overview_stats(): array {
		$defaults = array(
			'open_total'     => 0,
			'critical'       => 0,
			'warning'        => 0,
			'info'           => 0,
			'resolved'       => 0,
			'dismissed'      => 0,
			'detected_today' => 0,
		);

		if ( ! self::tables_exist() ) {
			return $defaults;
		}

		global $wpdb;
		$table = self::get_issues_table();
		$today = current_time( 'Y-m-d' ) . ' 00:00:00';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(CASE WHEN status IN ('open', 'in_progress') THEN 1 ELSE 0 END) AS open_total,
					SUM(CASE WHEN status IN ('open', 'in_progress') AND severity = 'critical' THEN 1 ELSE 0 END) AS critical,
					SUM(CASE WHEN status IN ('open', 'in_progress') AND severity = 'warning' THEN 1 ELSE 0 END) AS warning,
					SUM(CASE WHEN status IN ('open', 'in_progress') AND severity = 'info' THEN 1 ELSE 0 END) AS info,
					SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved,
					SUM(CASE WHEN status = 'dismissed' THEN 1 ELSE 0 END) AS dismissed,
					SUM(CASE WHEN first_seen >= %s THEN 1 ELSE 0 END) AS detected_today
				FROM {$table}",
				$today
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return $defaults;
		}

		foreach ( $defaults as $key => $val ) {
			$defaults[ $key ] = absint( $row[ $key ] ?? 0 );
		}

		return $defaults;
	}

	/**
	 * Return distinct source modules present in the issues table for filter dropdowns.
	 *
	 * @return array<int, string>
	 */
	public function get_distinct_sources(): array {
		if ( ! self::tables_exist() ) {
			return array();
		}
		global $wpdb;
		$table = self::get_issues_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols = $wpdb->get_col( "SELECT DISTINCT source_module FROM {$table} ORDER BY source_module ASC" );
		return is_array( $cols ) ? array_map( 'sanitize_key', $cols ) : array();
	}

	/**
	 * Build safe parameterized WHERE clause from filter arguments.
	 *
	 * @param array<string, mixed> $args Filter arguments.
	 * @return array{where: string, params: array<int, mixed>}
	 */
	private function build_where_clause( array $args ): array {
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['severity'] ) && in_array( $args['severity'], Issue_Validator::ALLOWED_SEVERITIES, true ) ) {
			$where[]  = 'severity = %s';
			$params[] = (string) $args['severity'];
		}

		if ( ! empty( $args['status'] ) && in_array( $args['status'], Issue_Lifecycle::ALLOWED_STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}

		if ( ! empty( $args['source_module'] ) ) {
			$where[]  = 'source_module = %s';
			$params[] = sanitize_key( (string) $args['source_module'] );
		}

		if ( ! empty( $args['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['date_from'] ) ) {
			$where[]  = 'first_seen >= %s';
			$params[] = (string) $args['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['date_to'] ) ) {
			$where[]  = 'first_seen <= %s';
			$params[] = (string) $args['date_to'] . ' 23:59:59';
		}

		if ( ! empty( $args['search'] ) ) {
			global $wpdb;
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(title LIKE %s OR message LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		return array(
			'where'  => implode( ' AND ', $where ),
			'params' => $params,
		);
	}

	/**
	 * @param array<string, mixed> $row Raw database row.
	 * @return array<string, mixed>
	 */
	private function hydrate_row( array $row ): array {
		$row['id']        = absint( $row['id'] ?? 0 );
		$row['object_id'] = isset( $row['object_id'] ) && null !== $row['object_id'] ? absint( $row['object_id'] ) : null;
		$decoded          = is_string( $row['metadata'] ?? null ) ? json_decode( $row['metadata'], true ) : array();
		$row['metadata']  = is_array( $decoded ) ? $decoded : array();
		return $row;
	}
}
