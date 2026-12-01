<?php
/**
 * Single-Product Checker & Debounced WooCommerce Product Lifecycle Hooks.
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Checker {

	private Validation_Rules $rules;
	private Issue_Reporter $reporter;

	/**
	 * In-request deduplication guard so multiple WC hooks during one save only check once.
	 *
	 * @var array<int, bool>
	 */
	private array $checked_in_request = array();

	public function __construct( Validation_Rules $rules, Issue_Reporter $reporter ) {
		$this->rules    = $rules;
		$this->reporter = $reporter;
	}

	public function register_hooks(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'woocommerce_new_product', array( $this, 'on_product_changed' ), 25, 1 );
		add_action( 'woocommerce_update_product', array( $this, 'on_product_changed' ), 25, 1 );
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_product_stock_changed' ), 25, 1 );
		add_action( 'woocommerce_delete_product', array( $this, 'on_product_deleted' ), 20, 1 );
		add_action( 'before_delete_post', array( $this, 'on_before_delete_post' ), 20, 1 );
	}

	/**
	 * Validate a single WooCommerce product by ID and sync its issues with Action Center.
	 *
	 * @param int                $product_id WooCommerce product ID.
	 * @param array<string, int> $sku_counts Optional precomputed SKU counts map.
	 * @return array{ok: bool, issues_count: int, categories: array<int, string>, resolved: int, error?: string}
	 */
	public function check_product( int $product_id, array $sku_counts = array() ): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array(
				'ok'           => false,
				'issues_count' => 0,
				'categories'   => array(),
				'resolved'     => 0,
				'error'        => __( 'ووکامرس فعال نیست.', 'storepilot-catalog-checker' ),
			);
		}

		try {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof \WC_Product || 'variation' === $product->get_type() ) {
				return array(
					'ok'           => false,
					'issues_count' => 0,
					'categories'   => array(),
					'resolved'     => 0,
					'error'        => __( 'محصول معتبر یافت نشد.', 'storepilot-catalog-checker' ),
				);
			}

			if ( 'trash' === $product->get_status() || 'auto-draft' === $product->get_status() ) {
				$this->reporter->resolve_all_for_deleted_product( $product_id );
				return array(
					'ok'           => true,
					'issues_count' => 0,
					'categories'   => array(),
					'resolved'     => 0,
				);
			}

			$settings   = Settings::get_all();
			$detected   = $this->rules->evaluate_product( $product, $settings, $sku_counts );
			$sync       = $this->reporter->sync_product_issues( $product_id, $detected );
			$categories = array();

			foreach ( $detected as $ev ) {
				$cat = (string) ( $ev['metadata']['score_category'] ?? '' );
				if ( '' !== $cat ) {
					$categories[ $cat ] = true;
				}
			}

			return array(
				'ok'           => true,
				'issues_count' => count( $detected ),
				'categories'   => array_keys( $categories ),
				'resolved'     => $sync['resolved'],
			);
		} catch ( \Throwable $e ) {
			if ( function_exists( 'storepilot_core' ) ) {
				storepilot_core()->get_activity_log()->record(
					array(
						'module_id'     => 'catalog_checker',
						'event_type'    => 'product_validation_error',
						'object_id'     => $product_id,
						'status'        => 'failed',
						'attempts'      => 1,
						'error_summary' => 'Product validation threw an exception safely caught.',
					)
				);
			}

			return array(
				'ok'           => false,
				'issues_count' => 0,
				'categories'   => array(),
				'resolved'     => 0,
				'error'        => __( 'خطا در بررسی این محصول.', 'storepilot-catalog-checker' ),
			);
		}
	}

	/**
	 * Precompute duplicate SKU counts once per batch using indexed wc_product_meta_lookup when available.
	 *
	 * @return array<string, int>
	 */
	public function build_duplicate_sku_map(): array {
		global $wpdb;
		$map          = array();
		$lookup_table = $wpdb->prefix . 'wc_product_meta_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_lookup = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lookup_table ) ) === $lookup_table;

		if ( $has_lookup ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				"SELECT LOWER(TRIM(sku)) AS norm_sku, COUNT(*) AS cnt FROM {$lookup_table} WHERE sku IS NOT NULL AND sku != '' GROUP BY LOWER(TRIM(sku)) HAVING cnt > 1",
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				"SELECT LOWER(TRIM(meta_value)) AS norm_sku, COUNT(DISTINCT post_id) AS cnt FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value != '' GROUP BY LOWER(TRIM(meta_value)) HAVING cnt > 1",
				ARRAY_A
			);
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key = (string) ( $row['norm_sku'] ?? '' );
				if ( '' !== $key ) {
					$map[ $key ] = absint( $row['cnt'] ?? 0 );
				}
			}
		}

		return $map;
	}

	public function on_product_changed( int $product_id ): void {
		if ( $product_id <= 0 || isset( $this->checked_in_request[ $product_id ] ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$this->checked_in_request[ $product_id ] = true;
		$this->check_product( $product_id );
	}

	/**
	 * @param \WC_Product|mixed $product WooCommerce product.
	 */
	public function on_product_stock_changed( $product ): void {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$pid = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		if ( $pid > 0 ) {
			$this->on_product_changed( $pid );
		}
	}

	public function on_product_deleted( int $product_id ): void {
		if ( $product_id > 0 ) {
			$this->reporter->resolve_all_for_deleted_product( $product_id );
		}
	}

	public function on_before_delete_post( int $post_id ): void {
		if ( 'product' === get_post_type( $post_id ) ) {
			$this->reporter->resolve_all_for_deleted_product( $post_id );
		}
	}
}
