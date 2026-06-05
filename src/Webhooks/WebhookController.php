<?php
/**
 * REST webhook controller.
 *
 * @package FurafozaIntegration\Webhooks
 */

namespace FurafozaIntegration\Webhooks;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\Queue\QueueManager;
use FurafozaIntegration\Support\Container;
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
			'furafoza/v1',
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

		do_action( 'furafoza_webhook_received', $event, $payload );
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
			'transactions_zatca' => $this->transaction_updated( $payload ),
			'zatca_refund' => $this->refund_created( $payload ),
			default           => $this->logger->warning( 'Unsupported Furat webhook event.', compact( 'event' ) ),
		};
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	private function refund_created( array $payload ): void {
		$transaction_id = (string) ( $payload['transaction_id'] ?? '' );
		$zatca_status   = (string) ( $payload['zatca_status'] ?? '' );
		$status	 		= $zatca_status === 'SUCCESS' || $zatca_status === 'SUCCESS_WITH_WARNING' ? 'Refunded' : 'Zatca Failed';
		$pdf_url     	= (string) ( $payload['zatca_pdf'] ?? '' );
		$order      	= $this->find_order_by_meta( '_furafoza_transaction_id', $transaction_id );
		
		if ( $order ) {
			$order->update_meta_data( '_furafoza_refund_status', $zatca_status );
			$order->add_order_note( sprintf( 'Furat Zatca Refund updated: %s', $zatca_status ) );
			$order->update_meta_data( '_furafoza_invoice_status', $status );
			$order->add_order_note( sprintf( 'Furat invoice updated: %s', $status ) );
			$order->update_meta_data( '_furafoza_refund_pdf_url', $pdf_url );
			$order->add_order_note( sprintf( 'Furat Zatca Refund PDF updated: %s', $pdf_url ) );
			$order->save();
		}
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	private function transaction_updated( array $payload ): void {
		$transaction_id = (string) ( $payload['transaction_id'] ?? $payload['id'] ?? '' );
		$zatca_status   = (string) ( $payload['zatca_status'] ?? '' );
		$status	 		= $zatca_status === 'SUCCESS' || $zatca_status === 'SUCCESS_WITH_WARNING' ? 'Paid' : 'Zatca Failed';
		$pdf_url     	= (string) ( $payload['zatca_pdf'] ?? '' );
		$order      	= $this->find_order_by_meta( '_furafoza_transaction_id', $transaction_id );
		
		if ( $order ) {
			$order->update_meta_data( '_furafoza_transaction_status', $zatca_status );
			$order->add_order_note( sprintf( 'Furat Zatca transaction updated: %s', $zatca_status ) );
			$order->update_meta_data( '_furafoza_invoice_status', $status );
			$order->add_order_note( sprintf( 'Furat invoice updated: %s', $status ) );
			$order->update_meta_data( '_furafoza_transaction_pdf_url', $pdf_url );
			$order->add_order_note( sprintf( 'Furat Zatca PDF updated: %s', $pdf_url ) );
			$order->save();
		}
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

