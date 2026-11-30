<?php
/**
 * WooCommerce Event Listener & Deduplication Guard for StorePilot Telegram.
 *
 * - Supports modern WooCommerce checkout (classic + Blocks Store API) and HPOS.
 * - Prevents duplicate messages when overlapping hooks trigger for the same event.
 * - Wraps all handlers in try/catch so Telegram outages NEVER interrupt checkout.
 *
 * @package StorePilot\Telegram
 */

declare(strict_types=1);

namespace StorePilot\Telegram;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Telegram_Events {

	private Telegram_Settings $settings;
	private Telegram_Notifications $notifications;

	public function __construct( Telegram_Settings $settings, Telegram_Notifications $notifications ) {
		$this->settings      = $settings;
		$this->notifications = $notifications;
	}

	/**
	 * Register WooCommerce event listeners only when WooCommerce is active.
	 */
	public function register_hooks(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// 1. New order created (Classic checkout, Blocks checkout, and programmatic/admin order creation).
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_new_order' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_new_order' ), 20, 1 );
		add_action( 'woocommerce_new_order', array( $this, 'on_new_order_fallback' ), 20, 2 );

		// 2. Successful payment.
		add_action( 'woocommerce_payment_complete', array( $this, 'on_payment_complete' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_order_paid_status' ), 20, 2 );

		// 3. Order cancelled.
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_order_cancelled' ), 20, 2 );

		// 4. Order refunded (full or partial).
		add_action( 'woocommerce_order_status_refunded', array( $this, 'on_order_refunded' ), 20, 2 );
		add_action( 'woocommerce_order_partially_refunded', array( $this, 'on_order_partially_refunded' ), 20, 2 );

		// 5 & 6. Inventory alerts.
		add_action( 'woocommerce_low_stock', array( $this, 'on_low_stock' ), 20, 1 );
		add_action( 'woocommerce_no_stock', array( $this, 'on_out_of_stock' ), 20, 1 );
	}

	/**
	 * Handle new order from checkout hooks (accepts order ID or WC_Order).
	 *
	 * @param int|\WC_Order $order_or_id Order object or ID.
	 */
	public function on_new_order( $order_or_id ): void {
		$this->safe_run(
			function () use ( $order_or_id ): void {
				$order = $this->resolve_order( $order_or_id );
				if ( $order ) {
					$this->trigger_order_event( $order, 'new_order' );
				}
			}
		);
	}

	/**
	 * Fallback hook for orders created via REST API or Admin, skipping draft checkout orders.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	public function on_new_order_fallback( int $order_id, $order = null ): void {
		$this->safe_run(
			function () use ( $order_id, $order ): void {
				$resolved = $order instanceof \WC_Order ? $order : $this->resolve_order( $order_id );
				if ( ! $resolved ) {
					return;
				}
				if ( in_array( $resolved->get_status(), array( 'checkout-draft', 'auto-draft', 'trash' ), true ) ) {
					return;
				}
				$this->trigger_order_event( $resolved, 'new_order' );
			}
		);
	}

	public function on_payment_complete( int $order_id ): void {
		$this->safe_run(
			function () use ( $order_id ): void {
				$order = $this->resolve_order( $order_id );
				if ( $order ) {
					$this->trigger_order_event( $order, 'payment_complete' );
				}
			}
		);
	}

	/**
	 * Catch payment confirmation when gateways transition directly to processing.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	public function on_order_paid_status( int $order_id, $order = null ): void {
		$this->safe_run(
			function () use ( $order_id, $order ): void {
				$resolved = $order instanceof \WC_Order ? $order : $this->resolve_order( $order_id );
				if ( $resolved && $resolved->is_paid() ) {
					$this->trigger_order_event( $resolved, 'payment_complete' );
				}
			}
		);
	}

	/**
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	public function on_order_cancelled( int $order_id, $order = null ): void {
		$this->safe_run(
			function () use ( $order_id, $order ): void {
				$resolved = $order instanceof \WC_Order ? $order : $this->resolve_order( $order_id );
				if ( $resolved ) {
					$this->trigger_order_event( $resolved, 'order_cancelled' );
				}
			}
		);
	}

	/**
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	public function on_order_refunded( int $order_id, $order = null ): void {
		$this->safe_run(
			function () use ( $order_id, $order ): void {
				$resolved = $order instanceof \WC_Order ? $order : $this->resolve_order( $order_id );
				if ( $resolved ) {
					$this->trigger_order_event( $resolved, 'order_refunded' );
				}
			}
		);
	}

	public function on_order_partially_refunded( int $order_id, int $refund_id = 0 ): void {
		$this->safe_run(
			function () use ( $order_id, $refund_id ): void {
				$order = $this->resolve_order( $order_id );
				if ( $order ) {
					$dedup_key = $refund_id > 0 ? 'order_refunded_' . $refund_id : 'order_refunded';
					$this->trigger_order_event( $order, 'order_refunded', $dedup_key );
				}
			}
		);
	}

	/**
	 * @param \WC_Product|mixed $product WooCommerce product object.
	 */
	public function on_low_stock( $product ): void {
		$this->safe_run(
			function () use ( $product ): void {
				if ( $product instanceof \WC_Product ) {
					$this->trigger_stock_event( $product, 'low_stock' );
				}
			}
		);
	}

	/**
	 * @param \WC_Product|mixed $product WooCommerce product object.
	 */
	public function on_out_of_stock( $product ): void {
		$this->safe_run(
			function () use ( $product ): void {
				if ( $product instanceof \WC_Product ) {
					$this->trigger_stock_event( $product, 'out_of_stock' );
				}
			}
		);
	}

	/**
	 * Deduplicated order notification dispatch using HPOS-safe order meta + transient lock.
	 */
	private function trigger_order_event( \WC_Order $order, string $event_type, ?string $custom_dedup = null ): void {
		if ( ! $this->settings->is_event_enabled( $event_type ) ) {
			return;
		}

		$order_id  = $order->get_id();
		$dedup_id  = sanitize_key( $custom_dedup ?? $event_type );
		$meta_key  = '_storepilot_tg_sent_' . $dedup_id;
		$lock_key  = 'sp_tg_lock_' . $order_id . '_' . $dedup_id;

		// Prevent duplicate alerts across simultaneous hooks or repeated triggers.
		if ( ! empty( $order->get_meta( $meta_key, true ) ) || false !== get_transient( $lock_key ) ) {
			return;
		}

		set_transient( $lock_key, 1, 5 * MINUTE_IN_SECONDS );
		$order->update_meta_data( $meta_key, (string) time() );
		$order->save_meta_data();

		$message = $this->notifications->format_order_message( $order, $event_type );
		$this->notifications->dispatch( $event_type, $message, $order_id );
	}

	/**
	 * Deduplicated product stock notification using a 15-minute transient guard per product/event.
	 */
	private function trigger_stock_event( \WC_Product $product, string $event_type ): void {
		if ( ! $this->settings->is_event_enabled( $event_type ) ) {
			return;
		}

		$product_id = $product->get_id();
		$lock_key   = 'sp_tg_stock_' . $product_id . '_' . $event_type;
		if ( false !== get_transient( $lock_key ) ) {
			return;
		}

		set_transient( $lock_key, 1, 15 * MINUTE_IN_SECONDS );
		$message = $this->notifications->format_stock_message( $product, $event_type );
		$this->notifications->dispatch( $event_type, $message, $product_id );
	}

	/**
	 * @param int|\WC_Order $order_or_id Order ID or instance.
	 */
	private function resolve_order( $order_or_id ): ?\WC_Order {
		if ( $order_or_id instanceof \WC_Order ) {
			return $order_or_id;
		}
		if ( is_numeric( $order_or_id ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( absint( $order_or_id ) );
			return $order instanceof \WC_Order ? $order : null;
		}
		return null;
	}

	/**
	 * Guarantee Telegram integration issues never throw uncaught exceptions inside WooCommerce.
	 */
	private function safe_run( callable $callback ): void {
		try {
			$callback();
		} catch ( \Throwable $e ) {
			// Swallow safely so customer checkout and order state transitions never fail.
			if ( function_exists( 'storepilot_core' ) ) {
				storepilot_core()->get_activity_log()->record(
					array(
						'module_id'     => 'telegram',
						'event_type'    => 'internal_guard',
						'status'        => 'failed',
						'attempts'      => 1,
						'error_summary' => __( 'خطای داخلی هنگام پردازش اعلان بدون اختلال در ثبت سفارش.', 'storepilot-telegram' ),
					)
				);
			}
		}
	}
}
