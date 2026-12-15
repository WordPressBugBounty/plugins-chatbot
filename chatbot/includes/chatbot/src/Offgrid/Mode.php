<?php
/**
 * Off-grid mode for the chatbot (owner, 6–7 and 13 December 2026: "Answers from your own site.
 * No AI, no key, no cost.").
 *
 * WPBot Core stores the switch and refuses every AI call while it is on (AI\Offgrid). This class
 * is the chatbot's view of it:
 * - is_on(): the owner's switch (works without Core: off).
 * - answering(): the chatbot answers off-grid right now: the switch is on, or the AI is failing
 *   (the main provider fails and no backup can answer). AI failing is temporary: the saved switch
 *   is not changed and the chatbot goes back to the AI by itself as soon as an AI answer works.
 * - kb_answer(): what a knowledge base answer shows: "passage" (the best 2–3 sentences and a
 *   "Read more" link, default) or "link" (only the link).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Off-grid state.
 */
final class Mode {

	/**
	 * Option: how a knowledge base answer looks off-grid ('passage' or 'link').
	 */
	const KB_ANSWER = 'qcld_wpbot_offgrid_kb_answer';

	/**
	 * Option: when the AI last failed with no backup answering (GMT timestamp; missing = working).
	 */
	const AI_FAILING = 'qcld_wpbot_offgrid_ai_failing';

	/**
	 * Option: Off-grid answers as the AI's backup ('1', the default, or '0').
	 */
	const BACKUP = 'qcld_wpbot_offgrid_backup';

	/**
	 * Whether the owner switched Off-grid mode on.
	 *
	 * @return bool
	 */
	public static function is_on() {
		$class = '\QuantumCloud\WPBotCore\AI\Offgrid';
		return class_exists( $class ) ? (bool) $class::is_on() : false;
	}

	/**
	 * Turn the switch on or off (keys and AI settings are kept).
	 *
	 * @param bool $on On.
	 * @return void
	 */
	public static function set( $on ) {
		$class = '\QuantumCloud\WPBotCore\AI\Offgrid';
		if ( class_exists( $class ) ) {
			$class::set( (bool) $on );
		}
	}

	/**
	 * Whether Off-grid answers are the AI's backup (round 2, owner 13 December 2026): when the AI
	 * fails and no backup provider answers, the chatbot answers from the site. On unless the owner
	 * chose "None (show the friendly message)" as the backup.
	 *
	 * @return bool
	 */
	public static function backup() {
		return '0' !== (string) get_option( self::BACKUP, '1' );
	}

	/**
	 * Save the backup choice.
	 *
	 * @param bool $on Off-grid answers as the backup.
	 * @return void
	 */
	public static function set_backup( $on ) {
		update_option( self::BACKUP, $on ? '1' : '0', false );
	}

	/**
	 * Whether the AI is failing right now (marked by the last AI attempt).
	 *
	 * @return bool
	 */
	public static function ai_failing() {
		return (int) get_option( self::AI_FAILING, 0 ) > 0;
	}

	/**
	 * Since when the AI is failing (GMT timestamp; 0 when it works).
	 *
	 * @return int
	 */
	public static function ai_failing_since() {
		return (int) get_option( self::AI_FAILING, 0 );
	}

	/**
	 * The AI failed and no backup answered: answer off-grid until it works again.
	 *
	 * @return void
	 */
	public static function mark_ai_failing() {
		if ( ! self::ai_failing() ) {
			update_option( self::AI_FAILING, time(), false );
			/**
			 * The chatbot started answering off-grid because the AI is failing.
			 */
			do_action( 'qcld_wpbot_chat/offgrid_ai_failing' );
		}
	}

	/**
	 * An AI answer worked: back to the AI.
	 *
	 * @return void
	 */
	public static function mark_ai_working() {
		if ( self::ai_failing() ) {
			delete_option( self::AI_FAILING );
			/**
			 * The AI answers again after a failure.
			 */
			do_action( 'qcld_wpbot_chat/offgrid_ai_back' );
		}
	}

	/**
	 * Whether a knowledge base answer shows the passage ('passage') or only the link ('link').
	 *
	 * @return string
	 */
	public static function kb_answer() {
		return 'link' === get_option( self::KB_ANSWER, 'passage' ) ? 'link' : 'passage';
	}

	/**
	 * Clean a posted knowledge base answer choice.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	public static function clean_kb_answer( $value ) {
		return 'link' === $value ? 'link' : 'passage';
	}
}
