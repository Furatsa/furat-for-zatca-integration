<?php
/**
 * Customer synchronization.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\Database\SyncHistoryRepository;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\SettingsRepository;
use FuratWooCommerce\Support\Container;
use WC_Order;
use WP_User;

class CustomerSyncService {
	private CustomerService $api;
	private CustomerPayloadMapper $mapper;
	private SyncHistoryRepository $history;
	private Logger $logger;
	private SettingsRepository $settings;

	public function __construct( Container $container ) {
		$this->api      = $container->get( CustomerService::class );
		$this->history  = $container->get( SyncHistoryRepository::class );
		$this->logger   = $container->get( Logger::class );
		$this->settings = $container->get( SettingsRepository::class );
		$this->mapper   = new CustomerPayloadMapper();
	}

	public function sync_user( int $user_id, int $attempt = 0 ): int|string|null {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof WP_User ) {
			return null;
		}

		$existing = get_user_meta( $user_id, '_furat_customer_id', true );
		if ( $existing ) {
			update_user_meta( $user_id, '_furat_customer_sync_status', 'already_synced' );
			return $existing;
		}

		$payload = $this->mapper->from_user( $user );
		$name    = (string) ( $payload['name_en'] ?? $payload['name_ar'] ?? $user->display_name );
		$found   = $this->api->search( $name );
		$found_id = $this->first_id_from_response( $found->data() );

		if ( $found_id ) {
			return $this->save_user_success( $user_id, $found_id, 'matched', $attempt );
		}

		$response = $this->api->create( $payload );
		if ( $response->is_success() && $response->id() ) {
			return $this->save_user_success( $user_id, $response->id(), 'created', $attempt );
		}

		update_user_meta( $user_id, '_furat_customer_sync_status', 'failed' );
		$this->record_failure( 'customer', $user_id, 'customer_sync', $response->message(), $attempt, $payload );
		return null;
	}

	public function sync_order_customer( WC_Order $order, int $attempt = 0 ): int|string|null {
		if ( $order->get_customer_id() ) {
			$customer_id = $this->sync_user( $order->get_customer_id(), $attempt );
			if ( $customer_id ) {
				return $customer_id;
			}
		}

		$existing = $order->get_meta( '_furat_customer_id' );
		if ( $existing ) {
			return $existing;
		}

		$payload = $this->mapper->from_order( $order );
		$name    = (string) ( $payload['name_en'] ?? $payload['name_ar'] ?? '' );
		$found   = $name ? $this->api->search( $name ) : null;
		$found_id = $found ? $this->first_id_from_response( $found->data() ) : null;

		if ( $found_id ) {
			$order->update_meta_data( '_furat_customer_id', $found_id );
			$order->save();
			return $found_id;
		}

		$response = $this->api->create( $payload );
		if ( $response->is_success() && $response->id() ) {
			$order->update_meta_data( '_furat_customer_id', $response->id() );
			$order->save();
			return $response->id();
		}

		$order->add_order_note( sprintf( 'Furat customer sync failed: %s', $response->message() ) );
		$this->record_failure( 'order_customer', $order->get_id(), 'customer_sync', $response->message(), $attempt, $payload );
		return null;
	}

	private function save_user_success( int $user_id, int|string $furat_id, string $status, int $attempt ): int|string {
		update_user_meta( $user_id, '_furat_customer_id', $furat_id );
		update_user_meta( $user_id, '_furat_customer_last_sync_at', current_time( 'mysql' ) );
		update_user_meta( $user_id, '_furat_customer_sync_status', $status );
		$this->history->record( array( 'entity_type' => 'customer', 'entity_id' => $user_id, 'operation' => 'customer_sync', 'status' => $status, 'furat_id' => (string) $furat_id, 'attempts' => $attempt ) );
		return $furat_id;
	}

	/**
	 * @param array<string, mixed>|list<mixed>|null $data Data.
	 */
	private function first_id_from_response( ?array $data ): int|string|null {
		if ( ! $data ) {
			return null;
		}
		if ( isset( $data[0]['id'] ) ) {
			return $data[0]['id'];
		}
		if ( isset( $data['data'][0]['id'] ) ) {
			return $data['data'][0]['id'];
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	private function record_failure( string $type, int $id, string $operation, string $message, int $attempt, array $context ): void {
		$this->logger->error( 'Furat customer sync failed.', compact( 'type', 'id', 'message' ) );
		$this->history->record( array( 'entity_type' => $type, 'entity_id' => $id, 'operation' => $operation, 'status' => 'failed', 'attempts' => $attempt, 'message' => $message, 'context' => $context ), true );
	}
}

