/**
 * WooCommerce chat features in the chat window (every edition, wpbot-chatbot 0.89.0): suggestions
 * after an add to cart in the product panel, the back-in-stock offer and signup, the Compare button
 * on product tiles and the cards' buttons.
 *
 * Loaded with the chat window's assets (Growth_Front, qcld_wpbot_chat/window_enqueue), so the Lazy
 * Loader holds it until the first touch. Settings: window.qcldStoreGrowth.
 *
 * - Chat card buttons keep the store chat's data-qcld-store="growth:<op>" contract. WPBot Pro's
 *   store chat (window.qcldStoreChat) posts them; without it this script does.
 * - Product panel buttons (data-qcld-growth="<op>") are this script's only: the answer replaces the
 *   panel's extras.
 * - "Add to cart" / "Choose options" in the cards: WPBot Pro's store chat runs them; without it this
 *   script adds simple products (qcld_wb_chatbot_add_to_cart) and opens others in the product panel.
 * - WPBot Pro's own growth script (window.qcldStoreGrowthConfig) asks for its cards after its store
 *   chat's adds and on out-of-stock product pages; this script then leaves the product page to it.
 *
 * HTML from the server is escaped there and goes through qcldSanitizeHtml (or the panel's clean()).
 */
( function ( $ ) {
	'use strict';

	var cfg = window.qcldStoreGrowth || {};
	if ( ! $ || ! cfg.ajaxurl ) {
		return;
	}
	var L = cfg.labels || {};
	var outOfStock = parseInt( cfg.out_of_stock, 10 ) || 0;

	function proChat() {
		return window.qcldStoreChat && typeof window.qcldStoreChat.render === 'function' ? window.qcldStoreChat : null;
	}
	function safe( html ) {
		if ( typeof window.qcldSanitizeHtml === 'function' ) {
			return window.qcldSanitizeHtml( String( html ) );
		}
		return clean( html );
	}
	/**
	 * The server's markup (escaped there) without anything active: no scripts, frames, styles,
	 * event attributes or script links. For widgets whose sanitizer is not global (WPBot Free).
	 */
	function clean( html ) {
		if ( ! window.DOMParser ) {
			return text( $( '<div>' ).html( String( html ) ).text() );
		}
		var doc = new window.DOMParser().parseFromString( '<div>' + String( html ) + '</div>', 'text/html' );
		var root = doc.body.firstChild;
		$( root ).find( 'script,style,iframe,object,embed,link,meta,form,base' ).remove();
		$( root ).find( '*' ).each( function () {
			var el = this;
			Array.prototype.slice.call( el.attributes ).forEach( function ( attr ) {
				var name = attr.name.toLowerCase();
				if ( 0 === name.indexOf( 'on' ) || 'srcdoc' === name || ( ( 'href' === name || 'src' === name || 'action' === name || 'formaction' === name || 'xlink:href' === name ) && /^\s*(javascript|vbscript|data):/i.test( attr.value ) && ! /^\s*data:image\//i.test( attr.value ) ) ) {
					el.removeAttribute( attr.name );
				}
			} );
		} );
		return root.innerHTML;
	}
	function text( value ) {
		return $( '<div>' ).text( String( value || '' ) ).html();
	}
	function post( op, data ) {
		data = data || {};
		data.action = cfg.action || 'qcld_wpbot_store_growth';
		data.op = op;
		// Logged-in visitors (WPBot Pro's store chat nonce), as WPBot Pro's own scripts send it.
		var nonce = cfg.nonce || ( window.qcldStoreChatConfig && window.qcldStoreChatConfig.nonce ) || '';
		if ( nonce ) {
			data.nonce = nonce;
		}
		return $.post( cfg.ajaxurl, data );
	}
	/** A bot message in the chat. */
	function say( r ) {
		if ( ! r || ! r.html ) {
			return;
		}
		var pro = proChat();
		if ( pro ) {
			pro.render( r );
			return;
		}
		var m = window.qcldWpwMsg || window.wpwMsg;
		if ( m && typeof m.single === 'function' ) {
			m.single( safe( r.html ) );
		}
	}
	function failed( xhr ) {
		var r = xhr && xhr.responseJSON;
		if ( r && r.html ) {
			return r;
		}
		var msg = 429 === ( xhr && xhr.status ) ? L.busy : L.error;
		return { ok: false, html: '<div class="qcld-store-card qcld-store-card--note"><p>' + text( msg ) + '</p></div>' };
	}
	/** The fields of a card (inputs, checked boxes), as WPBot Pro's store chat posts them. */
	function cardData( $btn ) {
		var $card = $btn.closest( '.qcld-store-card' );
		var data = {};
		$card.find( 'input[name], select[name], textarea[name]' ).each( function () {
			var $f = $( this );
			if ( $f.is( ':checkbox,:radio' ) && ! $f.is( ':checked' ) ) {
				return;
			}
			data[ $f.attr( 'name' ) ] = $f.val();
		} );
		if ( $card.attr( 'data-store' ) ) {
			data.store = $card.attr( 'data-store' );
		}
		if ( $btn.attr( 'data-value' ) !== undefined ) {
			data.value = $btn.attr( 'data-value' );
		}
		return data;
	}
	function busy( $btn, on ) {
		$btn.closest( '.qcld-store-card, .qcld-store-compare-bar' ).find( 'button' ).prop( 'disabled', on );
		$btn.data( 'qcldBusy', on );
	}

	/* ---------- chat card buttons (without WPBot Pro's store chat) ---------- */
	$( document ).on( 'click', '[data-qcld-store^="growth:"]', function ( e ) {
		if ( proChat() ) {
			return; // WPBot Pro's store chat posts it.
		}
		e.preventDefault();
		var $btn = $( this );
		if ( $btn.data( 'qcldBusy' ) || $btn.prop( 'disabled' ) ) {
			return;
		}
		var op = String( $btn.attr( 'data-qcld-store' ) ).split( ':' )[ 1 ] || '';
		busy( $btn, true );
		post( op, cardData( $btn ) )
			.done( say )
			.fail( function ( xhr ) {
				say( failed( xhr ) );
			} )
			.always( function () {
				busy( $btn, false );
			} );
	} );

	/* ---------- product panel buttons ---------- */
	$( document ).on( 'click', '[data-qcld-growth]', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		if ( $btn.data( 'qcldBusy' ) || $btn.prop( 'disabled' ) ) {
			return;
		}
		var $box = $btn.closest( '.wpbot-pp-extras' );
		var data = cardData( $btn );
		data.panel = '1';
		busy( $btn, true );
		post( String( $btn.attr( 'data-qcld-growth' ) ), data )
			.done( function ( r ) {
				show( $box, $btn, r );
			} )
			.fail( function ( xhr ) {
				show( $box, $btn, failed( xhr ) );
			} )
			.always( function () {
				busy( $btn, false );
			} );
	} );
	function show( $box, $btn, r ) {
		if ( ! r || ! r.html ) {
			return;
		}
		var $card = $btn.closest( '.qcld-store-card' );
		if ( false === r.ok && $card.find( 'input[name=email]' ).length ) {
			// A refused signup (address, consent): the form stays, with the reason under it.
			$card.find( '.qcld-growth-msg' ).remove();
			$card.find( '.qcld-store-actions' ).before( $( '<p class="qcld-growth-msg" role="alert"></p>' ).text( r.message || $( '<div>' ).html( r.html ).text() ) );
			return;
		}
		var $new = $( '<div>' ).html( safe( r.html ) ).children();
		if ( $card.length && $box.length ) {
			$card.replaceWith( $new );
		} else {
			say( r );
		}
		$new.find( 'input[type=email]' ).first().trigger( 'focus' );
	}
	// The panel's extras when the host answered the product details itself (WPBot Pro's own handler).
	var panelId = 0;
	$( document.body ).on( 'qcld_store_panel_extras', function ( e, id ) {
		panelId = id;
		if ( ! id || ( ! cfg.related && ! cfg.stock ) ) {
			return;
		}
		post( 'panel', { value: id } ).done( function ( r ) {
			var $box = $( '.wp-chatbot-product-container .wpbot-pp-extras' ).first();
			// Only while the same product is open and nothing filled the box.
			if ( r && r.html && $box.length && ! $box.children().length && panelId === id ) {
				$box.html( safe( r.html ) ).prop( 'hidden', false );
			}
		} );
	} );
	// "Goes well with it" in the panel: the product opens in the panel.
	$( document ).on( 'click', '[data-qcld-growth-open]', function ( e ) {
		if ( window.qcldStoreProduct && window.qcldStoreProduct.open( $( this ).attr( 'data-qcld-growth-open' ) ) ) {
			e.preventDefault();
		}
	} );
	// Enter in a growth card's email field presses its button.
	$( document ).on( 'keydown', '.qcld-store-growth-stock input', function ( e ) {
		if ( proChat() || ( e.key !== 'Enter' && e.keyCode !== 13 ) ) {
			return;
		}
		e.preventDefault();
		$( this ).closest( '.qcld-store-card' ).find( '[data-qcld-store], [data-qcld-growth]' ).first().trigger( 'click' );
	} );

	/* ---------- "Add to cart" / "Choose options" in cards (without WPBot Pro's store chat) ---------- */
	$( document ).on( 'click', '.qcld-store-card .qcld-store-tile-add, .qcld-store-card .qcld-store-tile-options', function ( e ) {
		if ( proChat() ) {
			return;
		}
		e.preventDefault();
		var $btn = $( this );
		var id = parseInt( $btn.attr( 'data-id' ), 10 ) || 0;
		if ( ! id || $btn.prop( 'disabled' ) ) {
			return;
		}
		if ( $btn.hasClass( 'qcld-store-tile-options' ) || 'woocommerce' !== ( $btn.attr( 'data-store' ) || 'woocommerce' ) ) {
			if ( ! ( window.qcldStoreProduct && window.qcldStoreProduct.open( id ) ) ) {
				var url = $btn.closest( 'li, td' ).find( 'a[href]' ).attr( 'href' );
				if ( url ) {
					window.open( url, '_blank', 'noopener' );
				}
			}
			return;
		}
		$btn.prop( 'disabled', true );
		$.post( ( window.qcldStorePanel && window.qcldStorePanel.ajaxurl ) || cfg.ajaxurl, { action: 'qcld_wb_chatbot_add_to_cart', product_id: id, quantity: 1 } )
			.done( function ( r ) {
				if ( 'simple' === r ) {
					$btn.text( L.added || '' ).addClass( 'is-added' );
					cartCount();
					$( document.body ).trigger( 'wc_fragment_refresh' ).trigger( 'added_to_cart' );
				} else {
					$btn.prop( 'disabled', false );
					say( failed( null ) );
				}
			} )
			.fail( function ( xhr ) {
				$btn.prop( 'disabled', false );
				say( failed( xhr ) );
			} );
	} );
	function cartCount() {
		$.post( ( window.qcldStorePanel && window.qcldStorePanel.ajaxurl ) || cfg.ajaxurl, { action: 'qcld_wb_chatbot_show_cart' } ).done( function ( r ) {
			var n = parseInt( r && r.items, 10 ) || 0;
			$( '#wp-chatbot-cart-numbers' ).text( n );
			$( '.wp-chatbot-ball-cart-items' ).text( n ).prop( 'hidden', n < 1 );
		} );
	}

	/* ---------- Compare on product tiles ---------- */
	function scope( $el ) {
		var $s = $el.closest( '.wp-chatbot-products-area' );
		return $s.length ? $s : $el.closest( 'ul' ).parent();
	}
	function bar( $scope ) {
		var $picked = $scope.find( '.qcld-store-compare-pick[aria-pressed="true"]' );
		var $bar = $scope.children( '.qcld-store-compare-bar' );
		if ( ! $picked.length ) {
			$bar.remove();
			return;
		}
		if ( ! $bar.length ) {
			$bar = $( '<div class="qcld-store-compare-bar"><span class="qcld-store-compare-hint" aria-live="polite"></span><button type="button" class="qcld-store-btn qcld-store-compare-go"></button></div>' );
			$scope.append( $bar );
		}
		var n = $picked.length;
		$bar.find( '.qcld-store-compare-go' ).text( String( L.compare_n || 'Compare %d products' ).replace( '%d', n ) ).prop( 'disabled', n < 2 );
		$bar.find( '.qcld-store-compare-hint' ).text( n < 2 ? L.pick_more || '' : '' );
	}
	$( document ).on( 'click', '.qcld-store-compare-pick', function ( e ) {
		e.preventDefault();
		e.stopPropagation();
		var $btn = $( this );
		var $scope = scope( $btn );
		var on = 'true' !== $btn.attr( 'aria-pressed' );
		if ( on && $scope.find( '.qcld-store-compare-pick[aria-pressed="true"]' ).length >= 3 ) {
			$scope.find( '.qcld-store-compare-hint' ).text( L.max || '' );
			return;
		}
		$btn.attr( 'aria-pressed', on ? 'true' : 'false' );
		bar( $scope );
	} );
	$( document ).on( 'click', '.qcld-store-compare-go', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var $scope = $btn.closest( '.qcld-store-compare-bar' ).parent();
		var ids = $scope.find( '.qcld-store-compare-pick[aria-pressed="true"]' ).map( function () {
			return $( this ).attr( 'data-id' );
		} ).get();
		if ( ids.length < 2 || $btn.data( 'qcldBusy' ) ) {
			return;
		}
		busy( $btn, true );
		post( 'compare', { value: ids.slice( 0, 3 ).join( ',' ) } )
			.done( say )
			.fail( function ( xhr ) {
				say( failed( xhr ) );
			} )
			.always( function () {
				busy( $btn, false );
			} );
	} );

	/* ---------- suggestions after an add to cart in the product panel ---------- */
	function messages() {
		return document.getElementById( 'wp-chatbot-messages-container' );
	}
	function userMessages() {
		var box = messages();
		return box ? box.querySelectorAll( 'li.wp-chat-user-msg' ).length : 0;
	}
	// Runs fn once the widget has finished typing its last message (or after 15 seconds).
	function whenIdle( fn ) {
		var tries = 0;
		( function check() {
			var box = messages();
			var working = ! box || box.querySelector( '.wp-chatbot-comment-loader' );
			if ( working && tries++ < 50 ) {
				setTimeout( check, 300 );
				return;
			}
			setTimeout( fn, 400 );
		} )();
	}
	// In the product panel, where the shopper is. WPBot Free's widget then swaps the conversation for
	// its cart summary, which lists the suggestions itself (Growth_Front::cart_footer()), so a chat
	// message would not be seen there.
	$( document.body ).on( 'qcld_store_added', function ( e, id, store ) { // eslint-disable-line no-unused-vars
		if ( ! cfg.related ) {
			return;
		}
		post( 'related', { store: store || 'woocommerce' } ).done( function ( r ) {
			if ( ! r || ! r.html ) {
				return;
			}
			var $box = $( '.wp-chatbot-product-container.active-chatbot-product-details .wpbot-pp-extras' ).first();
			if ( $box.length ) {
				$box.html( safe( r.html ) ).prop( 'hidden', false );
			} else if ( ! $( '.wp-chatbot-cart-container:visible' ).length ) {
				// The cart summary, when the widget shows it, has the suggestions already (cart footer).
				say( r );
			}
		} );
	} );

	/* ---------- the out-of-stock product page (WPBot Free; WPBot Pro's growth script does it there) ---------- */
	function once( key ) {
		try {
			if ( window.sessionStorage.getItem( key ) ) {
				return false;
			}
			window.sessionStorage.setItem( key, '1' );
		} catch ( err ) {}
		return true;
	}
	if ( outOfStock && cfg.stock && window.MutationObserver ) {
		var asked = false;
		var observer = new window.MutationObserver( function () {
			var pro = window.qcldStoreGrowthConfig;
			if ( asked || ( pro && pro.enabled ) ) {
				if ( pro && pro.enabled ) {
					observer.disconnect();
				}
				return;
			}
			// After the visitor's first message: the greeting and the name question are never interrupted.
			if ( ! userMessages() ) {
				return;
			}
			asked = true;
			observer.disconnect();
			if ( once( 'qcldGrowthStock' + outOfStock ) ) {
				whenIdle( function () {
					post( 'stock_form', { value: outOfStock } ).done( say );
				} );
			}
		} );
		observer.observe( document.body, { childList: true, subtree: true } );
	}
}( window.jQuery ) );
