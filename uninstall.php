<?php
/**
 * Uninstall handler.
 *
 * @package FurafozaIntegration
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Remove the plugin's stored settings and database version when the plugin is uninstalled.
delete_option( 'furafoza_settings' );
// Clear the recorded database schema version so a future reinstall starts cleanly.
delete_option( 'furafoza_db_version' );

