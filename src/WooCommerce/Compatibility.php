<?php
/**
 * WooCommerce compatibility declarations.
 *
 * @package FurafozaIntegration\WooCommerce
 */

namespace FurafozaIntegration\WooCommerce;

defined( "ABSPATH" ) || exit;

/**
 * Declares WooCommerce feature compatibility for the plugin.
 */
class Compatibility {
	/**
	 * Register WooCommerce feature compatibility declarations.
	 *
	 * @return void
	 */
	public static function declare(): void {
		add_action(
			'before_woocommerce_init',
			static function (): void {
				if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FURAFOZA_FILE, true );
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FURAFOZA_FILE, true );
				}
			}
		);
	}
}

