<?php
/**
 * StorePilot Content Module Registration Shell (Phase 1 Placeholder).
 *
 * Registers metadata with StorePilot Core without implementing AI or content generation in Phase 1.
 *
 * @package StorePilot\Content
 */

declare(strict_types=1);

namespace StorePilot\Content;

use StorePilot\Core\Core;
use StorePilot\Core\Module_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Content_Module {

	private static ?Content_Module $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'storepilot_register_modules', array( $this, 'register_with_core' ), 10, 1 );
	}

	public function register_with_core( Module_Registry $registry ): void {
		$registry->register(
			array(
				'id'               => 'content',
				'name'             => __( 'استودیو محتوا', 'storepilot-content' ),
				'nav_label'        => __( 'استودیو محتوا', 'storepilot-content' ),
				'description'      => __( 'تقویم محتوای شبکه‌های اجتماعی را برنامه‌ریزی کنید و ایده‌های آماده انتشار بسازید.', 'storepilot-content' ),
				'version'          => STOREPILOT_CONTENT_VERSION,
				'min_core_version' => STOREPILOT_CONTENT_MIN_CORE,
				'plugin_file'      => STOREPILOT_CONTENT_BASENAME,
				'plugin_slug'      => 'storepilot-content',
				'icon'             => 'calendar',
				'capability'       => 'manage_options',
				'is_coming_soon'   => true,
				'requires_wc'      => false,
				'render_callback'  => array( $this, 'render_placeholder_page' ),
			)
		);
	}

	/**
	 * @param Core                 $core   Core instance.
	 * @param array<string, mixed> $module Module metadata.
	 */
	public function render_placeholder_page( Core $core, array $module ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'storepilot-content' ), 403 );
		}

		require STOREPILOT_CONTENT_DIR . 'admin/pages/placeholder.php';
	}
}
