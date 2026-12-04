<?php
/**
 * Train gets two more kinds of unanswered questions (owner, 14 November 2026):
 *
 * - "Thumbs down": a visitor disliked an answer. The widget sends the question that came before
 *   the answer with its feedback (`question`); Leads::feedback() passes it here.
 * - "Asked for a person": a visitor asks for a human ("talk to a person", "real agent"). The
 *   question they asked just before is the one the bot did not help with.
 *
 * Both go through `qcld_wpbot_chat/knowledge_gap`, like the engine's own gaps.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Train;

use QuantumCloud\Chatbot\Conversation\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Thumbs-down and "asked for a person" gaps.
 */
final class Feedback_Gaps {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/message_received', array( __CLASS__, 'on_message' ) );
	}

	/**
	 * A visitor disliked an answer.
	 *
	 * @param string $question The visitor's question before the disliked answer.
	 * @return void
	 */
	public static function disliked( $question ) {
		$question = trim( (string) $question );
		if ( '' === $question ) {
			return;
		}
		/** This action is documented in src/Conversation/Steps/Ai_Step.php */
		do_action( 'qcld_wpbot_chat/knowledge_gap', $question, 'thumbs_down', null );
	}

	/**
	 * A visitor message: when it asks for a person, the question before it goes to Train.
	 *
	 * @param Message $message Message.
	 * @return void
	 */
	public static function on_message( $message ) {
		if ( ! $message instanceof Message || ! self::asks_for_person( $message->text ) ) {
			return;
		}
		$question = self::previous_question( $message->history );
		if ( '' === $question || self::asks_for_person( $question ) ) {
			return;
		}
		/** This action is documented in src/Conversation/Steps/Ai_Step.php */
		do_action( 'qcld_wpbot_chat/knowledge_gap', $question, 'handoff', $message );
	}

	/**
	 * Whether a message asks for a human.
	 *
	 * @param string $text Message.
	 * @return bool
	 */
	public static function asks_for_person( $text ) {
		// One pattern for the whole chatbot (owner, 3 December 2026); its filter is unchanged.
		return \QuantumCloud\Chatbot\Live\Person_Request::asks( $text );
	}

	/**
	 * The visitor's last question in the history.
	 *
	 * @param array $history role, content.
	 * @return string
	 */
	public static function previous_question( array $history ) {
		for ( $i = count( $history ) - 1; $i >= 0; $i-- ) {
			if ( isset( $history[ $i ]['role'], $history[ $i ]['content'] ) && 'user' === $history[ $i ]['role'] ) {
				return trim( (string) $history[ $i ]['content'] );
			}
		}
		return '';
	}
}
