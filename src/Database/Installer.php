<?php
/**
 * Database installer. Creates and upgrades the plugin database schema.
 *
 * @package FurafozaIntegration\Database
 */

namespace FurafozaIntegration\Database;

class Installer {
	// Current database schema version number.
	public const DB_VERSION = '0.1.1';

	/**
	 * Create or update the database tables needed by the plugin.
	 *
	 * @return void
	 */
	public function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Get the charset and collation for the tables.
		$charset_collate = $wpdb->get_charset_collate();
		// Define the table name for sync history.
		$history_table   = $wpdb->prefix . 'furafoza_sync_history';
		// Define the table name for failed jobs.
		$failed_table    = $wpdb->prefix . 'furafoza_failed_jobs';
		// Define the table name for tax rate metadata.
		$tax_meta_table  = $wpdb->prefix . 'furafoza_tax_rate_meta';

		// Create the sync history table for tracking all sync attempts.
		dbDelta(
			"CREATE TABLE {$history_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entity_type varchar(40) NOT NULL,
				entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
				operation varchar(80) NOT NULL,
				status varchar(30) NOT NULL,
				furafoza_id varchar(100) DEFAULT NULL,
				attempts int unsigned NOT NULL DEFAULT 0,
				message text NULL,
				context longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY entity_lookup (entity_type, entity_id),
				KEY status_lookup (status)
			) {$charset_collate};"
		);

		// Create the failed jobs table for storing attempts that need retry or audit.
		dbDelta(
			"CREATE TABLE {$failed_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entity_type varchar(40) NOT NULL,
				entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
				operation varchar(80) NOT NULL,
				status varchar(30) NOT NULL DEFAULT 'failed',
				furafoza_id varchar(100) DEFAULT NULL,
				attempts int unsigned NOT NULL DEFAULT 0,
				message text NULL,
				context longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY entity_lookup (entity_type, entity_id),
				KEY status_lookup (status)
			) {$charset_collate};"
		);

		// Create the tax rate metadata table to cache tax information locally.
		// This avoids recalculating tax data on every invoice creation.
		dbDelta(
			"CREATE TABLE {$tax_meta_table} (
				tax_rate_id bigint(20) unsigned NOT NULL,
				tax_type varchar(80) NOT NULL DEFAULT '',
				exemption_reason varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (tax_rate_id)
			) {$charset_collate};"
		);

		// Persist the current schema version in WordPress options.
		update_option( 'furafoza_db_version', self::DB_VERSION );
	}
}
