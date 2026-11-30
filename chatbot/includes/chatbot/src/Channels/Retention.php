<?php
/**
 * How long messaging channel messages are kept (owner decision Q5, 24 November 2026).
 *
 * Channel messages are always stored, even with Chat Sessions off, because the AI needs the history.
 * A daily clean-up deletes them after the owner's period: 90 days by default, 0 to keep them.
 * Website chats are not touched: Chat Sessions keeps its own rules for them. (Rows are stored in
 * site time; a few hours either way don't matter over a period counted in days.)
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Channels;

use QuantumCloud\Chatbot\Sessions\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Channel message retention.
 */
final class Retention {

	/**
	 * Option: days to keep (0 = keep).
	 */
	const OPTION = 'qcld_wpbot_chat_channel_keep_days';

	/**
	 * Default days.
	 */
	const DEFAULT_DAYS = 90;

	/**
	 * Daily clean-up hook.
	 */
	const HOOK = 'qcld_wpbot_chat_channel_prune';

	/**
	 * Messaging channels, with any adapter registered later.
	 */
	const CHANNELS = array( 'telegram', 'whatsapp', 'messenger', 'instagram', 'sms' );

	/**
	 * Register the clean-up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'prune' ) );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Days to keep.
	 *
	 * @return int 0 = keep.
	 */
	public static function days() {
		$days = get_option( self::OPTION, self::DEFAULT_DAYS );
		return max( 0, min( 3650, (int) $days ) );
	}

	/**
	 * Delete channel messages older than the period (at most 5,000 rows a run).
	 *
	 * @return int Rows deleted.
	 */
	public static function prune() {
		global $wpdb;
		$days = self::days();
		if ( 0 === $days ) {
			return 0;
		}
		$table  = Schema::messages_table();
		$ids    = array_values( array_unique( array_merge( self::CHANNELS, array_keys( Registry::all() ) ) ) );
		$in     = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		$params = array_merge( $ids, array( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE channel IN ({$in}) AND created < %s LIMIT 5000", $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built above.
	}
}
