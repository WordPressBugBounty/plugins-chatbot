<?php
/**
 * The classic widget's product details and cart actions (chat shopping, Free part).
 *
 * - qcld_wb_chatbot_product_details: one visible product with its options (variations), quantity
 *   and "Add to cart" (the product panel, assets/store/product-panel.js).
 * - qcld_wb_chatbot_add_to_cart, variable_add_to_cart: add with the store's own validation.
 * - qcld_wb_chatbot_show_cart: the cart summary, with links to the store's own cart and checkout.
 * - qcld_wb_chatbot_update_cart_item_number, qcld_wb_chatbot_cart_item_remove: change the cart.
 *
 * The answers keep the keys the widgets read. They run at priority 20, after a host's own handler
 * for the same action (a host that still has one answers first and stops the request).
 *
 * Security (store plan, Phase 0): published, visible, non-protected products only; variation data
 * trimmed to attributes, price and stock; requests from other sites refused; store_lookup and
 * store_cart rate limits.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Product details and cart actions.
 */
final class Store_Ajax {

	/**
	 * Action => [ method, bucket ].
	 *
	 * @return array<string,string[]>
	 */
	public static function actions() {
		return array(
			'qcld_wb_chatbot_product_details'         => array( 'product_details', 'store_lookup' ),
			'qcld_wb_chatbot_add_to_cart'             => array( 'add_to_cart', 'store_cart' ),
			'variable_add_to_cart'                    => array( 'variable_add_to_cart', 'store_cart' ),
			'qcld_wb_chatbot_show_cart'               => array( 'show_cart', 'store_lookup' ),
			'qcld_wb_chatbot_update_cart_item_number' => array( 'update_quantity', 'store_cart' ),
			'qcld_wb_chatbot_cart_item_remove'        => array( 'remove_item', 'store_cart' ),
		);
	}

	/**
	 * Hooks the actions.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array_keys( self::actions() ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, 'handle' ), 20 );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, 'handle' ), 20 );
		}
	}

	/**
	 * Runs the current action.
	 *
	 * @return void
	 */
	public static function handle() {
		$action  = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public store actions on cached pages (cached-page policy below).
		$actions = self::actions();
		if ( ! isset( $actions[ $action ] ) ) {
			return;
		}
		$woo = self::woo();
		if ( null === $woo ) {
			return;
		}
		self::guard( $actions[ $action ][1] );
		wp_send_json( call_user_func( array( __CLASS__, $actions[ $action ][0] ), $woo ) );
	}

	/**
	 * The WooCommerce store, when active.
	 *
	 * @return Woo_Store|null
	 */
	public static function woo() {
		foreach ( Store_Service::available() as $store ) {
			if ( $store instanceof Woo_Store ) {
				return $store;
			}
		}
		return null;
	}

	/**
	 * Refuses other-site requests and applies the bucket's limit (sends the answer and stops).
	 *
	 * @param string $bucket Bucket.
	 * @return void
	 */
	public static function guard( $bucket ) {
		if ( ! \QuantumCloud\Chatbot\Legacy\Ajax_Shims::same_site() ) {
			wp_send_json(
				array(
					'status'  => 'fail',
					'message' => __( 'Request refused.', 'chatbot' ),
				),
				403
			);
		}
		if ( ! \QuantumCloud\Chatbot\RateLimit\Limiter::hit( $bucket ) ) {
			wp_send_json(
				array(
					'status'  => 'fail',
					'message' => __( 'Too many requests. Please try again later.', 'chatbot' ),
				),
				429
			);
		}
	}

	/**
	 * A product the chat may show, as the WooCommerce object.
	 *
	 * @param Woo_Store $woo Store.
	 * @param int       $id  Product id.
	 * @return \WC_Product|null
	 */
	public static function visible_product( Woo_Store $woo, $id ) {
		return $id && $woo->product( $id ) ? wc_get_product( absint( $id ) ) : null;
	}

	/**
	 * Product details for the product panel.
	 *
	 * @param Woo_Store $woo Store.
	 * @return array
	 */
	public static function product_details( Woo_Store $woo ) {
		$product = self::visible_product( $woo, self::post_int( 'wp_chatbot_pid' ) );
		if ( ! $product ) {
			// Drafts, private, password-protected and hidden products are never shown in the chat.
			return array(
				'status'      => 'fail',
				'title'       => '<h2 class="wp-chatbot-product-name">' . esc_html__( 'This product is not available.', 'chatbot' ) . '</h2>',
				'description' => '',
				'image'       => '',
				'price'       => '',
				'sku'         => '',
				'quantity'    => '',
				'buttton'     => '',
				'variation'   => '',
				'type'        => '',
			);
		}
		$product_id = $product->get_id();
		/**
		 * A product was opened in the chat (recently viewed lists, tracking).
		 *
		 * @param int $product_id Product id.
		 */
		do_action( 'qcld_wpbot_chat/store_product_viewed', $product_id );

		$add_label = Legacy_Renderer::text( 'qlcd_wp_chatbot_add_to_cart', __( 'Add to cart', 'chatbot' ) );
		$hide_cart = 1 === (int) get_option( 'wp_chatbot_hide_product_details_add_to_cart' );
		$buyable   = $product->is_in_stock() && $product->is_purchasable();
		$button    = '';
		$options   = '';
		$quantity  = '';
		if ( $hide_cart ) {
			// "Hide Add to Cart": visitors go to the product page instead.
			$button = self::page_button( $product->get_permalink(), $product->add_to_cart_text() );
		} elseif ( $buyable ) {
			if ( $product->is_type( 'variable' ) ) {
				$variations = self::variations( $product );
				$options    = self::options_html( $product, $variations );
				// No legacy id: WPBot Free's widget scripts post their own add to cart for
				// #wp-chatbot-variation-add-to-cart, which added the product twice.
				$button  = '<button type="button" class="wpbot-pp-add" data-type="variable" wp-chatbot-product-id="' . esc_attr( (string) $product_id ) . '" variation_id="" disabled>' . esc_html( $add_label ) . '</button>';
				$button .= '<input type="hidden" id="wp-chatbot-variation-data" data-product-variation="' . esc_attr( (string) wp_json_encode( $variations ) ) . '" />';
			} elseif ( $product->is_type( 'external' ) ) {
				$button = self::page_button( $product->get_product_url(), $product->get_button_text(), true );
			} elseif ( $product->is_type( 'simple' ) ) {
				// No legacy id: WPBot Free's widget posts its own add to cart for #wp-chatbot-add-cart-button.
				$button = '<button type="button" class="wpbot-pp-add" data-type="simple" wp-chatbot-product-id="' . esc_attr( (string) $product_id ) . '">' . esc_html( $add_label ) . '</button>';
			} else {
				// Grouped and other types are chosen on the product page.
				$button = self::page_button( $product->get_permalink(), $product->add_to_cart_text() );
			}
			if ( $product->is_type( 'simple' ) || $product->is_type( 'variable' ) ) {
				$quantity = self::quantity_html( $product );
			}
		}//end if

		$availability = $product->get_availability();
		$stock_text   = isset( $availability['availability'] ) ? wp_strip_all_tags( (string) $availability['availability'] ) : '';
		if ( '' === $stock_text ) {
			$stock_text = $product->is_in_stock() ? __( 'In stock', 'chatbot' ) : __( 'Out of stock', 'chatbot' );
		}

		return array(
			'title'         => '<h2 class="wp-chatbot-product-name"><a target="_blank" href="' . esc_url( $product->get_permalink() ) . '">' . esc_html( $product->get_name() ) . '</a></h2>',
			'name'          => esc_html( $product->get_name() ),
			'permalink'     => esc_url_raw( $product->get_permalink() ),
			'cart_url'      => esc_url_raw( wc_get_cart_url() ),
			'description'   => wp_kses_post( wpautop( (string) $product->get_description() ) ),
			'image'         => self::images_html( $product ),
			'price'         => '<p class="wp-chatbot-product-price" id="wp-chatbot-product-price">' . wp_kses_post( $product->get_price_html() ) . '</p>',
			'display_price' => (float) wc_get_price_to_display( $product ),
			'stock'         => array(
				'text'     => $stock_text,
				'in_stock' => $product->is_in_stock(),
			),
			'sku'           => '' !== (string) $product->get_sku() ? '<p class="wp-chatbot-product-sku">' . esc_html__( 'SKU', 'chatbot' ) . ': ' . esc_html( $product->get_sku() ) . '</p>' : '',
			'quantity'      => $quantity,
			'buttton'       => $button,
			'variation'     => $options,
			'type'          => $product->get_type(),
			'add_label'     => $add_label,
			/**
			 * HTML under the product in the panel (back-in-stock offer, "Goes well with it"). Escaped by
			 * its source; the panel's script sanitizes it again.
			 *
			 * @param string $html       HTML.
			 * @param int    $product_id Product id.
			 */
			'extras'        => (string) apply_filters( 'qcld_wpbot_chat/store_product_details_extras', '', $product_id ),
			'money'         => array(
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'format'   => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
				'decimals' => wc_get_price_decimals(),
				'dsep'     => wc_get_price_decimal_separator(),
				'tsep'     => wc_get_price_thousand_separator(),
			),
		);
	}

	/**
	 * A link to a page instead of "Add to cart".
	 *
	 * @param string $url      Address.
	 * @param string $label    Label.
	 * @param bool   $noopener Add rel="noopener".
	 * @return string
	 */
	private static function page_button( $url, $label, $noopener = false ) {
		return '<a href="' . esc_url( $url ) . '" target="_blank"' . ( $noopener ? ' rel="noopener"' : '' ) . ' class="qcld_external_buy_button">' . esc_html( $label ) . '</a>';
	}

	/**
	 * The large image and the gallery thumbnails.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private static function images_html( $product ) {
		$feature_id = $product->get_image_id();
		$full       = $feature_id ? wp_get_attachment_image_src( $feature_id, 'full' ) : false;
		$thumb      = $feature_id ? wp_get_attachment_image_src( $feature_id, 'woocommerce_gallery_thumbnail' ) : false;
		$full       = $full ? $full[0] : wc_placeholder_img_src( 'full' );
		$thumb      = $thumb ? $thumb[0] : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
		$html       = '<div class="wp-chatbot-product-image-large"><a href="' . esc_url( $full ) . '" id="wp-chatbot-product-image-large-path"><img id="wp-chatbot-product-image-large-src" src="' . esc_url( $full ) . '" alt="' . esc_attr( $product->get_name() ) . '" /></a></div>';
		$html      .= '<div class="wp-chatbot-product-image-thumbs"><ul><li class="wp-chatbot-product-active-image-thumbs"><a href="' . esc_url( $full ) . '" class="wp-chatbot-product-image-thumbs-path"><img class="wp-chatbot-product-image-thumbs-src" src="' . esc_url( $thumb ) . '" alt="" /></a></li>';
		foreach ( $product->get_gallery_image_ids() as $gallery_id ) {
			$image = wp_get_attachment_image_src( $gallery_id, 'full' );
			$small = wp_get_attachment_image_src( $gallery_id, 'woocommerce_gallery_thumbnail' );
			if ( $image && $small ) {
				$html .= '<li><a href="' . esc_url( $image[0] ) . '" class="wp-chatbot-product-image-thumbs-path"><img class="wp-chatbot-product-image-thumbs-src" src="' . esc_url( $small[0] ) . '" alt="" /></a></li>';
			}
		}
		return $html . '</ul></div>';
	}

	/**
	 * Visible variations: only what the chat needs to match a choice (attributes, price, stock).
	 *
	 * @param \WC_Product $product Variable product.
	 * @return array[]
	 */
	public static function variations( $product ) {
		$out = array();
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation || ! $variation->is_type( 'variation' ) || ! $variation->variation_is_visible() ) {
				continue;
			}
			$data = array();
			foreach ( $variation->get_variation_attributes() as $key => $value ) {
				$data[ $key ] = array( (string) $value );
			}
			// Both prices, always: WPBot Free's widget script reads _sale_price[0] and _regular_price[0]
			// on every option change and threw without them, which stopped the panel's own handler.
			$data['_regular_price'] = array( (string) $variation->get_regular_price() );
			$data['_sale_price']    = array( $variation->is_on_sale() ? (string) $variation->get_sale_price() : '' );
			$out[]                  = array(
				'variation_id'    => $variation->get_id(),
				'variation_data'  => $data,
				'variation_price' => wp_kses_post( $variation->get_price_html() ),
				'display_price'   => (float) wc_get_price_to_display( $variation ),
				'in_stock'        => $variation->is_in_stock() && $variation->is_purchasable(),
			);
		}//end foreach
		return $out;
	}

	/**
	 * The option fields of a variable product (buttons for up to six choices, a select otherwise).
	 *
	 * @param \WC_Product $product    Variable product.
	 * @param array[]     $variations Variations (variations()).
	 * @return string
	 */
	private static function options_html( $product, array $variations ) {
		$choose         = Legacy_Renderer::text( 'qlcd_wp_chatbot_choose_option', __( 'Choose an option', 'chatbot' ) );
		$var_attributes = $product->get_variation_attributes();
		$one_choice     = 1 === count( $var_attributes );
		$html           = '';
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute->get_visible() && ! $attribute->get_variation() ) {
				continue;
			}
			$name  = $attribute->get_name();
			$title = wc_attribute_label( $name, $product );
			if ( ! $attribute->get_variation() || ! isset( $var_attributes[ $name ] ) ) {
				$values = $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'names' ) ) : $attribute->get_options();
				$html  .= '<p class="wpbot-pp-attr"><span class="wpbot-pp-lbl">' . esc_html( $title ) . '</span> ' . esc_html( implode( ', ', array_map( 'strval', (array) $values ) ) ) . '</p>';
				continue;
			}
			$field   = wc_variation_attribute_name( $name );
			$choices = self::choices( $product, $attribute, $var_attributes[ $name ] );
			$slug    = sanitize_title( $name );
			$label   = 'wpbot-pp-lbl-' . $slug;
			$pills   = count( $choices ) <= 6;
			$html   .= '<div class="wpbot-pp-field wp-chatbot-variable-' . esc_attr( $slug ) . '" data-attribute="' . esc_attr( $field ) . '">';
			$html   .= '<label class="wpbot-pp-lbl" id="' . esc_attr( $label ) . '" for="' . esc_attr( $slug ) . '">' . esc_html( $title ) . '<em class="wpbot-pp-chosen"></em></label>';
			if ( $pills ) {
				$html .= '<div class="wpbot-pp-pills" role="radiogroup" aria-labelledby="' . esc_attr( $label ) . '">';
				foreach ( $choices as $value => $text ) {
					$html .= self::pill_html( (string) $value, (string) $text, $field, $variations, $one_choice );
				}
				$html .= '</div>';
			}
			$html .= '<select id="' . esc_attr( $slug ) . '" name="' . esc_attr( $field ) . '" data-attribute_name="' . esc_attr( $field ) . '" class="each_attribute' . ( $pills ? ' wpbot-pp-sr' : '' ) . '"' . ( $pills ? ' tabindex="-1" aria-hidden="true"' : '' ) . '>';
			$html .= '<option value="">' . esc_html( $choose ) . '</option>';
			foreach ( $choices as $value => $text ) {
				$html .= '<option value="' . esc_attr( (string) $value ) . '">' . esc_html( (string) $text ) . '</option>';
			}
			$html .= '</select></div>';
		}//end foreach
		return $html;
	}

	/**
	 * Choices of one option: value (what the variations store: a term slug for global attributes,
	 * the text for custom ones) => label.
	 *
	 * @param \WC_Product           $product   Product.
	 * @param \WC_Product_Attribute $attribute Attribute.
	 * @param string[]              $allowed   Values the variations use.
	 * @return array<string,string>
	 */
	private static function choices( $product, $attribute, array $allowed ) {
		$name    = $attribute->get_name();
		$choices = array();
		if ( $attribute->is_taxonomy() ) {
			foreach ( wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'all' ) ) as $term ) {
				if ( in_array( $term->slug, $allowed, true ) ) {
					$choices[ $term->slug ] = apply_filters( 'woocommerce_variation_option_name', $term->name, $term, $name, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
				}
			}
		} else {
			foreach ( $allowed as $option ) {
				$choices[ $option ] = apply_filters( 'woocommerce_variation_option_name', $option, null, $name, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
			}
		}
		return $choices;
	}

	/**
	 * One choice button, with "Out of stock" or its own price (when it is the only option).
	 *
	 * @param string  $value      Value.
	 * @param string  $text       Label.
	 * @param string  $field      attribute_* field.
	 * @param array[] $variations Variations.
	 * @param bool    $one_choice The product has one option.
	 * @return string
	 */
	private static function pill_html( $value, $text, $field, array $variations, $one_choice ) {
		$in_stock = false;
		$prices   = array();
		foreach ( $variations as $v ) {
			$stored = isset( $v['variation_data'][ $field ][0] ) ? $v['variation_data'][ $field ][0] : '';
			if ( '' === $stored || 0 === strcasecmp( $stored, $value ) ) {
				$prices[] = $v['display_price'];
				$in_stock = $in_stock || $v['in_stock'];
			}
		}
		$html  = '<button type="button" class="wpbot-pp-pill" role="radio" aria-checked="false" data-value="' . esc_attr( $value ) . '"' . ( $in_stock ? '' : ' aria-disabled="true"' ) . '>';
		$html .= '<span>' . esc_html( $text ) . '</span>';
		if ( ! $in_stock ) {
			$html .= '<small>' . esc_html__( 'Out of stock', 'chatbot' ) . '</small>';
		} elseif ( $one_choice && $prices && min( $prices ) === max( $prices ) ) {
			$html .= '<small>' . wp_kses_post( wc_price( min( $prices ) ) ) . '</small>';
		}
		return $html . '</button>';
	}

	/**
	 * The quantity field (minimum, maximum and step from the store).
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private static function quantity_html( $product ) {
		$label = Legacy_Renderer::text( 'qlcd_wp_chatbot_cart_quantity', __( 'Quantity', 'chatbot' ) );
		$min   = max( 1, (int) $product->get_min_purchase_quantity() );
		$max   = (int) $product->get_max_purchase_quantity();
		$step  = max( 1, (int) apply_filters( 'woocommerce_quantity_input_step', 1, $product ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
		$html  = '<div class="wpbot-pp-field"><label class="wpbot-pp-lbl" for="vPQuantity">' . esc_html( $label ) . '</label>';
		$html .= '<div class="wpbot-pp-qty"><button type="button" class="wpbot-pp-step" data-step="-1" aria-label="' . esc_attr__( 'Fewer', 'chatbot' ) . '">&minus;</button>';
		$html .= '<input type="number" id="vPQuantity" inputmode="numeric" value="' . esc_attr( (string) $min ) . '" min="' . esc_attr( (string) $min ) . '"' . ( $max > 0 ? ' max="' . esc_attr( (string) $max ) . '"' : '' ) . ' step="' . esc_attr( (string) $step ) . '" />';
		$html .= '<button type="button" class="wpbot-pp-step" data-step="1" aria-label="' . esc_attr__( 'More', 'chatbot' ) . '">+</button></div></div>';
		return $html;
	}

	/**
	 * Adds a simple product.
	 *
	 * @param Woo_Store $woo Store.
	 * @return string|array "simple", or { status, message }.
	 */
	public static function add_to_cart( Woo_Store $woo ) {
		$product = self::visible_product( $woo, self::post_int( 'product_id' ) );
		if ( ! $product || ! $product->is_type( 'simple' ) ) {
			return self::fail( __( 'This product is not available.', 'chatbot' ) );
		}
		$added = $woo->add( $product->get_id(), max( 1, self::post_int( 'quantity' ) ) );
		return $added['ok'] ? 'simple' : self::fail( $added['message'] );
	}

	/**
	 * Adds a variation of a variable product.
	 *
	 * @param Woo_Store $woo Store.
	 * @return string|array "variable", or { status, message }.
	 */
	public static function variable_add_to_cart( Woo_Store $woo ) {
		$product = self::visible_product( $woo, self::post_int( 'p_id' ) );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return self::fail( __( 'This product is not available.', 'chatbot' ) );
		}
		$option                 = self::chosen( isset( $_POST['attributes'] ) && is_array( $_POST['attributes'] ) ? wp_unslash( $_POST['attributes'] ) : array() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in chosen(); cached-page policy.
		$option['variation_id'] = self::post_int( 'variations_id' );
		$added                  = $woo->add( $product->get_id(), max( 1, self::post_int( 'quantity' ) ), $option );
		return $added['ok'] ? 'variable' : self::fail( $added['message'] );
	}

	/**
	 * The visitor's choices: { attribute_pa_size: "large" } (current widgets) or
	 * [ "attribute_pa_size#Large" ] (older pages); names of global terms become their slugs.
	 *
	 * @param array $posted Posted values.
	 * @return array<string,string>
	 */
	public static function chosen( array $posted ) {
		$chosen = array();
		foreach ( $posted as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = (string) $value;
			if ( is_string( $key ) && 0 === strpos( $key, 'attribute_' ) ) {
				$chosen[ sanitize_title( $key ) ] = sanitize_text_field( $value );
			} elseif ( false !== strpos( $value, '#' ) ) {
				list( $k, $v )                  = explode( '#', $value, 2 );
				$chosen[ sanitize_title( $k ) ] = sanitize_text_field( $v );
			}
		}
		foreach ( $chosen as $key => $value ) {
			$taxonomy = substr( $key, 10 );
			if ( '' !== $value && function_exists( 'taxonomy_exists' ) && taxonomy_exists( $taxonomy ) && ! term_exists( $value, $taxonomy ) ) {
				$term           = get_term_by( 'name', $value, $taxonomy );
				$chosen[ $key ] = $term ? $term->slug : $value;
			}
		}
		return $chosen;
	}

	/**
	 * The cart summary, with links to the store's own cart and checkout.
	 *
	 * @param Woo_Store $woo Store.
	 * @return array { html, items }
	 */
	public static function show_cart( Woo_Store $woo ) {
		$cart = $woo->contents();
		$urls = $woo->urls();
		$html = '<div class="wp-chatbot-cart-container">';
		if ( (int) $cart['count'] < 1 ) {
			$html .= '<div><p class="wpbot_p_align_center">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_no_cart_items', __( 'Your cart is empty.', 'chatbot' ) ) ) . '</p></div></div>';
			return array(
				'html'  => $html . self::continue_html(),
				'items' => 0,
			);
		}
		$html .= '<div class="wp-chatbot-cart-header"><div class="qcld-wp-chatbot-cell">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_cart_title', __( 'Title', 'chatbot' ) ) ) . '</div><div class="qcld-wp-chatbot-cell">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_cart_quantity', __( 'Quantity', 'chatbot' ) ) ) . '</div><div class="qcld-wp-chatbot-cell">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_cart_price', __( 'Price', 'chatbot' ) ) ) . '</div><div class="qcld-wp-chatbot-cell"></div></div>';
		$html .= '<div class="wp-chatbot-cart-body">';
		foreach ( $cart['lines'] as $line ) {
			$title = $line['name'] . ( ! empty( $line['option'] ) ? ' - ' . $line['option'] : '' );
			$html .= '<div class="wp-chatbot-cart-single"><div class="qcld-wp-chatbot-cell"><h3 class="wp-chatbot-title">' . esc_html( $title ) . '</h3></div>';
			$html .= '<div class="qcld-wp-chatbot-cell"><input class="qcld-wp-chatbot-cart-item-qnty" data-cart-item="' . esc_attr( $line['key'] ) . '" type="number" min="1" value="' . esc_attr( (string) $line['qty'] ) . '" aria-label="' . esc_attr__( 'Quantity', 'chatbot' ) . '"></div>';
			$html .= '<div class="qcld-wp-chatbot-cell"><span class="wp-chatbot-cart-price">' . wp_kses_post( $line['price'] ) . '</span></div>';
			$html .= '<div class="qcld-wp-chatbot-cell"><span data-cart-item="' . esc_attr( $line['key'] ) . '" class="wp-chatbot-remove-cart-item" role="button" tabindex="0" aria-label="' . esc_attr__( 'Remove', 'chatbot' ) . '">X</span></div></div>';
		}
		$html .= '</div>';
		$html .= '<div class="wp-chatbot-cart-single"><div class="qcld-wp-chatbot-cell"></div><div class="qcld-wp-chatbot-cell"><strong>' . esc_html__( 'Total', 'chatbot' ) . '</strong></div><div class="qcld-wp-chatbot-cell"><strong>' . wp_kses_post( $cart['total'] ) . '</strong></div></div>';
		$html .= '<div class="wp-chatbot-cart-footer"><div class="qcld-wp-chatbot-cart-page"><a class="wp-chatbot-cart-link" href="' . esc_url( $urls['cart'] ) . '">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_cart_link', __( 'View cart', 'chatbot' ) ) ) . '</a></div><div class="qcld-wp-chatbot-checkout"><a class="wp-chatbot-checkout-link" href="' . esc_url( $urls['checkout'] ) . '">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_checkout_link', __( 'Checkout', 'chatbot' ) ) ) . '</a></div></div>';
		/**
		 * HTML under the cart's links (WPBot Pro: coupon field and checkout in the chat). Escaped by its source.
		 *
		 * @param string $html HTML.
		 */
		$html .= (string) apply_filters( 'qcld_wpbot_store_cart_footer_html', '' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the hosts' existing hook name.
		$html .= '</div>';
		return array(
			'html'  => $html . self::continue_html(),
			'items' => (int) $cart['count'],
		);
	}

	/**
	 * "Continue shopping".
	 *
	 * @return string
	 */
	private static function continue_html() {
		return '<span class="qcld-chatbot-default qcld_continue_shopping" role="button" tabindex="0">' . esc_html( Legacy_Renderer::text( 'qlcd_wp_chatbot_continue_shopping', __( 'Continue Shopping', 'chatbot' ) ) ) . '</span>';
	}

	/**
	 * Changes a line's quantity.
	 *
	 * @param Woo_Store $woo Store.
	 * @return bool
	 */
	public static function update_quantity( Woo_Store $woo ) {
		return $woo->set_quantity( self::post_text( 'cart_item_key' ), self::post_int( 'qnty' ) );
	}

	/**
	 * Removes a line.
	 *
	 * @param Woo_Store $woo Store.
	 * @return bool
	 */
	public static function remove_item( Woo_Store $woo ) {
		return $woo->remove( self::post_text( 'cart_item' ) );
	}

	/**
	 * A failed answer.
	 *
	 * @param string $message Message.
	 * @return array
	 */
	private static function fail( $message ) {
		return array(
			'status'  => 'fail',
			'message' => (string) $message,
		);
	}

	/**
	 * A POST field as text.
	 *
	 * @param string $name Field.
	 * @return string
	 */
	private static function post_text( $name ) {
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- cached-page policy (guard()).
	}

	/**
	 * A POST field as a non-negative integer.
	 *
	 * @param string $name Field.
	 * @return int
	 */
	private static function post_int( $name ) {
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? absint( wp_unslash( $_POST[ $name ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- cached-page policy (guard()).
	}
}
