<?php
/**
 * Database installer.
 *
 * @package FuratWooCommerce\Database
 */

namespace FuratWooCommerce\Database;

/**
 * Creates and upgrades the plugin database schema.
 */
class Installer {
	public const DB_VERSION = '0.1.1';

	/**
	 * Create or update the custom tables used by sync history and tax metadata.
	 */
	public function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Keep table names centralized so every schema change targets the same prefix.
		$charset_collate = $wpdb->get_charset_collate();
		$history_table   = $wpdb->prefix . 'furat_wc_sync_history';
		$failed_table    = $wpdb->prefix . 'furat_wc_failed_jobs';
		$tax_meta_table  = $wpdb->prefix . 'furat_wc_tax_rate_meta';

		// Store the sync history records that power admin troubleshooting.
		dbDelta(
			"CREATE TABLE {$history_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entity_type varchar(40) NOT NULL,
				entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
				operation varchar(80) NOT NULL,
				status varchar(30) NOT NULL,
				furat_id varchar(100) DEFAULT NULL,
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

		// Store failed attempts separately so they can be retried or audited later.
		dbDelta(
			"CREATE TABLE {$failed_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entity_type varchar(40) NOT NULL,
				entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
				operation varchar(80) NOT NULL,
				status varchar(30) NOT NULL DEFAULT 'failed',
				furat_id varchar(100) DEFAULT NULL,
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

		// Cache tax-rate metadata locally instead of recalculating it on every request.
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

		update_option( 'furat_wc_db_version', self::DB_VERSION );
	}
}
