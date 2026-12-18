<?php
/**
 * Live chat in the chat window (live chat rebuild LC2; in the chatbot module since 22 November 2026,
 * so WPBot Free has it too).
 *
 * A host calls Widget::enqueue() from its front-end scripts with the handles the script needs and
 * its pictures and bot name. Nothing loads while live chat is off; once on, the script does nothing
 * until a visitor takes the bot's offer (or resumes a running chat).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

defined( 'ABSPATH' ) || exit;

/**
 * Chat window script.
 */
final class Widget {

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'qcld-wp-chatbot-live';

	/**
	 * Load the script (when live chat is on).
	 *
	 * @param array $args deps (script handles: jQuery and the host's chat script), agent_image,
	 *                    client_image, bot (the bot's name).
	 * @return bool Whether it loaded.
	 */
	public static function enqueue( array $args = array() ) {
		if ( ! Live::enabled() ) {
			return false;
		}
		$deps = isset( $args['deps'] ) ? array_values( (array) $args['deps'] ) : array( 'jquery' );
		wp_register_script( self::HANDLE, Inbox::asset( 'live/widget.js' ), $deps, Inbox::version(), true );
		wp_localize_script( self::HANDLE, 'qcldLive', self::config( $args ) );
		wp_enqueue_script( self::HANDLE );
		wp_enqueue_style( self::HANDLE, Inbox::asset( 'live/widget.css' ), array(), Inbox::version() );
		return true;
	}

	/**
	 * The script's settings.
	 *
	 * @param array $args agent_image, client_image, bot.
	 * @return array
	 */
	public static function config( array $args = array() ) {
		$config = array(
			'enabled'     => true,
			'mode'        => Escalation::settings()['mode'],
			// Live chat only (owner, 17 December 2026): the window opens into a live chat, no bot.
			'liveOnly'    => Escalation::live_only(),
			// A hint for the welcome line; the server says again when the chat starts.
			'available'   => Escalation::live_only() ? Routing::available() : true,
			// Ask for the name and email first, as the bot's greeting does (Start Menu > Behaviour).
			'askName'     => ! \QuantumCloud\Chatbot\Settings\Options::on( 'skip_wp_greetings' ),
			// "Leave a message" (and voice), for nobody online in Live chat only. Always the away offer: the
			// offer itself showed "Chat with our team" when someone was online at page load (owner, 18 December 2026).
			'awayHtml'    => Escalation::live_only() ? Escalation::away_html() : '',
			/**
			 * Seconds a visitor waits for the team's first reply before the window offers "Leave a
			 * message" (the chat stays in the queue). 0 switches it off.
			 *
			 * @param int $seconds Default 120.
			 */
			'waitFor'     => max( 0, (int) apply_filters( 'qcld_wpbot_chat/live_wait_fallback', 120 ) ),
			'rest'        => esc_url_raw( rest_url( Rest::NS . '/live' ) ),
			'tokenUrl'    => esc_url_raw( rest_url( Rest::NS . '/token' ) ),
			'agentImage'  => isset( $args['agent_image'] ) ? (string) $args['agent_image'] : '',
			'clientImage' => isset( $args['client_image'] ) ? (string) $args['client_image'] : '',
			// "Notify me when we reply" (Web Push); null when off or not possible.
			'push'        => Live::widget_settings()['push'],
			// The rating at the end of a chat (WPBot Pro switches it on).
			'rating'      => false,
			'i18n'        => array(
				'team'         => __( 'Our team', 'chatbot' ),
				'bot'          => isset( $args['bot'] ) && '' !== (string) $args['bot'] ? (string) $args['bot'] : __( 'Bot', 'chatbot' ),
				'you'          => __( 'You', 'chatbot' ),
				'typing'       => __( 'is typing…', 'chatbot' ),
				'end'          => __( 'End chat', 'chatbot' ),
				/* translators: %s: agent name */
				'chattingWith' => __( 'Chatting with %s', 'chatbot' ),
				'waiting'      => __( 'Waiting for our team…', 'chatbot' ),
				'connecting'   => __( 'Connecting you to our team…', 'chatbot' ),
				'busy'         => __( 'Everyone is busy right now. Stay here and we will answer as soon as we can, or leave a message.', 'chatbot' ),
				'failed'       => __( 'The live chat could not start. Please try again.', 'chatbot' ),
				/* translators: %s: agent name */
				'joined'       => __( '%s joined the chat.', 'chatbot' ),
				'waitLong'     => __( 'Sorry for the wait. Nobody from our team is free right now: leave a message and we will reply by email, or keep waiting here.', 'chatbot' ),
				'transferred'  => __( 'You are being transferred to a colleague.', 'chatbot' ),
				'ended'        => __( 'The chat has ended.', 'chatbot' ),
				/* translators: %s: agent name */
				'handedBack'   => __( '%s left the chat. You\'re back with our assistant.', 'chatbot' ),
				'rateQ'        => __( 'How was the chat?', 'chatbot' ),
				'good'         => __( 'Good', 'chatbot' ),
				'bad'          => __( 'Not good', 'chatbot' ),
				'thanks'       => __( 'Thank you for your feedback.', 'chatbot' ),
				'notSent'      => __( 'The message was not sent.', 'chatbot' ),
				'noThanks'     => __( 'No problem. Ask me anything else.', 'chatbot' ),
				'deflect'      => __( 'I can help with that. What is it about?', 'chatbot' ),
				'notify'       => __( '🔔 Notify me when we reply', 'chatbot' ),
				'welcome'      => __( 'Hi! Send us a message and someone from our team will reply here.', 'chatbot' ),
				'askName'      => __( 'Before we start, what is your name?', 'chatbot' ),
				/* translators: %s: the visitor's name */
				'askEmail'     => __( 'Thanks, %s. What is your email, so we can reply if you leave? Type "skip" to go on without one.', 'chatbot' ),
				'badEmail'     => __( 'That doesn\'t look like an email address. Try again, or type "skip".', 'chatbot' ),
				'skip'         => __( 'skip', 'chatbot' ),
				'notifyOn'     => __( '🔔 We will notify you', 'chatbot' ),
				'notifyFailed' => __( 'This browser window can\'t show notifications (private windows and sites with notifications turned off can\'t). Keep this tab open: you will hear a sound when we reply.', 'chatbot' ),
			),
		);
		/**
		 * The chat window's live chat settings (WPBot Pro: rating).
		 *
		 * @param array $config Settings.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/live_widget_config', $config );
	}
}
