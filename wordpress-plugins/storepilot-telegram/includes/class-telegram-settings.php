<?php
/**
 * Secure Telegram Settings & Credential Storage.
 *
 * - Supports wp-config.php constant override (`STOREPILOT_TELEGRAM_BOT_TOKEN`).
 * - Encrypts saved bot token at rest with AES-256-GCM (or AES-256-CBC + HMAC fallback).
 * - Disables WordPress option autoloading (`autoload = 'no'`).
 * - Never exposes raw tokens in HTML, JavaScript, REST responses, or logs.
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

namespace StorePilot\Telegram;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Telegram_Settings {

	public const OPTION_NAME       = 'storepilot_telegram_settings';
	public const TOKEN_CONST_NAME  = 'STOREPILOT_TELEGRAM_BOT_TOKEN';

	/**
	 * Supported WooCommerce notification event keys.
	 *
	 * @return array<string, array{label: string, description: string}>
	 */
	public static function get_event_definitions(): array {
		return array(
			'new_order'        => array(
				'label'       => __( 'سفارش جدید', 'storepilot-telegram' ),
				'description' => __( 'ارسال جزئیات کامل سفارش بلافاصله پس از ثبت توسط مشتری.', 'storepilot-telegram' ),
			),
			'payment_complete' => array(
				'label'       => __( 'پرداخت موفق', 'storepilot-telegram' ),
				'description' => __( 'اطلاع‌رسانی تایید پرداخت و آماده شدن سفارش برای پردازش.', 'storepilot-telegram' ),
			),
			'order_cancelled'  => array(
				'label'       => __( 'لغو سفارش', 'storepilot-telegram' ),
				'description' => __( 'اطلاع‌رسانی هنگام تغییر وضعیت سفارش به لغو شده.', 'storepilot-telegram' ),
			),
			'order_refunded'   => array(
				'label'       => __( 'بازپرداخت سفارش', 'storepilot-telegram' ),
				'description' => __( 'اطلاع‌رسانی ثبت بازپرداخت کامل یا جزئی برای یک سفارش.', 'storepilot-telegram' ),
			),
			'low_stock'        => array(
				'label'       => __( 'هشدار کمبود موجودی', 'storepilot-telegram' ),
				'description' => __( 'هشدار هنگام رسیدن موجودی محصول به آستانه کمبود ووکامرس.', 'storepilot-telegram' ),
			),
			'out_of_stock'     => array(
				'label'       => __( 'اتمام موجودی محصول', 'storepilot-telegram' ),
				'description' => __( 'هشدار فوری هنگام صفر شدن موجودی انبار یک محصول.', 'storepilot-telegram' ),
			),
		);
	}

	/**
	 * Default settings schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'                 => false,
			'bot_token_encrypted'     => '',
			'chat_id'                 => '',
			'connection_verified'     => false,
			'verified_bot_username'   => '',
			'events'                  => array(
				'new_order'        => true,
				'payment_complete' => true,
				'order_cancelled'  => true,
				'order_refunded'   => true,
				'low_stock'        => true,
				'out_of_stock'     => true,
			),
		);
	}

	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, self::defaults(), '', 'no' );
		}
	}

	/**
	 * Return raw option array merged with defaults (internal use only).
	 *
	 * @return array<string, mixed>
	 */
	public function get_raw(): array {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged           = wp_parse_args( $saved, self::defaults() );
		$merged['events'] = wp_parse_args(
			is_array( $merged['events'] ?? null ) ? $merged['events'] : array(),
			self::defaults()['events']
		);
		return $merged;
	}

	/**
	 * Return safe UI representation without raw credentials.
	 *
	 * @return array<string, mixed>
	 */
	public function get_public_view(): array {
		$raw = $this->get_raw();
		return array(
			'enabled'               => ! empty( $raw['enabled'] ),
			'has_token'             => $this->has_token(),
			'masked_token'          => $this->get_masked_token(),
			'is_constant_override'  => $this->is_constant_token(),
			'chat_id'               => (string) $raw['chat_id'],
			'connection_verified'   => ! empty( $raw['connection_verified'] ),
			'verified_bot_username' => (string) $raw['verified_bot_username'],
			'events'                => (array) $raw['events'],
		);
	}

	public function is_enabled(): bool {
		$raw = $this->get_raw();
		return ! empty( $raw['enabled'] ) && $this->has_token() && '' !== $this->get_chat_id();
	}

	public function is_event_enabled( string $event_key ): bool {
		if ( ! $this->is_enabled() ) {
			return false;
		}
		$raw = $this->get_raw();
		return ! empty( $raw['events'][ $event_key ] );
	}

	public function is_constant_token(): bool {
		return defined( self::TOKEN_CONST_NAME ) && is_string( constant( self::TOKEN_CONST_NAME ) ) && '' !== trim( (string) constant( self::TOKEN_CONST_NAME ) );
	}

	public function has_token(): bool {
		return '' !== $this->get_bot_token();
	}

	/**
	 * Server-only method returning decrypted bot token for outbound API requests.
	 */
	public function get_bot_token(): string {
		if ( $this->is_constant_token() ) {
			return trim( (string) constant( self::TOKEN_CONST_NAME ) );
		}

		$raw       = $this->get_raw();
		$encrypted = (string) ( $raw['bot_token_encrypted'] ?? '' );
		if ( '' === $encrypted ) {
			return '';
		}

		return $this->decrypt( $encrypted );
	}

	/**
	 * Return safely masked token for admin UI display (never reveals secret body).
	 */
	public function get_masked_token(): string {
		$token = $this->get_bot_token();
		if ( '' === $token ) {
			return '';
		}

		$len = strlen( $token );
		if ( $len <= 10 ) {
			return str_repeat( '*', $len );
		}

		return substr( $token, 0, 5 ) . str_repeat( '•', 12 ) . substr( $token, -4 );
	}

	public function get_chat_id(): string {
		$raw = $this->get_raw();
		return trim( (string) ( $raw['chat_id'] ?? '' ) );
	}

	/**
	 * Persist verified connection metadata after successful `getMe` test.
	 */
	public function mark_connection_status( bool $verified, string $bot_username = '' ): void {
		$raw                          = $this->get_raw();
		$raw['connection_verified']   = $verified;
		$raw['verified_bot_username'] = sanitize_text_field( $bot_username );
		update_option( self::OPTION_NAME, $raw, 'no' );
	}

	/**
	 * Validate, sanitize, encrypt, and persist settings submitted from admin form.
	 *
	 * @param array<string, mixed> $post Raw POST data (unslashed inside).
	 * @return array{ok: bool, message: string}
	 */
	public function save_from_post( array $post ): array {
		$current = $this->get_raw();

		$enabled = ! empty( $post['sp_tg_enabled'] );
		$chat_id = isset( $post['sp_tg_chat_id'] )
			? trim( sanitize_text_field( wp_unslash( (string) $post['sp_tg_chat_id'] ) ) )
			: '';

		if ( '' !== $chat_id && ! preg_match( '/^(-?\d{4,20}|@[A-Za-z0-9_]{5,64})$/', $chat_id ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'شناسه چت (Chat ID) معتبر نیست. باید یک عدد (مثلاً 123456789 یا -100...) یا شناسه کانال با @ باشد.', 'storepilot-telegram' ),
			);
		}

		$clear_token = ! empty( $post['sp_tg_clear_token'] );
		$new_token   = isset( $post['sp_tg_bot_token'] )
			? trim( sanitize_text_field( wp_unslash( (string) $post['sp_tg_bot_token'] ) ) )
			: '';

		if ( ! $this->is_constant_token() ) {
			if ( $clear_token ) {
				$current['bot_token_encrypted'] = '';
				$current['connection_verified'] = false;
				$current['verified_bot_username'] = '';
			} elseif ( '' !== $new_token ) {
				if ( ! preg_match( '/^\d{6,15}:[A-Za-z0-9_-]{20,100}$/', $new_token ) ) {
					return array(
						'ok'      => false,
						'message' => __( 'قالب توکن ربات تلگرام صحیح نیست. توکن دریافتی از BotFather را کامل و بدون فاصله وارد کنید.', 'storepilot-telegram' ),
					);
				}
				$current['bot_token_encrypted']   = $this->encrypt( $new_token );
				$current['connection_verified']   = false;
				$current['verified_bot_username'] = '';
			}
		}

		$events_input = isset( $post['sp_tg_events'] ) && is_array( $post['sp_tg_events'] ) ? $post['sp_tg_events'] : array();
		$events       = array();
		foreach ( array_keys( self::get_event_definitions() ) as $event_key ) {
			$events[ $event_key ] = ! empty( $events_input[ $event_key ] );
		}

		$current['enabled'] = $enabled;
		$current['chat_id'] = $chat_id;
		$current['events']  = $events;

		update_option( self::OPTION_NAME, $current, 'no' );

		return array(
			'ok'      => true,
			'message' => __( 'تنظیمات اتصال تلگرام با موفقیت ذخیره شد.', 'storepilot-telegram' ),
		);
	}

	/**
	 * Derive 256-bit encryption key from WordPress instance salts.
	 */
	private function derive_key(): string {
		$material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|storepilot_tg_v1';
		return hash( 'sha256', $material, true );
	}

	/**
	 * Encrypt a secret using AES-256-GCM (falling back to AES-256-CBC + HMAC-SHA256).
	 */
	private function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		$key = $this->derive_key();

		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			$iv         = random_bytes( 12 );
			$tag        = '';
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
			if ( false !== $ciphertext ) {
				return 'gcm:' . base64_encode( $iv . $tag . $ciphertext );
			}
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv         = random_bytes( 16 );
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			if ( false !== $ciphertext ) {
				$mac = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );
				return 'cbc:' . base64_encode( $iv . $mac . $ciphertext );
			}
		}

		// Final fallback only on servers missing OpenSSL entirely.
		return 'b64:' . base64_encode( $plaintext );
	}

	/**
	 * Decrypt a stored secret safely.
	 */
	private function decrypt( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}

		$key = $this->derive_key();

		if ( 0 === strpos( $stored, 'gcm:' ) && function_exists( 'openssl_decrypt' ) ) {
			$decoded = base64_decode( substr( $stored, 4 ), true );
			if ( false === $decoded || strlen( $decoded ) < 29 ) {
				return '';
			}
			$iv         = substr( $decoded, 0, 12 );
			$tag        = substr( $decoded, 12, 16 );
			$ciphertext = substr( $decoded, 28 );
			$plain      = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return is_string( $plain ) ? $plain : '';
		}

		if ( 0 === strpos( $stored, 'cbc:' ) && function_exists( 'openssl_decrypt' ) ) {
			$decoded = base64_decode( substr( $stored, 4 ), true );
			if ( false === $decoded || strlen( $decoded ) < 49 ) {
				return '';
			}
			$iv         = substr( $decoded, 0, 16 );
			$mac        = substr( $decoded, 16, 32 );
			$ciphertext = substr( $decoded, 48 );
			$expected   = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );
			if ( ! hash_equals( $expected, $mac ) ) {
				return '';
			}
			$plain = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return is_string( $plain ) ? $plain : '';
		}

		if ( 0 === strpos( $stored, 'b64:' ) ) {
			$decoded = base64_decode( substr( $stored, 4 ), true );
			return is_string( $decoded ) ? $decoded : '';
		}

		return '';
	}
}
