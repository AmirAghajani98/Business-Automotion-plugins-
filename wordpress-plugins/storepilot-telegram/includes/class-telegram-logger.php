<?php
/**
 * Telegram Module Logger Bridge.
 *
 * Writes sanitized delivery records into StorePilot Core's unified Activity Log.
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

namespace StorePilot\Telegram;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Telegram_Logger {

	/**
	 * Record a Telegram automation event in Core's unified activity log table.
	 *
	 * @param string   $event_type    Normalized event identifier.
	 * @param string   $status        One of: sent, failed, retrying, info.
	 * @param int|null $object_id     Related WooCommerce order or product ID.
	 * @param int      $attempts      Delivery attempt count.
	 * @param string   $error_summary Short sanitized error summary (no secrets or PII).
	 */
	public function log(
		string $event_type,
		string $status,
		?int $object_id = null,
		int $attempts = 1,
		string $error_summary = ''
	): void {
		if ( ! function_exists( 'storepilot_core' ) ) {
			return;
		}

		storepilot_core()->get_activity_log()->record(
			array(
				'module_id'     => 'telegram',
				'event_type'    => $event_type,
				'object_id'     => $object_id,
				'status'        => $status,
				'attempts'      => $attempts,
				'error_summary' => $error_summary,
			)
		);
	}
}
