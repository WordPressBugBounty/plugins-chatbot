<?php
/**
 * Switches of the WooCommerce chat features (owner, 13 December 2026: every edition): suggestions
 * ("Frequently bought together"), product comparison and back-in-stock alerts. Each is on by default.
 *
 * They live in the option qcld_wpbot_chat_growth, next to WPBot Pro's own growth settings (wishlist,
 * nudge, retention, planner), with the keys WPBot Pro used before them: related, compare and
 * stock_alerts. Saving here keeps every other key of the option, and WPBot Pro keeps these three.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

defined( 'ABSPATH' ) || exit;

/**
 * Feature switches.
 */
final class Growth_Settings {

	/**
	 * Option (shared with WPBot Pro's growth settings).
	 */
	const OPTION = 'qcld_wpbot_chat_growth';

	/**
	 * The switches.
	 */
	const KEYS = array( 'related', 'compare', 'stock_alerts' );

	/**
	 * Saved switches for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Defaults: every feature on (it only shows while a store is active).
	 *
	 * @return array<string,bool>
	 */
	public static function defaults() {
		return array_fill_keys( self::KEYS, true );
	}

	/**
	 * The switches from a saved or posted array (pure). Missing keys take the default.
	 *
	 * @param array $in Values.
	 * @return array<string,bool>
	 */
	public static function sanitize( array $in ) {
		$out = array();
		foreach ( self::defaults() as $key => $default ) {
			$out[ $key ] = array_key_exists( $key, $in ) ? ( ! empty( $in[ $key ] ) && '0' !== (string) $in[ $key ] ) : $default;
		}
		return $out;
	}

	/**
	 * Saved switches.
	 *
	 * @return array<string,bool>
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = self::sanitize( is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * Whether a feature is on.
	 *
	 * @param string $key related | compare | stock_alerts.
	 * @return bool
	 */
	public static function on( $key ) {
		$all = self::all();
		return ! empty( $all[ $key ] );
	}

	/**
	 * Saves the switches from a form: a missing box is off. Other keys of the option are kept.
	 *
	 * @param array $post Posted values (unslashed).
	 * @return array<string,bool>
	 */
	public static function save_form( array $post ) {
		$in = array();
		foreach ( self::KEYS as $key ) {
			$in[ $key ] = ! empty( $post[ self::field( $key ) ] );
		}
		return self::save( $in );
	}

	/**
	 * Saves switches; other keys of the option are kept.
	 *
	 * @param array $in Switches.
	 * @return array<string,bool>
	 */
	public static function save( array $in ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$clean = self::sanitize( array_merge( self::all(), $in ) );
		update_option( self::OPTION, array_merge( $saved, $clean ), false );
		self::$cache = $clean;
		return $clean;
	}

	/**
	 * The form field of a switch.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function field( $key ) {
		return 'qcld_wpbot_chat_growth_' . sanitize_key( $key );
	}

	/**
	 * Labels of the switches.
	 *
	 * @return array<string,array{0:string,1:string}> key => [ title, description ].
	 */
	public static function labels() {
		return array(
			'related'      => array( __( 'Frequently bought together', 'chatbot' ), __( 'Suggest products with a product the chat shows and after an add to cart: cross-sells first, then upsells, then products often bought in the same orders. Products already in the cart are left out.', 'chatbot' ) ),
			'stock_alerts' => array( __( 'Back-in-stock alerts', 'chatbot' ), __( 'Out-of-stock products offer "Tell me when it\'s back". One email goes out when the product is back; the address is used for that email only, and a request ends after 180 days.', 'chatbot' ) ),
			'compare'      => array( __( 'Product comparison', 'chatbot' ), __( '"Compare X and Y", or the Compare button on 2 or 3 products, shows price, rating, stock and key attributes side by side, each with Add to cart. The AI can compare too.', 'chatbot' ) ),
		);
	}

	/**
	 * Forgets the cached switches (tests, saves elsewhere).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$cache = null;
	}
}
