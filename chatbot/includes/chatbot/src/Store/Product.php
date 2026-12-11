<?php
/**
 * The shared product shape (Store plan, section 3.1): one array for every store, so the
 * renderer, the AI tools and the channels never touch a store's own objects.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Product shape.
 */
final class Product {

	/**
	 * Every key with its empty value.
	 *
	 * Keys kept from CB3's search() result for the AI tools: id, title, url, price (HTML),
	 * price_text, image, in_stock, cart_url, summary.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'id'            => 0,
			'store'         => '',
			'type'          => 'simple',
			'title'         => '',
			'url'           => '',
			'price'         => '',
			'price_text'    => '',
			'regular_price' => '',
			'sale_price'    => '',
			'on_sale'       => false,
			'image'         => '',
			'image_html'    => '',
			'in_stock'      => true,
			'stock_qty'     => null,
			'purchasable'   => true,
			'digital'       => false,
			'options'       => array(),
			'rating'        => 0.0,
			'reviews'       => 0,
			'sku'           => '',
			'categories'    => array(),
			'tags'          => array(),
			'summary'       => '',
			'cart_url'      => '',
			'details'       => false,
		);
	}

	/**
	 * A product with every key, typed.
	 *
	 * @param array $data Values.
	 * @return array
	 */
	public static function shape( array $data ) {
		$p = array_merge( self::defaults(), array_intersect_key( $data, self::defaults() ) );

		$p['id']          = (int) $p['id'];
		$p['store']       = (string) $p['store'];
		$p['type']        = (string) $p['type'];
		$p['title']       = (string) $p['title'];
		$p['url']         = (string) $p['url'];
		$p['price']       = (string) $p['price'];
		$p['price_text']  = '' !== (string) $p['price_text'] ? (string) $p['price_text'] : self::text( $p['price'] );
		$p['on_sale']     = (bool) $p['on_sale'];
		$p['image']       = (string) $p['image'];
		$p['image_html']  = (string) $p['image_html'];
		$p['in_stock']    = (bool) $p['in_stock'];
		$p['stock_qty']   = null === $p['stock_qty'] ? null : (int) $p['stock_qty'];
		$p['purchasable'] = (bool) $p['purchasable'];
		$p['digital']     = (bool) $p['digital'];
		$p['options']     = array_values( (array) $p['options'] );
		$p['rating']      = (float) $p['rating'];
		$p['reviews']     = (int) $p['reviews'];
		$p['sku']         = (string) $p['sku'];
		$p['categories']  = array_values( array_map( 'strval', (array) $p['categories'] ) );
		$p['tags']        = array_values( array_map( 'strval', (array) $p['tags'] ) );
		$p['summary']     = (string) $p['summary'];
		$p['cart_url']    = (string) $p['cart_url'];
		$p['details']     = (bool) $p['details'];
		return $p;
	}

	/**
	 * Names of a post's terms in a taxonomy (empty when it has none).
	 *
	 * @param int    $post_id  Post id.
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	public static function term_names( $post_id, $taxonomy ) {
		$terms = get_the_terms( (int) $post_id, (string) $taxonomy );
		return is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array();
	}

	/**
	 * Price HTML as plain text ("$12.00", "$10.00 – $14.00").
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function text( $html ) {
		// WooCommerce adds screen-reader text to ranges and sale prices ("Price range: …").
		$html = (string) preg_replace( '#<span[^>]*class="[^"]*screen-reader-text[^"]*"[^>]*>.*?</span>#s', '', (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The AI Action picks' term filters as tax_query clauses (owner, 6 December 2026): the action's
	 * limits (limit_categories OR limit_tags) are a hard filter, and the answer rules' terms
	 * (categories OR tags) narrow within them. Each group is one clause with relation OR inside; the
	 * clauses join the caller's tax_query, whose relation is AND. A group is left out when it is empty,
	 * so callers that pass only categories and tags get the same single OR clause as before.
	 *
	 * @param array  $args         Arguments: limit_categories, limit_tags, categories, tags (term ids).
	 * @param string $cat_taxonomy Category taxonomy (product_cat, download_category).
	 * @param string $tag_taxonomy Tag taxonomy (product_tag, download_tag).
	 * @return array[] Zero, one or two clauses.
	 */
	public static function term_filters( array $args, $cat_taxonomy, $tag_taxonomy ) {
		$clauses = array();
		foreach ( array( array( 'limit_categories', 'limit_tags' ), array( 'categories', 'tags' ) ) as $keys ) {
			$cats = isset( $args[ $keys[0] ] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $args[ $keys[0] ] ) ) ) ) : array();
			$tags = isset( $args[ $keys[1] ] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $args[ $keys[1] ] ) ) ) ) : array();
			if ( ! $cats && ! $tags ) {
				continue;
			}
			$any = array( 'relation' => 'OR' );
			if ( $cats ) {
				$any[] = array(
					'taxonomy'         => (string) $cat_taxonomy,
					'field'            => 'term_id',
					'terms'            => $cats,
					'include_children' => true,
				);
			}
			if ( $tags ) {
				$any[] = array(
					'taxonomy' => (string) $tag_taxonomy,
					'field'    => 'term_id',
					'terms'    => $tags,
				);
			}
			$clauses[] = $any;
		}//end foreach
		return $clauses;
	}
}
