<?php
/**
 * A visitor types an email address in the chat (owner's spec, 3 December 2026, from the WPBOT.PRO
 * website session: on wpbot.pro a visitor ended a support request with "Best regards, Melanie,
 * cv@..., https://..." and nobody was told). Any typed email counts:
 *
 * - The lead is saved (source `chat_message`, contact only, not verified) and added to the session.
 * - The visitor reads "Thanks {name}, we'll get back to you at {email}." (a Language Center text),
 *   once per session and address; the message goes to no AI and no product search.
 * - Staff get the whole conversation by email, once per session, about five minutes after the
 *   visitor's last message, so what they add after the address is in it. The transcript comes from
 *   the server's saved session. Reply-To is the visitor. The hosts' Notification Center item
 *   "Contact request from the chat (with transcript)" lists it (the same recipients as New lead).
 *
 * Messages that answer a lead step, a conversational form or an AI Action are left to their own flow
 * (the chat scripts only ask here for free chat).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

use QuantumCloud\Chatbot\RateLimit\Limiter;
use QuantumCloud\Chatbot\Sessions\Session_Store;
use QuantumCloud\Chatbot\Settings\Ui_Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Typed email leads.
 */
final class Chat_Email_Lead {

	/**
	 * AJAX action of the chat scripts.
	 */
	const ACTION = 'qcld_wpbot_chat_email_lead';

	/**
	 * Scheduled transcript email (one per session).
	 */
	const HOOK = 'qcld_wpbot_chat_contact_transcript';

	/**
	 * Seconds after the visitor's last message.
	 */
	const DELAY = 300;

	/**
	 * Lead source key.
	 */
	const SOURCE = 'chat_message';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_action( 'qcld_wpbot_chat/session_saved', array( __CLASS__, 'session_saved' ), 10, 2 );
		// The hosts' own session save (the legacy handler creates the session's row after this): the
		// address goes on the row and the email is pushed back at the end of that request.
		add_action( 'wp_ajax_qcld_wb_chatbot_conversation_save', array( __CLASS__, 'legacy_save' ), 2 );
		add_action( 'wp_ajax_nopriv_qcld_wb_chatbot_conversation_save', array( __CLASS__, 'legacy_save' ), 2 );
	}

	/**
	 * A host saves a chat session: after it, the same as session_saved().
	 *
	 * @return void
	 */
	public static function legacy_save() {
		$session = isset( $_POST['session_id'] ) ? Session_Store::clean_id( sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only reads the id; nothing happens without a request saved for it.
		if ( '' === $session || ! self::pending( $session ) ) {
			return;
		}
		add_action(
			'shutdown',
			static function () use ( $session ) {
				self::session_saved( $session );
			}
		);
	}

	/**
	 * The first valid email address in a message ('' for none).
	 *
	 * @param string $text Message.
	 * @return string
	 */
	public static function find_email( $text ) {
		if ( ! preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string) $text, $m ) ) {
			return '';
		}
		foreach ( $m[0] as $candidate ) {
			$email = sanitize_email( rtrim( $candidate, '.' ) );
			if ( '' !== $email && is_email( $email ) ) {
				return strtolower( $email );
			}
		}
		return '';
	}

	/**
	 * A name in the message when it is obvious ("my name is Ann", "I'm Ann", "Best regards, Ann"),
	 * else the name the chat already knows, else ''.
	 *
	 * @param string $text  Message.
	 * @param string $known Name the chat knows ('' for none).
	 * @return string
	 */
	public static function find_name( $text, $known = '' ) {
		$text  = (string) $text;
		$word  = '([A-Z][\p{L}\'\-]+(?:\s+[A-Z][\p{L}\'\-]+)?)';
		$tests = array(
			'/\b(?i:my name is|this is|i am|i\'m)\s+' . $word . '/u',
			'/\b(?i:kind regards|best regards|many thanks|regards|best|thanks|thank you|cheers|sincerely)\s*[,\-]?\s*' . $word . '/u',
		);
		foreach ( $tests as $pattern ) {
			if ( preg_match( $pattern, $text, $m ) ) {
				$name = trim( $m[1] );
				if ( ! preg_match( '/^(Thanks|Thank|Regards|Best|Hi|Hello|Please|The|We|I)$/', $name ) ) {
					return Leads::real_name( mb_substr( $name, 0, 60 ) );
				}
			}
		}
		return Leads::real_name( trim( sanitize_text_field( (string) $known ) ) );
	}

	/**
	 * The visitor's confirmation.
	 *
	 * @param string $name  Name ('' for none).
	 * @param string $email Address.
	 * @return string
	 */
	public static function thanks( $name, $email ) {
		return '' !== trim( (string) $name ) ? Ui_Texts::get( 'email_lead_thanks', $name, $email ) : Ui_Texts::get( 'email_lead_thanks_noname', $email );
	}

	/**
	 * Key of a session's contact request.
	 *
	 * @param string $session Session.
	 * @return string
	 */
	private static function key( $session ) {
		return 'qcld_wpbot_chat_contact_' . substr( md5( (string) $session ), 0, 24 );
	}

	/**
	 * The contact request of a session (email, name, url, sent), or null.
	 *
	 * @param string $session Session.
	 * @return array|null
	 */
	public static function pending( $session ) {
		$row = get_transient( self::key( $session ) );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Handle a message: save the lead, remember the request, schedule the staff email.
	 *
	 * @param string $text    Message.
	 * @param string $session Session ('' still saves the lead; nothing is emailed without one).
	 * @param string $url     Page.
	 * @param string $known   Name the chat knows.
	 * @return array{handled:bool,html?:string,email?:string}
	 */
	public static function handle( $text, $session, $url = '', $known = '' ) {
		$email = self::find_email( $text );
		if ( '' === $email || \QuantumCloud\Chatbot\Offgrid\Action_Runner::pending( (string) $session ) ) {
			// Off-grid round 2: a guided AI Action that asked for the email takes the answer itself.
			return array( 'handled' => false );
		}
		$session = Session_Store::clean_id( $session );
		$request = '' !== $session ? self::pending( $session ) : null;
		if ( $request && isset( $request['emails'] ) && in_array( $email, (array) $request['emails'], true ) ) {
			// Once per session and address: the chat goes on as usual.
			return array( 'handled' => false );
		}
		if ( ! Limiter::hit( 'lead' ) ) {
			return array( 'handled' => false );
		}
		$name = self::find_name( $text, $known );
		Leads::subscribe(
			array(
				'name'       => $name,
				'email'      => $email,
				'url'        => $url,
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
				'channel'    => 'web',
				'source'     => self::SOURCE,
				'consent'    => '',
			)
		);
		if ( '' !== $session ) {
			$request           = is_array( $request ) ? $request : array(
				'emails' => array(),
				'sent'   => false,
			);
			$request['emails'] = array_values( array_unique( array_merge( (array) $request['emails'], array( $email ) ) ) );
			$request['email']  = $email;
			$request['name']   = '' !== $name ? $name : ( isset( $request['name'] ) ? (string) $request['name'] : '' );
			$request['url']    = '' !== $url ? esc_url_raw( $url ) : ( isset( $request['url'] ) ? (string) $request['url'] : '' );
			$request['time']   = time();
			set_transient( self::key( $session ), $request, 7 * DAY_IN_SECONDS );
			self::attach( $session, $email, $name );
			self::schedule( $session );
		}
		return array(
			'handled' => true,
			'email'   => $email,
			'html'    => esc_html( self::thanks( $name, $email ) ),
		);
	}

	/**
	 * Put the address (and the name when the session has none) on the session's row.
	 *
	 * @param string $session Session.
	 * @param string $email   Address.
	 * @param string $name    Name.
	 * @return void
	 */
	private static function attach( $session, $email, $name ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return;
		}
		$table = $wpdb->prefix . 'wpbot_user';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, email FROM %i WHERE session_id = %s', $table, $session ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			return;
			// The session's row is created by its next save (session_saved() adds the address then).
		}
		$update = array();
		if ( '' === (string) $row->email ) {
			$update['email'] = $email;
		}
		if ( '' !== $name && '' === Leads::real_name( (string) $row->name ) ) {
			$update['name'] = $name;
		}
		if ( $update ) {
			$wpdb->update( $table, $update, array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * (Re)schedule the staff email five minutes from now.
	 *
	 * @param string $session Session.
	 * @return void
	 */
	public static function schedule( $session ) {
		$args = array( (string) $session );
		$next = wp_next_scheduled( self::HOOK, $args );
		if ( $next ) {
			wp_unschedule_event( $next, self::HOOK, $args );
		}
		wp_schedule_single_event( time() + self::DELAY, self::HOOK, $args );
	}

	/**
	 * Each save of a session with an open request: the address on the row, and the email pushed back
	 * so later messages are in the transcript.
	 *
	 * @param string $session Session.
	 * @param int    $user_id wpbot_user row id.
	 * @return void
	 */
	public static function session_saved( $session, $user_id = 0 ) {
		unset( $user_id );
		$request = self::pending( (string) $session );
		if ( ! $request || ! empty( $request['sent'] ) ) {
			return;
		}
		self::attach( (string) $session, (string) $request['email'], (string) $request['name'] );
		self::schedule( (string) $session );
	}

	/**
	 * Who gets the email: the same addresses as "New lead" (the ChatBot email, else the site admin).
	 *
	 * @return string
	 */
	public static function recipient() {
		$to = trim( (string) get_option( 'qlcd_wp_chatbot_admin_email', '' ) );
		$to = '' !== $to ? $to : (string) get_option( 'admin_email' );
		/**
		 * Who gets the "Contact request from the chat" email.
		 *
		 * @param string $to Addresses (comma separated).
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/contact_request_to', $to );
	}

	/**
	 * The session's transcript as HTML, from the server's saved messages.
	 *
	 * @param string $session Session.
	 * @param string $visitor The visitor's name in the transcript.
	 * @return string '' when the session has no messages.
	 */
	public static function transcript_html( $session, $visitor = '' ) {
		$messages = Session_Store::messages( Session_Store::clean_id( $session ) );
		if ( ! $messages ) {
			return '';
		}
		$visitor = '' !== trim( (string) $visitor ) ? (string) $visitor : __( 'Visitor', 'chatbot' );
		$names   = array(
			'user'      => $visitor,
			'assistant' => Ui_Texts::get( 'bot' ),
			'bot'       => Ui_Texts::get( 'bot' ),
			'agent'     => Ui_Texts::get( 'our_team' ),
		);
		$rows    = '';
		foreach ( $messages as $message ) {
			$text = trim( wp_strip_all_tags( (string) $message['text'] ) );
			if ( '' === $text ) {
				continue;
			}
			$who   = isset( $names[ $message['role'] ] ) ? $names[ $message['role'] ] : ucfirst( (string) $message['role'] );
			$time  = ! empty( $message['created'] ) ? mysql2date( get_option( 'time_format', 'H:i' ), (string) $message['created'] ) : '';
			$rows .= '<tr><td style="vertical-align:top;color:#555;padding:4px 12px 4px 0;white-space:nowrap"><strong>' . esc_html( $who ) . '</strong>' . ( '' !== $time ? '<br><small>' . esc_html( $time ) . '</small>' : '' ) . '</td><td style="padding:4px 0">' . nl2br( esc_html( $text ) ) . '</td></tr>';
		}
		return '' !== $rows ? '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-family:sans-serif;font-size:14px">' . $rows . '</table>' : '';
	}

	/**
	 * The session's row id in the session list (0 when it has none yet).
	 *
	 * @param string $session Session.
	 * @return int
	 */
	public static function session_row( $session ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE session_id = %s', $wpdb->prefix . 'wpbot_user', Session_Store::clean_id( $session ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Send the staff email of a session (the scheduled event), once.
	 *
	 * @param string $session Session.
	 * @return bool Whether an email went out.
	 */
	public static function send( $session ) {
		$session = Session_Store::clean_id( (string) $session );
		$request = self::pending( $session );
		if ( ! $request || ! empty( $request['sent'] ) || empty( $request['email'] ) ) {
			return false;
		}
		$request['sent'] = true;
		set_transient( self::key( $session ), $request, 7 * DAY_IN_SECONDS );

		$email    = (string) $request['email'];
		$name     = isset( $request['name'] ) ? (string) $request['name'] : '';
		$row_id   = self::session_row( $session );
		$link     = admin_url( 'admin.php?page=wbcs-botsessions-page' . ( $row_id ? '&userid=' . $row_id : '' ) );
		$rows     = array(
			__( 'Name', 'chatbot' )         => '' !== $name ? $name : '-',
			__( 'Email', 'chatbot' )        => $email,
			__( 'Page', 'chatbot' )         => ! empty( $request['url'] ) ? (string) $request['url'] : '-',
			__( 'Date', 'chatbot' )         => wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ), isset( $request['time'] ) ? (int) $request['time'] : time() ),
			__( 'Chat session', 'chatbot' ) => $link,
		);
		$language = Session_Store::language( Session_Store::messages( $session ) );
		if ( '' !== $language ) {
			// The visitor's own language (owner, 16 December 2026).
			$rows = array_slice( $rows, 0, 3, true ) + array( __( 'Language', 'chatbot' ) => \QuantumCloud\Chatbot\Settings\Wp_Locales::english_name( $language ) ) + array_slice( $rows, 3, null, true );
		}
		$body = '<p>' . esc_html__( 'A visitor left their email address in the chat. The whole conversation is below. Reply to this email to answer them.', 'chatbot' ) . '</p><table cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-family:sans-serif;font-size:14px">';
		foreach ( $rows as $label => $value ) {
			$cell  = 0 === strpos( $value, 'http' ) ? '<a href="' . esc_url( $value ) . '">' . esc_html( $value ) . '</a>' : esc_html( $value );
			$body .= '<tr><td style="color:#555;padding-right:16px"><strong>' . esc_html( $label ) . '</strong></td><td>' . $cell . '</td></tr>';
		}
		$body      .= '</table>';
		$transcript = self::transcript_html( $session, $name );
		if ( '' !== $transcript ) {
			$body .= '<h3 style="font-family:sans-serif;font-size:15px;margin:20px 0 8px">' . esc_html__( 'Conversation', 'chatbot' ) . '</h3>' . $transcript;
		}
		$site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$reply_to = '' !== $name ? str_replace( array( "\r", "\n", '<', '>', ',' ), '', $name ) . ' <' . $email . '>' : $email;
		/* translators: 1: site name, 2: the visitor's name or email. */
		$subject = sprintf( __( 'Contact request from the chat on %1$s: %2$s', 'chatbot' ), $site, '' !== $name ? $name : $email );
		return (bool) wp_mail( self::recipient(), $subject, $body, array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . $reply_to ) );
	}

	/**
	 * The chat scripts ask here before their keyword steps when a free chat message has an address.
	 *
	 * @return void
	 */
	public static function ajax() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- A public chat request (full-page caches serve expired nonces); rate limited by Limiter.
		$text    = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$session = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$known   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:enable
		wp_send_json( self::handle( mb_substr( $text, 0, 2000 ), $session, $url, $known ) );
	}
}
