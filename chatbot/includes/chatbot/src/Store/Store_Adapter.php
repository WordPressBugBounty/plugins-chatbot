<?php
/**
 * One interface for the stores the chatbot sells from (chatbot features CB3).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Store adapter.
 */
interface Store_Adapter {

	/**
	 * Store id (woocommerce, edd).
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Whether the store plugin is active.
	 *
	 * @return bool
	 */
	public function available();

	/**
	 * Published, visible products matching the words.
	 *
	 * @param string $query Words.
	 * @param int    $limit Most products.
	 * @return array[] Each: id, title, url, price (HTML), price_text, image, in_stock, cart_url, summary.
	 */
	public function search( $query, $limit );

	/**
	 * An order the visitor may see: their own when logged in, else the order number with its
	 * billing email. Null when there is no such order.
	 *
	 * @param string $number  Order number.
	 * @param string $email   Billing email (guests).
	 * @param int    $user_id Logged-in user (0 = guest).
	 * @return array|null number, status, date, total, items (names), url.
	 */
	public function order( $number, $email, $user_id );
}
