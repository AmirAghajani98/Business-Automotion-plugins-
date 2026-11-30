<?php
/**
 * Plugin Name:       StorePilot AI Assistant
 * Plugin URI:        https://storepilot.example.com
 * Description:       دستیار هوشمند مشتریان برای پلتفرم StorePilot — آماده اتصال به هسته مرکزی (فاز ۳).
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            StorePilot Team
 * Text Domain:       storepilot-ai-assistant
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STOREPILOT_AI_VERSION', '0.1.0' );
define( 'STOREPILOT_AI_MIN_CORE', '1.0.0' );
define( 'STOREPILOT_AI_BASENAME', plugin_basename( __FILE__ ) );
define( 'STOREPILOT_AI_DIR', plugin_dir_path( __FILE__ ) );

require_once STOREPILOT_AI_DIR . 'includes/class-ai-assistant-module.php';

add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'storepilot-ai-assistant',
			false,
			dirname( STOREPILOT_AI_BASENAME ) . '/languages'
		);

		if ( ! defined( 'STOREPILOT_CORE_VERSION' ) || ! function_exists( 'storepilot_core' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-warning"><p><strong>%1$s:</strong> %2$s</p></div>',
						esc_html__( 'StorePilot AI Assistant', 'storepilot-ai-assistant' ),
						esc_html__( 'برای استفاده از این بخش، ابتدا افزونه مرکزی StorePilot Core را نصب و فعال کنید.', 'storepilot-ai-assistant' )
					);
				}
			);
			return;
		}

		\StorePilot\AIAssistant\AI_Assistant_Module::instance()->init();
	},
	20
);
