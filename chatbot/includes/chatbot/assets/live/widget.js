/**
 * Live chat in the chat window (live chat rebuild LC2, plan 4.1; in the chatbot module since 22
 * November 2026, so WPBot Free has it too). cfg.rating (WPBot Pro) adds the rating at the end;
 * cfg.push the "Notify me when we reply" button.
 *
 * - One conversation: the agent's messages appear in the bot's message list, with the agent's name.
 * - Starts from the bot's offer ("Chat with our team", escalation rules) or, in "Always available"
 *   mode, from the start menu's live chat item.
 * - "Live chat only" (cfg.liveOnly; owner, 17 December 2026): no bot. The bot's greeting and menu
 *   are hidden, a welcome line from the team shows, the name and email are asked first when the
 *   greeting asks them (cfg.askName), and the visitor's first message starts the live chat. With
 *   nobody online the window offers "Leave a message" (cfg.awayHtml).
 * - Waiting, agent joined, typing, end chat, rating, resume after reload (state in localStorage).
 * - Light polling: a static signal file with the last event id, every 2 seconds while the chat is
 *   active, every 10 seconds when quiet, paused while the tab is hidden; the REST API only when the
 *   id changes. Nothing runs until a live chat starts.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.qcldLive || {};
	if ( ! $ || ! cfg.enabled || ! cfg.rest ) {
		return;
	}
	var t = function ( key, fallback ) {
		return ( cfg.i18n && cfg.i18n[ key ] ) || fallback;
	};
	var STORE = 'qcldLiveChat';
	var ROOT = '#wp-chatbot-messages-container';
	var state = load();
	var timer = null;
	var lastActivity = 0;
	var lastTyping = 0;
	var token = '';

	function load() {
		try {
			return JSON.parse( window.localStorage.getItem( STORE ) || 'null' );
		} catch ( e ) {
			return null;
		}
	}

	function save() {
		try {
			if ( state ) {
				window.localStorage.setItem( STORE, JSON.stringify( state ) );
			} else {
				window.localStorage.removeItem( STORE );
			}
		} catch ( e ) {}
	}

	function active() {
		return state && ( 'queued' === state.status || 'open' === state.status );
	}

	function session() {
		try {
			var id = window.localStorage.getItem( 'botsessionid' ) || '';
			if ( ! id && cfg.liveOnly ) {
				// Live chat only: the bot never ran, so no chat session was made yet. Make one the same
				// way (the window and the Inbox find the chat by it).
				id = 'live-' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 10 );
				window.localStorage.setItem( 'botsessionid', id );
			}
			return id;
		} catch ( e ) {
			return '';
		}
	}

	function stored( key ) {
		try {
			return window.localStorage.getItem( key ) || '';
		} catch ( e ) {
			return '';
		}
	}

	function api( path, method, data ) {
		var headers = { 'Content-Type': 'application/json' };
		if ( state && state.key ) {
			headers[ 'X-WPBot-Live' ] = state.key;
		}
		if ( token ) {
			headers[ 'X-WPBot-Token' ] = token;
		}
		return window.fetch( cfg.rest + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: headers,
			body: data ? JSON.stringify( data ) : undefined,
		} ).then( function ( res ) {
			return res.json().then( function ( json ) {
				if ( ! res.ok ) {
					throw json;
				}
				return json;
			} );
		} );
	}

	function getToken() {
		if ( token ) {
			return Promise.resolve( token );
		}
		return window.fetch( cfg.tokenUrl, { method: 'POST', credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				token = j.token || '';
				return token;
			} );
	}

	// Messages, in the widget's own markup.
	function scroll() {
		var $root = $( ROOT );
		var el = $root.get( 0 );
		while ( el && el !== document.body ) {
			if ( el.scrollHeight > el.clientHeight && /(auto|scroll)/.test( window.getComputedStyle( el ).overflowY ) ) {
				el.scrollTop = el.scrollHeight;
				break;
			}
			el = el.parentElement;
		}
		// The widget keeps its history as the wrapper's HTML (the list included): same here, so the
		// live messages come back after a reload.
		var $wrapper = $root.closest( '.wp-chatbot-messages-wrapper' );
		if ( $wrapper.length ) {
			try {
				window.localStorage.setItem( 'wpwHitory', $wrapper.html() );
			} catch ( e ) {}
		}
	}

	function addAgent( text, name, cls ) {
		var $li = $( '<li class="wp-chatbot-msg qcld-live-msg"><div class="wp-chatbot-avatar"><img alt=""></div><div class="wp-chatbot-agent"></div><div class="chat-container"><div class="wp-chatbot-paragraph"></div></div></li>' );
		$li.find( 'img' ).attr( 'src', cfg.agentImage || '' );
		$li.find( '.wp-chatbot-agent' ).text( name || t( 'team', 'Our team' ) );
		$li.find( '.wp-chatbot-paragraph' ).text( text );
		if ( cls ) {
			$li.addClass( cls );
		}
		$( ROOT ).append( $li );
		scroll();
	}

	function addVisitor( text ) {
		var $li = $( '<li class="wp-chat-user-msg qcld-live-msg"><div class="wp-chatbot-avatar"><img alt=""></div><div class="wp-chatbot-agent"></div><div class="wp-chatbot-paragraph"></div></li>' );
		$li.find( 'img' ).attr( 'src', cfg.clientImage || '' );
		$li.find( '.wp-chatbot-agent' ).text( stored( 'shopper' ) || t( 'you', 'You' ) );
		$li.find( '.wp-chatbot-paragraph' ).text( text );
		$( ROOT ).append( $li );
		scroll();
	}

	// The offer a thumbs down brought (escalation rule "the answer didn't help"): a bot message with
	// "Chat with our team" / "No thanks", or "Leave a message" when nobody is available.
	function addOffer( html, cls ) {
		var obj = ( window.globalwpw && window.globalwpw.settings && window.globalwpw.settings.obj ) || {};
		var $li = $( '<li class="wp-chatbot-msg qcld-live-offer-msg"><div class="wp-chatbot-avatar"><img alt=""></div><div class="wp-chatbot-agent"></div><div class="chat-container"><div class="wp-chatbot-paragraph"></div></div></li>' );
		$li.find( 'img' ).attr( 'src', obj.agent_image_path || '' );
		$li.find( '.wp-chatbot-agent' ).text( ( window.wpwKits && window.wpwKits.render ? window.wpwKits.render( obj.agent ) : obj.agent ) || '' );
		$li.find( '.wp-chatbot-paragraph' ).html( 'function' === typeof window.qcldSanitizeHtml ? window.qcldSanitizeHtml( html ) : html );
		if ( cls ) {
			$li.addClass( cls );
		}
		$li.appendTo( ROOT );
		scroll();
	}

	function addNote( text, cls ) {
		$( '<li class="qcld-live-note"></li>' ).addClass( cls || '' ).text( text ).appendTo( ROOT );
		scroll();
	}

	function typing( on ) {
		var $li = $( ROOT ).find( '.qcld-live-typing' );
		if ( on && ! $li.length ) {
			addNote( ( state && state.agent ? state.agent + ' ' : '' ) + t( 'typing', 'is typing…' ), 'qcld-live-typing' );
		} else if ( ! on ) {
			$li.remove();
		}
	}

	// The bar above the message box while the chat runs.
	function bar() {
		var $bar = $( '.qcld-live-bar' );
		if ( ! active() ) {
			$bar.remove();
			return;
		}
		if ( ! $bar.length ) {
			$bar = $( '<div class="qcld-live-bar" role="status"><span class="qcld-live-bar-text"></span><button type="button" class="qcld-live-notify" hidden></button><button type="button" class="qcld-live-end"></button></div>' );
			$bar.find( '.qcld-live-end' ).text( t( 'end', 'End chat' ) );
			drawNotify( $bar );
			var $editor = $( '#wp-chatbot-editor' );
			if ( $editor.length ) {
				$editor.parent().before( $bar );
			} else {
				$( ROOT ).after( $bar );
			}
		}
		$bar.find( '.qcld-live-bar-text' ).text(
			'open' === state.status && state.agent ? t( 'chattingWith', 'Chatting with %s' ).replace( '%s', state.agent ) : t( 'waiting', 'Waiting for our team…' )
		);
	}

	// "Notify me when we reply": Web Push for visitors (LC9). The worker sits on a scope no page
	// uses, so it never takes over the site's own service worker.
	// Hidden where it can't work: no Web Push, notifications turned off for the site, or refused
	// before (Chrome's private windows refuse without asking).
	var notifyRefused = false;
	try {
		notifyRefused = '1' === window.localStorage.getItem( 'qcld_live_notify_refused' );
	} catch ( e ) {}
	function canNotify() {
		if ( notifyRefused && ! ( 'Notification' in window && 'granted' === window.Notification.permission ) ) {
			return false;
		}
		return !! ( cfg.push && cfg.push.key && window.isSecureContext !== false && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && 'denied' !== window.Notification.permission );
	}
	function drawNotify( $bar ) {
		var $b = $bar.find( '.qcld-live-notify' );
		if ( ! canNotify() ) {
			$b.prop( 'hidden', true );
			return;
		}
		$b.prop( 'hidden', false ).prop( 'disabled', !! state.notified ).text( state.notified ? t( 'notifyOn', '🔔 We will notify you' ) : t( 'notify', '🔔 Notify me when we reply' ) );
	}
	function b64key( s ) {
		var pad = '='.repeat( ( 4 - ( s.length % 4 ) ) % 4 );
		var raw = window.atob( ( s + pad ).replace( /-/g, '+' ).replace( /_/g, '/' ) );
		var out = new Uint8Array( raw.length );
		for ( var i = 0; i < raw.length; i++ ) {
			out[ i ] = raw.charCodeAt( i );
		}
		return out;
	}
	$( document ).on( 'click', '.qcld-live-notify', function () {
		var $bar = $( this ).closest( '.qcld-live-bar' );
		window.Notification.requestPermission().then( function ( perm ) {
			if ( 'granted' !== perm ) {
				throw new Error( 'denied' );
			}
			return navigator.serviceWorker.register( cfg.push.sw, { scope: cfg.push.scope } );
		} ).then( function ( reg ) {
			return reg.pushManager.getSubscription().then( function ( sub ) {
				return sub || reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: b64key( cfg.push.key ) } );
			} );
		} ).then( function ( sub ) {
			return api( '/' + state.id + '/push', 'POST', { subscription: sub.toJSON() } );
		} ).then( function () {
			state.notified = true;
			save();
			drawNotify( $bar );
		} ).catch( function () {
			// Refused, or a private window (Chrome refuses there without asking): no button again in
			// this browser, and the visitor still hears replies.
			notifyRefused = true;
			try {
				window.localStorage.setItem( 'qcld_live_notify_refused', '1' );
			} catch ( e ) {}
			addNote( t( 'notifyFailed', 'This browser window can\'t show notifications. Keep this tab open: you will hear a sound when we reply.' ) );
			$bar.find( '.qcld-live-notify' ).prop( 'hidden', true );
		} );
	} );

	// A soft chime for every reply from a person (owner, 23 November 2026: no button to switch it
	// on). Browsers allow sound after the visitor's first tap or key on the page, and the visitor has
	// tapped the chat to reach a person, so the sound is ready by the first reply.
	var audio = null;
	function unlockAudio() {
		if ( ! audio && ( window.AudioContext || window.webkitAudioContext ) ) {
			try {
				audio = new ( window.AudioContext || window.webkitAudioContext )();
			} catch ( e ) {}
		}
		if ( audio && 'suspended' === audio.state && audio.resume ) {
			audio.resume().catch( function () {} );
		}
	}
	$( document ).on( 'pointerdown keydown touchstart', unlockAudio );
	function chime() {
		if ( ! audio ) {
			return;
		}
		if ( 'suspended' === audio.state && audio.resume ) {
			audio.resume().catch( function () {} );
		}
		try {
			var o = audio.createOscillator();
			var g = audio.createGain();
			o.frequency.value = 784;
			g.gain.setValueAtTime( 0.0001, audio.currentTime );
			g.gain.exponentialRampToValueAtTime( 0.15, audio.currentTime + 0.02 );
			g.gain.exponentialRampToValueAtTime( 0.0001, audio.currentTime + 0.35 );
			o.connect( g );
			g.connect( audio.destination );
			o.start();
			o.stop( audio.currentTime + 0.4 );
		} catch ( e ) {}
	}

	// The bot conversation on screen, for the agent (stored only when the site keeps no chat
	// sessions). Live chat notes and earlier live messages are left out.
	function transcript() {
		var out = [];
		$( '.wp-chatbot-messages-wrapper li' ).not( '.qcld-live-msg, .qcld-live-note, .qcld-live-rate' ).each( function () {
			var $li = $( this );
			var user = $li.hasClass( 'wp-chat-user-msg' );
			if ( ! user && ! $li.hasClass( 'wp-chatbot-msg' ) ) {
				return;
			}
			var text = $.trim( $li.find( '.wp-chatbot-paragraph' ).first().text() || $li.text() );
			if ( text ) {
				out.push( { role: user ? 'user' : 'bot', text: text.slice( 0, 1000 ) } );
			}
		} );
		return out.slice( -40 );
	}

	// Start. With { silent: true } (an agent took the chat over: WPBot Pro's watch script) there is
	// no "Connecting…" note and errors are left to the caller. Returns a promise.
	function start( reason, opts ) {
		var silent = !! ( opts && opts.silent );
		if ( active() ) {
			return Promise.resolve( state );
		}
		// "Connecting…" only once the server says someone can answer: with nobody available the visitor
		// gets the busy note alone (owner, 9 December 2026: it said it was connecting with no one active).
		return getToken().then( function () {
			return api( '/start', 'POST', {
				session_id: session(),
				name: stored( 'shopper' ),
				email: /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( stored( 'shopperemail' ) ) ? stored( 'shopperemail' ) : '', // Not the decline marker "no".
				page_url: window.location.href,
				page_title: document.title,
				reason: reason || '',
				// The visitor's first message (Live chat only), saved with the new conversation.
				message: ( opts && opts.message ) || '',
				history: transcript(),
			} );
		} ).then( function ( res ) {
			// started, away and replied drive "Leave a message" when nobody answers in time (waitCheck).
			state = { id: res.conversation, key: res.key, signal: res.signal, last: 0, status: res.status, agent: '', started: Date.now(), away: res.away || '', replied: !! silent };
			save();
			bar();
			if ( ! silent ) {
				addNote( res.available ? t( 'connecting', 'Connecting you to our team…' ) : t( 'busy', 'Everyone is busy right now. Stay here and we will answer as soon as we can, or leave a message.' ) );
				// The server's away offer, decided when the chat starts (not the one from page load).
				if ( ! res.available && cfg.liveOnly ) {
					showAway();
				}
			}
			lastActivity = Date.now();
			fetchEvents();
			return state;
		} ).catch( function ( err ) {
			if ( silent ) {
				throw err;
			}
			addNote( ( err && err.message ) || t( 'failed', 'The live chat could not start. Please try again.' ), 'qcld-live-error' );
		} );
	}

	// "Leave a message" under the chat, once.
	function showAway() {
		var html = ( state && state.away ) || cfg.awayHtml;
		if ( html && ! $( ROOT ).find( '.qcld-live-away' ).length ) {
			addOffer( html, 'qcld-live-away' );
		}
	}

	// Nobody from the team has written for cfg.waitFor seconds: say so and offer "Leave a message"
	// (owner, 18 December 2026: "It keeps showing Connecting to our team but there is no one online").
	// The chat stays in the queue, so a late agent can still answer.
	function waitCheck() {
		if ( ! active() || state.replied || state.waitShown || ! cfg.waitFor || ! state.started ) {
			return;
		}
		if ( Date.now() - state.started < cfg.waitFor * 1000 ) {
			return;
		}
		state.waitShown = true;
		save();
		addNote( t( 'waitLong', 'Sorry for the wait. Nobody from our team is free right now: leave a message and we will reply by email, or keep waiting here.' ), 'qcld-live-wait' );
		showAway();
	}

	// Polling.
	function schedule() {
		window.clearTimeout( timer );
		waitCheck();
		if ( ! active() || document.hidden ) {
			return;
		}
		var quiet = Date.now() - lastActivity > 30000;
		timer = window.setTimeout( tick, quiet ? 10000 : 2000 );
	}

	function tick() {
		if ( ! active() ) {
			return;
		}
		if ( ! state.signal ) {
			fetchEvents();
			return;
		}
		window.fetch( state.signal + '?t=' + Date.now(), { cache: 'no-store', credentials: 'omit' } )
			.then( function ( r ) {
				return r.ok ? r.json() : { e: -1 };
			} )
			.then( function ( j ) {
				if ( -1 === j.e || j.e > state.last ) {
					fetchEvents();
				} else if ( 'open' === state.status ) {
					// Typing lives only in the API: ask now and then while an agent is on.
					if ( Date.now() - lastActivity < 30000 ) {
						fetchEvents();
					} else {
						schedule();
					}
				} else {
					schedule();
				}
			} )
			.catch( fetchEvents );
	}

	function fetchEvents() {
		if ( ! state ) {
			return;
		}
		// rest_url() has a query string on sites without pretty permalinks (?rest_route=).
		var sep = -1 === cfg.rest.indexOf( '?' ) ? '?' : '&';
		api( '/' + state.id + '/events' + sep + 'after=' + ( state.last || 0 ), 'GET' ).then( function ( res ) {
			if ( ! res || ! state ) {
				return;
			}
			$.each( res.events || [], render );
			state.status = res.status || state.status;
			if ( res.agent ) {
				state.agent = res.agent;
			}
			typing( !! res.typing );
			if ( res.typing ) {
				lastActivity = Date.now();
			}
			save();
			bar();
			if ( 'closed' === state.status ) {
				closed();
			}
			schedule();
		} ).catch( function () {
			schedule();
		} );
	}

	function render( i, ev ) {
		if ( ev.id <= ( state.last || 0 ) ) {
			return;
		}
		state.last = ev.id;
		if ( 'message' === ev.type ) {
			lastActivity = Date.now();
			if ( 'agent' === ev.role ) {
				state.replied = true;
				chime();
				typing( false );
				addAgent( ev.text, ev.name );
			} else if ( 'bot' === ev.role ) {
				// An answer from the knowledge base while the visitor waits for a person.
				addAgent( ev.text, t( 'bot', 'Bot' ) );
			} else if ( 'system' === ev.role ) {
				addNote( ev.text );
			}
			// The visitor's own messages are shown when sent.
		} else if ( 'assigned' === ev.type ) {
			state.agent = ev.name || state.agent;
			addNote( t( 'joined', '%s joined the chat.' ).replace( '%s', ev.name || t( 'team', 'Our team' ) ) );
		} else if ( 'transferred' === ev.type ) {
			addNote( t( 'transferred', 'You are being transferred to a colleague.' ) );
		} else if ( 'closed' === ev.type && ev.handback ) {
			// The agent handed the chat back to the bot (WPBot Pro): no rating.
			state.handback = true;
		}
	}

	function closed() {
		if ( state.closedShown ) {
			return;
		}
		state.closedShown = true;
		save();
		typing( false );
		bar();
		if ( state.handback ) {
			addNote( t( 'handedBack', '%s left the chat. You\'re back with our assistant.' ).replace( '%s', state.agent || t( 'team', 'Our team' ) ) );
			scroll();
			return;
		}
		addNote( t( 'ended', 'The chat has ended.' ) );
		if ( ! cfg.rating ) {
			// No rating step (WPBot Pro adds it): the chat is over.
			state = null;
			save();
			bar();
			return;
		}
		var $li = $( '<li class="wp-chatbot-msg qcld-live-rate"><div class="qcld-live-rate-q"></div><span class="qcld-chatbot-live" data-live-rate="5"></span><span class="qcld-chatbot-live" data-live-rate="1"></span></li>' );
		$li.find( '.qcld-live-rate-q' ).text( t( 'rateQ', 'How was the chat?' ) );
		$li.find( '[data-live-rate="5"]' ).text( '👍 ' + t( 'good', 'Good' ) );
		$li.find( '[data-live-rate="1"]' ).text( '👎 ' + t( 'bad', 'Not good' ) );
		$( ROOT ).append( $li );
		scroll();
	}

	// Sending while the chat runs (capture phase: before the widget sends the text to the bot).
	function send() {
		var $editor = $( '#wp-chatbot-editor' );
		var text = $.trim( $editor.val() || '' );
		if ( '' === text ) {
			return;
		}
		$editor.val( '' );
		addVisitor( text );
		lastActivity = Date.now();
		api( '/' + state.id + '/message', 'POST', { text: text } ).catch( function ( err ) {
			addNote( ( err && err.message ) || t( 'notSent', 'The message was not sent.' ), 'qcld-live-error' );
		} );
		schedule();
	}

	// Live chat only: what the visitor types before the chat runs (the name, the email, then the
	// first message, which starts the chat).
	var pre = { step: '', pending: '' };
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	function remember( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch ( e ) {}
	}

	function startWith( text ) {
		pre.step = '';
		start( 'live_only', { message: text } ).then( function () {
			if ( active() ) {
				schedule();
			}
		} );
	}

	function liveOnlyInput() {
		var $editor = $( '#wp-chatbot-editor' );
		var text = $.trim( $editor.val() || '' );
		if ( '' === text ) {
			return;
		}
		$editor.val( '' );
		addVisitor( text );
		if ( 'name' === pre.step ) {
			remember( 'shopper', text.slice( 0, 60 ) );
			if ( EMAIL.test( stored( 'shopperemail' ) ) ) {
				startWith( pre.pending );
				return;
			}
			pre.step = 'email';
			addAgent( t( 'askEmail', 'Thanks, %s. What is your email, so we can reply if you leave? Type "skip" to go on without one.' ).replace( '%s', text.slice( 0, 60 ) ) );
			return;
		}
		if ( 'email' === pre.step ) {
			if ( EMAIL.test( text ) ) {
				remember( 'shopperemail', text );
			} else if ( text.toLowerCase() !== t( 'skip', 'skip' ).toLowerCase() && 'skip' !== text.toLowerCase() ) {
				addAgent( t( 'badEmail', 'That doesn\'t look like an email address. Try again, or type "skip".' ) );
				return;
			}
			startWith( pre.pending );
			return;
		}
		if ( cfg.askName && ! stored( 'shopper' ) ) {
			pre.pending = text;
			pre.step = 'name';
			addAgent( t( 'askName', 'Before we start, what is your name?' ) );
			return;
		}
		startWith( text );
	}

	function route() {
		if ( active() ) {
			send();
		} else {
			liveOnlyInput();
		}
	}

	document.addEventListener( 'keydown', function ( e ) {
		if ( ( active() || cfg.liveOnly ) && 'Enter' === e.key && ! e.shiftKey && e.target && 'wp-chatbot-editor' === e.target.id ) {
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			route();
		}
	}, true );

	document.addEventListener( 'input', function ( e ) {
		if ( active() && e.target && 'wp-chatbot-editor' === e.target.id && Date.now() - lastTyping > 4000 ) {
			lastTyping = Date.now();
			api( '/' + state.id + '/typing', 'POST', {} ).catch( function () {} );
		}
	}, true );

	document.addEventListener( 'click', function ( e ) {
		var el = e.target && e.target.closest ? e.target.closest( '#wp-chatbot-send-message, [data-live], [data-live-rate], .qcld-live-end, ' + ROOT + ' span[data-text="livechat"], .wpbo_live_chat, #wpbot_live_chat_floating_btn, #start_wpbot_live_chat_floating_btn, .qcld-like-dislike-icon a' ) : null;
		if ( ! el ) {
			return;
		}
		if ( 'wp-chatbot-send-message' === el.id ) {
			if ( active() || cfg.liveOnly ) {
				e.preventDefault();
				e.stopPropagation();
				e.stopImmediatePropagation();
				route();
			}
			return;
		}
		if ( el.matches( '.qcld-like-dislike-icon a' ) ) {
			if ( el.querySelector( '.fa-thumbs-o-down' ) ) {
				getToken().then( function () {
					return api( '/thumbs', 'POST', { session_id: session() } );
				} ).then( function ( res ) {
					if ( res && res.offer && ! active() ) {
						addOffer( res.offer );
					}
				} ).catch( function () {} );
			}
			return;
		}
		if ( el.hasAttribute( 'data-live-rate' ) ) {
			e.preventDefault();
			var rating = parseInt( el.getAttribute( 'data-live-rate' ), 10 );
			api( '/' + state.id + '/rate', 'POST', { rating: rating } ).then( function () {
				addNote( t( 'thanks', 'Thank you for your feedback.' ) );
				state = null;
				save();
			} ).catch( function () {} );
			return;
		}
		if ( el.classList.contains( 'qcld-live-end' ) ) {
			e.preventDefault();
			api( '/' + state.id + '/end', 'POST', {} ).then( function () {
				state.status = 'closed';
				save();
				closed();
			} ).catch( function () {} );
			return;
		}
		if ( el.matches( '.wpbo_live_chat, #wpbot_live_chat_floating_btn, #start_wpbot_live_chat_floating_btn' ) ) {
			// The chat window's live chat icon and start menu button (Live Chat > Settings > Chat window)
			// start the live chat here, instead of the classic one or another service's link.
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			$( '.wp-chatbot-start-container' ).hide();
			start( 'button' );
			return;
		}
		var live = el.getAttribute( 'data-live' );
		if ( 'start' === live || el.matches( ROOT + ' span[data-text="livechat"]' ) ) {
			// The engine takes over from the old live chat panel.
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			start( el.getAttribute( 'data-reason' ) || 'menu' );
		} else if ( 'no' === live ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			addNote( t( 'noThanks', 'No problem. Ask me anything else.' ) );
		}
	}, true );

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden && active() ) {
			tick();
		}
	} );

	// Live chat only: no bot in the window. The bot's greeting and menu are hidden (widget.css) and a
	// welcome line from the team is kept at the top, also after the window redraws its list.
	function welcome() {
		var $root = $( ROOT );
		if ( ! $root.length || active() || $root.find( '.qcld-live-welcome' ).length ) {
			return;
		}
		addAgent( t( 'welcome', 'Hi! Send us a message and someone from our team will reply here.' ), '', 'qcld-live-welcome' );
		if ( ! cfg.available && cfg.awayHtml && ! $root.find( '.qcld-live-away' ).length ) {
			addOffer( cfg.awayHtml, 'qcld-live-away' );
		}
	}

	if ( cfg.liveOnly ) {
		document.documentElement.classList.add( 'qcld-live-only' );
		$( function () {
			welcome();
			var root = document.querySelector( ROOT );
			if ( root && window.MutationObserver ) {
				new window.MutationObserver( function () {
					welcome();
				} ).observe( root, { childList: true } );
			}
		} );
	}

	// Resume after a reload or on another page.
	$( function () {
		if ( active() ) {
			bar();
			lastActivity = Date.now();
			fetchEvents();
		}
	} );

	window.qcldLiveChat = { start: start, state: function () {
		return state;
	} };
}( window.jQuery ) );
