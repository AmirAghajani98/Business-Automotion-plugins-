<?php
/**
 * Issue Reporter bridging Catalog Checker exclusively to StorePilot Core Action Center.
 *
 * Never creates a duplicate local notification system. Submits detected issues via
 * `storepilot_event` and automatically verifies/resolves cleared issues while preserving history.
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Issue_Reporter {

	/**
	 * Synchronize a product's newly detected issues with StorePilot Action Center.
	 *
	 * - Active issues still present -> emitted via `storepilot_event` (deduplicated & `last_seen` updated).
	 * - Active issues no longer detected -> verified & auto-resolved via `storepilot_resolve_event`.
	 *
	 * @param int                             $product_id      Product ID.
	 * @param array<int, array<string,mixed>> $detected_issues Current detected events.
	 * @return array{reported: int, resolved: int}
	 */
	public function sync_product_issues( int $product_id, array $detected_issues ): array {
		$reported     = 0;
		$resolved     = 0;
		$current_keys = array();

		foreach ( $detected_issues as $event ) {
			if ( ! empty( $event['dedupe_key'] ) ) {
				$current_keys[] = (string) $event['dedupe_key'];
			}
			/**
			 * Emit standardized event into StorePilot Core Action Center.
			 */
			do_action( 'storepilot_event', $event );
			++$reported;
		}

		// Automatically resolve previously open Catalog Checker issues for this product that are now verified fixed.
		if ( function_exists( 'storepilot_core' ) ) {
			$active_issues = storepilot_core()
				->action_center()
				->get_repository()
				->find_active_for_object( 'catalog_checker', 'product', $product_id );

			foreach ( $active_issues as $existing ) {
				$dedupe_key = (string) ( $existing['dedupe_key'] ?? '' );
				if ( '' !== $dedupe_key && ! in_array( $dedupe_key, $current_keys, true ) ) {
					do_action(
						'storepilot_resolve_event',
						$dedupe_key,
						__( 'در بررسی مجدد محصول تایید شد که این مشکل برطرف شده است.', 'storepilot-catalog-checker' ),
						'catalog_checker'
					);
					++$resolved;
				}
			}
		}

		return array(
			'reported' => $reported,
			'resolved' => $resolved,
		);
	}

	/**
	 * Resolve all open Catalog Checker issues when a product is permanently deleted.
	 */
	public function resolve_all_for_deleted_product( int $product_id ): void {
		if ( ! function_exists( 'storepilot_core' ) ) {
			return;
		}

		$active_issues = storepilot_core()
			->action_center()
			->get_repository()
			->find_active_for_object( 'catalog_checker', 'product', $product_id );

		foreach ( $active_issues as $existing ) {
			$dedupe_key = (string) ( $existing['dedupe_key'] ?? '' );
			if ( '' !== $dedupe_key ) {
				do_action(
					'storepilot_resolve_event',
					$dedupe_key,
					__( 'محصول مرتبط از فروشگاه حذف شد و مورد به‌صورت خودکار بسته گردید.', 'storepilot-catalog-checker' ),
					'catalog_checker'
				);
			}
		}
	}
}
