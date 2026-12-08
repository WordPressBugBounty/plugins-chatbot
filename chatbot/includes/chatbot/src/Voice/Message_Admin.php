<?php
/**
 * ChatBot › Voice › Voice messages: the settings tab (shown when voice messages are available, that
 * is WPBot Pro Master), saved with the ChatBot settings form through Voice_Admin.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Voice messages settings tab.
 */
final class Message_Admin {

	/**
	 * Tab id.
	 */
	const TAB = 'messages';

	/**
	 * Print the tab's fields.
	 *
	 * @return void
	 */
	public static function render() {
		$s = Message_Settings::get();
		$n = 'voice_messages';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Voice messages', 'chatbot' ) . '</h2>';
		echo '<p class="qcwp-help">' . esc_html__( 'Visitors record a message in the chat window when they would rather talk than type, or when nobody is online. You get it in WPBot › Inbox with a transcript, and by email with the MP3 attached.', 'chatbot' ) . '</p>';
		Voice_Admin::check( $n . '[enabled]', ! empty( $s['enabled'] ), __( 'Let visitors leave voice messages', 'chatbot' ), __( 'The "Voice Message" start menu item opens the recorder in the chat window (ChatBot › Start Menu). The [wpbot_voice_message] shortcode adds a button anywhere.', 'chatbot' ) );
		Voice_Admin::check( $n . '[menu]', ! empty( $s['menu'] ), __( 'Show "Leave a voice message" in the chat window menu', 'chatbot' ), __( 'In the three-dot menu at the top of the chat window.', 'chatbot' ) );
		Voice_Admin::check( $n . '[ask_email]', ! empty( $s['ask_email'] ), __( 'Ask for an email address', 'chatbot' ), __( 'So you can reply. Logged-in visitors are not asked.', 'chatbot' ) );
		echo '<div class="qcwp-two">';
		Voice_Admin::number( $n . '[max_seconds]', (int) $s['max_seconds'], 15, 300, __( 'Longest message', 'chatbot' ), __( 'seconds', 'chatbot' ) );
		echo '</div></div>';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Transcript', 'chatbot' ) . '</h2>';
		Voice_Admin::check( $n . '[transcribe]', ! empty( $s['transcribe'] ), __( 'Write out each message', 'chatbot' ), __( 'With the speech provider in Speak & listen (OpenAI, Gemini or Mistral from AI Settings), counted in AI spending under Voice. WPBot Pro adds a one-line summary. Without a speech provider, messages arrive without a transcript.', 'chatbot' ) );
		echo '</div>';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Email', 'chatbot' ) . '</h2>';
		Voice_Admin::check( $n . '[email]', ! empty( $s['email'] ), __( 'Email each new voice message', 'chatbot' ), __( 'Sent when the transcript is ready, or after 2 minutes without one.', 'chatbot' ) );
		Voice_Admin::check( $n . '[attach]', ! empty( $s['attach'] ), __( 'Attach the MP3', 'chatbot' ), __( 'So you can download it from the email. Copies in mailboxes are not deleted when the audio is deleted here.', 'chatbot' ) );
		echo '<label class="qcwp-label" for="qcwp-vm-recipients">' . esc_html__( 'Send to', 'chatbot' ) . '</label>';
		echo '<input type="text" class="qcwp-input" id="qcwp-vm-recipients" name="' . esc_attr( $n . '[recipients]' ) . '" value="' . esc_attr( (string) $s['recipients'] ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '">';
		echo '<p class="qcwp-help">' . esc_html__( 'Addresses separated by commas. Empty: the address in Notifications, else the site\'s admin address.', 'chatbot' ) . '</p>';
		echo '<div class="qcwp-two">';
		Voice_Admin::number( $n . '[attach_max_mb]', (int) $s['attach_max_mb'], 1, 20, __( 'Largest attachment', 'chatbot' ), __( 'MB (larger files are linked)', 'chatbot' ) );
		echo '</div></div>';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Keeping recordings', 'chatbot' ) . '</h2><div class="qcwp-two">';
		Voice_Admin::number( $n . '[retention_days]', (int) $s['retention_days'], 0, 3650, __( 'Delete the audio after', 'chatbot' ), __( 'days (0 = keep)', 'chatbot' ) );
		echo '</div><p class="qcwp-help">' . esc_html__( 'The transcript and details stay. Recordings are private: only administrators can play them. Voice messages are included in the WordPress personal data export and erase tools.', 'chatbot' ) . '</p></div>';
	}

	/**
	 * Save the tab's posted values (Voice_Admin checked the user and the nonce).
	 *
	 * @param array $post Posted values (unslashed).
	 * @return void
	 */
	public static function save( array $post ) {
		if ( ! isset( $post['voice_messages'] ) || ! is_array( $post['voice_messages'] ) ) {
			return;
		}
		$values = $post['voice_messages'];
		// Unticked boxes are not posted.
		foreach ( array( 'enabled', 'menu', 'ask_email', 'transcribe', 'email', 'attach' ) as $box ) {
			$values[ $box ] = empty( $values[ $box ] ) ? 0 : 1;
		}
		Message_Settings::save( $values );
		if ( ! empty( $values['enabled'] ) ) {
			Message_Store::maybe_install();
		}
	}
}
