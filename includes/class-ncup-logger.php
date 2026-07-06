<?php
defined( 'ABSPATH' ) || exit;

class NCUP_Logger {

	const OPTION      = 'ncup_log';
	const MAX_ENTRIES = 20;

	public static function add( $entry ) {
		$log = self::all();
		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, self::MAX_ENTRIES );
		update_option( self::OPTION, $log, false );
	}

	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}
}
