<?php
/**
 * Maximum message length (website session, 3 December 2026: "Can I limit the character amount that
 * user can paste in the chatbot?"). One setting for the whole chat, WPBot Free and Pro: the message
 * box stops at it, and the server trims every visitor message to it before anything else runs, so a
 * direct request can't get round it and the AI's cost stays bounded.
 *
 * Covered on the server: the hosts' chat AJAX actions (AI answers, streaming, site search, product
 * search, Dialogflow, conversational form answers, the support email), the module's chat and live
 * chat REST messages and the channel answers.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Conversation;

defined( 'ABSPATH' ) || exit;

/**
 * Maximum message length.
 */
final class Message_Limit {

	const OPTION  = 'qcld_wpbot_chat_max_message_length';
	const DEFAULT = 1000;
	const MIN     = 50;
	const MAX     = 10000;

	/**
	 * The hosts' chat AJAX actions that carry a visitor's message.
	 */
	const ACTIONS = array(
		'openai_response',
		'qcld_openai_response',
		'gemini_response',
		'qcld_gemini_response',
		'openai_agent_response',
		'qcld_grok_response',
		'claude_response',
		'openrouter_response',
		'mistral_response',
		'ollama_response',
		'deepseek_response',
		'qcld_stream_openai',
		'qcld_stream_gemini',
		'qcld_stream_grokai',
		'qcld_stream_claude',
		'qcld_tvly_respose',
		'wpbo_search_site',
		'wpbo_search_response',
		'wpbo_search_responseby_intent',
		'wpbo_search_response_catlist',
		'wpbo_search_site_pagination',
		'wpbo_search_site_pagination2',
		'wpbo_default_search_pagination2',
		'wpbo_failed_response',
		'qcld_wb_chatbot_keyword',
		'qcld_wp_df_api_call',
		'qcld_wp_df_api_cx',
		'wpbot_capture_form_value',
		'qcld_wb_chatbot_support_email',
		'qcld_wpbot_chat_person_request',
		'qcld_wpbot_chat_email_lead',
	);

	/**
	 * Request fields that hold the visitor's own words.
	 */
	const FIELDS = array( 'keyword', 'message', 'question', 'msg', 'text', 'dfquery', 'answer' );

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function init() {
		// admin-ajax.php runs admin_init before the wp_ajax_ action, so every handler gets the trimmed text.
		add_action( 'admin_init', array( __CLASS__, 'guard_ajax' ), 0 );
	}

	/**
	 * A stored or posted value, checked: a whole number from 50 to 10,000; anything else is the default.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function sanitize( $value ) {
		if ( is_string( $value ) ) {
			$value = str_replace( array( ',', ' ' ), '', trim( $value ) );
		}
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT;
		}
		return (int) min( self::MAX, max( self::MIN, (int) round( (float) $value ) ) );
	}

	/**
	 * The limit in characters.
	 *
	 * @return int
	 */
	public static function get() {
		/**
		 * Maximum length of a visitor's chat message, in characters.
		 *
		 * @param int $max Limit.
		 */
		return self::sanitize( apply_filters( 'qcld_wpbot_chat/max_message_length', self::sanitize( get_option( self::OPTION, self::DEFAULT ) ) ) );
	}

	/**
	 * Save the setting.
	 *
	 * @param mixed $value Value.
	 * @return int The stored value.
	 */
	public static function save( $value ) {
		$value = self::sanitize( $value );
		update_option( self::OPTION, $value, true );
		return $value;
	}

	/**
	 * A visitor's message cut to the limit (characters, not bytes).
	 *
	 * @param string   $text Text.
	 * @param int|null $max  Limit (default: the setting).
	 * @return string
	 */
	public static function clip( $text, $max = null ) {
		$text = (string) $text;
		$max  = null === $max ? self::get() : max( 1, (int) $max );
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $text, 'UTF-8' ) > $max ? mb_substr( $text, 0, $max, 'UTF-8' ) : $text;
		}
		return strlen( $text ) > $max ? substr( $text, 0, $max ) : $text;
	}

	/**
	 * The chat AJAX actions this limit covers.
	 *
	 * @return string[]
	 */
	public static function actions() {
		/**
		 * Chat AJAX actions whose visitor text is trimmed to the maximum message length.
		 *
		 * @param string[] $actions Actions.
		 */
		// The AI bridge's actions too, so a provider added there is covered here.
		$actions = array_values( array_unique( array_merge( self::ACTIONS, array_keys( \QuantumCloud\Chatbot\Legacy\Ai_Bridge::JSON_ACTIONS ), array_keys( \QuantumCloud\Chatbot\Legacy\Ai_Bridge::STREAM_ACTIONS ) ) ) );
		return (array) apply_filters( 'qcld_wpbot_chat/message_limit_actions', $actions );
	}

	/**
	 * On a chat AJAX request: trim the visitor's words in the request to the limit.
	 *
	 * @return void
	 */
	public static function guard_ajax() {
		if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() || empty( $_REQUEST['action'] ) || ! is_string( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the action name; the handlers check their nonces.
			return;
		}
		$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
		if ( ! in_array( $action, self::actions(), true ) ) {
			return;
		}
		self::trim_request();
	}

	/**
	 * Trim the message fields of the current request ($_POST, $_GET and $_REQUEST, which keep their slashes).
	 *
	 * @return void
	 */
	public static function trim_request() {
		$max = self::get();
		// phpcs:disable WordPress.Security.NonceVerification -- trims the visitor's text before the handlers, which check their nonces.
		self::trim_fields( $_POST, $max );
		self::trim_fields( $_GET, $max );
		self::trim_fields( $_REQUEST, $max );
		// phpcs:enable
	}

	/**
	 * Trim the message fields of one request array.
	 *
	 * @param array $fields Request array (slashed), changed in place.
	 * @param int   $max    Limit.
	 * @return void
	 */
	private static function trim_fields( array &$fields, $max ) {
		foreach ( self::FIELDS as $field ) {
			if ( isset( $fields[ $field ] ) && is_string( $fields[ $field ] ) ) {
				$fields[ $field ] = wp_slash( self::clip( wp_unslash( $fields[ $field ] ), $max ) );
			}
		}
		// The widget also sends the conversation so far, with the new message as its last item.
		if ( isset( $fields['ai_history'] ) && is_string( $fields['ai_history'] ) ) {
			$history = self::clip_history( wp_unslash( $fields['ai_history'] ), $max );
			if ( null !== $history ) {
				$fields['ai_history'] = wp_slash( $history );
			}
		}
	}

	/**
	 * The widget's conversation history (JSON list of { role, content }) with each visitor message cut
	 * to the limit. Null when it is not such a list (left as it is).
	 *
	 * @param string $json History JSON.
	 * @param int    $max  Limit.
	 * @return string|null
	 */
	public static function clip_history( $json, $max ) {
		$items = json_decode( (string) $json, true );
		if ( ! is_array( $items ) ) {
			return null;
		}
		foreach ( $items as $i => $item ) {
			if ( is_array( $item ) && isset( $item['content'] ) && is_string( $item['content'] ) && ( ! isset( $item['role'] ) || 'user' === $item['role'] ) ) {
				$items[ $i ]['content'] = self::clip( $item['content'], $max );
			}
		}
		return (string) wp_json_encode( $items );
	}
}
