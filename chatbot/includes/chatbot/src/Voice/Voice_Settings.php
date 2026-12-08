<?php
/**
 * Voice settings (voice rebuild, owner's go 2 December 2026): one option, qcld_wpbot_voice.
 *
 * Voice uses the AI Settings providers that can listen and speak (OpenAI, Gemini, Mistral) with the
 * keys already set there; sites without one use the browser's own speech. "auto" picks the first
 * provider that is set up, in that order. Both switches are off on new installs (owner's answer 3).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Ai\Provider_Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Voice settings.
 */
final class Voice_Settings {

	const OPTION = 'qcld_wpbot_voice';

	/**
	 * Server providers, in the "auto" order.
	 */
	const PROVIDERS = array( 'openai', 'gemini', 'mistral' );

	/**
	 * Provider choices for speech-to-text and text-to-speech.
	 */
	const CHOICES = array( 'auto', 'browser', 'openai', 'gemini', 'mistral' );

	/**
	 * Defaults.
	 *
	 * @var array<string,mixed>
	 */
	const DEFAULTS = array(
		// Dictate: the mic in the message box. Read: replies read aloud.
		'dictate'           => 0,
		'read'              => 0,
		// spoken = only after a spoken question (owner's answer 4); always = every reply while on.
		'read_when'         => 'spoken',
		'stt'               => 'auto',
		'tts'               => 'auto',
		// Empty = the chat's language, else the page's.
		'language'          => '',
		'speed'             => 1.0,
		// Tone for OpenAI voices that take instructions (gpt-4o-mini-tts).
		'tone'              => 'Warm, clear and friendly, like a helpful shop assistant.',
		'voice_openai'      => 'alloy',
		'voice_gemini'      => 'Kore',
		'voice_mistral'     => '',
		'voice_browser'     => '',
		'model_openai_stt'  => 'gpt-4o-mini-transcribe',
		'model_openai_tts'  => 'gpt-4o-mini-tts',
		'model_gemini_stt'  => 'gemini-flash-latest',
		'model_gemini_tts'  => 'gemini-3.8-flash-tts',
		'model_mistral_stt' => 'voxtral-mini-latest',
		'model_mistral_tts' => 'voxtral-mini-tts-3',
		// Silence that ends a dictated question, in milliseconds.
		'pause_ms'          => 1200,
		// Longest dictation in seconds (owner's answer 6).
		'max_dictation'     => 60,
		// Voice minutes per visitor per day; 0 = no limit (owner's answer 6).
		'daily_minutes'     => 10,
		// Longest voice chat in minutes (WPBot Pro, Master).
		'call_minutes'      => 5,
		// Keep audio of text spoken more than once (greetings, start menu, saved answers).
		'cache'             => 1,
	);

	/**
	 * Values per key that are a fixed list.
	 *
	 * @var array<string,string[]>
	 */
	const LISTS = array(
		'read_when' => array( 'spoken', 'always' ),
		'stt'       => self::CHOICES,
		'tts'       => self::CHOICES,
	);

	/**
	 * Integer ranges: key => [ min, max ].
	 *
	 * @var array<string,int[]>
	 */
	const RANGES = array(
		'pause_ms'      => array( 500, 4000 ),
		'max_dictation' => array( 10, 120 ),
		'daily_minutes' => array( 0, 240 ),
		'call_minutes'  => array( 1, 30 ),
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
			if ( isset( self::LISTS[ $key ] ) ) {
				$raw         = sanitize_key( (string) $raw );
				$out[ $key ] = in_array( $raw, self::LISTS[ $key ], true ) ? $raw : $default;
			} elseif ( isset( self::RANGES[ $key ] ) ) {
				$out[ $key ] = min( self::RANGES[ $key ][1], max( self::RANGES[ $key ][0], (int) $raw ) );
			} elseif ( 'speed' === $key ) {
				$out[ $key ] = round( min( 1.5, max( 0.7, is_numeric( $raw ) ? (float) $raw : 1.0 ) ), 2 );
			} elseif ( is_int( $default ) && in_array( $default, array( 0, 1 ), true ) && 'pause_ms' !== $key ) {
				$out[ $key ] = empty( $raw ) || 'off' === $raw ? 0 : 1;
			} elseif ( 'language' === $key ) {
				// BCP 47 such as en, en-US, pt-BR.
				$raw         = trim( (string) $raw );
				$out[ $key ] = preg_match( '/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/', $raw ) ? $raw : '';
			} elseif ( 0 === strpos( $key, 'model_' ) || 0 === strpos( $key, 'voice_' ) ) {
				// Model ids and voice names or ids: letters, digits, dot, dash, underscore, colon.
				$raw         = trim( (string) $raw );
				$out[ $key ] = preg_match( '/^[A-Za-z0-9._:\-]{0,80}$/', $raw ) ? $raw : $default;
				if ( '' === $out[ $key ] && 0 === strpos( $key, 'model_' ) ) {
					$out[ $key ] = $default;
				}
			} else {
				$out[ $key ] = substr( sanitize_text_field( (string) $raw ), 0, 300 );
			}//end if
		}//end foreach
		return $out;
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw values (merged over the saved ones).
	 * @return array<string,mixed> Saved values.
	 */
	public static function save( array $input ) {
		$values = self::sanitize( array_merge( self::get(), $input ) );
		update_option( self::OPTION, $values );
		return $values;
	}

	/**
	 * Whether visitors may use the server for speech (a switch is on, or WPBot Pro's voice chat is).
	 *
	 * @param string $kind stt or tts.
	 * @return bool
	 */
	public static function server_allowed( $kind ) {
		$settings = self::get();
		$on       = 'stt' === $kind ? ! empty( $settings['dictate'] ) : ! empty( $settings['read'] );
		/**
		 * Whether visitors may use the speech routes although the owner's switch is off
		 * (WPBot Pro's voice chat answers true when it is on).
		 *
		 * @param bool   $on   Owner's switch.
		 * @param string $kind stt or tts.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/voice_allowed', $on, $kind );
	}

	/**
	 * The provider that listens (stt) or speaks (tts): a server provider id or "browser".
	 *
	 * @param string $kind stt or tts.
	 * @return string
	 */
	public static function resolve( $kind ) {
		$choice = (string) self::value( 'stt' === $kind ? 'stt' : 'tts' );
		if ( 'browser' === $choice ) {
			return 'browser';
		}
		$candidates = 'auto' === $choice ? self::PROVIDERS : array( $choice );
		foreach ( $candidates as $provider ) {
			if ( Provider_Settings::is_set_up( $provider ) ) {
				return $provider;
			}
		}
		return 'browser';
	}

	/**
	 * A server provider object.
	 *
	 * @param string $id openai, gemini or mistral.
	 * @return Speech_Provider|null
	 */
	public static function provider( $id ) {
		$settings = self::get();
		$key      = '';
		if ( in_array( $id, self::PROVIDERS, true ) ) {
			$provider = Provider_Settings::get( $id );
			$key      = is_array( $provider ) && isset( $provider['key'] ) ? Provider_Settings::clean_key( (string) $provider['key'] ) : '';
		}
		switch ( $id ) {
			case 'openai':
				$object = new Openai_Speech( $key, $settings['model_openai_stt'], $settings['model_openai_tts'] );
				break;
			case 'gemini':
				$object = new Gemini_Speech( $key, $settings['model_gemini_stt'], $settings['model_gemini_tts'] );
				break;
			case 'mistral':
				$object = new Mistral_Speech( $key, $settings['model_mistral_stt'], $settings['model_mistral_tts'] );
				break;
			default:
				$object = null;
		}
		/**
		 * The speech provider object for a provider id (add-ons may add their own).
		 *
		 * @param Speech_Provider|null $object Provider.
		 * @param string               $id     Provider id.
		 */
		$object = apply_filters( 'qcld_wpbot_chat/voice_provider', $object, $id );
		return $object instanceof Speech_Provider ? $object : null;
	}

	/**
	 * The voice set for a provider.
	 *
	 * @param string $id Provider id.
	 * @return string
	 */
	public static function voice_for( $id ) {
		$value = self::value( 'voice_' . sanitize_key( (string) $id ) );
		return is_string( $value ) ? $value : '';
	}
}
