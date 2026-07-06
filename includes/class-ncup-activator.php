<?php
defined( 'ABSPATH' ) || exit;

class NCUP_Activator {

	public static function activate() {
		if ( false === get_option( 'ncup_settings' ) ) {
			add_option(
				'ncup_settings',
				array(
					'weekly_enabled' => false,
					'keep_revisions' => 0,
				),
				'',
				'no'
			);
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'ncup_process_chunk' );
		wp_clear_scheduled_hook( 'ncup_weekly_cleanup' );
		delete_option( 'ncup_state' );
		delete_option( 'ncup_cancel_flag' );
	}
}
