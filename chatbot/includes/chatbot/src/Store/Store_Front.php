<?php
/**
 * Chat shopping in the chat window (Free part): the product details panel and its script, the
 * "Products" start menu item, and the flag the hosts' widgets read (woocommerce).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Chat window part.
 */
final class Store_Front {

	/**
	 * Script handle.
	 */
	const SCRIPT = 'qcld-store-panel';

	/**
	 * Whether the panel was printed in this request.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Hooks in.
	 *
	 * @return void
	 */
	public static function init() {
		// The chat window template (templates/window.php) prints the panel here.
		add_action( 'qcld_wpwc_product_details_woocommerce', array( __CLASS__, 'print_panel' ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- the window template's existing hook.
		add_action( 'qcld_wpbot_chat/window_enqueue', array( __CLASS__, 'enqueue' ) );
		add_filter( 'qcld_wpbot_chat/menu_default_items', array( __CLASS__, 'menu_items' ), 5 );
	}

	/**
	 * Whether the chat window offers shopping (for the hosts' widget settings: "woocommerce").
	 *
	 * @return bool
	 */
	public static function widget_flag() {
		return Store::enabled();
	}

	/**
	 * Panel texts.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'page'        => __( 'View product page', 'chatbot' ),
			'more'        => __( 'Read more', 'chatbot' ),
			'less'        => __( 'Show less', 'chatbot' ),
			/* translators: %s: the option still to choose, for example "Size". */
			'choose'      => __( 'Choose %s to add this to your cart.', 'chatbot' ),
			'adding'      => __( 'Adding…', 'chatbot' ),
			'added'       => __( 'Added to your cart', 'chatbot' ),
			'keep'        => __( 'Keep shopping', 'chatbot' ),
			'cart'        => __( 'View cart', 'chatbot' ),
			'error'       => __( 'This could not be added to your cart. Please try again, or open the product page.', 'chatbot' ),
			'busy'        => __( 'Too many tries in a short time. Please wait a moment and try again.', 'chatbot' ),
			'loading'     => __( 'Loading the product…', 'chatbot' ),
			'unavailable' => __( 'This product is not available.', 'chatbot' ),
		);
	}

	/**
	 * Prints the product details panel once.
	 *
	 * @return void
	 */
	public static function print_panel() {
		if ( self::$printed ) {
			return;
		}
		self::$printed = true;
		$labels        = self::labels();
		$close         = __( 'Close product details', 'chatbot' );
		include dirname( __DIR__, 2 ) . '/templates/store/product-panel.php';
	}

	/**
	 * The panel's script, with the chat window's assets (once).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( wp_script_is( self::SCRIPT, 'enqueued' ) ) {
			return;
		}
		$file    = defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php';
		$version = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/store/product-panel.js', $file ), array( 'jquery' ), $version, true );
		wp_add_inline_script( self::SCRIPT, 'window.qcldStorePanel=' . wp_json_encode( array( 'ajaxurl' => admin_url( 'admin-ajax.php' ) ) ) . ';', 'before' );
	}

	/**
	 * "Products" in the default start menu of store sites.
	 *
	 * @param array[] $items { html, more } entries.
	 * @return array[]
	 */
	public static function menu_items( $items ) {
		$items   = (array) $items;
		$items[] = array(
			'html' => '<span class="qcld-chatbot-wildcard" data-wildcart="product">' . esc_html__( 'Products', 'chatbot' ) . '</span>',
			'more' => false,
		);
		return $items;
	}

	/**
	 * Resets the request state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$printed = false;
	}
}
