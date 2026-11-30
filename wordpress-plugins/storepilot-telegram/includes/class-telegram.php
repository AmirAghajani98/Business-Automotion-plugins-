<?php
/**
 * Main StorePilot Telegram Module Controller.
 *
 * Registers itself with StorePilot Core via `storepilot_register_modules`, handles
 * secure settings save & AJAX test endpoints, and renders the Telegram dashboard view.
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

namespace StorePilot\Telegram;

use StorePilot\Core\Core;
use StorePilot\Core\Module_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Telegram {

	private static ?Telegram $instance = null;

	private Telegram_Settings $settings;
	private Telegram_API $api;
	private Telegram_Logger $logger;
	private Telegram_Notifications $notifications;
	private Telegram_Events $events;
	private bool $initialized = false;

	private function __construct() {
		$this->settings      = new Telegram_Settings();
		$this->api           = new Telegram_API( $this->settings );
		$this->logger        = new Telegram_Logger();
		$this->notifications = new Telegram_Notifications( $this->api, $this->logger );
		$this->events        = new Telegram_Events( $this->settings, $this->notifications );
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
		add_action( 'admin_post_storepilot_telegram_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'wp_ajax_storepilot_telegram_test_connection', array( $this, 'handle_ajax_test_connection' ) );
		add_action( 'wp_ajax_storepilot_telegram_send_test', array( $this, 'handle_ajax_send_test' ) );

		$this->notifications->register_hooks();
		$this->events->register_hooks();
	}

	/**
	 * Register Telegram Automation module via StorePilot Core standardized contract.
	 */
	public function register_with_core( Module_Registry $registry ): void {
		$registry->register(
			array(
				'id'               => 'telegram',
				'name'             => __( 'اتوماسیون تلگرام فروشگاه', 'storepilot-telegram' ),
				'nav_label'        => __( 'اتصال به تلگرام', 'storepilot-telegram' ),
				'description'      => __( 'سفارش‌ها، پرداخت‌ها و هشدارهای موجودی فروشگاه را به‌صورت فوری در تلگرام دریافت کنید.', 'storepilot-telegram' ),
				'version'          => STOREPILOT_TELEGRAM_VERSION,
				'min_core_version' => STOREPILOT_TELEGRAM_MIN_CORE,
				'plugin_file'      => STOREPILOT_TELEGRAM_BASENAME,
				'plugin_slug'      => 'storepilot-telegram',
				'icon'             => 'send',
				'capability'       => 'manage_options',
				'is_coming_soon'   => false,
				'requires_wc'      => true,
				'render_callback'  => array( $this, 'render_admin_page' ),
			)
		);
	}

	/**
	 * Load Telegram admin JS exclusively when the Telegram module tab is open.
	 * Never localizes any bot token or sensitive credential.
	 */
	public function enqueue_assets( string $current_tab, string $current_module ): void {
		if ( 'module' !== $current_tab || 'telegram' !== $current_module ) {
			return;
		}

		wp_enqueue_script(
			'storepilot-telegram-admin',
			STOREPILOT_TELEGRAM_URL . 'admin/assets/js/telegram-admin.js',
			array(),
			STOREPILOT_TELEGRAM_VERSION,
			true
		);

		wp_localize_script(
			'storepilot-telegram-admin',
			'storePilotTelegram',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'storepilot_telegram_ajax' ),
				'i18n'    => array(
					'testing'      => __( 'در حال بررسی اتصال...', 'storepilot-telegram' ),
					'sending'      => __( 'در حال ارسال پیام آزمایشی...', 'storepilot-telegram' ),
					'networkError' => __( 'خطای شبکه رخ داد. لطفاً دوباره تلاش کنید.', 'storepilot-telegram' ),
				),
			)
		);
	}

	/**
	 * Render Telegram module view inside StorePilot Core's unified dashboard shell.
	 *
	 * @param Core                 $core   Core instance.
	 * @param array<string, mixed> $module Module metadata.
	 */
	public function render_admin_page( Core $core, array $module ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'storepilot-telegram' ), 403 );
		}

		$view_settings     = $this->settings->get_public_view();
		$event_definitions = Telegram_Settings::get_event_definitions();
		$wc_active         = $core->is_woocommerce_active();

		require STOREPILOT_TELEGRAM_DIR . 'admin/pages/settings.php';
	}

	/**
	 * Handle settings POST submission with capability and nonce enforcement.
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما مجوز تغییر تنظیمات تلگرام را ندارید.', 'storepilot-telegram' ), 403 );
		}
		check_admin_referer( 'storepilot_telegram_save_settings' );

		$result = $this->settings->save_from_post( $_POST );

		set_transient(
			'storepilot_admin_flash_' . get_current_user_id(),
			array(
				'type'    => $result['ok'] ? 'success' : 'error',
				'message' => $result['message'],
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=storepilot&tab=module&module=telegram' ) );
		exit;
	}

	/**
	 * AJAX handler: Test Telegram Bot connection (`getMe`).
	 */
	public function handle_ajax_test_connection(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'storepilot-telegram' ) ), 403 );
		}
		check_ajax_referer( 'storepilot_telegram_ajax', 'nonce' );

		$res = $this->api->test_connection();
		if ( $res['ok'] ) {
			$this->logger->log( 'test_connection', 'sent', null, 1, '' );
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %s: Telegram bot username */
						__( 'اتصال با ربات @%s با موفقیت تایید شد.', 'storepilot-telegram' ),
						$res['bot_username']
					),
				)
			);
		}

		$this->logger->log( 'test_connection', 'failed', null, 1, $res['error'] );
		wp_send_json_error( array( 'message' => $res['error'] ), 400 );
	}

	/**
	 * AJAX handler: Send Persian test message to configured Chat ID.
	 */
	public function handle_ajax_send_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'storepilot-telegram' ) ), 403 );
		}
		check_ajax_referer( 'storepilot_telegram_ajax', 'nonce' );

		$message = $this->notifications->format_test_message();
		$res     = $this->api->send_message( $message );

		if ( $res['ok'] ) {
			$this->logger->log( 'test_message', 'sent', null, 1, '' );
			wp_send_json_success(
				array(
					'message' => __( 'پیام آزمایشی با موفقیت به تلگرام ارسال شد.', 'storepilot-telegram' ),
				)
			);
		}

		$this->logger->log( 'test_message', 'failed', null, 1, $res['error'] );
		wp_send_json_error( array( 'message' => $res['error'] ), 400 );
	}
}
