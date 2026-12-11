<?php
/**
 * The glass admin (owner, 6 December 2026: "a single dashboard design for WoowBot", daylight glass with
 * a sidebar; 7 December 2026: every WoowBot page in glass, Light and Dark, and the settings under
 * AI / Settings):
 * - Home: the dashboard, the first item of the host's menu, so the menu opens on it.
 * - Settings: none of its own (owner, 7 December 2026); Shopping is ChatBot › Shopping, the same in
 *   WPBot and WoowBot (Store\Store_Settings_Section).
 * - Every other page: the admin theme's glass skin (the host asks for it with qcld_admin_theme_skin)
 *   plus assets/glass/skin.css for WPBot's own header, tabs and tokens.
 *
 * Off by default. A host turns it on with the filter qcld_wpbot_chat/glass_admin and names its menu
 * with qcld_wpbot_chat/glass_menu_parent (WoowBot Free and WoowBot Pro do; WPBot does not).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Admin\Glass;

defined( 'ABSPATH' ) || exit;

/**
 * Menu, assets and saving.
 */
final class Glass_Admin {

	/** Home page slug. */
	const HOME = 'wpbot-home';

	/** Nonce action. */
	const NONCE = 'qcld_wpbot_glass';

	/** Save action (admin-ajax). */
	const SAVE = 'qcld_wpbot_glass_save';

	/** Asset handle. */
	const HANDLE = 'qcld-wpbot-glass';

	/**
	 * Hook in (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_' . self::SAVE, array( __CLASS__, 'ajax_save' ) );
		add_action( 'admin_menu', array( __CLASS__, 'first' ), PHP_INT_MAX );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Home and Settings stay the first two items, whatever order the host gives its menu later,
	 * so the menu opens on Home (WordPress links a menu to its first item).
	 *
	 * @return void
	 */
	public static function first() {
		global $submenu;
		$parent = self::parent();
		if ( ! self::enabled() || '' === $parent || empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}
		$ours  = array();
		$other = array();
		foreach ( $submenu[ $parent ] as $item ) {
			if ( isset( $item[2] ) && self::HOME === $item[2] ) {
				$ours[ $item[2] ] = $item;
			} else {
				$other[] = $item;
			}
		}
		if ( isset( $ours[ self::HOME ] ) ) {
			$submenu[ $parent ] = array_merge( array( $ours[ self::HOME ] ), $other ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the order changes.
		}
	}

	/**
	 * A body class on Home and Settings (the notices' style).
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return 'home' === self::current() && self::enabled() ? $classes . ' qcld-glass-screen' : $classes;
	}

	/**
	 * Whether the host uses the glass admin.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Use the glass Home and Settings screens (WoowBot).
		 *
		 * @param bool $on Default false.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/glass_admin', false );
	}

	/**
	 * The host's menu (parent slug) Home and Settings go in.
	 *
	 * @return string
	 */
	public static function parent() {
		/**
		 * The host menu Home and Settings open from (parent slug).
		 *
		 * @param string $parent Default ''.
		 */
		return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) apply_filters( 'qcld_wpbot_chat/glass_menu_parent', '' ) );
		// Menu slugs keep their case (wpbot_openAi).
	}

	/**
	 * Who may open Home and Settings.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'qcld_wpbot_chat/glass_capability', 'manage_options' );
	}

	/**
	 * Home and Settings, first in the host's menu.
	 *
	 * @return void
	 */
	public static function menu() {
		$parent = self::parent();
		if ( ! self::enabled() || '' === $parent ) {
			return;
		}
		add_submenu_page( $parent, __( 'Home', 'chatbot' ), __( 'Home', 'chatbot' ), self::capability(), self::HOME, array( __CLASS__, 'render_home' ), 0 );
	}

	/**
	 * Whether the current screen is Home or Settings.
	 *
	 * @return string '' | home | settings
	 */
	public static function current() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which screen is open.
		return self::HOME === $page ? 'home' : '';
	}

	/**
	 * The module's main file (asset URLs) and version.
	 *
	 * @return array{0:string,1:string}
	 */
	private static function file() {
		return array(
			defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 3 ) . '/chatbot.php',
			defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1',
		);
	}

	/**
	 * The skin on every admin page while the glass admin is on (its rules apply only under the admin
	 * theme's html.qa-glass); Home's styles and script on Home.
	 *
	 * @return void
	 */
	public static function assets() {
		if ( ! self::enabled() ) {
			return;
		}
		list( $file, $version ) = self::file();
		wp_enqueue_style( self::HANDLE . '-skin', plugins_url( 'assets/glass/skin.css', $file ), array(), $version );
		$screen = self::current();
		if ( '' === $screen ) {
			return;
		}
		wp_enqueue_style( 'qcld-wpbot-glass-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts.
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/glass/glass.css', $file ), array(), $version );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/glass/glass.js', $file ), array(), $version, true );
		wp_add_inline_script(
			self::HANDLE,
			'window.qcldGlass=' . wp_json_encode(
				array(
					'ajaxurl' => admin_url( 'admin-ajax.php' ),
					'action'  => self::SAVE,
					'nonce'   => wp_create_nonce( self::NONCE ),
					'screen'  => $screen,
					'i18n'    => array(
						'saved'  => __( 'Saved', 'chatbot' ),
						'failed' => __( 'Not saved. Try again.', 'chatbot' ),
						'on'     => Glass_Data::live_text(),
						'off'    => __( 'The chatbot is off on your store', 'chatbot' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Home.
	 *
	 * @return void
	 */
	public static function render_home() {
		$data = Glass_Data::home();
		include dirname( __DIR__, 3 ) . '/templates/glass/home.php';
	}

	/**
	 * Save changed fields (admin-ajax): values = { field id: value }.
	 *
	 * @return void
	 */
	public static function ajax_save() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! self::enabled() || ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change these settings.', 'chatbot' ) ), 403 );
		}
		$raw    = isset( $_POST['values'] ) ? json_decode( wp_unslash( (string) $_POST['values'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the "live" switch is read, as a boolean.
		$values = is_array( $raw ) ? $raw : array();
		if ( array_key_exists( 'live', $values ) ) {
			// Home's switch is the classic "Disable chatbot" option, inverted.
			update_option( 'disable_wp_chatbot', true === $values['live'] ? '' : '1' );
		}
		wp_send_json_success( array( 'values' => array( 'live' => '1' !== (string) get_option( 'disable_wp_chatbot', '' ) ) ) );
	}
}
