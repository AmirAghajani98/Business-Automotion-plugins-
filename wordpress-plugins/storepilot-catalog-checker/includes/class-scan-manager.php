<?php
/**
 * Persistent Batch Scan Manager for StorePilot Catalog Checker.
 *
 * States: idle, queued, running, paused, completed, failed, cancelled.
 * Uses ID-cursor pagination so full catalogs are never loaded into PHP memory.
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scan_Manager {

	public const STATE_OPTION   = 'storepilot_catalog_scan_state';
	public const LOCK_TRANSIENT = 'storepilot_cc_scan_lock';

	public const STATUS_IDLE      = 'idle';
	public const STATUS_QUEUED    = 'queued';
	public const STATUS_RUNNING   = 'running';
	public const STATUS_PAUSED    = 'paused';
	public const STATUS_COMPLETED = 'completed';
	public const STATUS_FAILED    = 'failed';
	public const STATUS_CANCELLED = 'cancelled';

	private Checker $checker;

	public function __construct( Checker $checker ) {
		$this->checker = $checker;
	}

	public function register_hooks(): void {
		add_action( Scan_Queue::BATCH_HOOK, array( $this, 'process_batch' ), 10, 1 );
		add_action( Scan_Queue::AUTO_SCAN_HOOK, array( $this, 'start_automatic_scan' ), 10, 0 );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_state(): array {
		$defaults = array(
			'scan_id'           => '',
			'status'            => self::STATUS_IDLE,
			'mode'              => 'full',
			'total_products'    => 0,
			'scanned_products'  => 0,
			'last_product_id'   => 0,
			'issues_detected'   => 0,
			'products_with_iss' => 0,
			'healthy_products'  => 0,
			'started_at'        => '',
			'updated_at'        => '',
			'finished_at'       => '',
			'last_error'        => '',
			'category_counts'   => array(
				'missing_image' => 0,
				'description'   => 0,
				'sku'           => 0,
				'invalid_price' => 0,
				'category'      => 0,
				'stock'         => 0,
				'variation'     => 0,
			),
		);

		$saved = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged                    = wp_parse_args( $saved, $defaults );
		$merged['category_counts'] = wp_parse_args(
			is_array( $merged['category_counts'] ?? null ) ? $merged['category_counts'] : array(),
			$defaults['category_counts']
		);
		return $merged;
	}

	/**
	 * Start a new non-blocking catalog scan (prevents concurrent runs).
	 *
	 * @return array{ok: bool, state: array<string, mixed>, message: string}
	 */
	public function start_scan( string $mode = 'full' ): array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array(
				'ok'      => false,
				'state'   => $this->get_state(),
				'message' => __( 'برای اجرای بررسی محصولات، افزونه ووکامرس باید فعال باشد.', 'storepilot-catalog-checker' ),
			);
		}

		$current = $this->get_state();
		if ( in_array( $current['status'], array( self::STATUS_QUEUED, self::STATUS_RUNNING ), true ) ) {
			return array(
				'ok'      => false,
				'state'   => $current,
				'message' => __( 'یک بررسی در حال اجرا است. می‌توانید آن را متوقف یا لغو کنید.', 'storepilot-catalog-checker' ),
			);
		}

		$total   = $this->count_scannable_products( $mode );
		$scan_id = 'scan_' . wp_generate_uuid4();
		$now     = current_time( 'mysql' );

		$state = array(
			'scan_id'           => $scan_id,
			'status'            => $total > 0 ? self::STATUS_QUEUED : self::STATUS_COMPLETED,
			'mode'              => $mode,
			'total_products'    => $total,
			'scanned_products'  => 0,
			'last_product_id'   => 0,
			'issues_detected'   => 0,
			'products_with_iss' => 0,
			'healthy_products'  => 0,
			'started_at'        => $now,
			'updated_at'        => $now,
			'finished_at'       => 0 === $total ? $now : '',
			'last_error'        => '',
			'category_counts'   => array(
				'missing_image' => 0,
				'description'   => 0,
				'sku'           => 0,
				'invalid_price' => 0,
				'category'      => 0,
				'stock'         => 0,
				'variation'     => 0,
			),
		);

		update_option( self::STATE_OPTION, $state, 'no' );

		if ( $total > 0 ) {
			Scan_Queue::enqueue_next_batch( $scan_id );
		}

		return array(
			'ok'      => true,
			'state'   => $state,
			'message' => $total > 0
				? __( 'بررسی سلامت محصولات در صف اجرا قرار گرفت.', 'storepilot-catalog-checker' )
				: __( 'هیچ محصولی برای بررسی یافت نشد.', 'storepilot-catalog-checker' ),
		);
	}

	/**
	 * Automatic scheduled scan: uses incremental check for catalogs > 500 products.
	 */
	public function start_automatic_scan(): void {
		$total = $this->count_scannable_products( 'full' );
		$mode  = $total > 500 ? 'incremental' : 'full';
		$this->start_scan( $mode );
	}

	/**
	 * Pause an active scan safely without losing cursor progress.
	 *
	 * @return array{ok: bool, state: array<string, mixed>, message: string}
	 */
	public function pause_scan(): array {
		$state = $this->get_state();
		if ( ! in_array( $state['status'], array( self::STATUS_QUEUED, self::STATUS_RUNNING ), true ) ) {
			return array(
				'ok'      => false,
				'state'   => $state,
				'message' => __( 'بررسی فعالی برای توقف وجود ندارد.', 'storepilot-catalog-checker' ),
			);
		}

		Scan_Queue::clear_batch_jobs();
		$state['status']     = self::STATUS_PAUSED;
		$state['updated_at'] = current_time( 'mysql' );
		update_option( self::STATE_OPTION, $state, 'no' );

		return array(
			'ok'      => true,
			'state'   => $state,
			'message' => __( 'بررسی موقتاً متوقف شد. هر زمان مایل بودید می‌توانید ادامه دهید.', 'storepilot-catalog-checker' ),
		);
	}

	/**
	 * Resume a paused or interrupted scan from the persisted `last_product_id` cursor.
	 *
	 * @return array{ok: bool, state: array<string, mixed>, message: string}
	 */
	public function resume_scan(): array {
		$state = $this->get_state();
		if ( ! in_array( $state['status'], array( self::STATUS_PAUSED, self::STATUS_FAILED ), true ) || '' === $state['scan_id'] ) {
			return array(
				'ok'      => false,
				'state'   => $state,
				'message' => __( 'بررسی متوقف‌شده‌ای برای ادامه وجود ندارد.', 'storepilot-catalog-checker' ),
			);
		}

		$state['status']     = self::STATUS_QUEUED;
		$state['last_error'] = '';
		$state['updated_at'] = current_time( 'mysql' );
		update_option( self::STATE_OPTION, $state, 'no' );

		Scan_Queue::enqueue_next_batch( (string) $state['scan_id'] );

		return array(
			'ok'      => true,
			'state'   => $state,
			'message' => __( 'ادامه بررسی از آخرین محصول بررسی‌شده آغاز شد.', 'storepilot-catalog-checker' ),
		);
	}

	/**
	 * Cancel the current scan and clear queued batch tasks.
	 *
	 * @return array{ok: bool, state: array<string, mixed>, message: string}
	 */
	public function cancel_scan(): array {
		Scan_Queue::clear_batch_jobs();
		delete_transient( self::LOCK_TRANSIENT );

		$state               = $this->get_state();
		$state['status']     = self::STATUS_CANCELLED;
		$state['updated_at'] = current_time( 'mysql' );
		$state['finished_at'] = current_time( 'mysql' );
		update_option( self::STATE_OPTION, $state, 'no' );

		return array(
			'ok'      => true,
			'state'   => $state,
			'message' => __( 'بررسی محصولات لغو شد.', 'storepilot-catalog-checker' ),
		);
	}

	/**
	 * Process exactly one bounded batch of products (default 50) without exceeding execution limits.
	 */
	public function process_batch( string $scan_id ): void {
		$state = $this->get_state();
		if ( $state['scan_id'] !== $scan_id ) {
			return;
		}
		if ( ! in_array( $state['status'], array( self::STATUS_QUEUED, self::STATUS_RUNNING ), true ) ) {
			return;
		}

		// Prevent concurrent overlapping batch execution.
		if ( false !== get_transient( self::LOCK_TRANSIENT ) ) {
			return;
		}
		set_transient( self::LOCK_TRANSIENT, $scan_id, 2 * MINUTE_IN_SECONDS );

		try {
			$state['status']     = self::STATUS_RUNNING;
			$state['updated_at'] = current_time( 'mysql' );
			update_option( self::STATE_OPTION, $state, 'no' );

			$settings   = Settings::get_all();
			$batch_size = max( 10, min( 100, absint( $settings['batch_size'] ?? 50 ) ) );
			$ids        = $this->fetch_next_product_ids(
				absint( $state['last_product_id'] ),
				$batch_size,
				(string) ( $state['mode'] ?? 'full' )
			);

			if ( empty( $ids ) ) {
				$state['status']      = self::STATUS_COMPLETED;
				$state['finished_at'] = current_time( 'mysql' );
				$state['updated_at']  = $state['finished_at'];
				update_option( self::STATE_OPTION, $state, 'no' );
				delete_transient( self::LOCK_TRANSIENT );
				return;
			}

			$sku_map = ! empty( $settings['check_duplicate_sku'] ) ? $this->checker->build_duplicate_sku_map() : array();

			foreach ( $ids as $product_id ) {
				// Respect pause/cancel mid-batch.
				$fresh = $this->get_state();
				if ( self::STATUS_PAUSED === $fresh['status'] || self::STATUS_CANCELLED === $fresh['status'] ) {
					delete_transient( self::LOCK_TRANSIENT );
					return;
				}

				$res = $this->checker->check_product( $product_id, $sku_map );

				$state['last_product_id']  = $product_id;
				$state['scanned_products'] = absint( $state['scanned_products'] ) + 1;

				if ( $res['ok'] && $res['issues_count'] > 0 ) {
					$state['issues_detected']   = absint( $state['issues_detected'] ) + $res['issues_count'];
					$state['products_with_iss'] = absint( $state['products_with_iss'] ) + 1;
					foreach ( $res['categories'] as $cat ) {
						if ( isset( $state['category_counts'][ $cat ] ) ) {
							$state['category_counts'][ $cat ] = absint( $state['category_counts'][ $cat ] ) + 1;
						}
					}
				} elseif ( $res['ok'] ) {
					$state['healthy_products'] = absint( $state['healthy_products'] ) + 1;
				}
			}

			$state['updated_at'] = current_time( 'mysql' );

			if ( count( $ids ) < $batch_size ) {
				$state['status']      = self::STATUS_COMPLETED;
				$state['finished_at'] = $state['updated_at'];
				update_option( self::STATE_OPTION, $state, 'no' );
			} else {
				$state['status'] = self::STATUS_QUEUED;
				update_option( self::STATE_OPTION, $state, 'no' );
				Scan_Queue::enqueue_next_batch( $scan_id );
			}
		} catch ( \Throwable $e ) {
			$state['status']     = self::STATUS_FAILED;
			$state['last_error'] = __( 'خطای غیرمنتظره هنگام اجرای دسته بررسی. می‌توانید بررسی را ادامه دهید.', 'storepilot-catalog-checker' );
			$state['updated_at'] = current_time( 'mysql' );
			update_option( self::STATE_OPTION, $state, 'no' );

			if ( function_exists( 'storepilot_core' ) ) {
				storepilot_core()->get_activity_log()->record(
					array(
						'module_id'     => 'catalog_checker',
						'event_type'    => 'scan_batch_failed',
						'status'        => 'failed',
						'attempts'      => 1,
						'error_summary' => 'Batch scan execution failed safely.',
					)
				);
			}
		} finally {
			delete_transient( self::LOCK_TRANSIENT );
		}
	}

	/**
	 * Fetch ID-cursor paginated product IDs without loading full product objects into memory.
	 *
	 * @return array<int, int>
	 */
	private function fetch_next_product_ids( int $after_id, int $limit, string $mode ): array {
		global $wpdb;

		if ( 'incremental' === $mode ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish', 'draft', 'pending', 'private') AND ID > %d AND post_modified_gmt >= %s ORDER BY ID ASC LIMIT %d",
					$after_id,
					$since,
					$limit
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish', 'draft', 'pending', 'private') AND ID > %d ORDER BY ID ASC LIMIT %d",
					$after_id,
					$limit
				)
			);
		}

		return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
	}

	private function count_scannable_products( string $mode ): int {
		global $wpdb;
		if ( 'incremental' === $mode ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish', 'draft', 'pending', 'private') AND post_modified_gmt >= %s",
					$since
				)
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish', 'draft', 'pending', 'private')"
		);
	}

	/**
	 * Lightweight catalog overview counts (total, published, draft).
	 *
	 * @return array{total: int, publish: int, draft: int}
	 */
	public function get_catalog_counts(): array {
		$counts  = wp_count_posts( 'product' );
		$publish = absint( $counts->publish ?? 0 );
		$draft   = absint( $counts->draft ?? 0 );
		$pending = absint( $counts->pending ?? 0 );
		$private = absint( $counts->private ?? 0 );
		return array(
			'total'   => $publish + $draft + $pending + $private,
			'publish' => $publish,
			'draft'   => $draft,
		);
	}
}
