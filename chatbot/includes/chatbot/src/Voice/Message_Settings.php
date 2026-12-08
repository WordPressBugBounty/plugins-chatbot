<?php
/**
 * Voice messages settings (ChatBot › Voice › Voice messages): one option, qcld_wpbot_voice_messages.
 *
 * Voice messages are off until WPBot Pro makes them available (Master: qcld_wpbot_chat/
 * voice_messages_available) and the owner switches them on. Sites that used the old Voice Message
 * add-on are switched on by WPBot Pro's migration.
 *
 * Plan: https://github.com/qcld/botmaster/blob/dev2/docs/voice/voice-messages-plan.md
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Voice messages settings.
 */
final class Message_Settings {

	const OPTION = 'qcld_wpbot_voice_messages';

	/**
	 * Defaults (owner's answers, 4 December 2026).
	 *
	 * @var array<string,mixed>
	 */
	const DEFAULTS = array(
		'enabled'        => 0,
		// Longest message in seconds (answer 7: 2 minutes).
		'max_seconds'    => 120,
		// Ask for an email when the chat does not know it (so the owner can reply).
		'ask_email'      => 1,
		// "Leave a voice message" in the chat window's three-dot menu.
		'menu'           => 1,
		// Transcribe with the AI Settings provider (answer 6).
		'transcribe'     => 1,
		// Days the audio is kept; 0 = until deleted (answer 5: 90 days, the transcript stays).
		'retention_days' => 90,
		// Email to the admins with the MP3 attached (answer 2).
		'email'          => 1,
		'attach'         => 1,
		// Largest attachment in MB; a larger file is linked instead.
		'attach_max_mb'  => 5,
		// Comma-separated addresses; empty = the notification's recipients (else the admin address).
		'recipients'     => '',
	);

	/**
	 * Integer ranges: key => [ min, max ].
	 *
	 * @var array<string,int[]>
	 */
	const RANGES = array(
		'max_seconds'    => array( 15, 300 ),
		'retention_days' => array( 0, 3650 ),
		'attach_max_mb'  => array( 1, 20 ),
	);

	/**
	 * Saved settings over the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Clean a settings array; unknown keys are dropped, missing keys take their default.
	 *
	 * @param array $input Raw values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ) {
		$out = array();
		foreach ( self::DEFAULTS as $key => $default ) {
			$raw = array_key_exists( $key, $input ) ? $input[ $key ] : $default;
			if ( isset( self::RANGES[ $key ] ) ) {
				$out[ $key ] = min( self::RANGES[ $key ][1], max( self::RANGES[ $key ][0], (int) $raw ) );
			} elseif ( 'recipients' === $key ) {
				$out[ $key ] = implode( ', ', self::emails( (string) $raw ) );
			} else {
				$out[ $key ] = empty( $raw ) || 'off' === $raw ? 0 : 1;
			}
		}
		return $out;
	}

	/**
	 * Valid addresses in a comma- or line-separated list (at most 10).
	 *
	 * @param string $raw List.
	 * @return string[]
	 */
	public static function emails( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $raw ) as $part ) {
			$email = sanitize_email( (string) $part );
			if ( '' !== $email && is_email( $email ) && ! in_array( $email, $out, true ) ) {
				$out[] = $email;
			}
		}
		return array_slice( $out, 0, 10 );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw values (merged over the saved ones).
	 * @return array<string,mixed>
	 */
	public static function save( array $input ) {
		$values = self::sanitize( array_merge( self::get(), $input ) );
		update_option( self::OPTION, $values );
		return $values;
	}
}
