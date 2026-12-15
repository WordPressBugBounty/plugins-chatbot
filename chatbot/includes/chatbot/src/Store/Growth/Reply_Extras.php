<?php
/**
 * Cards added under this request's AI answer: the comparison table of product_compare and the
 * back-in-stock offer for an out-of-stock product the AI found (moved from WPBot Pro 0.79). AI steps
 * only return plain cards, so the features queue their HTML here and qcld_wpbot_chat/ai_bridge_html
 * adds it to the reply (wp_kses_post there, qcldSanitizeHtml in the widget).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

defined( 'ABSPATH' ) || exit;

/**
 * Reply extras.
 */
final class Reply_Extras {

	/**
	 * HTML waiting for this request's reply.
	 *
	 * @var string[]
	 */
	private static $pending = array();

	/**
	 * Hooks (store active).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/ai_bridge_html', array( __CLASS__, 'reply_html' ), 20 );
		add_filter( 'qcld_wpbot_chat/action_types', array( __CLASS__, 'wrap_search' ), 40 );
	}

	/**
	 * Queues HTML for the reply (at most three pieces).
	 *
	 * @param string $html HTML.
	 * @return void
	 */
	public static function queue( $html ) {
		if ( '' !== (string) $html && count( self::$pending ) < 3 ) {
			self::$pending[] = (string) $html;
		}
	}

	/**
	 * Forgets what is queued (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$pending = array();
	}

	/**
	 * What is queued (tests).
	 *
	 * @return string[]
	 */
	public static function pending() {
		return self::$pending;
	}

	/**
	 * Adds the queued HTML under the AI's answer.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function reply_html( $html ) {
		if ( ! self::$pending ) {
			return $html;
		}
		$extra         = implode( '', self::$pending );
		self::$pending = array();
		return $html . $extra;
	}

	/**
	 * Wraps the AI's product search steps: an out-of-stock result gets the signup card.
	 *
	 * @param array $types Step types.
	 * @return array
	 */
	public static function wrap_search( $types ) {
		foreach ( array( 'store_search', 'store_search_filtered' ) as $type ) {
			if ( isset( $types[ $type ] ) && is_callable( $types[ $type ] ) ) {
				$inner          = $types[ $type ];
				$types[ $type ] = static function ( array $action, array $data ) use ( $inner ) {
					$out = call_user_func( $inner, $action, $data );
					return self::after_search( is_array( $out ) ? $out : array() );
				};
			}
		}
		return $types;
	}

	/**
	 * After a product search: the first out-of-stock product gets a signup card.
	 *
	 * @param array $out Step result (cards).
	 * @return array
	 */
	public static function after_search( array $out ) {
		if ( empty( $out['cards'] ) || ! Growth_Settings::on( 'stock_alerts' ) ) {
			return $out;
		}
		$out_of_stock = __( 'Out of stock', 'chatbot' );
		foreach ( (array) $out['cards'] as $card ) {
			if ( empty( $card['note'] ) || $out_of_stock !== $card['note'] || empty( $card['url'] ) ) {
				continue;
			}
			$id = self::id_from_url( (string) $card['url'] );
			$p  = $id ? Stock_Alerts::product( $id ) : null;
			if ( $p && empty( $p['in_stock'] ) ) {
				// wp_kses_post drops form fields: a button that asks the store chat for the form.
				self::queue( Growth_Cards::stock_button( $p ) );
				$out['result'] = (string) $out['result'] . "\nA button to get an email when " . $p['title'] . ' is back in stock is shown under your answer.';
				break;
			}
		}
		return $out;
	}

	/**
	 * A product id from its address (pretty or plain permalinks).
	 *
	 * @param string $url Address.
	 * @return int
	 */
	public static function id_from_url( $url ) {
		$id = function_exists( 'url_to_postid' ) ? (int) url_to_postid( $url ) : 0;
		if ( $id ) {
			return $id;
		}
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		foreach ( array( 'product', 'download' ) as $type ) {
			if ( ! empty( $query[ $type ] ) && is_string( $query[ $type ] ) ) {
				$post = get_page_by_path( sanitize_title( $query[ $type ] ), OBJECT, $type );
				return $post ? (int) $post->ID : 0;
			}
		}
		return isset( $query['p'] ) ? absint( $query['p'] ) : 0;
	}
}
