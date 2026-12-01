<?php
/**
 * Main StorePilot Catalog Checker Module Controller.
 *
 * Registers with StorePilot Core via `storepilot_register_modules`, serves secure AJAX
 * scan & single-product recheck endpoints, and renders RTL dashboard and settings views.
 *
 * @package StorePilot\CatalogChecker
 */

declare(strict_types=1);

namespace StorePilot\CatalogChecker;

use StorePilot\Core\Core;
use StorePilot\Core\Module_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module {

	private static ?Module $instance = null;

	private Settings $settings;
	private Validation_Rules $rules;
	private Issue_Reporter $reporter;
	private Checker $checker;
	private Scan_Manager $scan_manager;
	private bool $initialized = false;

	private function __construct() {
		$this->settings     = new Settings();
		$this->rules        = new Validation_Rules();
		$this->reporter     = new Issue_Reporter();
		$this->checker      = new Checker( $this->rules, $this->reporter );
		$this->scan_manager = new Scan_Manager( $this->checker );
	}

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		add_action( 'storepilot_register_modules', array( $this, 'register_with_core' ), 10, 1 );
		add_action( 'storepilot_enqueue_module_assets', array( $this, 'enqueue_assets' ), 10, 2 );

		add_action( 'wp_ajax_storepilot_cc_scan_control', array( $this, 'handle_ajax_scan_control' ) );
		add_action( 'wp_ajax_storepilot_cc_scan_status', array( $this, 'handle_ajax_scan_status' ) );
		add_action( 'wp_ajax_storepilot_cc_recheck_product', array( $this, 'handle_ajax_recheck_product' ) );

		$this->settings->register_hooks();
		$this->checker->register_hooks();
		$this->scan_manager->register_hooks();
	}

	public function register_with_core( Module_Registry $registry ): void {
		$registry->register(
			array(
				'id'               => 'catalog_checker',
				'name'             => __( 'بررسی سلامت محصولات', 'storepilot-catalog-checker' ),
				'nav_label'        => __( 'بررسی سلامت محصولات', 'storepilot-catalog-checker' ),
				'description'      => __( 'محصولات دارای تصویر ناقص، قیمت نامعتبر، موجودی ناسازگار یا کد کالای تکراری را شناسایی و گزارش کنید.', 'storepilot-catalog-checker' ),
				'version'          => STOREPILOT_CC_VERSION,
				'min_core_version' => STOREPILOT_CC_MIN_CORE,
				'plugin_file'      => STOREPILOT_CC_BASENAME,
				'plugin_slug'      => 'storepilot-catalog-checker',
				'icon'             => 'clipboard-check',
				'capability'       => 'manage_options',
				'is_coming_soon'   => false,
				'requires_wc'      => true,
				'render_callback'  => array( $this, 'render_admin_page' ),
			)
		);
	}

	public function enqueue_assets( string $current_tab, string $current_module ): void {
		if ( 'module' !== $current_tab || 'catalog_checker' !== $current_module ) {
			return;
		}

		wp_enqueue_script(
			'storepilot-catalog-checker-admin',
			STOREPILOT_CC_URL . 'admin/assets/js/catalog-checker.js',
			array(),
			STOREPILOT_CC_VERSION,
			true
		);

		wp_localize_script(
			'storepilot-catalog-checker-admin',
			'storePilotCatalogChecker',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'storepilot_cc_ajax' ),
				'i18n'    => array(
					'working'      => __( 'در حال پردازش...', 'storepilot-catalog-checker' ),
					'networkError' => __( 'خطا در ارتباط با سرور. لطفاً دوباره تلاش کنید.', 'storepilot-catalog-checker' ),
				),
			)
		);
	}

	/**
	 * @param Core                 $core   Core instance.
	 * @param array<string, mixed> $module Module metadata.
	 */
	public function render_admin_page( Core $core, array $module ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'storepilot-catalog-checker' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sub_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'dashboard';
		$base_mod_url = admin_url( 'admin.php?page=storepilot&tab=module&module=catalog_checker' );
		$settings     = Settings::get_all();
		$scan_state   = $this->scan_manager->get_state();
		$counts       = $this->scan_manager->get_catalog_counts();
		$wc_active    = $core->is_woocommerce_active();

		if ( 'settings' === $sub_view ) {
			require STOREPILOT_CC_DIR . 'admin/pages/settings.php';
		} else {
			require STOREPILOT_CC_DIR . 'admin/pages/dashboard.php';
		}
	}

	public function handle_ajax_scan_control(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'storepilot-catalog-checker' ) ), 403 );
		}
		check_ajax_referer( 'storepilot_cc_ajax', 'nonce' );

		$command = isset( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';

		switch ( $command ) {
			case 'start':
			case 'rescan':
				$result = $this->scan_manager->start_scan( 'full' );
				break;
			case 'pause':
				$result = $this->scan_manager->pause_scan();
				break;
			case 'resume':
				$result = $this->scan_manager->resume_scan();
				break;
			case 'cancel':
				$result = $this->scan_manager->cancel_scan();
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'دستور نامعتبر است.', 'storepilot-catalog-checker' ) ), 400 );
				return;
		}

		if ( $result['ok'] ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result, 400 );
	}

	public function handle_ajax_scan_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'storepilot-catalog-checker' ) ), 403 );
		}
		check_ajax_referer( 'storepilot_cc_ajax', 'nonce' );

		$state    = $this->scan_manager->get_state();
		$settings = Settings::get_all();
		$score    = Validation_Rules::compute_catalog_health_score(
			array_merge(
				$state['category_counts'],
				array( 'total_products' => max( 1, absint( $state['scanned_products'] ) ) )
			),
			$settings['weights']
		);

		wp_send_json_success(
			array(
				'state'        => $state,
				'health_score' => $score,
			)
		);
	}

	public function handle_ajax_recheck_product(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'storepilot-catalog-checker' ) ), 403 );
		}
		check_ajax_referer( 'storepilot_cc_ajax', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( $product_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'شناسه محصول معتبر نیست.', 'storepilot-catalog-checker' ) ), 400 );
		}

		$res = $this->checker->check_product( $product_id );
		if ( ! $res['ok'] ) {
			wp_send_json_error( array( 'message' => $res['error'] ?? __( 'بررسی محصول انجام نشد.', 'storepilot-catalog-checker' ) ), 400 );
		}

		$msg = 0 === $res['issues_count']
			? __( 'محصول بررسی شد و هیچ مشکلی یافت نشد. موارد قبلی به‌صورت خودکار بسته شدند.', 'storepilot-catalog-checker' )
			: sprintf(
				/* translators: 1: remaining issues count, 2: resolved count */
				__( 'بررسی محصول انجام شد: %1$d مشکل فعال و %2$d مورد برطرف‌شده.', 'storepilot-catalog-checker' ),
				$res['issues_count'],
				$res['resolved']
			);

		wp_send_json_success(
			array(
				'message'      => $msg,
				'issues_count' => $res['issues_count'],
				'resolved'     => $res['resolved'],
			)
		);
	}
}
