<?php
/**
 * Compare 2-3 products (every edition; moved from WPBot Pro 0.79): the AI tool product_compare
 * (next to product_search, also in WPBot Free), typed "compare X and Y" (the classic widget's
 * product search, with or without an AI) and the chat's table card. Values come from the store
 * only: price, rating, stock, category, the product's attributes and its summary.
 *
 * The AI step queues its table for the reply (same request) through Reply_Extras.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Store;
use QuantumCloud\Chatbot\Store\Store_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Compare.
 */
final class Compare {

	/**
	 * Hooks (store active).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/actions', array( __CLASS__, 'actions' ), 30 );
		add_filter( 'qcld_wpbot_chat/action_types', array( __CLASS__, 'types' ), 30 );
		add_filter( 'qcld_wpbot_chat/store_keyword_answer', array( __CLASS__, 'keyword_answer' ), 10, 2 );
	}

	/**
	 * The comparison table (pure).
	 *
	 * @param array[] $products   Products (Product::shape()), 2-3.
	 * @param array   $attributes Product id => [ label => value ].
	 * @param array   $labels     Row labels: price, rating, stock, in_stock, out_of_stock, category, summary, no_reviews.
	 * @return array{ok: bool, titles: string[], ids: int[], rows: array[], differences: string[], different: int[]}
	 */
	public static function table( array $products, array $attributes, array $labels ) {
		$products = array_slice( array_values( $products ), 0, 3 );
		$out      = array(
			'ok'          => count( $products ) >= 2,
			'titles'      => array(),
			'ids'         => array(),
			'rows'        => array(),
			'differences' => array(),
		);
		if ( ! $out['ok'] ) {
			return $out;
		}
		// Built-in rows and attribute rows have their own keys, so an attribute called "Price" (or the
		// translation of any built-in label) gets its own row instead of joining the built-in one.
		$rows = array(
			'b:price'    => array( $labels['price'], array() ),
			'b:rating'   => array( $labels['rating'], array() ),
			'b:stock'    => array( $labels['stock'], array() ),
			'b:category' => array( $labels['category'], array() ),
		);
		$attr = array();
		foreach ( $products as $p ) {
			foreach ( isset( $attributes[ $p['id'] ] ) ? (array) $attributes[ $p['id'] ] : array() as $label => $value ) {
				$attr[ (string) $label ] = true;
			}
		}
		foreach ( array_keys( $attr ) as $label ) {
			$rows[ 'a:' . $label ] = array( (string) $label, array() );
		}
		$rows['b:summary'] = array( $labels['summary'], array() );
		foreach ( $products as $p ) {
			$out['titles'][]         = (string) $p['title'];
			$out['ids'][]            = (int) $p['id'];
			$rows['b:price'][1][]    = (string) $p['price_text'];
			$rows['b:rating'][1][]   = $p['reviews'] > 0 ? number_format( (float) $p['rating'], 1 ) . ' / 5 (' . (int) $p['reviews'] . ')' : $labels['no_reviews'];
			$rows['b:stock'][1][]    = $p['in_stock'] ? ( null !== $p['stock_qty'] && $p['stock_qty'] > 0 && $p['stock_qty'] <= 10 ? $labels['in_stock'] . ' (' . (int) $p['stock_qty'] . ')' : $labels['in_stock'] ) : $labels['out_of_stock'];
			$rows['b:category'][1][] = implode( ', ', array_slice( (array) $p['categories'], 0, 3 ) );
			foreach ( array_keys( $attr ) as $label ) {
				$rows[ 'a:' . $label ][1][] = isset( $attributes[ $p['id'] ][ $label ] ) ? (string) $attributes[ $p['id'] ][ $label ] : '–';
			}
			$rows['b:summary'][1][] = self::cut( (string) $p['summary'], 140 );
		}
		$out['different'] = array();
		foreach ( $rows as $key => $row ) {
			list( $label, $values ) = $row;
			if ( '' === implode( '', $values ) ) {
				continue;
			}
			$out['rows'][] = array_merge( array( (string) $label ), $values );
			if ( count( array_unique( $values ) ) > 1 && 'b:summary' !== $key ) {
				$out['differences'][] = (string) $label;
				// Row numbers: two rows may share a label.
				$out['different'][] = count( $out['rows'] ) - 1;
			}
		}
		return $out;
	}

	/**
	 * Text cut to a length on a word (pure).
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	public static function cut( $text, $max ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		$sp  = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $sp && $sp > $max / 2 ? mb_substr( $cut, 0, $sp ) : $cut, ' ,.;:' ) . '…';
	}

	/**
	 * Row labels.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'price'        => __( 'Price', 'chatbot' ),
			'rating'       => __( 'Rating', 'chatbot' ),
			'stock'        => __( 'Stock', 'chatbot' ),
			'in_stock'     => __( 'In stock', 'chatbot' ),
			'out_of_stock' => __( 'Out of stock', 'chatbot' ),
			'category'     => __( 'Category', 'chatbot' ),
			'summary'      => __( 'About', 'chatbot' ),
			'no_reviews'   => __( 'No reviews yet', 'chatbot' ),
		);
	}

	/**
	 * The product words of a typed comparison request, or null when the text does not ask to
	 * compare (pure). "compare A and B", "A vs B", "A versus B", "difference between A and B".
	 *
	 * @param string   $text  Text.
	 * @param string[] $words Extra words that start a comparison (other languages).
	 * @return string|null
	 */
	public static function request( $text, array $words = array() ) {
		$found = self::parse( $text, $words );
		return null === $found ? null : $found['phrase'];
	}

	/**
	 * A typed comparison request (pure): its product words and whether it asked outright
	 * ("compare …", "difference between …") or only put "vs" / "versus" between words.
	 *
	 * @param string   $text  Text.
	 * @param string[] $words Extra words that start a comparison.
	 * @return array{phrase: string, explicit: bool}|null
	 */
	public static function parse( $text, array $words = array() ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( '' === $text || mb_strlen( $text ) > 200 ) {
			return null;
		}
		$starts = array_merge( array( 'compare', 'comparison of', 'comparison between', 'difference between', 'differences between', 'what is the difference between', "what's the difference between" ), $words );
		foreach ( $starts as $start ) {
			$start = trim( (string) $start );
			if ( '' !== $start && preg_match( '/^(?:please\s+|can you\s+|could you\s+)?' . preg_quote( $start, '/' ) . '\b\s*(.+)$/iu', $text, $m ) ) {
				return array(
					'phrase'   => trim( $m[1], " \t?.!" ),
					'explicit' => true,
				);
			}
		}
		if ( preg_match( '/\S\s+(?:vs\.?|versus)\s+\S/iu', $text ) ) {
			return array(
				'phrase'   => trim( $text, " \t?.!" ),
				'explicit' => false,
			);
		}
		return null;
	}

	/**
	 * The products of a bare "A vs B" (pure apart from the search): each side must be a product's
	 * whole title, or find exactly one product. Otherwise it is an ordinary search ("Lakers vs Celtics
	 * jersey" in a shop of jerseys), and nothing is returned.
	 *
	 * @param string   $phrase Words.
	 * @param callable $search fn( string $words, int $limit ): array[] products.
	 * @return array[]
	 */
	public static function find_sides( $phrase, callable $search ) {
		$sides = preg_split( '/\s+(?:vs\.?|versus)\s+/iu', (string) $phrase );
		$sides = array_values( array_filter( array_map( 'trim', (array) $sides ), 'strlen' ) );
		if ( count( $sides ) < 2 || count( $sides ) > 3 ) {
			return array();
		}
		$found = array();
		foreach ( $sides as $side ) {
			$hits = (array) call_user_func( $search, $side, 5 );
			$pick = null;
			foreach ( $hits as $p ) {
				if ( self::named( $p['title'], $side ) && self::named( $side, $p['title'] ) ) {
					$pick = $p;
					break;
				}
			}
			if ( null === $pick && 1 === count( $hits ) ) {
				$pick = $hits[0];
			}
			if ( null === $pick || isset( $found[ $pick['id'] ] ) ) {
				return array();
			}
			$found[ $pick['id'] ] = $pick;
		}
		return array_values( $found );
	}

	/**
	 * Whether every word of a title is in a text (pure): finds the products a request names when
	 * the separators between them are gone (the widget drops stop words such as "and").
	 *
	 * @param string $title Product title.
	 * @param string $text  Request.
	 * @return bool
	 */
	public static function named( $title, $text ) {
		$words = static function ( $s ) {
			return array_filter( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( (string) $s ) ) );
		};
		$title = $words( $title );
		return $title && ! array_diff( $title, $words( $text ) );
	}

	/**
	 * The products a request names (2-3, visible), in the order asked.
	 *
	 * Each name must point at one product with confidence: the product's whole title, or the only
	 * product whose title holds every word of the name. A name that finds no product, or several
	 * ("WoowBot Free and Pro" in a shop of WoowBot Pro editions), is not a comparison: the question
	 * goes on to the AI or the knowledge base instead of a table of products nobody asked about.
	 *
	 * @param string        $phrase request().
	 * @param callable|null $search fn( string $words, int $limit ): array[] products (the store by default).
	 * @return array[]
	 */
	public static function find( $phrase, $search = null ) {
		$search = is_callable( $search ) ? $search : static function ( $words, $limit ) {
			return self::search( $words, $limit );
		};
		$names  = self::names( $phrase );
		if ( count( $names ) >= 2 ) {
			$found = array();
			foreach ( $names as $name ) {
				$pick = self::pick( $name, (array) call_user_func( $search, $name, 5 ) );
				if ( null === $pick || isset( $found[ $pick['id'] ] ) ) {
					return array();
				}
				$found[ $pick['id'] ] = $pick;
			}
			return array_slice( array_values( $found ), 0, 3 );
		}
		// No clear separators: the products whose whole title is in the request.
		$found = array();
		foreach ( (array) call_user_func( $search, $phrase, 10 ) as $p ) {
			if ( self::named( $p['title'], $phrase ) && ! isset( $found[ $p['id'] ] ) ) {
				$found[ $p['id'] ] = $p;
			}
		}
		return array_slice( array_values( $found ), 0, 3 );
	}

	/**
	 * The one product a name points at, or null (pure): a product whose title is exactly the name's
	 * words, else the only product whose title holds every word of the name.
	 *
	 * @param string  $name Name as typed.
	 * @param array[] $hits Search results.
	 * @return array|null
	 */
	public static function pick( $name, array $hits ) {
		$holding = array();
		foreach ( $hits as $p ) {
			if ( ! self::named( $name, $p['title'] ) ) {
				continue;
			}
			if ( self::named( $p['title'], $name ) ) {
				return $p;
			}
			$holding[ $p['id'] ] = $p;
		}
		return 1 === count( $holding ) ? reset( $holding ) : null;
	}

	/**
	 * Store search across the chat's stores (out-of-stock products included).
	 *
	 * @param string $query Words.
	 * @param int    $limit Most products.
	 * @return array[]
	 */
	private static function search( $query, $limit ) {
		return Store_Service::products(
			array(
				'list'     => 'search',
				'query'    => (string) $query,
				'limit'    => (int) $limit,
				'in_stock' => false,
			)
		)['items'];
	}

	/**
	 * Answers a typed comparison in the classic widget's product search (the answer keys it reads),
	 * or null when the text is not one or fewer than two products were found.
	 *
	 * @param array|null $answer Earlier answer.
	 * @param string     $text   The visitor's words.
	 * @return array|null
	 */
	public static function keyword_answer( $answer, $text ) {
		if ( null !== $answer || ! Growth_Settings::on( 'compare' ) ) {
			return $answer;
		}
		/**
		 * Words that start a comparison request besides the English ones ("vergleiche", "comparer").
		 *
		 * @param string[] $words Words.
		 */
		$asked = self::parse( (string) $text, (array) apply_filters( 'qcld_wpbot_chat/store_compare_words', array() ) );
		if ( null === $asked ) {
			return null;
		}
		$phrase = $asked['phrase'];
		// A product named like the request ("Batman vs Superman") is a search, not a comparison.
		foreach ( self::search( $phrase, 3 ) as $p ) {
			if ( 0 === strcasecmp( trim( (string) $p['title'] ), $phrase ) ) {
				return null;
			}
		}
		$found = $asked['explicit'] ? self::find( $phrase ) : self::find_sides(
			$phrase,
			static function ( $words, $limit ) {
				return self::search( $words, $limit );
			}
		);
		if ( count( $found ) < 2 ) {
			return null;
		}
		return array(
			'html'        => self::html( self::build( $found ), $found ),
			'product_num' => count( $found ),
			'per_page'    => count( $found ),
		);
	}

	/**
	 * Visible products by id from the chat's stores (unknown and hidden ones are left out).
	 *
	 * @param int[] $ids Ids.
	 * @return array[]
	 */
	public static function products( array $ids ) {
		$out = array();
		foreach ( array_slice( array_unique( array_map( 'absint', $ids ) ), 0, 3 ) as $id ) {
			foreach ( Store_Service::catalogs() as $catalog ) {
				$p = $id ? $catalog->product( $id ) : null;
				if ( $p ) {
					$out[] = $p;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * A product's visible attributes as label => value (WooCommerce; EDD has none).
	 *
	 * @param array $p Product.
	 * @return array
	 */
	public static function attributes( array $p ) {
		if ( 'woocommerce' !== $p['store'] || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$product = wc_get_product( (int) $p['id'] );
		if ( ! $product ) {
			return array();
		}
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_object( $attribute ) || ! $attribute->get_visible() ) {
				continue;
			}
			$values = $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) ) : $attribute->get_options();
			$label  = wc_attribute_label( $attribute->get_name(), $product );
			if ( $values ) {
				$out[ (string) $label ] = self::cut( implode( ', ', array_map( 'strval', (array) $values ) ), 60 );
			}
			if ( count( $out ) >= 6 ) {
				break;
			}
		}
		if ( $product->has_weight() ) {
			$out[ __( 'Weight', 'chatbot' ) ] = wc_format_weight( $product->get_weight() );
		}
		if ( $product->has_dimensions() ) {
			$out[ __( 'Dimensions', 'chatbot' ) ] = wc_format_dimensions( $product->get_dimensions( false ) );
		}
		return $out;
	}

	/**
	 * The table for products, with attributes.
	 *
	 * @param array[] $products Products.
	 * @return array
	 */
	public static function build( array $products ) {
		$attributes = array();
		foreach ( $products as $p ) {
			$attributes[ $p['id'] ] = self::attributes( $p );
		}
		return self::table( $products, $attributes, self::labels() );
	}

	/**
	 * The table card (escaped). Add-to-cart buttons for products the chat can add in one click.
	 *
	 * @param array   $t        table().
	 * @param array[] $products Products (same order).
	 * @return string
	 */
	public static function html( array $t, array $products ) {
		if ( empty( $t['ok'] ) ) {
			return Growth_Cards::note( __( 'Choose two or three products to compare.', 'chatbot' ) );
		}
		$html  = '<div class="qcld-store-card qcld-store-card--compare"><p class="qcld-store-title">' . esc_html__( 'Side by side', 'chatbot' ) . '</p>';
		$html .= '<div class="qcld-store-compare-wrap"><table class="qcld-store-compare"><thead><tr><th scope="col"></th>';
		foreach ( $products as $p ) {
			$html .= '<th scope="col"><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['title'] ) . '</a></th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $t['rows'] as $i => $row ) {
			$label = array_shift( $row );
			$diff  = isset( $t['different'] ) ? in_array( $i, $t['different'], true ) : in_array( $label, $t['differences'], true );
			$html .= '<tr' . ( $diff ? ' class="is-different"' : '' ) . '><th scope="row">' . esc_html( $label ) . '</th>';
			foreach ( $row as $value ) {
				$html .= '<td>' . esc_html( $value ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '<tr class="qcld-store-compare-buy"><th scope="row"></th>';
		foreach ( $products as $p ) {
			$html .= '<td>' . Growth_Cards::tile_button( $p ) . '</td>';
		}
		$html .= '</tr></tbody></table></div></div>';
		return $html;
	}

	/**
	 * The AI tool product_compare.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function actions( $actions ) {
		// Like product_search: only while the chat sells from the store.
		if ( ! Growth_Settings::on( 'compare' ) || ! Store::enabled() ) {
			return $actions;
		}
		$actions['product_compare'] = array(
			'id'           => 'product_compare',
			'name'         => __( 'Product compare', 'chatbot' ),
			'description'  => 'Compare two or three products of the store side by side: price, rating, stock, category, attributes and summary.',
			'tool'         => 'product_compare',
			'fields'       => array(
				array(
					'name'     => 'products',
					'label'    => 'The two or three product names to compare, separated by " | ", for example "Trail Tee | Ridge Tee".',
					'required' => true,
				),
			),
			'steps'        => array( array( 'type' => 'store_compare' ) ),
			'availability' => array(),
			'limit'        => 'lookup',
			'instructions' => 'When the visitor wants to compare products or choose between two or three, call product_compare with their names. A table appears under your answer; point out the main differences in one or two sentences and never invent values.',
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
		$types['store_compare'] = array( __CLASS__, 'step' );
		return $types;
	}

	/**
	 * Names from the AI's field (pure).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function names( $text ) {
		$parts = preg_split( '/\s*(?:\||;|\n|\bvs\.?(?=\s)|\bversus\b)\s*/iu', (string) $text );
		if ( count( array_filter( array_map( 'trim', (array) $parts ) ) ) < 2 ) {
			// Plain language ("A and B", "A, B"): only when no clearer separator was used.
			$parts = preg_split( '/\s*(?:,|\band\b|&)\s*/iu', (string) $text );
		}
		$out = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( (string) $part, " \t\"'" );
			if ( '' !== $part && ! in_array( $part, $out, true ) ) {
				$out[] = $part;
			}
		}
		return array_slice( $out, 0, 3 );
	}

	/**
	 * Step: compare products by name.
	 *
	 * @param array $action Action.
	 * @param array $data   Answers (products).
	 * @return array
	 */
	public static function step( array $action, array $data ) {
		$found = self::find( isset( $data['products'] ) ? sanitize_text_field( (string) $data['products'] ) : '' );
		if ( count( $found ) < 2 ) {
			return array(
				'ok'     => true,
				'result' => 'Fewer than two of those products were found. Ask the visitor which products they mean, or call product_search first.',
			);
		}
		$t = self::build( $found );
		Reply_Extras::queue( self::html( $t, $found ) );
		$lines = array();
		foreach ( $t['rows'] as $row ) {
			$lines[] = implode( ' | ', $row );
		}
		return array(
			'ok'     => true,
			'result' => 'Comparison of ' . implode( ', ', $t['titles'] ) . " (a table is shown under your answer):\n" . implode( "\n", $lines ) . ( $t['differences'] ? "\nThey differ in: " . implode( ', ', $t['differences'] ) . '.' : '' ),
		);
	}
}
