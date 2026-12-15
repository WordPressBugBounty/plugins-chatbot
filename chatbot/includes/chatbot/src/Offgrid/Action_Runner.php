<?php
/**
 * Off-grid round 2: AI Actions without AI (owner, 13 December 2026).
 *
 * While Off-grid mode is on, an Action runs as a guided form: the chatbot asks each field in turn,
 * checks the answer and then runs the Action's own steps (save entry, email, webhook, marketing
 * list, Pro's steps) through Actions::run(), as it does with AI.
 * - Actions with fields (Pro's product finder, EDD tools, modules' Actions) use their fields.
 * - AI Actions forms are written as numbered instructions for the AI. Each numbered line becomes a
 *   question when it reads as one ("1. What is your name?") or as "Ask for their …" ("What is your
 *   …?"). A form with any other line still needs AI and keeps "Needs AI".
 * It starts when the visitor's message is the Action's name (its start menu button sends it) or
 * names it. "cancel" or "stop" ends it. The run is kept for 30 minutes, keyed by the chat session
 * or, in the classic widget's site search request (no session), by a cookie.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

use QuantumCloud\Chatbot\Actions\Actions;
use QuantumCloud\Chatbot\Actions\Fields;
use QuantumCloud\Chatbot\Conversation\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Guided Actions.
 */
final class Action_Runner {

	/**
	 * Transient prefix for a run.
	 */
	const PREFIX = 'qcld_wpbot_offgrid_run_';

	/**
	 * Cookie that keys a run without a chat session.
	 */
	const COOKIE = 'wpbot_offgrid_run';

	/**
	 * How long a run waits for the next answer (seconds).
	 */
	const TTL = 1800;

	/**
	 * Words that end a run.
	 */
	const CANCEL = array( 'cancel', 'stop', 'quit', 'exit', 'never mind', 'nevermind' );

	/**
	 * A run's key: the chat session, else the cookie ('' when neither).
	 *
	 * @param Message $message Message.
	 * @return string
	 */
	public static function key( Message $message ) {
		if ( '' !== (string) $message->session_id ) {
			return 's' . md5( (string) $message->session_id );
		}
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return 32 === strlen( $cookie ) ? 'c' . $cookie : '';
	}

	/**
	 * Whether a guided Action waits for this visitor's answer (by chat session or cookie). The chat's
	 * typed-email lead capture then leaves the message to the Action.
	 *
	 * @param string $session Chat session id ('' for none).
	 * @return bool
	 */
	public static function pending( $session = '' ) {
		$keys = array();
		if ( '' !== (string) $session ) {
			$keys[] = 's' . md5( (string) $session );
		}
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( 32 === strlen( $cookie ) ) {
			$keys[] = 'c' . $cookie;
		}
		foreach ( $keys as $key ) {
			if ( is_array( get_transient( self::PREFIX . $key ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A key for a new run (sets the cookie when there is no chat session).
	 *
	 * @param Message $message Message.
	 * @return string
	 */
	private static function new_key( Message $message ) {
		$key = self::key( $message );
		if ( '' !== $key ) {
			return $key;
		}
		$cookie = bin2hex( random_bytes( 16 ) );
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$cookie,
				array(
					'expires'  => time() + self::TTL,
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		$_COOKIE[ self::COOKIE ] = $cookie;
		return 'c' . $cookie;
	}

	/**
	 * The fields an Action asks without AI, or null when it needs AI.
	 *
	 * @param array $action Action.
	 * @return array[]|null Normalized fields.
	 */
	public static function fields( array $action ) {
		$fields = array();
		foreach ( isset( $action['fields'] ) ? (array) $action['fields'] : array() as $field ) {
			if ( is_array( $field ) && ! empty( $field['name'] ) ) {
				$fields[] = Fields::normalize( $field );
			}
		}
		if ( $fields ) {
			return $fields;
		}
		if ( empty( $action['form'] ) || ! is_array( $action['form'] ) ) {
			return ! empty( $action['no_input'] ) ? array() : null;
		}
		$questions = self::questions( isset( $action['form']['prompt'] ) ? (string) $action['form']['prompt'] : '' );
		if ( ! $questions ) {
			return null;
		}
		foreach ( $questions as $i => $question ) {
			$fields[] = Fields::normalize(
				array(
					'name'     => 'q' . ( $i + 1 ) . '_' . substr( sanitize_key( str_replace( ' ', '_', strtolower( $question ) ) ), 0, 40 ),
					'label'    => $question,
					'required' => true,
				)
			);
		}
		return $fields;
	}

	/**
	 * Questions from an AI Actions form's numbered instructions ([] when a line is not a question).
	 *
	 * @param string $prompt Instructions.
	 * @return string[]
	 */
	public static function questions( $prompt ) {
		if ( ! preg_match_all( '/^\s*(?:step\s*\d+\s*[:.)\-]|\d{1,2}\s*[.)])\s*(.+)$/im', (string) $prompt, $lines ) ) {
			return array();
		}
		$out = array();
		foreach ( $lines[1] as $line ) {
			$line = trim( wp_strip_all_tags( (string) $line ) );
			if ( preg_match( '/^(.{3,200}\?)/u', $line, $match ) ) {
				$out[] = $match[1];
				continue;
			}
			if ( preg_match( '/^ask\s+(?:(?:the\s+)?(?:user|visitor|customer|client|them)\s+)?(?:for|about)\s+(?:their\s+|your\s+|the\s+|a\s+|an\s+)?(.{2,80}?)[.!]?$/iu', $line, $match ) ) {
				/* translators: %s: what the form asks for, e.g. "email address". */
				$out[] = sprintf( __( 'What is your %s?', 'chatbot' ), trim( $match[1] ) );
				continue;
			}
			return array();
		}
		return $out;
	}

	/**
	 * Actions that can run without AI for this message.
	 *
	 * @param Message $message Message.
	 * @return array[] id => action (with 'offgrid_fields').
	 */
	public static function runnable( Message $message ) {
		$out = array();
		foreach ( Actions::available( $message ) as $id => $action ) {
			$fields = self::fields( $action );
			if ( null !== $fields ) {
				$action['offgrid_fields'] = $fields;
				$out[ $id ]               = $action;
			}
		}
		return $out;
	}

	/**
	 * Whether an Action needs AI (an AI Actions form whose instructions are not questions).
	 *
	 * @param array $action Action.
	 * @return bool
	 */
	public static function needs_ai( array $action ) {
		return null === self::fields( $action );
	}

	/**
	 * Handle a message: start, continue or cancel a guided Action. Null when no Action is involved.
	 *
	 * @param Message $message Message.
	 * @return array|null { html, text, done (bool) }
	 */
	public static function handle( Message $message ) {
		$text = trim( (string) $message->text );
		if ( '' === $text || ! Mode::is_on() ) {
			return null;
		}
		$key   = self::key( $message );
		$state = '' !== $key ? get_transient( self::PREFIX . $key ) : false;
		if ( is_array( $state ) ) {
			return self::next( $message, $key, $state );
		}
		$action = self::find( $text, $message );
		if ( null === $action ) {
			return null;
		}
		$key   = self::new_key( $message );
		$state = array(
			'action'  => (string) $action['id'],
			'data'    => array(),
			'answers' => array(),
		);
		return self::ask_next( $message, $key, $state, $action );
	}

	/**
	 * The Action a message starts: its name, or a message that holds every word of the name.
	 *
	 * @param string  $text    Visitor text.
	 * @param Message $message Message.
	 * @return array|null
	 */
	public static function find( $text, Message $message ) {
		$folded = trim( implode( ' ', Matcher::words( $text ) ) );
		foreach ( self::runnable( $message ) as $action ) {
			$name = trim( implode( ' ', Matcher::words( (string) $action['name'] ) ) );
			if ( '' === $name ) {
				continue;
			}
			if ( $folded === $name ) {
				return $action;
			}
			$words = Matcher::words( $name );
			$index = Matcher::index( $text );
			$met   = 0;
			foreach ( $words as $word ) {
				if ( Matcher::meets( array( $word => 1.0 ), $index ) > 0 ) {
					++$met;
				}
			}
			if ( count( $words ) >= 2 && count( $words ) === $met ) {
				return $action;
			}
		}
		return null;
	}

	/**
	 * Continue a run with the visitor's answer.
	 *
	 * @param Message $message Message.
	 * @param string  $key     Run key.
	 * @param array   $state   Run state.
	 * @return array
	 */
	private static function next( Message $message, $key, array $state ) {
		$text    = trim( (string) $message->text );
		$actions = self::runnable( $message );
		$action  = isset( $actions[ $state['action'] ] ) ? $actions[ $state['action'] ] : null;
		if ( null === $action || in_array( Matcher::fold( trim( $text, " .!\t" ) ), self::CANCEL, true ) ) {
			delete_transient( self::PREFIX . $key );
			return self::reply( esc_html__( 'Okay, stopped. Ask me anything else.', 'chatbot' ), true );
		}
		$field = isset( $state['field'] ) ? self::field( $action, (string) $state['field'] ) : null;
		if ( null !== $field ) {
			$value = self::value( $field, $text );
			if ( '' === $value ) {
				return self::ask( $field, self::hint( $field ) );
			}
			$state['data'][ $field['name'] ] = $value;
			$state['answers'][]              = $text;
		}
		return self::ask_next( $message, $key, $state, $action );
	}

	/**
	 * Ask the next field, or run the Action when every field is answered.
	 *
	 * @param Message $message Message.
	 * @param string  $key     Run key.
	 * @param array   $state   Run state.
	 * @param array   $action  Action.
	 * @return array
	 */
	private static function ask_next( Message $message, $key, array $state, array $action ) {
		$next = Fields::next( array( 'fields' => $action['offgrid_fields'] ), $state['data'] );
		if ( null !== $next ) {
			$state['field'] = (string) $next['name'];
			set_transient( self::PREFIX . $key, $state, self::TTL );
			return self::ask( $next );
		}
		delete_transient( self::PREFIX . $key );
		return self::run( $message, $state, $action );
	}

	/**
	 * Run the Action's steps with the answers.
	 *
	 * @param Message $message Message.
	 * @param array   $state   Run state.
	 * @param array   $action  Action.
	 * @return array
	 */
	private static function run( Message $message, array $state, array $action ) {
		// Actions::run() counts the visitor's messages since the Action's name: give it the run.
		$run          = clone $message;
		$run->history = array(
			array(
				'role'    => 'user',
				'content' => (string) $action['name'],
			),
		);
		foreach ( $state['answers'] as $answer ) {
			$run->history[] = array(
				'role'    => 'user',
				'content' => (string) $answer,
			);
		}
		$outcome = Actions::run( (string) $action['tool'], $state['data'], $run );
		if ( empty( $outcome['ok'] ) ) {
			return self::reply( esc_html__( 'Sorry, that did not go through. Please contact us directly.', 'chatbot' ) . Answers::contact_html(), true );
		}
		$html = '<p>' . esc_html__( 'Thank you! We got your details.', 'chatbot' ) . '</p>';
		if ( ! empty( $outcome['cards'] ) && is_array( $outcome['cards'] ) ) {
			$html = '<p>' . esc_html__( 'Here is what fits your answers:', 'chatbot' ) . '</p>' . \QuantumCloud\Chatbot\Legacy\Ai_Bridge::cards_html( $outcome['cards'] );
		}
		Stats::record( 'answered' );
		return self::reply( $html, true );
	}

	/**
	 * A field's question, with its choices as buttons.
	 *
	 * @param array  $field Field.
	 * @param string $hint  Text before the question (a wrong answer).
	 * @return array
	 */
	private static function ask( array $field, $hint = '' ) {
		$html    = ( '' !== $hint ? '<p>' . esc_html( $hint ) . '</p>' : '' ) . '<p>' . esc_html( (string) $field['label'] ) . '</p>';
		$choices = Fields::choices( $field );
		if ( $choices ) {
			$html .= Answers::suggestions_html( wp_list_pluck( $choices, 'label' ) );
		}
		return self::reply( $html, false, (string) $field['label'] );
	}

	/**
	 * A field by name.
	 *
	 * @param array  $action Action.
	 * @param string $name   Field name.
	 * @return array|null
	 */
	private static function field( array $action, $name ) {
		foreach ( $action['offgrid_fields'] as $field ) {
			if ( $field['name'] === $name ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * The answer for a field ('' when it does not fit): emails and phone numbers are checked.
	 *
	 * @param array  $field Field.
	 * @param string $text  Visitor text.
	 * @return string
	 */
	public static function value( array $field, $text ) {
		$value = (string) Fields::value( $field, $text );
		if ( '' === $value ) {
			return '';
		}
		$kind = self::kind( $field );
		if ( 'email' === $kind ) {
			return is_email( $value ) ? sanitize_email( $value ) : '';
		}
		if ( 'phone' === $kind ) {
			return strlen( (string) preg_replace( '/\D+/', '', $value ) ) >= 6 ? $value : '';
		}
		return $value;
	}

	/**
	 * What a wrong answer gets.
	 *
	 * @param array $field Field.
	 * @return string
	 */
	private static function hint( array $field ) {
		switch ( self::kind( $field ) ) {
			case 'email':
				return __( 'That does not look like an email address.', 'chatbot' );
			case 'phone':
				return __( 'That does not look like a phone number.', 'chatbot' );
			default:
				return Fields::choices( $field ) ? __( 'Please pick one of the answers.', 'chatbot' ) : __( 'Sorry, I did not get that.', 'chatbot' );
		}
	}

	/**
	 * The kind of answer a field wants: email, phone or '' (from its name and label).
	 *
	 * @param array $field Field.
	 * @return string
	 */
	private static function kind( array $field ) {
		$words = ' ' . implode( ' ', Matcher::words( $field['name'] . ' ' . $field['label'] ) ) . ' ';
		if ( preg_match( '/ (e ?mail|email address) /', $words ) ) {
			return 'email';
		}
		if ( preg_match( '/ (phone|mobile|telephone|whatsapp) /', $words ) ) {
			return 'phone';
		}
		return '';
	}

	/**
	 * A reply.
	 *
	 * @param string $html  HTML.
	 * @param bool   $done  Whether the run ended.
	 * @param string $text  Plain text.
	 * @return array
	 */
	private static function reply( $html, $done, $text = '' ) {
		return array(
			'html' => $html,
			'text' => '' !== $text ? $text : wp_strip_all_tags( $html ),
			'done' => (bool) $done,
		);
	}
}
