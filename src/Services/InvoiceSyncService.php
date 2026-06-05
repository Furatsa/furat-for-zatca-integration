<?php
/**
 * Invoice synchronization. Coordinates invoice synchronization for WooCommerce orders.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;
use WC_Order;

class InvoiceSyncService {
	// Remote invoice API service.
	private InvoiceService $api;
	// Customer sync service used to ensure the customer exists first.
	private CustomerSyncService $customers;
	// Item sync service used to ensure line items exist remotely.
	private ItemSyncService $items;
	// Mapper that converts orders into invoice payloads.
	private InvoicePayloadMapper $mapper;
	// History repository used to persist sync outcomes.
	private SyncHistoryRepository $history;
	// Logger used to record failures.
	private Logger $logger;

	// Resolve all dependencies needed for invoice synchronization.
	public function __construct( Container $container ) {
		// Resolve the remote invoice API service.
		$this->api       = $container->get( InvoiceService::class );
		// Resolve the customer sync service.
		$this->customers = $container->get( CustomerSyncService::class );
		// Resolve the item sync service.
		$this->items     = $container->get( ItemSyncService::class );
		// Resolve the sync history repository.
		$this->history   = $container->get( SyncHistoryRepository::class );
		// Resolve the logger used for failures.
		$this->logger    = $container->get( Logger::class );
		// Build the invoice payload mapper using plugin settings.
		$this->mapper    = new InvoicePayloadMapper( $container->get( SettingsRepository::class ) );
	}

	/**
	 * Sync a WooCommerce order to a remote invoice.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @param int $attempt The retry attempt number.
	 * @return int|string|null The remote invoice ID when successful.
	 */
	public function sync_order( int $order_id, int $attempt = 0 ): int|string|null {
		// Load the WooCommerce order object.
		$order = wc_get_order( $order_id );
		// Stop when the order cannot be loaded.
		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		// Reuse an existing invoice ID if this order was already synced.
		$existing = $order->get_meta( '_furafoza_invoice_id' );
		// Return the stored invoice ID when one is present.
		if ( $existing ) {
			return $existing;
		}

		// Ensure the remote customer exists before building the invoice.
		$customer_id = $this->customers->sync_order_customer( $order, $attempt );
		// Stop if the customer cannot be synced.
		if ( ! $customer_id ) {
			return null;
		}

		// Ensure each line item product has a remote item ID before invoicing.
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			/** @var \WC_Order_Item_Product $item */
			// Load the product for the current order line.
			$product = $item->get_product();
			// Sync products that do not yet have a remote item ID.
			if ( $product && ! $product->get_meta( '_furafoza_item_id' ) ) {
				$this->items->sync_product( $product->get_id(), $attempt );
			}
		}

		// Convert the order into the remote invoice payload.
		$payload = $this->mapper->from_order( $order, $customer_id );
		// Abort when no mapped line items are available.
		if ( empty( $payload['items'] ) ) {
			$message = __( 'No Furat item IDs are available for this invoice.', 'furat-for-zatca-integration' );
			$order->add_order_note( 'Furat invoice sync failed: ' . $message );
			$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'invoice_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $message, 'context' => $payload ), true );
			return null;
		}

		// Send the invoice payload to the remote service.
		$response = $this->api->create( $payload );
		// Persist the remote invoice details on success.
		if ( $response->is_success() && $response->id() ) {
			$order->update_meta_data( '_furafoza_invoice_id', $response->id() );
			$order->update_meta_data( '_furafoza_invoice_status', $response->data()['data']['status'] ?? 'created' );
			$order->update_meta_data( '_furafoza_invoice_synced_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_furafoza_transaction_id', $response->data()['data']['payments'][0]['transactions'][0]['id'] );
			$order->delete_meta_data( '_furafoza_invoice_last_error' );
			$order->add_order_note( sprintf( 'Furat invoice created. Invoice ID: %s', $response->id() ) );
			$order->save();
			$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'invoice_sync', 'status' => 'success', 'furafoza_id' => (string) $response->id(), 'attempts' => $attempt ) );
			do_action( 'furafoza_after_invoice_sync', $order, $response );
			return $response->id();
		}

		// Store the error so administrators can inspect the failure later.
		$order->update_meta_data( '_furafoza_invoice_last_error', $response->message() );
		$order->add_order_note( sprintf( 'Furat invoice sync failed: %s', $response->message() ) );
		$order->save();
		$this->logger->error( 'Furat invoice sync failed.', array( 'order_id' => $order_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'order', 'entity_id' => $order_id, 'operation' => 'invoice_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}
}

