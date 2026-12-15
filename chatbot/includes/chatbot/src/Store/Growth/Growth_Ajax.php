<?php
/**
 * Chat requests of the WooCommerce chat features: one admin-ajax action, qcld_wpbot_store_growth,
 * with an op (moved from WPBot Pro 0.79; same action, ops and buckets). WPBot Pro's store chat and
 * assets/store/growth.js post to it.
 *
 * | op            | Bucket            | What                                                  |
 * |---------------|-------------------|-------------------------------------------------------|
 * | related       | store_lookup      | suggestions for the product last added to the cart     |
 * | compare       | store_lookup      | comparison table of 2-3 product ids (value)           |
 * | stock_form    | store_lookup      | back-in-stock signup card (value = product id)        |
 * | stock_signup  | store_stock_alert | stores a signup (product, email, consent)             |
 * | panel         | store_lookup      | the product panel's extras (value = product id), for   |
 * |               |                   | hosts that answer the product details themselves      |
 *
 * WPBot Pro adds its own ops (wishlist, saved-cart nudge) with qcld_wpbot_chat/store_growth_ops and
 * answers them with qcld_wpbot_chat/store_growth_answer.
 *
 * Security: a store is active and the chat sells from it, requests from other sites are refused
 * (cached-page policy, as the other store actions), each op's bucket is rate limited; ids are
 * checked against the store (visible products only) and the cart is read on the server. Logged-in
 * visitors also need a valid nonce when a host sets its action (qcld_wpbot_chat/store_growth_nonce;
 * WPBot Pro: its store chat's) or a nonce is sent; guests on cached pages keep the policy above.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Growth requests.
 */
final class Growth_Ajax {

	/**
	 * Action.
	 */
	const ACTION = 'qcld_wpbot_store_growth';

	/**
	 * Back-in-stock signups an hour per visitor.
	 */
	const SIGNUP_LIMIT = 10;

	/**
	 * Op => bucket.
	 *
	 * @return array<string,string>
	 */
	public static function ops() {
		$ops = array(
			'related'      => 'store_lookup',
			'compare'      => 'store_lookup',
			'stock_form'   => 'store_lookup',
			'stock_signup' => 'store_stock_alert',
			'panel'        => 'store_lookup',
		);
		/**
		 * More ops of qcld_wpbot_store_growth (op => rate-limit bucket). The module's ops stay.
		 *
		 * @param array<string,string> $ops Ops.
		 */
		$more = apply_filters( 'qcld_wpbot_chat/store_growth_ops', array() );
		return array_merge( is_array( $more ) ? $more : array(), $ops );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Runs the op after the checks.
	 *
	 * @return void
	 */
	public static function handle() {
		$op  = self::text( 'op' );
		$ops = self::ops();
		if ( ! isset( $ops[ $op ] ) ) {
			wp_send_json( self::fail( __( 'Unknown request.', 'chatbot' ) ), 400 );
		}
		self::guard( $ops[ $op ] );
		wp_send_json( self::run( $op ) );
	}

	/**
	 * Refuses when the chat does not sell, other-site requests and too many requests (sends the
	 * answer and stops).
	 *
	 * @param string $bucket Bucket.
	 * @return void
	 */
	public static function guard( $bucket ) {
		if ( ! Store::enabled() ) {
			$answer            = self::fail( __( 'The store is not available in the chat.', 'chatbot' ) );
			$answer['handled'] = false;
			wp_send_json( $answer );
		}
		if ( ! \QuantumCloud\Chatbot\Legacy\Ajax_Shims::same_site() ) {
			wp_send_json( self::fail( __( 'Request refused.', 'chatbot' ) ), 403 );
		}
		$sent   = self::text( 'nonce' );
		$action = self::nonce_action();
		$valid  = '' !== $sent && function_exists( 'wp_verify_nonce' ) && false !== wp_verify_nonce( $sent, '' !== $action ? $action : self::ACTION );
		if ( ! self::nonce_ok( is_user_logged_in(), $action, $sent, $valid ) ) {
			wp_send_json( self::fail( __( 'Your session has expired. Please reload the page.', 'chatbot' ) ), 403 );
		}
		if ( ! \QuantumCloud\Chatbot\RateLimit\Limiter::hit( $bucket ) ) {
			wp_send_json( self::fail( __( 'Too many requests. Please try again later.', 'chatbot' ) ), 429 );
		}
	}

	/**
	 * The nonce action logged-in requests need ('' = none unless one is sent).
	 *
	 * @return string
	 */
	public static function nonce_action() {
		/**
		 * The nonce action of qcld_wpbot_store_growth for logged-in visitors (WPBot Pro: its store
		 * chat's nonce, which its scripts send). '' = checked only when a nonce is sent.
		 *
		 * @param string $action Action.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/store_growth_nonce', '' );
	}

	/**
	 * Whether a request passes the nonce rule (pure): guests always; logged-in visitors when no
	 * action is set and no nonce is sent, else only with a valid nonce.
	 *
	 * @param bool   $logged_in Logged in.
	 * @param string $action    nonce_action().
	 * @param string $sent      Nonce sent ('' = none).
	 * @param bool   $valid     The sent nonce is valid.
	 * @return bool
	 */
	public static function nonce_ok( $logged_in, $action, $sent, $valid ) {
		if ( ! $logged_in || ( '' === (string) $action && '' === (string) $sent ) ) {
			return true;
		}
		return '' !== (string) $sent && (bool) $valid;
	}

	/**
	 * Answers an op (after the guard).
	 *
	 * @param string $op Op.
	 * @return array ok, html, message.
	 */
	public static function run( $op ) {
		switch ( $op ) {
			case 'related':
				return self::related();
			case 'compare':
				if ( ! Growth_Settings::on( 'compare' ) ) {
					return self::fail( __( 'Comparing is not available.', 'chatbot' ) );
				}
				$products = Compare::products( array_map( 'absint', explode( ',', self::text( 'value' ) ) ) );
				return array(
					'ok'   => count( $products ) >= 2,
					'html' => Compare::html( Compare::build( $products ), $products ),
				);
			case 'stock_form':
				return self::stock_form( absint( self::text( 'value' ) ), '1' === self::text( 'panel' ) );
			case 'stock_signup':
				return self::stock_signup();
			case 'panel':
				$id = absint( self::text( 'value' ) );
				return array(
					'ok'   => true,
					'id'   => $id,
					'html' => Growth_Front::panel_extras( '', $id ),
				);
		}//end switch
		/**
		 * The answer of an op added with qcld_wpbot_chat/store_growth_ops (after the checks).
		 *
		 * @param array|null $answer ok, html, message; null when unknown.
		 * @param string     $op     Op.
		 */
		$answer = apply_filters( 'qcld_wpbot_chat/store_growth_answer', null, $op );
		return is_array( $answer ) ? $answer : self::fail( __( 'Unknown request.', 'chatbot' ) );
	}

	/**
	 * Suggestions for the product last added to the cart; nothing when there are none.
	 *
	 * @return array
	 */
	public static function related() {
		if ( ! Growth_Settings::on( 'related' ) ) {
			return array(
				'ok'   => true,
				'html' => '',
			);
		}
		$store = self::text( 'store' );
		$found = Suggestions::for_cart( preg_match( '/^[a-z0-9_-]{1,20}$/', $store ) ? $store : '' );
		$html  = Growth_Cards::related( $found['products'], $found['title'], $found['added'] );
		/**
		 * HTML of the suggestions after an add to cart (WPBot Pro adds its wishlist buttons).
		 *
		 * @param string $html  HTML (escaped by its source).
		 * @param array  $found added, store, title, products.
		 */
		$html = (string) apply_filters( 'qcld_wpbot_chat/store_growth_related_html', $html, $found );
		return array(
			'ok'       => true,
			'html'     => $html,
			'products' => count( $found['products'] ),
		);
	}

	/**
	 * The signup card for an out-of-stock product.
	 *
	 * @param int  $id    Product.
	 * @param bool $panel For the product panel.
	 * @return array
	 */
	public static function stock_form( $id, $panel = false ) {
		if ( ! Growth_Settings::on( 'stock_alerts' ) ) {
			return self::fail( __( 'Stock alerts are not available.', 'chatbot' ) );
		}
		$p = Stock_Alerts::product( $id );
		if ( ! $p ) {
			return self::fail( __( 'This product is not available.', 'chatbot' ) );
		}
		if ( ! empty( $p['in_stock'] ) ) {
			return array(
				'ok'   => true,
				'html' => Growth_Cards::note(
					sprintf(
						/* translators: %s: product name. */
						__( '%s is in stock.', 'chatbot' ),
						$p['title']
					)
				),
			);
		}
		$user = wp_get_current_user();
		return array(
			'ok'   => true,
			'html' => Growth_Cards::stock_form( $p, $user && $user->ID ? (string) $user->user_email : '', $panel ),
		);
	}

	/**
	 * Stores a back-in-stock signup.
	 *
	 * @return array
	 */
	public static function stock_signup() {
		if ( ! Growth_Settings::on( 'stock_alerts' ) ) {
			return self::fail( __( 'Stock alerts are not available.', 'chatbot' ) );
		}
		$reason = Stock_Alerts::signup( absint( self::text( 'product' ) ), self::text( 'email' ), '1' === self::text( 'consent' ) );
		$text   = self::signup_text( $reason );
		return array(
			'ok'      => in_array( $reason, array( '', 'exists' ), true ),
			'message' => $text,
			'html'    => Growth_Cards::note( $text ),
		);
	}

	/**
	 * What the visitor reads after a signup (pure apart from translation).
	 *
	 * @param string $reason Stock_Alerts::signup() result.
	 * @return string
	 */
	public static function signup_text( $reason ) {
		// The same answer when the address had already asked, so it never shows who asked.
		$done  = __( 'Done! We will email you once when it is back in stock.', 'chatbot' );
		$texts = array(
			''         => $done,
			'exists'   => $done,
			'email'    => __( 'Please enter a valid email address.', 'chatbot' ),
			'consent'  => __( 'Please tick the box so we may email you.', 'chatbot' ),
			'in_stock' => __( 'Good news: it is in stock now.', 'chatbot' ),
			'product'  => __( 'This product is not available.', 'chatbot' ),
		);
		return isset( $texts[ $reason ] ) ? $texts[ $reason ] : $texts['product'];
	}

	/**
	 * A failure.
	 *
	 * @param string $message Message.
	 * @return array
	 */
	public static function fail( $message ) {
		return array(
			'ok'      => false,
			'message' => (string) $message,
			'html'    => Growth_Cards::note( $message ),
		);
	}

	/**
	 * A POST field as text.
	 *
	 * @param string $name Field.
	 * @return string
	 */
	public static function text( $name ) {
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Cached-page policy: checked in guard().
	}
}
