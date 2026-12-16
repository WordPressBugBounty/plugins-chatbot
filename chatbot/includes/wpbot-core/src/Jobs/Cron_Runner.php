<?php
/**
 * WP-Cron runner for background and bulk jobs.
 *
 * Runs every five minutes and right after a job is queued. Jobs that a
 * browser screen is driving (seen in the last 20 seconds) are left to the
 * browser runner. Works when WP-Cron is late: the browser runner and the
 * Resume button keep jobs moving.
 *
 * Overlapping cron requests (support ticket 6541, 16 December 2026): when two
 * wp-cron.php requests run at once, WordPress core reschedules the same
 * recurring event twice; the second save changes nothing, so core logs "Cron
 * reschedule event error … could_not_set" in debug.log. The runner keeps its
 * own part of that small:
 * - one run at a time (a lock row in the options table, taken atomically, so
 *   it holds with a persistent object cache too);
 * - a follow-up run is booked a little ahead (KICK_DELAY, RUN_AGAIN_DELAY), not
 *   for "now", so it does not start a new cron request on the very next page
 *   load while this one is still working;
 * - the recurring event is not checked or booked while WP-Cron itself runs.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Jobs;

use QuantumCloud\WPBotCore\AI\Result_Cache;
use QuantumCloud\WPBotCore\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Background runner on WP-Cron.
 */
final class Cron_Runner {

	const HOOK     = 'qcld_wpbot_core_run_jobs';
	const SCHEDULE = 'qcld_wpbot_core_five_minutes';

	/**
	 * Seconds after which a browser screen is considered gone.
	 */
	const BROWSER_GRACE = 20;

	/**
	 * Option row that marks a run in progress (its value: when the lock runs out).
	 */
	const LOCK = 'qcld_wpbot_core_cron_lock';

	/**
	 * Seconds ahead a run is booked after a job was queued or resumed.
	 */
	const KICK_DELAY = 10;

	/**
	 * Seconds ahead the next run is booked when a run leaves work behind.
	 */
	const RUN_AGAIN_DELAY = 30;

	/**
	 * Hook the runner into WordPress.
	 *
	 * @return void
	 */
	public static function hook() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Five minutes is the intended interval.
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ), 20 );
	}

	/**
	 * Add the five-minute schedule.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function add_schedule( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (background AI jobs)', 'chatbot' ),
		);
		return $schedules;
	}

	/**
	 * Make sure the recurring event exists.
	 *
	 * @return void
	 */
	public static function ensure_scheduled() {
		// Inside wp-cron.php core is moving the events itself; booking one now races with it.
		if ( self::doing_cron() ) {
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Ask WP-Cron to run soon (after a job was queued or resumed).
	 *
	 * @return void
	 */
	public static function kick() {
		self::book( self::KICK_DELAY );
	}

	/**
	 * Book one run $delay seconds ahead, unless one is booked already.
	 *
	 * @param int $delay Seconds.
	 * @return void
	 */
	private static function book( $delay ) {
		if ( ! wp_next_scheduled( self::HOOK, array( 'kick' ) ) ) {
			wp_schedule_single_event( time() + max( 0, (int) $delay ), self::HOOK, array( 'kick' ) );
		}
	}

	/**
	 * Whether this request is WP-Cron's.
	 *
	 * @return bool
	 */
	private static function doing_cron() {
		if ( function_exists( 'wp_doing_cron' ) ) {
			return (bool) wp_doing_cron();
		}
		return defined( 'DOING_CRON' ) && DOING_CRON;
	}

	/**
	 * Take the run lock (atomic: a unique row in the options table, so it holds with a persistent
	 * object cache too). A lock left by a run that died is taken over once it has run out.
	 *
	 * @internal Not part of the public API (README); public for the unit tests.
	 *
	 * @param int $ttl Seconds the lock holds.
	 * @return string The lock's value (to release it), or '' when another run holds it.
	 */
	public static function lock( $ttl ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || empty( $wpdb->options ) ) {
			return 'no-db';
		}
		$now   = time();
		$value = ( $now + max( 30, (int) $ttl ) ) . '.' . substr( md5( uniqid( '', true ) ), 0, 8 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The lock must bypass the object cache to be atomic.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST( option_value AS UNSIGNED ) < %d", self::LOCK, $now ) );
		$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", self::LOCK, $value ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::LOCK, 'options' );
		}
		return 1 === (int) $got ? $value : '';
	}

	/**
	 * Release the run lock (only the one this run took).
	 *
	 * @internal Not part of the public API (README); public for the unit tests.
	 *
	 * @param string $value The lock's value.
	 * @return void
	 */
	public static function unlock( $value ) {
		global $wpdb;
		if ( '' === (string) $value || 'no-db' === $value || ! is_object( $wpdb ) || empty( $wpdb->options ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, (string) $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See lock().
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::LOCK, 'options' );
		}
	}

	/**
	 * Work through active jobs within the time budget.
	 *
	 * @return void
	 */
	public static function run() {
		$budget = max( 5, (int) Settings::get( 'cron_time_budget' ) );
		// Another run is working through the jobs: leave them to it.
		$lock = self::lock( $budget + 30 );
		if ( '' === $lock ) {
			return;
		}
		try {
			self::work( $budget );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Work through active jobs for up to $budget seconds.
	 *
	 * @param int $budget Seconds.
	 * @return void
	 */
	private static function work( $budget ) {
		$deadline = microtime( true ) + $budget;

		foreach ( Job_Store::active_ids() as $job_id ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}
			$job = Job_Store::get( $job_id );
			if ( ! $job ) {
				continue;
			}
			if ( ! empty( $job['browser_seen_at'] ) && strtotime( $job['browser_seen_at'] . ' UTC' ) > time() - self::BROWSER_GRACE ) {
				continue;
			}
			Job_Runner::run_for( $job_id, (int) ceil( $deadline - microtime( true ) ) );
		}

		if ( false === get_transient( 'qcld_wpbot_core_daily_sweep' ) ) {
			set_transient( 'qcld_wpbot_core_daily_sweep', 1, DAY_IN_SECONDS );
			Result_Cache::prune();
		}

		// More work left: ask for another run soon rather than in five minutes (a little ahead, so
		// it is not a new cron request on the next page load while this one still runs).
		if ( array() !== Job_Store::active_ids( 1 ) ) {
			self::book( self::RUN_AGAIN_DELAY );
		}
	}

	/**
	 * Remove scheduled events (uninstall).
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK, array( 'kick' ) );
		delete_option( self::LOCK );
	}
}
