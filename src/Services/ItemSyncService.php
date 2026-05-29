<?php
/**
 * Item synchronization.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\Database\SyncHistoryRepository;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\Support\Container;
use WC_Product;

class ItemSyncService {
	private ItemService $api;
	private ItemPayloadMapper $mapper;
	private SyncHistoryRepository $history;
	private Logger $logger;

	public function __construct( Container $container ) {
		$this->api     = $container->get( ItemService::class );
		$this->history = $container->get( SyncHistoryRepository::class );
		$this->logger  = $container->get( Logger::class );
		$this->mapper  = new ItemPayloadMapper();
	}

	public function sync_product( int $product_id, int $attempt = 0 ): int|string|null {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		$payload  = $this->mapper->from_product( $product );
		$furat_id = $product->get_meta( '_furat_item_id' );
		$response = $furat_id ? $this->api->update( $furat_id, $payload ) : $this->api->create( $payload );

		if ( $response->is_success() ) {
			$new_id = $response->id() ?: $furat_id;
			if ( $new_id ) {
				$product->update_meta_data( '_furat_item_id', $new_id );
			}
			$product->update_meta_data( '_furat_last_item_sync_at', current_time( 'mysql' ) );
			$product->update_meta_data( '_furat_item_sync_status', 'synced' );
			$product->save();
			$this->history->record( array( 'entity_type' => 'item', 'entity_id' => $product_id, 'operation' => 'item_sync', 'status' => 'success', 'furat_id' => (string) $new_id, 'attempts' => $attempt ) );
			return $new_id;
		}

		$product->update_meta_data( '_furat_item_sync_status', 'failed' );
		$product->save();
		$this->logger->error( 'Furat item sync failed.', array( 'product_id' => $product_id, 'message' => $response->message() ) );
		$this->history->record( array( 'entity_type' => 'item', 'entity_id' => $product_id, 'operation' => 'item_sync', 'status' => 'failed', 'attempts' => $attempt, 'message' => $response->message(), 'context' => $payload ), true );
		return null;
	}
}

