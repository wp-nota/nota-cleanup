<?php
defined( 'ABSPATH' ) || exit;

class NCUP_Ajax {

	public static function init() {
		foreach ( array( 'scan', 'start', 'status', 'cancel', 'resume', 'save_settings', 'table_optimize', 'list_rows', 'options_scan_start', 'options_scan_status', 'options_scan_resume', 'options_scan_cancel', 'options_delete' ) as $action ) {
			add_action( 'wp_ajax_ncup_' . $action, array( __CLASS__, $action ) );
		}
	}

	/** First line of every endpoint: nonce + capability check. No exceptions. */
	protected static function guard() {
		check_ajax_referer( 'ncup_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You are not allowed to do this.', 'nota-cleanup' ) ), 403 );
		}
	}

	public static function scan() {
		self::guard();
		wp_send_json_success( NCUP_Scanner::scan( true ) );
	}

	public static function start() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		$categories = isset( $_POST['categories'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['categories'] ) ) : array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		if ( isset( $_POST['keep_revisions'] ) || isset( $_POST['wc_log_days'] ) ) {
			$to_save = array();
			if ( isset( $_POST['keep_revisions'] ) ) {
				$to_save['keep_revisions'] = (int) $_POST['keep_revisions'];
			}
			if ( isset( $_POST['wc_log_days'] ) ) {
				$to_save['wc_log_days'] = (int) $_POST['wc_log_days'];
			}
			NCUP_Settings::update( $to_save );
		}
		$selected_ids = self::sanitize_selected_ids( isset( $_POST['selected_ids'] ) ? wp_unslash( $_POST['selected_ids'] ) : array() );
		// phpcs:enable
		if ( is_wp_error( $selected_ids ) ) {
			wp_send_json_error( array( 'message' => $selected_ids->get_error_message() ) );
		}
		$result = NCUP_Executor::step_init( $categories, 'manual', $selected_ids );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( NCUP_Executor::status() );
	}

	public static function status() {
		self::guard();
		wp_send_json_success( NCUP_Executor::status() );
	}

	public static function cancel() {
		self::guard();
		NCUP_Executor::request_cancel();
		wp_send_json_success();
	}

	public static function resume() {
		self::guard();
		NCUP_Executor::resume();
		wp_send_json_success( NCUP_Executor::status() );
	}

	public static function save_settings() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		$saved = NCUP_Settings::update( array(
			'weekly_enabled' => ! empty( $_POST['weekly_enabled'] ),
			'keep_revisions' => isset( $_POST['keep_revisions'] ) ? (int) $_POST['keep_revisions'] : 0,
			'wc_log_days'    => isset( $_POST['wc_log_days'] ) ? (int) $_POST['wc_log_days'] : 30,
		) );
		// phpcs:enable
		wp_send_json_success( $saved );
	}

	public static function table_optimize() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		$table  = isset( $_POST['table'] ) ? sanitize_text_field( wp_unslash( $_POST['table'] ) ) : '';
		$result = NCUP_Tables::optimize( $table );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success();
	}

	public static function list_rows() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		$category = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		$page     = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$result   = NCUP_Categories::list_rows( $category, $page );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	public static function options_scan_start() {
		self::guard();
		$result = NCUP_Options_Scanner::step_init();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( NCUP_Options_Scanner::status() );
	}

	public static function options_scan_status() {
		self::guard();
		wp_send_json_success( NCUP_Options_Scanner::status() );
	}

	public static function options_scan_resume() {
		self::guard();
		NCUP_Options_Scanner::resume();
		wp_send_json_success( NCUP_Options_Scanner::status() );
	}

	public static function options_scan_cancel() {
		self::guard();
		NCUP_Options_Scanner::request_cancel();
		wp_send_json_success();
	}

	public static function options_delete() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in self::guard() above.
		$names  = isset( $_POST['names'] ) && is_array( $_POST['names'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['names'] ) ) : array();
		$result = NCUP_Options_Scanner::delete_options( $names );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'deleted' => $result ) );
	}

	/**
	 * Sanitizes the client-supplied `selected_ids` map: { category => [id, id, ...] }.
	 * Non-array input, or a non-array id list for a given category, is skipped
	 * rather than treated as fatal. A category with more than 2000 individually
	 * selected ids returns a WP_Error instead of proceeding — "Select all" exists
	 * precisely for larger sets, and an unbounded array here would both build a
	 * pathologically large SQL IN() clause and bloat the ncup_state option.
	 */
	public static function sanitize_selected_ids( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$selected_ids = array();
		foreach ( $raw as $cat => $ids ) {
			if ( ! is_array( $ids ) ) {
				continue;
			}
			$ids = array_map( 'absint', $ids );
			if ( count( $ids ) > 2000 ) {
				return new WP_Error( 'ncup_too_many_ids', __( 'Too many rows selected individually — use "Select all" for large sets.', 'nota-cleanup' ) );
			}
			$selected_ids[ sanitize_key( (string) $cat ) ] = $ids;
		}
		return $selected_ids;
	}
}
