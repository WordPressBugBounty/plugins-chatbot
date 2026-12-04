<?php
/**
 * Automator is removed (owner, 2 December 2026: "remove automator completely from WPBot free and
 * pro"; "don't worry about customer data. delete"). Once per site, after the update, this deletes
 * everything Automator stored: its workflows, email templates, run logs, queued tasks, the tables
 * built with it (wpbot_ut_*), its options and transients (API keys included) and its scheduled
 * events. Uninstall runs the same cleanup.
 *
 * The same file ships in WPBot Free and WPBot Pro; whichever runs first does the work.
 *
 * @package chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'QCLD_WPBot_Automator_Cleanup', false ) ) {

	/**
	 * One-time removal of Automator's data.
	 */
	final class QCLD_WPBot_Automator_Cleanup {

		/**
		 * Set once the cleanup has run on this site.
		 */
		const DONE = 'qcld_wpbot_automator_removed';

		/**
		 * Automator's own tables (without the prefix).
		 */
		const TABLES = array(
			'wpbot_automator_workflows',
			'wpbot_automator_email_templates',
			'wpbot_automator_logs',
			'wpbot_automator_tables',
			'wpbot_automator_scheduled_tasks',
		);

		/**
		 * Automator's scheduled events.
		 */
		const HOOKS = array(
			'wpbot_automator_prune_logs',
			'wpbot_automator_resume_delayed_workflow',
			'wpbot_automator_delayed_trigger',
			'wpbot_automator_run_queued_trigger',
		);

		/**
		 * Run the cleanup after the update, once.
		 *
		 * @return void
		 */
		public static function hook() {
			add_action( 'init', array( __CLASS__, 'maybe_run' ), 20 );
		}

		/**
		 * Run once per site, unless a standalone copy of Automator is still active there.
		 *
		 * @return bool Whether it ran now.
		 */
		public static function maybe_run() {
			if ( get_option( self::DONE ) ) {
				return false;
			}
			if ( class_exists( '\WPbot_Automator\Core\Plugin', false ) ) {
				return false; // Another plugin still runs Automator: its data stays.
			}
			self::run();
			update_option( self::DONE, '1', true );
			return true;
		}

		/**
		 * Delete everything Automator stored.
		 *
		 * @return void
		 */
		public static function run() {
			global $wpdb;

			foreach ( self::HOOKS as $hook ) {
				wp_unschedule_hook( $hook );
			}
			// Any other event of Automator's (older versions named theirs the same way).
			$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
			foreach ( (array) $crons as $events ) {
				foreach ( array_keys( (array) $events ) as $hook ) {
					if ( 0 === strpos( (string) $hook, 'wpbot_automator_' ) ) {
						wp_unschedule_hook( $hook );
					}
				}
			}

			$tables = array();
			foreach ( self::TABLES as $table ) {
				$tables[] = $wpdb->prefix . $table;
			}
			// Tables built in Automator's Tables screen.
			$built = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wpbot_ut_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time cleanup.
			foreach ( (array) $built as $table ) {
				$tables[] = (string) $table;
			}
			foreach ( $tables as $table ) {
				if ( preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
					$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed or checked names, one-time cleanup.
				}
			}

			// Options and transients: settings, API keys, Google tokens, sessions, versions.
			$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time cleanup.
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
					$wpdb->esc_like( 'wpbot_automator_' ) . '%',
					$wpdb->esc_like( '_transient_wpbot_automator_' ) . '%',
					$wpdb->esc_like( '_transient_timeout_wpbot_automator_' ) . '%'
				)
			);
			foreach ( (array) $names as $name ) {
				delete_option( (string) $name );
			}
			wp_cache_delete( 'alloptions', 'options' );
		}
	}
}
