<?php
defined( 'ABSPATH' ) || exit;

/**
 * Read-only scanner: category COUNTs + autoload report.
 * Deletes nothing. Result is cached in a transient for 15 minutes.
 */
class NCUP_Scanner {

	const CACHE_KEY = 'ncup_scan_results';
	const CACHE_TTL = 900; // 15 minutes

	public static function scan( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$args   = array( 'keep_revisions' => (int) NCUP_Settings::get( 'keep_revisions' ) );
		$counts = array();
		foreach ( NCUP_Categories::all() as $id => $def ) {
			$counts[ $id ] = NCUP_Categories::count( $id, $args );
		}

		$results = array(
			'counts'           => $counts,
			'autoload'         => self::autoload_report(),
			'scanned_at'       => time(),
			'ext_object_cache' => (bool) wp_using_ext_object_cache(),
		);
		set_transient( self::CACHE_KEY, $results, self::CACHE_TTL );
		return $results;
	}

	/**
	 * Top 10 largest autoload options + total autoload payload. REPORT-ONLY —
	 * no deletion; deleting an option could break the plugin that writes it.
	 * The autoload enum values also cover WP 6.6+ values.
	 */
	public static function autoload_report() {
		global $wpdb;
		$rows  = $wpdb->get_results(
			"SELECT option_name, LENGTH(option_value) AS size
			 FROM {$wpdb->options}
			 WHERE autoload IN ('yes','on','auto-on','auto')
			 ORDER BY size DESC LIMIT 10",
			ARRAY_A
		);
		$total = (int) $wpdb->get_var(
			"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options}
			 WHERE autoload IN ('yes','on','auto-on','auto')"
		);
		$top = array();
		foreach ( (array) $rows as $row ) {
			$top[] = array(
				'option_name' => $row['option_name'],
				'size'        => (int) $row['size'],
			);
		}
		return array(
			'top'   => $top,
			'total' => $total,
		);
	}

	public static function clear_cache() {
		delete_transient( self::CACHE_KEY );
	}
}
