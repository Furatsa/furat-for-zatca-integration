<?php
/**
 * WooCommerce lifecycle hooks.
 *
 * @package FuratWooCommerce\WooCommerce
 */

namespace FuratWooCommerce\WooCommerce;

defined( "ABSPATH" ) || exit;

use FuratWooCommerce\Queue\QueueManager;
use FuratWooCommerce\SettingsRepository;
use FuratWooCommerce\Support\Container;
use WC_Order;

class Hooks {
	private SettingsRepository $settings;
	private QueueManager $queue;

	public function __construct( Container $container ) {
		$this->settings = $container->get( SettingsRepository::class );
		$this->queue    = $container->get( QueueManager::class );
	}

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

	public function maybe_enqueue_customer_sync( int $user_id ): void {
		if ( $this->enabled( 'enable_customer_sync' ) && 'automatic' === $this->settings->get( 'sync_mode', 'manual' ) ) {
			$this->queue->enqueue_customer( $user_id );
		}
	}

	public function maybe_enqueue_item_sync( int $product_id ): void {
		if ( $this->enabled( 'enable_item_sync' ) && 'automatic' === $this->settings->get( 'sync_mode', 'manual' ) ) {
			$this->queue->enqueue_item( $product_id );
		}
	}

	public function maybe_enqueue_invoice_sync( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$this->enqueue_invoice_for_order( $order );
		}
	}

	public function order_status_changed( int $order_id, string $from, string $to, WC_Order $order ): void {
		$this->enqueue_invoice_for_order( $order );
	}

	public function maybe_enqueue_payment_sync( int $order_id ): void {
		if ( $this->enabled( 'enable_payment_sync' ) ) {
			$this->queue->enqueue_payment( $order_id );
		}
	}

	public function refund_created( int $refund_id, array $args = array() ): void {
		$refund = wc_get_order( $refund_id );
		if ( ! $refund || ! $this->enabled( 'enable_payment_sync' ) ) {
			return;
		}

		$this->queue->enqueue_refund( $refund_id, (int) $refund->get_parent_id() );
	}

	private function enqueue_invoice_for_order( WC_Order $order ): void {
		if ( ! $this->enabled( 'enable_invoice_sync' ) ) {
			return;
		}

		$status = $order->get_status();
		$allowed = in_array( $status, $this->settings->order_statuses(), true );
		$allowed = (bool) apply_filters( 'furat_wc_should_sync_order', $allowed, $order, $status );
		if ( ! $allowed ) {
			return;
		}

		if ( $order->get_meta( '_furat_invoice_id' ) ) {
			return;
		}

		$this->queue->enqueue_invoice( $order->get_id() );
	}

	private function enabled( string $flag ): bool {
		return $this->settings->is_enabled() && 'yes' === $this->settings->get( $flag, 'yes' );
	}
}

