<?php
/**
 * Global Admin Notices for StorePilot Core.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin_Notices {

	private Core $core;

	public function __construct( Core $core ) {
		$this->core = $core;
	}

	public function register_hooks(): void {
		add_action( 'admin_notices', array( $this, 'render_wp_admin_notices' ) );
	}

	/**
	 * Display lightweight notice on plugins screen if WooCommerce is missing.
	 */
	public function render_wp_admin_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		if ( ! $this->core->is_woocommerce_active() && (bool) $this->core->get_settings()->get( 'show_wc_notice', true ) ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s:</strong> %2$s</p></div>',
				esc_html__( 'StorePilot Core', 'storepilot-core' ),
				esc_html__( 'برای استفاده از امکانات فروشگاهی (مانند اعلان سفارش‌های تلگرام)، لازم است افزونه ووکامرس نصب و فعال باشد.', 'storepilot-core' )
			);
		}
	}

	/**
	 * Pop and return any one-time flash notice stored for the current administrator.
	 *
	 * @return array{type: string, message: string}|null
	 */
	public static function pop_flash_notice(): ?array {
		$key    = 'storepilot_admin_flash_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
			delete_transient( $key );
			return array(
				'type'    => sanitize_key( (string) ( $notice['type'] ?? 'info' ) ),
				'message' => sanitize_text_field( (string) $notice['message'] ),
			);
		}
		return null;
	}
}
