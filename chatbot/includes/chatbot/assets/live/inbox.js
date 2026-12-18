/**
 * Live chat Inbox (LC3; in the chatbot module since 22 November 2026, live chat in WPBot Free).
 *
 * cfg.features switch on what WPBot Pro adds: history, transfer, notes, ai, replies, more (email,
 * Train, block) and push (notifications with the Inbox closed). Without them: waiting and active
 * chats, take, reply, typing, close, Online/Away, a chime and notifications while the Inbox is open.
 *
 * One POST /live/agent/sync every 3 seconds (15 when the tab is hidden) returns the agent's
 * conversations and every event after the last one seen. Opening a chat loads it with the bot
 * history. Replies, private notes, take, transfer, close; typing both ways; a count in the tab
 * title for new chats.
 *
 * LC9: a chime for new chats and visitor messages (mute per browser); notifications on this device
 * through Web Push (they arrive with the Inbox closed; the site skips them while the Inbox is
 * visible); Block and Train for administrators only; a History start view; ?conversation= opens a
 * chat; on phones (and in the phone app) the list and the chat take turns on the screen.
 */
( function () {
	'use strict';

	var cfg = window.qcldInbox || {};
	var root = document.getElementById( 'qcld-inbox' );
	if ( ! root || ! cfg.rest ) {
		return;
	}
	// wp_localize_script() turns top-level numbers into strings.
	cfg.me = Number( cfg.me );
	var on = function ( feature ) {
		return !! ( cfg.features && cfg.features[ feature ] && '0' !== cfg.features[ feature ] );
	};
	var t = function ( key, fallback ) {
		return ( cfg.i18n && cfg.i18n[ key ] ) || fallback;
	};
	var state = { after: 0, convs: {}, order: [], open: 0, filter: 'all', channel: '', status: 'online', seen: {}, typing: [], timer: null, title: document.title, first: true };
	var list = root.querySelector( '.qcld-inbox-items' );
	var pane = root.querySelector( '.qcld-inbox-chat' );
	var filters = root.querySelector( '.qcld-inbox-filters' );
	var statusSel = root.querySelector( '.qcld-inbox-status select' );
	var notifyBtn = root.querySelector( '.qcld-inbox-notify' );
	var lastTyping = 0;

	/** A messaging channel's name (WhatsApp, Telegram, Messenger, Instagram). */
	function channelName( id ) {
		var names = { whatsapp: 'WhatsApp', telegram: 'Telegram', messenger: 'Messenger', instagram: 'Instagram', sms: 'SMS' };
		return names[ id ] || String( id );
	}

	/** Where a chat came from, for every row and header: "Website" for the chat window. */
	function source( c ) {
		return c.channel && 'web' !== c.channel ? channelName( c.channel ) : t( 'website', 'Website' );
	}

	/**
	 * Why the chat came to a person, in words ("From WhatsApp", "Asked for a person"). '' for a
	 * reason we have no words for: the raw value is never shown.
	 */
	function reasonText( c ) {
		if ( 'channel' === c.reason ) {
			return t( 'reasonChannel', 'From %s' ).replace( '%s', source( c ) );
		}
		var words = ( cfg.i18n && cfg.i18n.reasons ) || {};
		return c.reason && words[ c.reason ] ? words[ c.reason ] : '';
	}

	// A tab's count: the admin theme leaves it alone (data-qa-skip), so it reads in its tab's colour.
	function countEl() {
		var c = el( 'span', 'qcld-inbox-count' );
		c.setAttribute( 'data-qa-skip', '' );
		return c;
	}

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( undefined !== text && null !== text ) {
			e.textContent = text;
		}
		return e;
	}

	function api( path, method, data ) {
		return window.fetch( 0 === path.indexOf( 'http' ) ? path : cfg.rest + path, {
			method: method || 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: 'GET' === method ? undefined : JSON.stringify( data || {} ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw j;
				}
				return j;
			} );
		} );
	}

	// Filters. "Live now" (bot chats happening now; WPBot Pro's watch-console.js draws it) when
	// watching is on; History when WPBot Pro switches it on.
	var tabs = [ [ 'all', t( 'all', 'All' ) ], [ 'queued', t( 'waiting', 'Waiting' ) ], [ 'mine', t( 'mine', 'Mine' ) ] ];
	if ( cfg.watch ) {
		tabs.push( [ 'live', t( 'liveNow', 'Live now' ) ] );
	}
	if ( on( 'history' ) ) {
		tabs.push( [ 'history', t( 'history', 'History' ) ] );
	}
	function watching( watchOn ) {
		root.classList.toggle( 'is-watching', watchOn );
		window.dispatchEvent( new window.CustomEvent( 'qcld-inbox-watch', { detail: { on: watchOn } } ) );
	}
	tabs.forEach( function ( f ) {
		var b = el( 'button', 'qcld-inbox-filter', f[ 1 ] );
		b.type = 'button';
		if ( 'history' !== f[ 0 ] ) {
			b.appendChild( document.createTextNode( ' ' ) );
			b.appendChild( countEl() );
		}
		b.setAttribute( 'role', 'tab' );
		b.dataset.filter = f[ 0 ];
		b.addEventListener( 'click', function () {
			state.filter = f[ 0 ];
			// Phones: a tab shows its list (the open chat covered it).
			root.classList.remove( 'is-chat-open' );
			watching( 'live' === f[ 0 ] );
			if ( 'history' === f[ 0 ] ) {
				loadHistory( '' );
			} else {
				drawList();
			}
		} );
		filters.appendChild( b );
	} );

	// Channels: "All channels", each connected channel with its count, and a Connect link for each
	// channel that is not connected (people who manage settings only; owner, 29 November 2026).
	var channelRow = null;
	function channelOf( c ) {
		return c.channel && 'web' !== c.channel ? String( c.channel ) : 'web';
	}
	if ( Array.isArray( cfg.channels ) && cfg.channels.length > 1 ) {
		channelRow = el( 'div', 'qcld-inbox-channels' );
		channelRow.setAttribute( 'data-wpb-sw-skip', '' ); // The Inbox draws its own chips in every theme.
		channelRow.setAttribute( 'data-qa-skip', '' );
		channelRow.setAttribute( 'role', 'group' );
		channelRow.setAttribute( 'aria-label', t( 'channel', 'Channel' ) );
		var missing = [];
		var connectUrl = '';
		[ { id: '', label: t( 'allChannels', 'All channels' ), connected: true } ].concat( cfg.channels ).forEach( function ( ch ) {
			if ( ! ch.connected ) {
				if ( ch.url ) {
					missing.push( ch.label );
					connectUrl = ch.url;
				}
				return;
			}
			var b = el( 'button', 'qcld-inbox-channel', ch.label );
			b.type = 'button';
			b.dataset.channel = ch.id;
			b.appendChild( document.createTextNode( ' ' ) );
			b.appendChild( countEl() );
			b.addEventListener( 'click', function () {
				state.channel = ch.id;
				root.classList.remove( 'is-chat-open' );
				drawList();
			} );
			channelRow.appendChild( b );
		} );
		if ( missing.length ) {
			var note = el( 'p', 'qcld-inbox-connect-line', t( 'notConnected', 'Not connected: %s' ).replace( '%s', missing.join( ', ' ) ) + ' · ' );
			var link = el( 'a', '', t( 'connect', 'Connect' ) );
			link.href = connectUrl;
			note.appendChild( link );
			channelRow.appendChild( note );
		}
		list.parentNode.insertBefore( channelRow, list );
	}

	// History: closed and imported chats, with a search. The search box is made once, above the list:
	// the list is drawn again every few seconds, which took the box away while typing.
	state.history = [];
	var search = el( 'input', 'qcld-inbox-search' );
	search.type = 'search';
	search.placeholder = t( 'search', 'Search name or email' );
	search.setAttribute( 'aria-label', t( 'search', 'Search name or email' ) );
	var searchRow = el( 'div', 'qcld-inbox-search-row' );
	searchRow.hidden = true;
	searchRow.appendChild( search );
	list.parentNode.insertBefore( searchRow, list );
	var searchTimer = null;
	search.addEventListener( 'input', function () {
		window.clearTimeout( searchTimer );
		searchTimer = window.setTimeout( function () {
			state.historySearch = search.value;
			loadHistory( search.value );
		}, 350 );
	} );
	function loadHistory( search ) {
		var sep = -1 === cfg.rest.indexOf( '?' ) ? '?' : '&';
		window.fetch( cfg.rest + '/history' + sep + 'search=' + encodeURIComponent( search || '' ), { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				state.history = res.conversations || [];
				state.history.forEach( function ( c ) {
					state.convs[ c.id ] = state.convs[ c.id ] || c;
				} );
				drawList();
			} );
	}

	// Sound: a short chime made in the browser (no file); muted per browser.
	var muteBtn = root.querySelector( '.qcld-inbox-mute' );
	var audio = null;
	function muted() {
		try {
			return '1' === window.localStorage.getItem( 'qcldInboxMute' );
		} catch ( e ) {
			return false;
		}
	}
	function drawMute() {
		if ( muteBtn ) {
			muteBtn.textContent = muted() ? '🔕' : '🔔';
			muteBtn.setAttribute( 'aria-pressed', muted() ? 'true' : 'false' );
			muteBtn.title = muted() ? t( 'unmute', 'Sound off: click to turn it on' ) : t( 'mute', 'Sound on: click to mute' );
		}
	}
	if ( muteBtn ) {
		muteBtn.hidden = false;
		drawMute();
		muteBtn.addEventListener( 'click', function () {
			try {
				window.localStorage.setItem( 'qcldInboxMute', muted() ? '0' : '1' );
			} catch ( e ) {}
			drawMute();
			if ( ! muted() ) {
				chime( 'chat' );
			}
		} );
	}
	// Browsers allow sound after the first click on the page.
	document.addEventListener( 'click', function unlock() {
		if ( ! audio && ( window.AudioContext || window.webkitAudioContext ) ) {
			try {
				audio = new ( window.AudioContext || window.webkitAudioContext )();
			} catch ( e ) {}
		}
		document.removeEventListener( 'click', unlock );
	} );
	function chime( kind ) {
		if ( muted() || ! audio ) {
			return;
		}
		try {
			var notes = 'chat' === kind ? [ 880, 1320 ] : [ 660 ];
			notes.forEach( function ( freq, i ) {
				var o = audio.createOscillator();
				var g = audio.createGain();
				var at = audio.currentTime + i * 0.16;
				o.type = 'sine';
				o.frequency.value = freq;
				g.gain.setValueAtTime( 0.0001, at );
				g.gain.exponentialRampToValueAtTime( 'chat' === kind ? 0.25 : 0.12, at + 0.02 );
				g.gain.exponentialRampToValueAtTime( 0.0001, at + 0.28 );
				o.connect( g );
				g.connect( audio.destination );
				o.start( at );
				o.stop( at + 0.3 );
			} );
		} catch ( e ) {}
	}

	// Notifications on this device (Web Push): they arrive even with the Inbox closed.
	state.pushOn = false;
	var swReady = on( 'push' ) && 'serviceWorker' in navigator && cfg.sw ? navigator.serviceWorker.register( cfg.sw, { scope: cfg.swScope || './' } ).then( function () {
		return navigator.serviceWorker.ready;
	} ) : null;
	function b64key( s ) {
		var pad = '='.repeat( ( 4 - ( s.length % 4 ) ) % 4 );
		var raw = window.atob( ( s + pad ).replace( /-/g, '+' ).replace( /_/g, '/' ) );
		var out = new Uint8Array( raw.length );
		for ( var i = 0; i < raw.length; i++ ) {
			out[ i ] = raw.charCodeAt( i );
		}
		return out;
	}
	function drawNotify() {
		notifyBtn.hidden = false;
		notifyBtn.textContent = state.pushOn ? t( 'notifyOn', 'Notifications on for this device ✓' ) : t( 'notifications', 'Turn on notifications' );
		notifyBtn.setAttribute( 'aria-pressed', state.pushOn ? 'true' : 'false' );
	}
	if ( swReady && cfg.pushKey && 'PushManager' in window && 'Notification' in window && 'denied' !== window.Notification.permission ) {
		swReady.then( function ( reg ) {
			return reg.pushManager.getSubscription();
		} ).then( function ( sub ) {
			state.pushOn = !! sub && 'granted' === window.Notification.permission;
			if ( state.pushOn ) {
				// Tell the site again (a new login, or the device list was cleared).
				api( cfg.pushApi, 'POST', { subscription: sub.toJSON() } ).catch( function () {} );
			}
			drawNotify();
		} ).catch( function () {} );
		notifyBtn.addEventListener( 'click', function () {
			swReady.then( function ( reg ) {
				return reg.pushManager.getSubscription().then( function ( sub ) {
					if ( state.pushOn && sub ) {
						return sub.unsubscribe().then( function () {
							state.pushOn = false;
							return api( cfg.pushApi, 'POST', { subscription: sub.toJSON(), remove: true } );
						} );
					}
					return window.Notification.requestPermission().then( function ( perm ) {
						if ( 'granted' !== perm ) {
							throw new Error( 'denied' );
						}
						return reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: b64key( cfg.pushKey ) } );
					} ).then( function ( fresh ) {
						return api( cfg.pushApi, 'POST', { subscription: fresh.toJSON() } ).then( function () {
							state.pushOn = true;
						} );
					} );
				} );
			} ).catch( function () {
				flash( t( 'notifyFailed', 'Notifications could not be switched on. Check that this browser allows notifications for this site.' ) );
			} ).then( drawNotify );
		} );
	} else if ( 'Notification' in window && 'default' === window.Notification.permission ) {
		// No Web Push here: notifications while the Inbox is open.
		notifyBtn.hidden = false;
		notifyBtn.addEventListener( 'click', function () {
			window.Notification.requestPermission().then( function () {
				notifyBtn.hidden = true;
			} );
		} );
	}
	function notify( conv ) {
		chime( 'chat' );
		if ( state.pushOn ) {
			return; // The push brings it.
		}
		if ( 'Notification' in window && 'granted' === window.Notification.permission && document.hidden ) {
			try {
				new window.Notification( t( 'newChat', 'New live chat' ), { body: conv.visitor + ( conv.page_title ? ' · ' + conv.page_title : '' ), tag: 'qcld-live-' + conv.id } );
			} catch ( e ) {}
		}
	}

	statusSel.addEventListener( 'change', function () {
		state.status = statusSel.value;
		sync();
	} );

	function visible( c, filter, channel ) {
		filter = filter || state.filter;
		channel = undefined === channel ? state.channel : channel;
		if ( channel && channelOf( c ) !== channel ) {
			return false;
		}
		if ( 'queued' === filter ) {
			return 'queued' === c.status;
		}
		if ( 'mine' === filter ) {
			return Number( c.agent_id ) === cfg.me && 'open' === c.status;
		}
		return true;
	}

	// The visitor's initial for the row's round picture, and a steady colour for each visitor.
	function initial( name ) {
		var n = String( name || '' ).trim();
		return n ? n.charAt( 0 ).toUpperCase() : '?';
	}
	function hue( key ) {
		var h = 0;
		for ( var i = 0; i < key.length; i++ ) {
			h = ( h * 31 + key.charCodeAt( i ) ) % 360;
		}
		return h;
	}

	function ago( when ) {
		var d = new Date( String( when ).replace( ' ', 'T' ) );
		var s = Math.max( 0, Math.round( ( Date.now() - d.getTime() ) / 1000 ) );
		return isNaN( s ) ? '' : ( s < 60 ? s + 's' : ( s < 3600 ? Math.round( s / 60 ) + 'm' : Math.round( s / 3600 ) + 'h' ) );
	}

	function drawList() {
		// The selected tab is also a class: the admin theme colours controls again only when their
		// class or style changes, so with aria-selected alone "All" stayed coloured as selected after
		// another tab was chosen (owner, 23 November 2026: "the filters don't work").
		Array.prototype.forEach.call( filters.children, function ( b ) {
			var on = b.dataset.filter === state.filter;
			b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			if ( b.classList.contains( 'is-selected' ) !== on ) {
				b.classList.toggle( 'is-selected', on );
			}
			var count = 'history' === b.dataset.filter ? '' : ( 'live' === b.dataset.filter ? String( state.liveCount || 0 ) : String( state.order.filter( function ( id ) {
				return state.convs[ id ] && visible( state.convs[ id ], b.dataset.filter );
			} ).length ) );
			var badge = b.querySelector( '.qcld-inbox-count' );
			if ( badge && badge.textContent !== count ) {
				badge.textContent = count;
			}
		} );
		searchRow.hidden = 'history' !== state.filter;
		if ( channelRow ) {
			channelRow.hidden = 'live' === state.filter;
			Array.prototype.forEach.call( channelRow.querySelectorAll( 'button' ), function ( b ) {
				var on = b.dataset.channel === state.channel;
				b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				if ( b.classList.contains( 'is-selected' ) !== on ) {
					b.classList.toggle( 'is-selected', on );
				}
				var pool = 'history' === state.filter ? state.history : state.order.map( function ( id ) {
					return state.convs[ id ];
				} );
				var n = String( pool.filter( function ( c ) {
					return c && visible( c, state.filter, b.dataset.channel );
				} ).length );
				var badge = b.querySelector( '.qcld-inbox-count' );
				if ( badge && badge.textContent !== n ) {
					badge.textContent = n;
				}
			} );
		}
		if ( 'live' === state.filter ) {
			return;
		}
		list.textContent = '';
		var ids;
		if ( 'history' === state.filter ) {
			ids = state.history.filter( function ( c ) {
				return ! state.channel || channelOf( c ) === state.channel;
			} ).map( function ( c ) {
				state.convs[ c.id ] = c;
				return c.id;
			} );
		} else {
			ids = state.order.filter( function ( id ) {
				return state.convs[ id ] && visible( state.convs[ id ] );
			} );
		}
		if ( ! ids.length ) {
			list.appendChild( el( 'li', 'qcld-inbox-empty', t( 'empty', 'No chats right now.' ) ) );
		}
		ids.forEach( function ( id ) {
			var c = state.convs[ id ];
			// is-<status> says the chat's status ("open" too); is-current marks the chat on the right.
			var li = el( 'li', 'qcld-inbox-item is-' + c.status + ( id === state.open ? ' is-open is-current' : '' ) + ( state.seen[ id ] < c.last_event ? ' is-unread' : '' ) );
			var b = el( 'button', 'qcld-inbox-item-btn' );
			b.type = 'button';
			// A row (owner, 17 December 2026: "make the Live chat Inbox page better"): the visitor's
			// initial, the name and how long ago, the status with the channel, then the page.
			var av = el( 'span', 'qcld-inbox-av', initial( c.visitor ) );
			av.setAttribute( 'aria-hidden', 'true' );
			av.style.setProperty( '--qcld-av-h', String( hue( c.visitor + ' ' + c.id ) ) );
			b.appendChild( av );
			var main = el( 'span', 'qcld-inbox-item-main' );
			var top = el( 'span', 'qcld-inbox-item-top' );
			top.appendChild( el( 'span', 'qcld-inbox-item-name', c.visitor ) );
			var when = ago( 'queued' === c.status ? c.queued_at : ( c.updated || c.queued_at ) );
			if ( when ) {
				top.appendChild( el( 'span', 'qcld-inbox-item-time', when ) );
			}
			main.appendChild( top );
			var meta = el( 'span', 'qcld-inbox-item-status' );
			meta.appendChild( el( 'span', 'qcld-inbox-chip is-' + c.status, t( c.status, c.status ) ) );
			meta.appendChild( document.createTextNode( source( c ) + ( 'queued' !== c.status && c.agent_name ? ' · ' + c.agent_name : '' ) ) );
			main.appendChild( meta );
			if ( c.page_title || c.page_url ) {
				main.appendChild( el( 'span', 'qcld-inbox-item-page', c.page_title || c.page_url ) );
			}
			if ( c.imported ) {
				main.appendChild( el( 'span', 'qcld-inbox-item-page', t( 'imported', 'Imported from the classic live chat' ) ) );
			}
			( c.flags || [] ).forEach( function ( f ) {
				main.appendChild( el( 'span', 'qcld-inbox-flag is-' + f, t( f, f ) ) );
			} );
			if ( -1 !== state.typing.indexOf( id ) ) {
				main.appendChild( el( 'span', 'qcld-inbox-item-typing', t( 'typing', 'Visitor is typing…' ) ) );
			}
			b.appendChild( main );
			b.addEventListener( 'click', function () {
				openChat( id );
			} );
			li.appendChild( b );
			list.appendChild( li );
		} );
		var waiting = ids.filter( function ( id ) {
			return 'queued' === state.convs[ id ].status;
		} ).length;
		document.title = ( waiting ? '(' + waiting + ') ' : '' ) + state.title;
	}

	// One chat.
	function line( role, text, meta, extra ) {
		var row = el( 'div', 'qcld-inbox-line is-' + role + ( extra ? ' ' + extra : '' ) );
		if ( meta ) {
			row.appendChild( el( 'div', 'qcld-inbox-line-meta', meta ) );
		}
		row.appendChild( el( 'div', 'qcld-inbox-line-text', text ) );
		return row;
	}

	function openChat( id ) {
		state.open = id;
		root.classList.add( 'is-chat-open' );
		drawList();
		pane.textContent = '';
		api( '/conversation/' + id, 'GET' ).then( function ( res ) {
			if ( state.open !== id ) {
				return;
			}
			drawChat( res );
		} ).catch( function () {
			pane.textContent = t( 'failed', 'That did not work. Try again.' );
		} );
	}

	function drawChat( res ) {
		var c = res.conversation;
		state.convs[ c.id ] = c;
		pane.textContent = '';
		var head = el( 'header', 'qcld-inbox-head' );
		var back = el( 'button', 'button-link qcld-inbox-back', '← ' + t( 'back', 'All chats' ) );
		back.type = 'button';
		head.appendChild( back );
		var who = el( 'div', 'qcld-inbox-who' );
		who.appendChild( el( 'strong', '', c.visitor + ' · ' + source( c ) ) );
		if ( c.email ) {
			who.appendChild( el( 'span', '', ' · ' + c.email ) );
		}
		// What the chat knows about this lead (rule 8): email status and where it came from.
		var leadStatus = { valid: t( 'emailValid', 'Email: valid' ), risky: t( 'emailRisky', 'Email: risky' ), verified: t( 'emailVerified', 'Email: verified' ) };
		if ( c.lead_status && leadStatus[ c.lead_status ] ) {
			who.appendChild( el( 'span', 'qcld-lead-badge is-' + c.lead_status, leadStatus[ c.lead_status ] ) );
		}
		if ( c.lead_source ) {
			who.appendChild( el( 'span', 'qcld-lead-badge is-source', t( 'leadFrom', 'From' ) + ': ' + String( c.lead_source ).replace( /_/g, ' ' ) ) );
		}
		if ( 'marketing' === c.lead_consent ) {
			who.appendChild( el( 'span', 'qcld-lead-badge is-consent', t( 'subscribed', 'Subscribed' ) ) );
		}
		var meta = el( 'div', 'qcld-inbox-meta' );
		if ( c.page_url ) {
			var a = el( 'a', '', c.page_title || c.page_url );
			a.href = c.page_url;
			a.target = '_blank';
			a.rel = 'noopener';
			meta.appendChild( document.createTextNode( t( 'page', 'Page' ) + ': ' ) );
			meta.appendChild( a );
		}
		var why = reasonText( c );
		if ( why ) {
			// A separator only after the page link; channel chats have no page.
			meta.appendChild( el( 'span', 'qcld-inbox-reason', ( c.page_url ? ' · ' : '' ) + why ) );
		}
		who.appendChild( meta );
		head.appendChild( who );
		var actions = el( 'div', 'qcld-inbox-actions' );
		if ( 'queued' === c.status ) {
			actions.appendChild( button( t( 'take', 'Take this chat' ), 'button button-primary qcld-inbox-take', function () {
				act( c.id, 'claim' );
			} ) );
		}
		if ( cfg.watch && 'open' === c.status && 'takeover' === c.reason && ( Number( c.agent_id ) === cfg.me || cfg.manager ) ) {
			actions.appendChild( button( t( 'handBack', 'Hand back to bot' ), 'button qcld-inbox-handback', function () {
				api( cfg.watch.rest + '/conversation/' + c.id + '/handback', 'POST', {} ).then( function () {
					openChat( c.id );
				} ).catch( function ( err ) {
					flash( ( err && err.message ) || t( 'failed', 'That did not work. Try again.' ) );
				} );
			} ) );
		}
		if ( 'closed' !== c.status && on( 'transfer' ) ) {
			var sel = el( 'select', 'qcld-inbox-transfer' );
			sel.setAttribute( 'aria-label', t( 'transfer', 'Transfer to…' ) );
			sel.appendChild( new Option( t( 'transfer', 'Transfer to…' ), '' ) );
			( cfg.agents || [] ).forEach( function ( ag ) {
				if ( ag.id !== cfg.me ) {
					sel.appendChild( new Option( ag.name, 'a:' + ag.id ) );
				}
			} );
			( cfg.departments || [] ).forEach( function ( d ) {
				sel.appendChild( new Option( d.name, 'd:' + d.id ) );
			} );
			sel.addEventListener( 'change', function () {
				if ( ! sel.value ) {
					return;
				}
				var to = sel.value.split( ':' );
				act( c.id, 'transfer', 'a' === to[ 0 ] ? { agent: Number( to[ 1 ] ) } : { department: to[ 1 ], agent: 0 } );
			} );
			actions.appendChild( sel );
		}
		if ( 'closed' !== c.status ) {
			actions.appendChild( button( t( 'close', 'Close chat' ), 'button qcld-inbox-close', function () {
				act( c.id, 'close' );
			} ) );
		}
		var more = on( 'more' ) ? el( 'select', 'qcld-inbox-more' ) : null;
		if ( more ) {
			more.setAttribute( 'aria-label', t( 'more', 'More…' ) );
			more.appendChild( new Option( t( 'more', 'More…' ), '' ) );
			if ( c.email ) {
				more.appendChild( new Option( t( 'emailT', 'Email the transcript to the visitor' ), 'email' ) );
			}
			// Teaching the bot and blocking visitors are for administrators.
			if ( cfg.manager ) {
				more.appendChild( new Option( t( 'trainT', 'Add my last reply to Train' ), 'train' ) );
				if ( 'closed' !== c.status ) {
					more.appendChild( new Option( t( 'blockT', 'Block this visitor' ), 'block' ) );
				}
			}
			more.addEventListener( 'change', function () {
				var what = more.value;
				more.value = '';
				if ( 'block' === what && ! window.confirm( t( 'blockQ', 'Block this visitor?' ) ) ) {
					return;
				}
				var data = {};
				if ( 'train' === what ) {
					var mine = pane.querySelectorAll( '.qcld-inbox-line.is-agent .qcld-inbox-line-text' );
					data.text = mine.length ? mine[ mine.length - 1 ].textContent : '';
				}
				api( '/conversation/' + c.id + '/' + what, 'POST', data ).then( function () {
					flash( t( 'done', 'Done.' ) );
					if ( 'block' === what ) {
						openChat( c.id );
					}
				} ).catch( function ( err ) {
					flash( ( err && err.message ) || t( 'failed', 'That did not work. Try again.' ) );
				} );
			} );
			actions.appendChild( more );
		}
		head.appendChild( actions );
		pane.appendChild( head );

		var log = el( 'div', 'qcld-inbox-log' );
		log.setAttribute( 'role', 'log' );
		var bot = res.transcript.filter( function ( m ) {
			// A chat taken over from the bot: the visitor's messages after the takeover are live events.
			return 'live' !== m.source && ! ( 'takeover' === c.reason && 'user' === m.role && c.queued_at && m.created >= c.queued_at );
		} );
		if ( bot.length ) {
			log.appendChild( el( 'div', 'qcld-inbox-divider', t( 'botHistory', 'Before the handoff (bot)' ) ) );
			bot.forEach( function ( m ) {
				if ( 'menu' === m.source ) {
					// Buttons the bot showed (start menu, a button row): not something it said.
					log.appendChild( line( 'menu', m.text, t( 'buttons', 'Buttons shown' ), 'is-history' ) );
					return;
				}
				log.appendChild( line( 'user' === m.role ? 'visitor' : 'bot', m.text, 'user' === m.role ? c.visitor : t( 'bot', 'Bot' ), 'is-history' ) );
			} );
		}
		pane.appendChild( log );
		if ( c.imported ) {
			// Imported classic chats have their messages but no events.
			res.transcript.filter( function ( m ) {
				return 'live' === m.source;
			} ).forEach( function ( m ) {
				log.appendChild( line( 'agent' === m.role ? 'agent' : 'visitor', m.text, ( 'agent' === m.role ? t( 'team', 'Agent' ) : c.visitor ) + ' · ' + m.created ) );
			} );
		}
		res.events.forEach( function ( ev ) {
			addEvent( log, ev, c );
		} );
		state.seen[ c.id ] = c.last_event;

		if ( 'closed' !== c.status ) {
			var form = el( 'form', 'qcld-inbox-compose' );
			var ta = el( 'textarea', '' );
			ta.rows = 3;
			ta.placeholder = t( 'placeholder', 'Type a reply…' );
			ta.setAttribute( 'aria-label', t( 'placeholder', 'Type a reply…' ) );
			var noteLab = el( 'label', 'qcld-inbox-note-toggle' );
			var note = el( 'input' );
			note.type = 'checkbox';
			noteLab.hidden = ! on( 'notes' );
			noteLab.appendChild( note );
			noteLab.appendChild( document.createTextNode( ' ' + t( 'note', 'Private note' ) ) );
			note.addEventListener( 'change', function () {
				ta.placeholder = note.checked ? t( 'notePh', 'Write a note only agents see…' ) : t( 'placeholder', 'Type a reply…' );
				form.classList.toggle( 'is-note', note.checked );
			} );
			var send = el( 'button', 'button button-primary', t( 'send', 'Send' ) );
			send.type = 'submit';
			var ai = el( 'div', 'qcld-inbox-ai' );
			var assist = function ( task, label ) {
				ai.appendChild( button( label, 'button-link qcld-inbox-ai-' + task, function () {
					var lang = '';
					if ( 'translate' === task ) {
						lang = window.prompt( t( 'translateTo', 'Translate into which language?' ), 'English' ) || '';
						if ( ! lang ) {
							return;
						}
					}
					var status = form.querySelector( '.qcld-inbox-ai-status' );
					status.textContent = t( 'working', 'Working…' );
					api( '/conversation/' + c.id + '/assist', 'POST', { task: task, text: ta.value, lang: lang } ).then( function ( r ) {
						status.textContent = r.cost ? t( 'cost', 'AI cost' ) + ': $' + Number( r.cost ).toFixed( 4 ) : '';
						if ( 'summarize' === task ) {
							log.appendChild( line( 'note', r.text, t( 'summary', 'Summary' ) ) );
							log.scrollTop = log.scrollHeight;
						} else {
							ta.value = r.text;
							ta.focus();
						}
					} ).catch( function ( err ) {
						status.textContent = ( err && err.message ) || t( 'failed', 'That did not work. Try again.' );
					} );
				} ) );
			};
			if ( on( 'ai' ) ) {
				assist( 'suggest', t( 'suggest', 'Suggest a reply' ) );
				assist( 'summarize', t( 'summarize', 'Summarize' ) );
				assist( 'rewrite_shorter', t( 'shorter', 'Shorter' ) );
				assist( 'rewrite_friendlier', t( 'friendlier', 'Friendlier' ) );
				assist( 'translate', t( 'translate', 'Translate to…' ) );
				ai.appendChild( el( 'span', 'qcld-inbox-ai-status' ) );
				form.appendChild( ai );
			}
			form.appendChild( ta );
			var row = el( 'div', 'qcld-inbox-compose-row' );
			row.appendChild( noteLab );
			row.appendChild( send );
			form.appendChild( row );
			ta.addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key && ! e.shiftKey ) {
					e.preventDefault();
					form.requestSubmit ? form.requestSubmit() : form.dispatchEvent( new Event( 'submit' ) );
				}
			} );
			ta.addEventListener( 'input', function () {
				// Saved replies: "/shortcut" followed by a space becomes the reply's text.
				var m = /^\/([a-z0-9_-]+)\s$/.exec( ta.value );
				if ( m && on( 'replies' ) ) {
					( cfg.replies || [] ).forEach( function ( r ) {
						if ( r.shortcut === m[ 1 ] ) {
							ta.value = r.text;
						}
					} );
				}
				if ( ! note.checked && Date.now() - lastTyping > 4000 ) {
					lastTyping = Date.now();
					api( '/conversation/' + c.id + '/typing', 'POST', {} ).catch( function () {} );
				}
			} );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var text = ta.value.trim();
				if ( ! text ) {
					return;
				}
				ta.value = '';
				act( c.id, note.checked ? 'note' : 'message', { text: text }, true );
			} );
			pane.appendChild( form );
			ta.focus();
		}
		log.scrollTop = log.scrollHeight;
	}

	function flash( text ) {
		var n = el( 'div', 'qcld-inbox-flash', text );
		n.setAttribute( 'role', 'status' );
		root.appendChild( n );
		window.setTimeout( function () {
			n.remove();
		}, 3000 );
	}

	function button( text, cls, fn ) {
		var b = el( 'button', cls, text );
		b.type = 'button';
		b.addEventListener( 'click', fn );
		return b;
	}

	function addEvent( log, ev, c ) {
		if ( log.querySelector( '[data-event="' + ev.id + '"]' ) ) {
			return;
		}
		var p = ev.payload || {};
		var row = null;
		if ( 'message' === ev.type ) {
			var isAgent = 'agent' === p.role;
			var role = isAgent ? 'agent' : ( 'bot' === p.role ? 'bot' : ( 'system' === p.role ? 'system' : 'visitor' ) );
			row = line( role, p.text, isAgent ? ( p.agent_name || '' ) + ( p.channel ? ' · ' + p.channel : '' ) : ( 'bot' === role ? t( 'bot', 'Bot' ) : c.visitor ) );
		} else if ( 'note' === ev.type ) {
			row = line( 'note', p.text, t( 'note', 'Private note' ) + ' · ' + ( p.agent_name || '' ) );
		} else if ( 'assigned' === ev.type ) {
			row = el( 'div', 'qcld-inbox-divider', ( p.agent_name || '' ) + ' ' + t( 'assigned', 'took the chat' ) );
		} else if ( 'transferred' === ev.type ) {
			row = el( 'div', 'qcld-inbox-divider', t( 'transferred', 'Transferred' ) + ( p.agent_name ? ': ' + p.agent_name : ( p.department ? ': ' + p.department : '' ) ) );
		} else if ( 'closed' === ev.type ) {
			row = el( 'div', 'qcld-inbox-divider', t( 'closed', 'Closed' ) );
		} else if ( 'rating' === ev.type ) {
			row = el( 'div', 'qcld-inbox-divider', t( 'rating', 'Rating' ) + ': ' + ( p.rating >= 4 ? '👍' : '👎' ) );
		}
		if ( row ) {
			row.dataset.event = ev.id;
			log.appendChild( row );
			log.scrollTop = log.scrollHeight;
		}
	}

	function act( id, action, data, keep ) {
		return api( '/conversation/' + id + '/' + action, 'POST', data || {} ).then( function ( res ) {
			state.convs[ id ] = res.conversation;
			if ( ! keep || 'claim' === action ) {
				openChat( id );
			}
			sync();
		} ).catch( function ( err ) {
			window.alert( ( err && err.message ) || t( 'failed', 'That did not work. Try again.' ) );
		} );
	}

	// Sync.
	function sync() {
		window.clearTimeout( state.timer );
		api( '/sync', 'POST', { after: state.after, status: state.status, visible: document.hidden ? 0 : 1 } ).then( function ( res ) {
			var known = state.convs;
			state.convs = {};
			state.order = [];
			res.conversations.forEach( function ( c ) {
				if ( ! state.first && ! known[ c.id ] && 'queued' === c.status ) {
					notify( c );
				}
				state.convs[ c.id ] = c;
				state.order.push( c.id );
				if ( undefined === state.seen[ c.id ] ) {
					state.seen[ c.id ] = state.first ? c.last_event : 0;
				}
			} );
			state.typing = res.typing || [];
			var log = pane.querySelector( '.qcld-inbox-log' );
			res.events.forEach( function ( ev ) {
				state.after = Math.max( state.after, ev.id );
				// A visitor wrote in one of my chats (or in a chat nobody took).
				var conv = state.convs[ ev.conversation ];
				if ( ! state.first && 'message' === ev.type && ev.payload && 'user' === ev.payload.role && conv && ( conv.agent_id === cfg.me || 'queued' === conv.status ) ) {
					chime( 'message' );
				}
				if ( ev.conversation === state.open && log ) {
					addEvent( log, ev, state.convs[ ev.conversation ] || {} );
					state.seen[ ev.conversation ] = ev.id;
				}
			} );
			var typingRow = pane.querySelector( '.qcld-inbox-typing' );
			if ( state.open && -1 !== state.typing.indexOf( state.open ) ) {
				if ( ! typingRow && log ) {
					pane.insertBefore( el( 'div', 'qcld-inbox-typing', t( 'typing', 'Visitor is typing…' ) ), log.nextSibling );
				}
			} else if ( typingRow ) {
				typingRow.remove();
			}
			state.first = false;
			drawList();
		} ).catch( function () {} ).then( function () {
			state.timer = window.setTimeout( sync, document.hidden ? 15000 : 3000 );
		} );
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			sync();
		}
	} );

	// Phones and the phone app: back from a chat to the list.
	root.addEventListener( 'click', function ( e ) {
		if ( e.target.closest && e.target.closest( '.qcld-inbox-back' ) ) {
			root.classList.remove( 'is-chat-open' );
			state.open = 0;
			drawList();
		}
	} );

	// For WPBot Pro's watch-console.js: open a chat just taken over, and the "Live now" count.
	window.qcldInboxApi = {
		open: function ( id ) {
			state.filter = 'mine';
			watching( false );
			openChat( id );
		},
		setLiveCount: function ( n ) {
			if ( state.liveCount !== n ) {
				state.liveCount = n;
				drawList();
			}
		},
	};

	if ( 'history' === cfg.filter && on( 'history' ) ) {
		state.filter = 'history';
		loadHistory( '' );
	}
	drawList();
	sync();
	if ( Number( cfg.open ) > 0 ) {
		openChat( Number( cfg.open ) );
	}
}() );
