<?php
/**
 * ChatBot › Voice: the Pro tabs (Voice chat, Voice messages) as information tabs where the package
 * does not have them (WPBot Free, WPBot Pro Starter and Professional), with their benefits and
 * features (owner, 7 December 2026: "The Voice under ChatBot in free does not seem to have any Pro
 * teaser and benefit/feature lists").
 *
 * No edition check and no locked controls: a teaser tab shows only while the real tab is missing
 * (WPBot Pro Master adds "chat" through qcld_wpbot_chat/voice_settings_tabs and answers
 * qcld_wpbot_chat/voice_messages_available). The teaser tabs use the real tabs' ids, so links keep
 * working after an upgrade.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Voice Pro teaser tabs.
 */
final class Voice_Pro_Teaser {

	/**
	 * Where "See WPBot Pro" goes.
	 */
	const PRO_URL = 'https://www.wpbot.pro/';

	/**
	 * Teaser tabs for the Pro tabs missing from $tabs: id => label.
	 *
	 * @param array<string,string> $tabs The real Voice tabs.
	 * @return array<string,string>
	 */
	public static function missing( array $tabs ) {
		/**
		 * Whether ChatBot › Voice shows the Pro tabs it lacks as information tabs.
		 *
		 * @param bool $show Default true.
		 */
		if ( ! apply_filters( 'qcld_wpbot_chat/voice_pro_teaser', true ) ) {
			return array();
		}
		$out = array();
		foreach ( array(
			'chat'             => __( 'Voice chat', 'chatbot' ),
			Message_Admin::TAB => __( 'Voice messages', 'chatbot' ),
		) as $id => $label ) {
			if ( ! isset( $tabs[ $id ] ) ) {
				$out[ $id ] = $label;
			}
		}
		return $out;
	}

	/**
	 * Benefits and features of a Pro tab, for the tab and for tests.
	 *
	 * @param string $id Tab id (chat or messages).
	 * @return array{lead: string, benefits: array[], features: string[]}
	 */
	public static function content( $id ) {
		return Message_Admin::TAB === $id ? self::messages_content() : self::chat_content();
	}

	/**
	 * Voice messages: benefits and features.
	 *
	 * @return array{lead: string, benefits: array[], features: string[]}
	 */
	private static function messages_content() {
		return array(
			'lead'     => __( 'Visitors leave you a voice message from the chat window, and you get it with a transcript and a summary. Available in WPBot Pro Master.', 'chatbot' ),
			'benefits' => array(
				array(
					'title' => __( 'Never miss a visitor', 'chatbot' ),
					'text'  => __( 'When nobody is online, or a visitor would rather talk than type, they record a message instead of leaving.', 'chatbot' ),
				),
				array(
					'title' => __( 'Read it in seconds', 'chatbot' ),
					'text'  => __( 'Each message comes with a transcript, a one-line summary and a topic, so you know what it is about before you play it.', 'chatbot' ),
				),
				array(
					'title' => __( 'Where you already work', 'chatbot' ),
					'text'  => __( 'Messages land in WPBot › Inbox next to your chats, and in your email with the MP3 attached.', 'chatbot' ),
				),
			),
			'features' => array(
				__( 'A recorder in the chat window: the "Voice Message" start menu item, "Leave a voice message" in the chat window menu, and the [wpbot_voice_message] shortcode for a button anywhere on your site.', 'chatbot' ),
				__( 'Transcripts with the AI providers in AI / Settings (OpenAI, Gemini or Mistral).', 'chatbot' ),
				__( 'An optional email field so you can reply; logged-in visitors are not asked.', 'chatbot' ),
				__( 'Email to the people you choose, with the recording attached up to the size you set.', 'chatbot' ),
				__( 'A longest-message limit and automatic deletion after the number of days you set.', 'chatbot' ),
				__( 'WordPress privacy tools export and erase a visitor\'s voice messages.', 'chatbot' ),
			),
		);
	}

	/**
	 * Voice chat: benefits and features.
	 *
	 * @return array{lead: string, benefits: array[], features: string[]}
	 */
	private static function chat_content() {
		return array(
			'lead'     => __( 'A hands-free conversation with your chatbot, like a phone call on your website. Available in WPBot Pro Master.', 'chatbot' ),
			'benefits' => array(
				array(
					'title' => __( 'Talk instead of type', 'chatbot' ),
					'text'  => __( 'Visitors tap once and talk. The chatbot listens, answers out loud and keeps listening, so they never touch the keyboard.', 'chatbot' ),
				),
				array(
					'title' => __( 'Feels like a real conversation', 'chatbot' ),
					'text'  => __( 'Live captions on both sides, and visitors can interrupt: the chatbot stops talking and listens.', 'chatbot' ),
				),
				array(
					'title' => __( 'Same answers, nothing lost', 'chatbot' ),
					'text'  => __( 'Your start menu, saved answers, knowledge base, forms and live chat all work by voice, and everything said is saved as an ordinary chat.', 'chatbot' ),
				),
			),
			'features' => array(
				__( 'The Send button turns into a Voice chat button while the message box is empty.', 'chatbot' ),
				__( 'A voice chat screen showing listening, thinking and speaking, with Mute, End and Type buttons.', 'chatbot' ),
				__( 'End-of-speech detection: the chatbot answers as soon as the visitor stops talking.', 'chatbot' ),
				__( 'Realtime voice with OpenAI (optional) for the fastest replies, still answering from your own start menu and knowledge base.', 'chatbot' ),
				__( 'Uses the providers you set in "Speak & listen", or the visitor\'s browser for free.', 'chatbot' ),
				__( 'A longest voice chat limit; minutes count towards the voice minutes per visitor and the AI spending limits.', 'chatbot' ),
			),
		);
	}

	/**
	 * Print a teaser tab.
	 *
	 * @param string $id Tab id.
	 * @return void
	 */
	public static function render( $id ) {
		$c = self::content( $id );
		echo '<div class="qcld-voice-teaser" data-teaser="' . esc_attr( $id ) . '">';
		echo '<p class="qcwp-lead">' . self::pill() . esc_html( $c['lead'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes.
		// Open columns, no boxes (WPBot Core admin design, owner 20 November 2026).
		echo '<div class="qcld-voice-teaser-benefits">';
		foreach ( $c['benefits'] as $benefit ) {
			echo '<div><h3>' . esc_html( $benefit['title'] ) . '</h3><p class="qcwp-help">' . esc_html( $benefit['text'] ) . '</p></div>';
		}
		echo '</div>';
		echo '<div class="qcwp-card"><h2>' . esc_html__( 'What you get', 'chatbot' ) . '</h2><ul class="qcld-voice-teaser-features">';
		foreach ( $c['features'] as $feature ) {
			echo '<li>' . esc_html( $feature ) . '</li>';
		}
		echo '</ul><div class="qcwp-actions"><a class="qcwp-btn is-primary" href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See WPBot Pro', 'chatbot' ) . '</a></div></div>';
		echo '</div>';
	}

	/**
	 * A line under "Speak & listen" that points to the Pro tabs.
	 *
	 * @param array<string,string> $teasers Teaser tabs (id => label).
	 * @return void
	 */
	public static function pointer( array $teasers ) {
		if ( empty( $teasers ) ) {
			return;
		}
		$links = array();
		foreach ( $teasers as $id => $label ) {
			$links[] = '<a href="' . esc_url( Voice_Admin::url( $id ) ) . '" data-vtab="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '<p class="wpb-strip qcld-voice-teaser-pointer">' . self::pill() . esc_html__( 'More in WPBot Pro Master:', 'chatbot' ) . ' ' . implode( ' · ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * The "Pro" mark.
	 *
	 * @return string HTML.
	 */
	public static function pill() {
		return '<span class="qcwp-pill qcld-voice-pro">' . esc_html__( 'Pro', 'chatbot' ) . '</span>';
	}
}
