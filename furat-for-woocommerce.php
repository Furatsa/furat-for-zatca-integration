<?php
/**
 * Plugin Name: Furat for Zatca Integration
 * Plugin URI: https://furat.sa/furat-for-woocommerce
 * Description: Synchronizes WooCommerce customers, items, invoices, payments, and refunds with the Furat billing API.
 * Version: 0.1.0
 * Author: Furat Team
 * Tags: Tax & Invoicing, furat, zatca, invoicing, saudi arabia, tax, vat, e-invoicing, woocommerce
 * Category: accounting, tax, invoicing
 * Text Domain: furat-for-woocommerce
 * Domain Path: /languages
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.3
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package FuratWooCommerce
 */

defined( 'ABSPATH' ) || exit;

// Shared plugin constants used across the bootstrap and runtime classes.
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
				esc_html__( 'Furat WooCommerce Integration requires PHP 8.2 or newer.', 'furat-for-woocommerce' )
			);
		}
	);
	return;
}

// Prefer Composer's autoloader when it is available.
$furat_wc_autoload = FURAT_WC_PATH . 'vendor/autoload.php';

if ( file_exists( $furat_wc_autoload ) ) {
	require_once $furat_wc_autoload;
} else {
	// Fall back to the plugin's PSR-4 style autoloader in development installs.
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

// Register lifecycle hooks before the plugin boots on `plugins_loaded`.
register_activation_hook( __FILE__, array( FuratWooCommerce\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( FuratWooCommerce\Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		FuratWooCommerce\Plugin::instance()->boot();
	}
);
