<?php
/**
 * Core Orchestrator for StorePilot.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Core {

	/**
	 * Singleton instance.
	 *
	 * @var Core|null
	 */
	private static ?Core $instance = null;

	private Module_Registry $registry;
	private Module_Manager $module_manager;
	private Activity_Log $activity_log;
	private Settings $settings;
	private Admin_Notices $admin_notices;
	private Dashboard $dashboard;
	private ActionCenter\Action_Center $action_center;
	private bool $initialized = false;

	private function __construct() {
		$this->activity_log   = new Activity_Log();
		$this->settings       = new Settings();
		$this->registry       = new Module_Registry();
		$this->module_manager = new Module_Manager( $this->registry );
		$this->admin_notices  = new Admin_Notices( $this );
		$this->dashboard      = new Dashboard( $this );
		$this->action_center  = new ActionCenter\Action_Center( $this );
	}

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize hooks, services, and module discovery.
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->activity_log->register_hooks();
		$this->settings->register_hooks();
		$this->module_manager->register_hooks();
		$this->admin_notices->register_hooks();
		$this->dashboard->register_hooks();
		$this->action_center->register_hooks();

		// Trigger module registration once all plugins are loaded.
		add_action( 'init', array( $this, 'discover_modules' ), 5 );
	}

	/**
	 * Expose standardized hook for independent feature plugins to register themselves.
	 */
	public function discover_modules(): void {
		/**
		 * Fires when StorePilot Core is ready to accept feature module registrations.
		 *
		 * @param Module_Registry $registry Module registry instance.
		 * @param Core            $core     Core platform instance.
		 */
		do_action( 'storepilot_register_modules', $this->registry, $this );

		/**
		 * Allow filtering registered modules after discovery.
		 */
		do_action( 'storepilot_modules_registered', $this->registry, $this );
	}

	public function get_registry(): Module_Registry {
		return $this->registry;
	}

	public function get_module_manager(): Module_Manager {
		return $this->module_manager;
	}

	public function get_activity_log(): Activity_Log {
		return $this->activity_log;
	}

	public function get_settings(): Settings {
		return $this->settings;
	}

	public function get_dashboard(): Dashboard {
		return $this->dashboard;
	}

	public function action_center(): ActionCenter\Action_Center {
		return $this->action_center;
	}

	/**
	 * Check whether WooCommerce is installed and currently active.
	 */
	public function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Check whether WooCommerce HPOS (Custom Order Tables) is enabled.
	 */
	public function is_hpos_enabled(): bool {
		if ( ! $this->is_woocommerce_active() ) {
			return false;
		}
		if ( class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		return false;
	}

	/**
	 * Return standardized platform diagnostics for System Info screen.
	 *
	 * @return array<string, string>
	 */
	public function get_system_info(): array {
		global $wp_version;

		$wc_version = defined( 'WC_VERSION' ) ? WC_VERSION : __( 'نصب یا فعال نیست', 'storepilot-core' );

		return array(
			'core_version'    => STOREPILOT_CORE_VERSION,
			'wp_version'      => (string) $wp_version,
			'php_version'     => PHP_VERSION,
			'wc_status'       => $this->is_woocommerce_active()
				? sprintf( /* translators: %s: WooCommerce version */ __( 'فعال (نسخه %s)', 'storepilot-core' ), $wc_version )
				: __( 'غیرفعال', 'storepilot-core' ),
			'hpos_status'     => $this->is_woocommerce_active()
				? ( $this->is_hpos_enabled() ? __( 'فعال (سازگار)', 'storepilot-core' ) : __( 'حالت کلاسیک (سازگار)', 'storepilot-core' ) )
				: __( 'نامشخص', 'storepilot-core' ),
			'log_table'       => Activity_Log::table_exists()
				? __( 'آماده و فعال', 'storepilot-core' )
				: __( 'نیاز به ایجاد مجدد', 'storepilot-core' ),
			'issues_tables'   => ActionCenter\Issue_Repository::tables_exist()
				? __( 'آماده و فعال (نسخه ۱.۱.۰)', 'storepilot-core' )
				: __( 'نیاز به ایجاد مجدد', 'storepilot-core' ),
			'wp_cron'         => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON )
				? __( 'کران داخلی غیرفعال (نیاز به کران سرور)', 'storepilot-core' )
				: __( 'فعال', 'storepilot-core' ),
			'openssl_support' => function_exists( 'openssl_encrypt' )
				? __( 'پشتیبانی می‌شود (AES-256-GCM)', 'storepilot-core' )
				: __( 'در دسترس نیست', 'storepilot-core' ),
		);
	}
}
