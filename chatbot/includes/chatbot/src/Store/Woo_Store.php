<?php
/**
 * WooCommerce store adapter: AI tools (Store_Adapter), catalog, cart and orders.
 *
 * Only what visitors may see: published, not password-protected products, visible in the catalog
 * (lists) or in search (search), not hidden from the chatbot (Chat_Hidden); out-of-stock products
 * left out when the owner asks. Every order
 * read goes through the order API (HPOS-safe); private staff notes are never returned.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce.
 */
final class Woo_Store implements Store_Adapter, Catalog_Adapter, Cart_Adapter, Order_Adapter {

	/**
	 * Most candidates scored for one search.
	 */
	const CANDIDATES = 120;

	/**
	 * Store id.
	 *
	 * @return string
	 */
	public function id() {
		return 'woocommerce';
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public function available() {
		return function_exists( 'wc_get_product' ) && function_exists( 'wc_get_order' );
	}

	/**
	 * Products for the AI tools (CB3 shape: id, title, url, price, price_text, image, in_stock,
	 * cart_url, summary, plus the rest of the product shape).
	 *
	 * @param string $query Words.
	 * @param int    $limit Most products.
	 * @return array[]
	 */
	public function search( $query, $limit ) {
		$found = $this->products(
			array(
				'list'     => 'search',
				'query'    => (string) $query,
				'limit'    => max( 1, min( 10, (int) $limit ) ),
				'in_stock' => false,
			)
		);
		return $found['items'];
	}

	/**
	 * Product categories.
	 *
	 * @param int   $parent_id  Parent (0 = top level, -1 = all).
	 * @param int[] $exclude Term ids to leave out.
	 * @return array[]
	 */
	public function categories( $parent_id = -1, array $exclude = array() ) {
		$args = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'exclude'    => array_map( 'absint', $exclude ),
		);
		if ( (int) $parent_id >= 0 ) {
			$args['parent'] = (int) $parent_id;
		}
		$terms = get_terms( $args );
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$children = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'parent'     => $term->term_id,
					'hide_empty' => true,
					'fields'     => 'ids',
					'number'     => 1,
				)
			);
			$out[]    = array(
				'id'           => (int) $term->term_id,
				'slug'         => (string) $term->slug,
				'name'         => (string) $term->name,
				'count'        => (int) $term->count,
				'has_children' => ! empty( $children ) && ! is_wp_error( $children ),
			);
		}
		return $out;
	}

	/**
	 * A page of products.
	 *
	 * @param array $args See Catalog_Adapter::products().
	 * @return array{items: array[], total: int}
	 */
	public function products( array $args ) {
		$args = array_merge(
			array(
				'list'               => 'latest',
				'query'              => '',
				'category'           => 0,
				'ids'                => array(),
				'offset'             => 0,
				'limit'              => 10,
				'orderby'            => '',
				'order'              => 'ASC',
				'in_stock'           => Store_Settings::hide_out_of_stock(),
				'exclude_categories' => Store_Settings::excluded_categories(),
				'language'           => '',
				// Filters (chat and AI tool): price range, on sale, minimum rating; category also narrows a search.
				'min_price'          => 0,
				'max_price'          => 0,
				'on_sale'            => false,
				'min_rating'         => 0,
			),
			$args
		);
		$offset = max( 0, (int) $args['offset'] );
		$limit  = max( 1, min( 50, (int) $args['limit'] ) );

		if ( 'search' === $args['list'] ) {
			$ids   = $this->search_ids( $args );
			$total = count( $ids );
			$ids   = array_slice( $ids, $offset, $limit );
		} else {
			list( $ids, $total ) = $this->list_ids( $args, $offset, $limit );
		}

		$items = array();
		foreach ( $ids as $id ) {
			$product = $this->product( $id );
			if ( $product ) {
				$items[] = $product;
			}
		}
		return array(
			'items' => $items,
			'total' => (int) $total,
		);
	}

	/**
	 * One visible product in the product shape.
	 *
	 * @param int $id Product id.
	 * @return array|null
	 */
	public function product( $id ) {
		$product = wc_get_product( absint( $id ) );
		if ( ! $product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() || '' !== (string) $product->get_post_password() || 'hidden' === $product->get_catalog_visibility() ) {
			return null;
		}
		// "Hide from the chatbot": in the shop and site search, never in the chat.
		if ( Chat_Hidden::is_hidden( $product->get_id() ) ) {
			return null;
		}
		/** Whether the chat may show a product (also used by the host's store guard). */
		if ( ! apply_filters( 'qcld_wpbot_chat/store_product_visible', true, $product ) ) {
			return null;
		}
		$image_id = $product->get_image_id();
		$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '';
		$simple   = $product->is_type( 'simple' );
		$options  = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_variation_attributes() as $name => $values ) {
				$options[] = array(
					'name'   => wc_variation_attribute_name( $name ),
					'label'  => wc_attribute_label( $name, $product ),
					'values' => array_values( array_map( 'strval', (array) $values ) ),
				);
			}
		}
		return Product::shape(
			array(
				'id'            => $product->get_id(),
				'store'         => $this->id(),
				'type'          => $product->get_type(),
				'title'         => $product->get_name(),
				'url'           => $product->get_permalink(),
				'price'         => $product->get_price_html(),
				'regular_price' => (string) $product->get_regular_price(),
				'sale_price'    => (string) $product->get_sale_price(),
				'on_sale'       => $product->is_on_sale(),
				'image'         => $image ? $image : '',
				'image_html'    => $product->get_image( 'woocommerce_thumbnail' ),
				'in_stock'      => $product->is_in_stock(),
				'stock_qty'     => $product->managing_stock() ? (int) $product->get_stock_quantity() : null,
				'purchasable'   => $product->is_purchasable(),
				'digital'       => $product->is_virtual() || $product->is_downloadable(),
				'options'       => $options,
				'rating'        => (float) $product->get_average_rating(),
				'reviews'       => (int) $product->get_review_count(),
				'sku'           => (string) $product->get_sku(),
				'categories'    => Product::term_names( $product->get_id(), 'product_cat' ),
				'tags'          => Product::term_names( $product->get_id(), 'product_tag' ),
				'summary'       => wp_trim_words( wp_strip_all_tags( (string) ( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ) ), 30 ),
				'cart_url'      => $simple && $product->is_purchasable() && $product->is_in_stock() ? (string) $product->add_to_cart_url() : '',
				// The chat's product details box handles WooCommerce products.
				'details'       => true,
			)
		);
	}

	/**
	 * Ids for catalog lists, with the total.
	 *
	 * @param array $args   Arguments.
	 * @param int   $offset Offset.
	 * @param int   $limit  Limit.
	 * @return array [ int[] ids, int total ]
	 */
	private function list_ids( array $args, $offset, $limit ) {
		$query = $this->base_query( $args, 'catalog' );
		switch ( $args['list'] ) {
			case 'category':
				$query['tax_query'][] = array(
					'taxonomy'         => 'product_cat',
					'field'            => 'term_id',
					'terms'            => array( absint( $args['category'] ) ),
					'include_children' => true,
				);
				break;
			case 'featured':
				$query['tax_query'][] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'featured' ),
				);
				break;
			case 'sale':
				// WooCommerce's own list (scheduled and variable sales included). Nothing on sale = nothing.
				self::restrict( $query, array_map( 'intval', wc_get_product_ids_on_sale() ) );
				break;
			case 'ids':
				self::restrict( $query, array_map( 'absint', (array) $args['ids'] ) );
				$query['orderby'] = 'post__in';
				break;
		}//end switch
		if ( 'ids' !== $args['list'] ) {
			$query = array_merge( $query, $this->ordering( '' !== $args['orderby'] ? $args['orderby'] : ( 'latest' === $args['list'] ? 'date' : 'title' ), 'latest' === $args['list'] ? 'DESC' : $args['order'] ) );
		}
		$query['offset']         = $offset;
		$query['posts_per_page'] = $limit;
		$q                       = new \WP_Query( $query );
		return array( array_map( 'intval', $q->posts ), (int) $q->found_posts );
	}

	/**
	 * Ranked ids for a search (cached until a product changes).
	 *
	 * @param array $args Arguments.
	 * @return int[]
	 */
	private function search_ids( array $args ) {
		$words = Relevance::words( (string) $args['query'], Store_Settings::stop_words() );
		if ( ! $words ) {
			return array();
		}
		$fields = (array) Store_Settings::get( 'search_fields' );
		$key    = 'qcld_wpbot_chat_store_s_' . md5( wp_json_encode( array( $words, $fields, $args['in_stock'], $args['exclude_categories'], $args['orderby'], $args['order'], $args['language'], get_locale(), (int) get_option( 'qcld_wpbot_store_products_version', 0 ), self::filter_key( $args ) ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$candidates = array();
		// Title, excerpt and description (WordPress search), all words in one query.
		$base                   = $this->base_query( $args, 'search' );
		$base['posts_per_page'] = self::CANDIDATES;
		$base['s']              = implode( ' ', $words );
		$candidates             = array_merge( $candidates, ( new \WP_Query( $base ) )->posts );
		if ( count( $words ) > 1 ) {
			// Any of the words, for products that match only some of them.
			foreach ( $words as $word ) {
				$one                   = $this->base_query( $args, 'search' );
				$one['posts_per_page'] = 30;
				$one['s']              = $word;
				$candidates            = array_merge( $candidates, ( new \WP_Query( $one ) )->posts );
			}
		}
		if ( in_array( 'sku', $fields, true ) ) {
			$candidates = array_merge( $candidates, $this->sku_ids( $words ) );
		}
		$taxonomies = array();
		if ( in_array( 'terms', $fields, true ) ) {
			$taxonomies = array( 'product_cat', 'product_tag' );
		}
		if ( in_array( 'attributes', $fields, true ) && function_exists( 'wc_get_attribute_taxonomy_names' ) ) {
			$taxonomies = array_merge( $taxonomies, wc_get_attribute_taxonomy_names() );
		}
		if ( $taxonomies ) {
			$candidates = array_merge( $candidates, $this->term_ids( $words, $taxonomies, $args ) );
		}
		// SKU matches skip the query: hidden products are left out here too.
		$candidates = array_slice( Chat_Hidden::filter_ids( array_values( array_unique( array_map( 'intval', $candidates ) ) ) ), 0, self::CANDIDATES * 2 );
		// SKU matches skip the query filters: apply them here.
		$allowed = $this->filter_ids( $args );
		if ( null !== $allowed ) {
			$candidates = array_values( array_intersect( $candidates, $allowed ) );
		}
		if ( ! empty( $args['category'] ) ) {
			$cats       = array_merge( array( absint( $args['category'] ) ), array_map( 'intval', (array) get_term_children( absint( $args['category'] ), 'product_cat' ) ) );
			$candidates = array_values(
				array_filter(
					$candidates,
					static function ( $id ) use ( $cats ) {
						return has_term( $cats, 'product_cat', $id );
					}
				)
			);
		}

		$scores = array();
		foreach ( $candidates as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$terms = array();
			foreach ( $taxonomies as $taxonomy ) {
				$names = get_the_terms( $id, $taxonomy );
				if ( is_array( $names ) ) {
					$terms = array_merge( $terms, wp_list_pluck( $names, 'name' ) );
				}
			}
			$scores[ $id ] = Relevance::score(
				$words,
				array(
					'title'   => $product->get_name(),
					'sku'     => in_array( 'sku', $fields, true ) ? $product->get_sku() : '',
					'terms'   => $terms,
					'content' => $product->get_short_description() . ' ' . $product->get_description(),
				)
			);
		}//end foreach
		$ids = Relevance::rank( $scores );

		if ( '' !== $args['orderby'] && 'relevance' !== $args['orderby'] && $ids ) {
			// The owner chose another order: matches only, in that order.
			$q   = new \WP_Query(
				array_merge(
					array(
						'post_type'      => 'product',
						'post_status'    => 'publish',
						'post__in'       => $ids,
						'posts_per_page' => count( $ids ),
						'fields'         => 'ids',
					),
					$this->ordering( $args['orderby'], $args['order'] )
				)
			);
			$ids = array_map( 'intval', $q->posts );
		}
		set_transient( $key, $ids, 10 * MINUTE_IN_SECONDS );
		return $ids;
	}

	/**
	 * Query arguments every list shares: published, no password, visibility, stock, language.
	 *
	 * @param array  $args    Arguments.
	 * @param string $context 'catalog' or 'search'.
	 * @return array
	 */
	private function base_query( array $args, $context ) {
		$hidden = array( 'search' === $context ? 'exclude-from-search' : 'exclude-from-catalog' );
		if ( ! empty( $args['in_stock'] ) ) {
			$hidden[] = 'outofstock';
		}
		$query = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'has_password'     => false,
			'fields'           => 'ids',
			'suppress_filters' => false,
			'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- visibility and category filters are required.
				'relation' => 'AND',
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => $hidden,
					'operator' => 'NOT IN',
				),
			),
		);
		if ( ! empty( $args['exclude_categories'] ) ) {
			$query['tax_query'][] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => array_map( 'absint', (array) $args['exclude_categories'] ),
				'operator' => 'NOT IN',
			);
		}
		if ( ! empty( $args['category'] ) && ( ! isset( $args['list'] ) || 'category' !== $args['list'] ) ) {
			$query['tax_query'][] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => array( absint( $args['category'] ) ),
				'include_children' => true,
			);
		}
		// AI Action product picks: within the action's limits, any of the rules' categories or tags,
		// every attribute term asked for, minus excluded products.
		foreach ( self::term_filters( $args ) as $clause ) {
			$query['tax_query'][] = $clause;
		}
		foreach ( isset( $args['attributes'] ) ? (array) $args['attributes'] : array() as $taxonomy => $terms ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$terms    = array_filter( array_map( 'absint', (array) $terms ) );
			if ( 0 === strpos( $taxonomy, 'pa_' ) && $terms && taxonomy_exists( $taxonomy ) ) {
				$query['tax_query'][] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => array_values( $terms ),
				);
			}
		}
		if ( ! empty( $args['exclude'] ) ) {
			$query['post__not_in'] = array_values( array_filter( array_map( 'absint', (array) $args['exclude'] ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A handful of ids.
		}
		$allowed = $this->filter_ids( $args );
		if ( null !== $allowed ) {
			self::restrict( $query, $allowed );
		}
		// Products hidden from the chat (they stay in the shop and site search).
		$query = Chat_Hidden::exclude_from_query( $query );
		if ( '' !== (string) $args['language'] ) {
			$lang = strtolower( substr( (string) $args['language'], 0, 2 ) );
			if ( has_action( 'wpml_switch_language' ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce/WPML hook.
				do_action( 'wpml_switch_language', $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
			} elseif ( function_exists( 'pll_languages_list' ) ) {
				$query['lang'] = $lang;
			}
		}
		return $query;
	}

	/**
	 * The picks' category and tag clauses (see Product::term_filters()).
	 *
	 * @param array $args Arguments.
	 * @return array[]
	 */
	public static function term_filters( array $args ) {
		return Product::term_filters( $args, 'product_cat', 'product_tag' );
	}

	/**
	 * Order arguments.
	 *
	 * @param string $orderby Order by.
	 * @param string $order   ASC or DESC.
	 * @return array
	 */
	private function ordering( $orderby, $order ) {
		$order = 'DESC' === strtoupper( (string) $order ) ? 'DESC' : 'ASC';
		switch ( $orderby ) {
			case 'price':
				return array(
					'meta_key' => '_price', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'orderby'  => 'meta_value_num',
					'order'    => $order,
				);
			case 'popularity':
				return array(
					'meta_key' => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'orderby'  => 'meta_value_num',
					'order'    => 'DESC',
				);
			case 'date':
			case 'menu_order':
			case 'rand':
				return array(
					'orderby' => $orderby,
					'order'   => $order,
				);
			default:
				return array(
					'orderby' => 'title',
					'order'   => $order,
				);
		}//end switch
	}

	/**
	 * Product ids the price, sale and rating filters allow, or null when none is set.
	 *
	 * Prices and ratings come from WooCommerce's product lookup table (min and max price of a
	 * variable product's variations), as the store's own price filter does.
	 *
	 * @param array $args Arguments.
	 * @return int[]|null
	 */
	private function filter_ids( array $args ) {
		global $wpdb;
		$min    = isset( $args['min_price'] ) ? (float) $args['min_price'] : 0.0;
		$max    = isset( $args['max_price'] ) ? (float) $args['max_price'] : 0.0;
		$rating = isset( $args['min_rating'] ) ? (int) $args['min_rating'] : 0;
		$ids    = null;
		if ( $min > 0 || $max > 0 || $rating > 0 ) {
			$found = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Filter ids, cached with the search.
				$wpdb->prepare(
					"SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup WHERE max_price >= %f AND ( %f <= 0 OR min_price <= %f ) AND average_rating >= %f",
					$min,
					$max,
					$max,
					$rating
				)
			);
			$ids   = array_map( 'intval', (array) $found );
		}
		if ( ! empty( $args['on_sale'] ) ) {
			$sale = array_map( 'intval', wc_get_product_ids_on_sale() );
			$ids  = null === $ids ? $sale : array_values( array_intersect( $ids, $sale ) );
		}
		return $ids;
	}

	/**
	 * The filters as a cache key part.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	private static function filter_key( array $args ) {
		$keys = array( 'min_price', 'max_price', 'on_sale', 'min_rating', 'category' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[] = isset( $args[ $key ] ) ? (string) $args[ $key ] : '';
		}
		return implode( '|', $out );
	}

	/**
	 * Limits a query to ids (intersected with ids it is already limited to; none = no result).
	 *
	 * @param array $query Query (changed).
	 * @param int[] $ids   Ids.
	 * @return void
	 */
	private static function restrict( array &$query, array $ids ) {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( isset( $query['post__in'] ) && array( 0 ) !== $query['post__in'] ) {
			$ids = array_values( array_intersect( $query['post__in'], $ids ) );
		} elseif ( isset( $query['post__in'] ) ) {
			$ids = array();
		}
		$query['post__in'] = $ids ? $ids : array( 0 );
	}

	/**
	 * Products whose SKU matches a word (WooCommerce's lookup table, prepared).
	 *
	 * @param string[] $words Words.
	 * @return int[]
	 */
	private function sku_ids( array $words ) {
		global $wpdb;
		$ids = array();
		foreach ( $words as $word ) {
			if ( strlen( $word ) < 2 ) {
				continue;
			}
			$exact = wc_get_product_id_by_sku( $word );
			if ( $exact ) {
				$product = wc_get_product( $exact );
				$ids[]   = $product && $product->is_type( 'variation' ) ? $product->get_parent_id() : (int) $exact;
			}
			$like = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( "SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup WHERE sku LIKE %s LIMIT 20", '%' . $wpdb->esc_like( $word ) . '%' )
			);
			foreach ( (array) $like as $id ) {
				$product = wc_get_product( (int) $id );
				if ( $product ) {
					$ids[] = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
				}
			}
		}
		return array_filter( array_map( 'intval', $ids ) );
	}

	/**
	 * Products in categories, tags or attribute terms whose name matches a word.
	 *
	 * @param string[] $words      Words.
	 * @param string[] $taxonomies Taxonomies.
	 * @param array    $args       Arguments (filters).
	 * @return int[]
	 */
	private function term_ids( array $words, array $taxonomies, array $args ) {
		$terms = array();
		foreach ( $words as $word ) {
			if ( strlen( $word ) < 3 ) {
				continue;
			}
			$found = get_terms(
				array(
					'taxonomy'   => $taxonomies,
					'name__like' => $word,
					'hide_empty' => true,
					'number'     => 10,
				)
			);
			foreach ( is_array( $found ) ? $found : array() as $term ) {
				$terms[ $term->taxonomy ][] = (int) $term->term_id;
			}
		}
		if ( ! $terms ) {
			return array();
		}
		$query                   = $this->base_query( $args, 'search' );
		$query['posts_per_page'] = 60;
		$or                      = array( 'relation' => 'OR' );
		foreach ( $terms as $taxonomy => $ids ) {
			$or[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'term_id',
				'terms'    => array_unique( $ids ),
			);
		}
		$query['tax_query'][] = $or;
		return ( new \WP_Query( $query ) )->posts;
	}

	/**
	 * Adds a product (simple or variation), with the store's own validation.
	 *
	 * @param int   $id     Product id.
	 * @param int   $qty    Quantity.
	 * @param array $option variation_id and attribute_* values.
	 * @return array{ok: bool, message: string}
	 */
	public function add( $id, $qty = 1, array $option = array() ) {
		$product = $this->product( $id ) ? wc_get_product( absint( $id ) ) : null;
		$qty     = max( 1, (int) $qty );
		if ( ! $product || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return self::fail( __( 'This product is not available.', 'chatbot' ) );
		}
		$variation_id = 0;
		$attributes   = array();
		if ( $product->is_type( 'variable' ) ) {
			$variation_id = isset( $option['variation_id'] ) ? absint( $option['variation_id'] ) : 0;
			$variation    = $variation_id ? wc_get_product( $variation_id ) : null;
			if ( ! $variation || (int) $variation->get_parent_id() !== (int) $product->get_id() ) {
				return self::fail( __( 'Please choose an available option.', 'chatbot' ) );
			}
			foreach ( $variation->get_variation_attributes() as $key => $value ) {
				if ( '' === (string) $value ) {
					$value = isset( $option[ $key ] ) ? sanitize_title( (string) $option[ $key ] ) : '';
					if ( '' === $value ) {
						return self::fail( __( 'Please choose an available option.', 'chatbot' ) );
					}
				}
				$attributes[ $key ] = $value;
			}
			$check = $variation;
		} elseif ( $product->is_type( 'simple' ) ) {
			$check = $product;
		} else {
			return self::fail( __( 'Please choose this product on its page.', 'chatbot' ) );
		}//end if
		if ( ! $check->is_purchasable() || ! $check->is_in_stock() ) {
			return self::fail( __( 'Sorry, this item is out of stock.', 'chatbot' ) );
		}
		if ( ! apply_filters( 'woocommerce_add_to_cart_validation', true, $product->get_id(), $qty, $variation_id, $attributes ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce/WPML hook.
			return self::fail( self::notice( __( 'Sorry, this item could not be added to the cart.', 'chatbot' ) ) );
		}
		$key = WC()->cart->add_to_cart( $product->get_id(), $qty, $variation_id, $attributes );
		return false !== $key ? array(
			'ok'      => true,
			'message' => '',
			'key'     => (string) $key,
		) : self::fail( self::notice( __( 'Sorry, this item could not be added to the cart.', 'chatbot' ) ) );
	}

	/**
	 * Changes a line's quantity.
	 *
	 * @param string $key Line key.
	 * @param int    $qty Quantity (0 removes).
	 * @return bool
	 */
	public function set_quantity( $key, $qty ) {
		$key = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $key ) );
		if ( '' === $key || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->get_cart_item( $key ) ) {
			return false;
		}
		return (bool) WC()->cart->set_quantity( $key, max( 0, (int) $qty ), true );
	}

	/**
	 * Removes a line.
	 *
	 * @param string $key Line key.
	 * @return bool
	 */
	public function remove( $key ) {
		$key = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $key ) );
		return '' !== $key && function_exists( 'WC' ) && WC()->cart && (bool) WC()->cart->remove_cart_item( $key );
	}

	/**
	 * Cart contents.
	 *
	 * @return array
	 */
	public function contents() {
		$out = array(
			'lines'    => array(),
			'count'    => 0,
			'subtotal' => '',
			'total'    => '',
			'coupons'  => array(),
		);
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $out;
		}
		$cart = WC()->cart;
		foreach ( $cart->get_cart() as $key => $line ) {
			$product = isset( $line['data'] ) ? $line['data'] : null;
			if ( ! $product ) {
				continue;
			}
			$option = array();
			if ( ! empty( $line['variation'] ) ) {
				foreach ( (array) $line['variation'] as $value ) {
					if ( '' !== (string) $value ) {
						$option[] = (string) $value;
					}
				}
			}
			$out['lines'][] = array(
				'key'    => (string) $key,
				'id'     => (int) $line['product_id'],
				'name'   => $product->get_name(),
				'option' => implode( ', ', $option ),
				'qty'    => (int) $line['quantity'],
				'price'  => (string) $cart->get_product_price( $product ),
				'url'    => (string) $product->get_permalink(),
			);
		}//end foreach
		$out['count']    = (int) $cart->get_cart_contents_count();
		$out['subtotal'] = (string) $cart->get_cart_subtotal();
		$out['total']    = (string) $cart->get_total();
		$out['coupons']  = array_values( array_map( 'strval', $cart->get_applied_coupons() ) );
		return $out;
	}

	/**
	 * Applies a coupon.
	 *
	 * @param string $code Code.
	 * @return array{ok: bool, message: string}
	 */
	public function apply_coupon( $code ) {
		$code = wc_format_coupon_code( (string) $code );
		if ( '' === $code || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return self::fail( __( 'Please enter a coupon code.', 'chatbot' ) );
		}
		$ok = WC()->cart->apply_coupon( $code );
		return $ok ? array(
			'ok'      => true,
			'message' => '',
		) : self::fail( self::notice( __( 'This coupon cannot be used.', 'chatbot' ) ) );
	}

	/**
	 * Cart and checkout addresses.
	 *
	 * @return array{cart: string, checkout: string}
	 */
	public function urls() {
		return array(
			'cart'     => (string) wc_get_cart_url(),
			'checkout' => (string) wc_get_checkout_url(),
		);
	}

	/**
	 * An order the visitor may see: their own when logged in, else the order number with its
	 * billing email. Null when there is no such order.
	 *
	 * @param string $number  Order number.
	 * @param string $email   Billing email (guests).
	 * @param int    $user_id Logged-in user (0 = guest).
	 * @return array|null number, status, date, total, items (names), url, notes.
	 */
	public function order( $number, $email, $user_id ) {
		$id = absint( preg_replace( '/\D/', '', (string) $number ) );
		if ( ! $id ) {
			return null;
		}
		// Same filter as WooCommerce's order tracking form, for sequential order number plugins.
		$order = wc_get_order( apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce/WPML hook.
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return null;
		}
		$mine    = $user_id > 0 && (int) $order->get_customer_id() === (int) $user_id;
		$billing = strtolower( trim( (string) $order->get_billing_email() ) );
		$same    = '' !== $email && '' !== $billing && hash_equals( $billing, strtolower( trim( (string) $email ) ) );
		if ( ! $mine && ! $same ) {
			return null;
		}
		return $this->order_shape( $order, $mine );
	}

	/**
	 * A customer's latest orders.
	 *
	 * @param int $user_id Customer.
	 * @param int $limit   Most orders.
	 * @return array[]
	 */
	public function orders_for_user( $user_id, $limit = 10 ) {
		if ( (int) $user_id <= 0 ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'customer_id' => (int) $user_id,
				'type'        => 'shop_order',
				'limit'       => max( 1, min( 50, (int) $limit ) ),
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		$out    = array();
		foreach ( $orders as $order ) {
			$out[] = $this->order_shape( $order, true );
		}
		return $out;
	}

	/**
	 * An order as the chat shows it (customer notes only).
	 *
	 * @param \WC_Order $order Order.
	 * @param bool      $mine  Whether the visitor is the logged-in customer (gets the order link).
	 * @return array
	 */
	private function order_shape( $order, $mine ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_name() . ' × ' . $item->get_quantity();
		}
		$notes = array();
		foreach ( wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'type'     => 'customer',
			)
		) as $note ) {
			$notes[] = wp_strip_all_tags( (string) $note->content );
		}
		$date = $order->get_date_created();
		return array(
			'id'     => (int) $order->get_id(),
			'number' => (string) $order->get_order_number(),
			'status' => (string) wc_get_order_status_name( $order->get_status() ),
			'date'   => $date ? $date->date_i18n( get_option( 'date_format' ) ) : '',
			'total'  => Product::text( $order->get_formatted_order_total() ),
			'items'  => $items,
			'url'    => $mine ? (string) $order->get_view_order_url() : '',
			'notes'  => $notes,
		);
	}

	/**
	 * A failure.
	 *
	 * @param string $message Message.
	 * @return array{ok: bool, message: string}
	 */
	private static function fail( $message ) {
		return array(
			'ok'      => false,
			'message' => (string) $message,
		);
	}

	/**
	 * The last WooCommerce error notice as text (cleared so it does not show on the next page), or
	 * the fallback.
	 *
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private static function notice( $fallback ) {
		if ( function_exists( 'wc_get_notices' ) && function_exists( 'wc_clear_notices' ) ) {
			$errors = wc_get_notices( 'error' );
			wc_clear_notices();
			if ( $errors ) {
				$last = end( $errors );
				$text = is_array( $last ) && isset( $last['notice'] ) ? $last['notice'] : (string) $last;
				$text = trim( wp_strip_all_tags( (string) $text ) );
				if ( '' !== $text ) {
					return $text;
				}
			}
		}
		return $fallback;
	}
}
