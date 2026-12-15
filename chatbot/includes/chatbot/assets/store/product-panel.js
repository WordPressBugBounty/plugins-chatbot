/**
 * Product details in the chat (owner, 25 November 2026).
 *
 * A product card in the chat opens .wp-chatbot-product-container, which slides out from under the
 * chat window (the window's stylesheet places and dresses it). The shopper chooses the options and
 * the quantity, and only the Add to cart button adds: the popup then says so and offers View cart
 * and Keep shopping. The chat no longer switches to its cart view.
 *
 * Chat shopping, Free part (wpbot-chatbot src/Store): the module prints the panel
 * (templates/store/product-panel.php) and answers qcld_wb_chatbot_product_details,
 * variable_add_to_cart, qcld_wb_chatbot_add_to_cart and qcld_wb_chatbot_show_cart (Store_Ajax),
 * unless the host answers them first. Works with both hosts' widgets (globalwpw, wpwKits,
 * qcldSanitizeHtml when present); window.qcldStorePanel carries the AJAX address.
 */
( function ( $ ) {
	'use strict';

	var OPEN = 'active-chatbot-product-details';
	var state = { money: null, cartUrl: '', price: 0, priceHtml: '', name: '', unit: 0, choiceText: '' };

	function panel() {
		return $( '.wp-chatbot-product-container' ).first();
	}
	function labels() {
		var raw = panel().attr( 'data-labels' );
		try {
			return raw ? JSON.parse( raw ) : {};
		} catch ( e ) {
			return {};
		}
	}
	function t( key, fallback ) {
		var l = labels();
		return l[ key ] || fallback;
	}
	function safe( html ) {
		if ( typeof qcldSanitizeHtml === 'function' ) {
			return qcldSanitizeHtml( html );
		}
		return clean( html );
	}
	/**
	 * The store's own markup (escaped on the server) without anything active: no scripts, frames,
	 * event attributes or javascript: links. For widgets without qcldSanitizeHtml (WPBot Free).
	 */
	function clean( html ) {
		if ( ! window.DOMParser ) {
			return $( '<div>' ).text( html ).html();
		}
		var doc = new window.DOMParser().parseFromString( '<div>' + String( html ) + '</div>', 'text/html' );
		var root = doc.body.firstChild;
		$( root ).find( 'script,style,iframe,object,embed,link,meta,form' ).remove();
		$( root ).find( '*' ).each( function () {
			var el = this;
			Array.prototype.slice.call( el.attributes ).forEach( function ( attr ) {
				var name = attr.name.toLowerCase();
				if ( 0 === name.indexOf( 'on' ) || ( ( 'href' === name || 'src' === name || 'xlink:href' === name ) && /^\s*(javascript|data|vbscript):/i.test( attr.value ) && ! /^\s*data:image\//i.test( attr.value ) ) ) {
					el.removeAttribute( attr.name );
				}
			} );
		} );
		return root.innerHTML;
	}
	function ajax( data ) {
		if ( typeof wpwKits !== 'undefined' && wpwKits.ajax ) {
			return wpwKits.ajax( data );
		}
		return $.post( ( window.qcldStorePanel && window.qcldStorePanel.ajaxurl ) || ( window.wpbot_ajax && window.wpbot_ajax.ajaxurl ) || window.ajaxurl, data );
	}

	/* ---------- money: WooCommerce's own format ---------- */
	function money( amount ) {
		var m = state.money;
		if ( ! m ) {
			return String( amount );
		}
		var dec = parseInt( m.decimals, 10 ) || 0;
		var parts = Number( amount ).toFixed( dec ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, m.tsep );
		var num = parts.join( m.dsep );
		return ( m.format || '%1$s%2$s' ).replace( '%1$s', m.symbol ).replace( '%2$s', num ).replace( /&nbsp;/g, ' ' );
	}

	/* ---------- open, close ---------- */
	function open() {
		// The window places the panel first (its size may have changed), then it slides out.
		document.dispatchEvent( new CustomEvent( 'qcw:product-open' ) );
		panel().addClass( OPEN );
	}
	function close() {
		var p = panel();
		if ( p.find( ':focus' ).length ) {
			// Back to the product card or the message box, never into the hidden panel.
			$( '#wp-chatbot-editor' ).trigger( 'focus' );
		}
		p.removeClass( OPEN ); // visibility: hidden once it has slid away, so screen readers skip it too
	}

	function reset() {
		var p = panel();
		p.find( '#wp-chatbot-product-title, #wp-chatbot-product-image, #wp-chatbot-product-price, #wp-chatbot-product-description, #wp-chatbot-product-variable, #wp-chatbot-product-quantity, #wp-chatbot-product-cart-button' ).empty();
		p.find( '.wpbot-pp-stock, .wpbot-pp-more, .wpbot-pp-page' ).prop( 'hidden', true );
		p.find( '#wp-chatbot-product-description' ).removeClass( 'wpbot-pp-open' );
		p.find( '.wpbot-pp-msg' ).empty();
		p.find( '.wpbot-pp-foot' ).removeClass( 'wpbot-pp-done' );
		p.find( '.wpbot-pp-extras' ).empty().prop( 'hidden', true );
	}

	function loading( on ) {
		var box = panel().find( '.wp-chatbot-product-reload' );
		if ( ! on ) {
			box.removeClass( 'wp-chatbot-product-loading' ).empty();
			return;
		}
		box.addClass( 'wp-chatbot-product-loading' ).html(
			window.qcldWeave && window.qcldWeave.enabled()
				? window.qcldWeave.html( '' )
				: '<span class="wpbot-pp-sr">' + safe( t( 'loading', 'Loading…' ) ) + '</span>'
		);
	}

	/* ---------- fill ---------- */
	function fill( r, pid ) {
		var p = panel();
		state.money = r.money || null;
		state.cartUrl = r.cart_url || '';
		state.name = $( '<div>' ).html( r.name || '' ).text();
		state.unit = parseFloat( r.display_price ) || 0;
		state.choiceText = '';
		p.find( '#wp-chatbot-product-title' ).html( safe( r.title || '' ) );
		if ( r.permalink ) {
			p.find( '.wpbot-pp-page' ).attr( 'href', r.permalink ).prop( 'hidden', false );
		}
		p.find( '#wp-chatbot-product-image' ).html( safe( r.image || '' ) );
		p.find( '#wp-chatbot-product-price' ).html( safe( r.price || '' ) );
		state.priceHtml = p.find( '#wp-chatbot-product-price' ).html();
		if ( r.stock && r.stock.text ) {
			p.find( '.wpbot-pp-stock' ).text( r.stock.text ).toggleClass( 'is-out', ! r.stock.in_stock ).prop( 'hidden', false );
		}
		p.find( '#wp-chatbot-product-description' ).html( safe( r.description || '' ) );
		p.find( '#wp-chatbot-product-variable' ).html( safe( r.variation || '' ) );
		p.find( '#wp-chatbot-product-quantity' ).html( safe( r.quantity || '' ) );
		p.find( '#wp-chatbot-product-cart-button' ).html( safe( r.buttton || '' ) );
		// Back-in-stock offer and "Goes well with it" (assets/store/growth.js runs their buttons). A
		// host's own product details answer has no extras: growth.js then asks for them.
		p.find( '.wpbot-pp-extras' ).html( safe( r.extras || '' ) ).prop( 'hidden', ! r.extras );
		if ( undefined === r.extras && pid && 'fail' !== r.status ) {
			$( document.body ).trigger( 'qcld_store_panel_extras', [ parseInt( pid, 10 ) || 0 ] );
		}
		state.addLabel = r.add_label || p.find( '.wpbot-pp-add' ).text();
		readMore();
		refresh();
		// Zoom on the main image (Magnific Popup, when the site loads it).
		var attach = function () {
			if ( $.fn.magnificPopup ) {
				$( '#wp-chatbot-product-image-large-path' ).magnificPopup( { type: 'image' } );
			}
		};
		if ( window.wpbotFeatures && window.wpbotFeatures.has( 'popup' ) ) {
			window.wpbotFeatures.run( 'popup', attach );
		} else {
			setTimeout( attach, 300 );
		}
	}

	/* "Read more" only when the description is longer than three lines. */
	function readMore() {
		var p = panel();
		var desc = p.find( '#wp-chatbot-product-description' );
		var more = p.find( '.wpbot-pp-more' );
		desc.removeClass( 'wpbot-pp-open' );
		more.text( t( 'more', 'Read more' ) ).attr( 'aria-expanded', 'false' );
		// Measured once the panel has its width.
		requestAnimationFrame( function () {
			var el = desc[ 0 ];
			more.prop( 'hidden', ! el || el.scrollHeight <= el.clientHeight + 2 );
		} );
	}

	/* ---------- options, quantity, the button ---------- */
	function variations() {
		try {
			return JSON.parse( panel().find( '#wp-chatbot-variation-data' ).attr( 'data-product-variation' ) || '[]' );
		} catch ( e ) {
			return [];
		}
	}

	/** The variation that fits the chosen options: each of its attributes is "any" or the chosen value. */
	function match( chosen ) {
		var list = variations();
		for ( var i = 0; i < list.length; i++ ) {
			var data = list[ i ].variation_data || {};
			var fits = true;
			for ( var name in chosen ) {
				if ( ! Object.prototype.hasOwnProperty.call( chosen, name ) ) {
					continue;
				}
				var stored = data[ name ] && undefined !== data[ name ][ 0 ] ? String( data[ name ][ 0 ] ).toLowerCase() : '';
				if ( '' !== stored && stored !== chosen[ name ].toLowerCase() ) {
					fits = false;
					break;
				}
			}
			if ( fits ) {
				return list[ i ];
			}
		}
		return null;
	}

	function quantity() {
		var input = panel().find( '#vPQuantity' );
		var q = parseInt( input.val(), 10 );
		return isNaN( q ) || q < 1 ? 1 : q;
	}

	/** Price, chosen labels, pills and the button follow the current choices. */
	function refresh() {
		var p = panel();
		var btn = p.find( '.wpbot-pp-add' );
		var msg = p.find( '.wpbot-pp-msg' );
		if ( p.find( '.wpbot-pp-foot' ).hasClass( 'wpbot-pp-done' ) ) {
			return;
		}
		var selects = p.find( '#wp-chatbot-product-variable select.each_attribute' );
		var chosen = {};
		var missing = [];
		var texts = [];
		selects.each( function () {
			var s = $( this );
			var field = s.closest( '.wpbot-pp-field' );
			var v = s.val() || '';
			var text = v ? s.find( 'option:selected' ).text() : '';
			field.find( '.wpbot-pp-chosen' ).text( text );
			field.find( '.wpbot-pp-pill' ).each( function () {
				var on = '' !== v && $( this ).attr( 'data-value' ) === v;
				$( this ).toggleClass( 'is-on', on ).attr( 'aria-checked', on ? 'true' : 'false' );
			} );
			field.toggleClass( 'wpbot-pp-need', '' === v );
			if ( '' === v ) {
				missing.push( $.trim( field.find( '.wpbot-pp-lbl' ).first().clone().children().remove().end().text() ) );
			} else {
				texts.push( text );
			}
			chosen[ s.attr( 'name' ) ] = v;
		} );
		state.choiceText = texts.join( ', ' );
		if ( ! btn.length ) {
			msg.empty();
			return;
		}
		var unit = state.unit;
		if ( 'variable' === btn.attr( 'data-type' ) ) {
			var v = missing.length ? null : match( chosen );
			if ( v ) {
				p.find( '#wp-chatbot-product-price' ).html( safe( v.variation_price ) );
				unit = parseFloat( v.display_price ) || 0;
			} else {
				p.find( '#wp-chatbot-product-price' ).html( state.priceHtml );
			}
			btn.attr( 'variation_id', v && false !== v.in_stock ? v.variation_id : '' );
			if ( missing.length ) {
				btn.prop( 'disabled', true ).text( state.addLabel );
				msg.html( '<span class="wpbot-pp-hint">' + safe( t( 'choose', 'Choose %s to add this to your cart.' ).replace( '%s', missing[ 0 ].toLowerCase() ) ) + '</span>' );
				return;
			}
			if ( ! v || false === v.in_stock ) {
				btn.prop( 'disabled', true ).text( state.addLabel );
				msg.html( '<span class="wpbot-pp-hint">' + safe( t( 'unavailable', 'This product is not available.' ) ) + '</span>' );
				return;
			}
		}
		btn.prop( 'disabled', false ).empty().append(
			$( '<span>' ).text( state.addLabel ),
			unit > 0 ? $( '<span class="wpbot-pp-total">' ).text( money( unit * quantity() ) ) : null
		);
		msg.empty();
	}

	function setQuantity( q ) {
		var input = panel().find( '#vPQuantity' );
		var min = parseInt( input.attr( 'min' ), 10 ) || 1;
		var max = parseInt( input.attr( 'max' ), 10 ) || 0;
		q = Math.max( min, q );
		if ( max > 0 ) {
			q = Math.min( max, q );
		}
		input.val( q );
		refresh();
	}

	/* ---------- add to cart ---------- */
	function add() {
		var p = panel();
		var btn = p.find( '.wpbot-pp-add' );
		if ( btn.prop( 'disabled' ) || btn.hasClass( 'is-busy' ) ) {
			return;
		}
		var pid = btn.attr( 'wp-chatbot-product-id' );
		var q = quantity();
		var data;
		if ( 'variable' === btn.attr( 'data-type' ) ) {
			var attributes = {};
			p.find( '#wp-chatbot-product-variable select.each_attribute' ).each( function () {
				attributes[ $( this ).attr( 'name' ) ] = $( this ).val();
			} );
			data = { action: 'variable_add_to_cart', p_id: pid, quantity: q, variations_id: btn.attr( 'variation_id' ), attributes: attributes };
		} else {
			data = { action: 'qcld_wb_chatbot_add_to_cart', product_id: pid, quantity: q };
		}
		btn.addClass( 'is-busy' ).prop( 'disabled', true ).attr( 'aria-busy', 'true' ).empty().append(
			$( '<span class="wpbot-pp-spin" aria-hidden="true">' ),
			$( '<span>' ).text( t( 'adding', 'Adding…' ) )
		);
		p.find( '.wpbot-pp-msg' ).empty();
		ajax( data )
			.done( function ( response ) {
				if ( 'simple' === response || 'variable' === response ) {
					added( q, pid );
				} else {
					failed( response && response.message ? response.message : t( 'error', '' ) );
				}
			} )
			.fail( function ( xhr ) {
				var r = xhr && xhr.responseJSON;
				failed( 429 === ( xhr && xhr.status ) ? t( 'busy', '' ) : ( r && r.message ) || t( 'error', '' ) );
			} );
	}

	function added( q, pid ) {
		var p = panel();
		var what = state.name + ( state.choiceText ? ', ' + state.choiceText : '' ) + ' × ' + q;
		var foot = p.find( '.wpbot-pp-foot' ).addClass( 'wpbot-pp-done' );
		foot.find( '.wpbot-pp-msg' ).empty().append(
			$( '<span class="wpbot-pp-ok">' ).append(
				'<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>',
				$( '<span>' ).append( $( '<b>' ).text( t( 'added', 'Added to your cart' ) ), $( '<span>' ).text( what ) )
			)
		);
		foot.find( '#wp-chatbot-product-cart-button' ).empty().append(
			$( '<button type="button" class="wpbot-pp-keep">' ).text( t( 'keep', 'Keep shopping' ) ),
			state.cartUrl ? $( '<a class="wpbot-pp-cart">' ).attr( 'href', state.cartUrl ).text( t( 'cart', 'View cart' ) ) : null
		);
		foot.find( '.wpbot-pp-cart, .wpbot-pp-keep' ).first().trigger( 'focus' );
		cartCount();
		// Themes and WooCommerce widgets listen for these.
		$( document.body ).trigger( 'wc_fragment_refresh' ).trigger( 'added_to_cart' );
		// The chat's own event (suggestions after an add to cart, assets/store/growth.js).
		$( document.body ).trigger( 'qcld_store_added', [ parseInt( pid, 10 ) || 0, 'woocommerce' ] );
	}

	function failed( text ) {
		var p = panel();
		p.find( '.wpbot-pp-add' ).removeClass( 'is-busy' ).removeAttr( 'aria-busy' );
		refresh();
		p.find( '.wpbot-pp-msg' ).html( '<span class="wpbot-pp-err">' + safe( text || '' ) + '</span>' );
	}

	/** The cart count on the chat button and in the window, without opening the chat's cart. */
	function cartCount() {
		ajax( { action: 'qcld_wb_chatbot_show_cart' } ).done( function ( r ) {
			var n = parseInt( r && r.items, 10 ) || 0;
			$( '#wp-chatbot-cart-numbers' ).text( n );
			$( '.wp-chatbot-ball-cart-items' ).text( n ).prop( 'hidden', n < 1 );
		} );
	}

	/* ---------- events ---------- */
	$( function () {
		// The settings arrive after this runs: read them at the click.
		var detailsInChat = function () {
			var obj = ( window.globalwpw && globalwpw.settings && globalwpw.settings.obj ) || window.wp_chatbot_obj || {};
			return String( obj.open_product_detail ) !== '1' && !! ( obj.woocommerce || window.qcldStorePanel ) && panel().length > 0;
		};

		$( document ).on( 'click', '.wp-chatbot-product a', function ( e ) {
			if ( ! detailsInChat() ) {
				return; // "Open Product Details in Page Instead of Bot Window": the link opens the page.
			}
			if ( ! $( '.wp-chatbot-start-container:visible' ).length ) {
				e.preventDefault();
			}
			var pid = $( this ).attr( 'wp-chatbot-pid' );
			if ( ! pid ) {
				return;
			}
			show( pid );
		} );

		/** Opens a product in the panel (also for other scripts: window.qcldStoreProduct.open). */
		function show( pid ) {
			reset();
			loading( true );
			open();
			ajax( { action: 'qcld_wb_chatbot_product_details', wp_chatbot_pid: pid } ).done( function ( r ) {
				loading( false );
				fill( r || {}, pid );
				// For shortcode pages: their "recently viewed" list.
				if ( $( '#wp-chatbot-shortcode-template-container' ).length && $( '.wp-chatbot-product-shortcode-container' ).length ) {
					ajax( { action: 'qcld_wb_chatbot_recently_viewed_products' } ).done( function ( html ) {
						$( '.wp-chatbot-product-shortcode-container' ).html( safe( html ) );
					} );
				}
			} ).fail( function () {
				loading( false );
				panel().find( '#wp-chatbot-product-title' ).text( t( 'unavailable', '' ) );
			} );
		}
		window.qcldStoreProduct = {
			open: function ( pid ) {
				if ( detailsInChat() && parseInt( pid, 10 ) > 0 ) {
					show( String( parseInt( pid, 10 ) ) );
					return true;
				}
				return false;
			}
		};

		$( document ).on( 'click', '.wpbot-pp-pill', function () {
			var pill = $( this );
			if ( 'true' === pill.attr( 'aria-disabled' ) || panel().find( '.wpbot-pp-foot' ).hasClass( 'wpbot-pp-done' ) ) {
				return;
			}
			var select = pill.closest( '.wpbot-pp-field' ).find( 'select.each_attribute' ).val( pill.attr( 'data-value' ) );
			// The panel updates first: another script's change handler that throws (older widget
			// scripts) must not leave the button disabled.
			refresh();
			try {
				select.trigger( 'change' );
			} catch ( err ) {
				refresh();
			}
		} );
		// Arrow keys move between the option buttons (a radio group).
		$( document ).on( 'keydown', '.wpbot-pp-pill', function ( e ) {
			var dir = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[ e.key ];
			if ( ! dir ) {
				return;
			}
			e.preventDefault();
			var pills = $( this ).closest( '.wpbot-pp-pills' ).find( '.wpbot-pp-pill:not([aria-disabled="true"])' );
			var next = pills.eq( ( pills.index( this ) + dir + pills.length ) % pills.length );
			next.trigger( 'focus' ).trigger( 'click' );
		} );
		$( document ).on( 'change', '#wp-chatbot-product-variable select.each_attribute', refresh );
		$( document ).on( 'click', '.wpbot-pp-step', function () {
			setQuantity( quantity() + ( parseInt( $( this ).attr( 'data-step' ), 10 ) || 0 ) );
		} );
		$( document ).on( 'input change', '#vPQuantity', function () {
			refresh();
		} );
		$( document ).on( 'click', '.wpbot-pp-add', add );
		$( document ).on( 'click', '.wpbot-pp-more', function () {
			var desc = panel().find( '#wp-chatbot-product-description' );
			var openNow = ! desc.hasClass( 'wpbot-pp-open' );
			desc.toggleClass( 'wpbot-pp-open', openNow );
			$( this ).text( openNow ? t( 'less', 'Show less' ) : t( 'more', 'Read more' ) ).attr( 'aria-expanded', openNow ? 'true' : 'false' );
		} );
		$( document ).on( 'click', '.wpbot-pp-keep, .wp-chatbot-product-close', function ( e ) {
			e.preventDefault();
			close();
		} );
		$( document ).on( 'keydown', '.wp-chatbot-product-container', function ( e ) {
			if ( 'Escape' === e.key && panel().hasClass( OPEN ) ) {
				close();
			}
		} );
	} );
}( jQuery ) );
