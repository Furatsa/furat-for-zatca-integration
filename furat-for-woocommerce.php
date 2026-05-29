<?php
/**
 * Plugin Name: Furat integration for WC
 * Plugin URI: https://furat.sa/furat-integration-for-wc
 * Description: Synchronizes WooCommerce customers, items, invoices, payments, and refunds with the Furat billing API.
 * Version: 0.1.0
 * Author: Furat Team
 * Text Domain: furat-integration-for-wc
 * Domain Path: /languages
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.3
* License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
* License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
* License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package FuratWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'FURAT_WC_VERSION', '0.1.0' );
define( 'FURAT_WC_FILE', __FILE__ );
define( 'FURAT_WC_PATH', __DIR__ . '/' );
define( 'FURAT_WC_URL', plugin_dir_url( __FILE__ ) );

if ( PHP_VERSION_ID < 80200 ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Furat WooCommerce Integration requires PHP 8.2 or newer.', 'furat-integration-for-wc' )
			);
		}
	);
	return;
}

$furat_wc_autoload = FURAT_WC_PATH . 'vendor/autoload.php';

if ( file_exists( $furat_wc_autoload ) ) {
	require_once $furat_wc_autoload;
} else {
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix = 'FuratWooCommerce\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}

			$relative = substr( $class, strlen( $prefix ) );
			$file     = FURAT_WC_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( FuratWooCommerce\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( FuratWooCommerce\Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		FuratWooCommerce\Plugin::instance()->boot();
	}
);
