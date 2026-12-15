<?php
/**
 * The classic widget's store actions, answered by the store service (Store plan, Phase 2).
 *
 * Each shim runs at priority 1 on its admin-ajax action, before the host's legacy handler, and
 * answers with the same keys the widget reads. Product details and the cart are in Store_Ajax;
 * order actions are WPBot Pro's.
 *
 * Fixed on the way, compared with the legacy handlers:
 * - visibility (hidden, search-excluded, password-protected products are never listed) and the
 *   "hide out-of-stock" setting work (the stock filter was dropped by WordPress);
 * - "on sale" with nothing on sale shows nothing (it showed every product);
 * - totals are real (they were capped at 100 or 10, so "Load more" stopped early);
 * - category lists use the saved sort order (they read the "order by" option for both);
 * - search ranks by relevance and matches SKUs, categories, tags and attributes;
 * - with "Both" stores (WPBot Pro), lists and search include every store.
 *
 * Security: same as the host's store guard (other-site requests refused, store_lookup limit).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy store AJAX shims.
 */
final class Legacy_Shims {

	/**
	 * Hooks the shims.
	 *
	 * @return void
	 */
	public static function init() {
		/**
		 * Whether the store service answers the classic widget's store lists and search.
		 *
		 * @param bool $on On.
		 */
		if ( ! apply_filters( 'qcld_wpbot_chat/store_legacy_shims', true ) ) {
			return;
		}
		$map = array(
			'qcld_wb_chatbot_keyword'           => 'keyword',
			'qcld_wb_chatbot_category'          => 'category',
			'qcld_wb_chatbot_sub_category'      => 'sub_category',
			'qcld_wb_chatbot_category_products' => 'category_products',
			'qcld_wb_chatbot_featured_products' => 'featured',
			'qcld_wb_chatbot_sale_products'     => 'sale',
			'qcld_wb_chatbot_load_more'         => 'load_more',
		);
		foreach ( $map as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ), 1 );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ), 1 );
		}
	}

	/**
	 * Keyword search.
	 *
	 * @return void
	 */
	public static function keyword() {
		if ( ! self::guard() ) {
			return;
		}
		$typed = '' !== self::post_text( 'question' ) ? self::post_text( 'question' ) : self::post_text( 'keyword' );
		/**
		 * An answer to the typed words before the product search (the module's comparison: "compare
		 * A and B"). Null to search as usual; else the keys the widget reads (html, product_num, per_page).
		 *
		 * @param array|null $answer Answer.
		 * @param string     $typed  The visitor's words.
		 */
		$early = apply_filters( 'qcld_wpbot_chat/store_keyword_answer', null, $typed );
		if ( is_array( $early ) && isset( $early['html'] ) ) {
			self::json( $early );
			return;
		}
		// A question that only mentions a product goes to the AI: "no products" lets the chat give the
		// usual answer (Search_Intent).
		if ( Search_Intent::skips( self::post_text( 'question' ), Search_Intent::ai_on() ) ) {
			self::json(
				array(
					'html'        => '',
					'product_num' => 0,
					'per_page'    => 0,
				)
			);
			return;
		}
		$keyword                 = self::post_text( 'keyword' );
		$per_page                = Store_Settings::search_per_page();
		list( $orderby, $order ) = Store_Settings::search_order();
		$found                   = Store_Service::products(
			array(
				'list'     => 'search',
				'query'    => $keyword,
				'limit'    => $per_page,
				'orderby'  => $orderby,
				'order'    => $order,
				'language' => self::post_text( 'language' ),
			)
		);
		if ( class_exists( '\QuantumCloud\Chatbot\Visitor\Events' ) ) {
			\QuantumCloud\Chatbot\Visitor\Events::emit(
				'product_search',
				array(
					'value' => $found['total'],
					'data'  => array(
						'words'  => function_exists( 'mb_substr' ) ? mb_substr( $keyword, 0, 100 ) : substr( $keyword, 0, 100 ),
						'source' => 'chat',
					),
				)
			);
		}
		/**
		 * HTML after the search results (the chat shopping pack adds filter chips).
		 *
		 * @param string $html    HTML.
		 * @param string $keyword Words.
		 * @param array  $found   items, total.
		 */
		$after  = (string) apply_filters( 'qcld_wpbot_chat/store_search_after', '', $keyword, $found );
		$answer = array(
			'html'        => Legacy_Renderer::lists( $found['items'], $found['total'], $per_page, 'product', $keyword ) . $after,
			'product_num' => $found['total'],
			'per_page'    => $per_page,
		);
		if ( ! $found['total'] ) {
			// Nothing found: the widget can offer "Email the shop".
			$answer['email_shop'] = Store::email_shop_html();
		}
		self::json( $answer );
	}

	/**
	 * Category buttons.
	 *
	 * @return void
	 */
	public static function category() {
		if ( ! self::guard() ) {
			return;
		}
		$parents_only = '' !== (string) get_option( 'wp_chatbot_show_parent_category' );
		$categories   = Store_Service::categories( $parents_only ? 0 : -1, Store_Settings::excluded_categories() );
		$sub_buttons  = 1 === (int) get_option( 'wp_chatbot_show_sub_category' );
		self::json( Legacy_Renderer::categories( $categories, $sub_buttons ) );
	}

	/**
	 * Sub-category buttons.
	 *
	 * @return void
	 */
	public static function sub_category() {
		if ( ! self::guard() ) {
			return;
		}
		$parent = self::post_int( 'parent_id' );
		self::json( $parent ? Legacy_Renderer::categories( Store_Service::categories( $parent, Store_Settings::excluded_categories() ), false ) : '' );
	}

	/**
	 * Products of a category.
	 *
	 * @return void
	 */
	public static function category_products() {
		if ( ! self::guard() ) {
			return;
		}
		$category                = self::post_int( 'category' );
		$per_page                = Store_Settings::list_per_page();
		list( $orderby, $order ) = Store_Settings::list_order();
		$found                   = Store_Service::products(
			array(
				'list'     => 'category',
				'category' => $category,
				'limit'    => $per_page,
				'orderby'  => $orderby,
				'order'    => $order,
			)
		);
		self::json(
			array(
				'html'        => Legacy_Renderer::lists( $found['items'], $found['total'], $per_page, 'category', (string) $category, false ),
				'product_num' => $found['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Featured products.
	 *
	 * @return void
	 */
	public static function featured() {
		self::simple_list( 'featured' );
	}

	/**
	 * Products on sale.
	 *
	 * @return void
	 */
	public static function sale() {
		self::simple_list( 'sale' );
	}

	/**
	 * The next page of a list.
	 *
	 * @return void
	 */
	public static function load_more() {
		if ( ! self::guard() ) {
			return;
		}
		$offset   = self::post_int( 'offset' );
		$type     = self::post_text( 'search_type' );
		$term     = self::post_text( 'search_term' );
		$per_page = 'product' === $type && ! in_array( $term, array( 'featured', 'sale' ), true ) ? Store_Settings::search_per_page() : Store_Settings::list_per_page();
		if ( 'category' === $type ) {
			list( $orderby, $order ) = Store_Settings::list_order();
			$args                    = array(
				'list'     => 'category',
				'category' => absint( $term ),
				'orderby'  => $orderby,
				'order'    => $order,
			);
		} elseif ( in_array( $term, array( 'featured', 'sale' ), true ) ) {
			list( $orderby, $order ) = Store_Settings::list_order();
			$args                    = array(
				'list'    => $term,
				'orderby' => $orderby,
				'order'   => $order,
			);
		} else {
			list( $orderby, $order ) = Store_Settings::search_order();
			$args                    = array(
				'list'     => 'search',
				'query'    => $term,
				'orderby'  => $orderby,
				'order'    => $order,
				'language' => self::post_text( 'language' ),
			);
		}//end if
		$found = Store_Service::products(
			array_merge(
				$args,
				array(
					'offset' => $offset,
					'limit'  => $per_page,
				)
			)
		);
		self::json(
			array(
				'html'        => Legacy_Renderer::items( $found['items'] ),
				'product_num' => $found['total'],
				'search_term' => $term,
				'offset'      => $offset + $per_page,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Featured or on-sale list.
	 *
	 * @param string $which featured or sale.
	 * @return void
	 */
	private static function simple_list( $which ) {
		if ( ! self::guard() ) {
			return;
		}
		$per_page                = Store_Settings::list_per_page();
		list( $orderby, $order ) = Store_Settings::list_order();
		$found                   = Store_Service::products(
			array(
				'list'    => $which,
				'limit'   => $per_page,
				'orderby' => $orderby,
				'order'   => $order,
			)
		);
		self::json(
			array(
				'html'        => Legacy_Renderer::lists( $found['items'], $found['total'], $per_page, 'product', $which ),
				'product_num' => $found['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Lets the host's legacy handler run when no store catalog is active; otherwise refuses
	 * other-site requests and applies the store_lookup limit.
	 *
	 * @return bool False: let the legacy handler answer.
	 */
	private static function guard() {
		if ( ! Store_Service::catalogs() ) {
			// Nothing to answer from: WordPress runs the legacy handler (if any).
			return false;
		}
		if ( class_exists( '\QuantumCloud\Chatbot\Legacy\Ajax_Shims' ) && ! \QuantumCloud\Chatbot\Legacy\Ajax_Shims::same_site() ) {
			wp_send_json(
				array(
					'status'  => 'fail',
					'message' => __( 'Request refused.', 'chatbot' ),
				),
				403
			);
		}
		if ( class_exists( '\QuantumCloud\Chatbot\RateLimit\Limiter' ) && ! \QuantumCloud\Chatbot\RateLimit\Limiter::hit( 'store_lookup' ) ) {
			wp_send_json(
				array(
					'status'  => 'fail',
					'message' => __( 'Too many requests. Please try again later.', 'chatbot' ),
				),
				429
			);
		}
		return true;
	}

	/**
	 * Sends the answer.
	 *
	 * @param mixed $data Data.
	 * @return void
	 */
	private static function json( $data ) {
		wp_send_json( $data );
	}

	/**
	 * A POST field as text.
	 *
	 * @param string $name Field.
	 * @return string
	 */
	private static function post_text( $name ) {
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * A POST field as a non-negative integer.
	 *
	 * @param string $name Field.
	 * @return int
	 */
	private static function post_int( $name ) {
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? absint( wp_unslash( $_POST[ $name ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
}
