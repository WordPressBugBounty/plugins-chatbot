<?php
/**
 * The chat window side of the WooCommerce chat features:
 *
 * - assets/store/growth.js and growth.css, enqueued with the chat window's assets
 *   (qcld_wpbot_chat/window_enqueue), so the Lazy Loader holds them until the first touch. Nothing is
 *   added to the page before that (front-end load rule, guard spec 173).
 * - The product panel's extras (qcld_wpbot_chat/store_product_details_extras): "Email me when it is
 *   back" for an out-of-stock product and "Goes well with it" suggestions.
 * - The Compare button on product tiles (qcld_wpbot_chat/store_tile_extras).
 * - Suggestions under the chat's cart summary (qcld_wpbot_store_cart_footer_html).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Chat window part.
 */
final class Growth_Front {

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'qcld-store-growth';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/window_enqueue', array( __CLASS__, 'enqueue' ) );
		add_filter( 'qcld_wpbot_chat/store_product_details_extras', array( __CLASS__, 'panel_extras' ), 10, 2 );
		add_filter( 'qcld_wpbot_chat/store_tile_extras', array( __CLASS__, 'tile_extras' ), 10, 2 );
		// The chat's cart summary (WPBot Free's widget shows it after an add to cart in the panel).
		add_filter( 'qcld_wpbot_store_cart_footer_html', array( __CLASS__, 'cart_footer' ), 20 ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- the hosts' existing hook name.
	}

	/**
	 * Suggestions for the product last added, under the chat's cart summary.
	 *
	 * @param string $html HTML so far.
	 * @return string
	 */
	public static function cart_footer( $html ) {
		if ( ! Growth_Settings::on( 'related' ) ) {
			return (string) $html;
		}
		$found = Suggestions::for_cart();
		return (string) $html . Growth_Cards::related( $found['products'], $found['title'], $found['added'] );
	}

	/**
	 * Whether any feature is on while the chat sells.
	 *
	 * @return bool
	 */
	public static function wanted() {
		return Store::enabled() && ( Growth_Settings::on( 'related' ) || Growth_Settings::on( 'compare' ) || Growth_Settings::on( 'stock_alerts' ) );
	}

	/**
	 * The script's settings: switches, texts and the out-of-stock product of this page. No visitor
	 * data (pages may be cached), apart from a logged-in visitor's nonce.
	 *
	 * @return array
	 */
	public static function config() {
		return array(
			'ajaxurl'      => admin_url( 'admin-ajax.php' ),
			'action'       => Growth_Ajax::ACTION,
			// Logged-in visitors only, when a host sets the action (WPBot Pro); their pages are not cached.
			'nonce'        => is_user_logged_in() && '' !== Growth_Ajax::nonce_action() ? wp_create_nonce( Growth_Ajax::nonce_action() ) : '',
			'related'      => Growth_Settings::on( 'related' ),
			'compare'      => Growth_Settings::on( 'compare' ),
			'stock'        => Growth_Settings::on( 'stock_alerts' ),
			'out_of_stock' => self::out_of_stock_page(),
			'labels'       => array(
				/* translators: %d: number of products chosen. */
				'compare_n' => __( 'Compare %d products', 'chatbot' ),
				'pick_more' => __( 'Choose one more product to compare.', 'chatbot' ),
				'max'       => __( 'You can compare up to 3 products.', 'chatbot' ),
				'added'     => __( 'Added to your cart', 'chatbot' ),
				'error'     => __( 'Something went wrong. Please try again.', 'chatbot' ),
				'busy'      => __( 'Too many tries in a short time. Please wait a moment and try again.', 'chatbot' ),
			),
		);
	}

	/**
	 * The out-of-stock WooCommerce product this page shows (0 = none).
	 *
	 * @return int
	 */
	public static function out_of_stock_page() {
		if ( ! Growth_Settings::on( 'stock_alerts' ) || ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		$p = wc_get_product( get_queried_object_id() );
		// No back-in-stock offer in the chat for a product hidden from the chatbot.
		return $p && ! $p->is_in_stock() && ! \QuantumCloud\Chatbot\Store\Chat_Hidden::is_hidden( $p->get_id() ) ? (int) $p->get_id() : 0;
	}

	/**
	 * Script and styles, with the chat window's assets.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( wp_script_is( self::HANDLE, 'enqueued' ) || ! self::wanted() ) {
			return;
		}
		$file    = defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 3 ) . '/chatbot.php';
		$version = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/store/growth.css', $file ), array(), $version );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/store/growth.js', $file ), array( 'jquery' ), $version, true );
		wp_add_inline_script( self::HANDLE, 'window.qcldStoreGrowth=' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	/**
	 * Extras under a product in the panel (WooCommerce).
	 *
	 * @param string $html HTML so far.
	 * @param int    $id   Product.
	 * @return string
	 */
	public static function panel_extras( $html, $id ) {
		$p = Stock_Alerts::product( (int) $id );
		if ( ! $p ) {
			return (string) $html;
		}
		$html = (string) $html;
		if ( empty( $p['in_stock'] ) && Growth_Settings::on( 'stock_alerts' ) ) {
			$html .= Growth_Cards::stock_button( $p, true );
		}
		if ( Growth_Settings::on( 'related' ) ) {
			$found = Suggestions::for_product( (string) $p['store'], (int) $p['id'] );
			$html .= Growth_Cards::panel_related( $found['products'], $found['title'] );
		}
		return $html;
	}

	/**
	 * The Compare button on a tile.
	 *
	 * @param string $html HTML so far.
	 * @param array  $p    Product.
	 * @return string
	 */
	public static function tile_extras( $html, $p ) {
		if ( ! is_array( $p ) || empty( $p['id'] ) || ! Growth_Settings::on( 'compare' ) ) {
			return (string) $html;
		}
		return (string) $html . Growth_Cards::compare_pick( $p );
	}
}
