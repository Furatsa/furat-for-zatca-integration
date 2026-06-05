<?php
/**
 * Item payload mapper. Maps WooCommerce products into the payload expected by the remote item API.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use WC_Product;

class ItemPayloadMapper {
	/**
	 * Build an item payload from a WooCommerce product.
	 *
	 * @param WC_Product $product The WooCommerce product.
	 * @return array<string, mixed> The mapped item payload.
	 */
	public function from_product( WC_Product $product ): array {
		// Build the payload using product data and WooCommerce helpers.
		$payload = array(
			'name'             => $product->get_name(),
			'price'            => (float) wc_format_decimal( $product->get_price() ?: 0 ),
			'description'      => wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ),
			'barcode'          => $product->get_sku(),
			'stock_management' => $product->get_stock_quantity() ?: 0,
			'reorder_level'    => 0,
		);

		// Remove empty values and allow other code to modify the payload.
		return apply_filters( 'furafoza_item_payload', array_filter( $payload, static fn ( mixed $value ): bool => '' !== $value && null !== $value ), $product );
	}
}

