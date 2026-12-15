<?php
/**
 * "Hide from the chatbot" on WooCommerce's product screens: a checkbox in Product data › General,
 * the same in quick edit, a choice in bulk edit, and a "Hidden from the chatbot" label in the
 * product list. WooCommerce checks the user and its own nonce before each of its save hooks.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Product screens.
 */
final class Chat_Hidden_Admin {

	/**
	 * Quick edit marker field (the checkbox is not posted when unticked).
	 */
	const QUICK = '_qcld_wpbot_chat_hidden_quick';

	/**
	 * Bulk edit field ('' no change, 'hide', 'show').
	 */
	const BULK = '_qcld_wpbot_chat_hidden_bulk';

	/**
	 * Hooks in (admin requests).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_product_quick_edit_end', array( __CLASS__, 'quick_field' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( __CLASS__, 'save_quick' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'bulk_field' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( __CLASS__, 'save_bulk' ) );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'inline_data' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'quick_edit_script' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state' ), 10, 2 );
	}

	/**
	 * The checkbox in Product data › General.
	 *
	 * @return void
	 */
	public static function field() {
		if ( ! function_exists( 'woocommerce_wp_checkbox' ) ) {
			return;
		}
		global $post;
		$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
		echo '<div class="options_group qcld-chat-hidden">';
		woocommerce_wp_checkbox(
			array(
				'id'          => Chat_Hidden::META,
				'value'       => Chat_Hidden::is_hidden( $id ) ? 'yes' : 'no',
				'cbvalue'     => 'yes',
				'label'       => __( 'Hide from the chatbot', 'chatbot' ),
				'description' => __( 'The chat never lists, shows or recommends this product. It stays in your shop, in site search, on its own page and in the knowledge base.', 'chatbot' ),
			)
		);
		echo '</div>';
	}

	/**
	 * What a posted form asks for: true hide, false show, null no change.
	 *
	 * @param array  $post Posted values (unslashed).
	 * @param string $form 'product' (edit screen), 'quick' or 'bulk'.
	 * @return bool|null
	 */
	public static function posted_choice( array $post, $form ) {
		switch ( $form ) {
			case 'product':
				return isset( $post[ Chat_Hidden::META ] ) && Chat_Hidden::flag( $post[ Chat_Hidden::META ] );
			case 'quick':
				if ( empty( $post[ self::QUICK ] ) ) {
					return null;
				}
				return isset( $post[ Chat_Hidden::META ] ) && Chat_Hidden::flag( $post[ Chat_Hidden::META ] );
			case 'bulk':
				$value = isset( $post[ self::BULK ] ) && is_scalar( $post[ self::BULK ] ) ? (string) $post[ self::BULK ] : '';
				if ( 'hide' === $value ) {
					return true;
				}
				return 'show' === $value ? false : null;
		}
		return null;
	}

	/**
	 * Posted values (WooCommerce verified its nonce and the user before calling the save hooks).
	 *
	 * @return array
	 */
	private static function posted() {
		$post = array();
		foreach ( array( Chat_Hidden::META, self::QUICK, self::BULK ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked its nonce before this hook.
				$post[ $key ] = sanitize_key( wp_unslash( (string) $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
			}
		}
		return $post;
	}

	/**
	 * Saves the edit screen's checkbox (WooCommerce saves the product after this hook).
	 *
	 * @param \WC_Product $product Product.
	 * @return void
	 */
	public static function save_product( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'update_meta_data' ) ) {
			return;
		}
		if ( self::posted_choice( self::posted(), 'product' ) ) {
			$product->update_meta_data( Chat_Hidden::META, 'yes' );
		} else {
			$product->delete_meta_data( Chat_Hidden::META );
		}
		Chat_Hidden::forget();
	}

	/**
	 * The checkbox in quick edit (filled in from the row's inline data by a small script).
	 *
	 * @return void
	 */
	public static function quick_field() {
		echo '<br class="clear" /><label class="alignleft qcld-chat-hidden-quick"><input type="checkbox" name="' . esc_attr( Chat_Hidden::META ) . '" value="yes" /> <span class="checkbox-title">' . esc_html__( 'Hide from the chatbot', 'chatbot' ) . '</span></label>';
		echo '<input type="hidden" name="' . esc_attr( self::QUICK ) . '" value="1" />';
	}

	/**
	 * Saves quick edit (WooCommerce has saved the product already).
	 *
	 * @param \WC_Product $product Product.
	 * @return void
	 */
	public static function save_quick( $product ) {
		$choice = self::posted_choice( self::posted(), 'quick' );
		if ( null !== $choice ) {
			Chat_Hidden::set( Chat_Hidden::id_of( $product ), $choice );
		}
	}

	/**
	 * The choice in bulk edit.
	 *
	 * @return void
	 */
	public static function bulk_field() {
		echo '<label class="alignleft qcld-chat-hidden-bulk"><span class="title">' . esc_html__( 'Chatbot', 'chatbot' ) . '</span><span class="input-text-wrap"><select name="' . esc_attr( self::BULK ) . '">';
		echo '<option value="">' . esc_html__( '— No change —', 'chatbot' ) . '</option>';
		echo '<option value="hide">' . esc_html__( 'Hide from the chatbot', 'chatbot' ) . '</option>';
		echo '<option value="show">' . esc_html__( 'Show in the chatbot', 'chatbot' ) . '</option>';
		echo '</select></span></label>';
	}

	/**
	 * Saves bulk edit (WooCommerce has saved each product already).
	 *
	 * @param \WC_Product $product Product.
	 * @return void
	 */
	public static function save_bulk( $product ) {
		$choice = self::posted_choice( self::posted(), 'bulk' );
		if ( null !== $choice ) {
			Chat_Hidden::set( Chat_Hidden::id_of( $product ), $choice );
		}
	}

	/**
	 * The flag in the product list row, for quick edit.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Product.
	 * @return void
	 */
	public static function inline_data( $column, $post_id ) {
		if ( 'name' !== $column ) {
			return;
		}
		echo '<div class="hidden" id="qcld_wpbot_chat_hidden_inline_' . esc_attr( (string) (int) $post_id ) . '">' . ( Chat_Hidden::is_hidden( (int) $post_id ) ? 'yes' : 'no' ) . '</div>';
	}

	/**
	 * Fills quick edit's checkbox from the row (product list only).
	 *
	 * @param string $hook Admin page.
	 * @return void
	 */
	public static function quick_edit_script( $hook ) {
		if ( 'edit.php' !== $hook || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type || ! wp_script_is( 'inline-edit-post', 'registered' ) ) {
			return;
		}
		$js = 'jQuery(function($){if(!window.inlineEditPost){return;}var edit=window.inlineEditPost.edit;window.inlineEditPost.edit=function(id){edit.apply(this,arguments);var pid=typeof id==="object"?parseInt(this.getId(id),10):parseInt(id,10);if(!pid){return;}$("#edit-"+pid).find(\'input[name="' . esc_js( Chat_Hidden::META ) . '"]\').prop("checked",$.trim($("#qcld_wpbot_chat_hidden_inline_"+pid).text())==="yes");};});';
		wp_add_inline_script( 'inline-edit-post', $js );
	}

	/**
	 * "Hidden from the chatbot" next to the product's name in the list.
	 *
	 * @param string[] $states States.
	 * @param \WP_Post $post   Post.
	 * @return string[]
	 */
	public static function post_state( $states, $post ) {
		if ( is_object( $post ) && isset( $post->post_type, $post->ID ) && 'product' === $post->post_type && Chat_Hidden::is_hidden( (int) $post->ID ) ) {
			$states                     = (array) $states;
			$states['qcld_chat_hidden'] = __( 'Hidden from the chatbot', 'chatbot' );
		}
		return $states;
	}
}
