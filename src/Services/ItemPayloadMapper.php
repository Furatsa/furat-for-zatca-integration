<?php
/**
 * Item payload mapper.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use WC_Product;

class ItemPayloadMapper {
	/**
	 * @return array<string, mixed>
	 */
	public function from_product( WC_Product $product ): array {
		$payload = array(
			'name'             => $product->get_name(),
			'price'            => (float) wc_format_decimal( $product->get_price() ?: 0 ),
			'description'      => wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ),
			'barcode'          => $product->get_sku(),
			'stock_management' => $product->get_stock_quantity() ?: 0,
			'reorder_level'    => 0,
		);

		return apply_filters( 'furat_wc_item_payload', array_filter( $payload, static fn ( mixed $value ): bool => '' !== $value && null !== $value ), $product );
	}
}

