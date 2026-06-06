<?php
/**
 * Order list columns handler. Adds a synchronization status column to the WooCommerce orders list.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Utilities\OrderUtil;
use FurafozaIntegration\SettingsRepository;
use WC_Order;

/**
 * Class OrderListColumns
 * Handles the addition and rendering of custom columns in the WooCommerce order list table (Legacy and HPOS).
 */
class OrderListColumns {

	/**
	 * Register the hooks to modify the order list table based on storage mode.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( $this->is_hpos_enabled() ) {
			// HPOS-based orders (Custom Table).
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_status_column' ) );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_status_column' ), 10, 2 );
		} else {
			// Post-based orders (Legacy).
			add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_status_column' ) );
			add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_status_column' ), 10, 2 );
		}
	}

	/**
	 * Add the Furat Sync column header before the Date column.
	 *
	 * @param array<string, string> $columns Existing table columns.
	 * @return array<string, string> Modified table columns.
	 */
	public function add_status_column( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			// Place before the total column (Legacy uses 'order_total', HPOS uses 'total').
			if ( 'order_total' === $key || 'total' === $key ) {
				$new_columns['furafoza_sync_status'] = __( 'Furat Sync', 'furat-for-zatca-integration' );
			}
			$new_columns[ $key ] = $label;
		}

		return $new_columns;
	}

	/**
	 * Render the synchronization status badge for each order row.
	 *
	 * @param string $column            The column name.
	 * @param int|WC_Order $order_id_or_obj The current order ID (Legacy) or Order object (HPOS).
	 * @return void
	 */
	public function render_status_column( string $column, $order_id_or_obj ): void {
		if ( 'furafoza_sync_status' !== $column ) {
			return;
		}

		// Load the order object regardless of storage mode.
		$order = $order_id_or_obj instanceof WC_Order ? $order_id_or_obj : wc_get_order( $order_id_or_obj );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// Check for the remote transaction identifier.
		$transaction_id = $order->get_meta( '_furafoza_transaction_id' );
        // if order status is't completed or processing show pending
        $order_status = $order->get_status();
        // get settings order_statuses that are considered synced
        $settings = new SettingsRepository();
        $synced_statuses = $settings->get( 'order_statuses' );
        $status = match ( true ) {
            in_array( $order_status, array( 'cancelled', 'failed' ), true ) => array(
                'label' => __( 'Cancelled', 'furat-for-zatca-integration' ),
                'bg'    => '#e5e5e5',
                'text'  => '#454545',
            ),

            ! in_array( $order_status, $synced_statuses, true ) => array(
                'label' => __( 'Pending', 'furat-for-zatca-integration' ),
                'bg'    => '#f8dda7',
                'text'  => '#573b00',
            ),

            ! empty( $transaction_id ) => array(
                'label' => __( 'Synced', 'furat-for-zatca-integration' ),
                'bg'    => '#c6e1c6',
                'text'  => '#2c4700',
            ),

            default => array(
                'label' => __( 'Not Synced', 'furat-for-zatca-integration' ),
                'bg'    => '#eba3a3',
                'text'  => '#570000',
            ),
        };

        $status_label = $status['label'];
        $bg_color     = $status['bg'];
        $text_color   = $status['text'];

		printf(
			'<span class="furafoza-sync-badge" style="background-color: %1$s; color: %2$s; padding: 2px 8px; border-radius: 4px; font-weight: 400; font-size: 13px; display: inline-block; white-space: nowrap;">%3$s</span>',
			esc_attr( $bg_color ),
			esc_attr( $text_color ),
			esc_html( $status_label )
		);
	}

	/**
	 * Detect if HPOS (Custom Orders Table) is enabled.
	 */
	private function is_hpos_enabled(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}
}