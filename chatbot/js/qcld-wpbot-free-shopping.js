/**
 * Chat shopping in WPBot Free (WoowBot plan D3): browsing the store from the chat window.
 *
 * The chatbot module answers the store actions (wpbot-chatbot src/Store: catalog lists, product
 * details, cart) and prints the product panel; this script runs the start menu's store buttons
 * (Products, Categories, Featured, On sale, Cart), category buttons and the cart summary in the
 * conversation. After "Products" the next typed message is a product search; otherwise typed words
 * go through the widget's usual steps and, with an AI, its product_search tool.
 *
 * Its click handlers run in the capture phase, before the widget's older handlers for the same
 * buttons, which belong to WPBot Pro's product tree.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.qcldFreeShopping || {};
	// After "Products": the next typed message is a product search.
	var awaiting = false;

	function obj() {
		return window.wp_chatbot_obj || {};
	}
	function msg() {
		return window.qcldWpwMsg || null;
	}
	function safe( html ) {
		return typeof window.qcldSanitizeHtml === 'function' ? window.qcldSanitizeHtml( html ) : String( html );
	}
	function text( value ) {
		return $( '<div>' ).text( value ).html();
	}
	function pick( list, fallback ) {
		if ( typeof window.wpwKits !== 'undefined' && window.wpwKits.randomMsg && list ) {
			var picked = window.wpwKits.randomMsg( list );
			if ( picked ) {
				return picked;
			}
		}
		return fallback;
	}
	function ajax( data ) {
		data.language = obj().language || '';
		if ( typeof window.wpwKits !== 'undefined' && window.wpwKits.ajax ) {
			return window.wpwKits.ajax( data );
		}
		return $.post( cfg.ajaxurl, data );
	}
	function say( html ) {
		var m = msg();
		if ( m ) {
			m.single( safe( html ) );
		}
	}
	function sayChips( intro, chips ) {
		var m = msg();
		if ( ! m ) {
			return;
		}
		if ( intro ) {
			m.double_nobg( safe( intro ), safe( chips ) );
		} else {
			m.single_nobg( safe( chips ) );
		}
	}
	function chosen( label ) {
		var m = msg();
		if ( m && label ) {
			m.shopper_choice( text( label ) );
		}
	}
	function chip( type, label ) {
		return '<span class="qcld-chatbot-wildcard qcld-store-chip" data-wildcart="' + type + '" role="button" tabindex="0">' + text( label ) + '</span>';
	}
	function storeChips() {
		var l = cfg.labels || {};
		return chip( 'catalog', l.categories || 'Categories' ) + chip( 'featured', l.featured || 'Featured' ) + chip( 'sale', l.sale || 'On sale' ) + chip( 'cart', l.cart || 'Cart' );
	}
	function failed( xhr ) {
		var r = xhr && xhr.responseJSON;
		say( text( ( r && r.message ) || ( cfg.labels && cfg.labels.error ) || '' ) );
	}

	/** A list answer (search, featured, on sale, category): products, or "nothing found" with Email the shop. */
	function showList( response, intro ) {
		if ( response && parseInt( response.product_num, 10 ) > 0 ) {
			sayChips( intro, response.html );
			return;
		}
		var l = cfg.labels || {};
		say( text( pick( obj().product_fail, l.none || '' ) ) );
		sayChips( '', ( response && response.email_shop ) || '' );
	}

	var actions = {
		product: function () {
			var l = cfg.labels || {};
			awaiting = true;
			sayChips( text( pick( obj().product_asking, l.asking || '' ) ), storeChips() );
		},
		catalog: function () {
			ajax( { action: 'qcld_wb_chatbot_category' } ).done( function ( html ) {
				var l = cfg.labels || {};
				if ( html ) {
					sayChips( text( l.pick_category || '' ), html );
				} else {
					say( text( l.no_categories || '' ) );
				}
			} ).fail( failed );
		},
		featured: function () {
			ajax( { action: 'qcld_wb_chatbot_featured_products' } ).done( function ( r ) {
				showList( r, text( pick( obj().featured_products, '' ) ) );
			} ).fail( failed );
		},
		sale: function () {
			ajax( { action: 'qcld_wb_chatbot_sale_products' } ).done( function ( r ) {
				showList( r, text( pick( obj().sale_products, '' ) ) );
			} ).fail( failed );
		},
		cart: function () {
			ajax( { action: 'qcld_wb_chatbot_show_cart' } ).done( function ( r ) {
				say( '<div class="qcld-store-cart-msg">' + ( ( r && r.html ) || '' ) + '</div>' );
				count( r );
			} ).fail( failed );
		}
	};

	/** A typed product search (after "Products"). */
	function search( words ) {
		var m = msg();
		awaiting = false;
		if ( m && m.shopper ) {
			m.shopper( text( words ) );
		}
		ajax( { action: 'qcld_wb_chatbot_keyword', keyword: words } ).done( function ( r ) {
			var l = cfg.labels || {};
			showList( r, text( pick( obj().product_success, l.found || '' ) ) );
		} ).fail( failed );
	}

	function count( r ) {
		var n = parseInt( r && r.items, 10 ) || 0;
		$( '#wp-chatbot-cart-numbers' ).text( n );
		$( '.wp-chatbot-ball-cart-items' ).text( n );
	}

	/** Re-reads the cart into the summary the visitor is changing. */
	function refreshCart( from ) {
		var box = $( from ).closest( '.qcld-store-cart-msg' );
		ajax( { action: 'qcld_wb_chatbot_show_cart' } ).done( function ( r ) {
			if ( box.length ) {
				box.html( safe( ( r && r.html ) || '' ) );
			} else {
				actions.cart();
			}
			count( r );
		} );
	}

	function on( e ) {
		if ( ! cfg.enabled ) {
			return;
		}
		var target = e.target && e.target.closest ? e.target : null;
		if ( ! target ) {
			return;
		}
		var send = target.closest( '#wp-chatbot-send-message' );
		if ( send && awaiting && typed() ) {
			e.preventDefault();
			e.stopPropagation();
			search( take() );
			return;
		}
		var wildcard = target.closest( '.qcld-chatbot-wildcard[data-wildcart]' );
		if ( wildcard && 'product' !== wildcard.getAttribute( 'data-wildcart' ) ) {
			awaiting = false;
		}
		if ( wildcard && actions[ wildcard.getAttribute( 'data-wildcart' ) ] ) {
			e.preventDefault();
			e.stopPropagation();
			chosen( $( wildcard ).text() );
			actions[ wildcard.getAttribute( 'data-wildcart' ) ]();
			return;
		}
		var category = target.closest( '.qcld-chatbot-product-category' );
		if ( category ) {
			e.preventDefault();
			e.stopPropagation();
			var id = category.getAttribute( 'data-category-id' );
			chosen( $( category ).text() );
			if ( 'hasChilds' === category.getAttribute( 'data-category-type' ) ) {
				ajax( { action: 'qcld_wb_chatbot_sub_category', parent_id: id } ).done( function ( html ) {
					sayChips( '', html );
				} ).fail( failed );
				return;
			}
			ajax( { action: 'qcld_wb_chatbot_category_products', category: id } ).done( function ( r ) {
				showList( r, '' );
			} ).fail( failed );
			return;
		}
		var remove = target.closest( '.qcld-store-cart-msg .wp-chatbot-remove-cart-item' );
		if ( remove ) {
			e.preventDefault();
			e.stopPropagation();
			ajax( { action: 'qcld_wb_chatbot_cart_item_remove', cart_item: remove.getAttribute( 'data-cart-item' ) } ).always( function () {
				refreshCart( remove );
			} );
			return;
		}
		if ( target.closest( '.qcld-store-cart-msg .qcld_continue_shopping' ) ) {
			e.preventDefault();
			e.stopPropagation();
			actions.product();
		}
	}

	function onChange( e ) {
		if ( ! cfg.enabled || ! e.target || ! e.target.closest || ! e.target.closest( '.qcld-store-cart-msg .qcld-wp-chatbot-cart-item-qnty' ) ) {
			return;
		}
		e.stopPropagation();
		var input = e.target;
		ajax( { action: 'qcld_wb_chatbot_update_cart_item_number', cart_item_key: input.getAttribute( 'data-cart-item' ), qnty: input.value } ).always( function () {
			refreshCart( input );
		} );
	}

	function typed() {
		return $.trim( $( '#wp-chatbot-editor' ).val() || '' );
	}
	function take() {
		var words = typed();
		$( '#wp-chatbot-editor' ).val( '' );
		return words;
	}

	function onKey( e ) {
		if ( cfg.enabled && awaiting && 'Enter' === e.key && e.target && 'wp-chatbot-editor' === e.target.id && typed() ) {
			e.preventDefault();
			e.stopPropagation();
			search( take() );
			return;
		}
		if ( 'Enter' !== e.key && ' ' !== e.key ) {
			return;
		}
		if ( e.target && e.target.closest && e.target.closest( '.qcld-store-chip, .qcld-store-cart-msg .wp-chatbot-remove-cart-item, .qcld-store-cart-msg .qcld_continue_shopping' ) ) {
			e.preventDefault();
			e.target.click();
		}
	}

	document.addEventListener( 'click', on, true );
	document.addEventListener( 'change', onChange, true );
	document.addEventListener( 'keydown', onKey, true );
	// The widget sends on keypress: a search already taken on keydown leaves nothing to send.
	document.addEventListener( 'keypress', function ( e ) {
		if ( cfg.enabled && 'Enter' === e.key && e.target && 'wp-chatbot-editor' === e.target.id && ! typed() ) {
			e.stopPropagation();
		}
	}, true );
}( jQuery ) );
