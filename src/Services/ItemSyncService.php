<?php
/**
 * Item synchronization. Coordinates item synchronization for WooCommerce products.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\Support\Container;
use WC_Product;

class ItemSyncService {
	// Remote item API service.
	private ItemService $api;
	// Mapper used to convert product data into remote payloads.
	private ItemPayloadMapper $mapper;
	// History repository used to persist sync outcomes.
	private SyncHistoryRepository $history;
	// Logger used to record failures.
	private Logger $logger;

	// Resolve dependencies used by item synchronization.
	public function __construct( Container $container ) {
		// Resolve the remote item API service.
		$this->api     = $container->get( ItemService::class );
		// Resolve the sync history repository.
		$this->history = $container->get( SyncHistoryRepository::class );
		// Resolve the logger used for failures.
		$this->logger  = $container->get( Logger::class );
		// Create the item payload mapper.
		$this->mapper  = new ItemPayloadMapper();
	}

	/**
	 * Sync a WooCommerce product to a remote item.
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @param int $attempt The retry attempt number.
	 * @return int|string|null The remote item ID when successful.
	 */
	public function sync_product( int $product_id, int $attempt = 0 ): int|string|null {
		// Load the WooCommerce product object.
		$product = wc_get_product( $product_id );
		// Stop when the product cannot be loaded.
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		// Build the payload for the remote item API.
		$payload  = $this->mapper->from_product( $product );
		// Reuse an existing remote item ID if one is already stored.
		$furafoza_id = $product->get_meta( '_furafoza_item_id' );
		// Update the item when it already exists, otherwise create a new one.
		$response = $furafoza_id ? $this->api->update( $furafoza_id, $payload ) : $this->api->create( $payload );

		// Persist success metadata when the remote API call succeeds.
		if ( $response->is_success() ) {
			// Prefer the returned ID, but keep the existing one if the API does not return it.
			$new_id = $response->id() ?: $furafoza_id;
			// Store the remote ID when one is available.
			if ( $new_id ) {
				$product->update_meta_data( '_furafoza_item_id', $new_id );
			}
			// Record the sync timestamp and status.
			$product->update_meta_data( '_furafoza_last_item_sync_at', current_time( 'mysql' ) );
			$product->update_meta_data( '_furafoza_item_sync_status', 'synced' );
			// Save the product metadata after syncing.
			$product->save();
			// Record a successful sync attempt in history.
			$this->history->record( array( 'entity_type' => 'item', 'entity_id' => $product_id, 'operation' => 'item_sync', 'status' => 'success', 'furafoza_id' => (string) $new_id, 'attempts' => $attempt ) );
			// Return the remote ID for callers that need it.
			return $new_id;
		}

		// Mark the product as failed and keep the failure visible in logs and history.
		$product->update_meta_data( '_furafoza_item_sync_status', 'failed' );
		$product->save();
		$this->logger->error( 'Furat item sync failed.', array( 'product_id' => $product_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'item', 'entity_id' => $product_id, 'operation' => 'item_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}
}

