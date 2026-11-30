<?php
/**
 * Plugin Name:       StorePilot Telegram
 * Plugin URI:        https://storepilot.example.com
 * Description:       اتوماسیون تلگرام فروشگاه ووکامرس — ارسال فوری اعلان سفارش‌ها، پرداخت‌ها و هشدارهای موجودی به تلگرام.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            StorePilot Team
 * Text Domain:       storepilot-telegram
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 8.0
 * WC tested up to:   9.4
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STOREPILOT_TELEGRAM_VERSION', '1.0.0' );
define( 'STOREPILOT_TELEGRAM_MIN_CORE', '1.0.0' );
define( 'STOREPILOT_TELEGRAM_FILE', __FILE__ );
define( 'STOREPILOT_TELEGRAM_BASENAME', plugin_basename( __FILE__ ) );
define( 'STOREPILOT_TELEGRAM_DIR', plugin_dir_path( __FILE__ ) );
define( 'STOREPILOT_TELEGRAM_URL', plugin_dir_url( __FILE__ ) );

require_once STOREPILOT_TELEGRAM_DIR . 'includes/class-telegram-settings.php';
require_once STOREPILOT_TELEGRAM_DIR . 'includes/class-telegram-api.php';
require_once STOREPILOT_TELEGRAM_DIR . 'includes/class-telegram-logger.php';
require_once STOREPILOT_TELEGRAM_DIR . 'includes/class-telegram-notifications.php';
require_once STOREPILOT_TELEGRAM_DIR . 'includes/class-telegram-events.php';
require_once STOREPILOT_TELEGRAM_DIR . 'includes/class-telegram.php';

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				STOREPILOT_TELEGRAM_FILE,
				true
			);
		}
	}
);

/**
 * Activation hook: ensure default settings exist with autoload disabled.
 */
register_activation_hook(
	__FILE__,
	static function (): void {
		\StorePilot\Telegram\Telegram_Settings::ensure_defaults();
	}
);

/**
 * Deactivation hook: cancel any pending Telegram retry cron events cleanly.
 */
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( \StorePilot\Telegram\Telegram_Notifications::RETRY_CRON_HOOK );
	}
);

/**
 * Initialize plugin only when StorePilot Core is installed and active.
 * If Core is missing, display a clear Persian admin notice and avoid fatal errors.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'storepilot-telegram',
			false,
			dirname( STOREPILOT_TELEGRAM_BASENAME ) . '/languages'
		);

		if ( ! defined( 'STOREPILOT_CORE_VERSION' ) || ! function_exists( 'storepilot_core' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-error"><p><strong>%1$s:</strong> %2$s</p></div>',
						esc_html__( 'StorePilot Telegram', 'storepilot-telegram' ),
						esc_html__( 'برای استفاده از این بخش، ابتدا افزونه مرکزی StorePilot Core را نصب و فعال کنید.', 'storepilot-telegram' )
					);
				}
			);
			return;
		}

		if ( version_compare( STOREPILOT_CORE_VERSION, STOREPILOT_TELEGRAM_MIN_CORE, '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-warning"><p><strong>%1$s:</strong> %2$s</p></div>',
						esc_html__( 'StorePilot Telegram', 'storepilot-telegram' ),
						esc_html(
							sprintf(
								/* translators: %s: required core version */
								__( 'نسخه هسته StorePilot قدیمی است. لطفاً آن را به نسخه %s یا بالاتر به‌روزرسانی کنید.', 'storepilot-telegram' ),
								STOREPILOT_TELEGRAM_MIN_CORE
							)
						)
					);
				}
			);
			return;
		}

		\StorePilot\Telegram\Telegram::instance()->init();
	},
	20
);
