<?php
/**
 * Social's own scheduler (build-brief A2): finds due targets, claims each
 * one atomically and only then creates a WPBot Core job for it, so posts
 * scheduled for later never run early and three parallel ticks make one job
 * per target. Runs every minute on WP-Cron, plus a loopback kick when a
 * post is due soon.
 *
 * @package QuantumCloud\Social
 */

namespace QuantumCloud\Social\Posts;

use QuantumCloud\Social\Settings;
use QuantumCloud\WPBotCore\Jobs\Cron_Runner;
use QuantumCloud\WPBotCore\Jobs\Job_Store;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduler.
 */
final class Scheduler {

	/**
	 * Cron hook.
	 */
	const EVENT = 'qcld_wpbot_social_tick';

	/**
	 * Cron schedule name.
	 */
	const SCHEDULE = 'qcld_wpbot_social_minute';

	/**
	 * Targets claimed per tick (keeps each tick short; WPBot Core runs the jobs).
	 */
	const PER_TICK = 10;

	/**
	 * Target states the tick works on: due or retrying, claimed or sending (recovered when stale),
	 * and unknown or reconciling (checked with the network). Any other state needs no tick.
	 */
	const WORK_STATES = array( 'scheduled', 'retry', 'queued', 'sending', 'unknown', 'reconciling' );

	/**
	 * Hook the tick and the job handlers.
	 *
	 * The one-minute tick is scheduled only while a target needs it (ensure(), called when a post
	 * is scheduled, retried or rescheduled, and by the daily check) and removes itself when nothing
	 * is left (customer report, 1 December 2026: a tick every minute on a site with no accounts,
	 * 1,440 cron saves a day).
	 *
	 * @return void
	 */
	public static function hook() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval -- One minute, so posts go out on time.
		add_action( self::EVENT, array( __CLASS__, 'tick' ) );
		add_filter( 'qcld_wpbot_core/job_handlers', array( Publisher::class, 'handlers' ) );
	}

	/**
	 * Schedule the tick if it is not scheduled yet (a post is waiting).
	 *
	 * @return bool Whether the tick is scheduled now.
	 */
	public static function ensure() {
		if ( wp_next_scheduled( self::EVENT ) ) {
			return true;
		}
		$schedules = wp_get_schedules();
		if ( ! isset( $schedules[ self::SCHEDULE ] ) ) {
			// The filter is added by hook(); a direct call (a migration) adds it too.
			add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval -- One minute, so posts go out on time.
		}
		return true === wp_schedule_event( time() + 60, self::SCHEDULE, self::EVENT );
	}

	/**
	 * Schedule the tick when a target is waiting and nothing is scheduled (the daily safety net,
	 * and Social starting again after a pause).
	 *
	 * @return bool Whether work is waiting.
	 */
	public static function ensure_if_work() {
		if ( ! Target_Store::has_work( self::WORK_STATES ) ) {
			return false;
		}
		self::ensure();
		return true;
	}

	/**
	 * Remove the tick when no target needs it.
	 *
	 * @return bool Whether it was removed (nothing waiting).
	 */
	public static function stop_if_idle() {
		if ( Target_Store::has_work( self::WORK_STATES ) ) {
			return false;
		}
		self::clear();
		return true;
	}

	/**
	 * Remove the tick (nothing waiting, or Social is off on this site).
	 *
	 * @return void
	 */
	public static function clear() {
		if ( wp_next_scheduled( self::EVENT ) ) {
			wp_clear_scheduled_hook( self::EVENT );
		}
	}

	/**
	 * Add the one-minute schedule.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 60,
			'display'  => __( 'Every minute (WPBot Social)', 'chatbot' ),
		);
		return $schedules;
	}

	/**
	 * One tick: recover stale work, claim due targets, reconcile unknown ones.
	 *
	 * @return array{claimed:int, reconciling:int}
	 */
	public static function tick() {
		if ( ! \QuantumCloud\Social\Module::instance()->licensed() ) {
			return array(
				'claimed'     => 0,
				'reconciling' => 0,
			);
		}
		$now = current_time( 'mysql', true );
		Target_Store::recover_stale( gmdate( 'Y-m-d H:i:s', time() - Target_Store::STALE_SENDING ) );
		$missed_after = (int) Settings::get( 'missed_after' );
		if ( $missed_after > 0 ) {
			Target_Store::mark_missed( gmdate( 'Y-m-d H:i:s', time() - $missed_after * HOUR_IN_SECONDS ) );
		}
		$claimed = 0;
		foreach ( Target_Store::due_ids( $now, self::PER_TICK, array_keys( \QuantumCloud\Social\Module::instance()->networks() ) ) as $id ) {
			$claim = Target_Store::claim( $id, $now );
			if ( '' === $claim ) {
				continue;
			}
			self::job( 'social_publish', $id, $claim );
			++$claimed;
		}
		$reconciling = 0;
		foreach ( Target_Store::unknown_ids( self::PER_TICK, $now ) as $id ) {
			$claim = Target_Store::claim_unknown( $id, $now );
			if ( '' !== $claim ) {
				self::job( 'social_reconcile', $id, $claim );
				++$reconciling;
			}
		}
		// Nothing left to do: the tick stops until a post is scheduled again.
		self::stop_if_idle();
		return array(
			'claimed'     => $claimed,
			'reconciling' => $reconciling,
		);
	}

	/**
	 * Create a one-step Core job.
	 *
	 * @param string $kind  Step kind.
	 * @param int    $id    Target id.
	 * @param string $claim Claim token.
	 * @return int Job id.
	 */
	private static function job( $kind, $id, $claim ) {
		return Job_Store::create(
			'social',
			'social_publish' === $kind ? 'publish' : 'reconcile',
			array(
				'title'       => 'social_publish' === $kind ? __( 'Publish social post', 'chatbot' ) : __( 'Check a social post', 'chatbot' ),
				'object_type' => 'social_target',
				'object_id'   => $id,
			),
			array(
				array(
					'kind'  => $kind,
					'label' => $kind,
					'input' => array(
						'target_id' => $id,
						'claim'     => $claim,
					),
				),
			)
		);
	}

	/**
	 * Ask WPBot Core's runner to tick soon (loopback), for a post due now.
	 *
	 * @return void
	 */
	public static function kick() {
		self::ensure();
		if ( class_exists( Cron_Runner::class ) && method_exists( Cron_Runner::class, 'kick' ) ) {
			Cron_Runner::kick();
		}
		spawn_cron();
	}
}
