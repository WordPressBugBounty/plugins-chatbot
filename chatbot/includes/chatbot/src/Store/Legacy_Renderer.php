<?php
/**
 * Renders store answers as the classic widget's HTML (same classes and attributes as before, so
 * the 11 templates and their CSS keep working). Everything is escaped here.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Classic widget HTML.
 */
final class Legacy_Renderer {

	/**
	 * Product list items (the <li> elements).
	 *
	 * Products the chat's details box can open carry wp-chatbot-pid; others (EDD) open their page.
	 *
	 * @param array[] $items Products (shape).
	 * @return string
	 */
	public static function items( array $items ) {
		$html = '';
		foreach ( $items as $p ) {
			$image = '' !== $p['image_html'] ? wp_kses_post( $p['image_html'] ) : ( '' !== $p['image'] ? '<img src="' . esc_url( $p['image'] ) . '" alt="" loading="lazy" />' : '' );
			$pid   = ! empty( $p['details'] ) ? ' wp-chatbot-pid="' . esc_attr( (string) $p['id'] ) . '"' : '';
			$html .= '<li class="wp-chatbot-product" data-store="' . esc_attr( $p['store'] ) . '">';
			$html .= '<a class="wp-chatbot-product-url"' . $pid . ' target="_blank" href="' . esc_url( $p['url'] ) . '" title="' . esc_attr( $p['title'] ) . '">';
			$html .= $image;
			$html .= '<div class="wp-chatbot-product-summary"><div class="wp-chatbot-product-table"><div class="wp-chatbot-product-table-cell">';
			$html .= '<h3 class="wp-chatbot-product-title">' . esc_html( $p['title'] ) . '</h3>';
			$html .= '<div class="price">' . wp_kses_post( $p['price'] ) . '</div>';
			$html .= '</div></div></div></a>';
			/**
			 * Whether product tiles get "Add to cart" / "Choose options" (the chat shopping pack turns it on).
			 *
			 * @param bool $on On.
			 */
			if ( apply_filters( 'qcld_wpbot_chat/store_tile_buttons', false ) ) {
				$html .= self::tile_button( $p );
			}
			/**
			 * More HTML at the end of a product tile (the Compare button). Escaped by its source.
			 *
			 * @param string $html HTML.
			 * @param array  $p    Product (shape).
			 */
			$html .= (string) apply_filters( 'qcld_wpbot_chat/store_tile_extras', '', $p );
			$html .= '</li>';
		}//end foreach
		return $html;
	}

	/**
	 * A tile's button: "Add to cart" for simple products in stock, "Choose options" for products
	 * with options; nothing for other types (grouped, external), which open their page.
	 *
	 * @param array $p Product (shape).
	 * @return string
	 */
	public static function tile_button( array $p ) {
		if ( empty( $p['purchasable'] ) || empty( $p['in_stock'] ) ) {
			return '';
		}
		$attrs = ' data-store="' . esc_attr( $p['store'] ) . '" data-id="' . esc_attr( (string) $p['id'] ) . '"';
		if ( 'variable' === $p['type'] ) {
			return '<button type="button" class="qcld-store-tile-btn qcld-store-tile-options"' . $attrs . '>' . esc_html__( 'Choose options', 'chatbot' ) . '</button>';
		}
		if ( in_array( $p['type'], array( 'simple', 'bundle' ), true ) ) {
			return '<button type="button" class="qcld-store-tile-btn qcld-store-tile-add"' . $attrs . '>' . esc_html( self::text( 'qlcd_wp_chatbot_add_to_cart', __( 'Add to cart', 'chatbot' ) ) ) . '</button>';
		}
		return '';
	}

	/**
	 * A product list with its "Load more" button.
	 *
	 * @param array[] $items       Products.
	 * @param int     $total       All matches.
	 * @param int     $per_page    Products per page.
	 * @param string  $search_type data-search-type of the button (product, category).
	 * @param string  $search_term data-search-term of the button.
	 * @param bool    $wrap_empty  Print the empty wrapper when there are no products.
	 * @return string
	 */
	public static function lists( array $items, $total, $per_page, $search_type, $search_term, $wrap_empty = true ) {
		if ( ! $items && ! $wrap_empty ) {
			return '';
		}
		$html = '<div class="wp-chatbot-products-area">';
		if ( $items ) {
			$html .= '<ul class="wp-chatbot-products">' . self::items( $items ) . '</ul>';
			if ( (int) $total > (int) $per_page && (int) $per_page > 0 ) {
				$html .= self::load_more( (int) $per_page, $search_type, $search_term );
			}
		}
		return $html . '</div>';
	}

	/**
	 * The "Load more" button.
	 *
	 * @param int    $offset      Next offset.
	 * @param string $search_type Type.
	 * @param string $search_term Term.
	 * @return string
	 */
	public static function load_more( $offset, $search_type, $search_term ) {
		return '<p class="wpbot_p_align_center"><button type="button" id="wp-chatbot-loadmore" class="wp-chatbot-loadmore-products" data-offset="' . esc_attr( (string) $offset ) . '" data-search-type="' . esc_attr( $search_type ) . '" data-search-term="' . esc_attr( $search_term ) . '">' . esc_html( self::text( 'qlcd_wp_chatbot_load_more', __( 'Load more', 'chatbot' ) ) ) . ' <span id="wp-chatbot-loadmore-loader"></span></button></p>';
	}

	/**
	 * Category buttons.
	 *
	 * @param array[] $categories  Categories (Store_Service::categories()).
	 * @param bool    $sub_buttons Categories with children open their sub-categories.
	 * @return string
	 */
	public static function categories( array $categories, $sub_buttons ) {
		$html = '';
		foreach ( $categories as $c ) {
			$type  = $sub_buttons && ! empty( $c['has_children'] ) ? 'hasChilds' : 'common';
			$html .= '<span class="qcld-chatbot-product-category" data-category-type="' . esc_attr( $type ) . '" data-category-slug="' . esc_attr( $c['slug'] ) . '" data-category-id="' . esc_attr( (string) $c['id'] ) . '">' . esc_html( $c['name'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * One of the owner's texts (a list of variants per language), as plain text.
	 *
	 * @param string $option   Option.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function text( $option, $fallback ) {
		$value = function_exists( 'qcld_wpb_randmom_message_handle' ) ? qcld_wpb_randmom_message_handle( maybe_unserialize( get_option( $option ) ) ) : '';
		$value = trim( wp_strip_all_tags( is_string( $value ) ? $value : '' ) );
		return '' !== $value ? $value : $fallback;
	}
}
