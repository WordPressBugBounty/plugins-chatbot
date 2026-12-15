<?php
/**
 * Store service (Store plan, section 3): the one place every surface asks for products,
 * categories and orders. It picks the stores from the "Store for the chat" setting (auto,
 * woocommerce, edd, both) and merges their answers when there is more than one.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Store service.
 */
final class Store_Service {

	/**
	 * Category taxonomy of each store, for routing a category to its store (WPBot Pro adds
	 * Easy Digital Downloads' download_category).
	 *
	 * @return array<string,string> taxonomy => store id.
	 */
	public static function taxonomies() {
		return (array) apply_filters(
			'qcld_wpbot_chat/store_taxonomies',
			array(
				'product_cat' => 'woocommerce',
			)
		);
	}

	/**
	 * Active adapters, in order of preference.
	 *
	 * @return Store_Adapter[]
	 */
	public static function available() {
		$out = array();
		foreach ( Store::adapters() as $adapter ) {
			if ( $adapter instanceof Store_Adapter && $adapter->available() ) {
				$out[ $adapter->id() ] = $adapter;
			}
		}
		return $out;
	}

	/**
	 * The stores the chat sells from, by the owner's choice.
	 *
	 * @param string|null $choice Override (tests); null = the saved setting.
	 * @return Store_Adapter[]
	 */
	public static function stores( $choice = null ) {
		$available = self::available();
		$choice    = null === $choice ? (string) Store_Settings::get( 'store' ) : (string) $choice;
		if ( 'both' === $choice ) {
			return array_values( $available );
		}
		if ( isset( $available[ $choice ] ) ) {
			return array( $available[ $choice ] );
		}
		// Auto, or the chosen store is not active: the first active store.
		return $available ? array( reset( $available ) ) : array();
	}

	/**
	 * The first store (for the cart, order lookups by a single store, the AI's default).
	 *
	 * @return Store_Adapter|null
	 */
	public static function primary() {
		$stores = self::stores();
		return $stores ? $stores[0] : null;
	}

	/**
	 * Stores with a catalog.
	 *
	 * @return Catalog_Adapter[]
	 */
	public static function catalogs() {
		return array_values(
			array_filter(
				self::stores(),
				static function ( $store ) {
					return $store instanceof Catalog_Adapter;
				}
			)
		);
	}

	/**
	 * Categories of every store the chat sells from.
	 *
	 * @param int   $parent_id  Parent (0 = top level, -1 = all).
	 * @param int[] $exclude Term ids to leave out.
	 * @return array[] Each with a "store" key.
	 */
	public static function categories( $parent_id = -1, array $exclude = array() ) {
		$out = array();
		foreach ( self::catalogs() as $catalog ) {
			if ( (int) $parent_id > 0 ) {
				$owner = self::catalog_for_term( (int) $parent_id );
				if ( $owner !== $catalog ) {
					continue;
				}
			}
			foreach ( $catalog->categories( $parent_id, $exclude ) as $row ) {
				$row['store'] = $catalog->id();
				$out[]        = $row;
			}
		}
		return $out;
	}

	/**
	 * The catalog a category belongs to.
	 *
	 * @param int $term_id Term id.
	 * @return Catalog_Adapter|null
	 */
	public static function catalog_for_term( $term_id ) {
		$term = get_term( (int) $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}
		$map = self::taxonomies();
		foreach ( self::catalogs() as $catalog ) {
			if ( isset( $map[ $term->taxonomy ] ) && $map[ $term->taxonomy ] === $catalog->id() ) {
				return $catalog;
			}
		}
		return null;
	}

	/**
	 * A page of products from every store the chat sells from.
	 *
	 * With more than one store, each store is asked for enough products to fill the page and the
	 * lists are interleaved (one from each in turn), so both stores show up at the top. Products
	 * hidden from the chatbot are left out whatever the store (Chat_Hidden).
	 *
	 * @param array $args See Catalog_Adapter::products().
	 * @return array{items: array[], total: int}
	 */
	public static function products( array $args ) {
		$catalogs = self::catalogs();
		if ( isset( $args['list'] ) && 'category' === $args['list'] ) {
			$one      = self::catalog_for_term( isset( $args['category'] ) ? (int) $args['category'] : 0 );
			$catalogs = $one ? array( $one ) : array();
		}
		if ( ! $catalogs ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		if ( 1 === count( $catalogs ) ) {
			return Chat_Hidden::filter_found( $catalogs[0]->products( $args ) );
		}
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$limit  = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 10;
		$lists  = array();
		$total  = 0;
		foreach ( $catalogs as $catalog ) {
			$found   = Chat_Hidden::filter_found(
				$catalog->products(
					array_merge(
						$args,
						array(
							'offset' => 0,
							'limit'  => min( 50, $offset + $limit ),
						)
					)
				)
			);
			$lists[] = $found['items'];
			$total  += (int) $found['total'];
		}
		return array(
			'items' => array_slice( self::interleave( $lists ), $offset, $limit ),
			'total' => $total,
		);
	}

	/**
	 * Lists merged one item from each in turn.
	 *
	 * @param array[] $lists Lists.
	 * @return array
	 */
	public static function interleave( array $lists ) {
		$out = array();
		$max = $lists ? max( array_map( 'count', $lists ) ) : 0;
		for ( $i = 0; $i < $max; $i++ ) {
			foreach ( $lists as $list ) {
				if ( isset( $list[ $i ] ) ) {
					$out[] = $list[ $i ];
				}
			}
		}
		return $out;
	}

	/**
	 * An order the visitor may see, from any store the chat sells from.
	 *
	 * @param string $number  Order number.
	 * @param string $email   Billing email.
	 * @param int    $user_id Logged-in user.
	 * @return array|null With a "store" key.
	 */
	public static function order( $number, $email, $user_id ) {
		foreach ( self::stores() as $store ) {
			$order = $store->order( $number, $email, $user_id );
			if ( $order ) {
				$order['store'] = $store->id();
				return $order;
			}
		}
		return null;
	}
}
