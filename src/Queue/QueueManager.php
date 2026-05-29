<?php
/**
 * Action Scheduler queue manager.
 *
 * @package FuratWooCommerce\Queue
 */

namespace FuratWooCommerce\Queue;

defined( "ABSPATH" ) || exit;

use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\Services\CustomerSyncService;
use FuratWooCommerce\Services\InvoiceSyncService;
use FuratWooCommerce\Services\ItemSyncService;
use FuratWooCommerce\Services\PaymentSyncService;
use FuratWooCommerce\SettingsRepository;
use FuratWooCommerce\Support\Container;

/**
 * Schedules and retries background sync jobs through Action Scheduler.
 */
class QueueManager {
	public const CUSTOMER_SYNC = 'furat_wc_customer_sync';
	public const ITEM_SYNC     = 'furat_wc_item_sync';
	public const INVOICE_SYNC  = 'furat_wc_invoice_sync';
	public const PAYMENT_SYNC  = 'furat_wc_payment_sync';
	public const REFUND_SYNC   = 'furat_wc_refund_sync';
	public const WEBHOOK       = 'furat_wc_webhook';

	private SettingsRepository $settings;
	private Logger $logger;

	public function __construct( private readonly Container $container ) {
		$this->settings = $container->get( SettingsRepository::class );
		$this->logger   = $container->get( Logger::class );
	}

	public function register(): void {
		add_action( self::CUSTOMER_SYNC, array( $this, 'handle_customer_sync' ), 10, 2 );
		add_action( self::ITEM_SYNC, array( $this, 'handle_item_sync' ), 10, 2 );
		add_action( self::INVOICE_SYNC, array( $this, 'handle_invoice_sync' ), 10, 2 );
		add_action( self::PAYMENT_SYNC, array( $this, 'handle_payment_sync' ), 10, 2 );
		add_action( self::REFUND_SYNC, array( $this, 'handle_refund_sync' ), 10, 3 );
	}

	public function enqueue_customer( int $user_id ): void {
		$this->enqueue_unique( self::CUSTOMER_SYNC, array( 'user_id' => $user_id, 'attempt' => 0 ), 'furat_customer_sync' );
	}

	public function enqueue_item( int $product_id ): void {
		$this->enqueue_unique( self::ITEM_SYNC, array( 'product_id' => $product_id, 'attempt' => 0 ), 'furat_item_sync' );
	}

	public function enqueue_invoice( int $order_id ): void {
		$this->enqueue_unique( self::INVOICE_SYNC, array( 'order_id' => $order_id, 'attempt' => 0 ), 'furat_invoice_sync' );
	}

	public function enqueue_payment( int $order_id ): void {
		$this->enqueue_unique( self::PAYMENT_SYNC, array( 'order_id' => $order_id, 'attempt' => 0 ), 'furat_payment_sync' );
	}

	public function enqueue_refund( int $refund_id, int $order_id ): void {
		$this->enqueue_unique( self::REFUND_SYNC, array( 'refund_id' => $refund_id, 'order_id' => $order_id, 'attempt' => 0 ), 'furat_payment_sync' );
	}

	/**
	 * Queue webhook processing asynchronously so the REST endpoint can reply fast.
	 */
	public function enqueue_webhook( string $event, array $payload ): void {
		as_enqueue_async_action( self::WEBHOOK, array( 'event' => $event, 'payload' => $payload ), 'furat_webhook', true );
	}

	public function handle_customer_sync( int $user_id, int $attempt = 0 ): void {
		$result = $this->container->get( CustomerSyncService::class )->sync_user( $user_id, $attempt );
		$this->retry_if_needed( self::CUSTOMER_SYNC, array( 'user_id' => $user_id ), $attempt, null !== $result );
	}

	public function handle_item_sync( int $product_id, int $attempt = 0 ): void {
		$result = $this->container->get( ItemSyncService::class )->sync_product( $product_id, $attempt );
		$this->retry_if_needed( self::ITEM_SYNC, array( 'product_id' => $product_id ), $attempt, null !== $result );
	}

	public function handle_invoice_sync( int $order_id, int $attempt = 0 ): void {
		$result = $this->container->get( InvoiceSyncService::class )->sync_order( $order_id, $attempt );
		$this->retry_if_needed( self::INVOICE_SYNC, array( 'order_id' => $order_id ), $attempt, null !== $result );
	}

	public function handle_payment_sync( int $order_id, int $attempt = 0 ): void {
		$result = $this->container->get( PaymentSyncService::class )->sync_payment( $order_id, $attempt );
		$this->retry_if_needed( self::PAYMENT_SYNC, array( 'order_id' => $order_id ), $attempt, null !== $result );
	}

	public function handle_refund_sync( int $refund_id, int $order_id, int $attempt = 0 ): void {
		$result = $this->container->get( PaymentSyncService::class )->sync_refund( $refund_id, $order_id, $attempt );
		$this->retry_if_needed( self::REFUND_SYNC, array( 'refund_id' => $refund_id, 'order_id' => $order_id ), $attempt, null !== $result );
	}

	/**
	 * @param array<string, mixed> $args Args.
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
	 * @param array<string, mixed> $base_args Args without attempt.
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

		$delay = (int) apply_filters( 'furat_wc_retry_delay', min( 3600, 60 * ( 2 ** $next_attempt ) ), $hook, $next_attempt, $base_args );
		as_schedule_single_action( time() + $delay, $hook, array_merge( $base_args, array( 'attempt' => $next_attempt ) ), 'furat_retry', true );
	}
}

