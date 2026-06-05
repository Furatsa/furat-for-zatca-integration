<?php
/**
 * Customer synchronization. Service responsible for syncing WordPress users and WooCommerce orders to Furat customers.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\Support\Container;
use WC_Order;
use WP_User;

class CustomerSyncService {
	// HTTP/API service that talks to the remote customer API.
	private CustomerService $api;
	// Mapper that converts WordPress and WooCommerce data into Furat payloads.
	private CustomerPayloadMapper $mapper;
	// Repository that records sync attempts and outcomes.
	private SyncHistoryRepository $history;
	// Logger used to record operational errors.
	private Logger $logger;

	/**
	 * Build the service by pulling required dependencies from the container.
	 *
	 * @param Container $container The dependency injection container.
	 */
	public function __construct( Container $container ) {
		// Resolve the customer API service from the container.
		$this->api      = $container->get( CustomerService::class );
		// Resolve the sync history repository from the container.
		$this->history  = $container->get( SyncHistoryRepository::class );
		// Resolve the logger from the container.
		$this->logger   = $container->get( Logger::class );
		// Create the payload mapper used by the sync methods.
		$this->mapper   = new CustomerPayloadMapper();
	}

	/**
	 * Sync a WordPress user to a Furat customer and return the Furat customer ID when available.
	 *
	 * @param int $user_id The WordPress user ID.
	 * @param int $attempt The retry attempt number.
	 * @return int|string|null The remote customer ID when sync succeeds.
	 */
	public function sync_user( int $user_id, int $attempt = 0 ): int|string|null {
		// Load the WordPress user object for the provided user ID.
		$user = get_user_by( 'id', $user_id );
		// Stop immediately if the user cannot be found or is invalid.
		if ( ! $user instanceof WP_User ) {
			return null;
		}

		// Check whether this user was already linked to a Furat customer.
		$existing = get_user_meta( $user_id, '_furafoza_customer_id', true );
		// If a mapping already exists, mark the status and return the stored ID.
		if ( $existing ) {
			update_user_meta( $user_id, '_furafoza_customer_sync_status', 'already_synced' );
			return $existing;
		}

		// Build the payload that will be sent to the remote API.
		$payload = $this->mapper->from_user( $user );
		// Choose the best available search key from the payload or user record.
		$name    = (string) ( $payload['license_number'] ?? $payload['email'] ?? $payload['name_en'] ?? $payload['name_ar'] ?? $user->display_name );
		// Search the remote service first so we can reuse an existing customer if possible.
		$found   = $this->api->search( $name );
		// Extract the first customer ID from the search response payload.
		$found_id = $this->first_id_from_response( $found->data() );

		// If an existing remote customer was found, save the relationship locally.
		if ( $found_id ) {
			return $this->save_user_success( $user_id, $found_id, 'matched', $attempt );
		}

		// No match was found, so create a new remote customer.
		$response = $this->api->create( $payload );
		// On success, store the new ID and return it.
		if ( $response->is_success() && $response->id() ) {
			return $this->save_user_success( $user_id, $response->id(), 'created', $attempt );
		}

		// Record the failure locally so the sync status is visible in WordPress.
		update_user_meta( $user_id, '_furafoza_customer_sync_status', 'failed' );
		// Persist the failure details for debugging and auditing.
		$this->record_failure( 'customer', $user_id, 'customer_sync', $response->message(), $attempt, $payload );
		// Return null to signal that sync did not complete successfully.
		return null;
	}

	/**
	 * Sync the customer associated with an order and return the Furat customer ID when available.
	 *
	 * @param WC_Order $order The WooCommerce order to sync.
	 * @param int $attempt The retry attempt number.
	 * @return int|string|null The remote customer ID when sync succeeds.
	 */
	public function sync_order_customer( WC_Order $order, int $attempt = 0 ): int|string|null {
		// If the order is tied to a WordPress customer, try syncing that user first.
		if ( $order->get_customer_id() ) {
			// Reuse the user sync logic so both paths share the same customer mapping rules.
			$customer_id = $this->sync_user( $order->get_customer_id(), $attempt );
			// Return immediately if the linked user sync produced a usable remote ID.
			if ( $customer_id ) {
				return $customer_id;
			}
		}

		// Check whether the order already has a stored remote customer ID.
		$existing = $order->get_meta( '_furafoza_customer_id' );
		// Reuse the existing order-level mapping if one is already present.
		if ( $existing ) {
			return $existing;
		}

		// Convert order data into the payload expected by the remote API.
		$payload = $this->mapper->from_order( $order );
		// Build the best available search key for matching against an existing customer.
		$name    = (string) ( $payload['license_number'] ?? $payload['email'] ?? $payload['name_en'] ?? $payload['name_ar'] ?? '' );
		// Search only when a usable lookup value exists.
		$found   = $name ? $this->api->search( $name ) : null;
		// Extract the first remote ID if the search returned any results.
		$found_id = $found ? $this->first_id_from_response( $found->data() ) : null;

		// Store the found ID on the order and save it back to the database.
		if ( $found_id ) {
			$order->update_meta_data( '_furafoza_customer_id', $found_id );
			$order->save();
			return $found_id;
		}

		// If no match exists, create a new remote customer from the order payload.
		$response = $this->api->create( $payload );
		// When creation succeeds, persist the new ID on the order.
		if ( $response->is_success() && $response->id() ) {
			$order->update_meta_data( '_furafoza_customer_id', $response->id() );
			$order->save();
			return $response->id();
		}

		// Add a note to the order so the failure is visible in the WooCommerce admin.
		$order->add_order_note( sprintf( 'Furat customer sync failed: %s', $response->message() ) );
		// Record the failure with enough context for debugging and support.
		$this->record_failure( 'order_customer', $order->get_id(), 'customer_sync', $response->message(), $attempt, $payload );
		// Return null to indicate the sync failed.
		return null;
	}

	/**
	 * Save the remote customer ID and success metadata for a WordPress user sync.
	 *
	 * @param int $user_id The WordPress user ID.
	 * @param int|string $furafoza_id The Furat customer ID.
	 * @param string $status The sync status to store.
	 * @param int $attempt The retry attempt number.
	 * @return int|string The remote customer ID.
	 */
	private function save_user_success( int $user_id, int|string $furafoza_id, string $status, int $attempt ): int|string {
		// Persist the mapped remote customer ID on the user profile.
		update_user_meta( $user_id, '_furafoza_customer_id', $furafoza_id );
		// Record when the sync completed.
		update_user_meta( $user_id, '_furafoza_customer_last_sync_at', current_time( 'mysql' ) );
		// Store the sync status so later code can see how this user was processed.
		update_user_meta( $user_id, '_furafoza_customer_sync_status', $status );
		// Write a success record to the sync history table.
		$this->history->record( array( 'entity_type' => 'customer', 'entity_id' => $user_id, 'operation' => 'customer_sync', 'status' => $status, 'furafoza_id' => (string) $furafoza_id, 'attempts' => $attempt ) );
		// Return the remote ID so callers can continue using it.
		return $furafoza_id;
	}

	/**
	 * Pull the first customer ID out of either a flat list response or a nested response.
	 *
	 * @param array<string, mixed>|list<mixed>|null $data API response data.
	 * @return int|string|null The first customer ID found in the response.
	 */
	private function first_id_from_response( ?array $data ): int|string|null {
		// Return nothing when the response has no data at all.
		if ( ! $data ) {
			return null;
		}
		// Handle the common case where the API returns a top-level list of customers.
		if ( isset( $data[0]['id'] ) ) {
			return $data[0]['id'];
		}
		// Handle the case where the API wraps list results under a data key.
		if ( isset( $data['data'][0]['id'] ) ) {
			return $data['data'][0]['id'];
		}
		// No ID was found in the response structure.
		return null;
	}

	/**
	 * Record a failure in both the logger and the sync history repository.
	 *
	 * @param string $type The entity type being synced.
	 * @param int $id The local entity ID.
	 * @param string $operation The operation name.
	 * @param string $message The failure message.
	 * @param int $attempt The retry attempt number.
	 * @param array<string, mixed> $context Additional failure context.
	 * @return void
	 */
	private function record_failure( string $type, int $id, string $operation, string $message, int $attempt, array $context ): void {
		// Emit a structured error log for operations monitoring.
		$this->logger->error( 'Furat customer sync failed.', compact( 'type', 'id', 'message' ) );
		// Save the failed attempt with the provided context for later investigation.
		$this->history->record( array( 'entity_type' => $type, 'entity_id' => $id, 'operation' => $operation, 'status' => 'failed', 'attempts' => $attempt, 'message' => $message, 'context' => $context ), true );
	}
}

