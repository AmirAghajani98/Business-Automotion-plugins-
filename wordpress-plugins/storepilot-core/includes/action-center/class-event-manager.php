<?php
/**
 * WordPress Hook Listener for StorePilot Action Center Events.
 *
 * Allows any StorePilot module to emit events via `do_action( 'storepilot_event', $event )`
 * or resolve verified issues via `do_action( 'storepilot_resolve_event', $dedupe_key, $reason, $source )`
 * with full validation and fault isolation.
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

use StorePilot\Core\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Event_Manager {

	private Core $core;
	private Issue_Service $service;

	public function __construct( Core $core, Issue_Service $service ) {
		$this->core    = $core;
		$this->service = $service;
	}

	public function register_hooks(): void {
		add_action( 'storepilot_event', array( $this, 'handle_incoming_event' ), 10, 1 );
		add_action( 'storepilot_resolve_event', array( $this, 'handle_resolve_event' ), 10, 3 );
	}

	/**
	 * Safely ingest an event emitted via `do_action( 'storepilot_event', $event )`.
	 *
	 * @param mixed $event Event payload array.
	 */
	public function handle_incoming_event( $event ): void {
		if ( ! is_array( $event ) ) {
			$this->core->get_activity_log()->record(
				array(
					'module_id'     => 'action_center',
					'event_type'    => 'invalid_event',
					'status'        => 'failed',
					'attempts'      => 1,
					'error_summary' => 'storepilot_event received non-array payload.',
				)
			);
			return;
		}

		try {
			$this->service->create_issue( $event );
		} catch ( \Throwable $e ) {
			$this->core->get_activity_log()->record(
				array(
					'module_id'     => 'action_center',
					'event_type'    => 'event_ingestion_error',
					'status'        => 'failed',
					'attempts'      => 1,
					'error_summary' => 'Unexpected error while processing storepilot_event.',
				)
			);
		}
	}

	/**
	 * Safely handle verified issue resolution triggered by a source module.
	 */
	public function handle_resolve_event( string $dedupe_key, string $reason = '', string $source_module = '' ): void {
		try {
			$this->service->resolve_by_dedupe_key( $dedupe_key, $reason, $source_module );
		} catch ( \Throwable $e ) {
			$this->core->get_activity_log()->record(
				array(
					'module_id'     => 'action_center',
					'event_type'    => 'event_resolve_error',
					'status'        => 'failed',
					'attempts'      => 1,
					'error_summary' => 'Unexpected error while resolving Action Center issue.',
				)
			);
		}
	}
}
