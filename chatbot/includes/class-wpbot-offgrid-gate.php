<?php
/**
 * Off-grid mode gate for the host's own AI code that WPBot Core's guard cannot see.
 *
 * WPBot Core refuses every AI call made through its AI client and every WordPress HTTP API
 * request to an AI host from WPBot's files. The legacy provider integrations
 * (includes/integration/*) stream with raw cURL, so their endpoints ask this gate first.
 *
 * @package WPBot Free
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_offgrid_blocks' ) ) {
	/**
	 * Whether AI calls are refused right now (Off-grid mode is on and no key test is running).
	 *
	 * @return bool
	 */
	function qcld_wpbot_offgrid_blocks() {
		if ( class_exists( '\QuantumCloud\WPBotCore\AI\Offgrid' ) ) {
			return \QuantumCloud\WPBotCore\AI\Offgrid::blocks();
		}
		return false;
	}
}

if ( ! function_exists( 'qcld_wpbot_offgrid_message' ) ) {
	/**
	 * The reply a legacy AI endpoint gives while Off-grid mode is on.
	 *
	 * @return string
	 */
	function qcld_wpbot_offgrid_message() {
		return __( 'Off-grid mode is on: WPBot answers from your own site and makes no AI calls.', 'chatbot' );
	}
}

if ( ! function_exists( 'qcld_wpbot_offgrid_legacy_actions' ) ) {
	/**
	 * AJAX actions of the legacy widget that ask an AI provider for a reply: action => 'stream'
	 * (server-sent events) or 'json'.
	 *
	 * @return array<string,string>
	 */
	function qcld_wpbot_offgrid_legacy_actions() {
		$actions = array(
			'qcld_openai_response' => 'json',
			'qcld_stream_openai'   => 'stream',
			'claude_response'      => 'json',
			'qcld_stream_claude'   => 'stream',
			'qcld_gemini_response' => 'json',
			'qcld_grok_response'   => 'json',
			'qcld_stream_grokai'   => 'stream',
			'mistral_response'     => 'json',
			'openrouter_response'  => 'json',
			'deepseek_response'    => 'json',
		);

		/**
		 * Legacy AJAX actions refused while Off-grid mode is on (action => 'stream' or 'json').
		 *
		 * @param array $actions Actions.
		 */
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WPBot hook names put a slash after the prefix.
		return (array) apply_filters( 'qcld_wpbot_free/offgrid_legacy_actions', $actions );
	}
}

if ( ! function_exists( 'qcld_wpbot_offgrid_intercept_ajax' ) ) {
	/**
	 * Off-grid mode: answer the legacy widget's AI requests before the provider code runs
	 * (admin-ajax fires admin_init before wp_ajax_*). The widget shows the message as it shows
	 * any provider error.
	 *
	 * @return void
	 */
	function qcld_wpbot_offgrid_intercept_ajax() {
		if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the action name is read, to refuse the request.
			return;
		}
		$action  = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$actions = qcld_wpbot_offgrid_legacy_actions();
		if ( ! isset( $actions[ $action ] ) || ! qcld_wpbot_offgrid_blocks() ) {
			return;
		}
		$message = qcld_wpbot_offgrid_message();
		if ( 'stream' === $actions[ $action ] ) {
			if ( ! headers_sent() ) {
				header( 'Content-Type: text/event-stream; charset=utf-8' );
				header( 'Cache-Control: no-cache' );
			}
			echo 'data: [ERROR] ' . esc_html( $message ) . "\n\n";
			echo "data: [DONE]\n\n";
			wp_die( '', '', array( 'response' => 200 ) );
		}
		wp_send_json(
			array(
				'status'  => 'error',
				'offgrid' => true,
				'msg'     => esc_html( $message ),
				'message' => esc_html( $message ),
			)
		);
	}
	add_action( 'admin_init', 'qcld_wpbot_offgrid_intercept_ajax', 1 );
}
