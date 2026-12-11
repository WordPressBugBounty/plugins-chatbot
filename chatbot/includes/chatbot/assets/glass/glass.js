/**
 * Glass Home: the chatbot switch saves at once.
 */
( function () {
	'use strict';
	var cfg = window.qcldGlass || {};
	var root = document.querySelector( '.qcld-glass' );
	if ( ! root ) {
		return;
	}
	var toastTimer;

	function toast( text ) {
		var el = root.querySelector( '.qg-toast' );
		if ( ! el ) {
			return;
		}
		el.textContent = text;
		el.classList.add( 'is-on' );
		clearTimeout( toastTimer );
		toastTimer = setTimeout( function () {
			el.classList.remove( 'is-on' );
		}, 2200 );
	}

	function save( values ) {
		var body = new FormData();
		body.append( 'action', cfg.action );
		body.append( 'nonce', cfg.nonce );
		body.append( 'values', JSON.stringify( values ) );
		return fetch( cfg.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} ).then( function ( json ) {
			if ( ! json || ! json.success ) {
				throw new Error( 'not saved' );
			}
			toast( cfg.i18n.saved );
			return json.data.values;
		} ).catch( function ( err ) {
			toast( cfg.i18n.failed );
			throw err;
		} );
	}

	// Home: the chatbot switch saves right away.
	root.querySelectorAll( '[data-qg-save]' ).forEach( function ( sw ) {
		sw.addEventListener( 'click', function () {
			var on = sw.getAttribute( 'aria-checked' ) !== 'true';
			var values = {};
			values[ sw.getAttribute( 'data-qg-save' ) ] = on;
			sw.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			save( values ).then( function () {
				var dot = root.querySelector( '.qg-dot' );
				var text = root.querySelector( '[data-qg-live-text]' );
				if ( dot ) {
					dot.classList.toggle( 'is-on', on );
				}
				if ( text ) {
					text.textContent = on ? cfg.i18n.on : cfg.i18n.off;
				}
			} ).catch( function () {
				sw.setAttribute( 'aria-checked', on ? 'false' : 'true' );
			} );
		} );
	} );
}() );
