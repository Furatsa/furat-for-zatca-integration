<?php
/**
 * Sync history persistence.
 *
 * @package FurafozaIntegration\Database
 */

namespace FurafozaIntegration\Database;

class SyncHistoryRepository {
	/**
	 * Record a sync attempt with any result or failure details.
	 *
	 * @param array<string, mixed> $data The sync record data.
	 * @param bool $failed Whether this is a failed record.
	 * @return void
	 */
	public function record( array $data, bool $failed = false ): void {
		global $wpdb;

		// Select the appropriate table based on whether this is a failed record.
		$table = $failed ? $wpdb->prefix . 'furafoza_failed_jobs' : $wpdb->prefix . 'furafoza_sync_history';
		// Get the current timestamp in WordPress format.
		$now   = current_time( 'mysql' );

		// Prepare the row with default values and the provided data.
		$row = wp_parse_args(
			$data,
			array(
				'entity_type' => '',
				'entity_id'   => 0,
				'operation'   => '',
				'status'      => $failed ? 'failed' : 'success',
				'furafoza_id'    => null,
				'attempts'    => 0,
				'message'     => '',
				'context'     => array(),
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);

		// JSON-encode the context array before inserting into the database.
		$row['context'] = wp_json_encode( $row['context'] );
		// Insert the record into the appropriate table.
		$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Fetch the most recent sync history records.
	 *
	 * @param bool $failed Whether to fetch failed records only.
	 * @param int $limit The maximum number of records to retrieve.
	 * @return list<array<string, mixed>> Array of sync history records.
	 */
	public function latest( bool $failed = false, int $limit = 50 ): array {
		global $wpdb;

		// Choose the table based on whether we want failed records.
		$table = $failed ? $wpdb->prefix . 'furafoza_failed_jobs' : $wpdb->prefix . 'furafoza_sync_history';
		// Build the query to fetch the latest records.
		$sql   = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Execute the query and return results or an empty array.
		return $wpdb->get_results( $sql, ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
}

