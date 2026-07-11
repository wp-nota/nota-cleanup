<?php
defined( 'ABSPATH' ) || exit;

class NCUP_Settings {

	const OPTION = 'ncup_settings';

	public static function defaults() {
		return array(
			'weekly_enabled' => false,
			'keep_revisions' => 0,
			'wc_log_days'    => 30,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( $new ) {
		$settings = array_merge( self::all(), (array) $new );
		$settings = array(
			'weekly_enabled' => ! empty( $settings['weekly_enabled'] ),
			'keep_revisions' => max( 0, min( 100, (int) $settings['keep_revisions'] ) ),
			'wc_log_days'    => max( 1, min( 365, (int) $settings['wc_log_days'] ) ),
		);
		update_option( self::OPTION, $settings, false );
		self::sync_cron();
		return $settings;
	}

	/** Schedules or clears the weekly cron event based on weekly_enabled. */
	public static function sync_cron() {
		$enabled   = self::get( 'weekly_enabled' );
		$scheduled = wp_next_scheduled( 'ncup_weekly_cleanup' );
		if ( $enabled && ! $scheduled ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'ncup_weekly_cleanup' );
		} elseif ( ! $enabled && $scheduled ) {
			wp_clear_scheduled_hook( 'ncup_weekly_cleanup' );
		}
	}
}
