<?php
/**
 * Voice in the chat window: the mic in the message box (on the window's wpbot_voice_icon hook) and the
 * script with its settings, loaded only when Dictate or Read aloud is on (or WPBot Pro's voice chat).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Rest\Routes;
use QuantumCloud\Chatbot\Settings\Ui_Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end assets.
 */
final class Voice_Assets {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/window_enqueue', array( __CLASS__, 'enqueue' ) );
		// Early, so the mic sits where the old add-on's icon was (between Try asking and file upload).
		add_action( 'wpbot_voice_icon', array( __CLASS__, 'mic' ), 5 );
	}

	/**
	 * Whether the window needs the voice script.
	 *
	 * @return bool
	 */
	public static function wanted() {
		$settings = Voice_Settings::get();
		/**
		 * Whether the chat window loads the voice script although Dictate and Read aloud are off
		 * (WPBot Pro's voice chat answers true).
		 *
		 * @param bool $wanted Dictate or Read aloud is on.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/voice_wanted', ! empty( $settings['dictate'] ) || ! empty( $settings['read'] ) );
	}

	/**
	 * Load the script and its settings with the window.
	 *
	 * @param string $file The module's main file.
	 * @return void
	 */
	public static function enqueue( $file = '' ) {
		if ( ! self::wanted() ) {
			return;
		}
		$file = '' !== (string) $file ? (string) $file : dirname( __DIR__, 2 ) . '/chatbot.php';
		$ver  = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		wp_enqueue_style( 'qcld-voice', plugins_url( 'assets/voice/voice.css', $file ), array( 'qcld-window' ), $ver );
		wp_enqueue_script( 'qcld-voice', plugins_url( 'assets/voice/voice.js', $file ), array(), $ver, true );
		wp_add_inline_script( 'qcld-voice', 'window.qcldVoiceData=' . wp_json_encode( self::front_data() ) . ';', 'before' );
	}

	/**
	 * Settings the script needs (no keys, no provider names beyond "server" or "browser").
	 *
	 * @return array<string,mixed>
	 */
	public static function front_data() {
		$settings = Voice_Settings::get();
		$data     = array(
			'tokenUrl'     => esc_url_raw( rest_url( Routes::NS . '/token' ) ),
			'rest'         => array(
				'stt' => esc_url_raw( rest_url( Routes::NS . '/voice/stt' ) ),
				'tts' => esc_url_raw( rest_url( Routes::NS . '/voice/tts' ) ),
			),
			'dictate'      => ! empty( $settings['dictate'] ),
			'read'         => ! empty( $settings['read'] ),
			'readWhen'     => (string) $settings['read_when'],
			'stt'          => 'browser' === Voice_Settings::resolve( 'stt' ) ? 'browser' : 'server',
			'tts'          => 'browser' === Voice_Settings::resolve( 'tts' ) ? 'browser' : 'server',
			'language'     => (string) $settings['language'],
			'speed'        => (float) $settings['speed'],
			'browserVoice' => (string) $settings['voice_browser'],
			'pauseMs'      => (int) $settings['pause_ms'],
			'maxDictation' => (int) $settings['max_dictation'],
			'callMinutes'  => (int) $settings['call_minutes'],
			'texts'        => array(
				'speak'        => Ui_Texts::get( 'voice_speak' ),
				'stop'         => Ui_Texts::get( 'voice_stop' ),
				'listening'    => Ui_Texts::get( 'voice_listening' ),
				'sendsOnPause' => Ui_Texts::get( 'voice_sends_on_pause' ),
				'working'      => Ui_Texts::get( 'voice_working' ),
				'readAnswer'   => Ui_Texts::get( 'voice_read_answer' ),
				'stopReading'  => Ui_Texts::get( 'voice_stop_reading' ),
				'readReplies'  => Ui_Texts::get( 'voice_read_replies' ),
				'micBlocked'   => Ui_Texts::get( 'voice_mic_blocked' ),
				'noSpeech'     => Ui_Texts::get( 'voice_no_speech' ),
				'privacy'      => Ui_Texts::get( 'voice_privacy' ),
				'unsupported'  => Ui_Texts::get( 'voice_failed' ),
				'on'           => Ui_Texts::get( 'on' ),
				'off'          => Ui_Texts::get( 'off' ),
			),
		);
		/**
		 * Voice settings for the chat window's script (WPBot Pro adds its voice chat settings).
		 *
		 * @param array $data Data.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/voice_front_data', $data );
	}

	/**
	 * The mic button in the message box.
	 *
	 * @return void
	 */
	public static function mic() {
		if ( empty( Voice_Settings::get()['dictate'] ) ) {
			return;
		}
		$label = Ui_Texts::get( 'voice_speak' );
		echo '<button type="button" id="qcw-mic" class="qcw-mic" aria-pressed="false" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg></button>';
	}
}
