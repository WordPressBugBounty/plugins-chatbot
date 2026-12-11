<?php
/**
 * A store's cart (Store plan, section 3.1). Every change runs the store's own validation
 * (WooCommerce's add-to-cart validation, EDD's purchase limits).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Cart of a store.
 */
interface Cart_Adapter {

	/**
	 * Adds a product.
	 *
	 * @param int   $id     Product id.
	 * @param int   $qty    Quantity.
	 * @param array $option Chosen option: WooCommerce variation_id and attribute_* values, or EDD price_id.
	 * @return array{ok: bool, message: string}
	 */
	public function add( $id, $qty = 1, array $option = array() );

	/**
	 * Changes a line's quantity (0 removes it).
	 *
	 * @param string $key Cart line key.
	 * @param int    $qty Quantity.
	 * @return bool
	 */
	public function set_quantity( $key, $qty );

	/**
	 * Removes a line.
	 *
	 * @param string $key Cart line key.
	 * @return bool
	 */
	public function remove( $key );

	/**
	 * What is in the cart.
	 *
	 * @return array{lines: array[], count: int, subtotal: string, total: string, coupons: string[]}
	 *         Each line: key, id, name, option, qty, price (HTML), url.
	 */
	public function contents();

	/**
	 * Applies a coupon or discount code.
	 *
	 * @param string $code Code.
	 * @return array{ok: bool, message: string}
	 */
	public function apply_coupon( $code );

	/**
	 * Cart and checkout addresses.
	 *
	 * @return array{cart: string, checkout: string}
	 */
	public function urls();
}
