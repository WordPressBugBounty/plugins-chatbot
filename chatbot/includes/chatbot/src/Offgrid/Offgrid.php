<?php
/**
 * Off-grid mode wiring in the chatbot module (Off-grid round 1; owner, 13 December 2026).
 *
 * - "Connect AI →" everywhere opens the setup wizard on AI / Settings (WPBot Core's
 *   qcld_wpbot_core/connect_ai_url).
 * - An AI answer that works again ends "AI failing" (Mode::mark_ai_working()).
 * - The key alert email says the chatbot answers off-grid while the AI fails.
 * - Key tests from the wizard and AI Settings run while Off-grid mode is on (they set up AI; they
 *   do not answer visitors).
 * - The knowledge base answer setting ("Passage and link" or "Link only") is saved with AI Settings.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

use QuantumCloud\Chatbot\Conversation\Reply;

defined( 'ABSPATH' ) || exit;

/**
 * Off-grid hooks.
 */
final class Offgrid {

	/**
	 * Query argument that opens the setup wizard on AI / Settings (value: a step, e.g. "connect").
	 */
	const WIZARD_ARG = 'wpbot-wizard';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_core/connect_ai_url', array( __CLASS__, 'connect_ai_url' ) );
		add_action( 'qcld_wpbot_chat/message_sent', array( __CLASS__, 'message_sent' ) );
		add_filter( 'qcld_wpbot_core/key_alert', array( __CLASS__, 'key_alert' ), 20, 4 );
		add_action( 'qcld_wpbot_core/offgrid_changed', array( __CLASS__, 'changed' ) );
	}

	/**
	 * AI / Settings with the wizard open on a step.
	 *
	 * @param string $step Step ('' for the first).
	 * @return string
	 */
	public static function wizard_url( $step = '' ) {
		return add_query_arg( self::WIZARD_ARG, '' !== $step ? $step : '1', admin_url( 'admin.php?page=wpbot_openAi' ) );
	}

	/**
	 * Help article: how Off-grid mode works and which features work without AI.
	 */
	const GUIDE_URL = 'https://www.wpbot.pro/help/off-grid-mode/';

	/**
	 * The "How Off-grid mode works" link ('' hides it).
	 *
	 * @return string
	 */
	public static function guide_url() {
		/**
		 * The help article about Off-grid mode ('' hides the link; white-label sites may point it elsewhere).
		 *
		 * @param string $url Article URL.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/offgrid_guide_url', self::GUIDE_URL );
	}

	/**
	 * Where "Connect AI →" goes: the wizard's Connect AI choice.
	 *
	 * @param string $url Default.
	 * @return string
	 */
	public static function connect_ai_url( $url ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter signature.
		return self::wizard_url( 'connect' );
	}

	/**
	 * An AI answer: the AI works (again).
	 *
	 * @param mixed $reply Reply.
	 * @return void
	 */
	public static function message_sent( $reply ) {
		if ( $reply instanceof Reply && 'ai' === $reply->source && empty( $reply->data['limited'] ) ) {
			Mode::mark_ai_working();
		}
	}

	/**
	 * Off-grid turned on or off: "AI failing" no longer applies.
	 *
	 * @return void
	 */
	public static function changed() {
		delete_option( Mode::AI_FAILING );
	}

	/**
	 * The chatbot's line in the key alert email when no backup answers: visitors get off-grid answers.
	 *
	 * @param array  $info     Alert info.
	 * @param string $module   Module.
	 * @param string $provider Provider.
	 * @param string $cause    Cause.
	 * @return array
	 */
	public static function key_alert( $info, $module, $provider, $cause ) {
		if ( 'chatbot' !== $module || ! is_array( $info ) || '' === (string) $cause || empty( $info['role'] ) || 'primary' !== $info['role'] ) {
			return $info;
		}
		if ( '' !== \QuantumCloud\Chatbot\Ai\Routing::backup() || ! Mode::backup() ) {
			return $info;
		}
		$lines = isset( $info['lines'] ) ? (array) $info['lines'] : array();
		// Replace the chatbot's "visitors see your message" line: they now get off-grid answers.
		$lines         = array_values(
			array_filter(
				$lines,
				static function ( $line ) {
					return false === strpos( (string) $line, 'No backup provider is set' );
				}
			)
		);
		$lines[]       = __( 'Until it works again, your chatbot answers in Off-grid mode: from your own site, with no AI. It goes back to the AI by itself as soon as the AI answers again.', 'chatbot' );
		$info['lines'] = $lines;
		return $info;
	}

	/**
	 * Run a key test (setup, not an answer) while Off-grid mode is on.
	 *
	 * @param callable $callback Callback.
	 * @return mixed Its result.
	 */
	public static function setup_call( callable $callback ) {
		$class = '\QuantumCloud\WPBotCore\AI\Offgrid';
		return class_exists( $class ) && method_exists( $class, 'setup_call' ) ? $class::setup_call( $callback ) : call_user_func( $callback );
	}
}
