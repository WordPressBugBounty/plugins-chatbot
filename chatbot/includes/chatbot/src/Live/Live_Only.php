<?php
/**
 * Live chat only (owner, 17 December 2026: "Users should be able to use WPBot in four different
 * ways … Live Chat Only – No AI or API key required").
 *
 * In this mode the chat window opens into a live chat (assets/live/widget.js, `mode` live_only) and
 * the bot never answers. This step is the server's guard for a message that reaches the bot anyway
 * (a cached page, a script that failed): it goes to the visitor's live conversation, or the visitor
 * gets the "Chat with our team" offer ("Leave a message" when nobody is available). It runs first,
 * before any search, knowledge base or AI step, so no AI call is made.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

use QuantumCloud\Chatbot\Conversation\Context;
use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Conversation\Reply;
use QuantumCloud\Chatbot\Conversation\Step;

defined( 'ABSPATH' ) || exit;

/**
 * The bot stays silent in "Live chat only".
 */
final class Live_Only implements Step {

	/**
	 * Register the step first in both pipelines.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/pipeline_steps', array( __CLASS__, 'steps' ), 5 );
		add_filter( 'qcld_wpbot_chat/ai_bridge_steps', array( __CLASS__, 'steps' ), 5 );
	}

	/**
	 * Put this step first.
	 *
	 * @param array $steps Steps.
	 * @return array
	 */
	public static function steps( $steps ) {
		$steps = is_array( $steps ) ? $steps : array();
		array_unshift( $steps, new self() );
		return $steps;
	}

	/**
	 * Step id.
	 *
	 * @return string
	 */
	public function id() {
		return 'live_only';
	}

	/**
	 * Runs only in "Live chat only" with live chat on.
	 *
	 * @return bool
	 */
	public function enabled() {
		return Escalation::live_only();
	}

	/**
	 * The chat session of a message (REST: session_id; the legacy widget: legacy_session).
	 *
	 * @param Message $message Message.
	 * @return string
	 */
	public static function session( Message $message ) {
		if ( '' !== (string) $message->session_id ) {
			return (string) $message->session_id;
		}
		return isset( $message->extra['legacy_session'] ) ? (string) $message->extra['legacy_session'] : '';
	}

	/**
	 * Web messages go to the live conversation; the bot answers nothing. Messaging channels are left
	 * to their own handover (WPBot Pro answers them as "People only" in this mode).
	 *
	 * @param Message $message Message.
	 * @param Context $context Context.
	 * @return Reply|null
	 */
	public function handle( Message $message, Context $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Step interface.
		if ( 'web' !== (string) $message->channel ) {
			return null;
		}
		$session = self::session( $message );
		$conv    = '' !== $session ? Conversations::by_session( $session ) : null;
		if ( $conv && '' !== trim( (string) $message->text ) ) {
			Conversations::message( (int) $conv['id'], 'user', (string) $message->text, 'visitor' );
			return Reply::make(
				$this->id(),
				array(
					'text' => __( 'Your message went to our team.', 'chatbot' ),
					'data' => array(
						'live' => array( 'conversation' => (int) $conv['id'] ),
					),
				)
			);
		}
		return Reply::make(
			$this->id(),
			array(
				'html' => Escalation::offer_html( 'live_only' ),
				'data' => array(
					'live' => array( 'start' => true ),
				),
			)
		);
	}
}
