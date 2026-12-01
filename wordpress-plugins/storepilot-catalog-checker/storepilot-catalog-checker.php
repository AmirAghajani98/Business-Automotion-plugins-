<?php
/**
 * Plugin Name:       StorePilot Catalog Checker
 * Plugin URI:        https://storepilot.example.com
 * Description:       بررسی سلامت محصولات ووکامرس — شناسایی خودکار تصاویر ناقص، قیمت نامعتبر، موجودی ناسازگار و کد کالای تکراری با ارسال به مرکز اقدامات StorePilot.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            StorePilot Team
 * Text Domain:       storepilot-catalog-checker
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

define( 'STOREPILOT_CC_VERSION', '1.0.0' );
define( 'STOREPILOT_CC_MIN_CORE', '1.1.0' );
define( 'STOREPILOT_CC_FILE', __FILE__ );
define( 'STOREPILOT_CC_BASENAME', plugin_basename( __FILE__ ) );
define( 'STOREPILOT_CC_DIR', plugin_dir_path( __FILE__ ) );
define( 'STOREPILOT_CC_URL', plugin_dir_url( __FILE__ ) );

require_once STOREPILOT_CC_DIR . 'includes/class-settings.php';
require_once STOREPILOT_CC_DIR . 'includes/class-validation-rules.php';
require_once STOREPILOT_CC_DIR . 'includes/class-issue-reporter.php';
require_once STOREPILOT_CC_DIR . 'includes/class-checker.php';
require_once STOREPILOT_CC_DIR . 'includes/class-scan-queue.php';
require_once STOREPILOT_CC_DIR . 'includes/class-scan-manager.php';
require_once STOREPILOT_CC_DIR . 'includes/class-module.php';

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				STOREPILOT_CC_FILE,
				true
			);
		}
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		\StorePilot\CatalogChecker\Settings::ensure_defaults();
		\StorePilot\CatalogChecker\Scan_Queue::sync_auto_schedule();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		\StorePilot\CatalogChecker\Scan_Queue::clear_all_jobs();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'storepilot-catalog-checker',
			false,
			dirname( STOREPILOT_CC_BASENAME ) . '/languages'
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
						esc_html__( 'StorePilot Catalog Checker', 'storepilot-catalog-checker' ),
						esc_html__( 'برای استفاده از بررسی سلامت محصولات، ابتدا افزونه مرکزی StorePilot Core را نصب و فعال کنید.', 'storepilot-catalog-checker' )
					);
				}
			);
			return;
		}

		if ( version_compare( STOREPILOT_CORE_VERSION, STOREPILOT_CC_MIN_CORE, '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-warning"><p><strong>%1$s:</strong> %2$s</p></div>',
						esc_html__( 'StorePilot Catalog Checker', 'storepilot-catalog-checker' ),
						esc_html(
							sprintf(
								/* translators: %s: minimum core version */
								__( 'این افزونه به نسخه %s یا بالاتر از StorePilot Core نیاز دارد.', 'storepilot-catalog-checker' ),
								STOREPILOT_CC_MIN_CORE
							)
						)
					);
				}
			);
			return;
		}

		\StorePilot\CatalogChecker\Module::instance()->init();
	},
	20
);
