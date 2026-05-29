<?php
/**
 * Sync history persistence.
 *
 * @package FuratWooCommerce\Database
 */

namespace FuratWooCommerce\Database;

class SyncHistoryRepository {
	/**
	 * @param array<string, mixed> $data Row data.
	 */
	public function record( array $data, bool $failed = false ): void {
		global $wpdb;

		$table = $failed ? $wpdb->prefix . 'furat_wc_failed_jobs' : $wpdb->prefix . 'furat_wc_sync_history';
		$now   = current_time( 'mysql' );

		$row = wp_parse_args(
			$data,
			array(
				'entity_type' => '',
				'entity_id'   => 0,
				'operation'   => '',
				'status'      => $failed ? 'failed' : 'success',
				'furat_id'    => null,
				'attempts'    => 0,
				'message'     => '',
				'context'     => array(),
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);

		$row['context'] = wp_json_encode( $row['context'] );
		$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function latest( bool $failed = false, int $limit = 50 ): array {
		global $wpdb;

		$table = $failed ? $wpdb->prefix . 'furat_wc_failed_jobs' : $wpdb->prefix . 'furat_wc_sync_history';
		$sql   = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $wpdb->get_results( $sql, ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
}

