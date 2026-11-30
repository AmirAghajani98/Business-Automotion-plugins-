<?php
/**
 * WordPress-Native Module Lifecycle Manager for StorePilot.
 *
 * Uses WordPress `get_plugins()` and `is_plugin_active()` to detect true installation,
 * activation, compatibility, and error states. Never assumes a module is active just
 * because a directory exists, and never fakes installation.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module_Manager {

	public const STATE_NOT_INSTALLED = 'not_installed';
	public const STATE_INACTIVE      = 'inactive';
	public const STATE_ACTIVE        = 'active';
	public const STATE_INCOMPATIBLE  = 'incompatible';
	public const STATE_ERROR         = 'error';

	private Module_Registry $registry;

	public function __construct( Module_Registry $registry ) {
		$this->registry = $registry;
	}

	public function register_hooks(): void {
		add_action( 'admin_post_storepilot_activate_module', array( $this, 'handle_activate_module' ) );
		add_action( 'admin_post_storepilot_install_module', array( $this, 'handle_install_module' ) );
	}

	/**
	 * Load WordPress plugin inspection helpers safely.
	 */
	private function ensure_plugin_api(): void {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * Return unified list of all known catalog modules + any third-party registered modules,
	 * enriched with true WordPress lifecycle states.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_all_modules(): array {
		$this->ensure_plugin_api();

		$installed_plugins = get_plugins();
		$catalog           = $this->registry->get_catalog();
		$registered        = $this->registry->get_registered();

		$all_ids = array_unique( array_merge( array_keys( $catalog ), array_keys( $registered ) ) );
		$results = array();

		foreach ( $all_ids as $id ) {
			$base = $catalog[ $id ] ?? array();
			$reg  = $registered[ $id ] ?? null;

			$merged = array_merge(
				array(
					'id'                 => $id,
					'name'               => $id,
					'nav_label'          => $id,
					'description'        => '',
					'version'            => '',
					'min_core_version'   => '1.0.0',
					'plugin_file'        => '',
					'plugin_slug'        => '',
					'icon'               => 'layers',
					'capability'         => 'manage_options',
					'is_coming_soon'     => false,
					'requires_wc'        => false,
					'render_callback'    => null,
					'registration_error' => '',
				),
				$base,
				is_array( $reg ) ? $reg : array()
			);

			$plugin_file = (string) $merged['plugin_file'];
			$is_present  = '' !== $plugin_file && isset( $installed_plugins[ $plugin_file ] );
			$is_wp_active = $is_present && is_plugin_active( $plugin_file );

			if ( $is_present && '' === $merged['version'] ) {
				$merged['version'] = (string) ( $installed_plugins[ $plugin_file ]['Version'] ?? '' );
			}

			$state         = self::STATE_NOT_INSTALLED;
			$state_message = __( 'برای استفاده از این بخش، ابتدا افزونه مربوطه را نصب کنید.', 'storepilot-core' );

			if ( null !== $reg ) {
				// Module registered itself via hook. Verify version compatibility & render handler.
				if ( version_compare( STOREPILOT_CORE_VERSION, (string) $merged['min_core_version'], '<' ) ) {
					$state         = self::STATE_INCOMPATIBLE;
					$state_message = sprintf(
						/* translators: %s: minimum required Core version */
						__( 'این افزونه به نسخه %s یا بالاتر از هسته StorePilot نیاز دارد.', 'storepilot-core' ),
						$merged['min_core_version']
					);
				} elseif ( '' !== (string) $merged['registration_error'] ) {
					$state         = self::STATE_ERROR;
					$state_message = (string) $merged['registration_error'];
				} else {
					$state         = self::STATE_ACTIVE;
					$state_message = $merged['is_coming_soon']
						? __( 'نصب شده — قابلیت‌های این بخش به‌زودی منتشر می‌شود.', 'storepilot-core' )
						: __( 'فعال و آماده استفاده', 'storepilot-core' );
				}
			} elseif ( $is_wp_active ) {
				// Plugin is active in WordPress but failed to register itself with Core.
				$state         = self::STATE_ERROR;
				$state_message = __( 'افزونه در وردپرس فعال است اما به داشبورد مرکزی متصل نشد. نسخه افزونه را بررسی کنید.', 'storepilot-core' );
			} elseif ( $is_present ) {
				$state         = self::STATE_INACTIVE;
				$state_message = __( 'افزونه نصب شده اما هنوز فعال نشده است.', 'storepilot-core' );
			}

			$package_url = $this->get_verified_package_url( $id );

			$merged['state']             = $state;
			$merged['state_label']       = $this->get_state_label( $state, (bool) $merged['is_coming_soon'] );
			$merged['state_message']     = $state_message;
			$merged['is_installed']      = $is_present || null !== $reg;
			$merged['is_active']         = self::STATE_ACTIVE === $state;
			$merged['has_package_url']   = '' !== $package_url;
			$merged['package_url']       = $package_url;

			$results[ $id ] = $merged;
		}

		return $results;
	}

	/**
	 * Retrieve a single module with resolved lifecycle state.
	 *
	 * @param string $id Module ID.
	 * @return array<string, mixed>|null
	 */
	public function get_module( string $id ): ?array {
		$all = $this->get_all_modules();
		$key = sanitize_key( $id );
		return $all[ $key ] ?? null;
	}

	/**
	 * Compute real overview statistics for the dashboard header cards.
	 *
	 * @return array<string, int>
	 */
	public function get_summary_counts(): array {
		$modules         = $this->get_all_modules();
		$total           = count( $modules );
		$active          = 0;
		$needs_install   = 0;
		$inactive        = 0;

		foreach ( $modules as $module ) {
			if ( self::STATE_ACTIVE === $module['state'] && empty( $module['is_coming_soon'] ) ) {
				++$active;
			} elseif ( self::STATE_NOT_INSTALLED === $module['state'] ) {
				++$needs_install;
			} elseif ( self::STATE_INACTIVE === $module['state'] ) {
				++$inactive;
			}
		}

		return array(
			'total'         => $total,
			'active'        => $active,
			'needs_install' => $needs_install,
			'inactive'      => $inactive,
		);
	}

	/**
	 * Return human-friendly Persian status label.
	 */
	public function get_state_label( string $state, bool $is_coming_soon = false ): string {
		if ( $is_coming_soon && self::STATE_NOT_INSTALLED === $state ) {
			return __( 'به‌زودی', 'storepilot-core' );
		}

		switch ( $state ) {
			case self::STATE_ACTIVE:
				return $is_coming_soon ? __( 'به‌زودی (نصب‌شده)', 'storepilot-core' ) : __( 'فعال', 'storepilot-core' );
			case self::STATE_INACTIVE:
				return __( 'نیاز به فعال‌سازی', 'storepilot-core' );
			case self::STATE_INCOMPATIBLE:
				return __( 'نسخه ناسازگار', 'storepilot-core' );
			case self::STATE_ERROR:
				return __( 'خطا در اتصال', 'storepilot-core' );
			case self::STATE_NOT_INSTALLED:
			default:
				return __( 'نصب نشده', 'storepilot-core' );
		}
	}

	/**
	 * Optional filter allowing a trusted package ZIP URL to be configured for one-click install.
	 * Empty by default in Phase 1 so manual installation instructions are shown honestly.
	 */
	public function get_verified_package_url( string $module_id ): string {
		$url = (string) apply_filters( 'storepilot_module_package_url', '', sanitize_key( $module_id ) );
		if ( '' === $url ) {
			return '';
		}
		$validated = wp_http_validate_url( $url );
		return is_string( $validated ) ? $validated : '';
	}

	/**
	 * WordPress-native plugin activation handler with strict capability and nonce verification.
	 */
	public function handle_activate_module(): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'شما دسترسی لازم برای فعال‌سازی افزونه را ندارید.', 'storepilot-core' ), 403 );
		}

		$module_id = isset( $_POST['module_id'] ) ? sanitize_key( wp_unslash( $_POST['module_id'] ) ) : '';
		check_admin_referer( 'storepilot_activate_module_' . $module_id );

		$module = $this->get_module( $module_id );
		if ( null === $module || empty( $module['plugin_file'] ) ) {
			$this->redirect_with_notice( 'error', __( 'افزونه مورد نظر یافت نشد.', 'storepilot-core' ) );
		}

		$this->ensure_plugin_api();
		$installed = get_plugins();
		$file      = (string) $module['plugin_file'];

		if ( ! isset( $installed[ $file ] ) ) {
			$this->redirect_with_notice( 'error', __( 'فایل افزونه در وردپرس نصب نشده است.', 'storepilot-core' ) );
		}

		$result = activate_plugin( $file );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with_notice(
				'error',
				sprintf(
					/* translators: %s: WordPress error message */
					__( 'فعال‌سازی افزونه با خطا مواجه شد: %s', 'storepilot-core' ),
					$result->get_error_message()
				)
			);
		}

		$this->redirect_with_notice(
			'success',
			sprintf(
				/* translators: %s: module display name */
				__( 'افزونه «%s» با موفقیت فعال شد.', 'storepilot-core' ),
				$module['name']
			)
		);
	}

	/**
	 * WordPress-native plugin installation handler (only runs when a verified ZIP package URL exists).
	 */
	public function handle_install_module(): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'شما دسترسی لازم برای نصب افزونه را ندارید.', 'storepilot-core' ), 403 );
		}

		$module_id = isset( $_POST['module_id'] ) ? sanitize_key( wp_unslash( $_POST['module_id'] ) ) : '';
		check_admin_referer( 'storepilot_install_module_' . $module_id );

		$package_url = $this->get_verified_package_url( $module_id );
		if ( '' === $package_url ) {
			$this->redirect_with_notice(
				'warning',
				__( 'بسته نصب خودکار برای این بخش تنظیم نشده است. لطفاً فایل ZIP افزونه را از بخش «افزونه‌ها ← افزودن افزونه تازه» بارگذاری کنید.', 'storepilot-core' )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$skin     = new \Automatic_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $package_url );

		if ( is_wp_error( $result ) || true !== $result ) {
			$this->redirect_with_notice( 'error', __( 'نصب خودکار افزونه انجام نشد. لطفاً به‌صورت دستی نصب کنید.', 'storepilot-core' ) );
		}

		$this->redirect_with_notice( 'success', __( 'افزونه با موفقیت نصب شد. اکنون می‌توانید آن را فعال کنید.', 'storepilot-core' ) );
	}

	/**
	 * Store transient flash notice and safely redirect back to StorePilot dashboard.
	 */
	private function redirect_with_notice( string $type, string $message ): void {
		set_transient(
			'storepilot_admin_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=storepilot' ) );
		exit;
	}
}
