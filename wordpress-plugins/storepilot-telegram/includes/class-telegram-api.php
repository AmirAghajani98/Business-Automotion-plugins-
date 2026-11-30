<?php
/**
 * Dedicated Telegram Bot API HTTP Client using WordPress HTTP API.
 *
 * Uses `wp_remote_get` / `wp_remote_post` with bounded timeouts and strict token redaction.
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

namespace StorePilot\Telegram;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Telegram_API {

	private const API_BASE        = 'https://api.telegram.org/bot';
	private const REQUEST_TIMEOUT = 8;

	private Telegram_Settings $settings;

	public function __construct( Telegram_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Verify Bot Token using Telegram Bot API `getMe`.
	 *
	 * @return array{ok: bool, retryable: bool, bot_username: string, error: string}
	 */
	public function test_connection(): array {
		$token = $this->settings->get_bot_token();
		if ( '' === $token ) {
			return array(
				'ok'           => false,
				'retryable'    => false,
				'bot_username' => '',
				'error'        => __( 'توکن ربات تلگرام هنوز تنظیم نشده است.', 'storepilot-telegram' ),
			);
		}

		$response = wp_remote_get(
			self::API_BASE . rawurlencode( $token ) . '/getMe',
			array(
				'timeout'   => self::REQUEST_TIMEOUT,
				'sslverify' => true,
			)
		);

		$parsed = $this->parse_response( $response, $token );
		if ( ! $parsed['ok'] ) {
			$this->settings->mark_connection_status( false, '' );
			return array(
				'ok'           => false,
				'retryable'    => $parsed['retryable'],
				'bot_username' => '',
				'error'        => $parsed['error'],
			);
		}

		$username = isset( $parsed['result']['username'] )
			? sanitize_text_field( (string) $parsed['result']['username'] )
			: '';

		$this->settings->mark_connection_status( true, $username );

		return array(
			'ok'           => true,
			'retryable'    => false,
			'bot_username' => $username,
			'error'        => '',
		);
	}

	/**
	 * Send a formatted Persian HTML message via Telegram Bot API `sendMessage`.
	 *
	 * @param string      $message Formatted HTML message body.
	 * @param string|null $chat_id Optional override Chat ID (defaults to saved Chat ID).
	 * @return array{ok: bool, retryable: bool, error: string}
	 */
	public function send_message( string $message, ?string $chat_id = null ): array {
		$token          = $this->settings->get_bot_token();
		$target_chat_id = null !== $chat_id ? trim( $chat_id ) : $this->settings->get_chat_id();

		if ( '' === $token ) {
			return array(
				'ok'        => false,
				'retryable' => false,
				'error'     => __( 'توکن ربات تلگرام تنظیم نشده است.', 'storepilot-telegram' ),
			);
		}

		if ( '' === $target_chat_id ) {
			return array(
				'ok'        => false,
				'retryable' => false,
				'error'     => __( 'شناسه چت (Chat ID) تنظیم نشده است.', 'storepilot-telegram' ),
			);
		}

		$payload = array(
			'chat_id'                  => $target_chat_id,
			'text'                     => mb_substr( $message, 0, 4090 ),
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);

		$response = wp_remote_post(
			self::API_BASE . rawurlencode( $token ) . '/sendMessage',
			array(
				'timeout'   => self::REQUEST_TIMEOUT,
				'sslverify' => true,
				'headers'   => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'      => wp_json_encode( $payload ),
			)
		);

		$parsed = $this->parse_response( $response, $token );
		return array(
			'ok'        => $parsed['ok'],
			'retryable' => $parsed['retryable'],
			'error'     => $parsed['error'],
		);
	}

	/**
	 * Validate HTTP transport & Telegram API JSON payloads while strictly redacting secrets.
	 *
	 * @param array<string, mixed>|\WP_Error $response WordPress HTTP response.
	 * @param string                         $token    Secret token to redact from any error string.
	 * @return array{ok: bool, retryable: bool, result: array<string, mixed>, error: string}
	 */
	private function parse_response( $response, string $token ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'        => false,
				'retryable' => true,
				'result'    => array(),
				'error'     => $this->redact_secret(
					sprintf(
						/* translators: %s: transport error message */
						__( 'خطا در برقراری ارتباط با سرور تلگرام: %s', 'storepilot-telegram' ),
						$response->get_error_message()
					),
					$token
				),
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$decoded     = json_decode( $raw_body, true );

		if ( ! is_array( $decoded ) ) {
			return array(
				'ok'        => false,
				'retryable' => $status_code >= 500 || 0 === $status_code,
				'result'    => array(),
				'error'     => sprintf(
					/* translators: %d: HTTP status code */
					__( 'پاسخ نامعتبر از تلگرام دریافت شد (کد وضعیت %d).', 'storepilot-telegram' ),
					$status_code
				),
			);
		}

		if ( empty( $decoded['ok'] ) ) {
			$api_desc  = isset( $decoded['description'] ) ? (string) $decoded['description'] : __( 'خطای نامشخص تلگرام', 'storepilot-telegram' );
			$retryable = ( 429 === $status_code || $status_code >= 500 );
			return array(
				'ok'        => false,
				'retryable' => $retryable,
				'result'    => array(),
				'error'     => $this->redact_secret( $this->humanize_telegram_error( $status_code, $api_desc ), $token ),
			);
		}

		return array(
			'ok'        => true,
			'retryable' => false,
			'result'    => is_array( $decoded['result'] ?? null ) ? $decoded['result'] : array(),
			'error'     => '',
		);
	}

	private function humanize_telegram_error( int $code, string $description ): string {
		$lower = strtolower( $description );
		if ( 401 === $code || false !== strpos( $lower, 'unauthorized' ) ) {
			return __( 'توکن ربات نامعتبر است. لطفاً توکن دریافتی از BotFather را دوباره بررسی کنید.', 'storepilot-telegram' );
		}
		if ( false !== strpos( $lower, 'chat not found' ) ) {
			return __( 'چت مورد نظر پیدا نشد. ابتدا ربات را در تلگرام استارت (/start) کنید و شناسه چت را بررسی نمایید.', 'storepilot-telegram' );
		}
		if ( false !== strpos( $lower, 'bot was blocked' ) ) {
			return __( 'ربات توسط کاربر مسدود شده است. لطفاً در تلگرام ربات را از حالت مسدود خارج کنید.', 'storepilot-telegram' );
		}
		if ( 429 === $code ) {
			return __( 'تعداد درخواست‌های تلگرام موقتاً به سقف مجاز رسیده است. ارسال مجدد زمان‌بندی می‌شود.', 'storepilot-telegram' );
		}
		return sprintf(
			/* translators: 1: HTTP code, 2: error text */
			__( 'خطای تلگرام (%1$d): %2$s', 'storepilot-telegram' ),
			$code,
			sanitize_text_field( $description )
		);
	}

	private function redact_secret( string $text, string $token ): string {
		if ( '' !== $token ) {
			$text = str_replace( $token, '[REDACTED]', $text );
			$text = str_replace( rawurlencode( $token ), '[REDACTED]', $text );
		}
		return (string) preg_replace( '/\b\d{6,15}:[A-Za-z0-9_-]{20,}\b/', '[REDACTED]', $text );
	}
}
