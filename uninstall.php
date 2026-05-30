<?php
/**
 * Uninstall handler.
 *
 * @package FuratWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Remove the plugin's stored settings and database version when the plugin is uninstalled.
delete_option( 'furat_wc_settings' );
// Clear the recorded database schema version so a future reinstall starts cleanly.
delete_option( 'furat_wc_db_version' );

