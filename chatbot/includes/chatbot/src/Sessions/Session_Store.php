<?php
/**
 * Chat sessions: one row per message in qcld_wpbot_chat_messages, plus the
 * legacy transcript (wpbot_user + wpbot_conversation, entity-encoded HTML) that
 * today's Sessions screens, CSV export and emails read. The legacy transcript is
 * built on the server from the stored messages, so visitors no longer post HTML.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Sessions;

use QuantumCloud\Chatbot\RateLimit\Limiter;

defined( 'ABSPATH' ) || exit;

/**
 * Session store.
 */
final class Session_Store {

	/**
	 * Most characters stored per message.
	 */
	const MAX_TEXT = 20000;

	/**
	 * Most messages kept per session.
	 */
	const MAX_MESSAGES = 500;

	/**
	 * Whether sessions are saved (the Chat Sessions switch: when the module is off, nothing is saved).
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Whether chat sessions are saved.
		 *
		 * @param bool $enabled Default: the legacy save handler is loaded (Chat Sessions on).
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/sessions_enabled', function_exists( 'qcld_wb_chatbot_conversation_save' ) );
	}

	/**
	 * Add a message.
	 *
	 * @param string $session_id Session.
	 * @param string $role       user, bot, agent or system.
	 * @param string $text       Text (plain or Markdown; HTML is kept as text).
	 * @param array  $extra      channel, source, payload (array), model, tokens_in, tokens_out; force
	 *                           (store even when Chat Sessions is off: a chat handed to a person).
	 * @return int Row id, 0 when not stored.
	 */
	public static function add( $session_id, $role, $text, array $extra = array() ) {
		global $wpdb;
		$session_id = self::clean_id( $session_id );
		$role       = in_array( $role, array( 'user', 'bot', 'agent', 'system' ), true ) ? $role : '';
		$text       = (string) $text;
		if ( '' === $session_id || '' === $role || '' === trim( $text ) || ( ! self::enabled() && empty( $extra['force'] ) ) ) {
			return 0;
		}
		if ( self::count( $session_id ) >= self::MAX_MESSAGES ) {
			return 0;
		}
		if ( 'user' === $role && \QuantumCloud\Chatbot\Settings\Visitor_Language::on() ) {
			// The visitor's language, for Chat Sessions and live chat (owner, 16 December 2026).
			$language = \QuantumCloud\Chatbot\Settings\Locale::from_request();
			if ( '' !== $language ) {
				$extra['payload']             = isset( $extra['payload'] ) && is_array( $extra['payload'] ) ? $extra['payload'] : array();
				$extra['payload']['language'] = $language;
			}
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::messages_table(),
			array(
				'session_id' => $session_id,
				'role'       => $role,
				'channel'    => isset( $extra['channel'] ) ? substr( sanitize_key( $extra['channel'] ), 0, 20 ) : 'web',
				'source'     => isset( $extra['source'] ) ? substr( sanitize_key( $extra['source'] ), 0, 30 ) : '',
				'text'       => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_TEXT ) : substr( $text, 0, self::MAX_TEXT ),
				'payload'    => isset( $extra['payload'] ) && $extra['payload'] ? wp_json_encode( $extra['payload'] ) : null,
				'model'      => isset( $extra['model'] ) ? substr( sanitize_text_field( (string) $extra['model'] ), 0, 100 ) : '',
				'tokens_in'  => isset( $extra['tokens_in'] ) ? max( 0, (int) $extra['tokens_in'] ) : 0,
				'tokens_out' => isset( $extra['tokens_out'] ) ? max( 0, (int) $extra['tokens_out'] ) : 0,
				'provider'   => isset( $extra['provider'] ) ? substr( sanitize_key( (string) $extra['provider'] ), 0, 40 ) : '',
				'cost'       => isset( $extra['cost'] ) ? max( 0.0, (float) $extra['cost'] ) : 0.0,
				'created'    => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%f', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * AI answers, tokens and estimated cost per session (Chat Sessions list and detail).
	 *
	 * @param string[] $session_ids Session ids (at most 200).
	 * @return array<string,array> session id => { replies, tokens_in, tokens_out, cost }.
	 */
	public static function costs( array $session_ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'clean_id' ), array_slice( $session_ids, 0, 200 ) ) ) ) );
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; one placeholder per id.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT session_id, COUNT(*) AS replies, SUM(tokens_in) AS tokens_in, SUM(tokens_out) AS tokens_out, SUM(cost) AS cost FROM %i WHERE role = 'bot' AND model <> '' AND session_id IN ( {$placeholders} ) GROUP BY session_id", array_merge( array( Schema::messages_table() ), $ids ) ), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['session_id'] ] = array(
				'replies'    => (int) $row['replies'],
				'tokens_in'  => (int) $row['tokens_in'],
				'tokens_out' => (int) $row['tokens_out'],
				'cost'       => round( (float) $row['cost'], 6 ),
			);
		}
		return $out;
	}

	/**
	 * A session's AI answers with model, tokens, cost and the stored citations and debug view.
	 *
	 * @param string $session_id Session.
	 * @return array[] text, created, provider, model, tokens_in, tokens_out, cost, citations, debug.
	 */
	public static function ai_replies( $session_id ) {
		$list = array();
		foreach ( self::messages( $session_id ) as $row ) {
			if ( 'bot' !== $row['role'] || '' === (string) $row['model'] ) {
				continue;
			}
			$payload = is_array( $row['payload'] ) ? $row['payload'] : array();
			$list[]  = array(
				'text'       => (string) $row['text'],
				'created'    => (string) $row['created'],
				'provider'   => (string) $row['provider'],
				'model'      => (string) $row['model'],
				'tokens_in'  => (int) $row['tokens_in'],
				'tokens_out' => (int) $row['tokens_out'],
				'cost'       => (float) $row['cost'],
				'citations'  => isset( $payload['citations'] ) && is_array( $payload['citations'] ) ? $payload['citations'] : array(),
				'debug'      => isset( $payload['debug'] ) && is_array( $payload['debug'] ) ? $payload['debug'] : array(),
			);
		}
		return $list;
	}

	/**
	 * Messages of a session, oldest first.
	 *
	 * @param string $session_id Session.
	 * @param int    $limit      Most rows.
	 * @return array[] id, role, channel, source, text, payload (array), model, provider, tokens_in, tokens_out, cost, created.
	 */
	public static function messages( $session_id, $limit = self::MAX_MESSAGES ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, role, channel, source, text, payload, model, provider, tokens_in, tokens_out, cost, created FROM %i WHERE session_id = %s ORDER BY id ASC LIMIT %d', Schema::messages_table(), self::clean_id( $session_id ), (int) $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row['id']      = (int) $row['id'];
			$row['payload'] = null !== $row['payload'] ? json_decode( $row['payload'], true ) : null;
			foreach ( array( 'tokens_in', 'tokens_out' ) as $int_key ) {
				$row[ $int_key ] = isset( $row[ $int_key ] ) ? (int) $row[ $int_key ] : 0;
			}
			$row['cost'] = isset( $row['cost'] ) ? (float) $row['cost'] : 0.0;
			$list[]      = $row;
		}
		return $list;
	}

	/**
	 * Messages of a session after a message id, oldest first (a transcript that grows while it is
	 * watched).
	 *
	 * @param string $session_id Session.
	 * @param int    $after_id   Last message id already shown (0 for all).
	 * @param int    $limit      Most rows (1 to 500).
	 * @return array[] id, role, channel, source, text, created.
	 */
	public static function messages_after( $session_id, $after_id, $limit = 200 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, role, channel, source, text, created FROM %i WHERE session_id = %s AND id > %d ORDER BY id ASC LIMIT %d', Schema::messages_table(), self::clean_id( $session_id ), max( 0, (int) $after_id ), max( 1, min( self::MAX_MESSAGES, (int) $limit ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row['id'] = (int) $row['id'];
			$list[]    = $row;
		}
		return $list;
	}

	/**
	 * Chat sessions with a message since a time, the most recent first (who is chatting right now).
	 *
	 * Three indexed queries: the sessions in the window (KEY created), their last visitor message, and
	 * each session's total message count (KEY session_id).
	 *
	 * @param string $since   MySQL time (site time, like the created column).
	 * @param int    $limit   Most sessions (1 to 200).
	 * @param string $channel Channel ('' for all).
	 * @return array[] session_id, first_at, last_at, last_id, recent (messages in the window), messages
	 *                 (all), last_user_text, last_user_payload (array|null), last_role.
	 */
	public static function active_sessions( $since, $limit = 50, $channel = 'web' ) {
		global $wpdb;
		$table   = Schema::messages_table();
		$limit   = max( 1, min( 200, (int) $limit ) );
		$channel = sanitize_key( (string) $channel );
		if ( '' !== $channel ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT session_id, MIN(created) AS first_at, MAX(created) AS last_at, MAX(id) AS last_id, COUNT(*) AS recent FROM %i WHERE created >= %s AND channel = %s GROUP BY session_id ORDER BY last_id DESC LIMIT %d', $table, (string) $since, $channel, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT session_id, MIN(created) AS first_at, MAX(created) AS last_at, MAX(id) AS last_id, COUNT(*) AS recent FROM %i WHERE created >= %s GROUP BY session_id ORDER BY last_id DESC LIMIT %d', $table, (string) $since, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id = (string) $row['session_id'];
			if ( '' === $id ) {
				continue;
			}
			$out[ $id ] = array(
				'session_id'        => $id,
				'first_at'          => (string) $row['first_at'],
				'last_at'           => (string) $row['last_at'],
				'last_id'           => (int) $row['last_id'],
				'recent'            => (int) $row['recent'],
				'messages'          => (int) $row['recent'],
				'last_user_text'    => '',
				'last_user_payload' => null,
				'last_role'         => '',
			);
		}
		if ( ! $out ) {
			return array();
		}
		$ids   = array_keys( $out );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		// Totals (the window may hold only the end of a longer chat).
		$counts = $wpdb->get_results( $wpdb->prepare( "SELECT session_id, COUNT(*) AS n FROM %i WHERE session_id IN ({$marks}) GROUP BY session_id", array_merge( array( $table ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built above.
		foreach ( is_array( $counts ) ? $counts : array() as $row ) {
			if ( isset( $out[ (string) $row['session_id'] ] ) ) {
				$out[ (string) $row['session_id'] ]['messages'] = (int) $row['n'];
			}
		}
		// The last message of each session and its last visitor message.
		$last = $wpdb->get_results( $wpdb->prepare( "SELECT m.session_id, m.role, m.text, m.payload FROM %i m JOIN ( SELECT session_id, MAX(id) AS mid FROM %i WHERE session_id IN ({$marks}) AND role = 'user' GROUP BY session_id ) x ON m.id = x.mid", array_merge( array( $table, $table ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- See above: the replacements are one array.
		foreach ( is_array( $last ) ? $last : array() as $row ) {
			$id = (string) $row['session_id'];
			if ( isset( $out[ $id ] ) ) {
				$out[ $id ]['last_user_text']    = (string) $row['text'];
				$out[ $id ]['last_user_payload'] = null !== $row['payload'] ? json_decode( (string) $row['payload'], true ) : null;
			}
		}
		$roles = $wpdb->get_results( $wpdb->prepare( 'SELECT session_id, role FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $table ), wp_list_pluck( array_values( $out ), 'last_id' ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built here.
		foreach ( is_array( $roles ) ? $roles : array() as $row ) {
			if ( isset( $out[ (string) $row['session_id'] ] ) ) {
				$out[ (string) $row['session_id'] ]['last_role'] = (string) $row['role'];
			}
		}
		return array_values( $out );
	}

	/**
	 * Number of messages in a session.
	 *
	 * @param string $session_id Session.
	 * @return int
	 */
	public static function count( $session_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE session_id = %s', Schema::messages_table(), self::clean_id( $session_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Seconds after which a session lock counts as left behind by a request that died.
	 */
	const LOCK_TTL = 30;

	/**
	 * Take the lock that keeps two saves from creating the same session (option wpcs_lock_<md5>, shared
	 * with the hosts' legacy save handler). The value is the time it was taken; a lock older than
	 * LOCK_TTL, or after a wait one without a time (older hosts store '1'), is taken over, so a request
	 * that died between taking and freeing it never blocks the session for good.
	 *
	 * @param string $session_id Session id.
	 * @param bool   $after_wait Whether this caller already waited for the holder.
	 * @return string The lock's option name, or '' when another save holds it.
	 */
	public static function take_lock( $session_id, $after_wait ) {
		$name = 'wpcs_lock_' . md5( (string) $session_id );
		if ( add_option( $name, (string) time(), '', 'no' ) ) {
			return $name;
		}
		$at    = (string) get_option( $name, '' );
		$stale = ctype_digit( $at ) && (int) $at > 1000000000 ? (int) $at < time() - self::LOCK_TTL : $after_wait;
		if ( ! $stale ) {
			return '';
		}
		// Delete, then add: when two requests find the same stale lock, only one add succeeds.
		delete_option( $name );
		return add_option( $name, (string) time(), '', 'no' ) ? $name : '';
	}

	/**
	 * Write the legacy transcript rows for a session from its stored messages.
	 *
	 * @param string $session_id Session.
	 * @param array  $visitor    name, email, phone, source_url, user_agent, rate_key (limit key instead of the IP).
	 * @return int wpbot_user row id, 0 when nothing was saved.
	 */
	public static function save_legacy( $session_id, array $visitor = array() ) {
		global $wpdb;
		$session_id = self::clean_id( $session_id );
		if ( '' === $session_id || ! self::enabled() ) {
			return 0;
		}
		$messages    = self::messages( $session_id );
		$interaction = count(
			array_filter(
				$messages,
				static function ( $m ) {
					return 'user' === $m['role'];
				}
			)
		);
		if ( 0 === $interaction ) {
			return 0;
			// Sessions start when the visitor writes (B4: page loads no longer create sessions).
		}

		$users   = $wpdb->prefix . 'wpbot_user';
		$convs   = $wpdb->prefix . 'wpbot_conversation';
		$wp_user = get_current_user_id();
		$name    = isset( $visitor['name'] ) ? \QuantumCloud\Chatbot\Leads\Leads::real_name( substr( sanitize_text_field( (string) $visitor['name'] ), 0, 100 ) ) : '';
		$email   = isset( $visitor['email'] ) ? sanitize_email( (string) $visitor['email'] ) : '';
		$phone   = isset( $visitor['phone'] ) ? substr( sanitize_text_field( (string) $visitor['phone'] ), 0, 40 ) : '';
		$source  = isset( $visitor['source_url'] ) ? esc_url_raw( (string) $visitor['source_url'] ) : '';
		$agent   = isset( $visitor['user_agent'] ) ? substr( sanitize_text_field( (string) $visitor['user_agent'] ), 0, 500 ) : '';
		if ( '' === $source ) {
			foreach ( $messages as $message ) {
				if ( ! empty( $message['payload']['page_url'] ) ) {
					$source = esc_url_raw( (string) $message['payload']['page_url'] );
					break;
				}
			}
		}
		$html = self::render( $messages, $source );
		if ( $wp_user && ( '' === $name || '' === $email ) ) {
			$user  = wp_get_current_user();
			$name  = '' !== $name ? $name : $user->display_name;
			$email = '' !== $email ? $email : $user->user_email;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, interaction FROM %i WHERE session_id = %s', $users, $session_id ) );
		$lock     = '';
		if ( ! $existing ) {
			// One row per session (reviewer, 30 November 2026): the same lock as the legacy save handler,
			// then a second look, so two saves arriving together never create the session twice.
			$lock = self::take_lock( $session_id, false );
			if ( '' === $lock ) {
				// Another save is creating the row: wait for it, then look again; if there is still no row,
				// that save died or gave up, so take the lock once more instead of dropping this save
				// (reviewer, 30 November 2026: the leave save must not be lost).
				usleep( 300000 );
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, interaction FROM %i WHERE session_id = %s', $users, $session_id ) );
				if ( ! $existing ) {
					usleep( 700000 );
					$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, interaction FROM %i WHERE session_id = %s', $users, $session_id ) );
				}
				if ( ! $existing ) {
					$lock = self::take_lock( $session_id, true );
					if ( '' === $lock ) {
						return 0;
					}
				}
			}
			if ( ! $existing ) {
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, interaction FROM %i WHERE session_id = %s', $users, $session_id ) );
			}
			if ( $existing && '' !== $lock ) {
				delete_option( $lock );
				$lock = '';
			}
		}//end if
		if ( ! $existing ) {
			if ( ! Limiter::hit( 'session', isset( $visitor['rate_key'] ) ? (string) $visitor['rate_key'] : null ) ) {
				delete_option( $lock );
				return 0;
			}
			$wpdb->insert(
				$users,
				array(
					'date'        => current_time( 'mysql' ),
					'name'        => $name,
					'email'       => $email,
					'phone'       => $phone,
					'session_id'  => $session_id,
					'interaction' => $interaction,
					'user_id'     => $wp_user,
				)
			);
			$user_id = (int) $wpdb->insert_id;
			delete_option( $lock );
			if ( ! $user_id ) {
				return 0;
			}
			$wpdb->insert(
				$convs,
				array(
					'user_id'          => $user_id,
					'conversation'     => $html,
					'interaction'      => $interaction,
					'environment_info' => $agent,
				)
			);
			self::after_save( $session_id, $user_id, true );
		} else {
			$user_id = (int) $existing->id;
			$update  = array(
				'date'        => current_time( 'mysql' ),
				'interaction' => $interaction,
			);
			foreach ( array(
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
			) as $field => $value ) {
				if ( '' !== $value ) {
					$update[ $field ] = $value;
					// Never blank out what an earlier save stored.
				}
			}
			$wpdb->update( $users, $update, array( 'id' => $user_id ) );
			$wpdb->update(
				$convs,
				array(
					'conversation' => $html,
					'interaction'  => $interaction,
				),
				array( 'user_id' => $user_id )
			);
			if ( $interaction > (int) $existing->interaction && class_exists( 'QCLD_WPCS_Session_Store' ) && method_exists( 'QCLD_WPCS_Session_Store', 'mark_unread' ) ) {
				\QCLD_WPCS_Session_Store::mark_unread( $user_id );
			}
			self::after_save( $session_id, $user_id, false );
		}//end if
		// phpcs:enable
		return $user_id;
	}

	/**
	 * Notifications and hooks after a save (the legacy add-on's behaviour).
	 *
	 * @param string $session_id Session.
	 * @param int    $user_id    wpbot_user id.
	 * @param bool   $is_new     First save.
	 * @return void
	 */
	private static function after_save( $session_id, $user_id, $is_new ) {
		if ( $is_new && 'checked' === get_option( 'session_email_notification_update' ) && function_exists( 'wpbot_schedule_delayed_session_email_notification' ) ) {
			wpbot_schedule_delayed_session_email_notification( $session_id );
		}

		/**
		 * A chat session was saved.
		 *
		 * @param string $session_id Session.
		 * @param int    $user_id    wpbot_user row id.
		 * @param bool   $is_new     First save.
		 */
		do_action( 'qcld_wpbot_chat/session_saved', $session_id, $user_id, $is_new );
	}

	/**
	 * The visitor's language in a conversation (the last one their messages carried), or ''.
	 *
	 * @param array $messages Messages.
	 * @return string
	 */
	public static function language( array $messages ) {
		$language = '';
		foreach ( $messages as $message ) {
			if ( isset( $message['role'], $message['payload']['language'] ) && 'user' === $message['role'] && is_string( $message['payload']['language'] ) ) {
				$language = \QuantumCloud\Chatbot\Settings\Locale::sanitize( $message['payload']['language'] );
			}
		}
		return $language;
	}

	/**
	 * Legacy transcript HTML (entity-encoded, as qc_wpbot_input_validation() stored it).
	 *
	 * @param array[] $messages   Messages.
	 * @param string  $source_url Page the chat started on.
	 * @return string
	 */
	public static function render( array $messages, $source_url = '' ) {
		$html = '';
		if ( '' !== $source_url ) {
			$html .= '<ul><li class="session_start_url"><span>Source URL: </span><a href="' . esc_url( $source_url ) . '">' . esc_html( $source_url ) . '</a></li></ul>';
		}
		$language = self::language( $messages );
		if ( '' !== $language ) {
			$html .= '<ul><li class="session_language"><span>' . esc_html__( 'Visitor language:', 'chatbot' ) . ' </span>' . esc_html( \QuantumCloud\Chatbot\Settings\Wp_Locales::english_name( $language ) ) . '</li></ul>';
		}
		$html .= '<ul id="wp-chatbot-messages-container" class="wp-chatbot-messages-container">';
		foreach ( $messages as $message ) {
			$class = 'user' === $message['role'] ? 'wp-chat-user-msg' : 'wp-chatbot-msg';
			$time  = '' !== (string) $message['created'] ? mysql2date( get_option( 'time_format', 'g:i a' ), $message['created'] ) : '';
			$html .= '<li class="' . $class . '" data-source="' . esc_attr( (string) $message['source'] ) . '"><div class="wp-chatbot-paragraph">' . self::message_html( (string) $message['text'] ) . '</div>';
			if ( '' !== $time ) {
				$html .= '<span class="wp-chatbot-timestamp">' . esc_html( $time ) . '</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ul>';
		return htmlspecialchars( $html, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Message text as safe HTML (the text escaped; line breaks kept).
	 *
	 * Security: a message is plain or Markdown text (add() keeps HTML as text), so it is escaped,
	 * never run through wp_kses_post(). wp_kses_post() would normalise a value such as "< div ...>"
	 * (which sanitize_textarea_field() leaves untouched because it is not a tag) into a real <div>
	 * and keep its data-* attributes; a reader that allows data-* plus a Bootstrap affix data-api
	 * could then turn data-target into executed script. esc_html() keeps every such value as text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function message_html( $text ) {
		return nl2br( esc_html( $text ) );
	}

	/**
	 * Read a transcript the legacy widget posted (HTML) into messages: role and text.
	 *
	 * A bot bubble that still shows the typing loader ("Carrie is typing...") is no message yet: it
	 * is left out, so the reply that replaces the loader in the same bubble is saved once it is
	 * there. A bubble of buttons only (the start menu, a button row) carries 'menu' => true and its
	 * labels joined by " · ", so viewers can show it as buttons, not as something the bot said.
	 *
	 * @param string $html Transcript HTML (raw or entity-encoded).
	 * @return array[] role, text, and menu for a bubble of buttons.
	 */
	public static function parse_legacy( $html ) {
		$html = (string) $html;
		if ( false === strpos( $html, '<li' ) ) {
			$html = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
		}
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return array();
		}
		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$list = array();
		foreach ( $doc->getElementsByTagName( 'li' ) as $li ) {
			$class = ' ' . $li->getAttribute( 'class' ) . ' ';
			if ( false !== strpos( $class, ' wp-chat-user-msg ' ) || false !== strpos( $class, ' woo-chat-user-msg ' ) ) {
				$role = 'user';
			} elseif ( false !== strpos( $class, ' wp-chatbot-msg ' ) || false !== strpos( $class, ' woo-chatbot-msg ' ) ) {
				$role = 'bot';
			} else {
				continue;
			}
			if ( self::has_class( $li, 'wp-chatbot-comment-loader' ) || false !== strpos( $class, 'comment-loader' ) ) {
				// Still typing: the reply is not in this bubble yet.
				continue;
			}
			$text      = '';
			$paragraph = null;
			foreach ( $li->getElementsByTagName( 'div' ) as $div ) {
				if ( false !== strpos( ' ' . $div->getAttribute( 'class' ) . ' ', ' wp-chatbot-paragraph ' ) ) {
					$paragraph = $div;
					$text      = self::node_text( $div );
					break;
				}
			}
			$labels = 'bot' === $role ? self::button_labels( $paragraph ? $paragraph : $li ) : array();
			if ( $labels ) {
				$list[] = array(
					'role' => $role,
					'text' => implode( ' · ', $labels ),
					'menu' => true,
				);
				continue;
			}
			if ( '' === $text ) {
				// Older transcripts: a lone "Back to Start" button is navigation, and an agent name
				// with "is typing..." is a loader (website session, 30 November: noise in the Inbox).
				if ( 'bot' === $role && self::has_class( $li, 'qcld_back_to_start' ) ) {
					$list[] = array(
						'role' => $role,
						'text' => trim( preg_replace( '/\s+/u', ' ', self::node_text( $li ) ) ),
						'menu' => true,
					);
					continue;
				}
				$text = self::node_text( $li );
				if ( 'bot' === $role && preg_match( '/\bis typing\b\W*$/iu', trim( $text ) ) ) {
					continue;
				}
			}
			$text = self::tidy_text( $text );
			if ( '' !== $text ) {
				$list[] = array(
					'role' => $role,
					'text' => $text,
				);
			}
		}//end foreach
		return $list;
	}

	/**
	 * Transcript text: spaces collapsed within lines, one line per block, no empty lines (pure).
	 *
	 * @param string $text Text read from the widget's HTML.
	 * @return string
	 */
	public static function tidy_text( $text ) {
		$lines = array();
		foreach ( preg_split( '/\n/u', (string) $text ) as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', $line ) );
			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Whether a node is the admin-only debug block (<details class="qcld-wpbot-debug">).
	 *
	 * @param \DOMNode $node Node.
	 * @return bool
	 */
	private static function is_debug_block( \DOMNode $node ) {
		if ( ! $node instanceof \DOMElement ) {
			return false;
		}
		return in_array( 'qcld-wpbot-debug', preg_split( '/\s+/', (string) $node->getAttribute( 'class' ) ), true );
	}

	/**
	 * Whether an element or one of its descendants has a class.
	 *
	 * @param \DOMNode $node  Element.
	 * @param string   $name Class.
	 * @return bool
	 */
	private static function has_class( \DOMNode $node, $name ) {
		if ( ! $node instanceof \DOMElement ) {
			return false;
		}
		foreach ( $node->getElementsByTagName( '*' ) as $el ) {
			if ( false !== strpos( ' ' . $el->getAttribute( 'class' ) . ' ', ' ' . $name . ' ' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The labels of a bubble that holds only buttons: every child is a span, link or button, there
	 * is no text of its own, and at least one child is a WPBot button (class qcld-chatbot-…).
	 * Empty when the bubble says something.
	 *
	 * @param \DOMNode $node Bubble (its paragraph when it has one).
	 * @return string[]
	 */
	private static function button_labels( \DOMNode $node ) {
		$labels = array();
		$wpbot  = false;
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( XML_ELEMENT_NODE !== $child->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( '' !== trim( (string) $child->nodeValue ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					return array();
				}
				continue;
			}
			if ( ! in_array( strtolower( $child->nodeName ), array( 'span', 'a', 'button' ), true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				return array();
			}
			if ( false !== strpos( ' ' . $child->getAttribute( 'class' ) . ' ' . self::inner_classes( $child ), ' qcld-chatbot-' ) ) {
				$wpbot = true;
			}
			$label = trim( preg_replace( '/\s+/u', ' ', self::node_text( $child ) ) );
			if ( '' !== $label ) {
				$labels[] = $label;
			}
		}
		return $wpbot ? $labels : array();
	}

	/**
	 * The classes of an element's descendants, space separated (a link that wraps a WPBot button).
	 *
	 * @param \DOMElement $el Element.
	 * @return string
	 */
	private static function inner_classes( \DOMElement $el ) {
		$out = '';
		foreach ( $el->getElementsByTagName( '*' ) as $inner ) {
			$out .= ' ' . $inner->getAttribute( 'class' );
		}
		return $out . ' ';
	}

	/**
	 * Text of a node with a separator between adjacent elements, so start-menu buttons
	 * (`<span>FAQ</span><span>Site Search</span>`) do not run together as "FAQSite Search"
	 * when a transcript is flattened to text (QA B9, 18 November 2026). A space is added only
	 * between two consecutive element siblings with no text between them, so inline formatting
	 * inside a sentence ("Hello <b>world</b>.") is left unchanged. The caller collapses runs of
	 * whitespace to a single space.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private static function node_text( \DOMNode $node ) {
		$text    = '';
		$prev_el = false;
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( XML_ELEMENT_NODE === $child->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				// The admin-only debug block (model, tokens, cost) is not part of the visitor's
				// transcript (session review, 30 November 2026).
				if ( self::is_debug_block( $child ) ) {
					continue;
				}
				$tag = strtolower( $child->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( 'br' === $tag ) {
					$text   .= "\n";
					$prev_el = false;
					continue;
				}
				// Block elements (a list of links, paragraphs) keep their own lines, so related page
				// titles do not run together in a saved transcript.
				$block = in_array( $tag, array( 'p', 'li', 'div', 'ul', 'ol', 'tr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true );
				if ( $block ) {
					$text .= "\n";
				} elseif ( $prev_el ) {
					$text .= ' ';
				}
				$text   .= self::node_text( $child );
				$prev_el = true;
				if ( $block ) {
					$text   .= "\n";
					$prev_el = false;
				}
			} else {
				$value = (string) $child->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$text .= $value;
				if ( '' !== trim( $value ) ) {
					$prev_el = false;
				}
			}//end if
		}//end foreach
		return $text;
	}

	/**
	 * Store the messages of a posted legacy transcript that are not stored yet.
	 *
	 * @param string $session_id Session.
	 * @param string $html       Transcript.
	 * @return int Messages added.
	 */
	public static function sync_legacy( $session_id, $html ) {
		$parsed = self::parse_legacy( $html );
		$stored = self::count( $session_id );
		$added  = 0;
		foreach ( array_slice( $parsed, $stored ) as $message ) {
			$extra = array( 'source' => empty( $message['menu'] ) ? 'legacy' : 'menu' );
			// A reply the engine gave through the legacy widget (Legacy\Ai_Bridge): keep its model, cost and debug view.
			$meta = 'bot' === $message['role'] ? \QuantumCloud\Chatbot\Legacy\Ai_Bridge::claim( $session_id, $message['text'] ) : null;
			if ( $meta ) {
				$extra = array(
					'source'     => 'ai',
					'provider'   => $meta['provider'],
					'model'      => $meta['model'],
					'tokens_in'  => $meta['tokens_in'],
					'tokens_out' => $meta['tokens_out'],
					'cost'       => $meta['cost'],
					'payload'    => $meta['payload'],
				);
			}
			if ( self::add( $session_id, $message['role'], $message['text'], $extra ) ) {
				++$added;
			}
		}
		return $added;
	}

	/**
	 * Session id as stored: letters, digits, _ - . : and at most 128 characters.
	 *
	 * @param string $session_id Raw id.
	 * @return string
	 */
	public static function clean_id( $session_id ) {
		return substr( preg_replace( '/[^A-Za-z0-9_\-.:]/', '', (string) $session_id ), 0, 128 );
	}

	/**
	 * Delete the messages of sessions (privacy eraser, session deletion).
	 *
	 * @param string[] $session_ids Sessions.
	 * @return int Rows deleted.
	 */
	public static function delete( array $session_ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( array( __CLASS__, 'clean_id' ), $session_ids ), 'strlen' ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE session_id IN ({$in})", array_merge( array( Schema::messages_table() ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	}
}
