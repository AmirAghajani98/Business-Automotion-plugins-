<?php
/**
 * Notification Formatter, Dispatcher & Bounded WP-Cron Retry Queue.
 *
 * Formats mobile-friendly Persian Telegram messages using WooCommerce APIs (HPOS-safe)
 * and schedules bounded retries for transient delivery errors without blocking checkout.
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

namespace StorePilot\Telegram;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Telegram_Notifications {

	public const RETRY_CRON_HOOK = 'storepilot_telegram_retry_message';
	public const MAX_ATTEMPTS    = 3;

	/**
	 * Exponential backoff delays (seconds) for attempt 2 and attempt 3.
	 *
	 * @var array<int, int>
	 */
	private const BACKOFF_SECONDS = array(
		2 => 60,
		3 => 300,
	);

	private Telegram_API $api;
	private Telegram_Logger $logger;

	public function __construct( Telegram_API $api, Telegram_Logger $logger ) {
		$this->api    = $api;
		$this->logger = $logger;
	}

	public function register_hooks(): void {
		add_action( self::RETRY_CRON_HOOK, array( $this, 'handle_retry_job' ), 10, 1 );
	}

	/**
	 * Dispatch a notification immediately and schedule a bounded WP-Cron retry on transient failure.
	 */
	public function dispatch( string $event_type, string $message, ?int $object_id = null, int $attempt = 1 ): bool {
		$result = $this->api->send_message( $message );

		if ( $result['ok'] ) {
			$this->logger->log( $event_type, 'sent', $object_id, $attempt, '' );
			return true;
		}

		if ( ! empty( $result['retryable'] ) && $attempt < self::MAX_ATTEMPTS ) {
			$next_attempt = $attempt + 1;
			$delay        = self::BACKOFF_SECONDS[ $next_attempt ] ?? 300;
			$job_id       = 'sp_tg_retry_' . wp_generate_uuid4();

			set_transient(
				$job_id,
				array(
					'event_type' => $event_type,
					'message'    => $message,
					'object_id'  => $object_id,
					'attempt'    => $next_attempt,
				),
				HOUR_IN_SECONDS
			);

			wp_schedule_single_event( time() + $delay, self::RETRY_CRON_HOOK, array( $job_id ) );

			$this->logger->log(
				$event_type,
				'retrying',
				$object_id,
				$attempt,
				sprintf(
					/* translators: 1: error summary, 2: next attempt number */
					__( '%1$s (تلاش مجدد #%2$d زمان‌بندی شد)', 'storepilot-telegram' ),
					$result['error'],
					$next_attempt
				)
			);
			return false;
		}

		$this->logger->log( $event_type, 'failed', $object_id, $attempt, $result['error'] );
		return false;
	}

	/**
	 * WP-Cron callback executing a scheduled retry job.
	 */
	public function handle_retry_job( string $job_id ): void {
		$job_id = sanitize_key( $job_id );
		if ( '' === $job_id ) {
			return;
		}

		$payload = get_transient( $job_id );
		delete_transient( $job_id );

		if ( ! is_array( $payload ) || empty( $payload['message'] ) ) {
			return;
		}

		$attempt = min( self::MAX_ATTEMPTS, max( 2, absint( $payload['attempt'] ?? 2 ) ) );
		$this->dispatch(
			sanitize_key( (string) ( $payload['event_type'] ?? 'retry' ) ),
			(string) $payload['message'],
			isset( $payload['object_id'] ) ? absint( $payload['object_id'] ) : null,
			$attempt
		);
	}

	/**
	 * Build Persian mobile-friendly message for a WooCommerce order event.
	 * Uses official WC_Order methods compatible with both HPOS and legacy storage.
	 */
	public function format_order_message( \WC_Order $order, string $event_type ): string {
		$titles = array(
			'new_order'        => __( 'سفارش جدید ثبت شد', 'storepilot-telegram' ),
			'payment_complete' => __( 'پرداخت سفارش با موفقیت تایید شد', 'storepilot-telegram' ),
			'order_cancelled'  => __( 'سفارش لغو شد', 'storepilot-telegram' ),
			'order_refunded'   => __( 'بازپرداخت سفارش ثبت شد', 'storepilot-telegram' ),
		);

		$heading        = $titles[ $event_type ] ?? __( 'به‌روزرسانی سفارش فروشگاه', 'storepilot-telegram' );
		$store_name     = function_exists( 'storepilot_core' )
			? storepilot_core()->get_settings()->get_store_name()
			: (string) get_bloginfo( 'name' );
		$order_number   = $order->get_order_number();
		$status_label   = wc_get_order_status_name( $order->get_status() );
		$date_created   = $order->get_date_created();
		$formatted_date = $date_created ? wp_date( 'Y/m/d - H:i', $date_created->getTimestamp() ) : wp_date( 'Y/m/d - H:i' );
		$customer_name  = trim( $order->get_formatted_billing_full_name() );
		if ( '' === $customer_name ) {
			$customer_name = __( 'مشتری مهمان', 'storepilot-telegram' );
		}

		$total_formatted = $this->format_wc_price( (float) $order->get_total(), $order->get_currency() );
		$payment_method  = $order->get_payment_method_title();
		if ( '' === $payment_method ) {
			$payment_method = __( 'نامشخص', 'storepilot-telegram' );
		}

		$lines   = array();
		$lines[] = '<b>' . $this->esc_tg_html( $heading ) . '</b>';
		$lines[] = $this->esc_tg_html( $store_name );
		$lines[] = '───────────────';
		$lines[] = sprintf( '%s: <code>#%s</code>', __( 'شماره سفارش', 'storepilot-telegram' ), $this->esc_tg_html( $order_number ) );
		$lines[] = sprintf( '%s: %s', __( 'وضعیت', 'storepilot-telegram' ), $this->esc_tg_html( $status_label ) );
		$lines[] = sprintf( '%s: %s', __( 'تاریخ', 'storepilot-telegram' ), $this->esc_tg_html( $formatted_date ) );
		$lines[] = sprintf( '%s: %s', __( 'مشتری', 'storepilot-telegram' ), $this->esc_tg_html( $customer_name ) );
		$lines[] = sprintf( '%s: <b>%s</b>', __( 'مبلغ کل', 'storepilot-telegram' ), $this->esc_tg_html( $total_formatted ) );
		$lines[] = sprintf( '%s: %s', __( 'روش پرداخت', 'storepilot-telegram' ), $this->esc_tg_html( $payment_method ) );

		$items = $order->get_items();
		if ( ! empty( $items ) ) {
			$lines[] = '';
			$lines[] = '<b>' . __( 'اقلام سفارش:', 'storepilot-telegram' ) . '</b>';
			$count   = 0;
			foreach ( $items as $item ) {
				if ( $count >= 12 ) {
					$lines[] = sprintf(
						/* translators: %d: remaining product count */
						__( '... و %d قلم دیگر', 'storepilot-telegram' ),
						count( $items ) - $count
					);
					break;
				}
				$lines[] = sprintf(
					'• %s × %d',
					$this->esc_tg_html( $item->get_name() ),
					absint( $item->get_quantity() )
				);
				++$count;
			}
		}

		$shipping_method = trim( $order->get_shipping_method() );
		$shipping_city   = trim( $order->get_shipping_city() ?: $order->get_billing_city() );
		if ( '' !== $shipping_method || '' !== $shipping_city ) {
			$lines[] = '';
			$lines[] = '<b>' . __( 'اطلاعات ارسال:', 'storepilot-telegram' ) . '</b>';
			if ( '' !== $shipping_method ) {
				$lines[] = sprintf( '%s: %s', __( 'روش ارسال', 'storepilot-telegram' ), $this->esc_tg_html( $shipping_method ) );
			}
			if ( '' !== $shipping_city ) {
				$lines[] = sprintf( '%s: %s', __( 'شهر مقصد', 'storepilot-telegram' ), $this->esc_tg_html( $shipping_city ) );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Build Persian mobile-friendly message for Low Stock or Out of Stock events.
	 */
	public function format_stock_message( \WC_Product $product, string $event_type ): string {
		$is_out     = 'out_of_stock' === $event_type;
		$heading    = $is_out
			? __( 'هشدار اتمام موجودی محصول', 'storepilot-telegram' )
			: __( 'هشدار کمبود موجودی محصول', 'storepilot-telegram' );
		$store_name = function_exists( 'storepilot_core' )
			? storepilot_core()->get_settings()->get_store_name()
			: (string) get_bloginfo( 'name' );

		$stock_qty = $product->get_stock_quantity();
		$sku       = $product->get_sku();

		$lines   = array();
		$lines[] = '<b>' . $this->esc_tg_html( $heading ) . '</b>';
		$lines[] = $this->esc_tg_html( $store_name );
		$lines[] = '───────────────';
		$lines[] = sprintf( '%s: %s', __( 'نام محصول', 'storepilot-telegram' ), $this->esc_tg_html( $product->get_name() ) );
		if ( '' !== $sku ) {
			$lines[] = sprintf( '%s: <code>%s</code>', __( 'شناسه کالا (SKU)', 'storepilot-telegram' ), $this->esc_tg_html( $sku ) );
		}
		$lines[] = sprintf(
			'%s: <b>%s</b>',
			__( 'موجودی فعلی', 'storepilot-telegram' ),
			null !== $stock_qty ? (string) $stock_qty : '0'
		);
		$lines[] = sprintf( '%s: %s', __( 'زمان ثبت', 'storepilot-telegram' ), $this->esc_tg_html( wp_date( 'Y/m/d - H:i' ) ) );

		return implode( "\n", $lines );
	}

	/**
	 * Build Persian sample message for the "Send Test Message" button.
	 */
	public function format_test_message(): string {
		$store_name = function_exists( 'storepilot_core' )
			? storepilot_core()->get_settings()->get_store_name()
			: (string) get_bloginfo( 'name' );

		$lines = array(
			'<b>' . __( 'پیام آزمایشی StorePilot', 'storepilot-telegram' ) . '</b>',
			$this->esc_tg_html( $store_name ),
			'───────────────',
			__( 'اتصال فروشگاه ووکامرس شما به تلگرام با موفقیت برقرار است.', 'storepilot-telegram' ),
			sprintf( '%s: %s', __( 'زمان ارسال', 'storepilot-telegram' ), $this->esc_tg_html( wp_date( 'Y/m/d - H:i' ) ) ),
		);

		return implode( "\n", $lines );
	}

	private function format_wc_price( float $amount, string $currency ): string {
		if ( function_exists( 'wc_price' ) ) {
			$formatted = wc_price( $amount, array( 'currency' => $currency ) );
			return trim( html_entity_decode( wp_strip_all_tags( $formatted ), ENT_QUOTES, 'UTF-8' ) );
		}
		return number_format_i18n( $amount ) . ' ' . $currency;
	}

	private function esc_tg_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
