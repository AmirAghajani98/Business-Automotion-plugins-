<?php
/**
 * Issue Lifecycle Rules & Labels for StorePilot Action Center.
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Issue_Lifecycle {

	public const STATUS_OPEN        = 'open';
	public const STATUS_IN_PROGRESS = 'in_progress';
	public const STATUS_RESOLVED    = 'resolved';
	public const STATUS_DISMISSED   = 'dismissed';

	public const ALLOWED_STATUSES = array(
		self::STATUS_OPEN,
		self::STATUS_IN_PROGRESS,
		self::STATUS_RESOLVED,
		self::STATUS_DISMISSED,
	);

	public static function is_valid_status( string $status ): bool {
		return in_array( $status, self::ALLOWED_STATUSES, true );
	}

	public static function is_active_status( string $status ): bool {
		return self::STATUS_OPEN === $status || self::STATUS_IN_PROGRESS === $status;
	}

	public static function get_status_label( string $status ): string {
		$labels = array(
			self::STATUS_OPEN        => __( 'در انتظار رسیدگی', 'storepilot-core' ),
			self::STATUS_IN_PROGRESS => __( 'در حال بررسی', 'storepilot-core' ),
			self::STATUS_RESOLVED    => __( 'برطرف شده', 'storepilot-core' ),
			self::STATUS_DISMISSED   => __( 'نادیده گرفته شده', 'storepilot-core' ),
		);
		return $labels[ $status ] ?? $status;
	}

	public static function get_severity_label( string $severity ): string {
		$labels = array(
			'critical' => __( 'بحرانی', 'storepilot-core' ),
			'warning'  => __( 'هشدار', 'storepilot-core' ),
			'info'     => __( 'اطلاع‌رسانی', 'storepilot-core' ),
		);
		return $labels[ $severity ] ?? $severity;
	}

	public static function get_source_label( string $source ): string {
		$labels = array(
			'core'                => __( 'هسته مرکزی', 'storepilot-core' ),
			'action_center'       => __( 'مرکز اقدامات', 'storepilot-core' ),
			'catalog_checker'     => __( 'بررسی سلامت محصولات', 'storepilot-core' ),
			'telegram'            => __( 'اتصال به تلگرام', 'storepilot-core' ),
			'content'             => __( 'استودیو محتوا', 'storepilot-core' ),
			'ai_assistant'        => __( 'دستیار هوشمند', 'storepilot-core' ),
			'sync_monitor'        => __( 'پایش همگام‌سازی', 'storepilot-core' ),
			'profit_monitor'      => __( 'پایش سودآوری', 'storepilot-core' ),
			'procurement_manager' => __( 'مدیریت تامین کالا', 'storepilot-core' ),
		);
		return (string) apply_filters( 'storepilot_source_module_label', $labels[ $source ] ?? $source, $source );
	}
}
