<?php
/**
 * Shared Global Settings Infrastructure for StorePilot Core.
 *
 * Stores platform-wide preferences only. Module-specific configuration (e.g. Telegram)
 * stays strictly isolated inside its own plugin.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	public const OPTION_NAME = 'storepilot_core_settings';

	public function register_hooks(): void {
		add_action( 'admin_post_storepilot_save_core_settings', array( $this, 'handle_save_settings' ) );
	}

	/**
	 * Default platform settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'store_display_name'  => '',
			'log_retention_days'  => 30,
			'log_max_rows'        => 1000,
			'show_wc_notice'      => true,
			'compact_activity'    => false,
		);
	}

	/**
	 * Ensure default option exists on plugin activation.
	 */
	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, self::defaults(), '', 'no' );
		}
	}

	/**
	 * Retrieve all merged global settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		$all = self::get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Effective display name for the store header.
	 */
	public function get_store_name(): string {
		$custom = trim( (string) $this->get( 'store_display_name', '' ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$blog_name = (string) get_bloginfo( 'name' );
		return '' !== $blog_name ? $blog_name : __( 'فروشگاه من', 'storepilot-core' );
	}

	/**
	 * Validate and persist global settings from POST submission.
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما دسترسی لازم برای تغییر تنظیمات را ندارید.', 'storepilot-core' ), 403 );
		}

		check_admin_referer( 'storepilot_save_core_settings' );

		$store_name     = isset( $_POST['store_display_name'] )
			? sanitize_text_field( wp_unslash( $_POST['store_display_name'] ) )
			: '';
		$retention_days = isset( $_POST['log_retention_days'] )
			? absint( $_POST['log_retention_days'] )
			: 30;
		$max_rows       = isset( $_POST['log_max_rows'] )
			? absint( $_POST['log_max_rows'] )
			: 1000;
		$show_wc_notice = ! empty( $_POST['show_wc_notice'] );
		$compact        = ! empty( $_POST['compact_activity'] );

		$retention_days = max( 7, min( 365, $retention_days ) );
		$max_rows       = max( 100, min( 5000, $max_rows ) );

		$updated = array(
			'store_display_name' => mb_substr( $store_name, 0, 100 ),
			'log_retention_days' => $retention_days,
			'log_max_rows'       => $max_rows,
			'show_wc_notice'     => $show_wc_notice,
			'compact_activity'   => $compact,
		);

		update_option( self::OPTION_NAME, $updated, 'no' );

		set_transient(
			'storepilot_admin_flash_' . get_current_user_id(),
			array(
				'type'    => 'success',
				'message' => __( 'تنظیمات عمومی با موفقیت ذخیره شد.', 'storepilot-core' ),
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=storepilot&tab=settings' ) );
		exit;
	}
}
