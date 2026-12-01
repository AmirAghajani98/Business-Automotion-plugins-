<?php
/**
 * Issue Service — Deduplication, Lifecycle Transitions & Verified Auto-Resolution.
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

use StorePilot\Core\Core;
use StorePilot\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Issue_Service {

	private Core $core;
	private Issue_Validator $validator;
	private Issue_Repository $repository;

	public function __construct( Core $core, Issue_Validator $validator, Issue_Repository $repository ) {
		$this->core       = $core;
		$this->validator  = $validator;
		$this->repository = $repository;
	}

	/**
	 * Ingest a structured event and create, update, or reopen an Action Center issue.
	 *
	 * @param array<string, mixed> $event Event payload following the standard contract.
	 * @return array{ok: bool, action?: string, issue_id?: int, error?: string}
	 */
	public function create_issue( array $event ): array {
		$settings = Settings::get_all();
		if ( empty( $settings['ac_enabled'] ) ) {
			return array(
				'ok'     => true,
				'action' => 'ignored_disabled',
			);
		}

		$validated = $this->validator->validate_event( $event );
		if ( ! $validated['ok'] || empty( $validated['data'] ) ) {
			$error = (string) ( $validated['error'] ?? 'Invalid event payload.' );
			$this->core->get_activity_log()->record(
				array(
					'module_id'     => 'action_center',
					'event_type'    => 'invalid_event',
					'status'        => 'failed',
					'attempts'      => 1,
					'error_summary' => $error,
				)
			);
			return array(
				'ok'    => false,
				'error' => $error,
			);
		}

		$data     = $validated['data'];
		$severity = (string) $data['severity'];
		$enabled_severities = is_array( $settings['ac_enabled_severities'] ?? null )
			? $settings['ac_enabled_severities']
			: array( 'critical' => true, 'warning' => true, 'info' => true );

		if ( empty( $enabled_severities[ $severity ] ) ) {
			return array(
				'ok'     => true,
				'action' => 'ignored_severity',
			);
		}

		$existing = $this->repository->find_by_dedupe_key( (string) $data['dedupe_key'] );
		$now      = current_time( 'mysql' );

		if ( null === $existing ) {
			$id = $this->repository->insert_issue( $data );
			if ( false === $id ) {
				$this->log_db_error( 'insert_issue_failed', 'Failed to insert Action Center issue.' );
				return array(
					'ok'    => false,
					'error' => 'Database error while creating issue.',
				);
			}

			$this->repository->insert_log(
				array(
					'issue_id'        => $id,
					'action'          => 'created',
					'previous_status' => '',
					'new_status'      => Issue_Lifecycle::STATUS_OPEN,
					'description'     => __( 'مشکل توسط ماژول شناسایی و ثبت شد.', 'storepilot-core' ),
					'user_id'         => 0,
				)
			);

			return array(
				'ok'       => true,
				'action'   => 'created',
				'issue_id' => $id,
			);
		}

		$existing_id     = (int) $existing['id'];
		$existing_status = (string) $existing['status'];

		// Case 1: Active issue (open / in_progress) -> update last_seen without duplicating.
		if ( Issue_Lifecycle::is_active_status( $existing_status ) ) {
			$this->repository->update_issue(
				$existing_id,
				array(
					'severity'           => $data['severity'],
					'title'              => $data['title'],
					'message'            => $data['message'],
					'recommended_action' => $data['recommended_action'],
					'action_url'         => $data['action_url'],
					'metadata'           => $data['metadata'],
					'last_seen'          => $now,
				)
			);

			return array(
				'ok'       => true,
				'action'   => 'updated_last_seen',
				'issue_id' => $existing_id,
			);
		}

		// Case 2: Previously resolved issue detected again -> reopen and record audit log.
		if ( Issue_Lifecycle::STATUS_RESOLVED === $existing_status ) {
			$this->repository->update_issue(
				$existing_id,
				array(
					'status'             => Issue_Lifecycle::STATUS_OPEN,
					'severity'           => $data['severity'],
					'title'              => $data['title'],
					'message'            => $data['message'],
					'recommended_action' => $data['recommended_action'],
					'action_url'         => $data['action_url'],
					'metadata'           => $data['metadata'],
					'last_seen'          => $now,
					'resolved_at'        => null,
				)
			);

			$this->repository->insert_log(
				array(
					'issue_id'        => $existing_id,
					'action'          => 'reopened_detected',
					'previous_status' => Issue_Lifecycle::STATUS_RESOLVED,
					'new_status'      => Issue_Lifecycle::STATUS_OPEN,
					'description'     => __( 'این مشکل در بررسی مجدد دوباره مشاهده شد و به‌صورت خودکار بازگشایی گردید.', 'storepilot-core' ),
					'user_id'         => 0,
				)
			);

			return array(
				'ok'       => true,
				'action'   => 'reopened',
				'issue_id' => $existing_id,
			);
		}

		// Case 3: Dismissed issue -> respect dismissal unless explicitly forced by policy.
		if ( ! empty( $data['force_reopen'] ) ) {
			$this->repository->update_issue(
				$existing_id,
				array(
					'status'       => Issue_Lifecycle::STATUS_OPEN,
					'last_seen'    => $now,
					'dismissed_at' => null,
				)
			);
			$this->repository->insert_log(
				array(
					'issue_id'        => $existing_id,
					'action'          => 'reopened_policy',
					'previous_status' => Issue_Lifecycle::STATUS_DISMISSED,
					'new_status'      => Issue_Lifecycle::STATUS_OPEN,
					'description'     => __( 'بازگشایی مجدد بر اساس سیاست ماژول منبع.', 'storepilot-core' ),
					'user_id'         => 0,
				)
			);
			return array(
				'ok'       => true,
				'action'   => 'reopened',
				'issue_id' => $existing_id,
			);
		}

		$this->repository->update_issue(
			$existing_id,
			array(
				'last_seen' => $now,
			)
		);

		return array(
			'ok'       => true,
			'action'   => 'kept_dismissed',
			'issue_id' => $existing_id,
		);
	}

	/**
	 * Automatically resolve an active issue after a module verifies the underlying problem is fixed.
	 * Preserves issue record and appends audit log.
	 */
	public function resolve_by_dedupe_key( string $dedupe_key, string $reason = '', string $source_module = '' ): bool {
		$dedupe_key = sanitize_text_field( $dedupe_key );
		$issue      = $this->repository->find_by_dedupe_key( $dedupe_key );
		if ( null === $issue ) {
			return false;
		}

		if ( '' !== $source_module && $issue['source_module'] !== sanitize_key( $source_module ) ) {
			return false;
		}

		$current_status = (string) $issue['status'];
		if ( ! Issue_Lifecycle::is_active_status( $current_status ) ) {
			return false;
		}

		$now = current_time( 'mysql' );
		$ok  = $this->repository->update_issue(
			(int) $issue['id'],
			array(
				'status'      => Issue_Lifecycle::STATUS_RESOLVED,
				'resolved_at' => $now,
			)
		);

		if ( $ok ) {
			$this->repository->insert_log(
				array(
					'issue_id'        => (int) $issue['id'],
					'action'          => 'auto_resolved',
					'previous_status' => $current_status,
					'new_status'      => Issue_Lifecycle::STATUS_RESOLVED,
					'description'     => '' !== $reason
						? sanitize_text_field( $reason )
						: __( 'در بررسی مجدد تایید شد که مشکل برطرف شده است.', 'storepilot-core' ),
					'user_id'         => 0,
				)
			);
		}

		return $ok;
	}

	/**
	 * Manual administrator status transition with full audit trail.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function transition_status( int $issue_id, string $new_status, string $note = '', int $user_id = 0 ): array {
		if ( ! Issue_Lifecycle::is_valid_status( $new_status ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'وضعیت انتخاب‌شده معتبر نیست.', 'storepilot-core' ),
			);
		}

		$issue = $this->repository->find_by_id( $issue_id );
		if ( null === $issue ) {
			return array(
				'ok'      => false,
				'message' => __( 'مشکل مورد نظر یافت نشد.', 'storepilot-core' ),
			);
		}

		$prev = (string) $issue['status'];
		if ( $prev === $new_status ) {
			return array(
				'ok'      => true,
				'message' => __( 'وضعیت این مورد تغییری نکرد.', 'storepilot-core' ),
			);
		}

		$now    = current_time( 'mysql' );
		$update = array( 'status' => $new_status );

		if ( Issue_Lifecycle::STATUS_RESOLVED === $new_status ) {
			$update['resolved_at'] = $now;
		} elseif ( Issue_Lifecycle::STATUS_DISMISSED === $new_status ) {
			$update['dismissed_at'] = $now;
		} elseif ( Issue_Lifecycle::STATUS_OPEN === $new_status ) {
			$update['resolved_at']  = null;
			$update['dismissed_at'] = null;
		}

		$saved = $this->repository->update_issue( $issue_id, $update );
		if ( ! $saved ) {
			return array(
				'ok'      => false,
				'message' => __( 'خطا در به‌روزرسانی وضعیت مشکل.', 'storepilot-core' ),
			);
		}

		$action_name = Issue_Lifecycle::STATUS_OPEN === $new_status ? 'reopened' : 'status_' . $new_status;
		$desc        = '' !== trim( $note )
			? sanitize_text_field( $note )
			: sprintf(
				/* translators: 1: previous status, 2: new status */
				__( 'تغییر وضعیت از «%1$s» به «%2$s» توسط مدیر فروشگاه.', 'storepilot-core' ),
				Issue_Lifecycle::get_status_label( $prev ),
				Issue_Lifecycle::get_status_label( $new_status )
			);

		$this->repository->insert_log(
			array(
				'issue_id'        => $issue_id,
				'action'          => $action_name,
				'previous_status' => $prev,
				'new_status'      => $new_status,
				'description'     => $desc,
				'user_id'         => $user_id > 0 ? $user_id : get_current_user_id(),
			)
		);

		return array(
			'ok'      => true,
			'message' => sprintf(
				/* translators: %s: new status label */
				__( 'وضعیت مشکل به «%s» تغییر یافت.', 'storepilot-core' ),
				Issue_Lifecycle::get_status_label( $new_status )
			),
		);
	}

	/**
	 * Apply a bulk status transition across multiple validated issue IDs.
	 *
	 * @param array<int, int|string> $issue_ids List of issue IDs.
	 * @return array{ok: bool, updated: int, message: string}
	 */
	public function bulk_transition( array $issue_ids, string $new_status, int $user_id = 0 ): array {
		if ( ! Issue_Lifecycle::is_valid_status( $new_status ) ) {
			return array(
				'ok'      => false,
				'updated' => 0,
				'message' => __( 'عملیات گروهی معتبر نیست.', 'storepilot-core' ),
			);
		}

		$updated = 0;
		foreach ( array_slice( $issue_ids, 0, 100 ) as $raw_id ) {
			$id = absint( $raw_id );
			if ( $id <= 0 ) {
				continue;
			}
			$res = $this->transition_status( $id, $new_status, '', $user_id );
			if ( $res['ok'] ) {
				++$updated;
			}
		}

		return array(
			'ok'      => $updated > 0,
			'updated' => $updated,
			'message' => sprintf(
				/* translators: 1: updated count, 2: status label */
				__( 'وضعیت %1$d مورد به «%2$s» تغییر یافت.', 'storepilot-core' ),
				$updated,
				Issue_Lifecycle::get_status_label( $new_status )
			),
		);
	}

	private function log_db_error( string $event_type, string $summary ): void {
		$this->core->get_activity_log()->record(
			array(
				'module_id'     => 'action_center',
				'event_type'    => $event_type,
				'status'        => 'failed',
				'attempts'      => 1,
				'error_summary' => $summary,
			)
		);
	}
}
