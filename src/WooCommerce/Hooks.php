<?php
/**
 * WooCommerce lifecycle hooks. Integrates plugin sync jobs with WooCommerce lifecycle events.
 *
 * @package FurafozaIntegration\WooCommerce
 */

namespace FurafozaIntegration\WooCommerce;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\Queue\QueueManager;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;
use WC_Order;

class Hooks {
	// Settings for sync configuration.
	private SettingsRepository $settings;
	// Queue manager for enqueuing sync jobs.
	private QueueManager $queue;

	// Resolve dependencies from the container.
	public function __construct( Container $container ) {
		// Resolve settings from the container.
		$this->settings = $container->get( SettingsRepository::class );
		// Resolve queue manager from the container.
		$this->queue    = $container->get( QueueManager::class );
	}

	/**
	 * Register WooCommerce and WordPress lifecycle hooks.
	 *
	 * @return void
	 */
	// Register all WooCommerce hooks.
	public function register(): void {
		add_action( 'user_register', array( $this, 'maybe_enqueue_customer_sync' ) );
		add_action( 'profile_update', array( $this, 'maybe_enqueue_customer_sync' ) );
		add_action( 'woocommerce_new_product', array( $this, 'maybe_enqueue_item_sync' ) );
		add_action( 'woocommerce_update_product', array( $this, 'maybe_enqueue_item_sync' ) );
		add_action( 'woocommerce_new_product_variation', array( $this, 'maybe_enqueue_item_sync' ) );
		add_action( 'woocommerce_update_product_variation', array( $this, 'maybe_enqueue_item_sync' ) );
		add_action( 'woocommerce_new_order', array( $this, 'maybe_enqueue_invoice_sync' ) );
		add_action( 'woocommerce_update_order', array( $this, 'maybe_enqueue_invoice_sync' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 10, 4 );
		add_action( 'woocommerce_payment_complete', array( $this, 'maybe_enqueue_payment_sync' ) );
		add_action( 'woocommerce_refund_created', array( $this, 'refund_created' ), 10, 2 );
	}

	/**
	 * Enqueue a customer sync when configuration allows it.
	 *
	 * @param int $user_id The WordPress user ID.
	 * @return void
	 */
	public function maybe_enqueue_customer_sync( int $user_id ): void {
		if ( $this->enabled( 'enable_customer_sync' ) && 'automatic' === $this->settings->get( 'sync_mode', 'manual' ) ) {
			$this->queue->enqueue_customer( $user_id );
		}
	}

	/**
	 * Enqueue a product sync when configuration allows it.
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return void
	 */
	public function maybe_enqueue_item_sync( int $product_id ): void {
		if ( $this->enabled( 'enable_item_sync' ) && 'automatic' === $this->settings->get( 'sync_mode', 'manual' ) ) {
			$this->queue->enqueue_item( $product_id );
		}
	}

	/**
	 * Enqueue invoice sync for an order when the order is loadable.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @return void
	 */
	public function maybe_enqueue_invoice_sync( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$this->enqueue_invoice_for_order( $order );
		}
	}

	/**
	 * Re-evaluate invoice sync after an order status change.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @param string $from The previous status.
	 * @param string $to The new status.
	 * @param WC_Order $order The WooCommerce order instance.
	 * @return void
	 */
	public function order_status_changed( int $order_id, string $from, string $to, WC_Order $order ): void {
		// Reuse the same invoice decision rules as the other order hooks.
		$this->enqueue_invoice_for_order( $order );
	}

	/**
	 * Enqueue a payment sync when payment completion is enabled.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @return void
	 */
	public function maybe_enqueue_payment_sync( int $order_id ): void {
		if ( $this->enabled( 'enable_payment_sync' ) ) {
			$this->queue->enqueue_payment( $order_id );
		}
	}

	/**
	 * Enqueue a refund sync when payment synchronization is enabled.
	 *
	 * @param int $refund_id The WooCommerce refund ID.
	 * @param array<string, mixed> $args Additional action arguments.
	 * @return void
	 */
	public function refund_created( int $refund_id, array $args = array() ): void {
		$refund = wc_get_order( $refund_id );
		if ( ! $refund || ! $this->enabled( 'enable_payment_sync' ) ) {
			return;
		}

		// Use the refund's parent order to enqueue the background refund job.
		$this->queue->enqueue_refund( $refund_id, (int) $refund->get_parent_id() );
	}

	/**
	 * Decide whether an order should be queued for invoice synchronization.
	 *
	 * @param WC_Order $order The WooCommerce order.
	 * @return void
	 */
	private function enqueue_invoice_for_order( WC_Order $order ): void {
		if ( ! $this->enabled( 'enable_invoice_sync' ) ) {
			return;
		}

		// Only sync orders whose status is configured as eligible.
		$status = $order->get_status();
		$allowed = in_array( $status, $this->settings->order_statuses(), true );
		// Allow other code to override the eligibility decision.
		$allowed = (bool) apply_filters( 'furafoza_should_sync_order', $allowed, $order, $status );
		if ( ! $allowed ) {
			return;
		}

		// Skip orders that already have a remote invoice.
		if ( $order->get_meta( '_furafoza_invoice_id' ) ) {
			return;
		}

		// Queue the order for invoice synchronization.
		$this->queue->enqueue_invoice( $order->get_id() );
	}

	/**
	 * Check whether the plugin is enabled and the requested sync flag is on.
	 *
	 * @param string $flag The settings flag to check.
	 * @return bool True when the integration and the flag are enabled.
	 */
	private function enabled( string $flag ): bool {
		// Both the master integration switch and the specific feature flag must be enabled.
		return $this->settings->is_enabled() && 'yes' === $this->settings->get( $flag, 'yes' );
	}
}

