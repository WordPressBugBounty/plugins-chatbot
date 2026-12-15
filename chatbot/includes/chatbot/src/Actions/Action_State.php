<?php
/**
 * Whether an AI Action is still running or has finished (wpbot.pro website session, 14 December
 * 2026: after the "Is WPBot right for me?" quiz was sent, "Can you show me the Master plan in your
 * shop?" got the quiz's first question again and no product cards).
 *
 * The widget says which Action the visitor is answering (active_ai_action), but a page can send it
 * after the Action has ended: an old cached page, or a widget that keeps the name while it clears
 * the conversation. The server decides from what it knows itself:
 * - the conversation: the Action's "sent" note after the visitor last started it (its name);
 * - the session: an Action whose entry was saved in this chat session is marked finished, until the
 *   visitor starts it again (the start menu sends its name). The widget clears the conversation once
 *   an Action ends, so the mark is what is left then.
 * A finished Action is not running: the chat is a normal chat again (every tool, none of the
 * Action's questions), and the AI is told the Action is over.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Actions;

use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Settings\Ui_Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Running and finished AI Actions.
 */
final class Action_State {

	/**
	 * Transient prefix: the Actions finished in a chat session (lower-case name => time).
	 */
	const DONE = 'qcld_wpbot_chat_action_done_';

	/**
	 * How long a session remembers a finished Action.
	 */
	const TTL = DAY_IN_SECONDS;

	/**
	 * The "sent" note in English (Ui_Texts form_sent), also matched when the site shows another text.
	 */
	const SENT_EN = 'Thanks, your details for "%s" were sent.';

	/**
	 * The Action the visitor is answering now: the widget's active_ai_action, or '' when that Action
	 * has finished and the visitor has not started it again. A message that names the Action starts
	 * it again (the start menu sends its name), which also clears the session's mark.
	 *
	 * @param Message $message Message (extra ai_action, legacy_session; history, text).
	 * @return string
	 */
	public static function running( Message $message ) {
		$active = trim( $message->extra( 'ai_action' ) );
		if ( '' === $active ) {
			return '';
		}
		$state = self::state( $message, $active );
		if ( 'started' === $state ) {
			self::forget( $message, $active );
			return $active;
		}
		return 'finished' === $state ? '' : $active;
	}

	/**
	 * The Actions finished in this chat that the visitor has not started again.
	 *
	 * @param Message       $message Message.
	 * @param string[]|null $names   Actions to check (null: every Action that saves an entry).
	 * @return string[]
	 */
	public static function finished( Message $message, $names = null ) {
		$names = null === $names ? self::names() : (array) $names;
		$done  = array();
		foreach ( $names as $name ) {
			$name  = trim( (string) $name );
			$state = '' !== $name ? self::state( $message, $name ) : '';
			if ( 'started' === $state ) {
				self::forget( $message, $name );
			} elseif ( 'finished' === $state ) {
				$done[] = $name;
			}
		}
		return array_values( array_unique( $done ) );
	}

	/**
	 * Where an Action stands for this message: 'started' (the message names it), 'finished' (its
	 * "sent" note came after the visitor last started it, or the session marked it finished and the
	 * conversation does not show it started again), 'running' (the conversation shows it started and
	 * not finished), or '' (nothing known).
	 *
	 * @param Message $message Message.
	 * @param string  $name    The Action's name.
	 * @return string
	 */
	public static function state( Message $message, $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return '';
		}
		if ( self::mentions( $message->text, $name ) ) {
			return 'started';
		}
		$history = (array) $message->history;
		$last    = end( $history );
		if ( is_array( $last ) && isset( $last['role'], $last['content'] ) && 'user' === $last['role'] && trim( (string) $last['content'] ) === trim( (string) $message->text ) ) {
			// The widget adds the visitor's message as the last history item.
			array_pop( $history );
		}
		$start   = -1;
		$sent    = -1;
		$generic = -1;
		foreach ( array_values( $history ) as $i => $item ) {
			if ( ! is_array( $item ) || ! isset( $item['role'], $item['content'] ) ) {
				continue;
			}
			if ( 'user' === $item['role'] && self::mentions( (string) $item['content'], $name ) ) {
				$start = $i;
			} elseif ( 'assistant' === $item['role'] ) {
				$note = self::sent_note( (string) $item['content'], $name );
				if ( 2 === $note ) {
					$sent = $i;
				} elseif ( 1 === $note ) {
					$generic = $i;
				}
			}
		}
		if ( $sent > $start || ( $start >= 0 && $generic > $start ) ) {
			return 'finished';
		}
		if ( $start >= 0 ) {
			return 'running';
		}
		$key  = self::key( $message );
		$done = '' !== $key ? get_transient( $key ) : false;
		return is_array( $done ) && isset( $done[ self::norm( $name ) ] ) ? 'finished' : '';
	}

	/**
	 * Mark an Action finished in this chat session (its entry was saved).
	 *
	 * @param Message $message Message.
	 * @param string  $name    The Action's name.
	 * @return void
	 */
	public static function finish( Message $message, $name ) {
		$key  = self::key( $message );
		$name = self::norm( $name );
		if ( '' === $key || '' === $name ) {
			return;
		}
		$done          = get_transient( $key );
		$done          = is_array( $done ) ? $done : array();
		$done[ $name ] = time();
		set_transient( $key, array_slice( $done, -20, null, true ), self::TTL );
	}

	/**
	 * The visitor started the Action again: the session forgets that it finished.
	 *
	 * @param Message $message Message.
	 * @param string  $name    The Action's name.
	 * @return void
	 */
	private static function forget( Message $message, $name ) {
		$key = self::key( $message );
		if ( '' === $key ) {
			return;
		}
		$done = get_transient( $key );
		$name = self::norm( $name );
		if ( ! is_array( $done ) || ! isset( $done[ $name ] ) ) {
			return;
		}
		unset( $done[ $name ] );
		if ( $done ) {
			set_transient( $key, $done, self::TTL );
		} else {
			delete_transient( $key );
		}
	}

	/**
	 * Whether a visitor's message names the Action, as the widget decides it (qcldMatchAiFormTitle):
	 * the whole name in it, or the message is the start of the name and at least 60% of it.
	 *
	 * @param string $text The visitor's message.
	 * @param string $name The Action's name.
	 * @return bool
	 */
	public static function mentions( $text, $name ) {
		$text = self::norm( $text );
		$name = self::norm( $name );
		if ( '' === $text || '' === $name ) {
			return false;
		}
		if ( $text === $name || ( strlen( $name ) >= 4 && false !== strpos( $text, $name ) ) ) {
			return true;
		}
		return strlen( $text ) >= 4 && strlen( $text ) * 10 >= strlen( $name ) * 6 && 0 === strpos( $name, $text );
	}

	/**
	 * Whether a bot message is the "sent" note of an Action (the chat window's card under the answer,
	 * as text in the conversation): 2 for this Action's note, 1 for a note that names no Action (the
	 * owner's text without %s), 0 for none. The Action's data block of models without tool calling
	 * counts as its note too.
	 *
	 * @param string $content The bot's message.
	 * @param string $name    The Action's name.
	 * @return int
	 */
	public static function sent_note( $content, $name ) {
		$content = self::norm( $content );
		$raw     = trim( (string) $name );
		$name    = self::norm( $raw );
		if ( '' === $content || '' === $name ) {
			return 0;
		}
		if ( false !== strpos( $content, 'ai_form_data' ) && false !== strpos( $content, $name ) ) {
			return 2;
		}
		$generic = 0;
		foreach ( array_unique( array( Ui_Texts::get( 'form_sent' ), self::SENT_EN ) ) as $template ) {
			$template = (string) $template;
			if ( false === strpos( $template, '%s' ) ) {
				$plain = self::norm( $template );
				if ( '' !== $plain && false !== strpos( $content, $plain ) ) {
					$generic = 1;
				}
				continue;
			}
			$note = self::norm( str_replace( '%s', $raw, $template ) );
			if ( '' !== $note && false !== strpos( $content, $note ) ) {
				return 2;
			}
		}
		return $generic;
	}

	/**
	 * System text for the AI about Actions that are over ('' when none are).
	 *
	 * @param string[] $names    Finished Actions.
	 * @param bool     $products Whether the AI can search the products (the product_search tool).
	 * @return string
	 */
	public static function note( array $names, $products = false ) {
		$names = array_values( array_filter( array_map( 'trim', array_map( 'strval', $names ) ), 'strlen' ) );
		if ( ! $names ) {
			return '';
		}
		$quoted = '"' . implode( '", "', array_map( 'sanitize_text_field', $names ) ) . '"';
		return 'The user already finished ' . $quoted . ' in this chat and their answers were sent: ' . ( count( $names ) > 1 ? 'those actions are' : 'that action is' ) . ' over. Do not ask ' . ( count( $names ) > 1 ? 'their' : 'its' ) . ' questions again and do not start ' . ( count( $names ) > 1 ? 'them' : 'it' ) . ' again unless the user asks for it by name. Answer the user\'s messages as in any chat, with your tools as usual' . ( $products ? ' (call product_search when they want to see, find or buy products)' : '' ) . '.';
	}

	/**
	 * Every Action that saves an entry (AI Actions forms, and hosts' Actions with a save_entry step).
	 *
	 * @param array[]|null $actions Actions to look at (null: Actions::all()).
	 * @return string[]
	 */
	public static function names( $actions = null ) {
		$names = array();
		foreach ( is_array( $actions ) ? $actions : Actions::all() as $action ) {
			if ( ! is_array( $action ) || empty( $action['name'] ) ) {
				continue;
			}
			$saves = ! empty( $action['form'] );
			foreach ( isset( $action['steps'] ) ? (array) $action['steps'] : array() as $step ) {
				if ( is_array( $step ) && isset( $step['type'] ) && 'save_entry' === $step['type'] ) {
					$saves = true;
				}
			}
			if ( $saves ) {
				$names[] = (string) $action['name'];
			}
		}
		return $names;
	}

	/**
	 * The session's transient key ('' without a session): the widget's session (legacy_session) or
	 * the message's, per channel.
	 *
	 * @param Message $message Message.
	 * @return string
	 */
	private static function key( Message $message ) {
		$session = $message->extra( 'legacy_session' );
		$session = '' !== $session ? $session : (string) $message->session_id;
		if ( '' === $session ) {
			return '';
		}
		return self::DONE . md5( $message->channel . '|' . $session );
	}

	/**
	 * Text for comparing: no tags or entities, lower case, no quotes, single spaces, no closing
	 * punctuation.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function norm( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '"', "'", "\u{201C}", "\u{201D}", "\u{2018}", "\u{2019}", '`' ), '', $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) preg_replace( '/[\s.!?:;,\x{3002}\x{FF1F}\x{FF01}\x{061F}]+$/u', '', $text ) );
	}
}
