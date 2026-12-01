<?php
/**
 * StorePilot Action Center — Native Core Facade & Admin Controller.
 *
 * Exposed via `storepilot_core()->action_center()` and `StorePilot()->action_center()`.
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

use StorePilot\Core\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Action_Center {

	private Core $core;
	private Issue_Repository $repository;
	private Issue_Validator $validator;
	private Issue_Service $service;
	private Health_Score $health_score;
	private Event_Manager $event_manager;

	public function __construct( Core $core ) {
		$this->core          = $core;
		$this->repository    = new Issue_Repository();
		$this->validator     = new Issue_Validator( $core );
		$this->service       = new Issue_Service( $core, $this->validator, $this->repository );
		$this->health_score  = new Health_Score( $this->repository );
		$this->event_manager = new Event_Manager( $core, $this->service );
	}

	public function register_hooks(): void {
		Issue_Repository::maybe_upgrade();
		$this->event_manager->register_hooks();

		add_action( 'admin_post_storepilot_ac_transition', array( $this, 'handle_single_transition' ) );
		add_action( 'admin_post_storepilot_ac_bulk_action', array( $this, 'handle_bulk_action' ) );
	}

	/**
	 * Public PHP API for modules: `storepilot_core()->action_center()->create_issue( $event )`.
	 *
	 * @param array<string, mixed> $event Standard Action Center event payload.
	 * @return array{ok: bool, action?: string, issue_id?: int, error?: string}
	 */
	public function create_issue( array $event ): array {
		return $this->service->create_issue( $event );
	}

	/**
	 * Public PHP API for modules to resolve an active issue after verification.
	 */
	public function resolve_issue_by_key( string $dedupe_key, string $reason = '', string $source_module = '' ): bool {
		return $this->service->resolve_by_dedupe_key( $dedupe_key, $reason, $source_module );
	}

	public function get_repository(): Issue_Repository {
		return $this->repository;
	}

	public function get_service(): Issue_Service {
		return $this->service;
	}

	public function get_health_score(): Health_Score {
		return $this->health_score;
	}

	/**
	 * Handle single issue status transition POST request.
	 */
	public function handle_single_transition(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما مجوز تغییر وضعیت این مشکل را ندارید.', 'storepilot-core' ), 403 );
		}

		$issue_id = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;
		check_admin_referer( 'storepilot_ac_transition_' . $issue_id );

		$new_status = isset( $_POST['new_status'] ) ? sanitize_key( wp_unslash( $_POST['new_status'] ) ) : '';
		$note       = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';

		$result = $this->service->transition_status( $issue_id, $new_status, $note, get_current_user_id() );

		$this->flash_and_redirect(
			$result['ok'] ? 'success' : 'error',
			$result['message'],
			isset( $_POST['return_detail'] ) ? $issue_id : 0
		);
	}

	/**
	 * Handle bulk issue status transition POST request.
	 */
	public function handle_bulk_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما مجوز انجام عملیات گروهی را ندارید.', 'storepilot-core' ), 403 );
		}

		check_admin_referer( 'storepilot_ac_bulk_action' );

		$bulk_status = isset( $_POST['bulk_status'] ) ? sanitize_key( wp_unslash( $_POST['bulk_status'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_ids   = isset( $_POST['issue_ids'] ) && is_array( $_POST['issue_ids'] ) ? wp_unslash( $_POST['issue_ids'] ) : array();
		$issue_ids = array_map( 'absint', $raw_ids );

		if ( empty( $issue_ids ) ) {
			$this->flash_and_redirect( 'warning', __( 'ابتدا حداقل یک مشکل را انتخاب کنید.', 'storepilot-core' ) );
		}

		$result = $this->service->bulk_transition( $issue_ids, $bulk_status, get_current_user_id() );
		$this->flash_and_redirect( $result['ok'] ? 'success' : 'error', $result['message'] );
	}

	private function flash_and_redirect( string $type, string $message, int $detail_id = 0 ): void {
		set_transient(
			'storepilot_admin_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);

		$url = admin_url( 'admin.php?page=storepilot&tab=action_center' );
		if ( $detail_id > 0 ) {
			$url = add_query_arg( 'issue_id', $detail_id, $url );
		}

		wp_safe_redirect( $url );
		exit;
	}
}
