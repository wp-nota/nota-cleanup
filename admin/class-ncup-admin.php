<?php
defined( 'ABSPATH' ) || exit;

class NCUP_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . NCUP_BASENAME, array( __CLASS__, 'add_action_link' ) );
	}

	/** Adds a "Cleanup" link on the Plugins page, ahead of Deactivate — Tools submenu items are easy to miss. */
	public static function add_action_link( $links ) {
		$cleanup_link = '<a href="' . esc_url( menu_page_url( 'nota-cleanup', false ) ) . '">' . esc_html__( 'Cleanup', 'nota-cleanup' ) . '</a>';
		array_unshift( $links, $cleanup_link );
		return $links;
	}

	public static function register_menu() {
		add_management_page(
			__( 'Nota Cleanup', 'nota-cleanup' ),
			__( 'Nota Cleanup', 'nota-cleanup' ),
			'manage_options',
			'nota-cleanup',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function render_page() {
		require NCUP_PATH . 'admin/views/main.php';
	}

	public static function enqueue_assets( $hook ) {
		if ( 'tools_page_nota-cleanup' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ncup-bootstrap', NCUP_URL . 'assets/css/bootstrap.min.css', array(), '5.3.3' );
		wp_enqueue_style( 'ncup-admin', NCUP_URL . 'assets/css/admin.css', array( 'ncup-bootstrap' ), NCUP_VERSION );
		wp_enqueue_script( 'ncup-admin', NCUP_URL . 'assets/js/admin.js', array( 'jquery' ), NCUP_VERSION, true );

		$labels = array();
		foreach ( NCUP_Categories::all() as $id => $def ) {
			$labels[ $id ] = $def['label'];
		}

		wp_localize_script( 'ncup-admin', 'ncup', array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'ncup_nonce' ),
			'active'     => NCUP_Executor::status()['active'],
			'nota'       => self::nota_status(),
			'categories' => $labels,
			'i18n'       => array(
				// No hardcoded strings in JS — every string comes from here.
				/* translators: %s: number of rows that will be deleted */
				'confirm_title'    => __( '%s rows will be permanently deleted.', 'nota-cleanup' ),
				'irreversible'     => __( 'This cannot be undone.', 'nota-cleanup' ),
				'backup_first'     => __( 'We recommend taking a backup first.', 'nota-cleanup' ),
				'backup_active'    => __( 'Back up with Nota Backup', 'nota-cleanup' ),
				'backup_inactive'  => __( 'Activate Nota Backup to take a backup', 'nota-cleanup' ),
				'backup_missing'   => __( 'Install Nota Backup (free)', 'nota-cleanup' ),
				'clean_anyway'     => __( 'Clean without backup', 'nota-cleanup' ),
				'cancel'           => __( 'Cancel', 'nota-cleanup' ),
				'high_risk_line'   => __( 'Trashed content will be permanently deleted — it cannot be recovered.', 'nota-cleanup' ),
				'cleaning'         => __( 'Cleaning…', 'nota-cleanup' ),
				/* translators: %s: number of rows that were removed */
				'completed'        => __( 'Cleanup completed. %s rows removed.', 'nota-cleanup' ),
				'cancelled'        => __( 'Cleanup cancelled.', 'nota-cleanup' ),
				'stalled'          => __( 'The cleanup seems stuck. Click Resume to continue.', 'nota-cleanup' ),
				'resume'           => __( 'Resume', 'nota-cleanup' ),
				'scanning'         => __( 'Scanning…', 'nota-cleanup' ),
				'nothing_selected' => __( 'Select at least one category.', 'nota-cleanup' ),
				'error'            => __( 'Something went wrong. Please try again.', 'nota-cleanup' ),
				'saved'            => __( 'Settings saved.', 'nota-cleanup' ),
				/* translators: %s: name of the database table */
				'confirm_optimize_title' => __( 'Optimize table "%s"?', 'nota-cleanup' ),
				'table_optimize_warning' => __( 'This rebuilds the table\'s storage and can briefly lock it — it may take a while on large tables.', 'nota-cleanup' ),
				'optimize_anyway'        => __( 'Optimize anyway', 'nota-cleanup' ),
				'optimized'              => __( 'Optimized ✓', 'nota-cleanup' ),
			),
		) );
	}

	/**
	 * Nota Backup funnel detection — three states:
	 * active   → Nota Backup admin page (slug: wp-backup-nota)
	 * inactive → plugins page
	 * missing  → wp.org install screen
	 */
	public static function nota_status() {
		if ( class_exists( 'WPBN_Backup' ) ) {
			return array( 'state' => 'active', 'url' => admin_url( 'admin.php?page=wp-backup-nota' ) );
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $plugin_file ) {
			if ( 0 === strpos( $plugin_file, 'nota-backup-restore/' ) ) {
				return array( 'state' => 'inactive', 'url' => admin_url( 'plugins.php?s=nota+backup&plugin_status=all' ) );
			}
		}
		return array( 'state' => 'missing', 'url' => admin_url( 'plugin-install.php?tab=plugin-information&plugin=nota-backup-restore' ) );
	}
}
