<?php
/**
 * Payment and refund synchronization.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\Database\SyncHistoryRepository;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\SettingsRepository;
use FuratWooCommerce\Support\Container;
use WC_Order;
use WC_Order_Refund;

class PaymentSyncService {
	private PaymentService $api;
	private InvoiceSyncService $invoices;
	private PaymentPayloadMapper $mapper;
	private SyncHistoryRepository $history;
	private Logger $logger;

	public function __construct( Container $container ) {
		$this->api      = $container->get( PaymentService::class );
		$this->invoices = $container->get( InvoiceSyncService::class );
		$this->history  = $container->get( SyncHistoryRepository::class );
		$this->logger   = $container->get( Logger::class );
		$this->mapper   = new PaymentPayloadMapper( $container->get( SettingsRepository::class ) );
	}

	public function sync_payment( int $order_id, int $attempt = 0 ): int|string|null {
		return null;
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		$existing = $order->get_meta( '_furat_payment_id' );
		if ( $existing ) {
			return $existing;
		}

		if ( ! $order->get_meta( '_furat_invoice_id' ) ) {
			$this->invoices->sync_order( $order_id, $attempt );
			$order = wc_get_order( $order_id );
		}

		$payload  = $this->mapper->transaction_from_order( $order );
		$response = $this->api->create_transaction( $payload );

		if ( $response->is_success() && $response->id() ) {
			$order->update_meta_data( '_furat_payment_id', $response->id() );
			$order->update_meta_data( '_furat_payment_status', 'paid' );
			$order->add_order_note( sprintf( 'Furat payment created. Payment ID: %s', $response->id() ) );
			$order->save();
			$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'payment_sync', 'status' => 'success', 'furat_id' => (string) $response->id(), 'attempts' => $attempt ) );
			return $response->id();
		}

		$order->update_meta_data( '_furat_payment_status', 'failed' );
		$order->add_order_note( sprintf( 'Furat payment sync failed: %s', $response->message() ) );
		$order->save();
		$this->logger->error( 'Furat payment sync failed.', array( 'order_id' => $order_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'payment_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}

	public function sync_refund( int $refund_id, int $order_id, int $attempt = 0 ): int|string|null {
		$refund = wc_get_order( $refund_id );
		$order  = wc_get_order( $order_id );
		if ( ! $refund instanceof WC_Order_Refund || ! $order instanceof WC_Order ) {
			return null;
		}

		$existing = $refund->get_meta( '_furat_refund_id' );
		if ( $existing ) {
			return $existing;
		}

		$payload = $this->mapper->refund_from_refund( $refund, $order );
		/*
		if ( empty( $payload['transaction_id'] ) ) {
			$this->sync_payment( $order_id, $attempt );
			$order   = wc_get_order( $order_id );
			$payload = $this->mapper->refund_from_refund( $refund, $order );
		}*/

		$response = $this->api->create_refund( $payload );
		if ( $response->is_success() && $response->id() ) {
			$refund->update_meta_data( '_furat_refund_id', $response->id() );
			$refund->save();
			$order->add_order_note( sprintf( 'Furat refund created. Refund ID: %s', $response->id() ) );
			$this->history->record( array( 'entity_type' => 'refund', 'entity_id' => $refund_id, 'operation' => 'refund_sync', 'status' => 'success', 'furat_id' => (string) $response->id(), 'attempts' => $attempt ) );
			return $response->id();
		}

		$order->add_order_note( sprintf( 'Furat refund sync failed: %s', $response->message() ) );
		$this->logger->error( 'Furat refund sync failed.', array( 'refund_id' => $refund_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'refund', 'entity_id' => $refund_id, 'operation' => 'refund_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}
}

