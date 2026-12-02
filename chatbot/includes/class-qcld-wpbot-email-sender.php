<?php
/**
 * AI / Settings → Notifications: one sender for every WPBot email (lead capture plan, step 3,
 * "Emails Will be Sent to, From, Reply-To → one recipients list and one sender"). The recipients list
 * is WPBot Core's card above; this card holds the From address, From name and Reply-To that ChatBot →
 * Basics → Email Setup used to show. The option names stay (qlcd_wp_chatbot_from_email, _from_name,
 * _reply_to_email), so every feature that reads them keeps working.
 *
 * WPBot Free carries the same file as WPBot Pro (same class, guarded), so the sender carries over on
 * upgrade; WPBot Free never runs next to WPBot Pro.
 *
 * @package Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'QCLD_WPBot_Email_Sender' ) ) {

	/**
	 * The sender card.
	 */
	final class QCLD_WPBot_Email_Sender {

		/**
		 * Posted field.
		 */
		const FIELD = 'wpbot_sender';

		/**
		 * Hook in.
		 *
		 * @return void
		 */
		public static function hook() {
			// After WPBot Core's recipients card (10), before "Which emails you get" (20).
			add_action( 'qcld_wpbot_chat/ai_settings_section', array( __CLASS__, 'render' ), 15 );
			add_action( 'qcld_wpbot_chat/ai_settings_save', array( __CLASS__, 'save_section' ), 15, 2 );
		}

		/**
		 * The default From address: wordpress@ the site's domain.
		 *
		 * @return string
		 */
		public static function default_from() {
			$host = wp_parse_url( get_site_url(), PHP_URL_HOST );
			return 'wordpress@' . ( is_string( $host ) ? preg_replace( '/^www\./', '', $host ) : 'localhost' );
		}

		/**
		 * Current values.
		 *
		 * @return array{from_email:string,from_name:string,reply_to:string}
		 */
		public static function values() {
			$from = (string) get_option( 'qlcd_wp_chatbot_from_email', '' );
			$name = (string) get_option( 'qlcd_wp_chatbot_from_name', '' );
			return array(
				'from_email' => '' !== $from ? $from : self::default_from(),
				'from_name'  => '' !== $name ? $name : 'WordPress',
				'reply_to'   => (string) get_option( 'qlcd_wp_chatbot_reply_to_email', '' ),
			);
		}

		/**
		 * Print the card.
		 *
		 * @param string $section Section id.
		 * @return void
		 */
		public static function render( $section ) {
			if ( 'notifications' !== $section ) {
				return;
			}
			$v = self::values();
			$f = self::FIELD;
			echo '<div class="qcwp-card wpbot-sender">';
			echo '<h2>' . esc_html__( 'Who the emails come from', 'chatbot' ) . '</h2>';
			echo '<p class="qcwp-help">' . esc_html__( 'Every WPBot email uses this sender: to you and your team, and to visitors (codes, transcripts, answers).', 'chatbot' ) . '</p>';
			echo '<input type="hidden" name="' . esc_attr( $f ) . '[present]" value="1">';
			echo '<p><label for="wpbot-sender-email"><strong>' . esc_html__( 'From address', 'chatbot' ) . '</strong></label><br>';
			echo '<input type="email" class="regular-text" id="wpbot-sender-email" name="' . esc_attr( $f ) . '[from_email]" value="' . esc_attr( $v['from_email'] ) . '"><br>';
			echo '<span class="qcwp-help">' . esc_html__( 'Use an address on your site\'s domain, so the emails are not marked as spam.', 'chatbot' ) . '</span></p>';
			echo '<p><label for="wpbot-sender-name"><strong>' . esc_html__( 'From name', 'chatbot' ) . '</strong></label><br>';
			echo '<input type="text" class="regular-text" id="wpbot-sender-name" name="' . esc_attr( $f ) . '[from_name]" value="' . esc_attr( $v['from_name'] ) . '"></p>';
			echo '<p><label for="wpbot-sender-reply"><strong>' . esc_html__( 'Reply-To (optional)', 'chatbot' ) . '</strong></label><br>';
			echo '<input type="email" class="regular-text" id="wpbot-sender-reply" name="' . esc_attr( $f ) . '[reply_to]" value="' . esc_attr( $v['reply_to'] ) . '"><br>';
			echo '<span class="qcwp-help">' . esc_html__( 'Empty: replies go to the From address.', 'chatbot' ) . '</span></p>';
			echo '</div>';
		}

		/**
		 * Save the card.
		 *
		 * @param string $section Section id.
		 * @param mixed  $post    Posted data.
		 * @return void
		 */
		public static function save_section( $section, $post ) {
			if ( 'notifications' !== $section || ! is_array( $post ) || ! isset( $post[ self::FIELD ] ) || ! is_array( $post[ self::FIELD ] ) ) {
				return;
			}
			$raw = wp_unslash( $post[ self::FIELD ] );
			if ( empty( $raw['present'] ) ) {
				return;
			}
			self::save(
				isset( $raw['from_email'] ) ? (string) $raw['from_email'] : '',
				isset( $raw['from_name'] ) ? (string) $raw['from_name'] : '',
				isset( $raw['reply_to'] ) ? (string) $raw['reply_to'] : ''
			);
		}

		/**
		 * Store the sender. An invalid From address keeps the stored one; an invalid Reply-To clears it.
		 *
		 * @param string $from_email From address.
		 * @param string $from_name  From name.
		 * @param string $reply_to   Reply-To.
		 * @return void
		 */
		public static function save( $from_email, $from_name, $reply_to ) {
			$from_email = sanitize_email( $from_email );
			if ( '' !== $from_email && is_email( $from_email ) ) {
				update_option( 'qlcd_wp_chatbot_from_email', $from_email );
			}
			update_option( 'qlcd_wp_chatbot_from_name', sanitize_text_field( $from_name ) );
			$reply_to = sanitize_email( $reply_to );
			update_option( 'qlcd_wp_chatbot_reply_to_email', is_email( $reply_to ) ? $reply_to : '' );
		}
	}
}
