<?php
/**
 * Voice minutes per visitor per day (owner's answer 6: 10 minutes by default).
 *
 * Counted per IP (hashed) in a transient that lasts until the end of the day; spoken questions count
 * their audio seconds and read-aloud replies count about one second per 15 characters. Site admins are
 * not limited.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\RateLimit\Limiter;

defined( 'ABSPATH' ) || exit;

/**
 * Daily voice limit.
 */
final class Voice_Limits {

	/**
	 * Characters per second of speech (about 150 words a minute).
	 */
	const CHARS_PER_SECOND = 15;

	/**
	 * Seconds a text takes to read aloud.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function seconds_for_text( $text ) {
		return (int) max( 1, ceil( mb_strlen( (string) $text ) / self::CHARS_PER_SECOND ) );
	}

	/**
	 * Whether a visitor may use this many more seconds today.
	 *
	 * @param int $seconds Seconds about to be used.
	 * @return bool
	 */
	public static function allows( $seconds ) {
		$limit = self::limit_seconds();
		if ( 0 === $limit || current_user_can( 'manage_options' ) ) {
			return true;
		}
		return self::used() + max( 0, (int) $seconds ) <= $limit;
	}

	/**
	 * Count seconds used.
	 *
	 * @param int $seconds Seconds.
	 * @return void
	 */
	public static function add( $seconds ) {
		if ( 0 === self::limit_seconds() ) {
			return;
		}
		set_transient( self::key(), self::used() + max( 0, (int) ceil( $seconds ) ), DAY_IN_SECONDS );
	}

	/**
	 * Seconds used today.
	 *
	 * @return int
	 */
	public static function used() {
		return (int) get_transient( self::key() );
	}

	/**
	 * Daily limit in seconds; 0 = none.
	 *
	 * @return int
	 */
	public static function limit_seconds() {
		/**
		 * Voice seconds per visitor per day (0 = no limit).
		 *
		 * @param int $seconds From the Voice settings (minutes × 60).
		 */
		return max( 0, (int) apply_filters( 'qcld_wpbot_chat/voice_daily_seconds', (int) Voice_Settings::value( 'daily_minutes' ) * 60 ) );
	}

	/**
	 * Transient key for this visitor and day.
	 *
	 * @return string
	 */
	private static function key() {
		return 'qcld_voice_day_' . md5( Limiter::ip() . '|' . gmdate( 'Y-m-d' ) );
	}
}
