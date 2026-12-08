<?php
/**
 * One-time move from WPBot Pro's old voice add-on (addons/voice-addon, stt_* options) to the voice
 * settings (owner's answer 7). Sites that used the add-on keep their switches; Google Cloud Speech and
 * Azure are gone (owner, 2 December 2026), so those sites move to "Same as AI Settings" and get a
 * Notices-bell message. The old options stay until uninstall.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Settings migration.
 */
final class Voice_Migration {

	const FLAG = 'qcld_wpbot_voice_migrated';

	/**
	 * Notice to show in the bell: '' | provider_changed | new.
	 */
	const NOTICE = 'qcld_wpbot_voice_notice';

	/**
	 * Run once.
	 *
	 * @return bool Whether settings were written.
	 */
	public static function maybe_run() {
		if ( get_option( self::FLAG ) ) {
			return false;
		}
		update_option( self::FLAG, 1 );
		if ( false !== get_option( Voice_Settings::OPTION, false ) ) {
			return false;
		}
		$values = self::from_legacy();
		if ( null === $values ) {
			// New to voice: everything stays off; the bell says the feature exists.
			update_option( self::NOTICE, 'new' );
			return false;
		}
		Voice_Settings::save( $values );
		return true;
	}

	/**
	 * Voice settings from the add-on's options, or null when the add-on was never set up.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function from_legacy() {
		$service = (string) get_option( 'stt_service', '' );
		if ( '' === $service ) {
			return null;
		}
		$on     = static function ( $option ) {
			return 'on' === get_option( $option, '' );
		};
		$values = array();
		if ( 'openai' === $service ) {
			$values['dictate']      = $on( 'stt_openai_allow_voice_control' ) ? 1 : 0;
			$values['read']         = $on( 'stt_openai_allow_read' ) ? 1 : 0;
			$values['stt']          = 'openai';
			$values['tts']          = 'openai';
			$values['voice_openai'] = (string) get_option( 'stt_openai_voice_gender', 'alloy' );
			$values['language']     = (string) get_option( 'stt_openai_lang_code', '' );
			$duration               = (int) get_option( 'stt_openai_sound_duration', 0 );
			// Old key only when AI Settings has none (one key for everything from now on).
			$old_key = trim( (string) get_option( 'stt_openai_api_key', '' ) );
			if ( '' !== $old_key && '' === trim( (string) get_option( 'open_ai_api_key', '' ) ) ) {
				update_option( 'open_ai_api_key', $old_key );
			}
		} else {
			// google, microsoft: no longer offered.
			$values['dictate']  = $on( 'stt_allow_voice_control' ) || $on( 'stt_micro_allow_voice_control' ) ? 1 : 0;
			$values['read']     = $on( 'stt_allow_read' ) ? 1 : 0;
			$values['stt']      = 'auto';
			$values['tts']      = 'auto';
			$values['language'] = (string) get_option( 'microsoft' === $service ? 'stt_micro_lang_code' : 'stt_lang_code', '' );
			$duration           = (int) get_option( 'microsoft' === $service ? 'stt_micro_sound_duration' : 'stt_sound_duration', 0 );
			update_option( self::NOTICE, 'provider_changed' );
		}//end if
		if ( $duration > 0 ) {
			$values['max_dictation'] = $duration;
		}
		return $values;
	}
}
