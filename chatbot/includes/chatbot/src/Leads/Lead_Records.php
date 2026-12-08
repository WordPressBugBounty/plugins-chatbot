<?php
/**
 * What the chat knows about a lead (lead capture plan, rule 8): name, email status (valid, risky,
 * verified), where in the chat it came from and the consent, one row per email address. Sessions, live
 * chat and User Data show it through qcld_wpbot_chat_lead_info(); nothing else queries the table.
 *
 * Table {prefix}qcld_wpbot_chat_leads (migration option qcld_wpbot_chat_leads_db_version, forward-only,
 * safe to run twice). The privacy eraser removes a person's row with their sessions.
 *
 * Version 3 adds `notes` (JSON list): readable notes on the lead, such as the products an AI Action
 * showed (owner, 6 December 2026). The badges on User Data and Sessions show the latest one.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Lead records.
 */
final class Lead_Records {

	const VERSION = 3;
	const OPTION  = 'qcld_wpbot_chat_leads_db_version';

	/**
	 * The table version that holds a row per address (everything but notes works from it).
	 */
	const BASE_VERSION = 2;

	/**
	 * The table version that adds the notes column.
	 */
	const NOTES_VERSION = 3;

	/**
	 * Notes kept per lead (the oldest go first), and products per note.
	 */
	const NOTES_MAX    = 10;
	const PRODUCTS_MAX = 12;

	/**
	 * Status order: a better-known status is never replaced by a weaker one.
	 */
	const RANK = array(
		''         => 0,
		'risky'    => 1,
		'valid'    => 2,
		'verified' => 3,
	);

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 6 );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		// The hosts' unsubscribe (the chat's "unsubscribe" command and form): no longer "Subscribed".
		add_action( 'qcld_mailing_list_unsubscription_by_user', array( __CLASS__, 'unsubscribed' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the hosts' hook.
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'qcld_wpbot_chat_leads';
	}

	/**
	 * Create the table once.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  email_hash char(64) NOT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(100) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT '',
  source varchar(40) NOT NULL DEFAULT '',
  consent varchar(20) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT '',
  consent_at datetime NULL,
  consent_url varchar(255) NOT NULL DEFAULT '',
  consent_text varchar(500) NOT NULL DEFAULT '',
  notes longtext NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (email_hash)
) {$charset};"
		);
		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * Merge what is known (pure): an existing name, source and stronger status stay; marketing consent
	 * is never downgraded.
	 *
	 * @param array $old Stored row (may be empty).
	 * @param array $fresh name, status, source, consent, channel.
	 * @return array
	 */
	public static function merge( array $old, array $fresh ) {
		$status_old = isset( $old['status'] ) ? (string) $old['status'] : '';
		$status_new = isset( $fresh['status'] ) && isset( self::RANK[ $fresh['status'] ] ) ? (string) $fresh['status'] : '';
		$rank_old   = isset( self::RANK[ $status_old ] ) ? self::RANK[ $status_old ] : 0;
		return array(
			'name'    => ! empty( $old['name'] ) ? (string) $old['name'] : ( isset( $fresh['name'] ) ? (string) $fresh['name'] : '' ),
			'status'  => self::RANK[ $status_new ] > $rank_old ? $status_new : $status_old,
			'source'  => ! empty( $old['source'] ) ? (string) $old['source'] : ( isset( $fresh['source'] ) ? (string) $fresh['source'] : '' ),
			'consent' => self::merge_consent( isset( $old['consent'] ) ? (string) $old['consent'] : '', isset( $fresh['consent'] ) ? (string) $fresh['consent'] : '' ),
			'channel' => ! empty( $old['channel'] ) ? (string) $old['channel'] : ( isset( $fresh['channel'] ) ? (string) $fresh['channel'] : '' ),
		);
	}

	/**
	 * Consent after a new event (pure): a new opt-in is "marketing", an unsubscribe "unsubscribed"; a
	 * contact lead never downgrades an earlier opt-in or unsubscribe.
	 *
	 * @param string $old   Stored consent.
	 * @param string $fresh New consent ('' when the event says nothing).
	 * @return string
	 */
	public static function merge_consent( $old, $fresh ) {
		if ( 'marketing' === $fresh || 'unsubscribed' === $fresh ) {
			return $fresh;
		}
		if ( 'marketing' === $old || 'unsubscribed' === $old ) {
			return $old;
		}
		return '' !== $fresh ? $fresh : $old;
	}

	/**
	 * The hosts' unsubscribe.
	 *
	 * @param string $email Address.
	 * @return void
	 */
	public static function unsubscribed( $email ) {
		self::record( (string) $email, array( 'consent' => 'unsubscribed' ) );
	}

	/**
	 * Store what the chat learned about an address.
	 *
	 * @param string $email Email.
	 * @param array  $data  name, status, source, consent, channel.
	 * @return void
	 */
	public static function record( $email, array $data ) {
		global $wpdb;
		$email = strtolower( trim( (string) $email ) );
		if ( ! is_object( $wpdb ) || '' === $email || ! is_email( $email ) || (int) get_option( self::OPTION, 0 ) < self::BASE_VERSION ) {
			return;
		}
		$hash   = hash( 'sha256', $email );
		$old    = self::row( $hash );
		$merged = self::merge( $old ? $old : array(), $data );
		// Proof of a newsletter opt-in (reviewer, round 2): when, on which page and the exact text shown.
		$proof = array(
			'consent_at'   => $old && ! empty( $old['consent_at'] ) ? $old['consent_at'] : null,
			'consent_url'  => $old && isset( $old['consent_url'] ) ? (string) $old['consent_url'] : '',
			'consent_text' => $old && isset( $old['consent_text'] ) ? (string) $old['consent_text'] : '',
		);
		if ( isset( $data['consent'] ) && 'marketing' === $data['consent'] && ! empty( $data['proof'] ) && is_array( $data['proof'] ) ) {
			$proof = array(
				'consent_at'   => gmdate( 'Y-m-d H:i:s' ),
				'consent_url'  => isset( $data['proof']['url'] ) ? substr( esc_url_raw( (string) $data['proof']['url'] ), 0, 255 ) : '',
				'consent_text' => isset( $data['proof']['text'] ) ? substr( sanitize_text_field( (string) $data['proof']['text'] ), 0, 500 ) : '',
			);
		}
		if ( self::has_notes() ) {
			// REPLACE writes the whole row: the notes already there stay.
			$proof['notes'] = $old && isset( $old['notes'] ) ? $old['notes'] : null;
		}
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array_merge(
				$merged,
				$proof,
				array(
					'email_hash' => $hash,
					'email'      => $email,
					'updated_at' => current_time( 'mysql', true ),
				)
			)
		);
	}

	/**
	 * A stored row by hash.
	 *
	 * @param string $hash Email hash.
	 * @return array|null
	 */
	private static function row( $hash ) {
		global $wpdb;
		$columns = 'name, status, source, consent, channel, consent_at, consent_url, consent_text' . ( self::has_notes() ? ', notes' : '' );
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $columns . ' FROM %i WHERE email_hash = %s', self::table(), $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fixed column list.
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Whether the table has the notes column (migration 3 ran).
	 *
	 * @return bool
	 */
	private static function has_notes() {
		return (int) get_option( self::OPTION, 0 ) >= self::NOTES_VERSION;
	}

	/**
	 * Notes stored as JSON, as a list (pure).
	 *
	 * @param mixed $raw Stored value.
	 * @return array[] Each: type, at (UTC), items[ title, url ].
	 */
	public static function decode_notes( $raw ) {
		$list = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * Products shown to the visitor, cleaned (pure): id, title, url, price; entries without a title
	 * go; at most PRODUCTS_MAX.
	 *
	 * @param mixed $products List of { id, title, url, price }.
	 * @return array[]
	 */
	public static function clean_products( $products ) {
		$out = array();
		foreach ( is_array( $products ) ? $products : array() as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}
			$title = isset( $product['title'] ) && is_scalar( $product['title'] ) ? sanitize_text_field( (string) $product['title'] ) : '';
			if ( '' === $title ) {
				continue;
			}
			$out[] = array(
				'id'    => isset( $product['id'] ) ? absint( $product['id'] ) : 0,
				'title' => $title,
				'url'   => isset( $product['url'] ) && is_scalar( $product['url'] ) ? esc_url_raw( (string) $product['url'] ) : '',
				'price' => isset( $product['price'] ) && is_scalar( $product['price'] ) ? sanitize_text_field( (string) $product['price'] ) : '',
			);
			if ( count( $out ) >= self::PRODUCTS_MAX ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Add a "Products shown" note to a lead that is already recorded (an AI Action with product
	 * picks). Nothing happens for an address the chat has not recorded, or with no products.
	 *
	 * @param string $email    Lead's address.
	 * @param array  $products List of { id, title, url, price } (the products_shown step data).
	 * @return bool Whether the note was written.
	 */
	public static function add_products_note( $email, array $products ) {
		global $wpdb;
		$email    = strtolower( trim( (string) $email ) );
		$products = self::clean_products( $products );
		if ( ! $products || ! is_object( $wpdb ) || '' === $email || ! is_email( $email ) || ! self::has_notes() ) {
			return false;
		}
		$hash = hash( 'sha256', $email );
		$old  = self::row( $hash );
		if ( ! $old ) {
			return false;
		}
		$notes = self::decode_notes( isset( $old['notes'] ) ? $old['notes'] : '' );
		$items = array_map(
			static function ( $product ) {
				return array(
					'title' => $product['title'],
					'url'   => $product['url'],
				);
			},
			$products
		);
		$last  = $notes ? end( $notes ) : array();
		if ( isset( $last['type'], $last['items'] ) && 'products_shown' === $last['type'] && $last['items'] === $items ) {
			// The same Action sent again (the AI repeating itself): the note is already there.
			return true;
		}
		$notes[] = array(
			'type'  => 'products_shown',
			'at'    => gmdate( 'Y-m-d H:i:s' ),
			'items' => $items,
		);
		$notes   = array_slice( $notes, -self::NOTES_MAX );
		return false !== $wpdb->update( self::table(), array( 'notes' => wp_json_encode( $notes ) ), array( 'email_hash' => $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A note as one readable line of escaped HTML: "Products shown: <a>Name</a>, …" (pure).
	 *
	 * @param array $note Note (type, items).
	 * @return string
	 */
	public static function note_html( array $note ) {
		if ( ! isset( $note['type'] ) || 'products_shown' !== $note['type'] || empty( $note['items'] ) || ! is_array( $note['items'] ) ) {
			return '';
		}
		$links = array();
		foreach ( $note['items'] as $item ) {
			$title = is_array( $item ) && isset( $item['title'] ) ? (string) $item['title'] : '';
			$url   = is_array( $item ) && isset( $item['url'] ) ? (string) $item['url'] : '';
			if ( '' === $title ) {
				continue;
			}
			$links[] = preg_match( '#^https?://#i', $url ) ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '</a>' : esc_html( $title );
		}
		if ( ! $links ) {
			return '';
		}
		return '<span class="qcld-lead-note is-products">' . esc_html__( 'Products shown:', 'chatbot' ) . ' ' . implode( ', ', $links ) . '</span>';
	}

	/**
	 * What the chat knows about an address: name, status, source, consent, channel ('' each when unknown).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function get( $email ) {
		$empty = array(
			'name'         => '',
			'status'       => '',
			'source'       => '',
			'consent'      => '',
			'channel'      => '',
			'consent_at'   => '',
			'consent_url'  => '',
			'consent_text' => '',
			'notes'        => array(),
		);
		$email = strtolower( trim( (string) $email ) );
		if ( '' === $email || (int) get_option( self::OPTION, 0 ) < self::BASE_VERSION ) {
			return $empty;
		}
		$row = self::row( hash( 'sha256', $email ) );
		if ( ! $row ) {
			return $empty;
		}
		$row          = array_map( 'strval', array_diff_key( $row, array( 'notes' => true ) ) ) + array( 'notes' => isset( $row['notes'] ) ? $row['notes'] : '' );
		$row['notes'] = self::decode_notes( $row['notes'] );
		return array_merge( $empty, $row );
	}

	/**
	 * Words for a status and a source, for badges (pure).
	 *
	 * @param string $status valid | risky | verified.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'valid'    => __( 'Email: valid', 'chatbot' ),
			'risky'    => __( 'Email: risky', 'chatbot' ),
			'verified' => __( 'Email: verified', 'chatbot' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
	}

	/**
	 * A small badge row for admin screens (escaped HTML; '' when nothing is known).
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function badges( $email ) {
		$info = self::get( $email );
		$out  = '';
		if ( '' !== $info['status'] ) {
			$tip  = 'risky' === $info['status'] ? __( 'A temporary, role or unconfirmed address: kept as a contact, not emailed by campaigns.', 'chatbot' ) : '';
			$out .= '<span class="qcld-lead-badge is-' . esc_attr( $info['status'] ) . '"' . ( '' !== $tip ? ' title="' . esc_attr( $tip ) . '"' : '' ) . '>' . esc_html( self::status_label( $info['status'] ) ) . '</span> ';
		}
		if ( '' !== $info['source'] ) {
			/* translators: %s: where in the chat the lead came from. */
			$out .= '<span class="qcld-lead-badge is-source">' . esc_html( sprintf( __( 'From: %s', 'chatbot' ), self::source_label( $info['source'] ) ) ) . '</span> ';
		}
		if ( 'marketing' === $info['consent'] ) {
			$out .= '<span class="qcld-lead-badge is-consent">' . esc_html__( 'Subscribed', 'chatbot' ) . '</span>';
		}
		// The latest note (the products an AI Action showed), readable with links.
		$notes = $info['notes'];
		$note  = $notes ? self::note_html( (array) end( $notes ) ) : '';
		if ( '' !== $note ) {
			$out = trim( $out ) . ' ' . $note;
		}
		$out = trim( $out );
		// The badge styles, once per page (host screens do not load the module's admin stylesheet).
		static $styled = false;
		if ( '' !== $out && ! $styled ) {
			$styled = true;
			// Scoped and strong enough for the admin theme's table styles (website session, 30 November).
			$out = '<style>span.qcld-lead-badge{display:inline-block!important;margin:2px 4px 2px 0;padding:1px 8px!important;border-radius:999px!important;font-size:11px;line-height:18px;background:var(--wpb-soft,#f2f2ef)!important;color:var(--wpb-muted,#6d6d68)!important;white-space:nowrap}span.qcld-lead-badge.is-valid,span.qcld-lead-badge.is-verified{background:var(--wpb-ok-bg,#e7f6ec)!important;color:var(--wpb-ok-text,#166534)!important}span.qcld-lead-badge.is-risky{background:var(--wpb-err-bg,#fdf0e6)!important;color:var(--wpb-err-text,#9a3412)!important}span.qcld-lead-note{display:block;margin:2px 0;font-size:12px;color:var(--wpb-muted,#6d6d68)}</style>' . $out;
		}
		return $out;
	}

	/**
	 * Words for where a lead came from (pure).
	 *
	 * @param string $source Source key.
	 * @return string
	 */
	public static function source_label( $source ) {
		$labels = array(
			'greeting'     => __( 'the greeting', 'chatbot' ),
			'after_help'   => __( 'asked after the bot helped', 'chatbot' ),
			'chat_form'    => __( 'the form before the chat', 'chatbot' ),
			'visitor'      => __( 'the visitor asked to be contacted', 'chatbot' ),
			'email_answer' => __( 'Email me this answer', 'chatbot' ),
			'transcript'   => __( 'a copy of the chat', 'chatbot' ),
			'thumbs_up'    => __( 'the thumbs-up coupon', 'chatbot' ),
			'exit_survey'  => __( 'the exit survey', 'chatbot' ),
			'subscription' => __( 'subscribed in the chat', 'chatbot' ),
			'callback'     => __( 'a call back request', 'chatbot' ),
			'send_email'   => __( 'Send us email', 'chatbot' ),
			'ai_action'    => __( 'an AI Action', 'chatbot' ),
			'form'         => __( 'a conversational form', 'chatbot' ),
			'store'        => __( 'the shop (back in stock or cart)', 'chatbot' ),
			'logged_in'    => __( 'a logged-in account', 'chatbot' ),
			'chat_message' => __( 'typed in a chat message', 'chatbot' ),
		);
		return isset( $labels[ $source ] ) ? $labels[ $source ] : str_replace( '_', ' ', (string) $source );
	}

	/**
	 * Privacy exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters['qcld-wpbot-chat-leads'] = array(
			'exporter_friendly_name' => __( 'WPBot chat lead details', 'chatbot' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Export a person's row.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (one page holds all).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page.
		$info = self::get( $email );
		$data = array();
		foreach ( array(
			'name'         => __( 'Name', 'chatbot' ),
			'status'       => __( 'Email status', 'chatbot' ),
			'source'       => __( 'Where it came from', 'chatbot' ),
			'consent'      => __( 'Consent', 'chatbot' ),
			'consent_at'   => __( 'Consent given (UTC)', 'chatbot' ),
			'consent_url'  => __( 'Consent page', 'chatbot' ),
			'consent_text' => __( 'Consent text shown', 'chatbot' ),
		) as $key => $label ) {
			if ( '' !== (string) $info[ $key ] ) {
				$data[] = array(
					'name'  => $label,
					'value' => (string) $info[ $key ],
				);
			}
		}
		foreach ( $info['notes'] as $note ) {
			$line = wp_strip_all_tags( self::note_html( (array) $note ) );
			if ( '' !== $line ) {
				$data[] = array(
					'name'  => __( 'Note', 'chatbot' ),
					'value' => $line,
				);
			}
		}
		return array(
			'data' => $data ? array(
				array(
					'group_id'    => 'qcld-wpbot-chat-leads',
					'group_label' => __( 'Chat lead details', 'chatbot' ),
					'item_id'     => 'qcld-wpbot-chat-lead',
					'data'        => $data,
				),
			) : array(),
			'done' => true,
		);
	}

	/**
	 * Privacy eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers['qcld-wpbot-chat-leads'] = array(
			'eraser_friendly_name' => __( 'WPBot chat lead details', 'chatbot' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Erase a person's row.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (one page holds all).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page.
		global $wpdb;
		$removed = 0;
		if ( is_object( $wpdb ) && (int) get_option( self::OPTION, 0 ) >= self::BASE_VERSION ) {
			$removed = (int) $wpdb->delete( self::table(), array( 'email_hash' => hash( 'sha256', strtolower( trim( (string) $email ) ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
