<?php
/**
 * Invoice synchronization.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\Database\SyncHistoryRepository;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\SettingsRepository;
use FuratWooCommerce\Support\Container;
use WC_Order;

class InvoiceSyncService {
	private InvoiceService $api;
	private CustomerSyncService $customers;
	private ItemSyncService $items;
	private InvoicePayloadMapper $mapper;
	private SyncHistoryRepository $history;
	private Logger $logger;

	public function __construct( Container $container ) {
		$this->api       = $container->get( InvoiceService::class );
		$this->customers = $container->get( CustomerSyncService::class );
		$this->items     = $container->get( ItemSyncService::class );
		$this->history   = $container->get( SyncHistoryRepository::class );
		$this->logger    = $container->get( Logger::class );
		$this->mapper    = new InvoicePayloadMapper( $container->get( SettingsRepository::class ) );
	}

	public function sync_order( int $order_id, int $attempt = 0 ): int|string|null {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		$existing = $order->get_meta( '_furat_invoice_id' );
		if ( $existing ) {
			return $existing;
		}

		$customer_id = $this->customers->sync_order_customer( $order, $attempt );
		if ( ! $customer_id ) {
			return null;
		}

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product = $item->get_product();
			if ( $product && ! $product->get_meta( '_furat_item_id' ) ) {
				$this->items->sync_product( $product->get_id(), $attempt );
			}
		}

		$payload = $this->mapper->from_order( $order, $customer_id );
		if ( empty( $payload['items'] ) ) {
			$message = __( 'No Furat item IDs are available for this invoice.', 'furat-for-woocommerce' );
			$order->add_order_note( 'Furat invoice sync failed: ' . $message );
			$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'invoice_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $message, 'context' => $payload ), true );
			return null;
		}

		$response = $this->api->create( $payload );
		if ( $response->is_success() && $response->id() ) {
			$order->update_meta_data( '_furat_invoice_id', $response->id() );
			$order->update_meta_data( '_furat_invoice_status', $response->data()['data']['status'] ?? 'created' );
			$order->update_meta_data( '_furat_invoice_synced_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_furat_transaction_id', $response->data()['data']['payments'][0]['transactions'][0]['id'] );
			$order->delete_meta_data( '_furat_invoice_last_error' );
			$order->add_order_note( sprintf( 'Furat invoice created. Invoice ID: %s', $response->id() ) );
			$order->save();
			$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'invoice_sync', 'status' => 'success', 'furat_id' => (string) $response->id(), 'attempts' => $attempt ) );
			do_action( 'furat_wc_after_invoice_sync', $order, $response );
			return $response->id();
		}

		$order->update_meta_data( '_furat_invoice_last_error', $response->message() );
		$order->add_order_note( sprintf( 'Furat invoice sync failed: %s', $response->message() ) );
		$order->save();
		$this->logger->error( 'Furat invoice sync failed.', array( 'order_id' => $order_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'invoice_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}
}

