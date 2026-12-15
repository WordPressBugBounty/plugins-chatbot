<?php
/**
 * Hours-aware handoff (Off-grid round 1, owner approved 7 December 2026).
 *
 * When the business is closed (Business facts' weekly hours), the contact options say so: "We're
 * closed, back Monday at 9:00. Leave a message?" with a "Leave a message" button (the chatbot's own
 * "Send us a message" form). A message left from the chat:
 * - becomes a lead (WPBot Free and Pro: Lead_Records, source contact_message);
 * - while closed, gets a reference number in the reply and fires qcld_wpbot_chat/offline_message,
 *   which WPBot Pro's Support Tickets add-on turns into a ticket with the transcript.
 *
 * The hosts' "Send us a message" handler fires qcld_wpbot_chat/contact_message and passes its reply
 * through qcld_wpbot_chat/contact_message_reply.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Business hours and offline messages.
 */
final class Business_Hours {

	/**
	 * The reference of the last offline message in this request.
	 *
	 * @var string
	 */
	private static $reference = '';

	/**
	 * Hook the handoff.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/offgrid_contact_html', array( __CLASS__, 'contact_html' ) );
		add_action( 'qcld_wpbot_chat/contact_message', array( __CLASS__, 'contact_message' ) );
		add_filter( 'qcld_wpbot_chat/contact_message_reply', array( __CLASS__, 'reply' ) );
	}

	/**
	 * The weekly hours (Business facts).
	 *
	 * @return array day => [ [ open, close ], … ].
	 */
	public static function table() {
		$facts = Business_Facts::get();
		return $facts['hours_table'];
	}

	/**
	 * Whether the business is open at a moment (null: no hours known).
	 *
	 * @param int|null $now Site-local Unix-like timestamp (current_time( 'timestamp' )); null = now.
	 * @return bool|null
	 */
	public static function is_open( $now = null ) {
		$table = self::table();
		if ( ! $table ) {
			return null;
		}
		$now  = null === $now ? (int) current_time( 'timestamp' ) : (int) $now; // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Site-local time for the opening hours.
		$day  = strtolower( gmdate( 'l', $now ) );
		$time = gmdate( 'H:i', $now );
		foreach ( isset( $table[ $day ] ) ? $table[ $day ] : array() as $slot ) {
			if ( self::minutes( $time ) >= self::minutes( $slot[0] ) && self::minutes( $time ) < self::minutes( $slot[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * When the business opens next: { day, time } or null (no hours known).
	 *
	 * @param int|null $now Site-local timestamp; null = now.
	 * @return array|null
	 */
	public static function next_open( $now = null ) {
		$table = self::table();
		if ( ! $table ) {
			return null;
		}
		$now   = null === $now ? (int) current_time( 'timestamp' ) : (int) $now; // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Site-local time.
		$today = array_search( strtolower( gmdate( 'l', $now ) ), Business_Facts::DAYS, true );
		$time  = self::minutes( gmdate( 'H:i', $now ) );
		for ( $i = 0; $i < 8; $i++ ) {
			$day   = Business_Facts::DAYS[ ( $today + $i ) % 7 ];
			$slots = isset( $table[ $day ] ) ? $table[ $day ] : array();
			usort(
				$slots,
				static function ( $a, $b ) {
					return self::minutes( $a[0] ) <=> self::minutes( $b[0] );
				}
			);
			foreach ( $slots as $slot ) {
				if ( 0 === $i && self::minutes( $slot[0] ) <= $time ) {
					continue;
				}
				return array(
					'day'   => $day,
					'time'  => $slot[0],
					'today' => 0 === $i,
				);
			}
		}
		return null;
	}

	/**
	 * "We're closed, back Monday at 9:00. Leave a message?" ('' when open or no hours are known).
	 *
	 * @param int|null $now Site-local timestamp; null = now.
	 * @return string
	 */
	public static function closed_text( $now = null ) {
		if ( false !== self::is_open( $now ) ) {
			return '';
		}
		$next = self::next_open( $now );
		if ( ! $next ) {
			return __( "We're closed right now. Leave a message?", 'chatbot' );
		}
		$day = $next['today'] ? __( 'today', 'chatbot' ) : Business_Facts::day_label( $next['day'] );
		/* translators: 1: a day name or the word today, 2: the opening time. */
		return sprintf( __( "We're closed, back %1\$s at %2\$s. Leave a message?", 'chatbot' ), $day, $next['time'] );
	}

	/**
	 * Contact options while closed: the closed line and "Leave a message" first.
	 *
	 * @param string $html Contact options HTML.
	 * @return string
	 */
	public static function contact_html( $html ) {
		$closed = self::closed_text();
		if ( '' === $closed ) {
			return $html;
		}
		$button = '<span class="qcld-chatbot-suggest-email">' . esc_html__( 'Leave a message', 'chatbot' ) . '</span>';
		if ( false !== strpos( (string) $html, 'qcld-chatbot-suggest-email' ) ) {
			$button = '';
		}
		return '<p class="wpb-offgrid-closed">' . esc_html( $closed ) . '</p>' . ( '' !== $button ? '<div class="qcld-wpbot-handoff">' . $button . '</div>' : '' ) . $html;
	}

	/**
	 * A message left from the chat: a lead; while closed, an offline message with a reference.
	 *
	 * @param array $data name, email, message, session_id, url.
	 * @return void
	 */
	public static function contact_message( $data ) {
		$data  = is_array( $data ) ? $data : array();
		$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
		if ( '' === $email ) {
			return;
		}
		if ( class_exists( '\QuantumCloud\Chatbot\Leads\Lead_Records' ) ) {
			\QuantumCloud\Chatbot\Leads\Lead_Records::record(
				$email,
				array(
					'name'    => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
					'source'  => 'contact_message',
					'consent' => 'contact',
					'channel' => 'web',
				)
			);
		}
		if ( false !== self::is_open() ) {
			return;
		}
		self::$reference   = self::reference( $email );
		$data['reference'] = self::$reference;
		$session           = isset( $data['session_id'] ) ? (string) $data['session_id'] : '';
		if ( ! isset( $data['transcript'] ) && '' !== $session && class_exists( '\QuantumCloud\Chatbot\Leads\Chat_Email_Lead' ) && method_exists( '\QuantumCloud\Chatbot\Leads\Chat_Email_Lead', 'transcript_html' ) ) {
			$data['transcript'] = (string) \QuantumCloud\Chatbot\Leads\Chat_Email_Lead::transcript_html( $session, isset( $data['name'] ) ? (string) $data['name'] : '' );
		}

		/**
		 * A visitor left a message while the business is closed (WPBot Pro's Support Tickets add-on
		 * opens a ticket with the transcript and this reference).
		 *
		 * @param array $data name, email, message, session_id, url, reference, transcript (HTML).
		 */
		do_action( 'qcld_wpbot_chat/offline_message', $data );
	}

	/**
	 * The reply after a message: the reference while closed.
	 *
	 * @param string $message Reply HTML.
	 * @return string
	 */
	public static function reply( $message ) {
		if ( '' === self::$reference ) {
			return $message;
		}
		/* translators: %s: reference, for example WPB-4F2A1C. */
		return $message . ' <p class="wpb-offgrid-reference">' . esc_html( sprintf( __( 'Your reference: %s', 'chatbot' ), self::$reference ) ) . '</p>';
	}

	/**
	 * A short reference for a message.
	 *
	 * @param string $email Visitor's email.
	 * @return string
	 */
	public static function reference( $email ) {
		return 'WPB-' . strtoupper( substr( hash( 'sha256', $email . '|' . microtime( true ) . '|' . bin2hex( random_bytes( 8 ) ) ), 0, 6 ) );
	}

	/**
	 * Minutes since midnight of "H:i".
	 *
	 * @param string $time Time.
	 * @return int
	 */
	private static function minutes( $time ) {
		$parts = explode( ':', (string) $time );
		return (int) $parts[0] * 60 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}
}
