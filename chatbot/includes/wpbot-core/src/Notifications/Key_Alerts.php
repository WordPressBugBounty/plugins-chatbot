<?php
/**
 * Emails the owner when an AI key stops working, and once more when it works again (owner,
 * 12 December 2026: "I did not get any warning! Must email when either primary or backup API key
 * is not working").
 *
 * - Listens to qcld_wpbot_core/key_status_changed, which Key_Health fires for every failure that
 *   needs the owner (invalid or revoked key, no credit, model removed, no key, unreadable key, and a
 *   rate limit that has lasted RATE_GRACE seconds) and when the next call works.
 * - One email per module, provider and cause every REPEAT seconds while it keeps failing; one
 *   "working again" email after an alert was sent. Sent from WP-Cron (KEY_HOOK), never during the
 *   visitor's request.
 * - To the notification list (AI / Settings → Notifications; qcld_wpbot_core_notification_emails()).
 * - Modules describe their part with the filter qcld_wpbot_core/key_alert (role: primary or
 *   backup, the module's name, the settings link and extra lines, such as who answers meanwhile).
 *   qcld_wpbot_core/key_alerts_enabled turns the emails off.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Notifications;

use QuantumCloud\WPBotCore\AI\Error_Classifier;
use QuantumCloud\WPBotCore\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * AI key alert emails.
 */
final class Key_Alerts {

	/**
	 * Option: module|provider => array( cause, sent ) of the last alert sent (autoload off).
	 */
	const OPTION = 'qcld_wpbot_core_key_alerts';

	/**
	 * WP-Cron hook that sends one email.
	 */
	const KEY_HOOK = 'qcld_wpbot_core_key_alert';

	/**
	 * Seconds before the same failure is emailed again.
	 */
	const REPEAT = 12 * HOUR_IN_SECONDS;

	/**
	 * A rate limit is emailed only after it has lasted this long.
	 */
	const RATE_GRACE = 15 * MINUTE_IN_SECONDS;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function hook() {
		add_action( 'qcld_wpbot_core/key_status_changed', array( self::class, 'changed' ), 10, 3 );
		add_action( self::KEY_HOOK, array( self::class, 'send' ), 10, 4 );
	}

	/**
	 * A key failed (cause) or works again (''): queue an email when one is due.
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @param string $cause    Error_Classifier cause, or '' when the key works again.
	 * @return void
	 */
	public static function changed( $module, $provider, $cause ) {
		$module   = sanitize_key( (string) $module );
		$provider = sanitize_key( (string) $provider );
		$cause    = sanitize_key( (string) $cause );
		if ( '' === $module || '' === $provider || ! self::enabled( $module, $provider ) ) {
			return;
		}
		$id   = $module . '|' . $provider;
		$sent = self::load();
		$now  = time();

		if ( '' === $cause ) {
			if ( ! isset( $sent[ $id ] ) ) {
				return;
			}
			unset( $sent[ $id ] );
			self::save( $sent );
			self::queue( $module, $provider, '', $now );
			return;
		}

		if ( Error_Classifier::RATE_LIMIT === $cause && $now - self::first_seen( $module, $provider ) < self::RATE_GRACE ) {
			return;
		}
		if ( isset( $sent[ $id ] ) && $cause === $sent[ $id ]['cause'] && $now - (int) $sent[ $id ]['sent'] < self::REPEAT ) {
			return;
		}
		$sent[ $id ] = array(
			'cause' => $cause,
			'sent'  => $now,
		);
		self::save( $sent );
		self::queue( $module, $provider, $cause, $now );
	}

	/**
	 * Send one email (WP-Cron).
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @param string $cause    Cause, or '' for "working again".
	 * @param int    $at       When it happened (Unix time).
	 * @return bool Sent.
	 */
	public static function send( $module, $provider, $cause = '', $at = 0 ) {
		$mail = self::message( (string) $module, (string) $provider, (string) $cause, (int) $at );
		$to   = function_exists( 'qcld_wpbot_core_notification_emails' ) ? qcld_wpbot_core_notification_emails() : Notification_Emails::emails();
		if ( ! $to ) {
			return false;
		}
		return (bool) wp_mail( $to, $mail['subject'], $mail['body'] );
	}

	/**
	 * Subject and body of the email.
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @param string $cause    Cause, or '' for "working again".
	 * @param int    $at       When (Unix time).
	 * @return array{subject:string,body:string}
	 */
	public static function message( $module, $provider, $cause, $at ) {
		$definition = Providers::get( $provider );
		$label      = $definition ? (string) $definition['label'] : $provider;
		$site       = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$info       = self::info( $module, $provider, $cause );
		$which      = 'backup' === $info['role'] ? __( 'backup', 'chatbot' ) : ( 'primary' === $info['role'] ? __( 'main', 'chatbot' ) : '' );
		/* translators: 1: AI provider name, 2: "main" or "backup" */
		$key  = '' !== $which ? sprintf( __( '%1$s (%2$s AI provider)', 'chatbot' ), $label, $which ) : $label;
		$when = $at ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at ) : '';

		if ( '' === $cause ) {
			/* translators: 1: site name, 2: AI provider, e.g. "OpenAI (main AI provider)" */
			$subject = sprintf( __( '[%1$s] The %2$s key works again', 'chatbot' ), $site, $key );
			$lines   = array(
				/* translators: 1: module name, 2: AI provider */
				sprintf( __( '%1$s can use the %2$s key again.', 'chatbot' ), $info['name'], $key ),
			);
			if ( '' !== $when ) {
				/* translators: %s: date and time */
				$lines[] = sprintf( __( 'Working again since: %s', 'chatbot' ), $when );
			}
		} else {
			$explained = Error_Classifier::explain( $cause, $label );
			/* translators: 1: site name, 2: AI provider, e.g. "OpenAI (main AI provider)" */
			$subject = sprintf( __( '[%1$s] Action needed: the %2$s key is not working', 'chatbot' ), $site, $key );
			$lines   = array(
				/* translators: 1: module name, 2: AI provider */
				sprintf( __( '%1$s could not use the %2$s key.', 'chatbot' ), $info['name'], $key ),
				'',
				/* translators: %s: what went wrong */
				sprintf( __( 'What happened: %s', 'chatbot' ), $explained['cause'] ),
				/* translators: %s: how to fix it */
				sprintf( __( 'How to fix it: %s', 'chatbot' ), $explained['fix'] ),
			);
			if ( '' !== $when ) {
				/* translators: %s: date and time */
				$lines[] = sprintf( __( 'Since: %s', 'chatbot' ), $when );
			}
		}
		foreach ( $info['lines'] as $line ) {
			$lines[] = (string) $line;
		}
		if ( '' !== $info['url'] ) {
			$lines[] = '';
			/* translators: %s: link to the AI settings */
			$lines[] = sprintf( __( 'AI settings: %s', 'chatbot' ), $info['url'] );
		}
		$lines[] = '';
		$lines[] = '' === $cause
			? __( 'You were told when it stopped working; this is the all-clear.', 'chatbot' )
			/* translators: %d: hours */
			: sprintf( __( 'You get this email again every %d hours while the key keeps failing, and once when it works again.', 'chatbot' ), (int) ( self::REPEAT / HOUR_IN_SECONDS ) );
		$lines[] = __( 'Who gets these emails: AI / Settings → Notifications.', 'chatbot' );
		/* translators: %s: site address */
		$lines[] = sprintf( __( 'Site: %s', 'chatbot' ), home_url( '/' ) );

		return array(
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		);
	}

	/**
	 * What the module says about this key: role, module name, settings link, extra lines.
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @param string $cause    Cause, or ''.
	 * @return array{role:string,name:string,url:string,lines:string[]}
	 */
	public static function info( $module, $provider, $cause ) {
		$defaults = array(
			'role'  => '',
			'name'  => ucwords( str_replace( array( '-', '_' ), ' ', (string) $module ) ),
			'url'   => admin_url(),
			'lines' => array(),
		);
		/**
		 * Describe a module's key for the alert email.
		 *
		 * @param array  $info     role ('primary', 'backup' or ''), name (the module as the owner knows it),
		 *                         url (where to fix the key), lines (extra lines, such as who answers meanwhile).
		 * @param string $module   Module id.
		 * @param string $provider Provider id.
		 * @param string $cause    Error_Classifier cause, or '' when the key works again.
		 */
		$info = apply_filters( 'qcld_wpbot_core/key_alert', $defaults, $module, $provider, $cause );
		$info = is_array( $info ) ? array_merge( $defaults, $info ) : $defaults;
		return array(
			'role'  => in_array( $info['role'], array( 'primary', 'backup' ), true ) ? $info['role'] : '',
			'name'  => '' !== (string) $info['name'] ? (string) $info['name'] : $defaults['name'],
			'url'   => esc_url_raw( (string) $info['url'] ),
			'lines' => array_values( array_filter( array_map( 'strval', (array) $info['lines'] ), 'strlen' ) ),
		);
	}

	/**
	 * Whether alerts are on for this key.
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @return bool
	 */
	private static function enabled( $module, $provider ) {
		/**
		 * Whether WPBot emails the owner when an AI key stops working (on by default).
		 *
		 * @param bool   $enabled  On.
		 * @param string $module   Module id.
		 * @param string $provider Provider id.
		 */
		return (bool) apply_filters( 'qcld_wpbot_core/key_alerts_enabled', true, $module, $provider );
	}

	/**
	 * When the current failure was first seen (Key_Health's record), or now.
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @return int
	 */
	private static function first_seen( $module, $provider ) {
		$all = get_option( 'qcld_wpbot_core_key_health', array() );
		return is_array( $all ) && isset( $all[ $module ][ $provider ]['first_seen'] ) ? (int) $all[ $module ][ $provider ]['first_seen'] : time();
	}

	/**
	 * Queue one email for WP-Cron (once per module, provider, cause and minute).
	 *
	 * @param string $module   Module id.
	 * @param string $provider Provider id.
	 * @param string $cause    Cause, or ''.
	 * @param int    $at       When.
	 * @return void
	 */
	private static function queue( $module, $provider, $cause, $at ) {
		$args = array( $module, $provider, $cause, $at );
		if ( ! wp_next_scheduled( self::KEY_HOOK, $args ) ) {
			wp_schedule_single_event( $at, self::KEY_HOOK, $args );
		}
	}

	/**
	 * Sent alerts.
	 *
	 * @return array
	 */
	private static function load() {
		$sent = get_option( self::OPTION, array() );
		return is_array( $sent ) ? $sent : array();
	}

	/**
	 * Save sent alerts.
	 *
	 * @param array $sent Sent alerts.
	 * @return void
	 */
	private static function save( array $sent ) {
		update_option( self::OPTION, $sent, false );
	}
}
