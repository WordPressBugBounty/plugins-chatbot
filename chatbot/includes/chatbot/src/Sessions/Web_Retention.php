<?php
/**
 * How long website chats are kept (lead capture plan, "Keep website chats for N days"; owner, 30
 * November 2026: no limit by default, the setting kept for sites that want one). A daily clean-up
 * deletes saved website sessions older than the period, at most 500 a run, the same way a privacy
 * erase request does (Session_Store::delete()). Messaging channel messages follow their own period
 * (Channels\Retention).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Sessions;

defined( 'ABSPATH' ) || exit;

/**
 * Website chat retention.
 */
final class Web_Retention {

	/**
	 * Option: days to keep (0 = keep, the default).
	 */
	const OPTION = 'qcld_wpbot_chat_web_keep_days';

	/**
	 * Daily clean-up hook.
	 */
	const HOOK = 'qcld_wpbot_chat_web_prune';

	/**
	 * Register the clean-up (scheduled only while a period is set).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'prune_all' ) );
		add_action( self::HOOK . '_more', array( __CLASS__, 'prune_all' ) );
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			return;
		}
		$next = wp_next_scheduled( self::HOOK );
		if ( self::days() > 0 && ! $next ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( 0 === self::days() && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Days to keep.
	 *
	 * @return int 0 = keep.
	 */
	public static function days() {
		return self::clean_days( get_option( self::OPTION, 0 ) );
	}

	/**
	 * A period as days (pure): 0 to 3650.
	 *
	 * @param mixed $days Days.
	 * @return int
	 */
	public static function clean_days( $days ) {
		return max( 0, min( 3650, (int) $days ) );
	}

	/**
	 * Save the period.
	 *
	 * @param mixed $days Days (0 = keep).
	 * @return void
	 */
	public static function save( $days ) {
		update_option( self::OPTION, self::clean_days( $days ), false );
	}

	/**
	 * The daily clean-up: batches of 500 for up to 20 seconds, then again in 5 minutes while old sessions
	 * remain (reviewer, round 2: 60,000 old sessions must not take months).
	 *
	 * @return int Sessions deleted.
	 */
	public static function prune_all() {
		$start = microtime( true );
		$total = 0;
		do {
			$done   = self::prune();
			$total += $done;
		} while ( 500 === $done && microtime( true ) - $start < 20 );
		if ( 500 === $done && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::HOOK . '_more' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK . '_more' );
		}
		return $total;
	}

	/**
	 * Delete website sessions older than the period: the session list rows (wpbot_user), their saved
	 * conversations (wpbot_conversation) and the module's messages, at most 500 sessions a run.
	 *
	 * @return int Sessions deleted.
	 */
	public static function prune() {
		global $wpdb;
		$days = self::days();
		if ( 0 === $days || ! is_object( $wpdb ) ) {
			return 0;
		}
		$users  = $wpdb->prefix . 'wpbot_user';
		$convs  = $wpdb->prefix . 'wpbot_conversation';
		$cutoff = gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - $days * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- The legacy table stores site time.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, session_id FROM %i WHERE date < %s ORDER BY id LIMIT 500', $users, $cutoff ), ARRAY_A );
		if ( ! $rows ) {
			return 0;
		}
		$ids      = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$sessions = array_filter( array_map( 'strval', wp_list_pluck( $rows, 'session_id' ) ), 'strlen' );
		if ( $sessions ) {
			Session_Store::delete( $sessions );
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE user_id IN ({$in})", array_merge( array( $convs ), $ids ) ) );
		$done = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$in})", array_merge( array( $users ), $ids ) ) );
		// phpcs:enable
		return $done;
	}
}
