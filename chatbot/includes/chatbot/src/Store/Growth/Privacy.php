<?php
/**
 * Personal data export and erase of the store emails (moved from WPBot Pro 0.79, same exporter and
 * eraser id, qcld-wpbot-chat-growth): back-in-stock requests and the unsubscribe list, found by the
 * email's hash. WPBot Pro adds its retention messages through qcld_wpbot_chat/growth_privacy_items
 * and qcld_wpbot_chat/growth_privacy_erase.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Visitor\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Growth privacy.
 */
final class Privacy {

	/**
	 * Exporter and eraser id.
	 */
	const ID = 'qcld-wpbot-chat-growth';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters             = (array) $exporters;
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Chatbot back-in-stock alerts and reminders', 'chatbot' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers             = (array) $erasers;
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Chatbot back-in-stock alerts and reminders', 'chatbot' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * The email's hash (as stored in the tables).
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function hash( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( '' === $email ) {
			return '';
		}
		return class_exists( Visitor::class ) ? Visitor::email_hash( $email ) : hash_hmac( 'sha256', 'email|' . $email, wp_salt( 'auth' ) );
	}

	/**
	 * Export items of back-in-stock requests and the unsubscribe (pure apart from translation).
	 *
	 * @param array[] $alerts Request rows.
	 * @param bool    $unsub  On the unsubscribe list.
	 * @return array[]
	 */
	public static function items( array $alerts, $unsub ) {
		$items = array();
		foreach ( $alerts as $r ) {
			$items[] = array(
				'group_id'    => 'qcld-wpbot-chat-stock-alerts',
				'group_label' => __( 'Back-in-stock alerts', 'chatbot' ),
				'item_id'     => 'stock-alert-' . (int) $r['id'],
				'data'        => array(
					array(
						'name'  => __( 'Product', 'chatbot' ),
						'value' => (string) (int) $r['product_id'],
					),
					array(
						'name'  => __( 'Email', 'chatbot' ),
						'value' => (string) $r['email'],
					),
					array(
						'name'  => __( 'Status', 'chatbot' ),
						'value' => (string) $r['status'],
					),
					array(
						'name'  => __( 'Signed up', 'chatbot' ),
						'value' => (string) $r['created_at'],
					),
				),
			);
		}//end foreach
		if ( $unsub ) {
			$items[] = array(
				'group_id'    => 'qcld-wpbot-chat-retention',
				'group_label' => __( 'Reminders and thank-you messages', 'chatbot' ),
				'item_id'     => 'retention-unsubscribed',
				'data'        => array(
					array(
						'name'  => __( 'Unsubscribed', 'chatbot' ),
						'value' => __( 'Yes', 'chatbot' ),
					),
				),
			);
		}
		return $items;
	}

	/**
	 * Export.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page; one page is enough.
		global $wpdb;
		$hash   = self::hash( (string) $email );
		$alerts = array();
		if ( '' !== $hash && Schema::installed() ) {
			$a      = Schema::alerts();
			$alerts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, product_id, email, status, created_at FROM {$a} WHERE email_hash = %s", $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$items = self::items( $alerts, Mailer::suppressed( $hash ) );
		/**
		 * More export items of the same person (WPBot Pro: retention messages).
		 *
		 * @param array[] $items Items.
		 * @param string  $hash  Email hash ('' for none).
		 * @param string  $email Email.
		 */
		$items = apply_filters( 'qcld_wpbot_chat/growth_privacy_items', $items, $hash, (string) $email );
		return array(
			'data' => array_values( is_array( $items ) ? $items : array() ),
			'done' => true,
		);
	}

	/**
	 * Erase. The unsubscribe list keeps the hash (no email) so no reminder starts again; it is a
	 * record of the person's wish, kept as WordPress allows ("retained").
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page; one page is enough.
		global $wpdb;
		$hash    = self::hash( (string) $email );
		$removed = 0;
		if ( '' !== $hash && Schema::installed() ) {
			$removed += (int) $wpdb->delete( Schema::alerts(), array( 'email_hash' => $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		/**
		 * Erases more rows of the same person (WPBot Pro: retention messages); returns the count.
		 *
		 * @param int    $removed Rows removed so far.
		 * @param string $hash    Email hash ('' for none).
		 */
		$removed = (int) apply_filters( 'qcld_wpbot_chat/growth_privacy_erase', $removed, $hash );
		$kept    = Mailer::suppressed( $hash );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $kept,
			'messages'       => $kept ? array( __( 'The unsubscribe is kept (as a one-way hash, no email address) so no reminder starts again.', 'chatbot' ) ) : array(),
			'done'           => true,
		);
	}
}
