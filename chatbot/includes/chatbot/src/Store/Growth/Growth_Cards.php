<?php
/**
 * Chat cards of the WooCommerce chat features (moved from WPBot Pro 0.79): suggestions, the
 * back-in-stock signup and its offer, the comparison table's buttons, the product panel's extras and
 * the Compare button on product tiles. Everything is escaped here; the widgets also pass the HTML
 * through qcldSanitizeHtml.
 *
 * Buttons in chat messages keep the store chat's data-qcld-store="growth:<op>" contract: WPBot Pro's
 * store chat posts them (with the card's fields) to qcld_wpbot_store_growth, and without it the
 * module's assets/store/growth.js does. Buttons in the product panel use data-qcld-growth="<op>",
 * which only growth.js handles, so their answer stays in the panel.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

use QuantumCloud\Chatbot\Store\Legacy_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Growth cards.
 */
final class Growth_Cards {

	/**
	 * A note.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function note( $text ) {
		return '<div class="qcld-store-card qcld-store-card--note"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * A chat card button (the store chat's contract; same markup as WPBot Pro's Chat_Cards::button()).
	 *
	 * @param string $label   Label.
	 * @param string $request request:op, for example growth:compare.
	 * @param string $value   data-value.
	 * @param string $extra   Extra classes.
	 * @return string
	 */
	public static function button( $label, $request, $value = '', $extra = '' ) {
		return '<button type="button" class="qcld-store-btn ' . esc_attr( $extra ) . '" data-qcld-store="' . esc_attr( $request ) . '"' . ( '' !== (string) $value ? ' data-value="' . esc_attr( (string) $value ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * A product panel button (only growth.js handles it; the answer replaces the panel's extras).
	 *
	 * @param string $label Label.
	 * @param string $op    Op.
	 * @param string $value data-value.
	 * @param string $extra Extra classes.
	 * @return string
	 */
	public static function panel_button( $label, $op, $value = '', $extra = '' ) {
		return '<button type="button" class="qcld-store-btn ' . esc_attr( $extra ) . '" data-qcld-growth="' . esc_attr( $op ) . '"' . ( '' !== (string) $value ? ' data-value="' . esc_attr( (string) $value ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * "Add to cart" / "Choose options" as on product tiles, or a "View" link.
	 *
	 * @param array $p Product.
	 * @return string
	 */
	public static function tile_button( array $p ) {
		$button = Legacy_Renderer::tile_button( $p );
		return '' !== $button ? $button : '<a class="qcld-store-btn qcld-store-btn--light" href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'chatbot' ) . '</a>';
	}

	/**
	 * Suggestions (after an add to cart, in the chat).
	 *
	 * @param array[] $products Products (1-3).
	 * @param string  $title    Title.
	 * @param int     $added    The product just added (for "Compare these").
	 * @return string
	 */
	public static function related( array $products, $title, $added = 0 ) {
		if ( ! $products ) {
			return '';
		}
		$html = '<div class="qcld-store-card qcld-store-card--growth qcld-store-growth-related"><p class="qcld-store-title">' . esc_html( $title ) . '</p><ul class="qcld-store-growth-list">';
		$ids  = array();
		foreach ( $products as $p ) {
			$ids[] = (int) $p['id'];
			$html .= self::item( $p );
		}
		$html .= '</ul>';
		if ( Growth_Settings::on( 'compare' ) && $added && count( $ids ) >= 1 ) {
			$value = implode( ',', array_slice( array_merge( array( (int) $added ), $ids ), 0, 3 ) );
			$html .= '<div class="qcld-store-actions">' . self::button( __( 'Compare these', 'chatbot' ), 'growth:compare', $value, 'qcld-store-btn--light' ) . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * One suggested product.
	 *
	 * @param array $p Product.
	 * @return string
	 */
	private static function item( array $p ) {
		$img = '' !== (string) $p['image'] ? '<img src="' . esc_url( $p['image'] ) . '" alt="" loading="lazy" />' : '';
		return '<li class="qcld-store-growth-item" data-id="' . esc_attr( (string) $p['id'] ) . '">' . $img . '<span class="qcld-store-growth-info"><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['title'] ) . '</a><span class="qcld-store-growth-price">' . esc_html( $p['price_text'] ) . '</span></span>' . self::tile_button( $p ) . '</li>';
	}

	/**
	 * Back-in-stock signup.
	 *
	 * @param array  $p     Product.
	 * @param string $email Prefill (logged-in customer).
	 * @param bool   $panel In the product panel (its button stays in the panel).
	 * @return string
	 */
	public static function stock_form( array $p, $email = '', $panel = false ) {
		$html  = '<div class="qcld-store-card qcld-store-card--growth qcld-store-growth-stock" data-store="' . esc_attr( $p['store'] ) . '">';
		$html .= '<p class="qcld-store-title">' . esc_html(
			sprintf(
				/* translators: %s: product name. */
				__( '%s is out of stock. Want an email when it is back?', 'chatbot' ),
				$p['title']
			)
		) . '</p>';
		$html .= '<input type="hidden" name="product" value="' . esc_attr( (string) $p['id'] ) . '" />';
		$html .= '<label class="qcld-store-field"><span>' . esc_html__( 'Email', 'chatbot' ) . ' *</span><input type="email" name="email" value="' . esc_attr( $email ) . '" required maxlength="190" autocomplete="email" /></label>';
		$html .= '<label class="qcld-store-check"><input type="checkbox" name="consent" value="1" /> ' . esc_html__( 'Email me once when this product is back in stock. I can unsubscribe at any time.', 'chatbot' ) . '</label>';
		$label = __( 'Notify me', 'chatbot' );
		$html .= '<div class="qcld-store-actions">' . ( $panel ? self::panel_button( $label, 'stock_signup' ) : self::button( $label, 'growth:stock_signup' ) ) . '</div>';
		return $html . '</div>';
	}

	/**
	 * "Email me when it is back" (opens the signup card).
	 *
	 * @param array $p     Product.
	 * @param bool  $panel In the product panel.
	 * @return string
	 */
	public static function stock_button( array $p, $panel = false ) {
		$label = __( 'Email me when it is back', 'chatbot' );
		return '<div class="qcld-store-card qcld-store-card--growth qcld-store-growth-stock-ask"><p>' . esc_html(
			sprintf(
				/* translators: %s: product name. */
				__( '%s is out of stock.', 'chatbot' ),
				$p['title']
			)
		) . '</p><div class="qcld-store-actions">' . ( $panel ? self::panel_button( $label, 'stock_form', (string) (int) $p['id'], 'qcld-store-btn--light' ) : self::button( $label, 'growth:stock_form', (string) (int) $p['id'], 'qcld-store-btn--light' ) ) . '</div></div>';
	}

	/**
	 * Suggestions in the product panel: small rows that open the product in the panel.
	 *
	 * @param array[] $products Products.
	 * @param string  $title    Title.
	 * @return string
	 */
	public static function panel_related( array $products, $title ) {
		if ( ! $products ) {
			return '';
		}
		$html = '<div class="qcld-store-growth-panel-related"><p class="qcld-store-title">' . esc_html( $title ) . '</p><ul class="qcld-store-growth-list">';
		foreach ( $products as $p ) {
			$img   = '' !== (string) $p['image'] ? '<img src="' . esc_url( $p['image'] ) . '" alt="" loading="lazy" />' : '';
			$open  = ! empty( $p['details'] ) ? ' data-qcld-growth-open="' . esc_attr( (string) (int) $p['id'] ) . '"' : '';
			$html .= '<li class="qcld-store-growth-item" data-id="' . esc_attr( (string) $p['id'] ) . '">' . $img . '<span class="qcld-store-growth-info"><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener"' . $open . '>' . esc_html( $p['title'] ) . '</a><span class="qcld-store-growth-price">' . esc_html( $p['price_text'] ) . '</span></span></li>';
		}
		return $html . '</ul></div>';
	}

	/**
	 * The Compare button on a product tile. It is hidden by an inline style that only
	 * assets/store/growth.css overrides (!important), so it shows where that file and the script
	 * that runs it are loaded (the chat window) and nowhere else. Not the `hidden` attribute: the
	 * chat window's stylesheet forces [hidden] to display: none !important.
	 *
	 * @param array $p Product.
	 * @return string
	 */
	public static function compare_pick( array $p ) {
		return '<button type="button" class="qcld-store-compare-pick" data-id="' . esc_attr( (string) (int) $p['id'] ) . '" aria-pressed="false" style="display:none">' . esc_html__( 'Compare', 'chatbot' ) . '</button>';
	}
}
