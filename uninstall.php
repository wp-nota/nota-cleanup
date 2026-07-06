<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ncup_settings' );
delete_option( 'ncup_log' );
delete_option( 'ncup_state' );
delete_option( 'ncup_cancel_flag' );
delete_transient( 'ncup_scan_results' );
wp_clear_scheduled_hook( 'ncup_process_chunk' );
wp_clear_scheduled_hook( 'ncup_weekly_cleanup' );
