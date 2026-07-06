<?php
defined( 'ABSPATH' ) || exit;

/**
 * Per-table size/overhead/engine report plus manual OPTIMIZE TABLE.
 * Uses SHOW TABLE STATUS rather than information_schema — some
 * restrictive shared hosts limit access to information_schema, and
 * SHOW TABLE STATUS works reliably everywhere.
 */
class NCUP_Tables {

	public static function list_tables() {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->prefix ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $like ) );
		return self::build_table_list( (array) $rows );
	}

	/**
	 * Turns raw SHOW TABLE STATUS rows into our table list. Split out from
	 * list_tables() so the shared-tablespace detection below can be
	 * unit-tested with synthetic rows, without depending on a real MySQL
	 * server actually reproducing the quirk.
	 *
	 * On some MySQL/MariaDB versions (independent of the
	 * innodb_file_per_table setting), InnoDB's Data_free reports the free
	 * space of a SHARED tablespace rather than a genuinely per-table
	 * figure — every InnoDB table then shows the exact same number, which
	 * would misleadingly suggest each one has that much reclaimable space.
	 * When a non-zero Data_free value repeats across more than one InnoDB
	 * table, we treat it as this shared-tablespace artifact and report
	 * 'overhead' as null (unknown) instead. MyISAM always uses separate
	 * per-table files, so its Data_free is never nulled out this way.
	 */
	public static function build_table_list( $rows ) {
		$innodb_free_counts = array();
		foreach ( $rows as $row ) {
			$free = (int) $row->Data_free;
			if ( 'InnoDB' === $row->Engine && $free > 0 ) {
				$innodb_free_counts[ $free ] = isset( $innodb_free_counts[ $free ] ) ? $innodb_free_counts[ $free ] + 1 : 1;
			}
		}

		$tables = array();
		foreach ( $rows as $row ) {
			$engine   = (string) $row->Engine;
			$free     = (int) $row->Data_free;
			$overhead = $free;
			if ( 'InnoDB' === $engine && $free > 0 && $innodb_free_counts[ $free ] > 1 ) {
				$overhead = null;
			}
			$tables[] = array(
				'name'       => $row->Name,
				'engine'     => $engine,
				'rows'       => (int) $row->Rows,
				'data_size'  => (int) $row->Data_length,
				'index_size' => (int) $row->Index_length,
				'overhead'   => $overhead,
			);
		}
		usort( $tables, function ( $a, $b ) {
			return ( $b['overhead'] ?? 0 ) - ( $a['overhead'] ?? 0 );
		} );
		return $tables;
	}

	public static function optimize( $table ) {
		$valid = wp_list_pluck( self::list_tables(), 'name' );
		if ( ! in_array( $table, $valid, true ) ) {
			return new WP_Error( 'ncup_table_not_found', __( 'Unknown table.', 'nota-cleanup' ) );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is validated above against the live list_tables() output (a whitelist re-checked on every call); table identifiers cannot use $wpdb->prepare() placeholders.
		$results = $wpdb->get_results( 'OPTIMIZE TABLE `' . $table . '`' );
		foreach ( (array) $results as $row ) {
			if ( isset( $row->Msg_type ) && 'error' === $row->Msg_type ) {
				return new WP_Error( 'ncup_optimize_failed', $row->Msg_text );
			}
		}
		return true;
	}
}
