/**
 * Visitors waiting for a person, on WPBot admin pages (Person_Alerts; owner, 18 December 2026).
 *
 * Asks the site every 20 seconds while the page is visible. Waiting requests go at the top of
 * WPBot Core's Notices bell (with its count); a new one also shows a pop-up in the corner, with a
 * short sound. "Take this chat" opens the chat. Nothing runs on the front end.
 */
( function () {
	'use strict';

	var cfg = window.qcldPersonAlerts;
	if ( ! cfg || ! window.fetch || ! document.body ) {
		return;
	}
	var T = cfg.i18n || {};
	var SEEN = 'qcldPersonAlertsSeen';
	var bell = document.querySelector( '.wpb-notices__bell' );
	var panel = document.getElementById( 'wpb-notices-panel' );
	var count = document.querySelector( '.wpb-notices__count' );
	var list = document.querySelector( '.wpb-notices__list' );
	var empty = document.querySelector( '.wpb-notices__empty' );
	var base = null;
	var section = null;
	var toast = null;
	var stopped = false;

	function seen( keys ) {
		try {
			if ( keys ) {
				window.localStorage.setItem( SEEN, JSON.stringify( keys.slice( -100 ) ) );
				return keys;
			}
			return JSON.parse( window.localStorage.getItem( SEEN ) || '[]' ) || [];
		} catch ( e ) {
			return keys || [];
		}
	}

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text ) {
			n.textContent = text;
		}
		return n;
	}

	function ago( s ) {
		var m = Math.floor( ( Number( s ) || 0 ) / 60 );
		return m < 1 ? ( T.now || 'just now' ) : ( T.min || '%d min ago' ).replace( '%d', m );
	}

	// "<b>Name</b> wants to talk to a person", from the translated "%s wants to talk to a person".
	function title( item ) {
		var p = el( 'p', 'qcld-pa-title' );
		var parts = ( T.wants || '%s wants to talk to a person' ).split( '%s' );
		p.appendChild( document.createTextNode( parts[ 0 ] || '' ) );
		p.appendChild( el( 'b', '', item.name ) );
		p.appendChild( document.createTextNode( parts.slice( 1 ).join( '%s' ) ) );
		return p;
	}

	function body( item, inToast ) {
		var box = el( 'div', 'qcld-pa-body' );
		box.appendChild( title( item ) );
		if ( item.text ) {
			box.appendChild( el( 'p', 'qcld-pa-quote', '\u201c' + item.text + '\u201d' ) );
		}
		var meta = [];
		if ( item.page ) {
			meta.push( item.page );
		}
		meta.push( ago( item.ago ) );
		if ( item.emailed > 0 && ! inToast ) {
			meta.push( ( T.emailed || 'email sent to %d' ).replace( '%d', item.emailed ) );
		}
		if ( ! cfg.on ) {
			meta.push( T.off || 'Live chat is off' );
		}
		box.appendChild( el( 'p', 'qcld-pa-meta', meta.join( ' \u00b7 ' ) ) );
		var actions = el( 'div', 'qcld-pa-actions' );
		var open = el( 'a', 'qcld-pa-btn is-main', item.live || ! cfg.on ? ( T.open || 'Open the chat' ) : ( T.take || 'Take this chat' ) );
		open.href = item.url;
		actions.appendChild( open );
		box.appendChild( actions );
		return box;
	}

	function drawBell( items ) {
		if ( ! panel ) {
			return;
		}
		if ( null === base ) {
			base = count && ! count.hidden ? parseInt( count.textContent, 10 ) || 0 : 0;
		}
		if ( ! section ) {
			section = el( 'div', 'qcld-pa-bell' );
			panel.insertBefore( section, list || panel.firstChild );
		}
		section.textContent = '';
		items.forEach( function ( item, i ) {
			if ( 0 === i ) {
				section.appendChild( el( 'div', 'qcld-pa-head', T.heading || 'Waiting for a person' ) );
			}
			var row = el( 'div', 'qcld-pa-item' );
			row.appendChild( el( 'span', 'qcld-pa-avatar', item.initial || '?' ) );
			row.appendChild( body( item, false ) );
			section.appendChild( row );
		} );
		if ( items.length && list && list.children.length ) {
			section.appendChild( el( 'div', 'qcld-pa-head', T.notices || 'Notices' ) );
		}
		if ( empty ) {
			empty.style.display = items.length ? 'none' : '';
		}
		var n = base + items.length;
		if ( count ) {
			count.textContent = String( n );
			count.hidden = 0 === n;
		}
		if ( bell ) {
			bell.classList.toggle( 'qcld-pa-on', items.length > 0 );
		}
	}

	function closeToast() {
		if ( toast && toast.parentNode ) {
			toast.parentNode.removeChild( toast );
		}
		toast = null;
	}

	function beep() {
		try {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if ( ! Ctx ) {
				return;
			}
			var ctx = new Ctx();
			var o = ctx.createOscillator();
			var g = ctx.createGain();
			o.frequency.value = 880;
			g.gain.setValueAtTime( 0.08, ctx.currentTime );
			g.gain.exponentialRampToValueAtTime( 0.0001, ctx.currentTime + 0.35 );
			o.connect( g );
			g.connect( ctx.destination );
			o.start();
			o.stop( ctx.currentTime + 0.35 );
		} catch ( e ) {}
	}

	function showToast( item ) {
		closeToast();
		toast = el( 'div', 'qcld-pa-toast' );
		toast.setAttribute( 'role', 'alert' );
		toast.dataset.key = item.key;
		var x = el( 'button', 'qcld-pa-x', '\u00d7' );
		x.type = 'button';
		x.setAttribute( 'aria-label', T.close || 'Close' );
		x.addEventListener( 'click', closeToast );
		toast.appendChild( x );
		var b = body( item, true );
		var later = el( 'button', 'qcld-pa-btn', T.later || 'Later' );
		later.type = 'button';
		later.addEventListener( 'click', closeToast );
		b.querySelector( '.qcld-pa-actions' ).appendChild( later );
		toast.appendChild( b );
		document.body.appendChild( toast );
		beep();
	}

	function draw( items ) {
		drawBell( items );
		var keys = items.map( function ( i ) {
			return i.key;
		} );
		if ( toast && keys.indexOf( toast.dataset.key ) < 0 ) {
			closeToast();
		}
		var known = seen();
		var fresh = items.filter( function ( i ) {
			return known.indexOf( i.key ) < 0;
		} );
		if ( fresh.length ) {
			showToast( fresh[ 0 ] );
			seen( known.concat( fresh.map( function ( i ) {
				return i.key;
			} ) ) );
		}
	}

	function load() {
		if ( stopped || 'hidden' === document.visibilityState ) {
			return;
		}
		window.fetch( cfg.rest, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } ).then( function ( r ) {
			if ( 401 === r.status || 403 === r.status ) {
				stopped = true;
				return null;
			}
			return r.ok ? r.json() : null;
		} ).then( function ( res ) {
			if ( res && res.items ) {
				cfg.on = !! res.on;
				draw( res.items );
			}
		} ).catch( function () {} );
	}

	load();
	window.setInterval( load, Math.max( 10, Number( cfg.every ) || 20 ) * 1000 );
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			load();
		}
	} );
	window.qcldPersonAlertsRefresh = load;
}() );
