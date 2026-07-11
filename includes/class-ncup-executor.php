<?php
defined( 'ABSPATH' ) || exit;

/**
 * Cron-chained, time-budgeted cleanup engine.
 *
 * CRITICAL RULES (lessons carried over from Nota Backup):
 * 1) Only ONE wp_schedule_single_event(time(), ...) per chunk —
 *    never add a fallback event like time()+90 (event buildup causes
 *    state corruption).
 * 2) step_init is rejected while a state exists (single-job rule).
 * 3) The cancel flag lives in a SEPARATE option from state and is read
 *    directly via SQL — so the cron process's state writes don't
 *    overwrite the AJAX flag, and the in-process option cache doesn't
 *    show a stale value.
 */
class NCUP_Executor {

	const STATE_OPTION  = 'ncup_state';
	const CANCEL_FLAG   = 'ncup_cancel_flag';
	const BATCH_SIZE    = 500;
	const STALE_AFTER   = 120;   // sec — "stalled" if the heartbeat is older than this
	const ABANDON_AFTER = 86400; // sec — state older than this gets closed out

	public static function get_state() {
		$state = get_option( self::STATE_OPTION );
		return is_array( $state ) ? $state : null;
	}

	protected static function save_state( $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}

	public static function step_init( $category_ids, $run_type = 'manual', $selected_ids = array() ) {
		if ( self::get_state() ) {
			return new WP_Error( 'ncup_busy', __( 'A cleanup is already running.', 'nota-cleanup' ) );
		}
		$keep        = (int) NCUP_Settings::get( 'keep_revisions' );
		$wc_log_days = (int) NCUP_Settings::get( 'wc_log_days' );
		$queue       = array();
		$totals      = array();
		foreach ( (array) $category_ids as $id ) {
			if ( ! NCUP_Categories::is_valid( $id ) ) {
				continue;
			}
			$args = array(
				'keep_revisions' => $keep,
				'wc_log_days'    => $wc_log_days,
			);
			if ( isset( $selected_ids[ $id ] ) ) {
				$args['only_ids'] = $selected_ids[ $id ];
			}
			$count = NCUP_Categories::count( $id, $args );
			if ( $count > 0 ) {
				$queue[]       = $id;
				$totals[ $id ] = $count;
			}
		}
		if ( ! $queue ) {
			return new WP_Error( 'ncup_empty', __( 'Nothing to clean in the selected categories.', 'nota-cleanup' ) );
		}
		$state = array(
			'run_type'       => $run_type,
			'queue'          => $queue,
			'totals'         => $totals,
			'deleted'        => array_fill_keys( $queue, 0 ),
			'heartbeat'      => time(),
			'started_at'     => time(),
			'keep_revisions' => $keep,
			'wc_log_days'    => $wc_log_days,
			'only_ids'       => $selected_ids,
		);
		delete_option( self::CANCEL_FLAG );
		add_option( self::STATE_OPTION, $state, '', 'no' );
		self::schedule_next();
		return true;
	}

	protected static function schedule_next() {
		if ( ! wp_next_scheduled( 'ncup_process_chunk' ) ) {
			wp_schedule_single_event( time(), 'ncup_process_chunk' );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	public static function process_chunk() {
		$state = self::get_state();
		if ( ! $state ) {
			return; // Harmless if triggered externally: no-op when there's no state.
		}
		if ( self::cancel_requested() ) {
			self::finalize( $state, 'cancelled' );
			return;
		}

		$limit = (int) ini_get( 'max_execution_time' );
		if ( $limit <= 0 ) {
			$limit = 30;
		}
		$budget   = max( 5, min( 20, $limit * 0.5 ) );
		$start    = microtime( true );
		$only_ids = isset( $state['only_ids'] ) ? $state['only_ids'] : array();

		while ( ! empty( $state['queue'] ) && ( microtime( true ) - $start ) < $budget ) {
			$current = $state['queue'][0];
			$args    = array(
				'keep_revisions' => isset( $state['keep_revisions'] ) ? (int) $state['keep_revisions'] : 0,
				'wc_log_days'    => isset( $state['wc_log_days'] ) ? (int) $state['wc_log_days'] : 30,
			);
			if ( isset( $only_ids[ $current ] ) ) {
				$args['only_ids'] = $only_ids[ $current ];
			}
			$deleted = NCUP_Categories::delete_batch( $current, self::BATCH_SIZE, $args );
			if ( $deleted > 0 ) {
				$state['deleted'][ $current ] += $deleted;
			} else {
				array_shift( $state['queue'] ); // Category done.
			}
			$state['heartbeat'] = time();
			self::save_state( $state );
			if ( self::cancel_requested() ) {
				self::finalize( $state, 'cancelled' );
				return;
			}
		}

		if ( ! empty( $state['queue'] ) ) {
			self::schedule_next(); // ONE new event — no fallback.
		} else {
			self::finalize( $state, 'completed' );
		}
	}

	protected static function finalize( $state, $status ) {
		wp_cache_flush(); // One-time invalidation after direct SQL deletes.
		NCUP_Logger::add( array(
			'run_type'    => $state['run_type'],
			'status'      => $status,
			'deleted'     => $state['deleted'],
			'total'       => array_sum( $state['deleted'] ),
			'started_at'  => $state['started_at'],
			'finished_at' => time(),
		) );
		NCUP_Scanner::clear_cache();
		wp_clear_scheduled_hook( 'ncup_process_chunk' );
		delete_option( self::STATE_OPTION );
		delete_option( self::CANCEL_FLAG );
	}

	public static function status() {
		$state = self::get_state();
		if ( $state && ( time() - $state['started_at'] ) > self::ABANDON_AFTER ) {
			self::finalize( $state, 'abandoned' );
			$state = null;
		}
		if ( ! $state ) {
			$log = NCUP_Logger::all();
			return array(
				'active'   => false,
				'last_log' => isset( $log[0] ) ? $log[0] : null,
			);
		}
		$total = array_sum( $state['totals'] );
		$done  = array_sum( $state['deleted'] );
		return array(
			'active'       => true,
			'progress_pct' => $total ? min( 100, (int) round( $done * 100 / $total ) ) : 0,
			'totals'       => $state['totals'],
			'deleted'      => $state['deleted'],
			'current'      => isset( $state['queue'][0] ) ? $state['queue'][0] : null,
			'stalled'      => ( time() - $state['heartbeat'] ) > self::STALE_AFTER,
			'run_type'     => $state['run_type'],
			'last_log'     => null,
		);
	}

	/**
	 * Advances a stalled chain within this request. If work remains,
	 * process_chunk sets up its own single event — if cron can spawn, the
	 * chain revives itself; if it can't spawn (DISABLE_WP_CRON, loopback
	 * blocked), each resume call does one budget's worth of work; since the
	 * JS polling calls resume whenever it sees a stalled state, the job
	 * still finishes as long as the user stays on the page.
	 */
	public static function resume() {
		if ( ! self::get_state() ) {
			return false;
		}
		self::process_chunk();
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

	/** ncup_weekly_cleanup handler — low-risk categories only. */
	public static function run_weekly() {
		if ( ! NCUP_Settings::get( 'weekly_enabled' ) ) {
			return;
		}
		if ( self::get_state() ) {
			NCUP_Logger::add( array(
				'run_type'    => 'scheduled',
				'status'      => 'skipped_busy',
				'deleted'     => array(),
				'total'       => 0,
				'started_at'  => time(),
				'finished_at' => time(),
			) );
			return;
		}
		$low = array();
		foreach ( NCUP_Categories::all() as $id => $def ) {
			if ( 'low' === $def['risk'] ) {
				$low[] = $id;
			}
		}
		self::step_init( $low, 'scheduled' );
	}
}
