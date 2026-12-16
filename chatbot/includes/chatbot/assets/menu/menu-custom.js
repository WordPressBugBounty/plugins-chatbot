/**
 * Start menu items that do something in the chat (chatbot module 0.95.0): video, music, image,
 * download, message, ask the AI, products, form and link items made with "Create a menu item", and
 * page buttons that open the chat at a start menu item (class wpbot-click-chat, data-wpbot-item).
 *
 * Loads with the chat window, after the first touch (Lazy Loader). Players load only when their play
 * button is tapped: YouTube from youtube-nocookie.com, files with preload="none".
 */
( function () {
	'use strict';

	var D = window.qcldMenuCustom || {};
	var ITEMS = D.items || {};
	var T = D.i18n || {};
	var CHAT = '#wp-chatbot-board-container, #wp-chatbot-chat-container, .qcw-chips, .qcw-chipbar, .qcw-allitems';

	function esc( s ) {
		return String( null == s ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function msg() {
		return window.wpwMsg || window.qcldWpwMsg || null;
	}

	// A bot message; buttons after it come as the chat's own button row (styled and handled as the
	// start menu's buttons are).
	function say( html, buttons ) {
		var m = msg();
		if ( ! m ) {
			return;
		}
		if ( buttons && typeof m.double_nobg === 'function' ) {
			m.double_nobg( html, buttons );
		} else if ( typeof m.single === 'function' ) {
			m.single( html );
		}
	}

	function record( id, act ) {
		if ( ! D.rest ) {
			return;
		}
		var url = D.rest + encodeURIComponent( id ) + '/event';
		var body = JSON.stringify( { act: act, page: D.page || 0 } );
		try {
			if ( navigator.sendBeacon ) {
				navigator.sendBeacon( url, new Blob( [ body ], { type: 'application/json' } ) );
				return;
			}
		} catch ( e ) {}
		window.fetch( url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true, credentials: 'same-origin' } ).catch( function () {} );
	}

	function under( item ) {
		return item.text ? '<div class="qcld-mc-text">' + item.text + '</div>' : '';
	}

	/* ---------- cards ---------- */

	function video( id, item ) {
		var poster = '';
		if ( 'youtube' === item.source ) {
			poster = 'https://i.ytimg.com/vi/' + encodeURIComponent( item.youtube ) + '/hqdefault.jpg';
		} else if ( item.poster ) {
			poster = item.poster;
		}
		return '<div class="qcld-mc qcld-mc-video" data-mc="' + esc( id ) + '">' +
			'<button type="button" class="qcld-mc-play qcld-mc-stage" aria-label="' + esc( T.play + ': ' + item.label ) + '">' +
				( poster ? '<img src="' + esc( poster ) + '" alt="" loading="lazy">' : '' ) +
				'<span class="qcld-mc-play-icon" aria-hidden="true"></span>' +
				( item.time ? '<span class="qcld-mc-time">' + esc( item.time ) + '</span>' : '' ) +
			'</button>' + under( item ) + '</div>';
	}

	function audio( id, item ) {
		var title = item.title || item.label;
		return '<div class="qcld-mc qcld-mc-audio" data-mc="' + esc( id ) + '">' +
			'<div class="qcld-mc-bar"><button type="button" class="qcld-mc-play qcld-mc-round" aria-label="' + esc( T.play + ': ' + title ) + '"><span class="qcld-mc-play-icon" aria-hidden="true"></span></button>' +
			'<span class="qcld-mc-title">' + esc( title ) + '</span>' +
			( item.time ? '<small class="qcld-mc-time-s">' + esc( item.time ) + '</small>' : '' ) + '</div>' +
			under( item ) + '</div>';
	}

	function image( id, item ) {
		var imgs = item.images || [];
		var one = 1 === imgs.length;
		var html = '<div class="qcld-mc qcld-mc-image' + ( one ? '' : ' qcld-mc-gallery' ) + '" data-mc="' + esc( id ) + '">';
		html += '<div class="qcld-mc-strip" tabindex="0" aria-label="' + esc( item.label ) + '">';
		imgs.forEach( function ( im ) {
			html += '<a class="qcld-mc-shot" href="' + esc( im.full || im.src ) + '" target="_blank" rel="noopener">' +
				'<img src="' + esc( im.src ) + '" alt="' + esc( im.alt || item.label ) + '" loading="lazy"' +
				( im.w && im.h ? ' width="' + im.w + '" height="' + im.h + '"' : '' ) + '></a>';
		} );
		html += '</div>';
		if ( ! one ) {
			html += '<div class="qcld-mc-nav"><button type="button" class="qcld-mc-prev" aria-label="' + esc( T.prev ) + '">‹</button>' +
				'<button type="button" class="qcld-mc-next" aria-label="' + esc( T.next ) + '">›</button></div>';
		}
		return html + under( item ) + '</div>';
	}

	function download( id, item ) {
		return '<div class="qcld-mc qcld-mc-download" data-mc="' + esc( id ) + '">' +
			'<a class="qcld-mc-file" href="' + esc( item.url ) + '" download target="_blank" rel="noopener">' +
				'<span class="qcld-mc-ext" aria-hidden="true">' + esc( ( item.ext || 'FILE' ).slice( 0, 4 ) ) + '</span>' +
				'<span class="qcld-mc-name">' + esc( item.name ) + '<small>' + esc( ( item.size ? item.size + ' · ' : '' ) + T.download ) + '</small></span>' +
			'</a>' + under( item ) + '</div>';
	}

	function message( id, item ) {
		return '<div class="qcld-mc qcld-mc-message" data-mc="' + esc( id ) + '">' + under( item ) + '</div>';
	}

	function products( id, item ) {
		if ( ! D.rest ) {
			return;
		}
		window.fetch( D.rest + encodeURIComponent( id ) + '/products', { credentials: 'same-origin' } ).then( function ( r ) {
			return r.ok ? r.json() : { html: '' };
		} ).catch( function () {
			return { html: '' };
		} ).then( function ( d ) {
			var html = d && d.html ? d.html : '<p>' + esc( T.none ) + '</p>';
			say( ( item.text ? '<div class="qcld-mc-text">' + item.text + '</div>' : '' ) + html, item.buttons );
		} );
	}

	var CARDS = { video: video, audio: audio, image: image, download: download, message: message };

	/* ---------- running an item ---------- */

	function ask( question ) {
		var input = document.getElementById( 'wp-chatbot-editor' );
		if ( ! input ) {
			return;
		}
		input.disabled = false;
		input.value = question;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		var send = document.getElementById( 'wp-chatbot-send-message' );
		if ( send ) {
			send.click();
			return;
		}
		if ( window.jQuery ) {
			var e = window.jQuery.Event( 'keypress', { which: 13, keyCode: 13 } );
			window.jQuery( input ).trigger( e );
		}
	}

	function link( item ) {
		var href = item.value;
		if ( 'email' === item.kind ) {
			href = 'mailto:' + item.value;
		} else if ( 'phone' === item.kind ) {
			href = 'tel:' + String( item.value ).replace( /[^0-9+]/g, '' );
		}
		if ( 'url' === item.kind && item.newTab ) {
			window.open( href, '_blank', 'noopener' );
		} else {
			window.location.href = href;
		}
	}

	function run( id ) {
		var item = ITEMS[ id ];
		if ( ! item ) {
			return;
		}
		if ( 'ai' === item.type ) {
			ask( item.question );
		} else if ( 'link' === item.type ) {
			link( item );
		} else if ( 'products' === item.type ) {
			products( id, item );
		} else if ( CARDS[ item.type ] ) {
			// After the chat's own handler showed the tap as the visitor's choice.
			window.setTimeout( function () {
				say( CARDS[ item.type ]( id, item ), item.buttons );
			}, 0 );
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var el = e.target && e.target.closest ? e.target.closest( '[data-made]' ) : null;
		if ( ! el || ! el.closest( CHAT ) || el.closest( '.qcld-mc-buttons-admin' ) ) {
			return;
		}
		var id = el.getAttribute( 'data-made' );
		var item = ITEMS[ id ];
		if ( ! item ) {
			return;
		}
		if ( 'form' === item.type ) {
			return; // The form button's own attributes run it.
		}
		if ( 'ai' === item.type || 'link' === item.type ) {
			e.preventDefault();
		}
		run( id );
	} );

	/* ---------- players ---------- */

	function play( btn ) {
		var card = btn.closest( '.qcld-mc' );
		var id = card && card.getAttribute( 'data-mc' );
		var item = id && ITEMS[ id ];
		if ( ! item ) {
			return;
		}
		var node;
		if ( 'youtube' === item.source ) {
			node = document.createElement( 'iframe' );
			node.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent( item.youtube ) + '?autoplay=1&playsinline=1&rel=0&modestbranding=1' + ( item.muted ? '&mute=1&cc_load_policy=1' : '' );
			node.title = item.label;
			node.setAttribute( 'allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen' );
			node.setAttribute( 'allowfullscreen', '' );
			node.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
			node.className = 'qcld-mc-frame' + ( 'audio' === item.type ? ' qcld-mc-frame-audio' : '' );
		} else {
			node = document.createElement( 'video' === item.type ? 'video' : 'audio' );
			node.src = item.url;
			node.controls = true;
			node.autoplay = true;
			node.preload = 'none';
			node.setAttribute( 'playsinline', '' );
			if ( item.muted ) {
				node.muted = true;
			}
			if ( item.poster ) {
				node.poster = item.poster;
			}
			node.className = 'qcld-mc-media';
		}
		var target = 'audio' === item.type ? btn.closest( '.qcld-mc-bar' ) : btn;
		target.parentNode.replaceChild( node, target );
		if ( 'video' === node.tagName.toLowerCase() || 'audio' === node.tagName.toLowerCase() ) {
			var p = node.play && node.play();
			if ( p && p.catch ) {
				p.catch( function () {} );
			}
		}
		record( id, 'play' );
	}

	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( ! t || ! t.closest ) {
			return;
		}
		var btn = t.closest( '.qcld-mc .qcld-mc-play' );
		if ( btn ) {
			e.preventDefault();
			play( btn );
			return;
		}
		var file = t.closest( '.qcld-mc-download .qcld-mc-file' );
		if ( file ) {
			record( file.closest( '.qcld-mc' ).getAttribute( 'data-mc' ), 'download' );
			return;
		}
		var nav = t.closest( '.qcld-mc-prev, .qcld-mc-next' );
		if ( nav ) {
			var strip = nav.closest( '.qcld-mc' ).querySelector( '.qcld-mc-strip' );
			if ( strip ) {
				var dir = nav.classList.contains( 'qcld-mc-next' ) ? 1 : -1;
				var rtl = 'rtl' === window.getComputedStyle( strip ).direction ? -1 : 1;
				strip.scrollBy( { left: dir * rtl * strip.clientWidth * 0.9, behavior: 'smooth' } );
			}
		}
	} );

	/* ---------- page buttons: open the chat at an item ---------- */

	var opener = D.opener || { html: {}, names: {} };

	function chatReady() {
		var board = document.getElementById( 'wp-chatbot-board-container' );
		var list = document.getElementById( 'wp-chatbot-messages-container' );
		if ( ! board || ! list || ! board.classList.contains( 'active-chat-board' ) ) {
			return false;
		}
		var bots = list.querySelectorAll( 'li:not(.wp-chat-user-msg)' );
		return bots.length > 0 && ! list.querySelector( '.wp-chatbot-comment-loader' );
	}

	function startItem( key, open ) {
		var id = opener.names[ String( key || '' ).toLowerCase().trim() ];
		var html = id ? opener.html[ id ] : '';
		if ( ! html ) {
			return;
		}
		var tries = 0;
		// A button without the class wpbot-click-chat does not open the chat itself.
		var board0 = document.getElementById( 'wp-chatbot-board-container' );
		var ball = document.querySelector( '.wp-chatbot-ball' );
		if ( open && board0 && ball && ! board0.classList.contains( 'active-chat-board' ) ) {
			ball.click();
		}
		( function wait() {
			if ( ! chatReady() ) {
				if ( ++tries < 100 ) {
					window.setTimeout( wait, 150 );
				}
				return;
			}
			var board = document.getElementById( 'wp-chatbot-board-container' );
			var box = document.createElement( 'div' );
			box.className = 'qcld-mc-opener';
			box.hidden = true;
			box.innerHTML = html;
			board.appendChild( box );
			var btn = box.querySelector( 'span' );
			if ( btn ) {
				btn.click();
			}
			window.setTimeout( function () {
				box.remove();
			}, 100 );
		}() );
	}

	// Clicks once the chat is loaded (before that, the launcher keeps the item for us).
	document.addEventListener( 'click', function ( e ) {
		var el = e.target && e.target.closest ? e.target.closest( '[data-wpbot-item]' ) : null;
		if ( el ) {
			startItem( el.getAttribute( 'data-wpbot-item' ), ! el.closest( '.wpbot-click-chat' ) );
		}
	}, true );
	if ( window.qcldWpbotItem ) {
		var first = window.qcldWpbotItem;
		window.qcldWpbotItem = '';
		startItem( first );
	}

	window.qcldMenuCustomRun = run;
	window.qcldOpenChatItem = startItem;
}() );
