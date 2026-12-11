/**
 * Voice messages in the chat window (owner, 4 December 2026): record, listen back, send.
 *
 * The recording is made as MP3 in the browser (mono, 24 kHz, 48 kbps: about 360 KB a minute) with
 * lamejs (LGPL, assets/voice/lame/lame.min.js), loaded only when the recorder opens, so the owner
 * gets a file every player and email client opens. Opened from the "Voice Message" start menu item,
 * "Leave a voice message" in the three-dot menu, the offline offer, and [wpbot_voice_message].
 *
 * window.qcldVoiceMessage.open( source ) opens the recorder.
 */
( function () {
	'use strict';

	var D = window.qcldVoiceMessageData;
	if ( ! D || window.qcldVoiceMessage ) {
		return;
	}
	var T = D.texts || {};
	var RATE = 24000;
	var KBPS = 48;
	var canRecord = !! ( navigator.mediaDevices && navigator.mediaDevices.getUserMedia && ( window.AudioContext || window.webkitAudioContext ) );

	var ui = null;
	var rec = null;
	var result = null;
	var lamePromise = null;
	var token = null;
	var tokenUntil = 0;
	var openedFrom = 'chat';

	// The chat stores its placeholder ("Amigo" or the owner's own) when the visitor gave no name:
	// that is not a name to prefill.
	function realName( name ) {
		name = String( name || '' ).trim();
		var placeholders = D.placeholders || [];
		for ( var i = 0; i < placeholders.length; i++ ) {
			if ( String( placeholders[ i ] ).trim().toLowerCase() === name.toLowerCase() ) {
				return '';
			}
		}
		return name;
	}

	function store( key ) {
		try {
			return window.localStorage.getItem( key ) || '';
		} catch ( e ) {
			return '';
		}
	}

	function clock( s ) {
		s = Math.max( 0, Math.floor( s ) );
		return Math.floor( s / 60 ) + ':' + ( '0' + ( s % 60 ) ).slice( -2 );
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

	/* ---------- MP3 encoder ---------- */

	function loadLame() {
		if ( window.lamejs && window.lamejs.Mp3Encoder ) {
			return Promise.resolve();
		}
		if ( ! lamePromise ) {
			lamePromise = new Promise( function ( resolve, reject ) {
				var s = document.createElement( 'script' );
				s.src = D.lameUrl;
				s.async = true;
				s.onload = function () {
					return window.lamejs && window.lamejs.Mp3Encoder ? resolve() : reject( new Error( 'lame' ) );
				};
				s.onerror = function () {
					lamePromise = null;
					reject( new Error( 'lame' ) );
				};
				document.head.appendChild( s );
			} );
		}
		return lamePromise;
	}

	// Float samples at the context's rate → 16-bit samples at RATE (averaging, enough for speech).
	function toPcm( input, from ) {
		var ratio = from / RATE;
		if ( ratio < 1 ) {
			ratio = 1;
		}
		var len = Math.floor( input.length / ratio );
		var out = new Int16Array( len );
		for ( var i = 0; i < len; i++ ) {
			var start = Math.floor( i * ratio );
			var end = Math.min( input.length, Math.floor( ( i + 1 ) * ratio ) );
			var sum = 0;
			for ( var j = start; j < end; j++ ) {
				sum += input[ j ];
			}
			var v = end > start ? sum / ( end - start ) : input[ start ] || 0;
			v = Math.max( -1, Math.min( 1, v ) );
			out[ i ] = v < 0 ? v * 0x8000 : v * 0x7fff;
		}
		return out;
	}

	/* ---------- recording ---------- */

	function start() {
		if ( ! canRecord ) {
			status( T.unsupported, true );
			return;
		}
		discard();
		status( '' );
		setStep( 'starting' );
		loadLame().then( function () {
			return navigator.mediaDevices.getUserMedia( { audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 } } );
		} ).then( function ( stream ) {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			var ctx = new Ctx();
			var src = ctx.createMediaStreamSource( stream );
			var proc = ctx.createScriptProcessor( 4096, 1, 1 );
			var rate = ctx.sampleRate;
			var out = rate < RATE ? rate : RATE;
			rec = {
				stream: stream,
				ctx: ctx,
				src: src,
				proc: proc,
				enc: new window.lamejs.Mp3Encoder( 1, out, KBPS ),
				chunks: [],
				samples: 0,
				out: out,
			};
			RATE = out;
			proc.onaudioprocess = function ( ev ) {
				if ( ! rec ) {
					return;
				}
				var data = ev.inputBuffer.getChannelData( 0 );
				var sum = 0;
				for ( var i = 0; i < data.length; i += 16 ) {
					sum += data[ i ] * data[ i ];
				}
				level( Math.min( 1, Math.sqrt( sum / ( data.length / 16 ) ) * 4 ) );
				var pcm = toPcm( data, rate );
				var mp3 = rec.enc.encodeBuffer( pcm );
				if ( mp3.length ) {
					rec.chunks.push( mp3 );
				}
				rec.samples += pcm.length;
				var secs = rec.samples / rec.out;
				ui.clock.textContent = clock( secs ) + ' / ' + clock( D.maxSeconds );
				if ( secs >= D.maxSeconds ) {
					stop();
				}
			};
			src.connect( proc );
			proc.connect( ctx.destination );
			if ( ctx.resume ) {
				ctx.resume();
			}
			setStep( 'recording' );
		} ).catch( function ( e ) {
			rec = null;
			setStep( 'idle' );
			status( e && ( 'NotAllowedError' === e.name || 'SecurityError' === e.name ) ? T.micBlocked : T.unsupported, true );
		} );
	}

	function stop() {
		if ( ! rec ) {
			return;
		}
		var r = rec;
		rec = null;
		try {
			r.proc.disconnect();
			r.src.disconnect();
		} catch ( e ) {}
		r.stream.getTracks().forEach( function ( t ) {
			t.stop();
		} );
		if ( r.ctx.close ) {
			r.ctx.close();
		}
		var tail = r.enc.flush();
		if ( tail.length ) {
			r.chunks.push( tail );
		}
		level( 0 );
		var seconds = r.samples / r.out;
		if ( seconds < 1 ) {
			setStep( 'idle' );
			status( T.tooShort, true );
			return;
		}
		var blob = new window.Blob( r.chunks, { type: 'audio/mpeg' } );
		result = { blob: blob, seconds: seconds, url: window.URL.createObjectURL( blob ) };
		ui.audio.src = result.url;
		ui.clock.textContent = clock( seconds );
		setStep( 'recorded' );
	}

	function discard() {
		if ( rec ) {
			var r = rec;
			rec = null;
			r.stream.getTracks().forEach( function ( t ) {
				t.stop();
			} );
			if ( r.ctx.close ) {
				r.ctx.close();
			}
		}
		if ( result ) {
			window.URL.revokeObjectURL( result.url );
			result = null;
		}
		if ( ui ) {
			ui.audio.removeAttribute( 'src' );
			ui.clock.textContent = '0:00 / ' + clock( D.maxSeconds );
		}
	}

	/* ---------- sending ---------- */

	function getToken() {
		if ( token && Date.now() < tokenUntil ) {
			return Promise.resolve( token );
		}
		return window.fetch( D.tokenUrl, { method: 'POST', credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} ).then( function ( j ) {
			token = j && j.token ? j.token : '';
			tokenUntil = ( j && j.expires ? j.expires * 1000 : Date.now() + 3600000 ) - 60000;
			return token;
		} );
	}

	function send() {
		if ( ! result ) {
			return;
		}
		var email = ui.email ? ui.email.value.trim() : '';
		if ( D.askEmail && ui.email && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) {
			status( T.needEmail, true );
			ui.email.focus();
			return;
		}
		var form = new window.FormData();
		form.append( 'audio', result.blob, 'voice-message.mp3' );
		form.append( 'seconds', String( Math.round( result.seconds * 10 ) / 10 ) );
		form.append( 'name', ui.name ? ui.name.value.trim() : '' );
		form.append( 'email', email );
		form.append( 'consent', ui.consent && ui.consent.checked ? '1' : '' );
		form.append( 'session', store( 'botsessionid' ) );
		form.append( 'page', window.location.href.split( '#' )[ 0 ] );
		form.append( 'source', openedFrom );
		setStep( 'sending' );
		status( T.sending );
		getToken().then( function ( t ) {
			return window.fetch( D.url, { method: 'POST', credentials: 'same-origin', headers: { 'X-WPBot-Token': t }, body: form } );
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return {};
			} ).then( function ( j ) {
				if ( ! r.ok || ! j.ok ) {
					throw new Error( ( j && j.message ) || T.failed );
				}
				return j;
			} );
		} ).then( function ( j ) {
			try {
				if ( ui.name && ui.name.value.trim() ) {
					window.localStorage.setItem( 'shopper', ui.name.value.trim() );
				}
				if ( email ) {
					window.localStorage.setItem( 'shopperemail', email );
				}
			} catch ( e ) {}
			inChat( result.seconds );
			discard();
			setStep( 'sent' );
			status( T.thanks );
			document.dispatchEvent( new window.CustomEvent( 'qcw:voice-message', { detail: { sent: true } } ) );
		} ).catch( function ( e ) {
			setStep( 'recorded' );
			status( ( e && e.message ) || T.failed, true );
		} );
	}

	// "🎙 Voice message (0:42)" and the thank-you in the transcript.
	function inChat( seconds ) {
		var list = document.getElementById( 'wp-chatbot-messages-container' );
		if ( ! list ) {
			return;
		}
		var mine = el( 'li', 'wp-chat-user-msg qcw-vm-line' );
		seconds = Math.max( 1, Math.round( seconds ) );
		mine.appendChild( el( 'div', 'wp-chatbot-paragraph', '🎙 ' + T.inChat + ' (' + clock( seconds ) + ')' ) );
		list.appendChild( mine );
		var bot = el( 'li', 'wp-chatbot-msg qcw-vm-thanks' );
		bot.appendChild( el( 'div', 'wp-chatbot-paragraph', T.thanks ) );
		list.appendChild( bot );
		list.scrollTop = list.scrollHeight;
		var box = list.closest ? list.closest( '.slimScrollDiv, #wp-chatbot-content' ) : null;
		if ( box ) {
			box.scrollTop = box.scrollHeight;
		}
	}

	/* ---------- the panel ---------- */

	function status( text, bad ) {
		if ( ! ui ) {
			return;
		}
		ui.status.textContent = text || '';
		ui.status.classList.toggle( 'is-error', !! bad );
	}

	function level( v ) {
		if ( ! ui ) {
			return;
		}
		ui.meter.style.setProperty( '--qcw-vm-level', String( v ) );
	}

	function setStep( step ) {
		if ( ! ui ) {
			return;
		}
		ui.root.setAttribute( 'data-step', step );
		var recording = 'recording' === step;
		var recorded = 'recorded' === step;
		ui.record.hidden = recording || recorded || 'sending' === step || 'sent' === step;
		ui.record.disabled = 'starting' === step;
		ui.stop.hidden = ! recording;
		ui.again.hidden = ! recorded;
		ui.audio.hidden = ! recorded && 'sending' !== step;
		ui.send.disabled = ! recorded;
		ui.send.hidden = 'sent' === step;
		ui.fields.hidden = 'sent' === step;
		ui.cancel.textContent = 'sent' === step ? T.close : T.cancel;
		if ( recording ) {
			ui.stop.focus();
		}
	}

	function host() {
		return document.getElementById( 'wp-chatbot-board-container' ) || document.querySelector( '.qcw' );
	}

	function build( where ) {
		var root = el( 'div', 'qcw-vm' );
		root.setAttribute( 'role', 'dialog' );
		root.setAttribute( 'aria-modal', 'false' );
		root.setAttribute( 'aria-labelledby', 'qcw-vm-title' );
		root.innerHTML =
			'<div class="qcw-vm-sheet">' +
			'<div class="qcw-vm-head"><strong id="qcw-vm-title"></strong></div>' +
			'<p class="qcw-vm-intro"></p>' +
			'<div class="qcw-vm-rec">' +
			'<button type="button" class="qcw-vm-record"><span class="qcw-vm-dot" aria-hidden="true"></span><span></span></button>' +
			'<button type="button" class="qcw-vm-stop" hidden><span class="qcw-vm-square" aria-hidden="true"></span><span></span></button>' +
			'<span class="qcw-vm-meter" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>' +
			'<span class="qcw-vm-clock" aria-live="off"></span>' +
			'</div>' +
			'<audio class="qcw-vm-audio" controls preload="auto" hidden></audio>' +
			'<button type="button" class="qcw-vm-again" hidden></button>' +
			'<div class="qcw-vm-fields"></div>' +
			'<p class="qcw-vm-status" role="status" aria-live="polite"></p>' +
			'<div class="qcw-vm-foot"><button type="button" class="qcw-vm-cancel"></button><button type="button" class="qcw-vm-send" disabled></button></div>' +
			'</div>';
		root.querySelector( '#qcw-vm-title' ).textContent = T.title;
		root.querySelector( '.qcw-vm-intro' ).textContent = T.intro;
		root.querySelector( '.qcw-vm-record span:last-child' ).textContent = T.record;
		root.querySelector( '.qcw-vm-stop span:last-child' ).textContent = T.stop;
		root.querySelector( '.qcw-vm-again' ).textContent = T.again;
		root.querySelector( '.qcw-vm-send' ).textContent = T.send;
		var fields = root.querySelector( '.qcw-vm-fields' );
		var name = realName( store( 'shopper' ) );
		var email = store( 'shopperemail' );
		var u = {
			root: root,
			record: root.querySelector( '.qcw-vm-record' ),
			stop: root.querySelector( '.qcw-vm-stop' ),
			again: root.querySelector( '.qcw-vm-again' ),
			audio: root.querySelector( '.qcw-vm-audio' ),
			meter: root.querySelector( '.qcw-vm-meter' ),
			clock: root.querySelector( '.qcw-vm-clock' ),
			fields: fields,
			status: root.querySelector( '.qcw-vm-status' ),
			cancel: root.querySelector( '.qcw-vm-cancel' ),
			send: root.querySelector( '.qcw-vm-send' ),
			name: null,
			email: null,
			consent: null,
		};
		if ( ! D.loggedIn ) {
			u.name = field( fields, 'text', 'qcw-vm-name', T.name, name, 'name' );
			if ( D.askEmail || ! /@/.test( email ) ) {
				u.email = field( fields, 'email', 'qcw-vm-email', T.email, email, 'email' );
			}
			if ( D.consent && u.email ) {
				var c = el( 'label', 'qcw-vm-consent' );
				u.consent = document.createElement( 'input' );
				u.consent.type = 'checkbox';
				c.appendChild( u.consent );
				c.appendChild( el( 'span', '', D.consent ) );
				fields.appendChild( c );
			}
		}
		fields.appendChild( el( 'p', 'qcw-vm-privacy', T.privacy ) );
		u.clock.textContent = '0:00 / ' + clock( D.maxSeconds );
		u.record.addEventListener( 'click', start );
		u.stop.addEventListener( 'click', stop );
		u.again.addEventListener( 'click', function () {
			discard();
			start();
		} );
		u.send.addEventListener( 'click', send );
		u.cancel.addEventListener( 'click', close );
		where.appendChild( root );
		return u;
	}

	function field( parent, type, id, label, value, auto ) {
		var l = el( 'label', 'qcw-vm-label', label );
		l.setAttribute( 'for', id );
		var i = document.createElement( 'input' );
		i.type = type;
		i.id = id;
		i.className = 'qcw-vm-input';
		i.value = value || '';
		i.setAttribute( 'autocomplete', auto );
		parent.appendChild( l );
		parent.appendChild( i );
		return i;
	}

	function open( source ) {
		var where = host();
		if ( ! where ) {
			return;
		}
		openedFrom = 'shortcode' === source ? 'shortcode' : 'chat';
		if ( ui && ! where.contains( ui.root ) ) {
			ui.root.remove();
			ui = null;
		}
		if ( ! ui ) {
			ui = build( where );
		}
		where.classList.add( 'qcw-vm-open' );
		ui.root.hidden = false;
		status( '' );
		setStep( 'idle' );
		// After the three-dot menu has given focus back to its button.
		window.setTimeout( function () {
			if ( ui && ! ui.root.hidden ) {
				ui.record.focus();
			}
		}, 50 );
		loadLame().catch( function () {} );
	}

	// Esc closes the recorder (not the chat window) while it is open.
	document.addEventListener(
		'keydown',
		function ( ev ) {
			if ( 'Escape' === ev.key && ui && ! ui.root.hidden ) {
				ev.stopPropagation();
				ev.preventDefault();
				close();
			}
		},
		true
	);

	function close() {
		discard();
		if ( ! ui ) {
			return;
		}
		ui.root.hidden = true;
		var where = host();
		if ( where ) {
			where.classList.remove( 'qcw-vm-open' );
		}
	}

	// Open the chat window first when the recorder is asked for outside it (the shortcode).
	function isOpen() {
		var b = document.getElementById( 'wp-chatbot-board-container' );
		return !! ( b && b.classList.contains( 'active-chat-board' ) );
	}

	function openWindow( then ) {
		if ( isOpen() ) {
			then();
			return;
		}
		var ball = document.querySelector( '.wp-chatbot-ball' );
		if ( ball ) {
			ball.click();
		}
		var tries = 0;
		var t = window.setInterval( function () {
			if ( isOpen() || ++tries > 50 ) {
				window.clearInterval( t );
				then();
			}
		}, 100 );
	}

	/* ---------- entry points ---------- */

	function onEntry( ev ) {
		var target = ev.target && ev.target.closest ? ev.target.closest( '.wpbd_voice_message, .qcw-vm-leave, .qcw-vm-open-btn' ) : null;
		if ( ! target ) {
			return;
		}
		if ( 'keydown' === ev.type ) {
			if ( 'Enter' !== ev.key && ' ' !== ev.key ) {
				return;
			}
			ev.preventDefault();
		}
		if ( target.classList.contains( 'qcw-vm-open-btn' ) ) {
			ev.preventDefault();
			openWindow( function () {
				open( 'shortcode' );
			} );
			return;
		}
		// The start menu item and the offline offer (inside the chat window).
		window.setTimeout( function () {
			open( 'chat' );
		}, 0 );
	}
	document.addEventListener( 'click', onEntry );
	document.addEventListener( 'keydown', function ( ev ) {
		if ( ev.target && ev.target.classList && ev.target.classList.contains( 'qcw-vm-leave' ) ) {
			onEntry( ev );
		}
	} );

	if ( D.menu ) {
		window.qcwMenuExtras = window.qcwMenuExtras || [];
		window.qcwMenuExtras.push( {
			act: 'voice-message',
			closes: true,
			label: T.title,
			icon: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg>',
			value: function () {
				return '';
			},
		} );
		document.addEventListener( 'qcw:menu', function ( ev ) {
			if ( 'voice-message' === ( ev.detail && ev.detail.act ) ) {
				open( 'chat' );
			}
		} );
	}

	window.qcldVoiceMessage = { open: open, close: close };
}() );
