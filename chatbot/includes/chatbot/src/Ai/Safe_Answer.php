<?php
/**
 * Safe-answer mode (chatbot features CB1b; replaces the Context Aware Start Menu).
 *
 * The single AI call says whether it was sure: when a question is not covered, the AI ends its
 * reply with a marker the visitor never sees. The engine then marks the reply not grounded, adds
 * the handoff buttons the owner chose (start-menu items such as "Send us email" or "Leave your
 * number"), and logs the question as a knowledge gap (Questions Not Answered).
 *
 * Settings (Common AI Settings, next to Answer scope):
 * - qcld_wpbot_handoff_items: start-menu item labels shown when the bot is not sure.
 * - qcld_wpbot_handoff_max: most buttons (default 3).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

use QuantumCloud\Chatbot\Settings\Locale;
use QuantumCloud\Chatbot\Settings\String_Registry;
use QuantumCloud\Chatbot\Settings\String_Store;
use QuantumCloud\Chatbot\Settings\Strings;
use QuantumCloud\Chatbot\Text\Owner_Text;
use QuantumCloud\Chatbot\Text\Utf8;

defined( 'ABSPATH' ) || exit;

/**
 * Safe answers.
 */
final class Safe_Answer {

	/**
	 * Marker the AI adds when it is not sure (removed before the visitor sees the reply).
	 */
	const MARKER = '[[NOT_SURE]]';

	/**
	 * Option: start-menu item labels offered when the bot is not sure.
	 */
	const ITEMS_OPTION = 'qcld_wpbot_handoff_items';

	/**
	 * Option: most handoff buttons.
	 */
	const MAX_OPTION = 'qcld_wpbot_handoff_max';

	/**
	 * Option: the owner's own reply when the bot is not sure (safe HTML from the visual editor; values
	 * saved before 0.74.0 are Markdown and are converted when read, see Text\Owner_Text). A Language
	 * Center text, so each language can have its own. Empty: the AI says it in its words.
	 */
	const REPLY_OPTION = 'qcld_wpbot_not_sure_reply';

	/**
	 * Longest owner reply (characters).
	 */
	const REPLY_MAX = 2000;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/register_strings', array( self::class, 'register_string' ) );
	}

	/**
	 * The owner's reply is a Language Center text (group "AI answers"), so each language has its own.
	 *
	 * @return void
	 */
	public static function register_string() {
		String_Registry::register(
			self::REPLY_OPTION,
			array(
				'type'      => String_Registry::TEXT,
				'group'     => 'ai',
				'label'     => __( 'Reply when the bot isn\'t sure', 'chatbot' ),
				'default'   => '',
				'multiline' => true,
				// The Language Center edits it with the visual editor (support ticket 6515).
				'rich'      => true,
			)
		);
	}

	/**
	 * Rule added to the system prompt.
	 *
	 * @return string
	 */
	public static function rule() {
		if ( '' !== self::reply_text() ) {
			return 'If you cannot answer a question about the business from the information you were given (whenever you would say you do not have that information or are not sure), ' . self::when_not_covered() . ' Never write ' . self::MARKER . ' otherwise, and never after an answer, even a partial one.';
		}
		return 'If you cannot answer a question about the business from the information you were given (whenever you would say you do not have that information or are not sure), say so briefly and end your reply with ' . self::MARKER . ' on its own. Never write ' . self::MARKER . ' otherwise, and never after an answer, even a partial one.';
	}

	/**
	 * The rule while an AI Action (a form or quiz) is running: never the marker (website session
	 * review, 7 December 2026: the "Is WPBot right for me?" quiz's last answer, "yearly", got only
	 * the marker back, so the visitor saw no plan, just the handoff buttons, and "yearly" went to
	 * Questions Not Answered).
	 *
	 * @return string
	 */
	public static function action_rule() {
		return 'You are running an AI Action (a form or quiz) with this visitor. The rule about ' . self::MARKER . ' does not apply while it runs: never write ' . self::MARKER . '. When the visitor\'s reply answers your last question, take it as their answer, then ask the next question, or, when everything is collected, give the result exactly as the action\'s instructions say. When the visitor asks something of their own instead, answer that fully first.';
	}

	/**
	 * What the AI does when the information does not cover a question (used by every rule that
	 * says so: the knowledge, the answer scope and rule()). With the owner's own reply set, the AI
	 * writes only the marker and the site shows the owner's text (support, 30 November 2026: a
	 * system prompt saying "never say you are unsure" lost to the built-in rules after it).
	 *
	 * @return string Lower-case clause, ending with a full stop.
	 */
	public static function when_not_covered() {
		if ( '' !== self::reply_text() ) {
			return 'reply with only ' . self::MARKER . ' and nothing else: the website then shows the business\'s own message. This replaces any other instruction about saying you are not sure or suggesting contact details.';
		}
		return 'say so briefly and end your reply with ' . self::MARKER . ' (only when your reply gives no answer).';
	}

	/**
	 * The owner's reply for "not sure" answers in this request's language ('' when none is set).
	 *
	 * @param string $locale Locale ('' for this request's).
	 * @return string
	 */
	public static function reply_text( $locale = '' ) {
		$text = Strings::text( self::REPLY_OPTION, (string) $locale );
		/**
		 * The owner's own reply when the bot is not sure ('' lets the AI say it in its own words).
		 *
		 * @param string $text   Reply.
		 * @param string $locale Locale asked for ('' for this request's).
		 */
		return trim( (string) apply_filters( 'qcld_wpbot_chat/not_sure_reply', trim( $text ), $locale ) );
	}

	/**
	 * The reply's text in the site's default language, for the settings screens.
	 *
	 * @return string
	 */
	public static function saved_reply() {
		$value = String_Store::get( self::REPLY_OPTION, Locale::site_default() );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * The owner's reply as safe HTML ('' when none is set).
	 *
	 * @param string $locale Locale ('' for this request's).
	 * @return string
	 */
	public static function reply_html( $locale = '' ) {
		return Owner_Text::html( self::reply_text( $locale ) );
	}

	/**
	 * Save the reply for the site's default language (the Language Center keeps the others).
	 *
	 * @param string $text Raw text from the settings form.
	 * @return void
	 */
	public static function save_reply( $text ) {
		$html = Owner_Text::clean( (string) $text );
		if ( Utf8::length( Owner_Text::text( $html ) ) > self::REPLY_MAX ) {
			// Too long: keep the first REPLY_MAX characters of its text, formatting included.
			$html = Owner_Text::clean( Utf8::cut( Owner_Text::markdown( $html ), self::REPLY_MAX ) );
		}
		String_Store::set( self::REPLY_OPTION, Locale::site_default(), $html );
	}

	/**
	 * The text the visitor gets for a "not sure" answer when the owner set a reply.
	 *
	 * Not streamed (or nothing reached the visitor yet): the owner's reply replaces the AI's words.
	 * Already streamed: the AI's words can't be taken back, so the owner's reply follows them.
	 *
	 * @param string $ai_text  The AI's reply (marker removed).
	 * @param string $own      The owner's reply.
	 * @param bool   $streamed Some of the AI's text already reached the visitor.
	 * @return string
	 */
	public static function with_reply( $ai_text, $own, $streamed ) {
		$ai_text = trim( (string) $ai_text );
		return $streamed && '' !== $ai_text ? $ai_text . "\n\n" . $own : $own;
	}

	/**
	 * Remove the marker; report whether it was there.
	 *
	 * @param string $text Reply text.
	 * @return array { text, not_sure }
	 */
	public static function strip( $text ) {
		$text     = (string) $text;
		$not_sure = false !== strpos( $text, self::MARKER );
		return array(
			'text'     => $not_sure ? trim( str_replace( self::MARKER, '', $text ) ) : $text,
			'not_sure' => $not_sure,
		);
	}

	/**
	 * Whether a reply that carried the marker really gave no answer (website session review,
	 * 10 December 2026: "Yes. WPBot can use Google Docs in its knowledge base, ..." came with the
	 * marker as a hedge, so the handoff buttons showed under the answer and the question went to
	 * Questions Not Answered). Not an answer: nothing left once the marker is removed, or words that
	 * say the AI does not know. The phrases are English: in another language the marker stays the
	 * judge for short replies, and only a long reply counts as an answer.
	 *
	 * @param string $text     Reply text (marker already removed).
	 * @param string $language Request language ('' = the site's).
	 * @return bool
	 */
	public static function non_answer( $text, $language = '' ) {
		$text   = trim( str_replace( array( "\u{2019}", "\u{2018}" ), "'", wp_strip_all_tags( (string) $text ) ) );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		$none   = true;
		if ( '' !== $text && ! self::has_unsure_phrase( $text ) ) {
			$language = '' !== (string) $language ? (string) $language : ( function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US' );
			$none     = 0 === stripos( $language, 'en' ) ? $length < 40 : $length < 160;
		}
		/**
		 * Whether a reply that carried the "not sure" marker gave no answer (handoff buttons and a
		 * knowledge gap) rather than an answer with a hedge.
		 *
		 * @param bool   $none     Default from the rules above.
		 * @param string $text     Reply text without the marker.
		 * @param string $language Request language.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/marker_non_answer', $none, $text, (string) $language );
	}

	/**
	 * Whether the text contains one of the unsure phrases.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function has_unsure_phrase( $text ) {
		foreach ( self::unsure_phrases() as $phrase ) {
			if ( @preg_match( $phrase, (string) $text ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A filtered pattern may be invalid.
				return true;
			}
		}
		return false;
	}

	/**
	 * Phrases that mean the AI could not answer (English). A fallback for models that write
	 * "I don't have information on that" instead of the marker (QA 9.1: Train stayed empty).
	 *
	 * @return string[] Regular expressions.
	 */
	public static function unsure_phrases() {
		$phrases = array(
			'/\bI (?:do not|don\'t) have (?:that|any|specific|enough|the|more|further|detailed|this)?\s*(?:specific |detailed |exact |current )?(?:information|info|details)\b/i',
			'/\bI(?:\'m| am) not sure\b/i',
			'/\bI (?:could not|couldn\'t|cannot|can\'t|was unable to|wasn\'t able to) find\b/i',
			'/\bI(?:\'m| am) (?:sorry, )?(?:unable|not able) to (?:find|answer|provide)\b/i',
			'/\bI (?:do not|don\'t) know\b/i',
			'/\b(?:there is|there\'s) no (?:information|mention|details?) (?:about|on|of|regarding)\b/i',
			'/\b(?:does not|doesn\'t|do not|don\'t) (?:include|contain|mention|cover|provide) (?:any )?(?:information|details)\b/i',
			// Support ticket 6515 (3 December 2026): "I'm unsure about ..." got past the net.
			'/\bI(?:\'m| am) (?:a (?:little|bit) )?(?:unsure|uncertain|not certain)\b/i',
			'/\bI (?:cannot|can\'t|can not|am unable to|\'m unable to) (?:confirm|verify|say for (?:sure|certain))\b/i',
			'/\bI(?:\'m| am) afraid I (?:do not|don\'t)\b/i',
		);
		/**
		 * Phrases (regular expressions) that mark an AI reply as "not sure" when the model left
		 * out the marker. Return an empty list to turn the fallback off.
		 *
		 * @param string[] $phrases Regular expressions.
		 */
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'qcld_wpbot_chat/not_sure_phrases', $phrases ) ), 'strlen' ) );
	}

	/**
	 * Whether a reply without the marker still says the AI could not answer. Conservative: only
	 * short replies (the model said it does not know, rather than answering at length with one
	 * caveat) and only the phrases above.
	 *
	 * @param string $text Reply text (marker already removed).
	 * @return bool
	 */
	public static function sounds_unsure( $text ) {
		$text   = trim( str_replace( array( "\u{2019}", "\u{2018}" ), "'", wp_strip_all_tags( (string) $text ) ) );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		$unsure = false;
		if ( '' !== $text && $length <= 400 ) {
			// Up to 200 characters the reply is about not knowing. Longer, the words must open the
			// reply: an answer that ends with one caveat is an answer (website session, 10 December 2026).
			$scope  = $length <= 200 ? $text : ( preg_match( '/^.*?[.!?](?:\s|$)/su', $text, $first ) ? $first[0] : $text );
			$unsure = self::has_unsure_phrase( $scope );
		}
		/**
		 * Whether an AI reply without the marker counts as "not sure" (handoff buttons, knowledge gap).
		 *
		 * @param bool   $unsure Default from the phrases.
		 * @param string $text   Reply text.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/reply_not_sure', $unsure, $text );
	}

	/**
	 * Wrap a stream callback so the marker never reaches the visitor. Returns the wrapped callback
	 * and a flush function to call after the stream.
	 *
	 * @param callable $on_text Callback.
	 * @return callable[] { 0: callable, 1: callable }
	 */
	public static function stream_guard( $on_text ) {
		$hold  = '';
		$send  = static function ( $piece ) use ( $on_text, &$hold ) {
			$hold .= (string) $piece;
			$hold  = str_replace( self::MARKER, '', $hold );
			// Keep back the longest tail that could still become the marker.
			$length = strlen( $hold );
			$cut    = $length;
			for ( $i = max( 0, $length - strlen( self::MARKER ) + 1 ); $i < $length; $i++ ) {
				if ( 0 === strpos( self::MARKER, substr( $hold, $i ) ) ) {
					$cut = $i;
					break;
				}
			}
			$out  = substr( $hold, 0, $cut );
			$hold = substr( $hold, $cut );
			if ( '' !== $out ) {
				call_user_func( $on_text, $out );
			}
		};
		$flush = static function () use ( $on_text, &$hold ) {
			$rest = str_replace( self::MARKER, '', $hold );
			$hold = '';
			if ( '' !== trim( $rest ) ) {
				call_user_func( $on_text, $rest );
			}
		};
		return array( $send, $flush );
	}

	/**
	 * Start-menu items (label => HTML) from the host's start menu option.
	 *
	 * @return array<string,string>
	 */
	public static function menu_items() {
		$menu  = maybe_unserialize( get_option( 'qc_wpbot_menu_order', '' ) );
		$menu  = is_array( $menu ) ? implode( '', array_map( 'strval', $menu ) ) : (string) $menu;
		$items = array();
		if ( preg_match_all( '#<span\b[^>]*>(.*?)</span>#is', $menu, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$label = trim( wp_strip_all_tags( $match[1] ) );
				if ( '' !== $label && ! isset( $items[ $label ] ) ) {
					$items[ $label ] = $match[0];
				}
			}
		}
		return $items;
	}

	/**
	 * The handoff buttons for a not-sure reply: { label, html } of the chosen start-menu items.
	 *
	 * @return array[]
	 */
	public static function handoff() {
		$chosen = get_option( self::ITEMS_OPTION, null );
		$items  = self::menu_items();
		// Saved choices that all left the start menu (renamed items): use the defaults again.
		if ( is_array( $chosen ) && array() !== $chosen && array() === array_intersect( array_map( 'strval', $chosen ), array_keys( $items ) ) ) {
			$chosen = null;
		}
		if ( null === $chosen ) {
			// Default: the support items a fresh site has (email, phone, feedback), when present.
			$chosen = array_values(
				array_filter(
					array_keys( $items ),
					static function ( $label ) {
						return (bool) preg_match( '/mail|number|phone|call|feedback|contact/i', $label );
					}
				)
			);
		}
		$max     = max( 1, min( 6, (int) get_option( self::MAX_OPTION, 3 ) ) );
		$buttons = array();
		foreach ( (array) $chosen as $label ) {
			if ( isset( $items[ $label ] ) && count( $buttons ) < $max ) {
				$buttons[] = array(
					'label' => (string) $label,
					'html'  => $items[ $label ],
				);
			}
		}
		/**
		 * Handoff buttons shown when the bot is not sure (CB4 adds Slack, Discord, Telegram chat).
		 *
		 * @param array[] $buttons { label, html }.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/handoff_buttons', $buttons );
	}
}
