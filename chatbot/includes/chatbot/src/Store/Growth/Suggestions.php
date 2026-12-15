<?php
/**
 * "Frequently bought together" (every edition; moved from WPBot Pro 0.79): suggestions with a
 * product the chat shows and after an add to cart. WooCommerce: the product's cross-sells first,
 * then upsells, then products often bought in the same orders (Copurchase, built every night from
 * the site's own completed orders), then WooCommerce's related products. Other stores (EDD in WPBot
 * Pro): items sharing a category or tag. Products already in the cart, hidden or out of stock are
 * left out.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Cart_Adapter;
use QuantumCloud\Chatbot\Store\Store_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Suggestions.
 */
final class Suggestions {

	/**
	 * Most suggestions shown.
	 */
	const MAX = 3;

	/**
	 * Merges candidate lists in order of preference, without duplicates or excluded ids (pure).
	 *
	 * @param array<string,int[]> $lists   cross_sell, upsell, bought, related (in this order of use).
	 * @param int[]               $exclude Ids to leave out (the product, the cart).
	 * @param int                 $max     Most ids.
	 * @return array<int,string> Id => where it came from.
	 */
	public static function pick( array $lists, array $exclude, $max = self::MAX ) {
		$exclude = array_map( 'intval', $exclude );
		$out     = array();
		foreach ( array( 'cross_sell', 'upsell', 'bought', 'related' ) as $kind ) {
			foreach ( isset( $lists[ $kind ] ) ? (array) $lists[ $kind ] : array() as $id ) {
				$id = (int) $id;
				if ( $id > 0 && ! isset( $out[ $id ] ) && ! in_array( $id, $exclude, true ) ) {
					$out[ $id ] = $kind;
				}
			}
		}
		// A few spare ids: some may be hidden or out of stock.
		return array_slice( $out, 0, (int) $max * 3, true );
	}

	/**
	 * The title of the card for where most suggestions came from (pure apart from translation).
	 *
	 * @param array<int,string> $picked Id => kind.
	 * @return string
	 */
	public static function title( array $picked ) {
		$first = reset( $picked );
		if ( 'cross_sell' === $first ) {
			return __( 'Goes well with it', 'chatbot' );
		}
		if ( 'upsell' === $first ) {
			return __( 'You may also like', 'chatbot' );
		}
		if ( 'bought' === $first ) {
			return __( 'Often bought together', 'chatbot' );
		}
		return __( 'Customers also look at', 'chatbot' );
	}

	/**
	 * Candidate ids for a product.
	 *
	 * @param string $store Store id.
	 * @param int    $id    Product.
	 * @return array<string,int[]>
	 */
	public static function candidates( $store, $id ) {
		/**
		 * Suggestion candidates of a product: lists of ids by kind (cross_sell, upsell, bought, related).
		 *
		 * @param array<string,int[]> $lists Lists.
		 * @param string              $store Store id.
		 * @param int                 $id    Product.
		 */
		$lists = apply_filters( 'qcld_wpbot_chat/store_suggestion_candidates', self::store_candidates( $store, $id ), (string) $store, (int) $id );
		return is_array( $lists ) ? $lists : array();
	}

	/**
	 * Candidate ids from the store.
	 *
	 * @param string $store Store id.
	 * @param int    $id    Product.
	 * @return array<string,int[]>
	 */
	private static function store_candidates( $store, $id ) {
		$id = (int) $id;
		if ( 'woocommerce' === $store && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				return array();
			}
			return array(
				'cross_sell' => array_map( 'intval', (array) $product->get_cross_sell_ids() ),
				'upsell'     => array_map( 'intval', (array) $product->get_upsell_ids() ),
				'bought'     => Copurchase::related( $id, 6 ),
				'related'    => function_exists( 'wc_get_related_products' ) ? array_map( 'intval', (array) wc_get_related_products( $id, 6 ) ) : array(),
			);
		}
		if ( 'edd' === $store ) {
			$terms = array();
			foreach ( array( 'download_category', 'download_tag' ) as $taxonomy ) {
				$ids = wp_get_post_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
				if ( is_array( $ids ) && $ids ) {
					$terms[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'term_id',
						'terms'    => array_map( 'intval', $ids ),
					);
				}
			}
			if ( ! $terms ) {
				return array();
			}
			$query = new \WP_Query(
				array(
					'post_type'           => 'download',
					'post_status'         => 'publish',
					'posts_per_page'      => 6,
					'fields'              => 'ids',
					'post__not_in'        => array( $id ),
					'orderby'             => 'rand',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'tax_query'           => array_merge( array( 'relation' => 'OR' ), $terms ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Six ids at most.
				)
			);
			return array( 'related' => array_map( 'intval', (array) $query->posts ) );
		}//end if
		return array();
	}

	/**
	 * The product last added to the cart of a store, and the ids in the cart.
	 *
	 * @param string $store Store id ('' = the cart the chat uses).
	 * @return array{store: string, id: int, cart: int[]}
	 */
	public static function last_added( $store = '' ) {
		foreach ( Store_Service::available() as $adapter ) {
			if ( ! $adapter instanceof Cart_Adapter || ( '' !== $store && $adapter->id() !== $store ) ) {
				continue;
			}
			$lines = $adapter->contents()['lines'];
			if ( $lines ) {
				$last = end( $lines );
				return array(
					'store' => $adapter->id(),
					'id'    => (int) $last['id'],
					'cart'  => array_map( 'intval', wp_list_pluck( $lines, 'id' ) ),
				);
			}
		}
		return array(
			'store' => '',
			'id'    => 0,
			'cart'  => array(),
		);
	}

	/**
	 * Suggested products for the product last added (visible, in stock).
	 *
	 * @param string $store Store id ('' = any).
	 * @return array{added: int, store: string, title: string, products: array[]}
	 */
	public static function for_cart( $store = '' ) {
		$last = self::last_added( $store );
		$out  = self::for_product( $last['store'], $last['id'], $last['cart'] );
		return $out;
	}

	/**
	 * Suggested products for a product (visible, in stock, not in the cart).
	 *
	 * @param string $store Store id.
	 * @param int    $id    Product.
	 * @param int[]  $cart  Ids in the cart (null = read the cart).
	 * @return array{added: int, store: string, title: string, products: array[]}
	 */
	public static function for_product( $store, $id, $cart = null ) {
		$out = array(
			'added'    => (int) $id,
			'store'    => (string) $store,
			'title'    => '',
			'products' => array(),
		);
		if ( ! $id || '' === (string) $store ) {
			return $out;
		}
		$catalog = null;
		foreach ( Store_Service::catalogs() as $c ) {
			if ( $c->id() === $store ) {
				$catalog = $c;
			}
		}
		if ( null === $catalog ) {
			return $out;
		}
		if ( null === $cart ) {
			$cart = array();
			if ( $catalog instanceof Cart_Adapter ) {
				$cart = array_map( 'intval', wp_list_pluck( $catalog->contents()['lines'], 'id' ) );
			}
		}
		// Products hidden from the chatbot are never suggested.
		$exclude = array_merge( array( (int) $id ), array_map( 'intval', (array) $cart ), \QuantumCloud\Chatbot\Store\Chat_Hidden::ids() );
		$picked  = self::pick( self::candidates( $store, $id ), $exclude );
		$kept    = array();
		foreach ( $picked as $pid => $kind ) {
			$p = $catalog->product( $pid );
			if ( $p && ! empty( $p['in_stock'] ) ) {
				$out['products'][] = $p;
				$kept[ $pid ]      = $kind;
			}
			if ( count( $out['products'] ) >= self::MAX ) {
				break;
			}
		}
		$out['title'] = $kept ? self::title( $kept ) : '';
		return $out;
	}
}
