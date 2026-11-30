<?php
/**
 * Page rule packs (Start Menu relevance SR1): a set of Context Aware page rules added in one click
 * on the Context Aware screen, and used for new WPBot Pro sites (owner R1).
 *
 * A pack names items by their key (built-in items as builtin:<id>); only items the site has are
 * added, the rest are listed as skipped. Rules use the conditions library's page_type and url
 * conditions (WPBot Pro, contract C-2).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Page rule packs.
 */
final class Menu_Packs {

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_qcld_wpbot_menu_pack', array( __CLASS__, 'ajax_pack' ) );
	}

	/**
	 * The packs: id => { label, rules: [ { key, action, conditions: [ type, op, value ], greeting } ] }.
	 *
	 * @return array
	 */
	public static function packs() {
		$page  = static function ( $type ) {
			return array(
				'type'  => 'page_type',
				'op'    => 'is',
				'value' => $type,
			);
		};
		$url   = static function ( $part ) {
			return array(
				'type'  => 'url',
				'op'    => 'contains',
				'value' => $part,
			);
		};
		$packs = array(
			'shop'     => array(
				'label' => __( 'Shop', 'chatbot' ),
				'rules' => array(
					array( 'action:product', 'first', array( $page( 'product' ) ), __( 'Questions about this product? I can help.', 'chatbot' ) ),
					array( 'builtin:ask', 'first', array( $page( 'product' ) ), '' ),
					array( 'builtin:ask', 'first', array( $page( 'checkout' ) ), __( 'Questions about payment or delivery? Ask me.', 'chatbot' ) ),
					array( 'action:order', 'first', array( $page( 'checkout' ) ), '' ),
					array( 'action:order', 'first', array( $page( 'account' ) ), '' ),
					array( 'action:product', 'first', array( $page( 'shop' ) ), '' ),
					array( 'action:product', 'first', array( $page( 'category' ) ), '' ),
				),
			),
			'blog'     => array(
				'label' => __( 'Blog', 'chatbot' ),
				'rules' => array(
					array( array( 'builtin:site_search', 'action:site_search' ), 'first', array( $page( 'post' ) ), '' ),
					array( 'builtin:ask', 'first', array( $page( 'post' ) ), '' ),
					array( 'builtin:subscription', 'first', array( $page( 'post' ) ), __( 'Enjoying the article? I can find more for you.', 'chatbot' ) ),
				),
			),
			'services' => array(
				'label' => __( 'Services', 'chatbot' ),
				'rules' => array(
					array( 'builtin:send_email', 'first', array( $url( 'contact' ) ), '' ),
					array( 'builtin:call_me', 'first', array( $url( 'contact' ) ), '' ),
					array( 'builtin:ask', 'first', array( $url( 'pricing' ) ), __( 'Questions about our prices? Ask me.', 'chatbot' ) ),
					array( 'builtin:send_email', 'first', array( $url( 'pricing' ) ), '' ),
				),
			),
		);
		/**
		 * Page rule packs.
		 *
		 * @param array $packs id => { label, rules: [ [ item key (or keys), action, conditions, greeting ] ] }.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/menu_packs', $packs );
	}

	/**
	 * The pack that fits the site: Shop with a store, otherwise Blog.
	 *
	 * @return string
	 */
	public static function for_site() {
		/**
		 * Whether the site sells (WPBot Pro adds Easy Digital Downloads).
		 *
		 * @param bool $store WooCommerce is active.
		 */
		return apply_filters( 'qcld_wpbot_chat/menu_pack_store', Options::woocommerce_active() ) ? 'shop' : 'blog';
	}

	/**
	 * A pack's rules for the items this site has.
	 *
	 * @param string $id      Pack id.
	 * @param array  $skipped Filled with the labels of rules whose item the site doesn't have.
	 * @return array[] Rules (Menu_Rules shape).
	 */
	public static function rules( $id, &$skipped = array() ) {
		$packs   = self::packs();
		$skipped = array();
		if ( ! isset( $packs[ $id ] ) ) {
			return array();
		}
		$by_key = array();
		foreach ( Menu_Items::items() as $item ) {
			if ( Menu_Items::available( $item ) ) {
				$by_key[ (string) $item['key'] ] = (string) $item['id'];
			}
		}
		$out = array();
		foreach ( (array) $packs[ $id ]['rules'] as $rule ) {
			list( $keys, $action, $conditions, $greeting ) = array_pad( (array) $rule, 4, '' );
			// An item can be stored under more than one key (Site Search from WPBot Free's old menu is
			// action:site_search): the first the site has wins.
			$found = '';
			foreach ( (array) $keys as $key ) {
				if ( isset( $by_key[ (string) $key ] ) ) {
					$found = $by_key[ (string) $key ];
					break;
				}
			}
			if ( '' === $found ) {
				$skipped[] = (string) ( is_array( $keys ) ? reset( $keys ) : $keys );
				continue;
			}
			$out[] = array(
				'item'       => $found,
				'action'     => $action,
				'conditions' => array(
					'match' => 'all',
					'rules' => (array) $conditions,
				),
				'greeting'   => (string) $greeting,
			);
		}//end foreach
		$skipped = array_values( array_unique( $skipped ) );
		return Menu_Rules::clean( $out );
	}

	/**
	 * AJAX: a pack's rules for the Context Aware screen (added to the editor; saved with the form).
	 *
	 * @return void
	 */
	public static function ajax_pack() {
		check_ajax_referer( 'qcld_wpbot_menu_preview', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$id      = isset( $_POST['pack'] ) ? sanitize_key( wp_unslash( $_POST['pack'] ) ) : '';
		$skipped = array();
		$rules   = self::rules( $id, $skipped );
		$names   = array();
		foreach ( $skipped as $key ) {
			$names[] = 0 === strpos( $key, 'builtin:' ) ? str_replace( '_', ' ', substr( $key, 8 ) ) : $key;
		}
		wp_send_json_success(
			array(
				'rules'   => $rules,
				'skipped' => $names,
			)
		);
	}
}
