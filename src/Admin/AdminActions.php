<?php
/**
 * Admin actions.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\API\ApiClient;
use FurafozaIntegration\API\EndpointRegistry;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\Queue\QueueManager;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;

class AdminActions {
	// API client used for remote requests.
	private ApiClient $api;
	// Queue manager for background sync jobs.
	private QueueManager $queue;
	// Logger for recording admin actions.
	private Logger $logger;

	// Resolve dependencies from the container.
	public function __construct( Container $container ) {
		// Resolve the API client from the container.
		$this->api    = $container->get( ApiClient::class );
		// Resolve the queue manager from the container.
		$this->queue  = $container->get( QueueManager::class );
		// Resolve the logger from the container.
		$this->logger = $container->get( Logger::class );
	}

	// Register all admin action handlers.
	public function register(): void {
		// Hook test_connection action.
		add_action( 'admin_post_furafoza_test_connection', array( $this, 'test_connection' ) );
		// Hook resync_invoice action.
		add_action( 'admin_post_furafoza_resync_invoice', array( $this, 'resync_invoice' ) );
		// Hook manual_sync action.
		add_action( 'admin_post_furafoza_manual_sync', array( $this, 'manual_sync' ) );
		// Hook bulk_sync action.
		add_action( 'admin_post_furafoza_bulk_sync', array( $this, 'bulk_sync' ) );
		// Hook export_history action.
		add_action( 'admin_post_furafoza_export_history', array( $this, 'export_history' ) );
		// Hook clear_cache action.
		add_action( 'admin_post_furafoza_clear_cache', array( $this, 'clear_cache' ) );
		// Hook AJAX tax constants handler.
		add_action( 'wp_ajax_furafoza_tax_constants', array( $this, 'ajax_tax_constants' ) );
	}

	/**
	 * Handle AJAX request for tax constants from the remote API.
	 *
	 * @return void Sends JSON response to client.
	 */
	public function ajax_tax_constants(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to access tax constants.', 'furat-for-zatca-integration' ) ), 403 );
		}

		check_ajax_referer( 'furafoza_tax_constants', 'nonce' );

		$cached = get_transient( 'furafoza_tax_constants' );
		if ( is_array( $cached ) && $cached ) {
			wp_send_json_success( $cached );
		}

		$response = $this->api->get( EndpointRegistry::TAX_CONSTANTS );
		if ( ! $response->is_success() ) {
			$this->logger->warning( 'Furat tax constants fetch failed.', array( 'message' => $response->message(), 'status' => $response->status_code() ) );
			$status = $response->status_code() ?: 500;
			wp_send_json_error( array( 'message' => $response->message() ), $status );
		}

		$data = $response->data();
		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid tax constants response.', 'furat-for-zatca-integration' ) ), 500 );
		}

		$tax_types = $data['TaxTypes'] ?? $data['taxTypes'] ?? $data['tax_types'] ?? array();
		$taxes = $data['TAXES'] ?? $data['taxes'] ?? array();
		$tax_names = $data['TAXES_NAME_REASONS'] ?? $data['taxes_name_reasons'] ?? array();

		$payload = array(
			'TaxTypes' => is_array( $tax_types ) ? array_values( $tax_types ) : array(),
			'TAXES' => is_array( $taxes ) ? $taxes : array(),
			'TAXES_NAME_REASONS' => is_array( $tax_names ) ? $tax_names : array(),
		);

		set_transient( 'furafoza_tax_constants', $payload, HOUR_IN_SECONDS );
		wp_send_json_success( $payload );
	}

	/**
	 * Test the remote connection and update connection status.
	 *
	 * @return void
	 */
	public function test_connection(): void {
		$this->guard( 'furafoza_test_connection' );
		$response = $this->api->get( EndpointRegistry::CURRENCIES );

		$settings = get_option( SettingsRepository::OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();

		if ( $response->is_success() ) {
			$settings['is_connected'] = 'yes';
		}else {
			$settings['is_connected'] = 'no';
		}
		
		update_option( SettingsRepository::OPTION, $settings );

		$this->logger->info( 'Furat connection test executed.', array( 'success' => $response->is_success(), 'status' => $response->status_code() ) );
		$this->redirect_notice( $response->is_success() ? 'success' : 'error', $response->is_success() ? __( 'Furat connection succeeded.', 'furat-for-zatca-integration' ) : $response->message() );
	}

	/**
	 * Rebuild the invoice sync job for the selected order.
	 */
	public function resync_invoice(): void {
		$this->guard( 'furafoza_resync_invoice', 'edit_shop_orders' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = absint( $_GET['order_id'] ?? 0 );
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$order->delete_meta_data( '_furafoza_invoice_id' );
				$order->save();
				$this->queue->enqueue_invoice( $order_id );
			}
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'edit.php?post_type=shop_order' ) );
		exit;
	}

	/**
	 * Queue a manual sync for the selected entity type and ID.
	 */
	public function manual_sync(): void {
		$this->guard( 'furafoza_manual_sync' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = sanitize_key( $_GET['type'] ?? '' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id   = absint( $_GET['id'] ?? 0 );
		if ( $id ) {
			match ( $type ) {
				'customer' => $this->queue->enqueue_customer( $id ),
				'item'     => $this->queue->enqueue_item( $id ),
				'invoice'  => $this->queue->enqueue_invoice( $id ),
				'payment'  => $this->queue->enqueue_payment( $id ),
				default    => null,
			};
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	/**
	 * Queue a small bulk sync batch from the admin tools page.
	 */
	public function bulk_sync(): void {
		$this->guard( 'furafoza_bulk_sync' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type  = sanitize_key( $_GET['type'] ?? '' );
		$count = 0;

		if ( 'customers' === $type ) {
			foreach ( get_users( array( 'number' => 50, 'fields' => 'ID' ) ) as $user_id ) {
				$this->queue->enqueue_customer( (int) $user_id );
				++$count;
			}
		}

		if ( 'products' === $type ) {
			foreach ( wc_get_products( array( 'limit' => 50, 'return' => 'ids' ) ) as $product_id ) {
				$this->queue->enqueue_item( (int) $product_id );
				++$count;
			}
		}

		if ( 'orders' === $type || 'payments' === $type ) {
			foreach ( wc_get_orders( array( 'limit' => 50, 'return' => 'ids' ) ) as $order_id ) {
				'orders' === $type ? $this->queue->enqueue_invoice( (int) $order_id ) : $this->queue->enqueue_payment( (int) $order_id );
				++$count;
			}
		}

		wp_safe_redirect( add_query_arg( 'furafoza_bulk_count', $count, wp_get_referer() ?: admin_url( 'admin.php?page=furafoza-tools' ) ) );
		exit;
	}

	/**
	 * Export the sync history table as a CSV download.
	 */
	public function export_history(): void {
		$this->guard( 'furafoza_export_history' );
		global $wpdb;

		$table = $wpdb->prefix . 'furafoza_sync_history';
		$rows  = $wpdb->get_results( "SELECT id, entity_type, entity_id, operation, status, furafoza_id, attempts, message, updated_at FROM {$table} ORDER BY id DESC LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=furafoza-sync-history.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'id', 'entity_type', 'entity_id', 'operation', 'status', 'furafoza_id', 'attempts', 'message', 'updated_at' ) );
		foreach ( $rows ?: array() as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function clear_cache(): void {
		$this->guard( 'furafoza_clear_cache' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = sanitize_key( wp_unslash( $_GET['cache_type'] ?? '' ) );
		$transients = array(
			'tax_constants' => 'furafoza_tax_constants',
			'currencies'    => 'furafoza_currencies',
			'payment_types' => 'furafoza_payment_types',
		);

		if ( isset( $transients[ $type ] ) ) {
			delete_transient( $transients[ $type ] );

			/* translators: %s: Cache type name (e.g. tax constants). */
			$message = sprintf( __( 'Furat %s cache cleared successfully.', 'furat-for-zatca-integration' ), str_replace( '_', ' ', $type ) );
			$url = add_query_arg( array(
				'furafoza_notice'     => 'success',
				'furafoza_notice_msg' => rawurlencode( $message ),
			), wp_get_referer() ?: admin_url( 'admin.php?page=furafoza-tools' ) );

			wp_safe_redirect( $url );
			exit;
		}

		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=furafoza-tools' ) );
		exit;
	}

	private function guard( string $nonce_action, string $capability = 'manage_woocommerce' ): void {
		if ( ! current_user_can( $capability ) || ! check_admin_referer( $nonce_action ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this Furat action.', 'furat-for-zatca-integration' ) );
		}
	}

	private function redirect_notice( string $type, string $message ): void {
		$url = add_query_arg(
			array(
				'page'             => 'wc-settings',
				'tab'              => 'furafoza',
				'furafoza_notice'     => $type,
				'furafoza_notice_msg' => rawurlencode( $message ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
