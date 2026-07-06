<?php
defined( 'ABSPATH' ) || exit;

class NCUP_Ajax {

	public static function init() {
		foreach ( array( 'scan', 'start', 'status', 'cancel', 'resume', 'save_settings', 'table_optimize' ) as $action ) {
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
		if ( isset( $_POST['keep_revisions'] ) ) {
			NCUP_Settings::update( array( 'keep_revisions' => (int) $_POST['keep_revisions'] ) );
		}
		// phpcs:enable
		$result = NCUP_Executor::step_init( $categories, 'manual' );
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
}
