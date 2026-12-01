<?php
/**
 * Non-Blocking Batch Scheduler (Action Scheduler Primary + WP-Cron Fallback).
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scan_Queue {

	public const BATCH_HOOK     = 'storepilot_cc_process_batch';
	public const AUTO_SCAN_HOOK = 'storepilot_cc_scheduled_scan';
	public const AS_GROUP       = 'storepilot_catalog_checker';

	/**
	 * Enqueue the next batch asynchronously using Action Scheduler (preferred) or WP-Cron.
	 */
	public static function enqueue_next_batch( string $scan_id ): bool {
		try {
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::BATCH_HOOK, array( 'scan_id' => $scan_id ), self::AS_GROUP );
				return true;
			}

			if ( ! wp_next_scheduled( self::BATCH_HOOK, array( $scan_id ) ) ) {
				return false !== wp_schedule_single_event( time() + 2, self::BATCH_HOOK, array( $scan_id ) );
			}
			return true;
		} catch ( \Throwable $e ) {
			if ( function_exists( 'storepilot_core' ) ) {
				storepilot_core()->get_activity_log()->record(
					array(
						'module_id'     => 'catalog_checker',
						'event_type'    => 'scheduler_error',
						'status'        => 'failed',
						'attempts'      => 1,
						'error_summary' => 'Failed to enqueue Catalog Checker batch job.',
					)
				);
			}
			return false;
		}
	}

	/**
	 * Synchronize recurring automatic scan schedule (`disabled`, `daily`, or `weekly`).
	 */
	public static function sync_auto_schedule(): void {
		wp_clear_scheduled_hook( self::AUTO_SCAN_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::AUTO_SCAN_HOOK, array(), self::AS_GROUP );
		}

		$settings = Settings::get_all();
		$freq     = (string) ( $settings['auto_scan_frequency'] ?? 'daily' );
		if ( 'disabled' === $freq ) {
			return;
		}

		$interval = 'weekly' === $freq ? WEEK_IN_SECONDS : DAY_IN_SECONDS;

		if ( function_exists( 'as_schedule_recurring_action' ) ) {
			as_schedule_recurring_action( time() + $interval, $interval, self::AUTO_SCAN_HOOK, array(), self::AS_GROUP );
		} else {
			wp_schedule_event( time() + $interval, 'weekly' === $freq ? 'weekly' : 'daily', self::AUTO_SCAN_HOOK );
		}
	}

	/**
	 * Cancel all queued batch jobs and automatic schedules (used on Cancel or Deactivation).
	 */
	public static function clear_all_jobs(): void {
		wp_clear_scheduled_hook( self::BATCH_HOOK );
		wp_clear_scheduled_hook( self::AUTO_SCAN_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::BATCH_HOOK, array(), self::AS_GROUP );
			as_unschedule_all_actions( self::AUTO_SCAN_HOOK, array(), self::AS_GROUP );
		}
	}

	public static function clear_batch_jobs(): void {
		wp_clear_scheduled_hook( self::BATCH_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::BATCH_HOOK, array(), self::AS_GROUP );
		}
	}

	public static function get_engine_label(): string {
		return function_exists( 'as_enqueue_async_action' )
			? __( 'Action Scheduler (ووکامرس)', 'storepilot-catalog-checker' )
			: __( 'WP-Cron (وردپرس)', 'storepilot-catalog-checker' );
	}
}
