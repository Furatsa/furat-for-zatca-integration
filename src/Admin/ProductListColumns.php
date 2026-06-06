<?php
/**
 * Product list columns handler. Adds a synchronization status column to the WooCommerce products list.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class ProductListColumns
 * Handles the addition and rendering of custom columns in the WooCommerce product list table.
 */
class ProductListColumns {

	/**
	 * Register the hooks to modify the product list table.
	 *
	 * @return void
	 */
	public function register(): void {
		// Add the column header.
		add_filter( 'manage_edit-product_columns', array( $this, 'add_status_column' ) );
		// Render the column content.
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_status_column' ), 10, 2 );
	}

	/**
	 * Add the Furafoza synchronization status column to the products list.
	 *
	 * @param array<string, string> $columns Existing table columns.
	 * @return array<string, string> Modified table columns.
	 */
	public function add_status_column( array $columns ): array {

        $new_columns = array();
        // Insert the new column after the 'SKU' column.
        foreach ( $columns as $key => $label ) {

            if ( 'sku' === $key ) {
                $new_columns['furafoza_sync_status'] =
                    __( 'Furat Sync', 'furat-for-zatca-integration' );
            }

            $new_columns[ $key ] = $label;
        }

        return $new_columns;
	}

	/**
	 * Render the synchronization status badge for each product row.
	 *
	 * @param string $column  The column name.
	 * @param int    $post_id The current product (post) ID.
	 * @return void
	 */
	public function render_status_column( string $column, int $post_id ): void {
		if ( 'furafoza_sync_status' !== $column ) {
			return;
		}

		// Load the product object (handles both simple and variable products).
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		// Check if the product has a valid remote Furafoza ID.
		$furafoza_id = $product->get_meta( '_furafoza_item_id' );

		if ( ! empty( $furafoza_id ) ) {
			$status_label = __( 'Synced', 'furat-for-zatca-integration' );
			$bg_color     = '#c6e1c6'; // Greenish background
			$text_color   = '#5b841b'; // Greenish text
		} else {
			$status_label = __( 'Not Synced', 'furat-for-zatca-integration' );
			$bg_color     = '#eba3a3'; // Reddish background
			$text_color   = '#a00';    // Reddish text
		}

		// Output the status as a styled admin badge.
		printf(
			'<span class="furafoza-sync-badge" style="background-color: %1$s; color: %2$s; padding: 2px 8px; border-radius: 4px; font-weight: 600; font-size: 11px; display: inline-block; white-space: nowrap;">%3$s</span>',
			esc_attr( $bg_color ),
			esc_attr( $text_color ),
			esc_html( $status_label )
		);
	}
}