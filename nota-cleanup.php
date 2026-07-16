<?php
/**
 * Plugin Name: Nota Cleanup – Database Cleaner & Optimizer
 * Plugin URI:  https://wp-nota.com/cleanup
 * Description: Timeout-free database cleanup built for shared hosting — clean revisions, transients, orphaned data and spam in safe, resumable batches.
 * Version:     1.1.1
 * Author:      wp-nota.com
 * Author URI:  https://wp-nota.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nota-cleanup
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'NCUP_VERSION', '1.1.1' );
define( 'NCUP_PATH', plugin_dir_path( __FILE__ ) );
define( 'NCUP_URL', plugin_dir_url( __FILE__ ) );
define( 'NCUP_BASENAME', plugin_basename( __FILE__ ) );

require_once NCUP_PATH . 'includes/class-ncup-activator.php';
register_activation_hook( __FILE__, array( 'NCUP_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NCUP_Activator', 'deactivate' ) );

/**
 * Loads all classes and wires up the hooks. Runs on plugins_loaded.
 * Note: all class files under includes/ are loaded via glob; adding a new
 * class means adding a file.
 */
function ncup_init() {
	foreach ( glob( NCUP_PATH . 'includes/class-ncup-*.php' ) as $ncup_file ) {
		require_once $ncup_file;
	}

	add_action( 'ncup_process_chunk', array( 'NCUP_Executor', 'process_chunk' ) );
	add_action( 'ncup_weekly_cleanup', array( 'NCUP_Executor', 'run_weekly' ) );
	add_action( 'ncup_options_scan_chunk', array( 'NCUP_Options_Scanner', 'process_chunk' ) );
	NCUP_Options_Scanner::init();

	if ( is_admin() ) {
		require_once NCUP_PATH . 'admin/class-ncup-admin.php';
		NCUP_Ajax::init();
		NCUP_Admin::init();
	}
}
add_action( 'plugins_loaded', 'ncup_init' );
