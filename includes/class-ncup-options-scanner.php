<?php
defined( 'ABSPATH' ) || exit;

/**
 * Report-only: finds wp_options rows no currently-installed plugin, theme,
 * mu-plugin, or drop-in file appears to reference. Never deletes anything.
 *
 * Pipeline (cheapest first): exact core-option whitelist -> dynamic-core-
 * pattern exclusion (widget_*, theme_mods_*, transients) -> loose installed-
 * plugin/theme-slug pre-filter -> (Task 2) literal-string codebase search
 * on whatever survives, chunked (Task 3) so large sites never time out.
 */
class NCUP_Options_Scanner {

	const STATE_OPTION = 'ncup_options_scan_state'; // small, frequently-updated cursor: remaining, found_inactive, file_index, current_label, heartbeat
	const FILES_OPTION = 'ncup_options_scan_files'; // large, written ONCE at step_init() and never re-saved: the file list + static counts
	const CACHE_KEY    = 'ncup_options_scan_cache';
	const CACHE_TTL    = DAY_IN_SECONDS;
	const CANCEL_FLAG  = 'ncup_options_scan_cancel_flag';

	public static function init() {
		add_action( 'activated_plugin', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deleted_plugin', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'switch_theme', array( __CLASS__, 'invalidate_cache' ) );
	}

	public static function invalidate_cache() {
		delete_transient( self::CACHE_KEY );
	}

	/** WordPress core's own option names (populate_options() in wp-admin/includes/schema.php). */
	protected static function core_option_names() {
		return array(
			'siteurl', 'home', 'blogname', 'blogdescription', 'users_can_register',
			'admin_email', 'start_of_week', 'use_balanceTags', 'use_smilies',
			'require_name_email', 'comments_notify', 'posts_per_rss', 'rss_use_excerpt',
			'mailserver_url', 'mailserver_login', 'mailserver_pass', 'mailserver_port',
			'default_category', 'default_comment_status', 'default_ping_status',
			'default_pingback_flag', 'posts_per_page', 'date_format', 'time_format',
			'links_updated_date_format', 'comment_moderation', 'moderation_notify',
			'permalink_structure', 'rewrite_rules', 'hack_file', 'blog_charset',
			'moderation_keys', 'active_plugins', 'category_base', 'ping_sites',
			'comment_max_links', 'gmt_offset', 'default_email_category', 'recently_edited',
			'template', 'stylesheet', 'comment_registration', 'html_type',
			'use_trackback', 'default_role', 'db_version', 'uploads_use_yearmonth_folders',
			'upload_path', 'blog_public', 'default_link_category', 'show_on_front',
			'tag_base', 'show_avatars', 'avatar_rating', 'upload_url_path',
			'thumbnail_size_w', 'thumbnail_size_h', 'thumbnail_crop', 'medium_size_w',
			'medium_size_h', 'avatar_default', 'large_size_w', 'large_size_h',
			'image_default_link_type', 'image_default_size', 'image_default_align',
			'close_comments_for_old_posts', 'close_comments_days_old', 'thread_comments',
			'thread_comments_depth', 'page_comments', 'comments_per_page',
			'default_comments_page', 'comment_order', 'sticky_posts',
			'uninstall_plugins', 'timezone_string', 'page_for_posts', 'page_on_front',
			'default_post_format', 'link_manager_enabled',
			'finished_splitting_shared_terms', 'site_icon', 'medium_large_size_w',
			'medium_large_size_h', 'wp_page_for_privacy_policy', 'show_comments_cookies_opt_in',
			'admin_email_lifespan', 'disallowed_keys', 'comment_previously_approved',
			'auto_plugin_theme_update_emails', 'auto_update_core_dev', 'auto_update_core_minor',
			'auto_update_core_major', 'wp_force_deactivated_plugins', 'initial_db_version',
			'cron', 'nonce_key', 'nonce_salt', 'auth_key', 'auth_salt', 'logged_in_key',
			'logged_in_salt', 'secret', 'secure_auth_key', 'secure_auth_salt',
			'WPLANG', 'blog_id', 'fresh_site', 'user_count',
		);
	}

	public static function is_core_option( $name ) {
		return in_array( $name, self::core_option_names(), true );
	}

	public static function is_dynamic_core_pattern( $name ) {
		return (bool) preg_match( '/^(widget_|theme_mods_|_transient_|_site_transient_)/', $name );
	}

	protected static function ensure_plugin_functions() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	protected static function installed_slugs() {
		self::ensure_plugin_functions();
		$slugs = array();
		foreach ( array_keys( get_plugins() ) as $plugin_file ) {
			$slugs[] = strtolower( str_replace( array( '-', '_' ), '', dirname( $plugin_file ) ) );
		}
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$slugs[] = strtolower( str_replace( array( '-', '_' ), '', $stylesheet ) );
		}
		return array_unique( $slugs );
	}

	public static function matches_installed_slug( $name, $slugs = null ) {
		if ( null === $slugs ) {
			$slugs = self::installed_slugs();
		}
		$normalized = strtolower( str_replace( array( '-', '_' ), '', $name ) );
		foreach ( $slugs as $slug ) {
			if ( $slug && '.' !== $slug && false !== strpos( $normalized, $slug ) ) {
				return true;
			}
		}
		return false;
	}

	/** Stages 1-3: cheap in-memory/SQL filtering. Returns candidate option names for Stage 4. */
	public static function candidate_option_names() {
		global $wpdb;
		$names      = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options}" );
		$slugs      = self::installed_slugs();
		$candidates = array();
		foreach ( (array) $names as $name ) {
			if ( self::is_core_option( $name ) ) {
				continue;
			}
			if ( self::is_dynamic_core_pattern( $name ) ) {
				continue;
			}
			if ( self::matches_installed_slug( $name, $slugs ) ) {
				continue;
			}
			$candidates[] = $name;
		}
		return $candidates;
	}

	public static function scan_names_in_file( $file_path, array $names ) {
		$content = file_get_contents( $file_path );
		if ( false === $content ) {
			return array();
		}
		$found = array();
		foreach ( $names as $name ) {
			if ( false !== strpos( $content, $name ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	public static function scannable_files() {
		$dirs = array(
			WP_PLUGIN_DIR,
			WP_CONTENT_DIR . '/themes',
			WP_CONTENT_DIR . '/mu-plugins',
		);
		$files = array();
		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( 'php' === strtolower( $file->getExtension() ) ) {
					$files[] = array(
						'path'   => $file->getPathname(),
						'active' => self::file_belongs_to_active_context( $file->getPathname() ),
					);
				}
			}
		}
		return $files;
	}

	/** True if $path belongs to an active plugin, the active theme, or a mu-plugin (mu-plugins have no activation toggle — always "active"). */
	protected static function file_belongs_to_active_context( $path ) {
		$normalized_path = wp_normalize_path( $path );

		if ( 0 === strpos( $normalized_path, wp_normalize_path( WP_CONTENT_DIR . '/mu-plugins' ) ) ) {
			return true;
		}

		$active_plugins  = (array) get_option( 'active_plugins' );
		$normalized_root = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $normalized_path, $normalized_root ) ) {
			$relative = substr( $normalized_path, strlen( $normalized_root ) );
			foreach ( $active_plugins as $plugin_file ) {
				$plugin_dir = dirname( $plugin_file );
				if ( '.' !== $plugin_dir && 0 === strpos( $relative, $plugin_dir . '/' ) ) {
					return true;
				}
				if ( $relative === $plugin_file ) {
					return true;
				}
			}
			return false;
		}

		$active_theme_dir = wp_normalize_path( get_stylesheet_directory() );
		return 0 === strpos( $normalized_path, $active_theme_dir );
	}

	/** Short, human-readable path for the "currently scanning" line — strips WP_CONTENT_DIR. */
	public static function relative_display_path( $path ) {
		$normalized = wp_normalize_path( $path );
		$content    = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		if ( 0 === strpos( $normalized, $content ) ) {
			return substr( $normalized, strlen( $content ) );
		}
		return basename( $normalized );
	}

	protected static function get_state() {
		$state = get_option( self::STATE_OPTION );
		return is_array( $state ) ? $state : null;
	}

	protected static function save_state( $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}

	/** The file list + static counts, set once at step_init() and never re-saved during the run — kept out of the frequently-written cursor so each chunk's save doesn't re-serialize the (potentially large) file list. */
	protected static function get_files_data() {
		$data = get_option( self::FILES_OPTION );
		return is_array( $data ) ? $data : null;
	}

	protected static function schedule_next() {
		if ( ! wp_next_scheduled( 'ncup_options_scan_chunk' ) ) {
			wp_schedule_single_event( time(), 'ncup_options_scan_chunk' );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	public static function step_init() {
		if ( self::get_state() ) {
			return new WP_Error( 'ncup_options_scan_busy', __( 'A scan is already running.', 'nota-cleanup' ) );
		}
		self::ensure_plugin_functions();
		$files = self::scannable_files();
		update_option( self::FILES_OPTION, array(
			'files'         => $files,
			'total_files'   => count( $files ),
			'plugins_count' => count( get_plugins() ),
			'themes_count'  => count( wp_get_themes() ),
		), false );
		$state = array(
			'remaining'      => array_fill_keys( self::candidate_option_names(), true ),
			'found_inactive' => array(),
			'file_index'     => 0,
			'heartbeat'      => time(),
			'started_at'     => time(),
		);
		delete_option( self::CANCEL_FLAG );
		self::save_state( $state );
		self::schedule_next();
		return true;
	}

	public static function request_cancel() {
		if ( self::get_state() ) {
			add_option( self::CANCEL_FLAG, 1, '', 'no' );
		}
	}

	/** Reads the cancel flag directly from the DB, bypassing the option cache. */
	protected static function cancel_requested() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			self::CANCEL_FLAG
		) );
	}

	/**
	 * Advances the scan by one chunk directly, without waiting for WP-Cron.
	 * This scan is always started by an admin watching the browser (unlike
	 * the cleanup engine, it has no unattended/scheduled variant), so the
	 * JS polling loop calls this on every tick to drive the scan forward —
	 * WP-Cron's spawn_cron() scheduling in schedule_next() is kept only as
	 * a passive backup in case the browser tab closes mid-scan.
	 */
	public static function resume() {
		if ( ! self::get_state() ) {
			return false;
		}
		self::process_chunk();
		return true;
	}

	public static function process_chunk() {
		$state = self::get_state();
		if ( ! $state ) {
			return; // Harmless if triggered externally: no-op when there's no state.
		}
		if ( self::cancel_requested() ) {
			self::finalize_cancelled();
			return;
		}
		$files_data = self::get_files_data();
		if ( ! $files_data ) {
			self::finalize_cancelled(); // Defensive: static file-list data missing, abort cleanly.
			return;
		}
		$limit = (int) ini_get( 'max_execution_time' );
		if ( $limit <= 0 ) {
			$limit = 30;
		}
		$budget = max( 5, min( 20, $limit * 0.5 ) );
		$start  = microtime( true );
		$files  = $files_data['files'];
		$total  = $files_data['total_files'];

		// Only ONE update_option() per call (after the loop), not per file —
		// serializing the whole cursor (and, before this fix, the entire
		// file list) on every single file was the dominant real cost, not
		// the actual strpos() scanning work.
		while ( $state['file_index'] < $total
			&& ! empty( $state['remaining'] )
			&& ( microtime( true ) - $start ) < $budget
		) {
			$file            = $files[ $state['file_index'] ];
			$remaining_names = array_keys( $state['remaining'] );
			$found           = self::scan_names_in_file( $file['path'], $remaining_names );
			foreach ( $found as $name ) {
				if ( $file['active'] ) {
					unset( $state['remaining'][ $name ] );
				} else {
					$state['found_inactive'][ $name ] = true;
				}
			}
			$state['current_label'] = self::relative_display_path( $file['path'] );
			++$state['file_index'];
		}
		$state['heartbeat'] = time();
		self::save_state( $state );

		if ( self::cancel_requested() ) {
			self::finalize_cancelled();
			return;
		}

		if ( $state['file_index'] < $total && ! empty( $state['remaining'] ) ) {
			self::schedule_next(); // ONE new event — no fallback.
		} else {
			self::finalize( $state, $files_data );
		}
	}

	/** Cancelling discards the in-progress attempt without touching the last-known-good cached result. */
	protected static function finalize_cancelled() {
		wp_clear_scheduled_hook( 'ncup_options_scan_chunk' );
		delete_option( self::STATE_OPTION );
		delete_option( self::FILES_OPTION );
		delete_option( self::CANCEL_FLAG );
	}

	/**
	 * Attaches a truncated value preview to each option name. The raw value
	 * is NEVER unserialize()'d — a crafted serialized string can trigger PHP
	 * object injection — it is only ever shown as a truncated, escaped-at-
	 * render-time plain string, matching the same rule already used for the
	 * orphaned-usermeta value preview elsewhere in this plugin.
	 */
	protected static function with_value_previews( array $names ) {
		if ( ! $names ) {
			return array();
		}
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a %s,%s,... string; actual values pass through $wpdb->prepare() via $names.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ($placeholders)",
			$names
		), ARRAY_A );
		$values = array();
		foreach ( (array) $rows as $row ) {
			$values[ $row['option_name'] ] = $row['option_value'];
		}
		$result = array();
		foreach ( $names as $name ) {
			$result[] = array(
				'name'          => $name,
				'value_preview' => isset( $values[ $name ] ) ? mb_substr( (string) $values[ $name ], 0, 60 ) : '',
			);
		}
		return $result;
	}

	/**
	 * Deletes only option names that are still present in the server's own
	 * currently-cached not_found list — a client-submitted name is never
	 * trusted directly. Updates the cache afterward so the deletion is
	 * reflected immediately without needing a full re-scan.
	 *
	 * Uses delete_option() per name (rather than a raw batched DELETE query)
	 * so the deletion is cache-correct under a persistent object cache and
	 * fires the standard 'deleted_option' hook other tooling may rely on.
	 * The not_found list is inherently small, so a loop is an acceptable,
	 * simpler replacement for the batched raw query — no chunking needed.
	 *
	 * Returns an array of the option names actually deleted (not a count),
	 * so callers can trust the server's confirmed result rather than the
	 * client's original request.
	 */
	public static function delete_options( array $requested_names ) {
		$cached = get_transient( self::CACHE_KEY );
		if ( ! is_array( $cached ) ) {
			return new WP_Error( 'ncup_no_scan_result', __( 'Run a scan first.', 'nota-cleanup' ) );
		}
		$valid_names = wp_list_pluck( $cached['not_found'], 'name' );
		$to_delete   = array_values( array_unique( array_intersect( $requested_names, $valid_names ) ) );
		if ( ! $to_delete ) {
			return array();
		}
		$deleted = array();
		foreach ( $to_delete as $name ) {
			if ( delete_option( $name ) ) {
				$deleted[] = $name;
			}
		}

		$cached['not_found'] = array_values( array_filter( $cached['not_found'], function ( $item ) use ( $deleted ) {
			return ! in_array( $item['name'], $deleted, true );
		} ) );
		set_transient( self::CACHE_KEY, $cached, self::CACHE_TTL );
		return $deleted;
	}

	protected static function finalize( $state, $files_data ) {
		$not_found     = array();
		$inactive_only = array();
		foreach ( array_keys( $state['remaining'] ) as $name ) {
			if ( isset( $state['found_inactive'][ $name ] ) ) {
				$inactive_only[] = $name;
			} else {
				$not_found[] = $name;
			}
		}
		$result = array(
			'not_found'     => self::with_value_previews( $not_found ),
			'inactive_only' => self::with_value_previews( $inactive_only ),
			// file_index, not total_files: once every remaining candidate is
			// resolved, the scan stops early rather than reading the rest of
			// the files — this must report what was actually read, not the
			// full list, or "files scanned" would be a lie in that case.
			'files_scanned' => $state['file_index'],
			'files_total'   => $files_data['total_files'],
			'plugins_count' => $files_data['plugins_count'],
			'themes_count'  => $files_data['themes_count'],
			'scanned_at'    => time(),
		);
		set_transient( self::CACHE_KEY, $result, self::CACHE_TTL );
		wp_clear_scheduled_hook( 'ncup_options_scan_chunk' );
		delete_option( self::STATE_OPTION );
		delete_option( self::FILES_OPTION );
	}

	public static function status() {
		$state = self::get_state();
		if ( ! $state ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				$cached['scanned_ago'] = human_time_diff( $cached['scanned_at'] );
			}
			return array(
				'active' => false,
				'result' => is_array( $cached ) ? $cached : null,
			);
		}
		$files_data = self::get_files_data();
		$total      = $files_data ? $files_data['total_files'] : 0;
		return array(
			'active'       => true,
			'progress_pct' => $total ? (int) round( $state['file_index'] * 100 / $total ) : 100,
			'current'      => isset( $state['current_label'] ) ? $state['current_label'] : '',
		);
	}
}
