<?php
/**
 * ChatBot › Shopping (owner, 7 December 2026: "move shopping to chatbot page"; WPBot Free and WoowBot
 * Free identical): chat shopping on or off, out-of-stock products and products per list, on every site
 * with a store.
 *
 * Like ChatBot › Voice, the hosts print the menu entry and the section inside their ChatBot settings
 * form (`qcld_wpbot_chat/settings_tabs`, `qcld_wpbot_chat/settings_sections`); the section saves with
 * that form (its own nonce). The fields keep the old option names, which WPBot Free's own save also
 * reads. WPBot Pro has these settings on ChatBot › Store and turns this section off with the filter
 * `qcld_wpbot_chat/store_settings_section`.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Shopping section of the ChatBot settings.
 */
final class Store_Settings_Section {

	const ID       = 'shopping';
	const PAGE     = 'wpbot-panel';
	const NONCE    = 'qcld_wpbot_shopping_nonce';
	const ACTION   = 'qcld_wpbot_shopping_save';
	const SHOPPING = 'qcld_wpbot_chat_store_shopping';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/settings_tabs', array( __CLASS__, 'nav' ) );
		add_action( 'qcld_wpbot_chat/settings_sections', array( __CLASS__, 'section' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_save' ), 20 );
	}

	/**
	 * Whether the section shows: a store is active, the user may change settings, and the host has no
	 * other place for these settings.
	 *
	 * @return bool
	 */
	public static function shown() {
		if ( ! current_user_can( 'manage_options' ) || null === Store::store() ) {
			return false;
		}
		/**
		 * Whether ChatBot › Shopping shows (WPBot Pro: no, its ChatBot › Store has these settings).
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/store_settings_section', true );
	}

	/**
	 * Whether chat shopping is on (the owner's switch, default on).
	 *
	 * @return bool
	 */
	public static function shopping_on() {
		return '1' === (string) get_option( self::SHOPPING, '1' );
	}

	/**
	 * The section's address.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'tab'  => self::ID,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The menu entry.
	 *
	 * @param string $action The settings page address the host's entries use (admin.php?page=…).
	 * @return void
	 */
	public static function nav( $action = '' ) {
		if ( ! self::shown() ) {
			return;
		}
		$action = is_string( $action ) && 0 === strpos( $action, 'admin.php?page=' ) ? $action : 'admin.php?page=' . self::PAGE;
		echo '<li tab-data="' . esc_attr( self::ID ) . '" data-section="#section-flip-shopping"><a href="' . esc_attr( $action . '&tab=' . self::ID ) . '"> <span class="wpwbot-admin-tab-icon"><span class="dashicons dashicons-cart" aria-hidden="true"></span></span> <span class="wpwbot-admin-tab-name">' . esc_html__( 'Shopping', 'chatbot' ) . '</span> </a></li>';
	}

	/**
	 * The section (same position as the menu entry; the host's menu opens sections by position).
	 *
	 * @return void
	 */
	public static function section() {
		if ( ! self::shown() ) {
			return;
		}
		echo '<section id="section-flip-shopping" class="qcld-settings-section"><div class="qcld-wpbot-page qcld-shopping-settings">';
		echo '<h2 class="qcld-voice-title">' . esc_html__( 'Shopping', 'chatbot' ) . '</h2>';
		echo '<p class="qcwp-lead">' . esc_html__( 'What shoppers can do in the chat: find products, see them as cards and add them to the cart.', 'chatbot' ) . '</p>';
		wp_nonce_field( self::ACTION, self::NONCE );
		echo '<input type="hidden" name="qcld_wpbot_shopping_form" value="1">';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Chat shopping', 'chatbot' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( self::SHOPPING ) . '" value="1"' . checked( self::shopping_on(), true, false ) . '> ' . esc_html__( 'Product search, product cards, the cart summary and checkout links in the chat', 'chatbot' ) . '</label></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Hide', 'chatbot' ) . '</th><td><label><input type="checkbox" name="wp_chatbot_exclude_stock_out_product" value="1"' . checked( Store_Settings::hide_out_of_stock(), true, false ) . '> ' . esc_html__( 'Out-of-stock products', 'chatbot' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="qcld-shopping-ppp">' . esc_html__( 'Products per list', 'chatbot' ) . '</label></th><td><input id="qcld-shopping-ppp" type="number" min="1" max="50" class="small-text" name="qlcd_wp_chatbot_ppp" value="' . esc_attr( (string) Store_Settings::list_per_page() ) . '"><p class="description">' . esc_html__( 'Categories, featured and sale lists.', 'chatbot' ) . '</p></td></tr>';
		echo Chat_Hidden::settings_row(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in settings_row().
		if ( Growth\Growth::running() ) {
			// Bought together, back-in-stock alerts and comparison (0.89.0).
			echo Growth\Growth_Admin::switch_rows(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in switch_rows().
		}
		echo '</table>';
		if ( Growth\Growth::running() ) {
			echo Growth\Growth_Admin::status_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in status_html().
		}
		echo '</div></section>';
	}

	/**
	 * Save with the ChatBot settings form (its own nonce and capability check).
	 *
	 * @return void
	 */
	public static function maybe_save() {
		if ( empty( $_POST['qcld_wpbot_shopping_form'] ) || empty( $_POST[ self::NONCE ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::ACTION ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is checked in save().
		self::save( is_array( $post ) ? $post : array() );
	}

	/**
	 * Save posted values (the caller checked the user and the nonce). Unticked boxes are not posted.
	 *
	 * @param array $post Posted values (unslashed).
	 * @return void
	 */
	public static function save( array $post ) {
		update_option( self::SHOPPING, empty( $post[ self::SHOPPING ] ) ? '' : '1' );
		update_option( 'wp_chatbot_exclude_stock_out_product', empty( $post['wp_chatbot_exclude_stock_out_product'] ) ? '' : 1 );
		if ( isset( $post['qlcd_wp_chatbot_ppp'] ) && is_numeric( $post['qlcd_wp_chatbot_ppp'] ) ) {
			update_option( 'qlcd_wp_chatbot_ppp', max( 1, min( 50, (int) $post['qlcd_wp_chatbot_ppp'] ) ) );
		}
		if ( Growth\Growth::running() ) {
			Growth\Growth_Settings::save_form( $post );
		}
	}
}
