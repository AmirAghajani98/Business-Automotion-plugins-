<?php
/**
 * Event & Issue Payload Validator for StorePilot Action Center.
 *
 * Strictly validates, sanitizes, and authorizes incoming events from any module
 * before they reach the Issue Repository.
 *
 * @package StorePilot\Core\ActionCenter
 */

declare(strict_types=1);

namespace StorePilot\Core\ActionCenter;

use StorePilot\Core\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Issue_Validator {

	public const ALLOWED_SEVERITIES = array( 'critical', 'warning', 'info' );
	public const ALLOWED_OBJECT_TYPES = array( 'product', 'variation', 'order', 'store', 'module', 'setting', 'system' );

	private Core $core;

	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * Validate and normalize an incoming Action Center event payload.
	 *
	 * @param array<string, mixed> $raw Raw event array.
	 * @return array{ok: bool, data?: array<string, mixed>, error?: string}
	 */
	public function validate_event( array $raw ): array {
		$event_key = isset( $raw['event'] ) ? sanitize_text_field( (string) $raw['event'] ) : '';
		$event_key = (string) preg_replace( '/[^a-zA-Z0-9._-]/', '', $event_key );
		if ( '' === $event_key || strlen( $event_key ) > 100 ) {
			return array(
				'ok'    => false,
				'error' => 'Invalid or missing event key.',
			);
		}

		$source = isset( $raw['source'] ) ? sanitize_key( (string) $raw['source'] ) : '';
		if ( '' === $source || ! $this->is_authorized_source( $source ) ) {
			return array(
				'ok'    => false,
				'error' => 'Unauthorized or unrecognized source module.',
			);
		}

		$severity = isset( $raw['severity'] ) ? sanitize_key( (string) $raw['severity'] ) : 'warning';
		if ( ! in_array( $severity, self::ALLOWED_SEVERITIES, true ) ) {
			return array(
				'ok'    => false,
				'error' => 'Invalid severity level.',
			);
		}

		$object_type = isset( $raw['object_type'] ) ? sanitize_key( (string) $raw['object_type'] ) : 'store';
		if ( ! in_array( $object_type, self::ALLOWED_OBJECT_TYPES, true ) ) {
			return array(
				'ok'    => false,
				'error' => 'Unsupported object_type.',
			);
		}

		$object_id = null;
		if ( isset( $raw['object_id'] ) && null !== $raw['object_id'] && '' !== $raw['object_id'] ) {
			if ( ! is_numeric( $raw['object_id'] ) || (int) $raw['object_id'] <= 0 ) {
				return array(
					'ok'    => false,
					'error' => 'Invalid object_id; must be a positive integer.',
				);
			}
			$object_id = absint( $raw['object_id'] );
		}

		// Object-bound events require a valid positive object_id.
		if ( in_array( $object_type, array( 'product', 'variation', 'order' ), true ) ) {
			if ( null === $object_id || $object_id <= 0 ) {
				return array(
					'ok'    => false,
					'error' => 'Object-bound events require a valid positive object_id.',
				);
			}
			if ( ! $this->object_exists( $object_type, $object_id ) ) {
				return array(
					'ok'    => false,
					'error' => 'Referenced object does not exist.',
				);
			}
		}

		$title = isset( $raw['title'] ) ? trim( wp_strip_all_tags( (string) $raw['title'] ) ) : '';
		if ( '' === $title ) {
			return array(
				'ok'    => false,
				'error' => 'Event title is required.',
			);
		}

		$message            = isset( $raw['message'] ) ? trim( wp_strip_all_tags( (string) $raw['message'] ) ) : '';
		$recommended_action = isset( $raw['recommended_action'] ) ? trim( wp_strip_all_tags( (string) $raw['recommended_action'] ) ) : '';
		$action_url         = $this->sanitize_action_url( isset( $raw['action_url'] ) ? (string) $raw['action_url'] : '' );

		$dedupe_key = isset( $raw['dedupe_key'] ) ? sanitize_text_field( (string) $raw['dedupe_key'] ) : '';
		$dedupe_key = (string) preg_replace( '/[^a-zA-Z0-9._:-]/', '_', $dedupe_key );
		if ( '' === $dedupe_key ) {
			$dedupe_key = sprintf(
				'%s_%s_%s_%d',
				$source,
				str_replace( '.', '_', $event_key ),
				$object_type,
				$object_id ?? 0
			);
		}
		$dedupe_key = substr( $dedupe_key, 0, 190 );

		$metadata = $this->sanitize_metadata( $raw['metadata'] ?? array() );

		return array(
			'ok'   => true,
			'data' => array(
				'event_key'          => $event_key,
				'source_module'      => $source,
				'severity'           => $severity,
				'object_type'        => $object_type,
				'object_id'          => $object_id,
				'title'              => mb_substr( $title, 0, 200 ),
				'message'            => mb_substr( $message, 0, 2000 ),
				'recommended_action' => mb_substr( $recommended_action, 0, 500 ),
				'action_url'         => $action_url,
				'dedupe_key'         => $dedupe_key,
				'metadata'           => $metadata,
				'force_reopen'       => ! empty( $raw['force_reopen'] ),
			),
		);
	}

	/**
	 * Verify source module is authorized (Core, catalog module, registered module, or explicitly allowlisted).
	 */
	public function is_authorized_source( string $source ): bool {
		$built_in   = array( 'core', 'action_center', 'telegram', 'catalog_checker', 'content', 'ai_assistant', 'sync_monitor', 'profit_monitor', 'procurement_manager' );
		$registered = array_keys( $this->core->get_registry()->get_registered() );
		$catalog    = array_keys( $this->core->get_registry()->get_catalog() );

		$allowed = array_unique( array_merge( $built_in, $registered, $catalog ) );
		/**
		 * Filter authorized module source identifiers for Action Center events.
		 *
		 * @param array<int, string> $allowed Authorized source slugs.
		 */
		$allowed = (array) apply_filters( 'storepilot_allowed_event_sources', $allowed );

		return in_array( $source, $allowed, true );
	}

	/**
	 * Confirm referenced WooCommerce object exists (supports HPOS for orders and WC product APIs).
	 */
	private function object_exists( string $object_type, int $object_id ): bool {
		if ( 'product' === $object_type || 'variation' === $object_type ) {
			if ( function_exists( 'wc_get_product' ) ) {
				return false !== wc_get_product( $object_id );
			}
			$post = get_post( $object_id );
			return $post instanceof \WP_Post && in_array( $post->post_type, array( 'product', 'product_variation' ), true );
		}

		if ( 'order' === $object_type ) {
			if ( function_exists( 'wc_get_order' ) ) {
				return false !== wc_get_order( $object_id );
			}
			$post = get_post( $object_id );
			return $post instanceof \WP_Post;
		}

		return true;
	}

	/**
	 * Permit only safe WordPress admin relative paths or validated same-origin HTTPS/HTTP URLs.
	 */
	private function sanitize_action_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		// Block dangerous URL schemes immediately.
		if ( preg_match( '/^\s*(javascript|data|vbscript):/i', $url ) ) {
			return '';
		}

		// Allow safe relative wp-admin paths.
		if ( 0 === strpos( $url, '/wp-admin/' ) || 0 === strpos( $url, 'post.php' ) || 0 === strpos( $url, 'admin.php' ) ) {
			return esc_url_raw( $url );
		}

		$validated = wp_http_validate_url( $url );
		if ( is_string( $validated ) ) {
			return esc_url_raw( $validated );
		}

		return '';
	}

	/**
	 * Sanitize metadata recursively, stripping sensitive keys and capping total payload size.
	 *
	 * @param mixed $metadata Raw metadata.
	 * @return array<string, mixed>
	 */
	private function sanitize_metadata( $metadata ): array {
		if ( ! is_array( $metadata ) ) {
			return array();
		}

		$blocked_keys = array( 'token', 'bot_token', 'password', 'secret', 'api_key', 'authorization', 'cookie' );
		$clean        = array();
		$count        = 0;

		foreach ( $metadata as $k => $v ) {
			if ( $count >= 25 ) {
				break;
			}
			$key = sanitize_key( (string) $k );
			if ( '' === $key || in_array( $key, $blocked_keys, true ) ) {
				continue;
			}

			if ( is_scalar( $v ) ) {
				$clean[ $key ] = is_bool( $v ) || is_int( $v ) || is_float( $v )
					? $v
					: mb_substr( sanitize_text_field( (string) $v ), 0, 240 );
				++$count;
			} elseif ( is_array( $v ) ) {
				$sub = array();
				foreach ( array_slice( $v, 0, 10 ) as $sk => $sv ) {
					if ( is_scalar( $sv ) ) {
						$sub[ sanitize_key( (string) $sk ) ] = mb_substr( sanitize_text_field( (string) $sv ), 0, 120 );
					}
				}
				$clean[ $key ] = $sub;
				++$count;
			}
		}

		return $clean;
	}
}
