<?php
/**
 * A visitor asks for a person (owner's spec, 3 December 2026, from the WPBOT.PRO website session).
 *
 * One pattern finds the request, whether or not live chat is on and in every handoff mode. When
 * someone can take the chat (live chat on and an agent available), the live chat offer works as
 * before (Escalation). When nobody can, the bot says so at once and shows the buttons the owner
 * chose for "When the bot isn't sure, show these buttons" (else "Leave a message"); a message that
 * only asks for a person gets this instead of an AI or product search answer
 * (`wp_ajax(_nopriv)_qcld_wpbot_chat_person_request`), and a message that also asks a question
 * gets its answer with the buttons under it (Escalation::reply_extras()).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

use QuantumCloud\Chatbot\Settings\Options;
use QuantumCloud\Chatbot\Settings\Ui_Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Requests for a person.
 */
final class Person_Request {

	/**
	 * AJAX action of the chat scripts.
	 */
	const ACTION = 'qcld_wpbot_chat_person_request';

	/**
	 * Words around a request that are not a question of their own.
	 */
	const FILLER = array(
		'i',
		'id',
		"i'd",
		'im',
		"i'm",
		'want',
		'wanna',
		'need',
		'would',
		'like',
		'to',
		'please',
		'pls',
		'can',
		'could',
		'may',
		'let',
		'me',
		'connect',
		'get',
		'put',
		'through',
		'talk',
		'speak',
		'chat',
		'with',
		'a',
		'an',
		'the',
		'your',
		'some',
		'someone',
		'somebody',
		'person',
		'people',
		'human',
		'humans',
		'real',
		'live',
		'agent',
		'agents',
		'operator',
		'representative',
		'rep',
		'staff',
		'support',
		'team',
		'customer',
		'service',
		'now',
		'right',
		'just',
		'hi',
		'hello',
		'hey',
		'there',
		'thanks',
		'thank',
		'you',
		'is',
		'anyone',
		'anybody',
		'available',
		'actual',
		'not',
		'bot',
		'robot',
		'no',
		'yes',
		'ok',
		'okay',
		'instead',
		// German, French, Spanish, Dutch, Italian, Portuguese.
		'ich',
		'möchte',
		'moechte',
		'will',
		'würde',
		'gerne',
		'gern',
		'bitte',
		'mit',
		'einem',
		'einer',
		'jemandem',
		'echten',
		'realen',
		'menschen',
		'mitarbeiter',
		'mitarbeiterin',
		'berater',
		'beraterin',
		'sprechen',
		'reden',
		'chatten',
		'kann',
		'hallo',
		'je',
		'voudrais',
		'veux',
		'souhaite',
		'parler',
		'à',
		'avec',
		'un',
		'une',
		'le',
		'la',
		'vrai',
		'vraie',
		'humain',
		'personne',
		'conseiller',
		'conseillère',
		"quelqu'un",
		"s'il",
		'vous',
		'plaît',
		'plait',
		'bonjour',
		'quiero',
		'quisiera',
		'hablar',
		'con',
		'el',
		'humano',
		'persona',
		'agente',
		'asesor',
		'asesora',
		'representante',
		'alguien',
		'por',
		'favor',
		'hola',
		'ik',
		'wil',
		'graag',
		'spreken',
		'praten',
		'met',
		'een',
		'echte',
		'mens',
		'medewerker',
		'persoon',
		'iemand',
		'vorrei',
		'voglio',
		'parlare',
		'umano',
		'operatore',
		'operatrice',
		'qualcuno',
		'ciao',
		'quero',
		'gostaria',
		'de',
		'falar',
		'com',
		'um',
		'uma',
		'pessoa',
		'atendente',
		'alguém',
		'olá',
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script_data' ), 9999 );
	}

	/**
	 * The pattern for the hosts' chat script (handle qcld-wp-chatbot-plugin), so a filtered pattern
	 * applies in the browser too. The script keeps a copy of the default for when this is missing.
	 *
	 * @return void
	 */
	public static function script_data() {
		if ( wp_script_is( 'qcld-wp-chatbot-plugin', 'registered' ) ) {
			wp_add_inline_script( 'qcld-wp-chatbot-plugin', 'window.qcldWpbotPersonRequest = ' . wp_json_encode( self::js_pattern() ) . ';', 'before' );
		}
	}

	/**
	 * The pattern that finds a visitor asking for a person (lower-case text). The filter
	 * `qcld_wpbot_chat/person_request_pattern` changes it.
	 *
	 * @return string Regular expression.
	 */
	public static function pattern() {
		$pattern = '/\b(talk|speak|chat|connect me)\s+(to|with)\s+(a |an |the |your |some )?(real |live )?(person|human|agent|operator|representative|someone|somebody|staff|support team|support|customer service)\b'
			. '|\b(real|live)\s+(person|human|agent|operator|chat)\b'
			. '|\b(need|want)\s+(a |an )?(human|person|agent|operator|representative)\b'
			. '|\bsomeone real\b'
			. '|^\s*(human|agent|operator|representative|customer service|live chat)\s*[.!?]*\s*$'
			// German, French, Spanish, Dutch, Italian, Portuguese (website session review, 8 December 2026: "in any language").
			. '|\bmit (einem |einer |jemandem )?(echten |realen )?(menschen|mitarbeiter|mitarbeiterin|berater|beraterin|person)\b'
			. '|\bparler (a|à|avec) (un |une |le |la )?(vrai |vraie )?(humain|personne|conseiller|conseillère|agent|quelqu\'un)'
			. '|\bhablar con (un |una |el |la )?(humano|persona|agente|asesor|asesora|representante|alguien)\b'
			. '|\b(spreken|praten|chatten) met (een )?(echte )?(mens|medewerker|persoon|iemand)\b|\bmet (een )?(echte )?(mens|medewerker) (spreken|praten)\b'
			. '|\bparlare con (un |una |un\')?(umano|persona|operatore|operatrice|agente|qualcuno)\b'
			. '|\bfalar com (um |uma |alguém )?(humano|pessoa|atendente|agente)\b/';
		/**
		 * The pattern that finds a visitor asking for a person (lower-case text).
		 *
		 * @param string $pattern Regular expression.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/person_request_pattern', $pattern );
	}

	/**
	 * Whether a message asks for a person.
	 *
	 * @param string $text Message.
	 * @return bool
	 */
	public static function asks( $text ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		if ( '' === $text ) {
			return false;
		}
		return (bool) @preg_match( self::pattern(), $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A filtered pattern may be invalid.
	}

	/**
	 * Whether a message only asks for a person (no question of its own): "Can I talk to a person?",
	 * "I want a real agent please". "Can a person tell me the price of the blue mug?" also asks
	 * something else.
	 *
	 * @param string $text Message.
	 * @return bool
	 */
	public static function only_asks( $text ) {
		if ( ! self::asks( $text ) ) {
			return false;
		}
		$text  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		$words = preg_split( '/[^\p{L}\']+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$rest  = array_diff( (array) $words, self::FILLER );
		return count( $rest ) <= 1;
	}

	/**
	 * Whether a message asks for a person while the visitor is answering an AI Action. Its answers are
	 * never a request (WPBOT.PRO website session, 11 December 2026, session 45543: the quiz answer "live
	 * chat with your team, email marketing" showed "No one is available"), so only a message that does
	 * nothing but ask, and names a person outright, counts: "Can I talk to someone?", "I want a human".
	 * A choice such as "Live chat with your team" does not.
	 *
	 * @param string $text Message.
	 * @return bool
	 */
	public static function asks_in_action( $text ) {
		if ( ! self::only_asks( $text ) ) {
			return false;
		}
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		return (bool) preg_match( '/\b(talk|speak|connect me)\s+(to|with)\b|\b(human|humans|real person|someone real|agent|operator|representative)\b/u', $text );
	}

	/**
	 * Whether nobody can take the chat now: live chat is off, or no agent is available.
	 *
	 * @return bool
	 */
	public static function nobody_available() {
		$nobody = ! Live::enabled() || ! Routing::available();
		/**
		 * Whether nobody can take a chat now (the bot then shows the handoff buttons).
		 *
		 * @param bool $nobody Default.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/nobody_available', $nobody );
	}

	/**
	 * The reply when nobody can take the chat: a short line and the owner's handoff buttons, else
	 * "Leave a message" (not when the owner switched the email form off).
	 *
	 * @return string HTML.
	 */
	public static function away_html() {
		$buttons = \QuantumCloud\Chatbot\Legacy\Ai_Bridge::handoff_html();
		if ( '' === $buttons && ! Options::on( 'disable_wp_chatbot_feedback' ) ) {
			$buttons = '<div class="qcld-wpbot-handoff"><span class="qcld-chatbot-suggest-email">' . esc_html( Ui_Texts::get( 'leave_message' ) ) . '</span></div>';
		}
		$buttons .= \QuantumCloud\Chatbot\Voice\Message_Assets::leave_html();
		return '<div class="qcld-wpbot-live-offer qcld-wpbot-live-offline qcld-wpbot-nobody"><p class="qcld-wpbot-live-offer-title">' . esc_html( Ui_Texts::get( 'nobody_available' ) ) . '</p>' . $buttons . '</div>';
	}

	/**
	 * The reply to a message that only asks for a person while nobody can take the chat; '' when
	 * the chat goes on as usual (someone is available, or the message asks more).
	 *
	 * @param string $text      Message.
	 * @param string $ai_action The AI Action the visitor is answering, if any.
	 * @return string HTML.
	 */
	public static function reply_for( $text, $ai_action = '' ) {
		if ( '' !== trim( (string) $ai_action ) ? ! self::asks_in_action( $text ) : ! self::only_asks( $text ) ) {
			return '';
		}
		if ( self::nobody_available() ) {
			return self::away_html();
		}
		// Someone can take the chat: offer the person at once, never an AI answer about live chat
		// (website session review, 8 December 2026, session 45504: "I would like to talk to a
		// person" got a product answer about live chat, with Sources).
		return Escalation::offer_html( 'asked' );
	}

	/**
	 * The chat scripts ask here before their keyword steps (product search, site search, AI).
	 *
	 * @return void
	 */
	public static function ajax() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- A public chat request; full-page caches serve expired nonces. It only reads settings.
		$text     = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$question = isset( $_POST['question'] ) ? sanitize_textarea_field( wp_unslash( $_POST['question'] ) ) : '';
		$action   = isset( $_POST['ai_action'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_action'] ) ) : '';
		$session  = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
		$name     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name && isset( $_COOKIE['shopper'] ) ) {
			$name = sanitize_text_field( wp_unslash( $_COOKIE['shopper'] ) );
		}
		$page_url   = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : '';
		$page_title = isset( $_POST['page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['page_title'] ) ) : '';
		// phpcs:enable
		$html = self::reply_for( mb_substr( $text, 0, 500 ), $action );
		if ( '' !== $session && ( '' !== trim( $action ) ? self::asks_in_action( $text ) : self::asks( $text ) ) ) {
			/**
			 * A visitor asked for a person in the chat (Person_Alerts emails the team and shows the
			 * dashboard alert).
			 *
			 * @param string $session Chat session.
			 * @param array  $data    text, name, page_url, page_title.
			 */
			do_action(
				'qcld_wpbot_chat/person_requested',
				$session,
				array(
					'text'       => mb_substr( $text, 0, 500 ),
					'name'       => $name,
					'page_url'   => $page_url,
					'page_title' => $page_title,
				)
			);
		}
		if ( '' !== $html && '' !== trim( $question ) && ! self::asks( $question ) ) {
			// The question the bot did not help with goes to Train, as for other requests for a person.
			/** This action is documented in src/Conversation/Steps/Ai_Step.php */
			do_action( 'qcld_wpbot_chat/knowledge_gap', mb_substr( trim( $question ), 0, 500 ), 'handoff', null );
		}
		wp_send_json(
			array(
				'handled' => '' !== $html,
				'html'    => '' !== $html ? wp_kses_post( $html ) : '',
			)
		);
	}

	/**
	 * The pattern for the chat scripts (JavaScript RegExp source and flags).
	 *
	 * @return array { source, flags }
	 */
	public static function js_pattern() {
		$pattern = self::pattern();
		if ( ! preg_match( '#^/(.*)/([a-z]*)$#s', $pattern, $m ) ) {
			return array(
				'source' => '',
				'flags'  => '',
			);
		}
		return array(
			'source' => $m[1],
			'flags'  => false !== strpos( $m[2], 'i' ) ? 'i' : '',
		);
	}
}
