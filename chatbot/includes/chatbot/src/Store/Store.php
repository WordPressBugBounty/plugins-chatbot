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
		// Bought together, back-in-stock alerts and comparison (every edition, 0.89.0).
		Growth\Growth::init();
		// "Hide from the chatbot" products (0.92.0).
		Chat_Hidden::init();
		// The store's start menu buttons only while a store is active (0.92.1).
		add_filter( 'qcld_wpbot_chat/menu_item_available', array( __CLASS__, 'menu_item_available' ), 10, 2 );
	}

	/**
	 * Start menu buttons of the store (Products, catalog, featured, sale, order status).
	 */
	const MENU_ACTIONS = array( 'action:product', 'action:catalog', 'action:featured', 'action:sale', 'action:order' );

	/**
	 * Filter `qcld_wpbot_chat/menu_item_available`: the store's buttons show only while a store
	 * (WooCommerce, Easy Digital Downloads) is active. A menu saved while WooCommerce was on kept
	 * "Products" after it was turned off, and the button did nothing (14 December 2026).
	 *
	 * @param bool  $on   Whether the item shows.
	 * @param array $item Item (key).
	 * @return bool
	 */
	public static function menu_item_available( $on, $item ) {
		if ( ! $on || ! is_array( $item ) || ! isset( $item['key'] ) || ! in_array( (string) $item['key'], self::MENU_ACTIONS, true ) ) {
			return $on;
		}
		return null !== self::store();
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
	 * Told to the AI with the products found: the cards under its answer already show them.
	 */
	const CARDS_NOTE = 'These products show as cards under your answer, with their names, prices, stock and buttons. Do not list them and do not write their prices or stock: in one or two sentences, say which one fits the visitor and why.';

	/**
	 * The answer without list lines that repeat the products shown as cards under it (a name in a
	 * bulleted or numbered line). A list the AI wrote anyway showed every product twice (wpbot.pro
	 * website session, 14 December 2026). Other lines, and lists of other things, are kept.
	 *
	 * @param string  $text  The answer.
	 * @param array[] $cards Cards shown under it (title).
	 * @return string
	 */
	public static function without_card_list( $text, array $cards ) {
		$text   = (string) $text;
		$titles = array();
		foreach ( $cards as $card ) {
			$title = is_array( $card ) && isset( $card['title'] ) ? self::plain( $card['title'] ) : '';
			if ( strlen( $title ) >= 3 ) {
				$titles[] = $title;
			}
		}
		if ( ! $titles || '' === trim( $text ) ) {
			return $text;
		}
		// Items on one line ("1. A - $5 2. B - $9") are split first.
		$lines   = preg_split( '/\r\n|\n/', (string) preg_replace( '/(?<=\S)\s+(?=\d{1,2}[.)]\s+\S)/u', "\n", $text ) );
		$kept    = array();
		$removed = 0;
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\s*(?:[-*\x{2022}\x{2013}]|\d{1,2}[.)])\s+(.+)$/u', $line, $m ) ) {
				$item = self::plain( $m[1] );
				foreach ( $titles as $title ) {
					if ( false !== strpos( $item, $title ) ) {
						++$removed;
						continue 2;
					}
				}
			}
			$kept[] = $line;
		}
		if ( ! $removed ) {
			return $text;
		}
		$out = trim( (string) preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $kept ) ) );
		return '' !== $out ? $out : __( 'Here is what I found in the shop.', 'chatbot' );
	}

	/**
	 * Text for comparing names: no tags, Markdown or entities, lower case, single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = str_replace( array( '**', '__', '`', '[', ']' ), '', $text );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * When the AI calls product_search. Worded as what to do (wpbot.pro website session, 14 December
	 * 2026): "Call product_search only when …" lost to the knowledge base rule, so "Can you show me the
	 * Master plan in your shop?" got "I can't show the Master plan in a shop" from the knowledge text
	 * and no cards (gpt-6-luna, 0 of 8 tries; 12 of 12 with this rule).
	 */
	const SEARCH_RULE = 'When the visitor wants to see, find, compare or buy a product or plan you sell (for example "show me X", "can you show me X in your shop?", "do you sell X?"), call product_search with their product words first (no question first), even when the knowledge already mentions it: the product cards under your answer are how they see and buy it, so never say you cannot show it.';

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
			'instructions' => self::SEARCH_RULE . ' Questions about policies, shipping, delivery, returns, care, safety, ingredients or whether something suits them are not product searches: answer them from the knowledge base. Recommend at most 3 results in one or two sentences: which one fits the visitor and why. Cards with the names, prices, stock and buttons appear under your answer, so do not list the products, their prices, stock or links. Never invent products, prices or stock.',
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
			// The visitor sees these as cards: a list in the answer showed every product twice (wpbot.pro
			// website session, 14 December 2026).
			'result' => "Products found:\n" . implode( "\n", $lines ) . "\n" . self::CARDS_NOTE,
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
