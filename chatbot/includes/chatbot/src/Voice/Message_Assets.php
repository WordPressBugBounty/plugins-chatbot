<?php
/**
 * Voice messages in the chat window: the recorder (assets/voice/voice-message.js, with lamejs loaded
 * when it opens), the "Voice Message" start menu item, the "Leave a voice message" button in the
 * offline offer, and the [wpbot_voice_message] shortcode (the old add-on's [wpbotvoicemessage] and
 * [wpbotvoicemessage-click] are aliases). Nothing loads or shows unless voice messages are on.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Leads\Lead_Settings;
use QuantumCloud\Chatbot\Leads\Leads;
use QuantumCloud\Chatbot\Rest\Routes;
use QuantumCloud\Chatbot\Settings\Ui_Texts;

defined( 'ABSPATH' ) || exit;

/**
 * Voice message front end.
 */
final class Message_Assets {

	/**
	 * Shortcodes: the new one and the old add-on's.
	 */
	const SHORTCODES = array( 'wpbot_voice_message', 'wpbotvoicemessage', 'wpbotvoicemessage-click' );

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/window_enqueue', array( __CLASS__, 'enqueue' ) );
		// The start menu item and the host's chat script read this option: off unless voice messages are on.
		add_filter( 'option_disable_voice_message', array( __CLASS__, 'menu_off' ) );
		add_filter( 'default_option_disable_voice_message', array( __CLASS__, 'menu_off' ) );
		// After the old add-on (retired), so these win while both are present.
		add_action( 'init', array( __CLASS__, 'shortcodes' ), 99 );
	}

	/**
	 * The legacy "disable voice message" option as the chat sees it: '1' while voice messages are off.
	 * The admin screens keep the stored value.
	 *
	 * @param mixed $value Stored value.
	 * @return mixed
	 */
	public static function menu_off( $value ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $value;
		}
		return Messages::on() ? $value : '1';
	}

	/**
	 * Register the shortcodes.
	 *
	 * @return void
	 */
	public static function shortcodes() {
		foreach ( self::SHORTCODES as $tag ) {
			add_shortcode( $tag, array( __CLASS__, 'shortcode' ) );
		}
	}

	/**
	 * The shortcode: a button that opens the chat window's recorder ('' while voice messages are off).
	 *
	 * @param array|string $atts    label.
	 * @param string       $content Button text (optional).
	 * @return string
	 */
	public static function shortcode( $atts = array(), $content = '' ) {
		if ( ! Messages::on() ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'label' => '' ), (array) $atts );
		$label = trim( wp_strip_all_tags( '' !== trim( (string) $content ) ? (string) $content : (string) $atts['label'] ) );
		if ( '' === $label ) {
			$label = Ui_Texts::get( 'vm_leave' );
		}
		return '<button type="button" class="qcw-vm-open-btn"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="11" rx="3" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span>' . esc_html( $label ) . '</span></button>';
	}

	/**
	 * The "Leave a voice message" button for the offline offers ('' while voice messages are off).
	 *
	 * @return string
	 */
	public static function leave_html() {
		if ( ! Messages::on() ) {
			return '';
		}
		return '<span class="qcld-chat-common qcw-vm-leave" role="button" tabindex="0">' . esc_html( Ui_Texts::get( 'vm_leave' ) ) . '</span>';
	}

	/**
	 * Load the recorder with the chat window.
	 *
	 * @param string $file The module's main file.
	 * @return void
	 */
	public static function enqueue( $file = '' ) {
		if ( ! Messages::on() ) {
			return;
		}
		$file = '' !== (string) $file ? (string) $file : dirname( __DIR__, 2 ) . '/chatbot.php';
		$ver  = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		wp_enqueue_style( 'qcld-voice-message', plugins_url( 'assets/voice/voice-message.css', $file ), array(), $ver );
		wp_enqueue_script( 'qcld-voice-message', plugins_url( 'assets/voice/voice-message.js', $file ), array(), $ver, true );
		wp_add_inline_script( 'qcld-voice-message', 'window.qcldVoiceMessageData=' . wp_json_encode( self::front_data( $file ) ) . ';', 'before' );
	}

	/**
	 * What the recorder needs.
	 *
	 * @param string $file The module's main file.
	 * @return array<string,mixed>
	 */
	public static function front_data( $file = '' ) {
		$file    = '' !== (string) $file ? (string) $file : dirname( __DIR__, 2 ) . '/chatbot.php';
		$s       = Message_Settings::get();
		$ver     = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		$logged  = is_user_logged_in();
		$ask     = ! empty( $s['ask_email'] ) && ! $logged;
		$consent = $ask && Lead_Settings::get( 'consent' ) ? Lead_Settings::consent_text_shown() : '';
		$data    = array(
			'tokenUrl'     => esc_url_raw( rest_url( Routes::NS . '/token' ) ),
			'url'          => esc_url_raw( rest_url( Routes::NS . '/voice/message' ) ),
			'lameUrl'      => esc_url_raw( add_query_arg( 'ver', $ver, plugins_url( 'assets/voice/lame/lame.min.js', $file ) ) ),
			'maxSeconds'   => (int) $s['max_seconds'],
			'askEmail'     => $ask,
			'loggedIn'     => $logged,
			'consent'      => $consent,
			'menu'         => ! empty( $s['menu'] ),
			// Names the chat stores when the visitor gave none: never prefilled as "Your name".
			'placeholders' => Leads::placeholder_names(),
			'texts'        => array(
				'title'       => Ui_Texts::get( 'vm_leave' ),
				'intro'       => Ui_Texts::get( 'vm_intro' ),
				'record'      => Ui_Texts::get( 'vm_record' ),
				'stop'        => Ui_Texts::get( 'vm_stop' ),
				'again'       => Ui_Texts::get( 'vm_again' ),
				'send'        => Ui_Texts::get( 'vm_send' ),
				'cancel'      => Ui_Texts::get( 'vm_cancel' ),
				'close'       => Ui_Texts::get( 'vm_close' ),
				'name'        => Ui_Texts::get( 'vm_name' ),
				'email'       => Ui_Texts::get( 'vm_email' ),
				'sending'     => Ui_Texts::get( 'vm_sending' ),
				'thanks'      => Ui_Texts::get( 'vm_thanks' ),
				'inChat'      => Ui_Texts::get( 'vm_in_chat' ),
				'tooShort'    => Ui_Texts::get( 'vm_too_short' ),
				'needEmail'   => Ui_Texts::get( 'vm_need_email' ),
				'failed'      => Ui_Texts::get( 'vm_failed' ),
				'privacy'     => Ui_Texts::get( 'vm_privacy' ),
				'micBlocked'  => Ui_Texts::get( 'voice_mic_blocked' ),
				'unsupported' => Ui_Texts::get( 'voice_failed' ),
			),
		);
		/**
		 * Settings for the voice message recorder.
		 *
		 * @param array $data Data.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/voice_message_front_data', $data );
	}
}
