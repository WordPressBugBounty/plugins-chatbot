<?php
/**
 * The AI picks the emoji reaction (owner, 15 December 2026: "I still think you should use AI to classify
 * user response and show relevant emojis, what happens when user is typing in french?").
 *
 * When the bot's answer shows, the window script (assets/window/window.js) sends the visitor's message
 * and the start of the answer to POST wpbot-chat/v1/window/react. The site's AI (the provider that
 * answers the chat, through its cheaper model for short questions when one is set) picks one emoji from a
 * fixed list, or none, in any language. The word lists in Window\Reactions stay as the fallback: no AI
 * set up, Off-grid mode, the AI budget used, an error, or the designer's "Let the AI choose" turned off.
 *
 * Cost: one short call (about 250 tokens in, a few out) per typed message that gets an answer, logged
 * under the feature "reaction" in the AI usage log. The same message is answered from a one-day cache,
 * and each visitor may ask 60 times an hour.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Window;

use QuantumCloud\Chatbot\Ai\Ai_Client;
use QuantumCloud\Chatbot\Ai\Provider_Settings;
use QuantumCloud\Chatbot\RateLimit\Limiter;
use QuantumCloud\Chatbot\Rest\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * AI emoji reactions.
 */
final class Reaction_Ai {

	/**
	 * Output limit of the request. The reply is one emoji in a few tokens and is billed by what is
	 * used, but reasoning models (GPT-5 and later, o-series) spend part of the limit thinking: with 20
	 * they stopped with "max_tokens or model output limit was reached" (wpbot.pro, gpt-6-luna, 16
	 * December 2026). WPBot Core gives those models four times this, with low effort.
	 */
	const MAX_TOKENS = 250;

	/**
	 * The emoji the AI may pick, with what each means. Store ones only while the chat offers shopping.
	 */
	const EMOJI = array(
		'👍'  => array( 'thanks or praise', false ),
		'👋'  => array( 'a greeting or a goodbye', false ),
		'🙋'  => array( 'wants to talk to a person', false ),
		'🛠️' => array( 'something does not work: an error, a bug, a problem', false ),
		'🎉'  => array( 'the visitor shares good news: something now works, or they got what they wanted', false ),
		'❤️' => array( 'love or strong delight', false ),
		'🚚'  => array( 'shipping or delivery', false ),
		'🔄'  => array( 'a return, refund, exchange or cancellation', true ),
		'📦'  => array( 'an order: its status or tracking', true ),
		'🛒'  => array( 'the cart or checkout', true ),
		'🛍️' => array( 'products: finding, comparing, prices or buying', true ),
	);

	/**
	 * Longest visitor message and answer sent to the AI, in characters.
	 */
	const MAX_TEXT   = 300;
	const MAX_ANSWER = 400;

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Whether the AI can pick reactions on this site now.
	 *
	 * @return bool
	 */
	public static function available() {
		$theme = Window_Theme::effective();
		if ( empty( $theme['motion']['react'] ) || empty( $theme['motion']['reactAi'] ) ) {
			return false;
		}
		$on = '' !== Provider_Settings::answering_provider() && ! ( function_exists( 'qcld_wpbot_offgrid_blocks' ) && qcld_wpbot_offgrid_blocks() );
		/**
		 * Whether the AI picks the emoji reactions (default: an AI provider answers the chat and Off-grid
		 * mode is off). The chat window designer's two switches still decide first.
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/reaction_ai', $on );
	}

	/**
	 * The route's address for the window script ('' when the AI does not pick reactions).
	 *
	 * @return string
	 */
	public static function url() {
		return self::available() && function_exists( 'rest_url' ) ? esc_url_raw( rest_url( Routes::NS . '/window/react' ) ) : '';
	}

	/**
	 * The route.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			Routes::NS,
			'/window/react',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'react' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'args'                => array(
					'text'   => array( 'type' => 'string' ),
					'answer' => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Rate limit: 60 an hour per visitor (anyone may call it; it costs an AI call).
	 *
	 * @return true|\WP_Error
	 */
	public static function allowed() {
		if ( Limiter::hit( 'reaction' ) ) {
			return true;
		}
		return new \WP_Error( 'qcld_wpbot_chat_rate_limited', \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'too_many_requests' ), array( 'status' => 429 ) );
	}

	/**
	 * The emoji for a message: { emoji, by: ai|cache|fallback }. "fallback" tells the script to use its
	 * word lists (no AI now, or the AI failed).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function react( $request ) {
		return self::pick( (string) $request->get_param( 'text' ), (string) $request->get_param( 'answer' ) );
	}

	/**
	 * Pick the emoji.
	 *
	 * @param string $text   The visitor's message.
	 * @param string $answer The bot's answer (its start).
	 * @return array{emoji:string,by:string}
	 */
	public static function pick( $text, $answer ) {
		$text   = self::clip( $text, self::MAX_TEXT );
		$answer = self::clip( $answer, self::MAX_ANSWER );
		if ( '' === $text || ! self::available() ) {
			return array(
				'emoji' => '',
				'by'    => 'fallback',
			);
		}
		$shop   = self::shop();
		$key    = 'qcld_wpbot_react_' . md5( ( $shop ? 's' : 'n' ) . '|' . ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text ) ) );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && ( '' === $cached || isset( self::allowed_emoji( $shop )[ $cached ] ) ) ) {
			return array(
				'emoji' => $cached,
				'by'    => 'cache',
			);
		}
		/**
		 * Answer without calling the AI (tests): return the AI's text, or null to call it.
		 *
		 * @param string|null $reply  Default null.
		 * @param string      $prompt What would be sent.
		 */
		$prompt = self::prompt( $text, $answer );
		$reply  = apply_filters( 'qcld_wpbot_chat/pre_reaction_ai', null, $prompt );
		if ( null === $reply ) {
			// The emoji is a small extra: a failed call (the output limit reached, a slow provider)
			// ends with no emoji and adds no line to WPBot's error log (wpbot.pro, 16 December 2026).
			add_filter( 'http_request_args', array( __CLASS__, 'quiet' ), 99 );
			$res = Ai_Client::reply(
				$prompt,
				array(
					'raw'        => true,
					'json'       => true,
					'context'    => self::instructions( $shop ),
					'feature'    => 'reaction',
					'max_tokens' => self::MAX_TOKENS,
				)
			);
			remove_filter( 'http_request_args', array( __CLASS__, 'quiet' ), 99 );
			if ( is_wp_error( $res ) ) {
				return array(
					'emoji' => '',
					'by'    => 'fallback',
				);
			}
			$reply = (string) $res['text'];
		}//end if
		$emoji = self::parse( (string) $reply, $shop );
		if ( null === $emoji ) {
			return array(
				'emoji' => '',
				'by'    => 'fallback',
			);
		}
		set_transient( $key, $emoji, DAY_IN_SECONDS );
		return array(
			'emoji' => $emoji,
			'by'    => 'ai',
		);
	}

	/**
	 * Marks the reaction's own request so WPBot Core's error capture skips it (`qcld_wpbot_quiet`).
	 *
	 * @param array $args HTTP request arguments.
	 * @return array
	 */
	public static function quiet( $args ) {
		$args                     = is_array( $args ) ? $args : array();
		$args['qcld_wpbot_quiet'] = true;
		return $args;
	}

	/**
	 * The emoji the AI may pick on this site ( emoji => meaning ).
	 *
	 * @param bool $shop The chat offers shopping.
	 * @return array<string,string>
	 */
	public static function allowed_emoji( $shop ) {
		$out = array();
		foreach ( self::EMOJI as $emoji => $meta ) {
			if ( ! $meta[1] || $shop ) {
				$out[ $emoji ] = $meta[0];
			}
		}
		return $out;
	}

	/**
	 * The AI's instructions.
	 *
	 * @param bool $shop The chat offers shopping.
	 * @return string
	 */
	public static function instructions( $shop ) {
		$list = '';
		foreach ( self::allowed_emoji( $shop ) as $emoji => $meaning ) {
			$list .= '- ' . $emoji . ' ' . $meaning . "\n";
		}
		return "You choose a small emoji reaction that a website chatbot puts on the VISITOR's message, the way a person reacts to a chat message. The message can be in any language.\n"
			. "Reply with one JSON object only: {\"emoji\": \"<one emoji from the list>\"} or {\"emoji\": \"\"}.\n"
			. "Most messages get no emoji. Pick one only when the VISITOR's own words clearly are what the emoji means; the BOT ANSWER only helps you understand the message.\n"
			. "No emoji for: a general question that is not about one of the topics below, a wish or request (\"I would like to buy…\") when no emoji below means it, the visitor giving their name (even when the bot then greets them), an email address or phone number, a one-word reply such as ok, yes, no or sure, a complaint or an angry message, \"no thanks\" or \"not helpful\".\n"
			. "Thanks or praise in any language is always 👍 (not 🎉).\n"
			. "The emoji:\n" . $list;
	}

	/**
	 * The text sent for one message.
	 *
	 * @param string $text   The visitor's message.
	 * @param string $answer The bot's answer.
	 * @return string
	 */
	public static function prompt( $text, $answer ) {
		return "VISITOR:\n" . $text . "\n\nBOT ANSWER:\n" . ( '' !== $answer ? $answer : '(none)' );
	}

	/**
	 * The emoji in the AI's reply: an allowed emoji, '' for none, or null when the reply is not usable.
	 *
	 * @param string $reply Reply.
	 * @param bool   $shop  The chat offers shopping.
	 * @return string|null
	 */
	public static function parse( $reply, $shop ) {
		$reply = trim( (string) $reply );
		if ( preg_match( '/\{.*\}/s', $reply, $m ) ) {
			$data = json_decode( $m[0], true );
			if ( is_array( $data ) && array_key_exists( 'emoji', $data ) ) {
				$emoji = trim( (string) $data['emoji'] );
				if ( '' === $emoji ) {
					return '';
				}
				$allowed = self::allowed_emoji( $shop );
				if ( isset( $allowed[ $emoji ] ) ) {
					return $emoji;
				}
				// The same emoji without the variation selector (🛠 for 🛠️).
				foreach ( array_keys( $allowed ) as $one ) {
					if ( str_replace( "\u{FE0F}", '', $one ) === str_replace( "\u{FE0F}", '', $emoji ) ) {
						return $one;
					}
				}
				return '';
			}
		}
		return null;
	}

	/**
	 * Whether the chat offers shopping.
	 *
	 * @return bool
	 */
	private static function shop() {
		return class_exists( '\QuantumCloud\Chatbot\Store\Store' ) && \QuantumCloud\Chatbot\Store\Store::enabled();
	}

	/**
	 * Plain text, one line of spaces, at most $max characters.
	 *
	 * @param string $value Text.
	 * @param int    $max   Longest.
	 * @return string
	 */
	private static function clip( $value, $max ) {
		$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max, 'UTF-8' ) : substr( $value, 0, $max );
	}
}
