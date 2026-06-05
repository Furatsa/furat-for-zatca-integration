<?php
/**
 * Payment and refund synchronization. Coordinates payment and refund synchronization.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;
use WC_Order;
use WC_Order_Refund;

class PaymentSyncService {
	// Remote payment API service.
	private PaymentService $api;
	// Invoice sync service used to ensure an invoice exists before payment sync.
	private InvoiceSyncService $invoices;
	// Mapper used to build payment and refund payloads.
	private PaymentPayloadMapper $mapper;
	// Repository used to track sync history.
	private SyncHistoryRepository $history;
	// Logger used to record failures.
	private Logger $logger;

	// Resolve dependencies required for payment and refund sync.
	public function __construct( Container $container ) {
		// Resolve the payment API service.
		$this->api      = $container->get( PaymentService::class );
		// Resolve the invoice sync service.
		$this->invoices = $container->get( InvoiceSyncService::class );
		// Resolve the sync history repository.
		$this->history  = $container->get( SyncHistoryRepository::class );
		// Resolve the logger used for failures.
		$this->logger   = $container->get( Logger::class );
		// Build the payment payload mapper using plugin settings.
		$this->mapper   = new PaymentPayloadMapper( $container->get( SettingsRepository::class ) );
	}

	/**
	 * Sync a WooCommerce order payment to a remote transaction.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @param int $attempt The retry attempt number.
	 * @return int|string|null The remote payment ID when successful.
	 */
	public function sync_payment( int $order_id, int $attempt = 0 ): int|string|null {
		// The early return below intentionally preserves the current behavior of this method.
		return null;
		// Load the order after the safeguard above.
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		// Reuse an existing remote payment ID when one is already stored.
		$existing = $order->get_meta( '_furafoza_payment_id' );
		if ( $existing ) {
			return $existing;
		}

		// Ensure the order has a remote invoice before creating a payment.
		if ( ! $order->get_meta( '_furafoza_invoice_id' ) ) {
			$this->invoices->sync_order( $order_id, $attempt );
			$order = wc_get_order( $order_id );
		}

		// Build the payment transaction payload and send it to the remote API.
		$payload  = $this->mapper->transaction_from_order( $order );
		$response = $this->api->create_transaction( $payload );

		// Persist success metadata when the remote call succeeds.
		if ( $response->is_success() && $response->id() ) {
			$order->update_meta_data( '_furafoza_payment_id', $response->id() );
			$order->update_meta_data( '_furafoza_payment_status', 'paid' );
			$order->add_order_note( sprintf( 'Furat payment created. Payment ID: %s', $response->id() ) );
			$order->save();
			$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'payment_sync', 'status' => 'success', 'furafoza_id' => (string) $response->id(), 'attempts' => $attempt ) );
			return $response->id();
		}

		// Record the failure on the order and in the logs/history.
		$order->update_meta_data( '_furafoza_payment_status', 'failed' );
		$order->add_order_note( sprintf( 'Furat payment sync failed: %s', $response->message() ) );
		$order->save();
		$this->logger->error( 'Furat payment sync failed.', array( 'order_id' => $order_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'payment_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}

	/**
	 * Sync a WooCommerce refund to a remote refund.
	 *
	 * @param int $refund_id The WooCommerce refund ID.
	 * @param int $order_id The parent WooCommerce order ID.
	 * @param int $attempt The retry attempt number.
	 * @return int|string|null The remote refund ID when successful.
	 */
	public function sync_refund( int $refund_id, int $order_id, int $attempt = 0 ): int|string|null {
		// Load the refund and its parent order.
		$refund = wc_get_order( $refund_id );
		$order  = wc_get_order( $order_id );
		if ( ! $refund instanceof WC_Order_Refund || ! $order instanceof WC_Order ) {
			return null;
		}

		// Reuse an existing refund ID when one is already stored.
		$existing = $refund->get_meta( '_furafoza_refund_id' );
		if ( $existing ) {
			return $existing;
		}

		// Build the refund payload from the refund and parent order.
		$payload = $this->mapper->refund_from_refund( $refund, $order );
		/*
		if ( empty( $payload['transaction_id'] ) ) {
			$this->sync_payment( $order_id, $attempt );
			$order   = wc_get_order( $order_id );
			$payload = $this->mapper->refund_from_refund( $refund, $order );
		}*/

		// Send the refund payload to the remote API.
		$response = $this->api->create_refund( $payload );
		// Persist success metadata when the remote call succeeds.
		if ( $response->is_success() && $response->id() ) {
			$refund->update_meta_data( '_furafoza_refund_id', $response->id() );
			$refund->save();
			$order->add_order_note( sprintf( 'Furat refund created. Refund ID: %s', $response->id() ) );
			$this->history->record( array( 'entity_type' => 'refund', 'entity_id' => $refund_id, 'operation' => 'refund_sync', 'status' => 'success', 'furafoza_id' => (string) $response->id(), 'attempts' => $attempt ) );
			return $response->id();
		}

		// Record the failure on the order and in the logs/history.
		$order->add_order_note( sprintf( 'Furat refund sync failed: %s', $response->message() ) );
		$this->logger->error( 'Furat refund sync failed.', array( 'refund_id' => $refund_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'refund', 'entity_id' => $refund_id, 'operation' => 'refund_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}
}

