<?php
/**
 * A store's orders beyond Store_Adapter::order() (Store plan, section 3.1): a customer's own list,
 * and the customer-visible details. Private staff notes are never returned.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Orders of a store.
 */
interface Order_Adapter {

	/**
	 * A logged-in customer's latest orders, newest first.
	 *
	 * @param int $user_id Customer.
	 * @param int $limit   Most orders.
	 * @return array[] Each as Store_Adapter::order() returns it, plus notes (customer notes).
	 */
	public function orders_for_user( $user_id, $limit = 10 );
}
