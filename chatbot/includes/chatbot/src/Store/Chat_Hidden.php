<?php
/**
 * "Hide from the chatbot" (owner, 14 December 2026): a product that stays in the shop, in site search,
 * on its own page and in the knowledge base, but is never listed, shown as a card or recommended in the
 * chat.
 *
 * The flag is product post meta `_qcld_wpbot_chat_hidden` = 'yes', set on the product edit screen
 * (Product data › General), in quick edit and in bulk edit (Chat_Hidden_Admin). This class is the one
 * place every chat surface asks:
 * - Woo_Store::product() refuses a hidden product, and the filter `qcld_wpbot_chat/store_product_visible`
 *   says no for it (WPBot Pro's store guard, Easy Digital Downloads and the chat's details, compare,
 *   back-in-stock and suggestion lists all go through one of the two);
 * - Woo_Store's list and search queries leave the hidden ids out, so totals and "Load more" are right;
 * - a host's own product queries leave them out with exclude_from_query(), the query var
 *   `qcld_wpbot_chat_hidden` on a WP_Query, or scope() for a whole chat request (legacy AJAX lists).
 *
 * Knowledge base indexing, site search and the AI's current-page context are not changed: the AI can
 * still mention the product when the knowledge base says it fits.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Products hidden from the chat.
 */
final class Chat_Hidden {

	/**
	 * Product meta key ('yes' = hidden from the chat).
	 */
	const META = '_qcld_wpbot_chat_hidden';

	/**
	 * WP_Query variable: true leaves hidden products out of that query.
	 */
	const QUERY_VAR = 'qcld_wpbot_chat_hidden';

	/**
	 * Object cache key and group of the hidden ids.
	 */
	const CACHE_KEY   = 'hidden_ids';
	const CACHE_GROUP = 'qcld_wpbot_chat';

	/**
	 * Most hidden ids read (a handful in practice).
	 */
	const MAX = 1000;

	/**
	 * Hidden ids of this request (null = not read yet).
	 *
	 * @var int[]|null
	 */
	private static $ids = null;

	/**
	 * Whether every product query of this request leaves hidden products out (scope()).
	 *
	 * @var bool
	 */
	private static $scoped = false;

	/**
	 * Hooks in (from Store::init(), every edition, with or without chat shopping on).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/store_product_visible', array( __CLASS__, 'visible' ), 5, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'pre_get_posts' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			Chat_Hidden_Admin::init();
		}
	}

	/**
	 * Whether a value means "hidden".
	 *
	 * @param mixed $value Stored or posted value.
	 * @return bool
	 */
	public static function flag( $value ) {
		return in_array( is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '', array( 'yes', '1', 'on', 'true' ), true );
	}

	/**
	 * Whether a product (or a variation's parent) is hidden from the chat.
	 *
	 * @param int $id Product id.
	 * @return bool
	 */
	public static function is_hidden( $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		if ( null !== self::$ids ) {
			if ( in_array( $id, self::$ids, true ) ) {
				return true;
			}
		} elseif ( function_exists( 'get_post_meta' ) && self::flag( get_post_meta( $id, self::META, true ) ) ) {
			return true;
		}
		$parent = function_exists( 'wp_get_post_parent_id' ) ? (int) wp_get_post_parent_id( $id ) : 0;
		return $parent > 0 && $parent !== $id && self::is_hidden( $parent );
	}

	/**
	 * Every hidden product id (read once a request, kept in the object cache until a flag changes).
	 *
	 * @return int[]
	 */
	public static function ids() {
		if ( null !== self::$ids ) {
			return self::$ids;
		}
		$cached = function_exists( 'wp_cache_get' ) ? wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP ) : false;
		if ( is_array( $cached ) ) {
			self::$ids = array_map( 'intval', $cached );
			return self::$ids;
		}
		global $wpdb;
		$ids = array();
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_col' ) && method_exists( $wpdb, 'prepare' ) && isset( $wpdb->postmeta ) ) {
			$ids = (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One indexed meta key; cached below.
				$wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id DESC LIMIT %d", self::META, 'yes', self::MAX )
			);
		}
		self::$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( function_exists( 'wp_cache_set' ) ) {
			wp_cache_set( self::CACHE_KEY, self::$ids, self::CACHE_GROUP );
		}
		return self::$ids;
	}

	/**
	 * Ids without the hidden ones (order kept).
	 *
	 * @param int[] $ids Ids.
	 * @return int[]
	 */
	public static function filter_ids( array $ids ) {
		$hidden = self::ids();
		$ids    = array_map( 'intval', $ids );
		if ( ! $hidden ) {
			return array_values( $ids );
		}
		return array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $hidden ) {
					return ! in_array( (int) $id, $hidden, true );
				}
			)
		);
	}

	/**
	 * A store's answer (items, total) without hidden products, for stores whose own queries do not
	 * know the flag (Easy Digital Downloads, other adapters).
	 *
	 * @param array $found { items: array[], total: int }.
	 * @return array
	 */
	public static function filter_found( $found ) {
		$found = is_array( $found ) ? $found : array();
		$items = isset( $found['items'] ) && is_array( $found['items'] ) ? $found['items'] : array();
		$kept  = array();
		foreach ( $items as $item ) {
			if ( ! self::is_hidden( self::id_of( $item ) ) ) {
				$kept[] = $item;
			}
		}
		$found['items'] = $kept;
		$found['total'] = max( count( $kept ), ( isset( $found['total'] ) ? (int) $found['total'] : 0 ) - ( count( $items ) - count( $kept ) ) );
		return $found;
	}

	/**
	 * WP_Query arguments that leave hidden products out: removed from post__in when the query is
	 * limited to ids (an empty result stays empty), else added to post__not_in (WordPress ignores
	 * post__not_in when post__in is set).
	 *
	 * @param array      $query  Query arguments.
	 * @param int[]|null $hidden Hidden ids (null = ids()).
	 * @return array
	 */
	public static function exclude_from_query( array $query, $hidden = null ) {
		$hidden = null === $hidden ? self::ids() : array_map( 'intval', (array) $hidden );
		if ( ! $hidden ) {
			return $query;
		}
		$in = isset( $query['post__in'] ) ? array_values( array_filter( array_map( 'intval', (array) $query['post__in'] ) ) ) : array();
		if ( isset( $query['post__in'] ) && array( 0 ) === array_values( array_map( 'intval', (array) $query['post__in'] ) ) ) {
			// Already "no result".
			return $query;
		}
		if ( $in ) {
			$left              = array_values( array_diff( $in, $hidden ) );
			$query['post__in'] = $left ? $left : array( 0 );
			return $query;
		}
		$not                   = isset( $query['post__not_in'] ) ? array_map( 'intval', (array) $query['post__not_in'] ) : array();
		$query['post__not_in'] = array_values( array_unique( array_filter( array_merge( $not, $hidden ) ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A handful of hidden products.
		return $query;
	}

	/**
	 * Every product query of this request leaves hidden products out (a chat request: the host's
	 * legacy store lists and its messaging channels' product lists).
	 *
	 * @return void
	 */
	public static function scope() {
		self::$scoped = true;
		if ( function_exists( 'has_action' ) && false === has_action( 'pre_get_posts', array( __CLASS__, 'pre_get_posts' ) ) ) {
			add_action( 'pre_get_posts', array( __CLASS__, 'pre_get_posts' ) );
		}
	}

	/**
	 * Whether scope() is on.
	 *
	 * @return bool
	 */
	public static function scoped() {
		return self::$scoped;
	}

	/**
	 * Whether query arguments ask for products (alone or with other post types).
	 *
	 * @param mixed $post_type The query's post_type.
	 * @return bool
	 */
	public static function lists_products( $post_type ) {
		return in_array( 'product', array_map( 'strval', (array) $post_type ), true );
	}

	/**
	 * Leaves hidden products out of a product query in scope, or one with the query var.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function pre_get_posts( $query ) {
		if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! method_exists( $query, 'set' ) ) {
			return;
		}
		if ( ( ! self::$scoped && ! $query->get( self::QUERY_VAR ) ) || ! self::lists_products( $query->get( 'post_type' ) ) ) {
			return;
		}
		$in   = array_values( array_filter( array_map( 'intval', (array) $query->get( 'post__in' ) ) ) );
		$args = self::exclude_from_query(
			array(
				'post__in'     => $in,
				'post__not_in' => array_values( array_filter( array_map( 'intval', (array) $query->get( 'post__not_in' ) ) ) ),
			)
		);
		if ( $in ) {
			// An empty post__in means "no limit"; only a query already limited to ids is changed.
			$query->set( 'post__in', $args['post__in'] );
		} elseif ( ! empty( $args['post__not_in'] ) ) {
			$query->set( 'post__not_in', $args['post__not_in'] );
		}
	}

	/**
	 * Filter `qcld_wpbot_chat/store_product_visible`: no for a hidden product.
	 *
	 * @param bool  $visible Visible so far.
	 * @param mixed $product WC_Product, WP_Post or id.
	 * @return bool
	 */
	public static function visible( $visible, $product = null ) {
		if ( ! $visible ) {
			return false;
		}
		return ! self::is_hidden( self::id_of( $product ) );
	}

	/**
	 * The id of a product object, post or id.
	 *
	 * @param mixed $product Product.
	 * @return int
	 */
	public static function id_of( $product ) {
		if ( is_numeric( $product ) ) {
			return (int) $product;
		}
		if ( is_object( $product ) && is_callable( array( $product, 'get_id' ) ) ) {
			return (int) $product->get_id();
		}
		if ( is_object( $product ) && isset( $product->ID ) ) {
			return (int) $product->ID;
		}
		if ( is_array( $product ) && isset( $product['id'] ) ) {
			return (int) $product['id'];
		}
		return 0;
	}

	/**
	 * A flag changed: forget the cached ids and the chat's cached product searches.
	 *
	 * @param mixed  $meta_ids  Meta ids.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	public static function meta_changed( $meta_ids, $object_id, $meta_key ) {
		unset( $meta_ids, $object_id );
		if ( self::META !== $meta_key ) {
			return;
		}
		self::forget();
		// Part of every cached search and product finder key.
		update_option( 'qcld_wpbot_store_products_version', time(), false );
	}

	/**
	 * Forgets the cached ids.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$ids = null;
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
		}
	}

	/**
	 * Sets or clears a product's flag.
	 *
	 * @param int  $id     Product id.
	 * @param bool $hidden Hidden.
	 * @return void
	 */
	public static function set( $id, $hidden ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return;
		}
		if ( $hidden ) {
			update_post_meta( $id, self::META, 'yes' );
		} else {
			delete_post_meta( $id, self::META );
		}
		self::forget();
	}

	/**
	 * The hidden products for the settings screens: id, title, edit link.
	 *
	 * @param int $limit Most products.
	 * @return array[]
	 */
	public static function listing( $limit = 20 ) {
		$out = array();
		foreach ( self::ids() as $id ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			$type = function_exists( 'get_post_type' ) ? get_post_type( $id ) : 'product';
			if ( ! $type || 'product_variation' === $type ) {
				continue;
			}
			$title = function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';
			$out[] = array(
				'id'    => (int) $id,
				'title' => '' !== trim( $title ) ? $title : '#' . (int) $id,
				'edit'  => function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( $id, 'raw' ) : '',
			);
		}
		return $out;
	}

	/**
	 * A settings table row listing the hidden products with edit links (ChatBot › Shopping; WPBot
	 * Pro's ChatBot › Store › Chat shopping prints it too).
	 *
	 * @return string Escaped HTML.
	 */
	public static function settings_row() {
		$limit = 20;
		$items = self::listing( $limit );
		$html  = '<tr class="qcld-chat-hidden-row"><th scope="row">' . esc_html__( 'Hidden from the chatbot', 'chatbot' ) . '</th><td>';
		if ( ! $items ) {
			$html .= '<p class="description">' . esc_html__( 'None. To keep a product out of the chat but in your shop, tick "Hide from the chatbot" on its edit screen (Product data, General), or use quick edit or bulk edit in the product list.', 'chatbot' ) . '</p>';
			return $html . '</td></tr>';
		}
		$html .= '<ul class="qcld-chat-hidden-list" style="margin:0">';
		foreach ( $items as $item ) {
			$title = esc_html( $item['title'] );
			$html .= '<li>' . ( '' !== $item['edit'] ? '<a href="' . esc_url( $item['edit'] ) . '">' . $title . '</a>' : $title ) . '</li>';
		}
		$html .= '</ul>';
		$total = count( self::ids() );
		if ( $total > $limit ) {
			/* translators: %d: number of other hidden products. */
			$html .= '<p class="description">' . esc_html( sprintf( __( 'And %d more.', 'chatbot' ), $total - $limit ) ) . '</p>';
		}
		$html .= '<p class="description">' . esc_html__( 'These products stay in your shop, in site search, on their own pages and in the knowledge base, but the chat never lists, shows or recommends them.', 'chatbot' ) . '</p>';
		return $html . '</td></tr>';
	}

	/**
	 * Resets the request state (tests): the hidden ids to use, or null to read them again.
	 *
	 * @param int[]|null $ids Hidden ids.
	 * @return void
	 */
	public static function reset( $ids = null ) {
		self::$ids    = null === $ids ? null : array_values( array_map( 'intval', (array) $ids ) );
		self::$scoped = false;
	}
}
