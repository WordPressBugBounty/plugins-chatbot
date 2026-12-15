<?php
/**
 * Store emails (back in stock; WPBot Pro's retention and picks emails use it too): the HTML layout,
 * signed unsubscribe links (also sent as List-Unsubscribe) and the unsubscribe list of email hashes.
 *
 * Moved from WPBot Pro (0.79) with the same link parameter (qcld_growth_unsub), the same signature
 * (links in emails already sent keep working) and the same unsubscribe list option.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

defined( 'ABSPATH' ) || exit;

/**
 * Growth mailer.
 */
final class Mailer {

	/**
	 * Unsubscribe parameter.
	 */
	const PARAM = 'qcld_growth_unsub';

	/**
	 * Unsubscribed email hashes (hash => time).
	 */
	const SUPPRESSED = 'qcld_wpbot_chat_growth_suppressed';

	/**
	 * Most hashes kept.
	 */
	const MAX_SUPPRESSED = 20000;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 1 );
	}

	/**
	 * A signed token (pure).
	 *
	 * @param string $purpose stock | retention.
	 * @param string $ref     Alert id or email hash.
	 * @param int    $expires Expiry.
	 * @param string $secret  Secret.
	 * @return string
	 */
	public static function token( $purpose, $ref, $expires, $secret ) {
		return $purpose . '.' . $ref . '.' . (int) $expires . '.' . substr( hash_hmac( 'sha256', $purpose . '|' . $ref . '|' . (int) $expires, (string) $secret ), 0, 32 );
	}

	/**
	 * The purpose and reference of a valid token, or null (pure).
	 *
	 * @param string $token  Token.
	 * @param string $secret Secret.
	 * @param int    $now    Now.
	 * @return array|null [ purpose, ref ].
	 */
	public static function verify( $token, $secret, $now ) {
		if ( ! is_string( $token ) || ! preg_match( '/^(stock|retention)\.([a-f0-9]{1,64})\.(\d{1,12})\.([a-f0-9]{32})$/', $token, $m ) ) {
			return null;
		}
		if ( (int) $m[3] < (int) $now ) {
			return null;
		}
		return hash_equals( self::token( $m[1], $m[2], (int) $m[3], $secret ), $token ) ? array( $m[1], $m[2] ) : null;
	}

	/**
	 * The secret.
	 *
	 * @return string
	 */
	public static function secret() {
		return wp_salt( 'auth' ) . '|qcld_wpbot_growth';
	}

	/**
	 * An unsubscribe link (works for two years).
	 *
	 * @param string $purpose stock | retention.
	 * @param string $ref     Alert id or email hash.
	 * @return string
	 */
	public static function unsubscribe_url( $purpose, $ref ) {
		return add_query_arg( self::PARAM, self::token( $purpose, (string) $ref, time() + 730 * DAY_IN_SECONDS, self::secret() ), home_url( '/' ) );
	}

	/**
	 * Whether an email hash unsubscribed from retention emails.
	 *
	 * @param string $hash Email hash.
	 * @return bool
	 */
	public static function suppressed( $hash ) {
		$list = get_option( self::SUPPRESSED, array() );
		return '' !== (string) $hash && is_array( $list ) && isset( $list[ (string) $hash ] );
	}

	/**
	 * Adds an email hash to the unsubscribe list.
	 *
	 * @param string $hash Email hash.
	 * @return void
	 */
	public static function suppress( $hash ) {
		if ( '' === (string) $hash ) {
			return;
		}
		$list                   = get_option( self::SUPPRESSED, array() );
		$list                   = is_array( $list ) ? $list : array();
		$list[ (string) $hash ] = time();
		if ( count( $list ) > self::MAX_SUPPRESSED ) {
			$list = array_slice( $list, -self::MAX_SUPPRESSED, null, true );
		}
		update_option( self::SUPPRESSED, $list, false );
	}

	/**
	 * Removes an email hash from the unsubscribe list (privacy erase).
	 *
	 * @param string $hash Email hash.
	 * @return void
	 */
	public static function forget( $hash ) {
		$list = get_option( self::SUPPRESSED, array() );
		if ( is_array( $list ) && isset( $list[ (string) $hash ] ) ) {
			unset( $list[ (string) $hash ] );
			update_option( self::SUPPRESSED, $list, false );
		}
	}

	/**
	 * Opens an unsubscribe link.
	 *
	 * @return void
	 */
	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed links from emails.
		$raw = isset( $_GET[ self::PARAM ] ) && is_string( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		if ( '' === $raw ) {
			return;
		}
		$found = self::verify( $raw, self::secret(), time() );
		if ( null === $found ) {
			wp_die( esc_html__( 'This unsubscribe link has expired or is not valid.', 'chatbot' ), esc_html__( 'Unsubscribe', 'chatbot' ), array( 'response' => 200 ) );
		}
		if ( 'stock' === $found[0] ) {
			Stock_Alerts::unsubscribe( (int) $found[1] );
			$text = __( 'You will not get an email when this product is back in stock.', 'chatbot' );
		} else {
			self::suppress( $found[1] );
			/**
			 * An email hash unsubscribed from reminder emails (WPBot Pro's retention flows stop for it).
			 *
			 * @param string $hash Email hash.
			 */
			do_action( 'qcld_wpbot_chat/growth_unsubscribed', (string) $found[1] );
			$text = __( 'You are unsubscribed from our reminder and thank-you emails.', 'chatbot' );
		}
		wp_die( esc_html( $text ) . ' <a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'chatbot' ) . '</a>', esc_html__( 'Unsubscribed', 'chatbot' ), array( 'response' => 200 ) );
	}

	/**
	 * The email HTML (escaped; pure apart from escaping and translation).
	 *
	 * Fields of $m: paragraphs (string[]), products (array[]: title, url, image, price_text),
	 * button (label), url, why (footer reason), unsubscribe (URL), store, address.
	 *
	 * @param array $m Fields listed above.
	 * @return string
	 */
	public static function html( array $m ) {
		$m      = array_merge(
			array(
				'paragraphs'  => array(),
				'products'    => array(),
				'button'      => '',
				'url'         => '',
				'why'         => '',
				'unsubscribe' => '',
				'store'       => '',
				'address'     => '',
			),
			$m
		);
		$button = 'display:inline-block;padding:12px 22px;border-radius:6px;background:#2271b1;color:#ffffff;text-decoration:none;font-weight:600';
		$html   = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head><body style="margin:0;background:#f6f7f7">';
		$html  .= '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1d2327;max-width:560px;margin:0 auto;background:#ffffff;padding:24px">';
		$html  .= '<p style="font-size:18px;font-weight:600;margin:0 0 16px">' . esc_html( (string) $m['store'] ) . '</p>';
		foreach ( (array) $m['paragraphs'] as $p ) {
			$html .= '<p style="margin:0 0 12px">' . esc_html( (string) $p ) . '</p>';
		}
		if ( $m['products'] ) {
			$html .= '<table role="presentation" style="border-collapse:collapse;width:100%;margin:16px 0">';
			foreach ( (array) $m['products'] as $p ) {
				$img   = ! empty( $p['image'] ) ? '<img src="' . esc_url( (string) $p['image'] ) . '" width="56" height="56" alt="" style="display:block;border-radius:4px;object-fit:cover">' : '';
				$html .= '<tr><td style="padding:8px 12px 8px 0;border-bottom:1px solid #f0f0f1;width:56px">' . $img . '</td><td style="padding:8px 0;border-bottom:1px solid #f0f0f1"><a href="' . esc_url( (string) $p['url'] ) . '" style="color:#1d2327">' . esc_html( (string) $p['title'] ) . '</a></td><td style="padding:8px 0;border-bottom:1px solid #f0f0f1;text-align:right;white-space:nowrap">' . esc_html( isset( $p['price_text'] ) ? (string) $p['price_text'] : '' ) . '</td></tr>';
			}
			$html .= '</table>';
		}
		if ( '' !== (string) $m['url'] && '' !== (string) $m['button'] ) {
			$html .= '<p style="margin:20px 0;text-align:center"><a href="' . esc_url( (string) $m['url'] ) . '" style="' . esc_attr( $button ) . '">' . esc_html( (string) $m['button'] ) . '</a></p>';
		}
		$html .= '<p style="color:#646970;font-size:12px;margin-top:28px;border-top:1px solid #f0f0f1;padding-top:12px">' . esc_html( (string) $m['why'] );
		if ( '' !== (string) $m['unsubscribe'] ) {
			$html .= ' <a href="' . esc_url( (string) $m['unsubscribe'] ) . '" style="color:#646970">' . esc_html__( 'Unsubscribe', 'chatbot' ) . '</a>';
		}
		if ( '' !== (string) $m['address'] ) {
			$html .= '<br>' . esc_html( (string) $m['address'] );
		}
		return $html . '</p></div></body></html>';
	}

	/**
	 * The store's address for the email footer (WooCommerce's store address).
	 *
	 * @return string
	 */
	public static function address() {
		$parts = array();
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$c     = WC()->countries;
			$parts = array( $c->get_base_address(), $c->get_base_address_2(), trim( $c->get_base_postcode() . ' ' . $c->get_base_city() ), $c->get_base_country() );
		}
		/**
		 * The store address under store emails (WPBot Pro: its cart recovery address).
		 *
		 * @param string $address Address.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/store_mail_address', implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $parts ) ) ) ) );
	}

	/**
	 * Sends an email.
	 *
	 * @param string $to          Recipient.
	 * @param string $subject     Subject.
	 * @param array  $m           html() fields (store and address are filled in).
	 * @return bool
	 */
	public static function send( $to, $subject, array $m ) {
		$m['store']   = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$m['address'] = self::address();
		$headers      = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( ! empty( $m['unsubscribe'] ) ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( (string) $m['unsubscribe'] ) . '>';
		}
		return (bool) wp_mail( (string) $to, wp_specialchars_decode( (string) $subject, ENT_QUOTES ), self::html( $m ), $headers );
	}
}
