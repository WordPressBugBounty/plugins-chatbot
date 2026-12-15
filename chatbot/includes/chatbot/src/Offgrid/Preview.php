<?php
/**
 * "Show the chatbot to visitors" off (option disable_wp_chatbot, the hosts' "Disable ChatBot"):
 * visitors don't see the chatbot, the site's administrators still do, tagged "Only you can see
 * this", so they can set it up and test it first (owner, 13 December 2026).
 *
 * The option reads as off for an administrator on the front end, so every check (this module and
 * the hosts' load checks) shows them the chatbot; settings screens still read the saved value.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Admin preview of a hidden chatbot.
 */
final class Preview {

	/**
	 * Hook the preview.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'option_disable_wp_chatbot', array( __CLASS__, 'option' ) );
		add_action( 'wp_footer', array( __CLASS__, 'tag' ), 99 );
	}

	/**
	 * Whether this request is an administrator looking at the front end.
	 *
	 * @return bool
	 */
	public static function admin_on_front() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! did_action( 'init' ) ) {
			return false;
		}
		/**
		 * Who sees a chatbot hidden from visitors (default: users who can manage the site).
		 *
		 * @param bool $can Can.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/preview_hidden_bot', current_user_can( 'manage_options' ) );
	}

	/**
	 * The saved "Disable ChatBot" value, or off for an administrator on the front end.
	 *
	 * @param mixed $value Saved value.
	 * @return mixed
	 */
	public static function option( $value ) {
		if ( '1' === (string) $value && self::admin_on_front() ) {
			return '';
		}
		return $value;
	}

	/**
	 * The "Only you can see this" tag next to the chat button.
	 *
	 * @return void
	 */
	public static function tag() {
		remove_filter( 'option_disable_wp_chatbot', array( __CLASS__, 'option' ) );
		$hidden = '1' === (string) get_option( 'disable_wp_chatbot', '' );
		add_filter( 'option_disable_wp_chatbot', array( __CLASS__, 'option' ) );
		if ( ! $hidden || ! self::admin_on_front() ) {
			return;
		}
		echo '<div class="wpb-preview-tag" role="note" style="position:fixed;z-index:2147483646;bottom:8px;left:50%;transform:translateX(-50%);padding:6px 12px;border-radius:99px;background:#161616;color:#fff;font:600 12px/1.4 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;box-shadow:0 4px 12px rgba(0,0,0,.2)">'
			. esc_html__( 'Only you can see this chatbot. Visitors don\'t see it yet.', 'chatbot' )
			. '</div>';
	}
}
