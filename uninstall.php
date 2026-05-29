<?php
/**
 * Uninstall handler.
 *
 * @package FuratWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'furat_wc_settings' );
delete_option( 'furat_wc_db_version' );

