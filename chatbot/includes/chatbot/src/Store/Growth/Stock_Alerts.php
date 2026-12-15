<?php
/**
 * Back-in-stock alerts (every edition; moved from WPBot Pro 0.79): a visitor leaves an email with
 * consent for an out-of-stock product; when WooCommerce sets the product (or one of its variations)
 * back to "in stock", one email goes out with an unsubscribe link. Other stores announce a restock
 * on qcld_wpbot_chat/stock_back (or WPBot Pro's older qcld_wpbot_chat_pro/stock_back).
 *
 * Owner, 13 December 2026: the address is used only for that email (it never reaches a contact or
 * marketing list), and a request ends after 180 days.
 *
 * Lifecycle: waiting → sent | unsubscribed | expired (180 days). A new signup after "sent" waits
 * again. Rows are kept a year after they end, then deleted (daily).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Store_Service;
use QuantumCloud\Chatbot\Visitor\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Stock alerts.
 */
final class Stock_Alerts {

	/**
	 * Emails per batch.
	 */
	const BATCH = 50;

	/**
	 * Follow-up batch event.
	 */
	const CRON = 'qcld_wpbot_chat_stock_alerts_send';

	/**
	 * Daily clean-up event.
	 */
	const PRUNE = 'qcld_wpbot_chat_stock_alerts_prune';

	/**
	 * Days a signup waits.
	 */
	const WAIT_DAYS = 180;

	/**
	 * Statuses.
	 */
	const STATUSES = array( 'waiting', 'sent', 'unsubscribed', 'expired' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_stock_status' ), 20, 2 );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'on_variation_stock_status' ), 20, 2 );
		add_action( 'qcld_wpbot_chat/stock_back', array( __CLASS__, 'notify' ) );
		add_action( 'qcld_wpbot_chat_pro/stock_back', array( __CLASS__, 'notify' ) );
		add_action( self::CRON, array( __CLASS__, 'notify' ) );
		add_action( self::PRUNE, array( __CLASS__, 'prune' ) );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::PRUNE ) ) {
			wp_schedule_event( time() + 4 * HOUR_IN_SECONDS, 'daily', self::PRUNE );
		}
	}

	/**
	 * The oldest signup time that still waits (pure).
	 *
	 * @param int $now Now.
	 * @return string GMT datetime.
	 */
	public static function cutoff( $now ) {
		return gmdate( 'Y-m-d H:i:s', (int) $now - self::WAIT_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * The next status after an event (pure).
	 *
	 * @param string $status Current status ('' = no row yet).
	 * @param string $event  signup | notify | unsubscribe | expire.
	 * @return string The new status ('' = no change allowed).
	 */
	public static function transition( $status, $event ) {
		switch ( $event ) {
			case 'signup':
				// An unsubscribe is kept until the person signs up again with consent.
				return 'waiting' === $status ? '' : 'waiting';
			case 'notify':
				return 'waiting' === $status ? 'sent' : '';
			case 'unsubscribe':
				return in_array( $status, array( 'waiting', 'sent' ), true ) ? 'unsubscribed' : '';
			case 'expire':
				return 'waiting' === $status ? 'expired' : '';
		}
		return '';
	}

	/**
	 * Checks a signup before it is stored (pure).
	 *
	 * @param array $s email (sanitized), consent (bool), product (shape or null).
	 * @return string '' when valid, else: product, in_stock, email, consent.
	 */
	public static function check( array $s ) {
		if ( empty( $s['product'] ) ) {
			return 'product';
		}
		if ( ! empty( $s['product']['in_stock'] ) ) {
			return 'in_stock';
		}
		if ( empty( $s['email'] ) || ! is_email( $s['email'] ) ) {
			return 'email';
		}
		if ( empty( $s['consent'] ) ) {
			return 'consent';
		}
		return '';
	}

	/**
	 * A visible product of the chat's stores.
	 *
	 * @param int $id Product id.
	 * @return array|null
	 */
	public static function product( $id ) {
		foreach ( Store_Service::catalogs() as $catalog ) {
			$p = $catalog->product( (int) $id );
			if ( $p ) {
				return $p;
			}
		}
		return null;
	}

	/**
	 * Stores a signup.
	 *
	 * @param int    $product_id Product.
	 * @param string $email      Email.
	 * @param bool   $consent    Consent ticked.
	 * @return string '' when stored, else the check() reason or "exists".
	 */
	public static function signup( $product_id, $email, $consent ) {
		global $wpdb;
		$email   = sanitize_email( (string) $email );
		$product = self::product( (int) $product_id );
		$reason  = self::check(
			array(
				'email'   => $email,
				'consent' => (bool) $consent,
				'product' => $product,
			)
		);
		if ( '' !== $reason ) {
			return $reason;
		}
		Schema::maybe_install();
		$hash  = class_exists( Visitor::class ) ? Visitor::email_hash( $email ) : hash_hmac( 'sha256', 'email|' . strtolower( $email ), wp_salt( 'auth' ) );
		$table = Schema::alerts();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE product_id = %d AND email_hash = %s", (int) $product['id'], $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$next  = self::transition( $row ? (string) $row['status'] : '', 'signup' );
		if ( '' === $next ) {
			return 'exists';
		}
		$data = array(
			'product_id'  => (int) $product['id'],
			'store'       => (string) $product['store'],
			'email'       => $email,
			'email_hash'  => $hash,
			'visitor_key' => class_exists( Visitor::class ) ? (string) Visitor::key( true ) : '',
			'user_id'     => get_current_user_id(),
			'status'      => $next,
			'locale'      => function_exists( 'determine_locale' ) ? substr( (string) determine_locale(), 0, 20 ) : '',
			'created_at'  => current_time( 'mysql', true ),
			'notified_at' => null,
		);
		if ( $row ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		/**
		 * A back-in-stock signup was stored (counts only: no personal data is passed). The address is
		 * used for the back-in-stock email only (owner, 13 December 2026), so it is not sent to lead
		 * capture or any marketing list.
		 *
		 * @param int    $product_id Product.
		 * @param string $store      Store.
		 */
		do_action( 'qcld_wpbot_chat/stock_alert_signup', (int) $product['id'], (string) $product['store'] );
		/** WPBot Pro's older name of the same action. */
		do_action( 'qcld_wpbot_chat_pro/stock_alert_signup', (int) $product['id'], (string) $product['store'] );
		return '';
	}

	/**
	 * WooCommerce set a product's stock status.
	 *
	 * @param int    $product_id Product.
	 * @param string $status     Status.
	 * @return void
	 */
	public static function on_stock_status( $product_id, $status ) {
		if ( 'instock' === $status ) {
			self::notify( (int) $product_id );
		}
	}

	/**
	 * A variation is back: signups are on the parent product.
	 *
	 * @param int    $variation_id Variation.
	 * @param string $status       Status.
	 * @return void
	 */
	public static function on_variation_stock_status( $variation_id, $status ) {
		if ( 'instock' !== $status ) {
			return;
		}
		$parent = (int) wp_get_post_parent_id( (int) $variation_id );
		if ( $parent ) {
			self::notify( $parent );
		}
	}

	/**
	 * Emails the waiting signups of a product (a batch; the rest a minute later).
	 *
	 * @param int $product_id Product.
	 * @return int Emails sent.
	 */
	public static function notify( $product_id ) {
		global $wpdb;
		$product_id = (int) $product_id;
		if ( ! $product_id || ! Schema::installed() ) {
			return 0;
		}
		$table = Schema::alerts();
		// Requests older than 180 days have ended, even before the daily clean-up marks them.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d AND status = 'waiting' AND created_at >= %s ORDER BY id LIMIT %d", $product_id, self::cutoff( time() ), self::BATCH + 1 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $rows ) {
			return 0;
		}
		$product = self::product( $product_id );
		if ( ! $product || empty( $product['in_stock'] ) ) {
			return 0;
		}
		$more = count( $rows ) > self::BATCH;
		$sent = 0;
		foreach ( array_slice( $rows, 0, self::BATCH ) as $row ) {
			// Claimed first, so a slow mail server never sends the same alert twice; only the request
			// that changed the row sends (two restocks at once, from cron and a REST stock sync, both
			// read the row as waiting, but only one of them can move it to sent).
			$claimed = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'status'      => self::transition( 'waiting', 'notify' ),
					'notified_at' => current_time( 'mysql', true ),
				),
				array(
					'id'     => (int) $row['id'],
					'status' => 'waiting',
				)
			);
			if ( 1 === (int) $claimed && self::email( $row, $product ) ) {
				++$sent;
			}
		}
		if ( $more && function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON, array( $product_id ) );
		}
		return $sent;
	}

	/**
	 * The back-in-stock email.
	 *
	 * @param array $row     Signup.
	 * @param array $product Product.
	 * @return bool
	 */
	public static function email( array $row, array $product ) {
		$switched = ! empty( $row['locale'] ) && function_exists( 'switch_to_locale' ) && switch_to_locale( (string) $row['locale'] );
		$subject  = sprintf(
			/* translators: %s: product name. */
			__( '%s is back in stock', 'chatbot' ),
			$product['title']
		);
		$ok = Mailer::send(
			(string) $row['email'],
			$subject,
			array(
				'paragraphs'  => array(
					sprintf(
						/* translators: %s: product name. */
						__( 'Good news: %s is back in stock. Stock can run out again, so this is the only email we send about it.', 'chatbot' ),
						$product['title']
					),
				),
				'products'    => array( $product ),
				'button'      => __( 'View the product', 'chatbot' ),
				'url'         => (string) $product['url'],
				'why'         => __( 'You asked us to email you when this product is back in stock.', 'chatbot' ),
				'unsubscribe' => Mailer::unsubscribe_url( 'stock', (string) (int) $row['id'] ),
			)
		);
		if ( $switched ) {
			restore_previous_locale();
		}
		return $ok;
	}

	/**
	 * Stops an alert.
	 *
	 * @param int $id Alert.
	 * @return void
	 */
	public static function unsubscribe( $id ) {
		global $wpdb;
		if ( ! Schema::installed() ) {
			return;
		}
		$table  = Schema::alerts();
		$status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$next   = self::transition( $status, 'unsubscribe' );
		if ( '' !== $next ) {
			$wpdb->update( $table, array( 'status' => $next ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Daily: signups waiting for 180 days expire; ended rows go after a year.
	 *
	 * @return void
	 */
	public static function prune() {
		global $wpdb;
		if ( ! Schema::installed() ) {
			return;
		}
		$table = Schema::alerts();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'expired' WHERE status = 'waiting' AND created_at < %s", self::cutoff( time() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status <> 'waiting' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 365 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Waiting signups per product (owner view, planner demand signal).
	 *
	 * @param int $limit Rows.
	 * @return array[] product_id, waiting.
	 */
	public static function waiting( $limit = 10 ) {
		global $wpdb;
		if ( ! Schema::installed() ) {
			return array();
		}
		$table = Schema::alerts();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, COUNT(*) AS waiting FROM {$table} WHERE status = 'waiting' GROUP BY product_id ORDER BY waiting DESC LIMIT %d", max( 1, (int) $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The latest requests for the admin list (Growth_Admin shows the full email: the owner needs it to
	 * answer the customer; the screen needs manage_options).
	 *
	 * @param int $limit Rows.
	 * @return array[] id, product_id, email, status, created_at, notified_at.
	 */
	public static function recent( $limit = 20 ) {
		global $wpdb;
		if ( ! Schema::installed() ) {
			return array();
		}
		$table = Schema::alerts();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, product_id, email, status, created_at, notified_at FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, (int) $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Requests per status.
	 *
	 * @return array<string,int>
	 */
	public static function counts() {
		global $wpdb;
		$out = array_fill_keys( self::STATUSES, 0 );
		if ( ! Schema::installed() ) {
			return $out;
		}
		$table = Schema::alerts();
		$rows  = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( isset( $out[ $r['status'] ] ) ) {
				$out[ $r['status'] ] = (int) $r['n'];
			}
		}
		return $out;
	}
}
