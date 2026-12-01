<?php
/**
 * Standardized Module Registry Contract for StorePilot.
 *
 * Feature plugins register themselves via the `storepilot_register_modules` action
 * without creating tight file dependencies with Core.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module_Registry {

	/**
	 * Runtime-registered active modules.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $registered = array();

	/**
	 * Built-in catalog definitions so Core can cleanly show missing or inactive
	 * official modules without directly requiring their files.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_catalog(): array {
		$catalog = array(
			'telegram'        => array(
				'id'               => 'telegram',
				'name'             => __( 'اتوماسیون تلگرام فروشگاه', 'storepilot-core' ),
				'nav_label'        => __( 'اتصال به تلگرام', 'storepilot-core' ),
				'description'      => __( 'سفارش‌ها، پرداخت‌ها و هشدارهای موجودی فروشگاه را به‌صورت فوری در تلگرام دریافت کنید.', 'storepilot-core' ),
				'plugin_file'      => 'storepilot-telegram/storepilot-telegram.php',
				'plugin_slug'      => 'storepilot-telegram',
				'icon'             => 'send',
				'min_core_version' => '1.0.0',
				'capability'       => 'manage_options',
				'is_coming_soon'   => false,
				'requires_wc'      => true,
				'phase'            => 1,
			),
			'catalog_checker' => array(
				'id'               => 'catalog_checker',
				'name'             => __( 'بررسی سلامت محصولات', 'storepilot-core' ),
				'nav_label'        => __( 'بررسی سلامت محصولات', 'storepilot-core' ),
				'description'      => __( 'محصولات دارای تصویر ناقص، قیمت نامعتبر، موجودی ناسازگار یا کد کالای تکراری را شناسایی و گزارش کنید.', 'storepilot-core' ),
				'plugin_file'      => 'storepilot-catalog-checker/storepilot-catalog-checker.php',
				'plugin_slug'      => 'storepilot-catalog-checker',
				'icon'             => 'clipboard-check',
				'min_core_version' => '1.1.0',
				'capability'       => 'manage_options',
				'is_coming_soon'   => false,
				'requires_wc'      => true,
				'phase'            => 1,
			),
			'content'      => array(
				'id'               => 'content',
				'name'             => __( 'استودیو محتوا', 'storepilot-core' ),
				'nav_label'        => __( 'استودیو محتوا', 'storepilot-core' ),
				'description'      => __( 'تقویم محتوای شبکه‌های اجتماعی را برنامه‌ریزی کنید و ایده‌های آماده انتشار بسازید.', 'storepilot-core' ),
				'plugin_file'      => 'storepilot-content/storepilot-content.php',
				'plugin_slug'      => 'storepilot-content',
				'icon'             => 'calendar',
				'min_core_version' => '1.0.0',
				'capability'       => 'manage_options',
				'is_coming_soon'   => true,
				'requires_wc'      => false,
				'phase'            => 2,
			),
			'ai_assistant' => array(
				'id'               => 'ai_assistant',
				'name'             => __( 'دستیار هوشمند مشتریان', 'storepilot-core' ),
				'nav_label'        => __( 'دستیار هوشمند', 'storepilot-core' ),
				'description'      => __( 'به مشتریان کمک کنید سریع‌تر محصولات مناسب را پیدا کنند و پاسخ سوالات خود را بگیرند.', 'storepilot-core' ),
				'plugin_file'      => 'storepilot-ai-assistant/storepilot-ai-assistant.php',
				'plugin_slug'      => 'storepilot-ai-assistant',
				'icon'             => 'message-square',
				'min_core_version' => '1.0.0',
				'capability'       => 'manage_options',
				'is_coming_soon'   => true,
				'requires_wc'      => true,
				'phase'            => 3,
			),
		);

		/**
		 * Allow future ecosystem extensions to append catalog entries without modifying Core.
		 *
		 * @param array<string, array<string, mixed>> $catalog Known module catalog.
		 */
		return (array) apply_filters( 'storepilot_module_catalog', $catalog );
	}

	/**
	 * Register a feature module with Core.
	 *
	 * Required keys: id, name, description, version, min_core_version, nav_label, render_callback.
	 *
	 * @param array<string, mixed> $config Module metadata.
	 * @return bool True if registration succeeded, false if invalid.
	 */
	public function register( array $config ): bool {
		$id = isset( $config['id'] ) ? sanitize_key( (string) $config['id'] ) : '';
		if ( '' === $id ) {
			return false;
		}

		$defaults = array(
			'id'               => $id,
			'name'             => '',
			'description'      => '',
			'version'          => '1.0.0',
			'min_core_version' => '1.0.0',
			'nav_label'        => '',
			'icon'             => 'layers',
			'capability'       => 'manage_options',
			'plugin_file'      => '',
			'plugin_slug'      => '',
			'is_coming_soon'   => false,
			'requires_wc'      => false,
			'render_callback'  => null,
			'status_callback'  => null,
		);

		$module = wp_parse_args( $config, $defaults );

		$module['id']               = $id;
		$module['name']             = sanitize_text_field( (string) $module['name'] );
		$module['description']      = sanitize_text_field( (string) $module['description'] );
		$module['version']          = sanitize_text_field( (string) $module['version'] );
		$module['min_core_version'] = sanitize_text_field( (string) $module['min_core_version'] );
		$module['nav_label']        = '' !== $module['nav_label']
			? sanitize_text_field( (string) $module['nav_label'] )
			: $module['name'];
		$module['icon']             = sanitize_key( (string) $module['icon'] );
		$module['capability']       = sanitize_key( (string) $module['capability'] );
		$module['plugin_file']      = sanitize_text_field( (string) $module['plugin_file'] );
		$module['plugin_slug']      = sanitize_key( (string) $module['plugin_slug'] );
		$module['is_coming_soon']   = (bool) $module['is_coming_soon'];
		$module['requires_wc']      = (bool) $module['requires_wc'];

		if ( '' === $module['name'] ) {
			return false;
		}

		if ( ! is_callable( $module['render_callback'] ) ) {
			$module['registration_error'] = __( 'صفحه نمایش این بخش به‌درستی پیکربندی نشده است.', 'storepilot-core' );
		} else {
			$module['registration_error'] = '';
		}

		$this->registered[ $id ] = $module;
		return true;
	}

	/**
	 * Get all actively registered runtime modules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_registered(): array {
		return $this->registered;
	}

	/**
	 * Retrieve a single registered module by ID.
	 *
	 * @param string $id Module ID.
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		$key = sanitize_key( $id );
		return $this->registered[ $key ] ?? null;
	}
}
