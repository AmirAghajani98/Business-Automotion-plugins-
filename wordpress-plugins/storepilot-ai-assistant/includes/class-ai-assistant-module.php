<?php
/**
 * StorePilot AI Assistant Module Registration Shell (Phase 1 Placeholder).
 *
 * Registers metadata with StorePilot Core without implementing chatbots or AI APIs in Phase 1.
 *
 * @package StorePilot\AIAssistant
 */

declare(strict_types=1);

namespace StorePilot\AIAssistant;

use StorePilot\Core\Core;
use StorePilot\Core\Module_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AI_Assistant_Module {

	private static ?AI_Assistant_Module $instance = null;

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
				'id'               => 'ai_assistant',
				'name'             => __( 'دستیار هوشمند مشتریان', 'storepilot-ai-assistant' ),
				'nav_label'        => __( 'دستیار هوشمند', 'storepilot-ai-assistant' ),
				'description'      => __( 'به مشتریان کمک کنید سریع‌تر محصولات مناسب را پیدا کنند و پاسخ سوالات خود را بگیرند.', 'storepilot-ai-assistant' ),
				'version'          => STOREPILOT_AI_VERSION,
				'min_core_version' => STOREPILOT_AI_MIN_CORE,
				'plugin_file'      => STOREPILOT_AI_BASENAME,
				'plugin_slug'      => 'storepilot-ai-assistant',
				'icon'             => 'message-square',
				'capability'       => 'manage_options',
				'is_coming_soon'   => true,
				'requires_wc'      => true,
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
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'storepilot-ai-assistant' ), 403 );
		}

		require STOREPILOT_AI_DIR . 'admin/pages/placeholder.php';
	}
}
