<?php
/**
 * Chat shopping, Free part (WoowBot plan D3, section 4.1): the store layer and basic chat shopping
 * in WPBot Free, WoowBot Free and every Pro package.
 *
 * - The store layer: adapters (WooCommerce here; others through qcld_wpbot_chat/store_adapters),
 *   the store service, search and relevance.
 * - product_search, an AI Action the model calls as a tool: up to 3 products as cards.
 * - The classic widget's catalog actions (search, categories, featured, on sale, load more), product
 *   details with variations, add to cart and the cart summary with links to the store's own cart and
 *   checkout (Legacy_Shims, Store_Ajax).
 * - "Email the shop" when nothing is found.
 *
 * Security (store plan, Phase 0): visible products only; the cached-page request policy (requests
 * from other sites refused) and a rate limit per bucket; order and login actions keep their nonce.
 *
 * WPBot Pro extends this through hooks (order status, checkout in the chat, EDD, recovery, finder,
 * insights): this part never checks for Pro.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Chat shopping, Free part.
 */
final class Store {

	/**
	 * Whether the last product search of this request found nothing (for "Email the shop").
	 *
	 * @var bool
	 */
	private static $nothing_found = false;

	/**
	 * Hooks in. Runs once, when the host registers (plugins are loaded by then).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/rate_limit', array( __CLASS__, 'rate_limit' ), 10, 2 );
		// After the host's add-ons and WPBot Pro registered (they may add store adapters).
		add_action( 'qcld_wpbot_chat/host_ready', array( __CLASS__, 'start' ), 99 );
	}

	/**
	 * Starts chat shopping when a store is active and the owner has it on.
	 *
	 * @return void
	 */
	public static function start() {
		static $started = false;
		if ( $started ) {
			return;
		}
		$started = true;
		if ( null === self::store() ) {
			return;
		}
		add_filter( 'qcld_wpbot_chat/actions', array( __CLASS__, 'actions' ) );
		add_filter( 'qcld_wpbot_chat/action_types', array( __CLASS__, 'types' ) );
		add_filter( 'qcld_wpbot_chat/reply_extras', array( __CLASS__, 'reply_extras' ) );
		if ( ! self::enabled() ) {
			return;
		}
		Legacy_Shims::init();
		Store_Ajax::init();
		Store_Front::init();
	}

	/**
	 * Whether the chat window offers shopping (product search, browsing, details and cart).
	 *
	 * @return bool
	 */
	public static function enabled() {
		// The owner's switch (ChatBot › Shopping; WPBot Pro: ChatBot › Store; default on).
		$on = Store_Settings_Section::shopping_on();
		/**
		 * Whether the chat window offers shopping when a store is active (default: the owner's switch).
		 *
		 * @param bool $on On.
		 */
		return null !== self::store() && (bool) apply_filters( 'qcld_wpbot_chat/store_chat_shopping', $on );
	}

	/**
	 * Store adapters, in order of preference.
	 *
	 * @return Store_Adapter[]
	 */
	public static function adapters() {
		/**
		 * Store adapters (WooCommerce; WPBot Pro adds Easy Digital Downloads; add others).
		 *
		 * @param Store_Adapter[] $adapters Adapters.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/store_adapters', array( new Woo_Store() ) );
	}

	/**
	 * The first store the chat sells from, or null.
	 *
	 * @return Store_Adapter|null
	 */
	public static function store() {
		return Store_Service::primary();
	}

	/**
	 * Limits of the store buckets (requests an hour per visitor; logged-in users are not limited).
	 *
	 * @param int[]  $limit  Limit.
	 * @param string $bucket Bucket.
	 * @return int[]
	 */
	public static function rate_limit( $limit, $bucket ) {
		$limits = array(
			'store_order'  => array( 10, HOUR_IN_SECONDS ),
			'store_lookup' => array( 240, HOUR_IN_SECONDS ),
			'store_cart'   => array( 120, HOUR_IN_SECONDS ),
			'store_login'  => array( 10, HOUR_IN_SECONDS ),
		);
		return isset( $limits[ $bucket ] ) ? $limits[ $bucket ] : $limit;
	}

	/**
	 * The product_search Action.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function actions( $actions ) {
		// A site that turns the store's chat answers off has no product search in the chat either.
		if ( ! self::enabled() ) {
			return $actions;
		}
		$actions['product_search'] = array(
			'id'           => 'product_search',
			'name'         => __( 'Product search', 'chatbot' ),
			'description'  => 'Search the store for products matching what the visitor wants. Returns names, prices, stock and links.',
			'tool'         => 'product_search',
			'fields'       => array(
				array(
					'name'     => 'query',
					'label'    => 'Product words to search for, for example "blue running shoes".',
					'required' => true,
				),
			),
			'steps'        => array( array( 'type' => 'store_search' ) ),
			'availability' => array(),
			'limit'        => 'lookup',
			'instructions' => 'Call product_search only when the visitor wants to find, compare or buy products, with their product words (no question first). Questions about policies, shipping, delivery, returns, care, safety, ingredients or whether something suits them are not product searches: answer them from the knowledge base. Recommend at most 3 results in one or two sentences; cards with prices and buttons appear under your answer, so do not list links. Never invent products, prices or stock.',
		);
		return $actions;
	}

	/**
	 * Step types.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function types( $types ) {
		$types['store_search'] = array( __CLASS__, 'step_search' );
		return $types;
	}

	/**
	 * Step: product search (up to 3 visible products, as cards).
	 *
	 * @param array $action Action.
	 * @param array $data   Answers (query).
	 * @return array { ok, result, cards }
	 */
	public static function step_search( array $action, array $data ) {
		$store = self::store();
		$query = isset( $data['query'] ) ? sanitize_text_field( (string) $data['query'] ) : '';
		if ( null === $store || '' === $query ) {
			return array(
				'ok'     => false,
				'result' => 'The store search is not available. Suggest browsing the shop.',
			);
		}
		// Every store the chat sells from ("Both" searches every store).
		$found = Store_Service::catalogs() ? Store_Service::products(
			array(
				'list'     => 'search',
				'query'    => $query,
				'limit'    => 3,
				'in_stock' => false,
			)
		)['items'] : $store->search( $query, 3 );
		if ( ! $found ) {
			self::$nothing_found = true;
			return array(
				'ok'     => true,
				'result' => 'No products matched "' . $query . '". Say so, suggest other words or browsing the shop, and say the visitor can email the shop (a button appears under your answer).',
			);
		}
		self::$nothing_found = false;
		$lines               = array();
		$cards               = array();
		foreach ( $found as $product ) {
			$lines[] = '- ' . $product['title'] . ' | ' . $product['price_text'] . ' | ' . ( $product['in_stock'] ? 'in stock' : 'out of stock' ) . ( '' !== $product['summary'] ? ' | ' . $product['summary'] : '' );
			$cards[] = self::card( $product );
		}
		return array(
			'ok'     => true,
			'result' => "Products found:\n" . implode( "\n", $lines ),
			'cards'  => $cards,
		);
	}

	/**
	 * A product as an answer card: "Add to cart" (simple, in stock) or "View".
	 *
	 * @param array $product Product (shape).
	 * @return array
	 */
	public static function card( array $product ) {
		return array(
			'title'  => $product['title'],
			'url'    => $product['url'],
			'image'  => $product['image'],
			'price'  => $product['price'],
			'note'   => $product['in_stock'] ? '' : __( 'Out of stock', 'chatbot' ),
			'button' => '' !== $product['cart_url'] ? array(
				'label' => __( 'Add to cart', 'chatbot' ),
				'url'   => $product['cart_url'],
			) : array(
				'label' => __( 'View', 'chatbot' ),
				'url'   => $product['url'],
			),
		);
	}

	/**
	 * "Email the shop" under an answer whose product search found nothing.
	 *
	 * @param string $html HTML so far.
	 * @return string
	 */
	public static function reply_extras( $html ) {
		if ( ! self::$nothing_found ) {
			return $html;
		}
		self::$nothing_found = false;
		return (string) $html . self::email_shop_html();
	}

	/**
	 * The "Email the shop" button (the widget's own "email us" flow sends the message).
	 *
	 * @return string
	 */
	public static function email_shop_html() {
		/**
		 * Label of the "Email the shop" button shown when no product matched.
		 *
		 * @param string $label Label.
		 */
		$label = (string) apply_filters( 'qcld_wpbot_chat/store_email_shop_label', __( 'Email the shop', 'chatbot' ) );
		return '<div class="qcld-store-email-shop"><span class="qcld-chatbot-suggest-email" role="button" tabindex="0">' . esc_html( $label ) . '</span></div>';
	}

	/**
	 * Resets the request state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$nothing_found = false;
	}
}
