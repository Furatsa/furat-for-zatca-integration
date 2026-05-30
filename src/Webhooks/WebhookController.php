<?php
/**
 * REST webhook controller.
 *
 * @package FuratWooCommerce\Webhooks
 */

namespace FuratWooCommerce\Webhooks;

defined( "ABSPATH" ) || exit;

use FuratWooCommerce\Database\SyncHistoryRepository;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\Queue\QueueManager;
use FuratWooCommerce\Support\Container;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Receives Furat webhooks and routes them to background handlers.
 */
class WebhookController {
	// Verifier used to validate webhook signatures.
	private SignatureVerifier $verifier;
	// Queue manager for async event processing.
	private QueueManager $queue;
	// History repository for logging webhook events.
	private SyncHistoryRepository $history;
	// Logger for recording errors and diagnostics.
	private Logger $logger;

	// Resolve webhook handler dependencies.
	public function __construct( Container $container ) {
		// Resolve the signature verifier from the container.
		$this->verifier = $container->get( SignatureVerifier::class );
		// Resolve the queue manager from the container.
		$this->queue    = $container->get( QueueManager::class );
		// Resolve the history repository from the container.
		$this->history  = $container->get( SyncHistoryRepository::class );
		// Resolve the logger from the container.
		$this->logger   = $container->get( Logger::class );
	}

	// Register the webhook REST endpoint and event handler.
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( QueueManager::WEBHOOK, array( $this, 'process_event' ), 10, 2 );
	}

	/**
	 * Register the public webhook endpoint used by Furat.
	 */
	public function routes(): void {
		register_rest_route(
			'furat/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Validate the signature, capture the event, and enqueue the payload.
	 */
	public function receive( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->verifier->verify( $request ) ) {
			$this->logger->warning( 'Rejected Furat webhook with invalid signature.' );
			return new WP_REST_Response( array( 'message' => 'Invalid signature' ), 401 );
		}

		$payload = json_decode( $request->get_body(), true );
		if ( ! is_array( $payload ) ) {
			return new WP_REST_Response( array( 'message' => 'Invalid JSON' ), 400 );
		}

		$event = sanitize_key( (string) ( $payload['event'] ?? $payload['type'] ?? '' ) );
		if ( '' === $event ) {
			return new WP_REST_Response( array( 'message' => 'Missing event' ), 422 );
		}

		do_action( 'furat_wc_webhook_received', $event, $payload );
		$this->history->record( array( 'entity_type' => 'webhook', 'entity_id' => 0, 'operation' => $event, 'status' => 'received', 'context' => $payload ) );
		$this->queue->enqueue_webhook( $event, $payload );

		return new WP_REST_Response( array( 'queued' => true ), 202 );
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function process_event( string $event, array $payload ): void {
		// Route each event to a dedicated handler so webhook behavior stays easy to extend.
		match ( $event ) {
			'invoice.updated' => $this->invoice_updated( $payload ),
			'payment.created' => $this->payment_created( $payload ),
			'payment.failed'  => $this->payment_failed( $payload ),
			'customer.updated' => $this->customer_updated( $payload ),
			default           => $this->logger->warning( 'Unsupported Furat webhook event.', compact( 'event' ) ),
		};
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	private function invoice_updated( array $payload ): void {
		$invoice_id = (string) ( $payload['invoice_id'] ?? $payload['data']['id'] ?? '' );
		$status     = (string) ( $payload['status'] ?? $payload['data']['status'] ?? '' );
		$order      = $this->find_order_by_meta( '_furat_invoice_id', $invoice_id );
		if ( $order ) {
			$order->update_meta_data( '_furat_invoice_status', $status );
			$order->add_order_note( sprintf( 'Furat invoice updated: %s', $status ) );
			$order->save();
		}
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	private function payment_created( array $payload ): void {
		$payment_id = (string) ( $payload['payment_id'] ?? $payload['data']['id'] ?? '' );
		$order      = $this->find_order_by_meta( '_furat_payment_id', $payment_id );
		if ( $order ) {
			$order->update_meta_data( '_furat_payment_status', 'paid' );
			$order->add_order_note( 'Furat payment created webhook received.' );
			$order->save();
		}
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	private function payment_failed( array $payload ): void {
		$payment_id = (string) ( $payload['payment_id'] ?? $payload['data']['id'] ?? '' );
		$order      = $this->find_order_by_meta( '_furat_payment_id', $payment_id );
		if ( $order ) {
			$order->update_meta_data( '_furat_payment_status', 'failed' );
			$order->add_order_note( 'Furat payment failed webhook received.' );
			$order->save();
		}
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	private function customer_updated( array $payload ): void {
		$this->history->record( array( 'entity_type' => 'customer', 'entity_id' => 0, 'operation' => 'customer.updated', 'status' => 'received', 'furat_id' => (string) ( $payload['customer_id'] ?? $payload['data']['id'] ?? '' ), 'context' => $payload ) );
	}

	private function find_order_by_meta( string $key, string $value ): \WC_Order|false {
		if ( '' === $value ) {
			return false;
		}
		
		// Look up the order by the stored Furat identifier instead of scanning the full order table.
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'return'     => 'objects',
			)
		);

		return $orders[0] ?? false;
	}
}

