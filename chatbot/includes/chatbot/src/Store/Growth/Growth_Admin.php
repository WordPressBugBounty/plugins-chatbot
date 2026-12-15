<?php
/**
 * Admin parts of the WooCommerce chat features: the three switches (rows for a settings table), the
 * back-in-stock requests list and the "Often bought together" data's state with "Rebuild now".
 *
 * WPBot Free and WoowBot Free print them on ChatBot › Shopping (Store_Settings_Section); WPBot Pro on
 * Store › Chat shopping. Both save the switches with Growth_Settings::save_form().
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store\Growth;

defined( 'ABSPATH' ) || exit;

/**
 * Admin parts.
 */
final class Growth_Admin {

	/**
	 * "Rebuild now" admin-post action.
	 */
	const REBUILD = 'qcld_wpbot_chat_copurchase_now';

	/**
	 * Rows in the list.
	 */
	const ROWS = 20;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::REBUILD, array( __CLASS__, 'rebuild' ) );
	}

	/**
	 * The switches as rows of a form table.
	 *
	 * @return string
	 */
	public static function switch_rows() {
		$html = '';
		foreach ( Growth_Settings::labels() as $key => $label ) {
			$id    = 'qcld-growth-' . $key;
			$html .= '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label[0] ) . '</label></th><td><label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( Growth_Settings::field( $key ) ) . '" value="1"' . ( Growth_Settings::on( $key ) ? ' checked="checked"' : '' ) . '> ' . esc_html__( 'On', 'chatbot' ) . '</label><p class="description">' . esc_html( $label[1] ) . '</p></td></tr>';
		}
		return $html;
	}

	/**
	 * A status label (pure apart from translation).
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'waiting'      => __( 'Waiting', 'chatbot' ),
			'sent'         => __( 'Emailed', 'chatbot' ),
			'unsubscribed' => __( 'Unsubscribed', 'chatbot' ),
			'expired'      => __( 'Ended (180 days)', 'chatbot' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * The back-in-stock requests and the bought-together state.
	 *
	 * @return string
	 */
	public static function status_html() {
		$html  = '<h3 class="qcld-growth-admin-title">' . esc_html__( 'Back-in-stock requests', 'chatbot' ) . '</h3>';
		$c     = Stock_Alerts::counts();
		$html .= '<p class="description">' . esc_html(
			sprintf(
				/* translators: 1: waiting requests, 2: emailed, 3: unsubscribed, 4: ended. */
				__( '%1$d waiting, %2$d emailed, %3$d unsubscribed, %4$d ended. Each address is used only for its back-in-stock email.', 'chatbot' ),
				$c['waiting'],
				$c['sent'],
				$c['unsubscribed'],
				$c['expired']
			)
		) . '</p>';
		$rows = Stock_Alerts::recent( self::ROWS );
		if ( $rows ) {
			$html .= '<table class="widefat striped qcld-growth-alerts"><thead><tr><th scope="col">' . esc_html__( 'Product', 'chatbot' ) . '</th><th scope="col">' . esc_html__( 'Email', 'chatbot' ) . '</th><th scope="col">' . esc_html__( 'Status', 'chatbot' ) . '</th><th scope="col">' . esc_html__( 'Asked', 'chatbot' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$p     = Stock_Alerts::product( (int) $r['product_id'] );
				$name  = $p ? '<a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['title'] ) . '</a>' : esc_html( '#' . (int) $r['product_id'] );
				$html .= '<tr><td>' . $name . '</td><td>' . esc_html( (string) $r['email'] ) . '</td><td>' . esc_html( self::status_label( (string) $r['status'] ) ) . '</td><td>' . esc_html( self::date( (string) $r['created_at'] ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		} else {
			$html .= '<p>' . esc_html__( 'No requests yet. Shoppers can ask from out-of-stock products in the chat.', 'chatbot' ) . '</p>';
		}
		$html .= '<h3 class="qcld-growth-admin-title">' . esc_html__( 'Often bought together', 'chatbot' ) . '</h3>';
		$s     = Copurchase::state();
		if ( ! empty( $s['built'] ) ) {
			$text = sprintf(
				/* translators: 1: date and time, 2: number of orders. */
				__( 'Last built %1$s from %2$d completed orders of the last 12 months. It is rebuilt every night on this site; no order data leaves it.', 'chatbot' ),
				self::date( gmdate( 'Y-m-d H:i:s', (int) $s['built'] ) ),
				(int) $s['live_orders']
			);
		} else {
			$text = __( 'Built every night from this site\'s completed orders of the last 12 months; no order data leaves the site. Not built yet.', 'chatbot' );
		}
		if ( ! empty( $s['building'] ) ) {
			$text .= ' ' . sprintf(
				/* translators: %d: orders read so far. */
				__( 'A build is running (%d orders read).', 'chatbot' ),
				(int) $s['orders']
			);
		}
		$html .= '<p class="description">' . esc_html( $text ) . '</p>';
		if ( function_exists( 'wc_get_orders' ) && Growth_Settings::on( 'related' ) ) {
			$url   = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::REBUILD ), self::REBUILD );
			$html .= '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Rebuild now', 'chatbot' ) . '</a></p>';
		}
		return '<div class="qcld-growth-admin">' . $html . '</div>';
	}

	/**
	 * A GMT datetime in the site's format and time zone.
	 *
	 * @param string $gmt GMT datetime.
	 * @return string
	 */
	private static function date( $gmt ) {
		if ( '' === $gmt || ! function_exists( 'get_date_from_gmt' ) ) {
			return $gmt;
		}
		return get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	/**
	 * "Rebuild now".
	 *
	 * @return void
	 */
	public static function rebuild() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's shop manager capability.
			wp_die( esc_html__( 'You are not allowed to do this.', 'chatbot' ), 403 );
		}
		check_admin_referer( self::REBUILD );
		Copurchase::build_soon();
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}
}
