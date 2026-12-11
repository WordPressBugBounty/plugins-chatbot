<?php
/**
 * Store settings (Store plan, sections 3 and 10). New settings live in one option,
 * qcld_wpbot_chat_store (not autoloaded; deleted with the chatbot's data on uninstall). Settings
 * that already exist keep their option names, so sites keep their choices and the WooCommerce
 * add-on's screen keeps working.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Store settings.
 */
final class Store_Settings {

	/**
	 * Option holding the new settings.
	 */
	const OPTION = 'qcld_wpbot_chat_store';

	/**
	 * New settings with their defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Which store the chat sells from: auto (first active), woocommerce, edd or both.
			'store'           => 'auto',
			// Checkout from the chat: panel (inside the chat) or page (the store's checkout page).
			'checkout_mode'   => 'panel',
			// With "page": open it in the same tab or a new tab.
			'checkout_tab'    => 'same',
			// Ask for email, address, shipping and coupon in the chat before paying.
			'collect_details' => 1,
			// Orders without card payment (cash on delivery, bank transfer) can be placed in the chat.
			'offline_in_chat' => 1,
			// Hours an unpaid pay link (messaging channels) stays valid before cart recovery takes over.
			'pay_link_hours'  => 24,
			// What search matches.
			'search_fields'   => array( 'title', 'sku', 'terms', 'attributes' ),
		);
	}

	/**
	 * All new settings.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return self::clean( array_merge( self::defaults(), is_array( $saved ) ? $saved : array() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves new settings (unknown keys are dropped, values cleaned).
	 *
	 * @param array $values Values.
	 * @return array Saved settings.
	 */
	public static function save( array $values ) {
		$clean = self::clean( array_merge( self::all(), $values ) );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Cleans values.
	 *
	 * @param array $v Values.
	 * @return array
	 */
	public static function clean( array $v ) {
		$d   = self::defaults();
		$out = array();

		$out['store']           = in_array( (string) $v['store'], array( 'auto', 'woocommerce', 'edd', 'both' ), true ) ? (string) $v['store'] : $d['store'];
		$out['checkout_mode']   = in_array( (string) $v['checkout_mode'], array( 'panel', 'page' ), true ) ? (string) $v['checkout_mode'] : $d['checkout_mode'];
		$out['checkout_tab']    = in_array( (string) $v['checkout_tab'], array( 'same', 'new' ), true ) ? (string) $v['checkout_tab'] : $d['checkout_tab'];
		$out['collect_details'] = empty( $v['collect_details'] ) ? 0 : 1;
		$out['offline_in_chat'] = empty( $v['offline_in_chat'] ) ? 0 : 1;
		$out['pay_link_hours']  = isset( $v['pay_link_hours'] ) && (int) $v['pay_link_hours'] > 0 ? min( 720, (int) $v['pay_link_hours'] ) : $d['pay_link_hours'];
		$fields                 = array_values( array_intersect( (array) $v['search_fields'], array( 'title', 'sku', 'terms', 'attributes', 'content' ) ) );
		$out['search_fields']   = $fields ? $fields : array( 'title' );
		return $out;
	}

	/**
	 * Products per answer in keyword search (existing option wppt_number_of_result, default 5).
	 *
	 * @return int
	 */
	public static function search_per_page() {
		$n = (int) get_option( 'wppt_number_of_result', 5 );
		return $n > 0 ? min( 50, $n ) : 5;
	}

	/**
	 * Products per page in catalog lists (existing option qlcd_wp_chatbot_ppp, default 10).
	 *
	 * @return int
	 */
	public static function list_per_page() {
		$n = (int) get_option( 'qlcd_wp_chatbot_ppp', 10 );
		return $n > 0 ? min( 50, $n ) : 10;
	}

	/**
	 * Catalog list order (existing options; the order used to be read from the "orderby" option).
	 *
	 * @return string[] [ orderby, order ].
	 */
	public static function list_order() {
		$orderby = (string) get_option( 'qlcd_woo_chatbot_product_orderby', 'title' );
		$order   = strtoupper( (string) get_option( 'qlcd_woo_chatbot_product_order', 'ASC' ) );
		return array(
			in_array( $orderby, array( 'title', 'date', 'price', 'popularity', 'rand', 'menu_order' ), true ) ? $orderby : 'title',
			'DESC' === $order ? 'DESC' : 'ASC',
		);
	}

	/**
	 * Keyword search order (existing options wppt_result_orderby / wppt_result_order; "none" = relevance).
	 *
	 * @return string[] [ orderby, order ].
	 */
	public static function search_order() {
		$orderby = (string) get_option( 'wppt_result_orderby', 'none' );
		$order   = strtoupper( (string) get_option( 'wppt_result_order', 'ASC' ) );
		return array(
			in_array( $orderby, array( 'title', 'date', 'price', 'popularity', 'rand' ), true ) ? $orderby : 'relevance',
			'DESC' === $order ? 'DESC' : 'ASC',
		);
	}

	/**
	 * Whether out-of-stock products are hidden (existing option wp_chatbot_exclude_stock_out_product).
	 *
	 * @return bool
	 */
	public static function hide_out_of_stock() {
		return 1 === (int) get_option( 'wp_chatbot_exclude_stock_out_product' );
	}

	/**
	 * Category ids left out of the chat (existing option qlcd_chatbot_exclude_category_list).
	 *
	 * @return int[]
	 */
	public static function excluded_categories() {
		$list = maybe_unserialize( get_option( 'qlcd_chatbot_exclude_category_list' ) );
		return array_values( array_filter( array_map( 'absint', is_array( $list ) ? $list : array() ) ) );
	}

	/**
	 * The owner's stop words (existing option qlcd_wp_chatbot_stop_words, comma separated).
	 *
	 * @return string[]
	 */
	public static function stop_words() {
		$words = get_option( 'qlcd_wp_chatbot_stop_words', '' );
		return is_string( $words ) && '' !== $words ? array_filter( array_map( 'trim', explode( ',', $words ) ) ) : array();
	}
}
