<?php
defined( 'ABSPATH' ) || exit;

/**
 * Category registry — the SINGLE source of truth. Each category's
 * definition, count, and delete_batch SQL live here. Scanner, UI, and
 * Executor are all fed from here.
 *
 * Batch pattern (the same across all categories): first collect PKs via
 * SELECT ... LIMIT, then DELETE using that ID list. (MySQL doesn't
 * support LIMIT on a multi-table DELETE ... JOIN; also, related data is
 * deleted using the same ID list.)
 */
class NCUP_Categories {

	public static function definitions() {
		return array(
			'expired_transients' => array(
				'label'      => __( 'Expired transients', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => ! wp_using_ext_object_cache(),
				'icon'       => 'dashicons-clock',
			),
			'orphan_postmeta' => array(
				'label'      => __( 'Orphaned post meta', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-editor-unlink',
			),
			'orphan_commentmeta' => array(
				'label'      => __( 'Orphaned comment meta', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-editor-unlink',
			),
			'orphan_relationships' => array(
				'label'      => __( 'Orphaned term relationships', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-editor-unlink',
			),
			'orphan_usermeta' => array(
				'label'      => __( 'Orphaned user meta', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-editor-unlink',
				'row_level'  => true,
			),
			'spam_trash_comments' => array(
				'label'      => __( 'Spam and trashed comments', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-admin-comments',
			),
			'oembed_caches' => array(
				'label'      => __( 'oEmbed caches', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => __( 'Rebuilt automatically when a post with embeds is next viewed.', 'nota-cleanup' ),
				'available'  => true,
				'icon'       => 'dashicons-embed-generic',
			),
			'trackbacks_pingbacks' => array(
				'label'      => __( 'Trackbacks and pingbacks', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-admin-comments',
			),
			'revisions' => array(
				'label'      => __( 'Post revisions', 'nota-cleanup' ),
				'risk'       => 'medium',
				'default_on' => true,
				'note'       => __( 'Old versions of your posts. You can keep the most recent N revisions below.', 'nota-cleanup' ),
				'available'  => true,
				'icon'       => 'dashicons-backup',
			),
			'auto_drafts' => array(
				'label'      => __( 'Auto-drafts (older than 7 days)', 'nota-cleanup' ),
				'risk'       => 'medium',
				'default_on' => true,
				'note'       => null,
				'available'  => true,
				'icon'       => 'dashicons-edit',
			),
			'action_scheduler' => array(
				'label'      => __( 'Old Action Scheduler entries (30+ days)', 'nota-cleanup' ),
				'risk'       => 'medium',
				'default_on' => true,
				'note'       => __( 'Completed, failed or canceled background tasks from WooCommerce and other plugins.', 'nota-cleanup' ),
				'available'  => self::action_scheduler_exists(),
				'icon'       => 'dashicons-clock',
			),
			'wc_expired_sessions' => array(
				'label'      => __( 'Expired WooCommerce sessions', 'nota-cleanup' ),
				'risk'       => 'low',
				'default_on' => true,
				'note'       => null,
				'available'  => self::woocommerce_active() && self::wc_sessions_table_exists(),
				'icon'       => 'dashicons-cart',
			),
			'wc_old_logs' => array(
				'label'      => __( 'Old WooCommerce logs', 'nota-cleanup' ),
				'risk'       => 'medium',
				'default_on' => true,
				'note'       => __( 'Keeps logs newer than the configured number of days below.', 'nota-cleanup' ),
				'available'  => self::woocommerce_active() && self::wc_log_table_exists(),
				'icon'       => 'dashicons-media-text',
			),
			'trashed_posts' => array(
				'label'      => __( 'Trashed posts and pages', 'nota-cleanup' ),
				'risk'       => 'high',
				'default_on' => false,
				'note'       => __( 'Permanently deletes everything in the trash — this cannot be undone.', 'nota-cleanup' ),
				'available'  => true,
				'icon'       => 'dashicons-trash',
				'row_level'  => true,
			),
		);
	}

	public static function all() {
		return array_filter(
			self::definitions(),
			function ( $def ) {
				return ! empty( $def['available'] );
			}
		);
	}

	public static function is_valid( $id ) {
		$all = self::all();
		return isset( $all[ $id ] );
	}

	public static function count( $id, $args = array() ) {
		$method = 'count_' . $id;
		// Note: count_* methods that don't use $args can stay parameterless —
		// PHP silently ignores extra arguments passed to user-defined functions.
		return method_exists( __CLASS__, $method ) ? (int) self::$method( $args ) : 0;
	}

	public static function delete_batch( $id, $limit = 500, $args = array() ) {
		$method = 'batch_' . $id;
		return method_exists( __CLASS__, $method ) ? (int) self::$method( (int) $limit, $args ) : 0;
	}

	public static function list_rows( $id, $page, $per_page = 20 ) {
		$defs = self::definitions();
		if ( ! self::is_valid( $id ) || empty( $defs[ $id ]['row_level'] ) ) {
			return new WP_Error( 'ncup_not_row_level', __( 'This category does not support row-level listing.', 'nota-cleanup' ) );
		}
		$page     = max( 1, (int) $page );
		$per_page = min( 20, max( 1, (int) $per_page ) );
		$method   = 'rows_' . $id;
		return self::$method( $page, $per_page );
	}

	/** Builds a `%d,%d,...` placeholder string matching the count of $ids. */
	protected static function id_placeholders( $ids ) {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * Deletes rows from $table where $column IN ($ids), via $wpdb->prepare().
	 * $table/$column are never user input — always one of $wpdb's own
	 * properties or $wpdb->prefix + a literal string — so interpolating
	 * them is safe even though identifiers can't use %d/%s placeholders.
	 * The $ids values themselves always go through prepare().
	 */
	protected static function delete_where_in( $table, $column, $ids ) {
		if ( ! $ids ) {
			return 0;
		}
		global $wpdb;
		$placeholders = self::id_placeholders( $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table/$column are $wpdb properties or prefix+literal strings (never user input, see docblock above); $placeholders is a %d,%d,... string whose actual values are passed through $wpdb->prepare() via $ids.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE $column IN ($placeholders)", $ids ) );
		return count( $ids );
	}

	// ---------------------------------------------------------------
	// expired_transients
	// ---------------------------------------------------------------

	protected static function count_expired_transients() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->options}
			 WHERE (option_name LIKE %s OR option_name LIKE %s)
			   AND option_value < %d",
			$wpdb->esc_like( '_transient_timeout_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
			time()
		) );
	}

	protected static function batch_expired_transients( $limit, $args = array() ) {
		global $wpdb;
		$timeouts = $wpdb->get_col( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options}
			 WHERE (option_name LIKE %s OR option_name LIKE %s)
			   AND option_value < %d
			 LIMIT %d",
			$wpdb->esc_like( '_transient_timeout_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
			time(),
			$limit
		) );
		if ( ! $timeouts ) {
			return 0;
		}
		$names = array();
		foreach ( $timeouts as $timeout ) {
			$names[] = $timeout;
			// '_site_transient_timeout_X' → '_site_transient_X' (24 chars),
			// '_transient_timeout_X'      → '_transient_X'      (19 chars)
			$names[] = ( 0 === strpos( $timeout, '_site_transient_timeout_' ) )
				? '_site_transient_' . substr( $timeout, 24 )
				: '_transient_' . substr( $timeout, 19 );
		}
		$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a dynamically built %s,%s,... string that IS passed through $wpdb->prepare() below; this is WordPress's own documented pattern for variable-length IN() clauses.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN ($placeholders)", $names ) );
		return count( $timeouts );
	}

	// ---------------------------------------------------------------
	// orphan_postmeta
	// ---------------------------------------------------------------

	protected static function count_orphan_postmeta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
			 LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE p.ID IS NULL"
		);
	}

	protected static function batch_orphan_postmeta( $limit, $args = array() ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT pm.meta_id FROM {$wpdb->postmeta} pm
			 LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE p.ID IS NULL LIMIT %d",
			$limit
		) );
		return self::delete_where_in( $wpdb->postmeta, 'meta_id', $ids );
	}

	// ---------------------------------------------------------------
	// orphan_commentmeta
	// ---------------------------------------------------------------

	protected static function count_orphan_commentmeta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->commentmeta} cm
			 LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
			 WHERE c.comment_ID IS NULL"
		);
	}

	protected static function batch_orphan_commentmeta( $limit, $args = array() ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT cm.meta_id FROM {$wpdb->commentmeta} cm
			 LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
			 WHERE c.comment_ID IS NULL LIMIT %d",
			$limit
		) );
		return self::delete_where_in( $wpdb->commentmeta, 'meta_id', $ids );
	}

	// ---------------------------------------------------------------
	// orphan_relationships — only taxonomies registered on posts
	// (we don't touch plugin taxonomies that use non-post object_ids)
	// ---------------------------------------------------------------

	protected static function post_taxonomies() {
		$taxes = array();
		foreach ( get_post_types() as $post_type ) {
			$taxes = array_merge( $taxes, get_object_taxonomies( $post_type ) );
		}
		return array_values( array_unique( $taxes ) );
	}

	protected static function count_orphan_relationships() {
		global $wpdb;
		$taxes = self::post_taxonomies();
		if ( ! $taxes ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $taxes ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a dynamically built %s,%s,... string that IS passed through $wpdb->prepare() below; this is WordPress's own documented pattern for variable-length IN() clauses. Block-disabled because the interpolation lands on an interior line of this multi-line query string.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->term_relationships} tr
			 JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			 LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id
			 WHERE p.ID IS NULL AND tt.taxonomy IN ($placeholders)",
			$taxes
		) );
		// phpcs:enable
	}

	protected static function batch_orphan_relationships( $limit, $args = array() ) {
		global $wpdb;
		$taxes = self::post_taxonomies();
		if ( ! $taxes ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $taxes ), '%s' ) );
		$prepare_args = array_merge( $taxes, array( $limit ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a dynamically built %s,%s,... string that IS passed through $wpdb->prepare() below; this is WordPress's own documented pattern for variable-length IN() clauses. Block-disabled because the interpolation lands on an interior line of this multi-line query string.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT tr.object_id, tr.term_taxonomy_id FROM {$wpdb->term_relationships} tr
			 JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			 LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id
			 WHERE p.ID IS NULL AND tt.taxonomy IN ($placeholders)
			 LIMIT %d",
			$prepare_args
		), ARRAY_A );
		// phpcs:enable
		if ( ! $rows ) {
			return 0;
		}
		$pair_values       = array();
		$pair_placeholders = array();
		foreach ( $rows as $row ) {
			$pair_values[]       = (int) $row['object_id'];
			$pair_values[]       = (int) $row['term_taxonomy_id'];
			$pair_placeholders[] = '(%d,%d)';
		}
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $pair_placeholders is a dynamically built (%d,%d),(%d,%d),... string; the actual object_id/term_taxonomy_id values are passed through $wpdb->prepare() via $pair_values below.
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->term_relationships} WHERE (object_id, term_taxonomy_id) IN (" . implode( ',', $pair_placeholders ) . ')',
			$pair_values
		) );
		// phpcs:enable
		return count( $rows );
	}

	// ---------------------------------------------------------------
	// orphan_usermeta
	// ---------------------------------------------------------------

	protected static function count_orphan_usermeta( $args = array() ) {
		global $wpdb;
		$only_ids = isset( $args['only_ids'] ) && is_array( $args['only_ids'] ) ? array_map( 'intval', $args['only_ids'] ) : null;
		if ( null === $only_ids ) {
			return (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} um
				 LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
				 WHERE u.ID IS NULL"
			);
		}
		if ( ! $only_ids ) {
			return 0;
		}
		$placeholders = self::id_placeholders( $only_ids );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a %d,%d,... string; actual values pass through $wpdb->prepare() via $only_ids. Block-disabled: interpolation lands on an interior line of this multi-line query string.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} um
			 LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
			 WHERE u.ID IS NULL AND um.umeta_id IN ($placeholders)",
			$only_ids
		) );
		// phpcs:enable
	}

	protected static function batch_orphan_usermeta( $limit, $args = array() ) {
		global $wpdb;
		$only_ids = isset( $args['only_ids'] ) && is_array( $args['only_ids'] ) ? array_map( 'intval', $args['only_ids'] ) : null;
		if ( null !== $only_ids && ! $only_ids ) {
			return 0;
		}
		if ( null === $only_ids ) {
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT um.umeta_id FROM {$wpdb->usermeta} um
				 LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
				 WHERE u.ID IS NULL LIMIT %d",
				$limit
			) );
		} else {
			$id_placeholders = self::id_placeholders( $only_ids );
			$prepare_args    = array_merge( $only_ids, array( $limit ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $id_placeholders is a %d,%d,... string; actual values pass through $wpdb->prepare() via $prepare_args. Block-disabled: interpolation lands on an interior line of this multi-line query string.
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT um.umeta_id FROM {$wpdb->usermeta} um
				 LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
				 WHERE u.ID IS NULL AND um.umeta_id IN ($id_placeholders) LIMIT %d",
				$prepare_args
			) );
			// phpcs:enable
		}
		return self::delete_where_in( $wpdb->usermeta, 'umeta_id', $ids );
	}

	protected static function rows_orphan_usermeta( $page, $per_page ) {
		global $wpdb;
		$offset  = ( $page - 1 ) * $per_page;
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT um.umeta_id, um.user_id, um.meta_key, um.meta_value
			 FROM {$wpdb->usermeta} um
			 LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
			 WHERE u.ID IS NULL
			 ORDER BY um.umeta_id DESC
			 LIMIT %d OFFSET %d",
			$per_page,
			$offset
		), ARRAY_A );
		$rows = array();
		foreach ( (array) $results as $row ) {
			$rows[] = array(
				'id'            => (int) $row['umeta_id'],
				'user_id'       => (int) $row['user_id'],
				'meta_key'      => $row['meta_key'],
				'value_preview' => mb_substr( (string) $row['meta_value'], 0, 60 ),
			);
		}
		return array(
			'rows'     => $rows,
			'total'    => self::count_orphan_usermeta(),
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	// ---------------------------------------------------------------
	// Comment helpers
	// ---------------------------------------------------------------

	/** Deletes comments together with their commentmeta. */
	protected static function delete_comments_by_ids( $ids ) {
		if ( ! $ids ) {
			return 0;
		}
		global $wpdb;
		self::delete_where_in( $wpdb->commentmeta, 'comment_id', $ids );
		self::delete_where_in( $wpdb->comments, 'comment_ID', $ids );
		return count( $ids );
	}

	// ---------------------------------------------------------------
	// spam_trash_comments
	// ---------------------------------------------------------------

	protected static function count_spam_trash_comments() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')"
		);
	}

	protected static function batch_spam_trash_comments( $limit, $args = array() ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash') LIMIT %d",
			$limit
		) );
		return self::delete_comments_by_ids( $ids );
	}

	// ---------------------------------------------------------------
	// trackbacks_pingbacks
	// ---------------------------------------------------------------

	protected static function count_trackbacks_pingbacks() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type IN ('trackback','pingback')"
		);
	}

	protected static function batch_trackbacks_pingbacks( $limit, $args = array() ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_type IN ('trackback','pingback') LIMIT %d",
			$limit
		) );
		return self::delete_comments_by_ids( $ids );
	}

	// ---------------------------------------------------------------
	// oembed_caches
	// ---------------------------------------------------------------

	protected static function count_oembed_caches() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_oembed_' ) . '%'
		) );
	}

	protected static function batch_oembed_caches( $limit, $args = array() ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT %d",
			$wpdb->esc_like( '_oembed_' ) . '%',
			$limit
		) );
		return self::delete_where_in( $wpdb->postmeta, 'meta_id', $ids );
	}

	// ---------------------------------------------------------------
	// Post helpers
	// ---------------------------------------------------------------

	/** Deletes posts together with their related meta and term relationships. */
	protected static function delete_posts_by_ids( $ids ) {
		if ( ! $ids ) {
			return 0;
		}
		global $wpdb;
		self::delete_where_in( $wpdb->postmeta, 'post_id', $ids );
		self::delete_where_in( $wpdb->term_relationships, 'object_id', $ids );
		self::delete_where_in( $wpdb->posts, 'ID', $ids );
		return count( $ids );
	}

	// ---------------------------------------------------------------
	// revisions — keep-N: a revision can be deleted if it has N or more
	// siblings newer than itself. Correlated subquery is MySQL 5.7
	// compatible (no window functions).
	// ---------------------------------------------------------------

	protected static function count_revisions( $args = array() ) {
		global $wpdb;
		$keep = isset( $args['keep_revisions'] ) ? max( 0, (int) $args['keep_revisions'] ) : 0;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} r
			 WHERE r.post_type = 'revision'
			   AND ( SELECT COUNT(*) FROM {$wpdb->posts} n
			         WHERE n.post_parent = r.post_parent
			           AND n.post_type = 'revision'
			           AND n.post_date > r.post_date ) >= %d",
			$keep
		) );
	}

	protected static function batch_revisions( $limit, $args = array() ) {
		global $wpdb;
		$keep = isset( $args['keep_revisions'] ) ? max( 0, (int) $args['keep_revisions'] ) : 0;
		$ids  = $wpdb->get_col( $wpdb->prepare(
			"SELECT r.ID FROM {$wpdb->posts} r
			 WHERE r.post_type = 'revision'
			   AND ( SELECT COUNT(*) FROM {$wpdb->posts} n
			         WHERE n.post_parent = r.post_parent
			           AND n.post_type = 'revision'
			           AND n.post_date > r.post_date ) >= %d
			 LIMIT %d",
			$keep,
			$limit
		) );
		return self::delete_posts_by_ids( $ids );
	}

	// ---------------------------------------------------------------
	// auto_drafts — older than 7 days (to protect a draft that is
	// currently being created)
	// ---------------------------------------------------------------

	protected static function count_auto_drafts() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			 WHERE post_status = 'auto-draft'
			   AND post_modified < DATE_SUB(NOW(), INTERVAL 7 DAY)"
		);
	}

	protected static function batch_auto_drafts( $limit, $args = array() ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_status = 'auto-draft'
			   AND post_modified < DATE_SUB(NOW(), INTERVAL 7 DAY)
			 LIMIT %d",
			$limit
		) );
		return self::delete_posts_by_ids( $ids );
	}

	// ---------------------------------------------------------------
	// trashed_posts — HIGH RISK: permanently deleted together with meta,
	// comments, comment meta, and term relationships
	// ---------------------------------------------------------------

	protected static function count_trashed_posts( $args = array() ) {
		global $wpdb;
		$only_ids = isset( $args['only_ids'] ) && is_array( $args['only_ids'] ) ? array_map( 'intval', $args['only_ids'] ) : null;
		if ( null === $only_ids ) {
			return (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
			);
		}
		if ( ! $only_ids ) {
			return 0;
		}
		$placeholders = self::id_placeholders( $only_ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a %d,%d,... string; actual values pass through $wpdb->prepare() via $only_ids.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash' AND ID IN ($placeholders)",
			$only_ids
		) );
	}

	protected static function batch_trashed_posts( $limit, $args = array() ) {
		global $wpdb;
		$only_ids = isset( $args['only_ids'] ) && is_array( $args['only_ids'] ) ? array_map( 'intval', $args['only_ids'] ) : null;
		if ( null !== $only_ids && ! $only_ids ) {
			return 0;
		}
		if ( null === $only_ids ) {
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' LIMIT %d",
				$limit
			) );
		} else {
			$id_placeholders = self::id_placeholders( $only_ids );
			$prepare_args    = array_merge( $only_ids, array( $limit ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $id_placeholders is a %d,%d,... string; actual values pass through $wpdb->prepare() via $prepare_args.
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' AND ID IN ($id_placeholders) LIMIT %d",
				$prepare_args
			) );
		}
		if ( ! $ids ) {
			return 0;
		}
		$comment_placeholders = self::id_placeholders( $ids );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $comment_placeholders is a dynamically built %d,%d,... string; the actual id values are passed through $wpdb->prepare() via $ids below.
		$comment_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID IN ($comment_placeholders)",
			$ids
		) );
		// phpcs:enable
		self::delete_comments_by_ids( $comment_ids );
		return self::delete_posts_by_ids( $ids );
	}

	protected static function rows_trashed_posts( $page, $per_page ) {
		global $wpdb;
		$offset  = ( $page - 1 ) * $per_page;
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_title, pm.meta_value AS trashed_time
			 FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_trash_meta_time'
			 WHERE p.post_status = 'trash'
			 ORDER BY p.ID DESC
			 LIMIT %d OFFSET %d",
			$per_page,
			$offset
		), ARRAY_A );
		$rows = array();
		foreach ( (array) $results as $row ) {
			$rows[] = array(
				'id'            => (int) $row['ID'],
				'title'         => $row['post_title'],
				'trashed_human' => $row['trashed_time'] ? human_time_diff( (int) $row['trashed_time'] ) : '',
			);
		}
		return array(
			'rows'     => $rows,
			'total'    => self::count_trashed_posts(),
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	// ---------------------------------------------------------------
	// action_scheduler — complete/failed/canceled + older than 30 days
	// ---------------------------------------------------------------

	protected static function action_scheduler_exists() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'actionscheduler_actions' ) );
	}

	protected static function woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	protected static function wc_sessions_table_exists() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'woocommerce_sessions' ) );
	}

	protected static function wc_log_table_exists() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'woocommerce_log' ) );
	}

	protected static function count_action_scheduler() {
		global $wpdb;
		$table = $wpdb->prefix . 'actionscheduler_actions';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a literal string, never user input; table names cannot use $wpdb->prepare() placeholders.
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM $table
			 WHERE status IN ('complete','failed','canceled')
			   AND scheduled_date_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)"
		);
		// phpcs:enable
	}

	protected static function batch_action_scheduler( $limit, $args = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'actionscheduler_actions';
		$logs  = $wpdb->prefix . 'actionscheduler_logs';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a literal string, never user input; table names cannot use $wpdb->prepare() placeholders.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT action_id FROM $table
			 WHERE status IN ('complete','failed','canceled')
			   AND scheduled_date_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)
			 LIMIT %d",
			$limit
		) );
		// phpcs:enable
		if ( ! $ids ) {
			return 0;
		}
		self::delete_where_in( $logs, 'action_id', $ids );
		self::delete_where_in( $table, 'action_id', $ids );
		return count( $ids );
	}

	// ---------------------------------------------------------------
	// wc_expired_sessions
	// ---------------------------------------------------------------

	protected static function count_wc_expired_sessions() {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_sessions';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a literal string, never user input; table names cannot use $wpdb->prepare() placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM $table WHERE session_expiry < %d",
			time()
		) );
	}

	protected static function batch_wc_expired_sessions( $limit, $args = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_sessions';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a literal string, never user input.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT session_id FROM $table WHERE session_expiry < %d LIMIT %d",
			time(),
			$limit
		) );
		return self::delete_where_in( $table, 'session_id', $ids );
	}

	// ---------------------------------------------------------------
	// wc_old_logs
	// ---------------------------------------------------------------

	protected static function count_wc_old_logs( $args = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_log';
		$days  = isset( $args['wc_log_days'] ) ? max( 1, (int) $args['wc_log_days'] ) : 30;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a literal string, never user input.
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM $table WHERE timestamp < DATE_SUB(NOW(), INTERVAL %d DAY)",
			$days
		) );
	}

	protected static function batch_wc_old_logs( $limit, $args = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_log';
		$days  = isset( $args['wc_log_days'] ) ? max( 1, (int) $args['wc_log_days'] ) : 30;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a literal string, never user input.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT log_id FROM $table WHERE timestamp < DATE_SUB(NOW(), INTERVAL %d DAY) LIMIT %d",
			$days,
			$limit
		) );
		return self::delete_where_in( $table, 'log_id', $ids );
	}
}
