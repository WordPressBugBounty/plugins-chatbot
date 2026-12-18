<?php
/**
 * A visitor asks for a person: the team hears about it at once (owner, 18 December 2026: "If someone
 * asks to talk to a person, it should shoot an email right away with the link to start chatting. Also
 * show notifications in WPBot dashboard").
 *
 * - The request is kept per chat session (option qcld_wpbot_chat_person_requests, not autoloaded): a
 *   typed request (the hosts' chat scripts ask Person_Request first, with the session) or a live chat
 *   the visitor starts (Conversations::start).
 * - An email goes to everyone who answers live chats (administrators only while live chat is off), in
 *   the background right away (WP-Cron, started at once), with a link that opens the chat. At most one
 *   email per chat session every 30 minutes and 30 an hour for the site.
 * - WPBot admin pages show the waiting requests at the top of the Notices bell and a pop-up in the
 *   corner for a new one, for agents. The page asks the site every 20 seconds while it is visible;
 *   nothing is added to the front end.
 * - The link opens the live chat in the Inbox. Without a live chat (nobody was online), WPBot Pro opens
 *   the chat in Live now to take it over (filter `qcld_wpbot_chat/person_request_open`); otherwise the
 *   Inbox says what happened.
 * - A request leaves the list when someone answers the live chat, when it closes, or after 30 minutes
 *   without a live chat (2 hours while the visitor waits in the queue).
 * - Live Chat > Settings > General: "When a visitor asks for a person" (on by default).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Live;

use QuantumCloud\Chatbot\Sessions\Session_Store;

defined( 'ABSPATH' ) || exit;

/**
 * Alerts for requests for a person.
 */
final class Person_Alerts {

	/**
	 * Option: session => request. Not autoloaded.
	 */
	const OPTION = 'qcld_wpbot_chat_person_requests';

	/**
	 * Option: emails sent in the current hour { h, n }. Not autoloaded.
	 */
	const SENT = 'qcld_wpbot_chat_person_emails';

	/**
	 * Live chat settings key (on by default).
	 */
	const SETTING = 'person_alerts';

	/**
	 * Background email.
	 */
	const HOOK = 'qcld_wpbot_chat_person_email';

	/**
	 * Inbox query argument of the open link.
	 */
	const ARG = 'person';

	/**
	 * Seconds a request without a live chat stays in the list.
	 */
	const KEEP = 1800;

	/**
	 * Seconds a request stays while the visitor waits in the queue.
	 */
	const KEEP_QUEUED = 7200;

	/**
	 * Seconds before the same chat session sends another email.
	 */
	const REPEAT = 1800;

	/**
	 * Emails a site sends in an hour at most.
	 */
	const PER_HOUR = 30;

	/**
	 * Requests kept at most.
	 */
	const MAX = 30;

	/**
	 * People emailed at most.
	 */
	const MAX_TO = 20;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/person_requested', array( __CLASS__, 'requested' ), 10, 2 );
		add_action( 'qcld_wpbot_chat/live_started', array( __CLASS__, 'live_started' ), 10, 2 );
		add_action( self::HOOK, array( __CLASS__, 'send_email' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'qcld_wpbot_chat/live_settings_fields', array( __CLASS__, 'field' ) );
		add_action( 'qcld_wpbot_chat/live_settings_save', array( __CLASS__, 'save' ), 10, 2 );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'open' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
			add_action( 'qcld_wpbot_core/design_page_top', array( __CLASS__, 'gone_strip' ) );
		}
	}

	/**
	 * Whether the team is told (the setting).
	 *
	 * @return bool
	 */
	public static function on() {
		$s  = Settings::get();
		$on = ! isset( $s[ self::SETTING ] ) || ! empty( $s[ self::SETTING ] );
		/**
		 * Whether the team gets an email and a dashboard alert when a visitor asks for a person.
		 *
		 * @param bool $on From Live Chat > Settings > General (on by default).
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/person_alerts', $on );
	}

	/**
	 * A typed request for a person (Person_Request::ajax).
	 *
	 * @param string $session Chat session.
	 * @param array  $data    text, name, page_url, page_title.
	 * @return void
	 */
	public static function requested( $session, array $data ) {
		self::add( (string) $session, $data + array( 'by' => 'asked' ) );
	}

	/**
	 * A live chat started (the visitor asked for a person with a button or the start menu).
	 *
	 * @param int   $id   Conversation id.
	 * @param array $data Start data.
	 * @return void
	 */
	public static function live_started( $id, $data ) {
		$data = is_array( $data ) ? $data : array();
		$text = '';
		if ( isset( $data['session_id'] ) ) {
			foreach ( array_reverse( Session_Store::messages( (string) $data['session_id'], 20 ) ) as $m ) {
				if ( 'user' === $m['role'] ) {
					$text = (string) $m['text'];
					break;
				}
			}
		}
		self::add(
			isset( $data['session_id'] ) ? (string) $data['session_id'] : '',
			array(
				'text'         => $text,
				'name'         => isset( $data['visitor_name'] ) ? (string) $data['visitor_name'] : '',
				'page_url'     => isset( $data['page_url'] ) ? (string) $data['page_url'] : '',
				'page_title'   => isset( $data['page_title'] ) ? (string) $data['page_title'] : '',
				'conversation' => (int) $id,
				'by'           => 'live',
			)
		);
	}

	/**
	 * Keep a request and send the email.
	 *
	 * @param string $session Chat session.
	 * @param array  $data    text, name, page_url, page_title, conversation, by.
	 * @return bool Whether an email was scheduled.
	 */
	public static function add( $session, array $data ) {
		$session = Session_Store::clean_id( $session );
		if ( '' === $session || ! self::on() ) {
			return false;
		}
		$all   = self::all();
		$now   = time();
		$old   = isset( $all[ $session ] ) ? $all[ $session ] : array();
		$text  = isset( $data['text'] ) ? trim( sanitize_textarea_field( (string) $data['text'] ) ) : '';
		$name  = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
		$row   = array(
			'session'      => $session,
			'name'         => '' !== $name ? self::cut( $name, 60 ) : ( isset( $old['name'] ) ? $old['name'] : '' ),
			'text'         => '' !== $text ? self::cut( $text, 300 ) : ( isset( $old['text'] ) ? $old['text'] : '' ),
			'page_url'     => isset( $data['page_url'] ) && '' !== $data['page_url'] ? esc_url_raw( self::cut( (string) $data['page_url'], 255 ) ) : ( isset( $old['page_url'] ) ? $old['page_url'] : '' ),
			'page_title'   => isset( $data['page_title'] ) && '' !== $data['page_title'] ? self::cut( sanitize_text_field( (string) $data['page_title'] ), 120 ) : ( isset( $old['page_title'] ) ? $old['page_title'] : '' ),
			'conversation' => ! empty( $data['conversation'] ) ? (int) $data['conversation'] : ( isset( $old['conversation'] ) ? (int) $old['conversation'] : 0 ),
			'by'           => isset( $data['by'] ) ? sanitize_key( (string) $data['by'] ) : 'asked',
			'at'           => $now,
			'first'        => isset( $old['first'] ) ? (int) $old['first'] : $now,
			'emailed'      => isset( $old['emailed'] ) ? (int) $old['emailed'] : 0,
			'to'           => isset( $old['to'] ) ? (int) $old['to'] : 0,
		);
		$email = $now - $row['emailed'] >= self::REPEAT;
		if ( $email ) {
			// Marked before sending: a second request a moment later sends no second email.
			$row['emailed'] = $now;
		}
		$all[ $session ] = $row;
		self::store( $all );
		if ( $email ) {
			wp_schedule_single_event( $now, self::HOOK, array( $session ) );
			if ( function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
				// Right away, not on the next page view.
				spawn_cron( $now );
			}
		}
		return $email;
	}

	/**
	 * The kept requests (session => request), newest first, without the ones answered or too old.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * The requests still waiting for a person.
	 *
	 * @return array[] Newest first.
	 */
	public static function waiting() {
		$all  = self::all();
		$now  = time();
		$out  = array();
		$drop = false;
		foreach ( $all as $session => $row ) {
			$live  = Conversations::by_session( (string) $session );
			$keep  = $live ? self::KEEP_QUEUED : self::KEEP;
			$taken = $live && ( 'open' === $live['status'] || (int) $live['agent_id'] > 0 );
			$ended = ! $live && ! empty( $row['conversation'] );
			if ( $taken || $ended || $now - (int) $row['at'] > $keep ) {
				unset( $all[ $session ] );
				$drop = true;
				continue;
			}
			$row['live'] = $live ? (int) $live['id'] : 0;
			$out[]       = $row;
		}
		if ( $drop ) {
			self::store( $all );
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) $b['at'] - (int) $a['at'];
			}
		);
		return $out;
	}

	/**
	 * Save the requests (the newest MAX).
	 *
	 * @param array $all session => request.
	 * @return void
	 */
	private static function store( array $all ) {
		if ( count( $all ) > self::MAX ) {
			uasort(
				$all,
				static function ( $a, $b ) {
					return (int) $b['at'] - (int) $a['at'];
				}
			);
			$all = array_slice( $all, 0, self::MAX, true );
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * The background email.
	 *
	 * @param string $session Chat session.
	 * @return bool Whether it was sent.
	 */
	public static function send_email( $session ) {
		$all = self::all();
		$row = isset( $all[ (string) $session ] ) ? $all[ (string) $session ] : null;
		if ( ! $row || ! self::on() || ! self::hour_allows() ) {
			return false;
		}
		$to = self::recipients();
		if ( ! $to ) {
			return false;
		}
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name    = self::display_name( $row );
		$subject = sprintf(
			/* translators: 1: site name, 2: visitor's name */
			__( '[%1$s] %2$s wants to talk to a person', 'chatbot' ),
			$site,
			$name
		);
		$lines = array(
			/* translators: %s: visitor's name */
			sprintf( __( '%s wants to talk to a person on your website.', 'chatbot' ), $name ),
			'',
		);
		if ( '' !== $row['text'] ) {
			$lines[] = '"' . $row['text'] . '"';
			$lines[] = '';
		}
		if ( '' !== $row['page_url'] ) {
			/* translators: %s: page title and address */
			$lines[] = sprintf( __( 'Page: %s', 'chatbot' ), trim( $row['page_title'] . ' ' . $row['page_url'] ) );
			$lines[] = '';
		}
		if ( Live::enabled() ) {
			/* translators: %s: link that opens the chat */
			$lines[] = sprintf( __( 'Start chatting: %s', 'chatbot' ), self::open_url( $row['session'] ) );
		} else {
			$lines[] = __( 'Live chat is off, so the chatbot offered your contact buttons. Turn on live chat to answer visitors in the chat:', 'chatbot' );
			$lines[] = Admin::url( 'settings', array( 'section' => 'general' ) );
		}
		$lines[] = '';
		$lines[] = '--';
		/* translators: %s: settings link */
		$lines[] = sprintf( __( 'You get this email because you answer chats on this website. Turn these emails off in Live Chat > Settings > General: %s', 'chatbot' ), Admin::url( 'settings', array( 'section' => 'general' ) ) );
		$sent    = (bool) wp_mail( $to, $subject, implode( "\n", $lines ) );
		if ( $sent ) {
			self::count_sent();
			$all = self::all();
			if ( isset( $all[ (string) $session ] ) ) {
				$all[ (string) $session ]['to'] = count( $to );
				self::store( $all );
			}
		}
		return $sent;
	}

	/**
	 * Who gets the email: everyone who answers live chats, administrators only while live chat is off.
	 *
	 * @return string[] Email addresses.
	 */
	public static function recipients() {
		$to = array();
		if ( Live::enabled() ) {
			foreach ( Settings::agent_users() as $user ) {
				if ( is_object( $user ) && isset( $user->user_email ) && is_email( $user->user_email ) ) {
					$to[] = $user->user_email;
				}
			}
		} else {
			foreach ( (array) get_users(
				array(
					'role'   => 'administrator',
					'fields' => array( 'user_email' ),
					'number' => self::MAX_TO,
				)
			) as $user ) {
				if ( is_object( $user ) && isset( $user->user_email ) && is_email( $user->user_email ) ) {
					$to[] = $user->user_email;
				}
			}
		}
		if ( ! $to && is_email( get_option( 'admin_email' ) ) ) {
			$to[] = (string) get_option( 'admin_email' );
		}
		/**
		 * Who gets the email when a visitor asks for a person.
		 *
		 * @param string[] $to Addresses.
		 */
		$to = (array) apply_filters( 'qcld_wpbot_chat/person_alert_recipients', array_values( array_unique( $to ) ) );
		return array_slice( array_values( array_filter( $to, 'is_email' ) ), 0, self::MAX_TO );
	}

	/**
	 * Whether this hour's email limit allows another email.
	 *
	 * @return bool
	 */
	private static function hour_allows() {
		$sent = get_option( self::SENT, array() );
		$hour = (int) floor( time() / HOUR_IN_SECONDS );
		return ! is_array( $sent ) || (int) ( isset( $sent['h'] ) ? $sent['h'] : 0 ) !== $hour || (int) ( isset( $sent['n'] ) ? $sent['n'] : 0 ) < self::PER_HOUR;
	}

	/**
	 * Count a sent email in this hour.
	 *
	 * @return void
	 */
	private static function count_sent() {
		$sent = get_option( self::SENT, array() );
		$hour = (int) floor( time() / HOUR_IN_SECONDS );
		$n    = is_array( $sent ) && isset( $sent['h'], $sent['n'] ) && (int) $sent['h'] === $hour ? (int) $sent['n'] : 0;
		update_option(
			self::SENT,
			array(
				'h' => $hour,
				'n' => $n + 1,
			),
			false
		);
	}

	/**
	 * The link that opens a request's chat.
	 *
	 * @param string $session Chat session.
	 * @return string
	 */
	public static function open_url( $session ) {
		return Admin::url( 'inbox', array( self::ARG => Session_Store::clean_id( (string) $session ) ) );
	}

	/**
	 * The open link: the live chat in the Inbox; without one, WPBot Pro's Live now; else the Inbox
	 * says the visitor did not start a live chat.
	 *
	 * @return void
	 */
	public static function open() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A link that only opens a page.
		if ( ! isset( $_GET['page'], $_GET[ self::ARG ] ) || Admin::SLUG !== $_GET['page'] ) {
			return;
		}
		$session = Session_Store::clean_id( sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) );
		// phpcs:enable
		if ( '' === $session || ! Agents::is_agent() ) {
			return;
		}
		$url  = '';
		$live = Conversations::by_session( $session );
		if ( $live ) {
			$url = Admin::url( 'inbox', array( 'conversation' => (int) $live['id'] ) );
		} else {
			/**
			 * Where the open link goes when the visitor has no live chat (WPBot Pro: Live now, to take
			 * the chat over).
			 *
			 * @param string $url     Default '' (the Inbox says what happened).
			 * @param string $session Chat session.
			 */
			$url = (string) apply_filters( 'qcld_wpbot_chat/person_request_open', '', $session );
		}
		if ( '' === $url ) {
			$url = Admin::url( 'inbox', array( 'person_gone' => 1 ) );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The Inbox after a link to a chat that has no live chat.
	 *
	 * @return void
	 */
	public static function gone_strip() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Notice only.
		if ( empty( $_GET['person_gone'] ) || ! isset( $_GET['page'] ) || Admin::SLUG !== $_GET['page'] ) {
			return;
		}
		echo '<div class="wpb-strip" role="status"><p>' . esc_html__( 'This visitor did not start a live chat (nobody was online, or they left). Their messages are in Chat Sessions.', 'chatbot' ) . '</p></div>';
	}

	/**
	 * REST: the waiting requests for agents.
	 *
	 * @return void
	 */
	public static function rest() {
		register_rest_route(
			Rest::NS,
			'/live/person-requests',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'list_response' ),
				'permission_callback' => array( Rest::class, 'agent_allowed' ),
			)
		);
	}

	/**
	 * The waiting requests for the dashboard.
	 *
	 * @return \WP_REST_Response
	 */
	public static function list_response() {
		$now   = time();
		$items = array();
		foreach ( self::on() ? self::waiting() : array() as $row ) {
			$items[] = array(
				'key'     => md5( $row['session'] . '|' . $row['first'] ),
				'name'    => self::display_name( $row ),
				'initial' => function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( self::display_name( $row ), 0, 1 ) ) : strtoupper( substr( self::display_name( $row ), 0, 1 ) ),
				'text'    => (string) $row['text'],
				'page'    => '' !== $row['page_title'] ? (string) $row['page_title'] : (string) wp_parse_url( (string) $row['page_url'], PHP_URL_PATH ),
				'ago'     => max( 0, $now - (int) $row['first'] ),
				'emailed' => (int) $row['to'],
				'live'    => $row['live'] > 0,
				'url'     => self::open_url( $row['session'] ),
			);
		}
		return new \WP_REST_Response(
			array(
				'items' => $items,
				'on'    => Live::enabled(),
			)
		);
	}

	/**
	 * The alert script on WPBot admin pages, for agents.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( ! self::on() || ! Agents::is_agent() || ! self::wpbot_page( (string) $hook ) ) {
			return;
		}
		wp_enqueue_style( 'qcld-person-alerts', Inbox::asset( 'live/person-alerts.css' ), array(), Inbox::version() );
		wp_enqueue_script( 'qcld-person-alerts', Inbox::asset( 'live/person-alerts.js' ), array(), Inbox::version(), true );
		wp_localize_script(
			'qcld-person-alerts',
			'qcldPersonAlerts',
			array(
				'rest'  => esc_url_raw( rest_url( Rest::NS . '/live/person-requests' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'every' => 20,
				'i18n'  => array(
					'heading' => __( 'Waiting for a person', 'chatbot' ),
					'notices' => __( 'Notices', 'chatbot' ),
					/* translators: %s: visitor's name */
					'wants'   => __( '%s wants to talk to a person', 'chatbot' ),
					'take'    => __( 'Take this chat', 'chatbot' ),
					'open'    => __( 'Open the chat', 'chatbot' ),
					'later'   => __( 'Later', 'chatbot' ),
					'close'   => __( 'Close', 'chatbot' ),
					'now'     => __( 'just now', 'chatbot' ),
					/* translators: %d: minutes */
					'min'     => __( '%d min ago', 'chatbot' ),
					/* translators: %d: number of people emailed */
					'emailed' => __( 'email sent to %d', 'chatbot' ),
					'off'     => __( 'Live chat is off', 'chatbot' ),
				),
			)
		);
	}

	/**
	 * Whether an admin page is a WPBot page (WPBot Core's design, else the page slug).
	 *
	 * @param string $hook Admin page hook.
	 * @return bool
	 */
	public static function wpbot_page( $hook ) {
		$design = '\QuantumCloud\WPBotCore\Admin\Design';
		if ( class_exists( $design ) && method_exists( $design, 'active' ) && $design::active() ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads the page slug only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return '' !== $page && ( false !== strpos( $page, 'wpbot' ) || false !== strpos( $hook, 'wpbot' ) );
	}

	/**
	 * The setting in Live Chat > Settings > General.
	 *
	 * @param string $section Section id.
	 * @return void
	 */
	public static function field( $section ) {
		if ( 'general' !== $section ) {
			return;
		}
		$s  = Settings::get();
		$on = ! isset( $s[ self::SETTING ] ) || ! empty( $s[ self::SETTING ] );
		echo '<div class="qcwp-card"><h2>' . esc_html__( 'When a visitor asks for a person', 'chatbot' ) . '</h2>';
		echo '<input type="hidden" name="person_alerts_shown" value="1">';
		echo '<label class="qcld-live-check"><input type="checkbox" name="person_alerts" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'Email the team at once and show an alert in the WPBot dashboard', 'chatbot' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'The email has a link that opens the chat. It goes to everyone who answers live chats (administrators while live chat is off), at most once every 30 minutes per chat. The alert shows in the Notices bell and in the corner of WPBot pages.', 'chatbot' ) . '</p></div>';
	}

	/**
	 * Save the setting.
	 *
	 * @param string $section Section id.
	 * @param array  $post    Posted fields.
	 * @return void
	 */
	public static function save( $section, $post ) {
		if ( 'general' !== $section || ! is_array( $post ) || empty( $post['person_alerts_shown'] ) ) {
			return;
		}
		Settings::update( array( self::SETTING => ! empty( $post['person_alerts'] ) ) );
	}

	/**
	 * The visitor's name for the team.
	 *
	 * @param array $row Request.
	 * @return string
	 */
	private static function display_name( array $row ) {
		return isset( $row['name'] ) && '' !== $row['name'] ? (string) $row['name'] : __( 'A visitor', 'chatbot' );
	}

	/**
	 * Cut a text.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
