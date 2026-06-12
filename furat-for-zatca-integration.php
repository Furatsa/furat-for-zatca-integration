<?php
/**
 * Plugin Name: Furat for Zatca Integration
 * Plugin URI: https://furat.sa
 * Description: Synchronizes WooCommerce customers, items, invoices, payments, and refunds with the Furat billing API.
 * Version: 1.0.0
 * Author: Furat Team
 * Author Email: cto@furat.sa
 * Tags: Tax & Invoicing, furat, zatca, invoicing, saudi arabia, tax, vat, e-invoicing, woocommerce
 * Category: accounting, tax, invoicing
 * Text Domain: furat-for-zatca-integration
 * Domain Path: /languages
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.3
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package FurafozaIntegration
 */

defined( 'ABSPATH' ) || exit;

// Shared plugin constants used across the bootstrap and runtime classes.
// Current plugin version string.
define( 'FURAFOZA_VERSION', '1.0.0' );
// Absolute path to the main plugin file.
define( 'FURAFOZA_FILE', __FILE__ );
// Absolute filesystem path to the plugin directory.
define( 'FURAFOZA_PATH', __DIR__ . '/' );
// Public URL to the plugin directory.
define( 'FURAFOZA_URL', plugin_dir_url( __FILE__ ) );

// Prevent the plugin from loading on unsupported PHP versions.
if ( PHP_VERSION_ID < 80200 ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Furat WooCommerce Integration requires PHP 8.2 or newer.', 'furat-for-zatca-integration' )
			);
		}
	);
	return;
}

// Prefer Composer's autoloader when it is available.
$furafoza_autoload = FURAFOZA_PATH . 'vendor/autoload.php';

// Load Composer dependencies in production installs.
if ( file_exists( $furafoza_autoload ) ) {
	require_once $furafoza_autoload;
} else {
	// Fall back to the plugin's PSR-4 style autoloader in development installs.
	// Register a lightweight autoloader for local development and source installs.
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix = 'FurafozaIntegration\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}

			$relative = substr( $class, strlen( $prefix ) );
			$file     = FURAFOZA_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

// Register lifecycle hooks before the plugin boots on `plugins_loaded`.
// Run the plugin activation and deactivation callbacks through WordPress.
register_activation_hook( __FILE__, array( FurafozaIntegration\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( FurafozaIntegration\Plugin::class, 'deactivate' ) );

// Boot the plugin once all other plugins have loaded.
add_action(
	'plugins_loaded',
	static function (): void {
		FurafozaIntegration\Plugin::instance()->boot();
	}
);
