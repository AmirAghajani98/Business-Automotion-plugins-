<?php
/**
 * Configurable Validation Rules & Scan Settings for StorePilot Catalog Checker.
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	public const OPTION_NAME = 'storepilot_catalog_checker_settings';

	public function register_hooks(): void {
		add_action( 'admin_post_storepilot_cc_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_storepilot_cc_reset_settings', array( $this, 'handle_reset_defaults' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'check_missing_image'     => true,
			'check_gallery_info'      => false,
			'check_title'             => true,
			'min_title_length'        => 5,
			'check_description'       => true,
			'check_short_description' => false,
			'check_missing_sku'       => true,
			'check_duplicate_sku'     => true,
			'check_prices'            => true,
			'check_stock'             => true,
			'check_categories'        => true,
			'check_default_category'  => true,
			'check_variations'        => true,
			'check_variation_image'   => false,
			'check_attributes'        => false,
			'auto_scan_frequency'     => 'daily',
			'batch_size'              => 50,
			'weights'                 => array(
				'missing_image' => 3,
				'description'   => 2,
				'sku'           => 2,
				'invalid_price' => 5,
				'category'      => 2,
				'stock'         => 4,
				'variation'     => 3,
			),
		);
	}

	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, self::defaults(), '', 'no' );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged            = wp_parse_args( $saved, self::defaults() );
		$merged['weights'] = wp_parse_args(
			is_array( $merged['weights'] ?? null ) ? $merged['weights'] : array(),
			self::defaults()['weights']
		);
		return $merged;
	}

	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما مجوز تغییر تنظیمات بررسی محصولات را ندارید.', 'storepilot-catalog-checker' ), 403 );
		}
		check_admin_referer( 'storepilot_cc_save_settings' );

		$freq = isset( $_POST['auto_scan_frequency'] ) ? sanitize_key( wp_unslash( $_POST['auto_scan_frequency'] ) ) : 'daily';
		if ( ! in_array( $freq, array( 'disabled', 'daily', 'weekly' ), true ) ) {
			$freq = 'daily';
		}

		$batch_size = max( 10, min( 100, absint( $_POST['batch_size'] ?? 50 ) ) );
		$min_title  = max( 2, min( 50, absint( $_POST['min_title_length'] ?? 5 ) ) );

		$updated = array(
			'check_missing_image'     => ! empty( $_POST['check_missing_image'] ),
			'check_gallery_info'      => ! empty( $_POST['check_gallery_info'] ),
			'check_title'             => ! empty( $_POST['check_title'] ),
			'min_title_length'        => $min_title,
			'check_description'       => ! empty( $_POST['check_description'] ),
			'check_short_description' => ! empty( $_POST['check_short_description'] ),
			'check_missing_sku'       => ! empty( $_POST['check_missing_sku'] ),
			'check_duplicate_sku'     => ! empty( $_POST['check_duplicate_sku'] ),
			'check_prices'            => ! empty( $_POST['check_prices'] ),
			'check_stock'             => ! empty( $_POST['check_stock'] ),
			'check_categories'        => ! empty( $_POST['check_categories'] ),
			'check_default_category'  => ! empty( $_POST['check_default_category'] ),
			'check_variations'        => ! empty( $_POST['check_variations'] ),
			'check_variation_image'   => ! empty( $_POST['check_variation_image'] ),
			'check_attributes'        => ! empty( $_POST['check_attributes'] ),
			'auto_scan_frequency'     => $freq,
			'batch_size'              => $batch_size,
			'weights'                 => self::defaults()['weights'],
		);

		update_option( self::OPTION_NAME, $updated, 'no' );
		Scan_Queue::sync_auto_schedule();

		$this->flash_redirect( 'success', __( 'تنظیمات بررسی سلامت محصولات با موفقیت ذخیره شد.', 'storepilot-catalog-checker' ) );
	}

	public function handle_reset_defaults(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'storepilot-catalog-checker' ), 403 );
		}
		check_admin_referer( 'storepilot_cc_reset_settings' );

		update_option( self::OPTION_NAME, self::defaults(), 'no' );
		Scan_Queue::sync_auto_schedule();

		$this->flash_redirect( 'success', __( 'تنظیمات بررسی محصولات به حالت پیش‌فرض بازگردانی شد.', 'storepilot-catalog-checker' ) );
	}

	private function flash_redirect( string $type, string $message ): void {
		set_transient(
			'storepilot_admin_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=storepilot&tab=module&module=catalog_checker&view=settings' ) );
		exit;
	}
}
