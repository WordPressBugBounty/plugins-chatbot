<?php
/**
 * WooCommerce chat features for every edition (owner, 13 December 2026; moved from WPBot Pro's
 * growth pack in 0.89.0, with every stored name kept):
 *
 * 1. Frequently bought together (Suggestions, Copurchase): with a product the chat shows and after
 *    an add to cart; cross-sells, then upsells, then products often bought in the same orders.
 * 2. Back-in-stock alerts (Stock_Alerts, Mailer, Privacy): "Tell me when it's back" on out-of-stock
 *    products, one email on restock, unsubscribe link, export and erase. The address is used for that
 *    email only and a request ends after 180 days.
 * 3. Product comparison (Compare): the product_compare AI tool, typed "compare X and Y" and the
 *    Compare button on product tiles; a side-by-side table with Add to cart.
 *
 * Each has a switch on ChatBot › Shopping (WPBot Pro: Store › Chat shopping), on by default. The chat
 * window's script and styles (assets/store/growth.*) load with the window, after the first touch.
 *
 * WPBot Pro registers its own growth parts (wishlist, saved-cart nudge, retention, planner) through
 * the hooks of these classes. An older WPBot Pro module that still carries its own copies keeps them,
 * and this part then stays off, so nothing runs twice (no second email, no second AI tool).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Entry point.
 */
final class Growth {

	/**
	 * Whether the features run in this request.
	 *
	 * @var bool
	 */
	private static $running = false;

	/**
	 * Hooks in (from Store::init()).
	 *
	 * @return void
	 */
	public static function init() {
		// After Store::start() (99): add-ons and WPBot Pro have registered their stores.
		add_action( 'qcld_wpbot_chat/host_ready', array( __CLASS__, 'start' ), 100 );
	}

	/**
	 * Starts the features.
	 *
	 * @return void
	 */
	public static function start() {
		if ( self::$running || self::older_pro_copies() ) {
			return;
		}
		self::$running = true;
		// The tables exist before any restock from cron or REST, and before an unsubscribe link is
		// opened, on sites that had no admin request since the update (one cached option read).
		Schema::maybe_install();
		add_filter( 'qcld_wpbot_chat/rate_limit', array( __CLASS__, 'rate_limit' ), 10, 2 );
		Privacy::init();
		Mailer::init();
		if ( is_admin() ) {
			Growth_Admin::init();
		}
		if ( null === Store::store() ) {
			return;
		}
		// Restocks are announced to requests already stored, even with chat shopping off.
		Stock_Alerts::init();
		Copurchase::init();
		Growth_Ajax::init();
		Compare::init();
		Reply_Extras::init();
		Growth_Front::init();
	}

	/**
	 * Whether the features run in this request (WPBot Pro checks it).
	 *
	 * @return bool
	 */
	public static function running() {
		return self::$running;
	}

	/**
	 * Whether an older WPBot Pro module brings its own copies of these classes (before 0.79 it had
	 * them in QuantumCloud\ChatbotPro\Store\Growth). From 0.79 that name is only an alias of this
	 * module's class.
	 *
	 * @return bool
	 */
	public static function older_pro_copies() {
		$pro = 'QuantumCloud\\ChatbotPro\\Store\\Growth\\Stock_Alerts';
		if ( ! class_exists( $pro ) ) {
			return false;
		}
		return 0 === strcasecmp( ( new \ReflectionClass( $pro ) )->getName(), $pro );
	}

	/**
	 * Bucket store_stock_alert: 10 signups an hour per visitor.
	 *
	 * @param int[]  $limit  Limit.
	 * @param string $bucket Bucket.
	 * @return int[]
	 */
	public static function rate_limit( $limit, $bucket ) {
		return 'store_stock_alert' === $bucket ? array( Growth_Ajax::SIGNUP_LIMIT, HOUR_IN_SECONDS ) : $limit;
	}

	/**
	 * Forgets the request state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$running = false;
	}
}
