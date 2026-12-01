<?php
/**
 * Plugin Name:       StorePilot Core
 * Plugin URI:        https://storepilot.example.com
 * Description:       داشبورد یکپارچه مدیریت فروشگاه ووکامرس — هسته مرکزی ماژولار برای اتصال افزونه‌های مدیریتی فروشگاه.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            StorePilot Team
 * Text Domain:       storepilot-core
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

define( 'STOREPILOT_CORE_VERSION', '1.1.0' );
define( 'STOREPILOT_CORE_FILE', __FILE__ );
define( 'STOREPILOT_CORE_BASENAME', plugin_basename( __FILE__ ) );
define( 'STOREPILOT_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'STOREPILOT_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once STOREPILOT_CORE_DIR . 'includes/class-activity-log.php';
require_once STOREPILOT_CORE_DIR . 'includes/class-module-registry.php';
require_once STOREPILOT_CORE_DIR . 'includes/class-module-manager.php';
require_once STOREPILOT_CORE_DIR . 'includes/class-settings.php';
require_once STOREPILOT_CORE_DIR . 'includes/class-admin-notices.php';
require_once STOREPILOT_CORE_DIR . 'includes/class-dashboard.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-issue-lifecycle.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-issue-validator.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-issue-repository.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-health-score.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-issue-service.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-event-manager.php';
require_once STOREPILOT_CORE_DIR . 'includes/action-center/class-action-center.php';
require_once STOREPILOT_CORE_DIR . 'includes/class-core.php';

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				STOREPILOT_CORE_FILE,
				true
			);
		}
	}
);

/**
 * Plugin activation routine: create custom activity log & Action Center tables and schedule daily pruning.
 */
register_activation_hook(
	__FILE__,
	static function (): void {
		\StorePilot\Core\Activity_Log::create_table();
		\StorePilot\Core\ActionCenter\Issue_Repository::create_tables();
		update_option(
			\StorePilot\Core\ActionCenter\Issue_Repository::DB_VERSION_OPTION,
			\StorePilot\Core\ActionCenter\Issue_Repository::DB_VERSION,
			'no'
		);
		\StorePilot\Core\Settings::ensure_defaults();
		if ( ! wp_next_scheduled( \StorePilot\Core\Activity_Log::CLEANUP_CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', \StorePilot\Core\Activity_Log::CLEANUP_CRON_HOOK );
		}
	}
);

/**
 * Plugin deactivation routine: clear scheduled maintenance events without deleting user data.
 */
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( \StorePilot\Core\Activity_Log::CLEANUP_CRON_HOOK );
	}
);

/**
 * Bootstrap StorePilot Core on plugins_loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'storepilot-core',
			false,
			dirname( STOREPILOT_CORE_BASENAME ) . '/languages'
		);

		\StorePilot\Core\Core::instance()->init();
	},
	10
);

/**
 * Global accessor for dependent feature plugins.
 *
 * @return \StorePilot\Core\Core
 */
function storepilot_core(): \StorePilot\Core\Core {
	return \StorePilot\Core\Core::instance();
}

if ( ! function_exists( 'StorePilot' ) ) {
	/**
	 * Convenience alias matching `StorePilot()->action_center()->create_issue( $event )`.
	 *
	 * @return \StorePilot\Core\Core
	 */
	// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	function StorePilot(): \StorePilot\Core\Core {
		return \StorePilot\Core\Core::instance();
	}
}
