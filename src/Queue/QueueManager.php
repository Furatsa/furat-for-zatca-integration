<?php
/**
 * Action Scheduler queue manager. Schedules and retries background sync jobs through Action Scheduler.
 *
 * @package FurafozaIntegration\Queue
 */

namespace FurafozaIntegration\Queue;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\Services\CustomerSyncService;
use FurafozaIntegration\Services\InvoiceSyncService;
use FurafozaIntegration\Services\ItemSyncService;
use FurafozaIntegration\Services\PaymentSyncService;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;

class QueueManager {
	// Action name for customer sync jobs.
	public const CUSTOMER_SYNC = 'furafoza_customer_sync';
	// Action name for item sync jobs.
	public const ITEM_SYNC     = 'furafoza_item_sync';
	// Action name for invoice sync jobs.
	public const INVOICE_SYNC  = 'furafoza_invoice_sync';
	// Action name for payment sync jobs.
	public const PAYMENT_SYNC  = 'furafoza_payment_sync';
	// Action name for refund sync jobs.
	public const REFUND_SYNC   = 'furafoza_refund_sync';
	// Action name for webhook event processing.
	public const WEBHOOK       = 'furafoza_webhook';

	// Settings used for sync configuration.
	private SettingsRepository $settings;
	// Logger for recording sync failures.
	private Logger $logger;

	// Store the container for resolving sync services.
	public function __construct( private readonly Container $container ) {
		// Resolve the settings repository from the container.
		$this->settings = $container->get( SettingsRepository::class );
		// Resolve the logger from the container.
		$this->logger   = $container->get( Logger::class );
	}

	/**
	 * Register Action Scheduler hooks for all sync job types.
	 *
	 * @return void
	 */
	// Register all action scheduler handlers.
	public function register(): void {
		add_action( self::CUSTOMER_SYNC, array( $this, 'handle_customer_sync' ), 10, 2 );
		add_action( self::ITEM_SYNC, array( $this, 'handle_item_sync' ), 10, 2 );
		add_action( self::INVOICE_SYNC, array( $this, 'handle_invoice_sync' ), 10, 2 );
		add_action( self::PAYMENT_SYNC, array( $this, 'handle_payment_sync' ), 10, 2 );
		add_action( self::REFUND_SYNC, array( $this, 'handle_refund_sync' ), 10, 3 );
	}

	/**
	 * Enqueue a customer sync job.
	 *
	 * @param int $user_id The WordPress user ID.
	 * @return void
	 */
	public function enqueue_customer( int $user_id ): void {
		$this->enqueue_unique( self::CUSTOMER_SYNC, array( 'user_id' => $user_id, 'attempt' => 0 ), 'furafoza_customer_sync' );
	}

	/**
	 * Enqueue a product sync job.
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return void
	 */
	public function enqueue_item( int $product_id ): void {
		$this->enqueue_unique( self::ITEM_SYNC, array( 'product_id' => $product_id, 'attempt' => 0 ), 'furafoza_item_sync' );
	}

	/**
	 * Enqueue an invoice sync job.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @return void
	 */
	public function enqueue_invoice( int $order_id ): void {
		$this->enqueue_unique( self::INVOICE_SYNC, array( 'order_id' => $order_id, 'attempt' => 0 ), 'furafoza_invoice_sync' );
	}

	/**
	 * Enqueue a payment sync job.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @return void
	 */
	public function enqueue_payment( int $order_id ): void {
		$this->enqueue_unique( self::PAYMENT_SYNC, array( 'order_id' => $order_id, 'attempt' => 0 ), 'furafoza_payment_sync' );
	}

	/**
	 * Enqueue a refund sync job.
	 *
	 * @param int $refund_id The WooCommerce refund ID.
	 * @param int $order_id The parent WooCommerce order ID.
	 * @return void
	 */
	public function enqueue_refund( int $refund_id, int $order_id ): void {
		$this->enqueue_unique( self::REFUND_SYNC, array( 'refund_id' => $refund_id, 'order_id' => $order_id, 'attempt' => 0 ), 'furafoza_payment_sync' );
	}

	/**
	 * Queue webhook processing asynchronously so the REST endpoint can reply fast.
	 *
	 * @param string $event The webhook event name.
	 * @param array<string, mixed> $payload The webhook payload.
	 * @return void
	 */
	public function enqueue_webhook( string $event, array $payload ): void {
		as_enqueue_async_action( self::WEBHOOK, array( 'event' => $event, 'payload' => $payload ), 'furafoza_webhook', true );
	}

	/**
	 * Run a customer sync job and schedule retries when needed.
	 *
	 * @param int $user_id The WordPress user ID.
	 * @param int $attempt The current retry attempt.
	 * @return void
	 */
	public function handle_customer_sync( int $user_id, int $attempt = 0 ): void {
		$result = $this->container->get( CustomerSyncService::class )->sync_user( $user_id, $attempt );
		$this->retry_if_needed( self::CUSTOMER_SYNC, array( 'user_id' => $user_id ), $attempt, null !== $result );
	}

	/**
	 * Run a product sync job and schedule retries when needed.
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @param int $attempt The current retry attempt.
	 * @return void
	 */
	public function handle_item_sync( int $product_id, int $attempt = 0 ): void {
		$result = $this->container->get( ItemSyncService::class )->sync_product( $product_id, $attempt );
		$this->retry_if_needed( self::ITEM_SYNC, array( 'product_id' => $product_id ), $attempt, null !== $result );
	}

	/**
	 * Run an invoice sync job and schedule retries when needed.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @param int $attempt The current retry attempt.
	 * @return void
	 */
	public function handle_invoice_sync( int $order_id, int $attempt = 0 ): void {
		$result = $this->container->get( InvoiceSyncService::class )->sync_order( $order_id, $attempt );
		$this->retry_if_needed( self::INVOICE_SYNC, array( 'order_id' => $order_id ), $attempt, null !== $result );
	}

	/**
	 * Run a payment sync job and schedule retries when needed.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @param int $attempt The current retry attempt.
	 * @return void
	 */
	public function handle_payment_sync( int $order_id, int $attempt = 0 ): void {
		$result = $this->container->get( PaymentSyncService::class )->sync_payment( $order_id, $attempt );
		$this->retry_if_needed( self::PAYMENT_SYNC, array( 'order_id' => $order_id ), $attempt, null !== $result );
	}

	/**
	 * Run a refund sync job and schedule retries when needed.
	 *
	 * @param int $refund_id The WooCommerce refund ID.
	 * @param int $order_id The parent WooCommerce order ID.
	 * @param int $attempt The current retry attempt.
	 * @return void
	 */
	public function handle_refund_sync( int $refund_id, int $order_id, int $attempt = 0 ): void {
		$result = $this->container->get( PaymentSyncService::class )->sync_refund( $refund_id, $order_id, $attempt );
		$this->retry_if_needed( self::REFUND_SYNC, array( 'refund_id' => $refund_id, 'order_id' => $order_id ), $attempt, null !== $result );
	}

	/**
	 * Enqueue a job only when Action Scheduler is available and no duplicate is pending.
	 *
	 * @param string $hook The Action Scheduler hook name.
	 * @param array<string, mixed> $args The action arguments.
	 * @param string $group The action group.
	 * @return void
	 */
	private function enqueue_unique( string $hook, array $args, string $group ): void {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			$this->logger->warning( 'Action Scheduler is not available.' );
			return;
		}

		// Skip duplicate pending actions so repeated hooks do not create a backlog.
		if ( function_exists( 'as_next_scheduled_action' ) && as_next_scheduled_action( $hook, $args, $group ) ) {
			$this->logger->debug( 'Duplicate Furat action skipped.', compact( 'hook', 'args', 'group' ) );
			return;
		}

		as_enqueue_async_action( $hook, $args, $group, true );
	}

	/**
	 * Retry a failed action using exponential backoff when retries remain.
	 *
	 * @param string $hook The Action Scheduler hook name.
	 * @param array<string, mixed> $base_args Action arguments without the attempt value.
	 * @param int $attempt The current retry attempt.
	 * @param bool $success Whether the previous attempt succeeded.
	 * @return void
	 */
	private function retry_if_needed( string $hook, array $base_args, int $attempt, bool $success ): void {
		if ( $success ) {
			return;
		}

		// Exponential backoff keeps failures from hammering the remote API.
		$next_attempt = $attempt + 1;
		if ( $next_attempt >= $this->settings->max_retry_attempts() ) {
			$this->logger->error( 'Furat action reached maximum retry attempts.', compact( 'hook', 'base_args', 'attempt' ) );
			return;
		}
		// Calculate the delay using exponential backoff with a maximum of 1 hour, and allow it to be filtered for testing or special cases.
		$delay = (int) apply_filters( 'furafoza_retry_delay', min( 3600, 60 * ( 2 ** $next_attempt ) ), $hook, $next_attempt, $base_args );
		as_schedule_single_action( time() + $delay, $hook, array_merge( $base_args, array( 'attempt' => $next_attempt ) ), 'furafoza_retry', true );
	}
}

