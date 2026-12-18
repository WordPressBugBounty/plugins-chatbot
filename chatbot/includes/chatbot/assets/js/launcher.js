/**
 * WPBot launcher: shows only the chat icon and loads the full widget
 * (styles, then scripts in order) on the first interaction, on idle when a
 * setting needs it, or at once for inline chats. Plain JavaScript, no deps.
 * Config: the JSON in <script id="qcld-wpbot-launcher-config">.
 */
( function () {
	'use strict';
	var node = document.getElementById( 'qcld-wpbot-launcher-config' );
	if ( ! node ) {
		return;
	}
	var cfg;
	try {
		cfg = JSON.parse( node.textContent );
	} catch ( e ) {
		return;
	}
	var root = document.documentElement;
	var state = 0; // 0 idle, 1 loading, 2 loaded.
	var replay = null;
	var waiting = [];

	function now() {
		return window.performance && performance.now ? performance.now() : 0;
	}

	// Themes that set <html>'s class attribute outright in the head (Salient with WPBakery:
	// root.setAttribute( "class", "js" )) wiped the classes added before them, and the waiting icon sat
	// at the end of the page (support ticket 6552). Put back qcld-wpbot-lazy until the widget has
	// loaded, the icon's wait, and the classes in cfg.keep (design, left side), and keep them.
	var waitEnd = parseInt( cfg.wait, 10 ) || 0;
	function keep() {
		var want = ( cfg.keep || [] ).slice();
		if ( state < 2 ) {
			want.push( 'qcld-wpbot-lazy' );
		}
		if ( waitEnd && now() < waitEnd ) {
			want.push( 'qcld-wpbot-icon-wait' );
		}
		want.forEach( function ( c ) {
			if ( c && ! root.classList.contains( c ) ) {
				root.classList.add( c );
			}
		} );
	}
	keep();
	if ( waitEnd > now() ) {
		setTimeout( function () {
			root.classList.remove( 'qcld-wpbot-icon-wait' );
		}, waitEnd - now() );
	}
	if ( window.MutationObserver ) {
		new MutationObserver( keep ).observe( root, { attributes: true, attributeFilter: [ 'class' ] } );
	}

	function inline( code ) {
		if ( ! code ) {
			return;
		}
		var s = document.createElement( 'script' );
		s.text = code;
		document.body.appendChild( s );
	}

	function css( item ) {
		return new Promise( function ( done ) {
			var l = document.createElement( 'link' );
			l.rel = 'stylesheet';
			l.id = item.id + '-css';
			l.href = item.src;
			l.media = item.media || 'all';
			l.onload = function () {
				done();
			};
			l.onerror = function () {
				if ( item.orig && l.href !== item.orig ) {
					l.href = item.orig; // Cached copy missing: use the original file.
					return;
				}
				done();
			};
			document.head.appendChild( l );
			if ( item.after ) {
				var st = document.createElement( 'style' );
				st.id = item.id + '-inline-css';
				st.textContent = item.after;
				document.head.appendChild( st );
			}
		} );
	}

	// Handlers for "load" / "DOMContentLoaded" added after the page loaded would never run: run them now.
	function patchLateEvents() {
		var undo = [];
		var nativeAdd = window.addEventListener;
		window.addEventListener = function ( type, fn ) {
			if ( ( 'load' === type || 'DOMContentLoaded' === type ) && 'complete' === document.readyState && 'function' === typeof fn ) {
				setTimeout( function () {
					fn.call( window, new Event( type ) );
				}, 0 );
				return;
			}
			return nativeAdd.apply( this, arguments );
		};
		undo.push( function () {
			window.addEventListener = nativeAdd;
		} );
		var patchedJq = null;
		function patchJq() {
			var $ = window.jQuery;
			if ( ! $ || ! $.fn || patchedJq === $ ) {
				return;
			}
			patchedJq = $;
			var on = $.fn.on;
			$.fn.on = function ( type, fn ) {
				if ( this[ 0 ] === window && 'load' === type && 'function' === typeof fn && 'complete' === document.readyState ) {
					setTimeout( function () {
						fn.call( window, $.Event( 'load' ) );
					}, 0 );
					return this;
				}
				return on.apply( this, arguments );
			};
			undo.push( function () {
				$.fn.on = on;
			} );
		}
		return {
			jq: patchJq,
			undo: function () {
				undo.forEach( function ( f ) {
					f();
				} );
			},
		};
	}

	// WPBot's asset cache fetches fresh values (visitor name and email, security tokens) for the chat
	// objects. Objects defined here, after that answer came, would keep the cached page's values:
	// apply the fresh ones again each time a script's settings are defined.
	function fresh() {
		var ao = window.wpbotAo;
		if ( ao && 'function' === typeof ao.applyFresh ) {
			try {
				ao.applyFresh();
			} catch ( e ) {}
		}
	}

	function js( item, patch ) {
		return new Promise( function ( done ) {
			patch.jq();
			inline( item.before );
			fresh();
			if ( ! item.src ) {
				inline( item.after );
				fresh();
				done();
				return;
			}
			var finish = function () {
				patch.jq();
				inline( item.after );
				fresh();
				done();
			};
			var add = function ( src, fallback ) {
				var s = document.createElement( 'script' );
				s.id = item.id + '-js';
				s.src = src;
				s.async = false;
				s.onload = finish;
				s.onerror = function () {
					s.remove();
					if ( fallback ) {
						add( fallback, '' ); // Cached copy missing: use the original file.
					} else {
						finish();
					}
				};
				document.body.appendChild( s );
			};
			add( item.src, item.orig );
		} );
	}

	// The chat engine held by WPBot's asset cache (window.wpbotAoEngine, "Load chat engine" set to When
	// idle or On first interaction) runs separately. Until it has run, the icon here stays: handing
	// over earlier made the icon disappear until the visitor moved the mouse (owner, 17 November 2026).
	function heldEngine() {
		var ao = window.wpbotAoEngine;
		return !! ( ao && ao.engine && ao.items && ao.items.length && ! ao.ready );
	}

	function engineReady() {
		if ( ! heldEngine() ) {
			return Promise.resolve();
		}
		root.classList.remove( 'qcld-wpbot-loading' );
		return new Promise( function ( done ) {
			document.addEventListener( 'qcld_wpbot_engine_ready', function () {
				done();
			}, { once: true } );
		} );
	}

	// The icon glides from where it waited to the widget's own place instead of jumping there
	// (owner, 17 November 2026: the icon and the box looked choppy).
	function glide( apply ) {
		var ball = document.getElementById( 'wp-chatbot-ball' );
		var face = ball ? ball.querySelector( '.wp-chatbot-ball' ) || ball : null;
		var from = face ? face.getBoundingClientRect() : null;
		apply();
		if ( ! from || ! from.width || ! face.animate ) {
			return;
		}
		var to = face.getBoundingClientRect();
		var dx = Math.round( from.left - to.left );
		var dy = Math.round( from.top - to.top );
		var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( still || ( ! dx && ! dy ) || Math.abs( dx ) > 400 || Math.abs( dy ) > 400 ) {
			return;
		}
		face.animate(
			[ { transform: 'translate(' + dx + 'px, ' + dy + 'px)' }, { transform: 'none' } ],
			{ duration: 320, easing: 'cubic-bezier(.2, .8, .2, 1)' }
		);
	}

	// Scripts that must finish before the chat starts (the visitor's language) push a promise into
	// window.qcldWpbotHold; the chat opens when they are done, or after 6 s at most (the first visitor in a language may wait for a translation).
	function holds() {
		var list = window.qcldWpbotHold || [];
		if ( ! list.length ) {
			return null;
		}
		return Promise.race( [
			Promise.all( list ).catch( function () {} ),
			new Promise( function ( done ) {
				setTimeout( done, 6000 );
			} ),
		] );
	}

	function load() {
		if ( state ) {
			return;
		}
		state = 1;
		root.classList.add( 'qcld-wpbot-loading' );
		// Download every script at once; they still run one by one, in order.
		( cfg.scripts || [] ).forEach( function ( item ) {
			if ( item.src ) {
				var l = document.createElement( 'link' );
				l.rel = 'preload';
				l.as = 'script';
				l.href = item.src;
				document.head.appendChild( l );
			}
		} );
		Promise.all( ( cfg.styles || [] ).map( css ) ).then( function () {
			var patch = patchLateEvents();
			var chain = Promise.resolve();
			( cfg.scripts || [] ).forEach( function ( item ) {
				chain = chain.then( function () {
					return js( item, patch );
				} );
			} );
			return chain.then( function () {
				setTimeout( function () {
					patch.undo();
				}, 50 );
			} );
		} ).then( engineReady ).then( holds ).then( function () {
			state = 2;
			glide( function () {
				root.classList.remove( 'qcld-wpbot-lazy', 'qcld-wpbot-loading' );
				document.body.classList.remove( 'qcld-wpbot-lazy' );
			} );
			document.dispatchEvent( new CustomEvent( 'qcld_wpbot_chat_loaded' ) );
			if ( replay ) {
				setTimeout( function () {
					var el = document.querySelector( replay );
					if ( el ) {
						el.click();
					}
				}, 60 );
			}
			waiting.forEach( function ( f ) {
				f();
			} );
		} );
	}

	window.qcldWpbotChatLoad = function ( then ) {
		if ( 'function' === typeof then ) {
			if ( 2 === state ) {
				then();
			} else {
				waiting.push( then );
			}
		}
		load();
	};
	// Fetch the widget's files into the browser cache without running them (add-ons that may open
	// the chat soon, such as WPBot Pro's armed sales automations): the chat then opens quickly
	// while nothing but the launcher runs before it is needed.
	window.qcldWpbotChatPrefetch = function () {
		prefetch( true );
	};

	// The floating notification box, shown here before the widget loads (cfg.notify; the new chat
	// button design styles it inline). The widget's own script takes it over once it has loaded.
	var note = cfg.notify || null;

	function noteBox() {
		return document.getElementById( 'wp-chatbot-notification-container' );
	}

	function noteClosed() {
		try {
			return 'removed' === window.sessionStorage.getItem( 'wpChatbotNotification' );
		} catch ( e ) {
			return false;
		}
	}

	function cookie( name ) {
		var m = document.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) );
		if ( ! m ) {
			return '';
		}
		try {
			return decodeURIComponent( m[ 1 ] );
		} catch ( e ) {
			return m[ 1 ];
		}
	}

	function showNote() {
		var c = noteBox();
		if ( ! note || state || ! c || noteClosed() ) {
			return;
		}
		// The welcome line, as the hosts' chat scripts write it: "Welcome to <strong>Site!</strong>",
		// or "Welcome back <strong>Name!</strong>" for a returning visitor.
		var w = c.querySelector( '.wp-chatbot-notification-welcome' );
		if ( w && ! w.textContent.trim() ) {
			var name = note.history ? cookie( 'shopper' ) : '';
			var lead = name ? note.back : note.welcome;
			var who = name || note.host;
			w.textContent = lead ? lead + ' ' : '';
			if ( who ) {
				var b = document.createElement( 'strong' );
				b.textContent = who + '!';
				w.appendChild( b );
			}
		}
		c.classList.add( 'wp-chatbot-notification-container-sliding' );
		root.classList.add( 'qcld-wpbot-notify' );
	}

	function closeNote() {
		var c = noteBox();
		if ( c ) {
			c.classList.add( 'wp-chatbot-notification-container-disable' );
		}
		root.classList.remove( 'qcld-wpbot-notify' );
		try {
			window.sessionStorage.setItem( 'wpChatbotNotification', 'removed' );
		} catch ( e ) {}
	}

	if ( note ) {
		setTimeout( showNote, Math.max( 0, ( parseInt( note.delay, 10 ) || 0 ) - ( window.performance && performance.now ? performance.now() : 0 ) ) );
	}

	// The animated logo: the button shows its first frame until the page has loaded; then the
	// animation is fetched and swapped in once it is ready (no blank button in between).
	function liveLogo() {
		if ( ! cfg.logo || root.classList.contains( 'qcld-wpbot-logo-live' ) ) {
			return;
		}
		var img = new Image();
		img.onload = function () {
			root.classList.add( 'qcld-wpbot-logo-live' );
			// The notification box's agent picture, when it is the logo's first frame.
			var box = noteBox();
			Array.prototype.forEach.call( box && cfg.still ? box.querySelectorAll( 'img' ) : [], function ( el ) {
				if ( el.getAttribute( 'src' ) === cfg.still ) {
					el.setAttribute( 'src', cfg.logo );
				}
			} );
		};
		img.src = cfg.logo;
	}

	if ( cfg.logo ) {
		var logoLater = function () {
			if ( window.requestIdleCallback ) {
				window.requestIdleCallback( liveLogo, { timeout: 3000 } );
			} else {
				setTimeout( liveLogo, 1000 );
			}
		};
		if ( 'complete' === document.readyState ) {
			logoLater();
		} else {
			window.addEventListener( 'load', logoLater );
		}
	}

	// First interaction with the icon: load, then open.
	document.addEventListener(
		'click',
		function ( e ) {
			if ( 2 === state ) {
				return;
			}
			// The notification box's close button closes the box; it does not open the chat.
			if ( e.target && e.target.closest && e.target.closest( '#wp-chatbot-notification-container .wp-chatbot-notification-close' ) ) {
				e.preventDefault();
				e.stopPropagation();
				closeNote();
				return;
			}
			// A link next to the button (WPBot Pro's cart count goes to the cart page) is followed.
			if ( e.target && e.target.closest && e.target.closest( '#wp-chatbot-ball a[href]' ) ) {
				return;
			}
			var hit = e.target && e.target.closest ? e.target.closest( cfg.trigger ) : null;
			// A page button that opens the chat at a start menu item: the chat starts it once loaded.
			var item = hit && hit.closest( '[data-wpbot-item]' );
			if ( item ) {
				window.qcldWpbotItem = item.getAttribute( 'data-wpbot-item' );
			}
			if ( hit && heldEngine() ) {
				// The asset cache holds the engine: it starts on this click and replays it itself.
				load();
				return;
			}
			if ( hit ) {
				e.preventDefault();
				e.stopPropagation();
				replay = cfg.open;
				load();
			}
		},
		true
	);
	// Keyboard: Enter or Space on a launcher that is not a native button (role="button") acts as a click.
	document.addEventListener(
		'keydown',
		function ( e ) {
			if ( 2 === state || ( 'Enter' !== e.key && ' ' !== e.key && 'Spacebar' !== e.key ) ) {
				return;
			}
			var el = e.target && e.target.closest ? e.target.closest( cfg.open ) : null;
			if ( el ) {
				window.qcldWpbotKeyOpen = Date.now(); // Opened with the keyboard: the widget then moves focus into the chat.
			}
			if ( el && 'BUTTON' !== el.tagName ) {
				e.preventDefault();
				el.click();
			}
		},
		true
	);
	[ 'mouseover', 'touchstart', 'focusin' ].forEach( function ( type ) {
		document.addEventListener(
			type,
			function ( e ) {
				if ( ! state && e.target && e.target.closest && e.target.closest( cfg.trigger ) ) {
					load();
				}
			},
			{ capture: true, passive: true }
		);
	} );

	// Fetch the widget's files into the cache when the page is idle, without running them,
	// so the first open is quick. Does not touch the page's first paint.
	var prefetched = false;
	function prefetch( force ) {
		if ( state || prefetched || ( ! cfg.prefetch && true !== force ) ) {
			return;
		}
		var conn = navigator.connection;
		if ( conn && ( conn.saveData || /2g/.test( conn.effectiveType || '' ) ) ) {
			return;
		}
		( cfg.styles || [] ).concat( cfg.scripts || [] ).forEach( function ( item ) {
			if ( ! item.src ) {
				return;
			}
			var l = document.createElement( 'link' );
			l.rel = 'prefetch';
			l.href = item.src;
			document.head.appendChild( l );
		} );
		prefetched = true;
	}

	if ( 'now' === cfg.mode ) {
		load();
	} else if ( 'interaction' === cfg.mode && cfg.prefetch ) {
		var later = function () {
			setTimeout( function () {
				if ( window.requestIdleCallback ) {
					window.requestIdleCallback( prefetch, { timeout: 4000 } );
				} else {
					prefetch();
				}
			}, cfg.prefetch );
		};
		if ( 'complete' === document.readyState ) {
			later();
		} else {
			window.addEventListener( 'load', later );
		}
	} else if ( 'idle' === cfg.mode ) {
		var go = function () {
			if ( window.requestIdleCallback ) {
				window.requestIdleCallback( load, { timeout: 2500 } );
			} else {
				setTimeout( load, 1200 );
			}
		};
		if ( 'complete' === document.readyState ) {
			go();
		} else {
			window.addEventListener( 'load', go );
		}
	}
} )();
