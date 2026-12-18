/**
 * Voice in the chat window (voice rebuild, owner's go 2 December 2026): Dictate (the mic in the
 * message box) and Read aloud (speaker under answers, "Read replies aloud" in the three-dot menu).
 *
 * Speech goes through the AI Settings provider the server picked (REST voice/stt and voice/tts) or
 * the browser's own speech when there is none. A spoken question is sent like a typed one, so the
 * start menu, saved answers, the knowledge base, AI and live chat all answer as usual; the AI request
 * carries wpbot_input=voice so the answer is written to be heard.
 *
 * window.qcldVoice is the engine WPBot Pro's voice chat builds on: listen(), speak(), stop(),
 * submit() and the "qcw:voice" event ({ state: idle | listening | working | speaking }).
 *
 * Plain JavaScript, no dependencies.
 */
( function () {
	'use strict';

	var D = window.qcldVoiceData;
	if ( ! D || window.qcldVoice ) {
		return;
	}
	var T = D.texts || {};
	var PREFS = 'qcw-voice';
	var SR = window.SpeechRecognition || window.webkitSpeechRecognition || null;
	var canRecord = !! ( navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder );
	var canSynth = !! ( window.speechSynthesis && window.SpeechSynthesisUtterance );

	/* ---------- visitor preference (this browser only) ---------- */

	function vp() {
		try {
			return JSON.parse( window.localStorage.getItem( PREFS ) || '{}' ) || {};
		} catch ( e ) {
			return {};
		}
	}
	function saveVp( p ) {
		try {
			window.localStorage.setItem( PREFS, JSON.stringify( p ) );
		} catch ( e ) {}
	}
	function readOn() {
		var p = vp();
		return D.read && ( 'read' in p ? !! p.read : true );
	}

	/* ---------- small helpers ---------- */

	var state = 'idle';
	function setState( s ) {
		if ( s === state ) {
			return;
		}
		state = s;
		document.dispatchEvent( new window.CustomEvent( 'qcw:voice', { detail: { state: s } } ) );
	}
	function toast( text ) {
		if ( text ) {
			document.dispatchEvent( new window.CustomEvent( 'qcw:toast', { detail: { text: String( text ) } } ) );
		}
	}
	function language() {
		// The owner's voice language, else the chat's (the visitor's own, assets/language), else the page's.
		var chat = window.qcldWpbotLanguage ? String( window.qcldWpbotLanguage() || '' ).replace( '_', '-' ) : '';
		return D.language || chat || document.documentElement.getAttribute( 'lang' ) || navigator.language || 'en-US';
	}

	/* ---------- text for speech (same rules as Speech_Text.php) ---------- */

	function clean( text ) {
		var t = String( text || '' );
		t = t.replace( /!\[[^\]]*\]\([^)]*\)/g, '' ).replace( /\[([^\]]+)\]\([^)]*\)/g, '$1' );
		t = t.replace( /(\*\*|__|\*|_|`{1,3}|~~)(\S(?:.*?\S)?)\1/g, '$2' );
		t = t.replace( /^\s{0,3}(?:#{1,6}\s+|>\s?|[-*+•]\s+|\d+[.)]\s+)/gm, '' ).replace( /[`|]/g, ' ' );
		t = t.replace( /[\w.+-]+@[\w-]+(?:\.[\w-]+)+/g, '' );
		t = t.replace( /\b(?:https?:\/\/|www\.)\S+?(?=[.,!?;:)]*(?:\s|$))/gi, '' );
		t = t.replace( /\b[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)*\.(?:com|net|org|io|co|uk|de|fr|es|it|nl|ca|au|in|info|biz|shop|store|app|dev)(?:\/\S*?)?(?=[.,!?;:)]*(?:\s|$))/gi, '' );
		t = t.replace( /[☀-➿️‍]|\uD83C[\uDC00-\uDFFF]|\uD83D[\uDC00-\uDFFF]|\uD83E[\uDC00-\uDEFF]/g, '' );
		t = t.replace( /([^.!?:;,\s])[ \t]*\n+/g, '$1.\n' );
		t = t.replace( /\s+([.,!?;:])/g, '$1' ).replace( /([.!?])\.+/g, '$1' ).replace( /\s+/g, ' ' );
		return t.replace( /^[\s.,;:]+/, '' ).trim();
	}

	// Whole sentences; short ones joined, long ones cut at a comma (Speech_Text::sentences()).
	function sentences( text, max ) {
		max = max || 220;
		text = String( text || '' ).trim();
		if ( ! text ) {
			return [];
		}
		var raw = text.split( /([.!?…]+)\s+(?=["'“(]?[A-Z0-9À-ɏЀ-ӿ])/ );
		var parts = [];
		for ( var i = 0; i < raw.length; i += 2 ) {
			var piece = raw[ i ] + ( raw[ i + 1 ] || '' );
			var prev = parts.length ? parts[ parts.length - 1 ] : '';
			// "Mr. Smith", "e.g. This": a short word before the dot is not the end of a sentence.
			if ( prev && ( /\b[A-Z][a-z]?\.$/.test( prev ) || /\b[a-z]\.[a-z]\.$/.test( prev ) ) ) {
				parts[ parts.length - 1 ] = prev + ' ' + piece;
			} else {
				parts.push( piece );
			}
		}
		var out = [];
		var buffer = '';
		parts.forEach( function ( part ) {
			part = part.trim();
			if ( ! part ) {
				return;
			}
			var joined = buffer ? buffer + ' ' + part : part;
			if ( joined.length <= 60 || ( buffer && buffer.length < 25 && joined.length <= max ) ) {
				buffer = joined;
				return;
			}
			if ( buffer ) {
				out.push( buffer );
			}
			buffer = part;
		} );
		if ( buffer ) {
			out.push( buffer );
		}
		var cut = [];
		out.forEach( function ( p ) {
			while ( p.length > max ) {
				var head = p.slice( 0, max );
				var at = Math.max( head.lastIndexOf( ', ' ), head.lastIndexOf( '; ' ) );
				if ( at < max / 3 ) {
					at = head.lastIndexOf( ' ' );
				}
				at = at > max / 3 ? at + 1 : max;
				cut.push( p.slice( 0, at ).trim() );
				p = p.slice( at ).trim();
			}
			if ( p ) {
				cut.push( p );
			}
		} );
		return cut;
	}

	/* ---------- REST (visitor token, like live chat) ---------- */

	var token = null;
	var tokenUntil = 0;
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
	function post( url, body ) {
		var form = body instanceof window.FormData;
		return getToken().then( function ( t ) {
			var headers = { 'X-WPBot-Token': t };
			if ( ! form ) {
				headers[ 'Content-Type' ] = 'application/json';
			}
			return window.fetch( url, { method: 'POST', credentials: 'same-origin', headers: headers, body: form ? body : JSON.stringify( body ) } );
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return {};
			} ).then( function ( j ) {
				if ( ! r.ok ) {
					var e = new Error( ( j && j.message ) || 'error' );
					e.code = j && j.code;
					e.status = r.status;
					throw e;
				}
				return j;
			} );
		} );
	}

	/* ---------- speaking ---------- */

	var queue = [];
	var playing = null;
	var gen = 0;
	var speakingLi = null;

	function audioFor( item ) {
		if ( ! item.audio ) {
			item.audio = post( D.rest.tts, { text: item.text } ).then( function ( j ) {
				var bin = window.atob( j.audio || '' );
				var bytes = new Uint8Array( bin.length );
				for ( var i = 0; i < bin.length; i++ ) {
					bytes[ i ] = bin.charCodeAt( i );
				}
				return window.URL.createObjectURL( new window.Blob( [ bytes ], { type: j.mime || 'audio/mpeg' } ) );
			} );
			item.audio.catch( function () {} );
		}
		return item.audio;
	}
	function prefetch() {
		if ( 'server' !== D.tts ) {
			return;
		}
		// The next two pieces are fetched while one plays, so there is no gap between sentences.
		for ( var i = 0; i < Math.min( 2, queue.length ); i++ ) {
			audioFor( queue[ i ] );
		}
	}
	function pickVoice() {
		if ( ! canSynth ) {
			return null;
		}
		var voices = window.speechSynthesis.getVoices() || [];
		var lang = language().toLowerCase();
		var base = lang.split( '-' )[ 0 ];
		var named = D.browserVoice ? voices.filter( function ( v ) {
			return v.name === D.browserVoice;
		} ) : [];
		if ( named.length ) {
			return named[ 0 ];
		}
		var exact = voices.filter( function ( v ) {
			return String( v.lang ).toLowerCase() === lang;
		} );
		var near = voices.filter( function ( v ) {
			return 0 === String( v.lang ).toLowerCase().indexOf( base );
		} );
		var list = exact.length ? exact : near;
		return list.filter( function ( v ) {
			return v.localService;
		} )[ 0 ] || list[ 0 ] || null;
	}
	function finishItem( myGen ) {
		if ( myGen !== gen ) {
			return;
		}
		queue.shift();
		playing = null;
		pump();
	}
	function pump() {
		if ( playing ) {
			return;
		}
		if ( ! queue.length ) {
			markSpeaking( null );
			if ( 'speaking' === state ) {
				setState( 'idle' );
			}
			return;
		}
		var item = queue[ 0 ];
		var myGen = gen;
		setState( 'speaking' );
		if ( 'server' === D.tts ) {
			playing = { item: item };
			prefetch();
			audioFor( item ).then( function ( url ) {
				if ( myGen !== gen ) {
					window.URL.revokeObjectURL( url );
					return;
				}
				var a = new window.Audio( url );
				playing.audio = a;
				a.onended = a.onerror = function () {
					window.URL.revokeObjectURL( url );
					finishItem( myGen );
				};
				var p = a.play();
				if ( p && p.catch ) {
					p.catch( function () {
						finishItem( myGen );
					} );
				}
			} ).catch( function ( e ) {
				if ( myGen !== gen ) {
					return;
				}
				if ( e && 'qcld_wpbot_voice_browser' === e.code && canSynth ) {
					// No AI Settings voice any more: the browser speaks from now on.
					D.tts = 'browser';
					playing = null;
					pump();
					return;
				}
				stop();
				toast( e && e.message );
			} );
			return;
		}
		if ( ! canSynth ) {
			queue = [];
			return pump();
		}
		var u = new window.SpeechSynthesisUtterance( item.text );
		u.lang = language();
		u.rate = D.speed || 1;
		var v = pickVoice();
		if ( v ) {
			u.voice = v;
		}
		u.onend = u.onerror = function () {
			finishItem( myGen );
		};
		playing = { utterance: u };
		window.speechSynthesis.speak( u );
	}
	function enqueue( text ) {
		sentences( clean( text ) ).forEach( function ( piece ) {
			queue.push( { text: piece } );
		} );
		prefetch();
		pump();
	}
	function stop() {
		gen++;
		queue = [];
		if ( playing && playing.audio ) {
			playing.audio.pause();
		}
		playing = null;
		if ( canSynth ) {
			window.speechSynthesis.cancel();
		}
		followers.forEach( function ( f ) {
			f.done = true;
		} );
		followers = [];
		markSpeaking( null );
		if ( 'speaking' === state ) {
			setState( 'idle' );
		}
	}
	function speak( text ) {
		stop();
		enqueue( text );
	}

	/* ---------- the chat window ---------- */

	var root = null;
	var list = null;
	var editor = null;
	var sendBtn = null;
	var mic = null;
	var bar = null;
	var voiceAsked = 0;
	var ourClick = false;

	// Text of a bot answer, without buttons, tools and debug parts.
	function answerText( li ) {
		var p = li.querySelector( '.wp-chatbot-paragraph' ) || li;
		var copy = p.cloneNode( true );
		var drop = copy.querySelectorAll( 'button, [role="button"], .qcld-lead-tools, .qcw-say, .qcld-wpbot-debug, .qcld-chatbot-wildcard, .qcld-chatbot-default, .qcld-like-dislike-icon, .qcld-chat-more, [data-qcld-menu], .wp-chatbot-agent, .wp-chatbot-timestamp, .wp-chatbot-avatar, script, style' );
		for ( var i = 0; i < drop.length; i++ ) {
			drop[ i ].parentNode.removeChild( drop[ i ] );
		}
		// Block elements end a sentence.
		var blocks = copy.querySelectorAll( 'p, li, br, h1, h2, h3, h4, div' );
		for ( var b = 0; b < blocks.length; b++ ) {
			blocks[ b ].appendChild( document.createTextNode( '\n' ) );
		}
		return String( copy.textContent || '' );
	}
	function isBotAnswer( li ) {
		// Not button rows or the lead capture's own prompts ("Leave your number…").
		return li && 1 === li.nodeType && li.classList.contains( 'wp-chatbot-msg' ) && ! li.classList.contains( 'wp-chatbot-msg-buttons' ) && ! li.classList.contains( 'qcld-lead-msg' ) && ! li.querySelector( '.wp-chatbot-comment-loader' ) && ! li.classList.contains( 'qcw-typing' );
	}
	// A reply to the visitor (not the greeting or a notice such as "Carrie has joined").
	function followsVisitor( li ) {
		var prev = li.previousElementSibling;
		while ( prev && prev.classList.contains( 'wp-chatbot-msg' ) ) {
			prev = prev.previousElementSibling;
		}
		return !! ( prev && ( prev.classList.contains( 'wp-chat-user-msg' ) || prev.classList.contains( 'woo-chat-user-msg' ) ) );
	}
	function markSpeaking( li ) {
		if ( speakingLi && speakingLi !== li ) {
			var old = speakingLi.querySelector( '.qcw-say' );
			if ( old ) {
				old.classList.remove( 'is-on' );
				old.setAttribute( 'aria-label', T.readAnswer );
				old.title = T.readAnswer;
			}
		}
		speakingLi = li;
		if ( li ) {
			var btn = li.querySelector( '.qcw-say' );
			if ( btn ) {
				btn.classList.add( 'is-on' );
				btn.setAttribute( 'aria-label', T.stopReading );
				btn.title = T.stopReading;
			}
		}
	}

	// Follow an answer while it streams in: speak each finished sentence, the rest when it settles.
	var followers = [];
	function follow( li ) {
		if ( li.getAttribute( 'data-qcw-read' ) ) {
			return;
		}
		li.setAttribute( 'data-qcw-read', '1' );
		var f = { li: li, said: 0, timer: 0, done: false };
		followers.push( f );
		markSpeaking( li );
		function step( final ) {
			if ( f.done ) {
				return;
			}
			var text = clean( answerText( li ) );
			var upto = text.length;
			if ( ! final ) {
				// Up to the last sentence end that is followed by more text.
				var m;
				var re = /[.!?…]\s+/g;
				upto = -1;
				while ( ( m = re.exec( text ) ) ) {
					upto = m.index + m[ 0 ].length;
				}
			}
			if ( upto > f.said ) {
				enqueue( text.slice( f.said, upto ) );
				f.said = upto;
			}
			if ( final ) {
				f.done = true;
			}
		}
		f.observer = new window.MutationObserver( function () {
			step( false );
			window.clearTimeout( f.timer );
			f.timer = window.setTimeout( function () {
				f.observer.disconnect();
				step( true );
			}, 900 );
		} );
		f.observer.observe( li, { childList: true, subtree: true, characterData: true } );
		step( false );
		f.timer = window.setTimeout( function () {
			f.observer.disconnect();
			step( true );
		}, 900 );
	}

	var forced = 0;
	function shouldRead() {
		// Voice chat reads its answers whatever the Read aloud settings say.
		if ( Date.now() - forced < 120000 ) {
			return true;
		}
		if ( ! readOn() ) {
			return false;
		}
		return 'always' === D.readWhen || Date.now() - voiceAsked < 120000;
	}

	function addSayButton( li ) {
		if ( ! D.read || li.querySelector( '.qcw-say' ) || ! followsVisitor( li ) ) {
			return;
		}
		var text = clean( answerText( li ) );
		if ( text.length < 2 ) {
			return;
		}
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'qcw-say';
		b.setAttribute( 'aria-label', T.readAnswer );
		b.title = T.readAnswer;
		b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9zM16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/></svg>';
		var host = li.querySelector( '.wp-chatbot-paragraph' ) || li;
		host.appendChild( b );
		// The bubble holds the button on its border (voice.css, qcw-has-say).
		if ( host !== li ) {
			host.classList.add( 'qcw-has-say' );
		}
	}

	function onRow( li, fresh ) {
		if ( ! isBotAnswer( li ) ) {
			return;
		}
		addSayButton( li );
		if ( fresh && shouldRead() ) {
			follow( li );
		}
	}

	function watch() {
		if ( ! list || ! window.MutationObserver ) {
			return;
		}
		// Rows already there (history from an earlier page) get a speaker but are not read.
		Array.prototype.forEach.call( list.children, function ( li ) {
			li.setAttribute( 'data-qcw-read', '1' );
			onRow( li, false );
		} );
		new window.MutationObserver( function ( muts ) {
			muts.forEach( function ( m ) {
				var targets = m.target === list ? Array.prototype.slice.call( m.addedNodes ) : [ m.target.closest ? m.target.closest( '#wp-chatbot-messages-container > li' ) : null ];
				targets.forEach( function ( li ) {
					if ( li && 1 === li.nodeType && 'LI' === li.tagName ) {
						onRow( li, ! li.getAttribute( 'data-qcw-read' ) );
					}
				} );
			} );
		} ).observe( list, { childList: true, subtree: true } );
	}

	/* ---------- listening ---------- */

	var listening = null;

	function pickMime() {
		var types = [ 'audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4', 'audio/webm' ];
		for ( var i = 0; i < types.length; i++ ) {
			if ( window.MediaRecorder.isTypeSupported && window.MediaRecorder.isTypeSupported( types[ i ] ) ) {
				return types[ i ];
			}
		}
		return '';
	}

	/**
	 * Listen for one spoken question.
	 *
	 * @param {Object} o onInterim(text), onFinal(text), onLevel(0..1), onError(message), onEnd().
	 * @return {Object} { stop( send ) }
	 */
	function listen( o ) {
		o = o || {};
		if ( listening ) {
			listening.stop( false );
		}
		stop();
		var ctl = { ended: false, heard: false, text: '', interim: '' };
		var started = Date.now();
		var maxMs = ( D.maxDictation || 60 ) * 1000;
		var pauseMs = D.pauseMs || 1200;
		var timers = [];
		var rec = null;
		var media = null;
		var stream = null;
		var ctx = null;
		var chunks = [];

		function end( send ) {
			if ( ctl.ended ) {
				return;
			}
			ctl.ended = true;
			timers.forEach( window.clearInterval );
			try {
				if ( rec ) {
					rec.onend = null;
					rec.stop();
				}
			} catch ( e ) {}
			if ( media && 'inactive' !== media.state ) {
				media.onstop = function () {
					release();
					upload( send );
				};
				media.stop();
			} else {
				release();
				if ( 'server' === mode ) {
					upload( send );
				} else {
					done( send ? ( ctl.text + ' ' + ctl.interim ).trim() : '' );
				}
			}
		}
		function release() {
			if ( stream ) {
				stream.getTracks().forEach( function ( t ) {
					t.stop();
				} );
			}
			if ( ctx && ctx.close ) {
				ctx.close();
			}
		}
		function done( text ) {
			listening = null;
			if ( text ) {
				if ( o.onFinal ) {
					o.onFinal( text );
				}
			} else if ( ctl.wanted && o.onError ) {
				o.onError( T.noSpeech );
			}
			if ( 'listening' === state || 'working' === state ) {
				setState( 'idle' );
			}
			if ( o.onEnd ) {
				o.onEnd();
			}
		}
		function upload( send ) {
			if ( ! send || ! ctl.heard || ! chunks.length ) {
				ctl.wanted = send && ctl.heard;
				return done( '' );
			}
			setState( 'working' );
			var blob = new window.Blob( chunks, { type: media.mimeType || 'audio/webm' } );
			var fd = new window.FormData();
			fd.append( 'audio', blob, 'speech' );
			fd.append( 'seconds', String( ( Date.now() - started ) / 1000 ) );
			fd.append( 'language', language() );
			post( D.rest.stt, fd ).then( function ( j ) {
				ctl.wanted = true;
				done( String( j.text || '' ).trim() );
			} ).catch( function ( e ) {
				var toBrowser = e && 'qcld_wpbot_voice_browser' === e.code && SR;
				if ( toBrowser ) {
					// No AI Settings provider can listen (or its key was refused): the browser listens next time.
					D.stt = 'browser';
				}
				listening = null;
				setState( 'idle' );
				if ( o.onError ) {
					o.onError( toBrowser ? T.noSpeech : e && e.message );
				}
				if ( o.onEnd ) {
					o.onEnd();
				}
			} );
		}
		function heardSomething() {
			ctl.heard = true;
			ctl.last = Date.now();
		}

		var mode = 'server' === D.stt && canRecord ? 'server' : ( SR ? 'browser' : '' );
		if ( ! mode ) {
			if ( o.onError ) {
				o.onError( T.unsupported );
			}
			return { stop: function () {} };
		}
		listening = ctl;
		ctl.stop = end;
		setState( 'listening' );

		// Live words from the browser's recognizer: the question itself in browser mode, a preview while
		// recording for the AI Settings provider.
		if ( SR ) {
			try {
				rec = new SR();
				rec.lang = language();
				rec.interimResults = true;
				rec.continuous = true;
				rec.onresult = function ( ev ) {
					var fin = '';
					var tmp = '';
					for ( var i = 0; i < ev.results.length; i++ ) {
						if ( ev.results[ i ].isFinal ) {
							fin += ev.results[ i ][ 0 ].transcript;
						} else {
							tmp += ev.results[ i ][ 0 ].transcript;
						}
					}
					ctl.text = fin.trim();
					ctl.interim = tmp.trim();
					heardSomething();
					if ( o.onInterim ) {
						o.onInterim( ctl.text, ctl.interim );
					}
				};
				rec.onerror = function ( ev ) {
					if ( 'browser' !== mode ) {
						return;
					}
					if ( 'not-allowed' === ev.error || 'service-not-allowed' === ev.error ) {
						ctl.ended = true;
						listening = null;
						setState( 'idle' );
						if ( o.onError ) {
							o.onError( T.micBlocked );
						}
						if ( o.onEnd ) {
							o.onEnd();
						}
					}
				};
				rec.onend = function () {
					if ( 'browser' === mode && ! ctl.ended ) {
						ctl.wanted = true;
						end( true );
					}
				};
				rec.start();
			} catch ( e ) {
				rec = null;
				if ( 'browser' === mode ) {
					mode = canRecord ? 'server' : '';
				}
			}
		}

		if ( 'server' === mode ) {
			navigator.mediaDevices.getUserMedia( { audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } } ).then( function ( s ) {
				if ( ctl.ended ) {
					s.getTracks().forEach( function ( t ) {
						t.stop();
					} );
					return;
				}
				stream = s;
				var mime = pickMime();
				media = mime ? new window.MediaRecorder( s, { mimeType: mime } ) : new window.MediaRecorder( s );
				media.ondataavailable = function ( ev ) {
					if ( ev.data && ev.data.size ) {
						chunks.push( ev.data );
					}
				};
				media.start( 250 );
				meter( s );
			} ).catch( function () {
				ctl.ended = true;
				listening = null;
				setState( 'idle' );
				if ( rec ) {
					try {
						rec.stop();
					} catch ( e ) {}
				}
				if ( o.onError ) {
					o.onError( T.micBlocked );
				}
				if ( o.onEnd ) {
					o.onEnd();
				}
			} );
		}

		// Level meter and end of speech: speech is a level clearly above the room's noise.
		function meter( s ) {
			var AC = window.AudioContext || window.webkitAudioContext;
			if ( ! AC ) {
				return;
			}
			ctx = new AC();
			var src = ctx.createMediaStreamSource( s );
			var an = ctx.createAnalyser();
			an.fftSize = 1024;
			src.connect( an );
			var buf = new Float32Array( an.fftSize );
			var floor = 0.01;
			timers.push( window.setInterval( function () {
				an.getFloatTimeDomainData( buf );
				var sum = 0;
				for ( var i = 0; i < buf.length; i++ ) {
					sum += buf[ i ] * buf[ i ];
				}
				var rms = Math.sqrt( sum / buf.length );
				// The room's noise: the quietest recent level (it drops at once and creeps back up slowly), so
				// a visitor who starts talking straight away is not taken for background noise.
				floor = Math.max( 0.005, Math.min( rms, floor * 1.02 ) );
				if ( rms > Math.max( 0.02, floor * 3 ) ) {
					heardSomething();
				}
				if ( o.onLevel ) {
					o.onLevel( Math.min( 1, rms * 8 ) );
				}
			}, 60 ) );
		}

		timers.push( window.setInterval( function () {
			var now = Date.now();
			if ( o.onTick ) {
				o.onTick( now - started );
			}
			if ( now - started > maxMs ) {
				ctl.wanted = true;
				end( true );
			} else if ( ctl.heard && now - ctl.last > pauseMs ) {
				ctl.wanted = true;
				end( true );
			} else if ( ! ctl.heard && now - started > 8000 ) {
				ctl.wanted = true;
				end( false );
			}
		}, 150 ) );

		return ctl;
	}

	/* ---------- sending a spoken question ---------- */

	// The AI request of a spoken question carries wpbot_input=voice (Legacy\Ai_Bridge), so the answer is
	// written to be heard. Only requests to admin-ajax.php within a short time after the question.
	var voiceTag = 0;
	function voiceWindow() {
		return Date.now() - voiceTag < 60000;
	}
	function tagAjax() {
		if ( window.jQuery && window.jQuery.ajaxPrefilter ) {
			window.jQuery.ajaxPrefilter( function ( opts ) {
				if ( voiceWindow() && /admin-ajax\.php/.test( opts.url || '' ) && 'string' === typeof opts.data && /(^|&)action=/.test( opts.data ) ) {
					opts.data += '&wpbot_input=voice';
				}
			} );
		}
		if ( window.fetch ) {
			var orig = window.fetch;
			window.fetch = function ( input, init ) {
				try {
					var url = 'string' === typeof input ? input : ( input && input.url ) || '';
					if ( voiceWindow() && init && init.body && /admin-ajax\.php/.test( url ) ) {
						if ( init.body instanceof window.FormData || init.body instanceof window.URLSearchParams ) {
							init.body.append( 'wpbot_input', 'voice' );
						} else if ( 'string' === typeof init.body && /(^|&)action=/.test( init.body ) ) {
							init.body += '&wpbot_input=voice';
						}
					}
				} catch ( e ) {}
				return orig.apply( this, arguments );
			};
		}
	}

	/**
	 * Send a spoken question as a chat message.
	 *
	 * @param {string} text Question.
	 * @param {Object} opts read: false = do not read the answer aloud (realtime voice speaks itself);
	 *                      true = read it even when Read aloud is off (voice chat).
	 * @return {boolean}
	 */
	function submit( text, opts ) {
		opts = opts || {};
		if ( ! editor || ! sendBtn || ! text ) {
			return false;
		}
		editor.value = text;
		editor.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
		voiceTag = Date.now();
		voiceAsked = false === opts.read ? 0 : Date.now();
		forced = true === opts.read ? Date.now() : 0;
		ourClick = true;
		sendBtn.click();
		window.setTimeout( function () {
			ourClick = false;
		}, 300 );
		return true;
	}

	/**
	 * The text of the chatbot's reply to the last question, once it has stopped arriving.
	 *
	 * @param {number} timeout Longest wait in ms.
	 * @return {Promise<string>} '' when nothing came.
	 */
	function waitForAnswer( timeout ) {
		timeout = timeout || 30000;
		var start = list ? list.children.length : 0;
		return new Promise( function ( resolve ) {
			var quiet = 0;
			var began = Date.now();
			var t = window.setInterval( function () {
				var rows = list ? Array.prototype.slice.call( list.children, start ) : [];
				var bots = rows.filter( isBotAnswer );
				var loading = rows.some( function ( li ) {
					return li.querySelector( '.wp-chatbot-comment-loader' ) || li.classList.contains( 'qcw-typing' );
				} );
				var text = bots.map( answerText ).join( '\n' );
				if ( text && ! loading && text === waitForAnswer.last ) {
					quiet += 200;
				} else {
					quiet = 0;
				}
				waitForAnswer.last = text;
				if ( quiet >= 1200 || Date.now() - began > timeout ) {
					window.clearInterval( t );
					resolve( clean( text ) );
				}
			}, 200 );
		} );
	}

	/* ---------- Dictate (the mic in the message box) ---------- */

	function showBar( on ) {
		if ( ! bar ) {
			return;
		}
		bar.hidden = ! on;
	}
	function setMic( on ) {
		if ( ! mic ) {
			return;
		}
		mic.classList.toggle( 'is-on', on );
		mic.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		mic.setAttribute( 'aria-label', on ? T.stop : T.speak );
		mic.title = on ? T.stop : T.speak;
	}
	function dictate() {
		if ( listening ) {
			listening.stop( true );
			return;
		}
		if ( ! vp().seenPrivacy ) {
			var p = vp();
			p.seenPrivacy = 1;
			saveVp( p );
			toast( T.privacy );
		}
		var before = editor ? editor.value.trim() : '';
		var levels = bar ? bar.querySelectorAll( '.qcw-vlv i' ) : [];
		var clock = bar ? bar.querySelector( '.qcw-vclock' ) : null;
		var status = bar ? bar.querySelector( '.qcw-vstatus' ) : null;
		if ( status ) {
			status.textContent = T.listening;
		}
		setMic( true );
		showBar( true );
		listen( {
			onInterim: function ( fin, tmp ) {
				if ( editor ) {
					editor.value = ( before ? before + ' ' : '' ) + ( fin + ' ' + tmp ).trim();
					editor.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
				}
			},
			onLevel: function ( v ) {
				for ( var i = 0; i < levels.length; i++ ) {
					levels[ i ].style.transform = 'scaleY(' + Math.max( 0.15, Math.min( 1, v * ( 0.6 + ( ( i * 7 ) % 5 ) / 6 ) ) ) + ')';
				}
			},
			onTick: function ( ms ) {
				if ( clock ) {
					var s = Math.floor( ms / 1000 );
					clock.textContent = Math.floor( s / 60 ) + ':' + ( '0' + ( s % 60 ) ).slice( -2 );
				}
			},
			onFinal: function ( text ) {
				submit( ( before ? before + ' ' : '' ) + text );
			},
			onError: function ( message ) {
				toast( message );
			},
			onEnd: function () {
				setMic( false );
				showBar( false );
			},
		} );
		document.addEventListener( 'qcw:voice', function onWork( ev ) {
			if ( 'working' === ev.detail.state && status ) {
				status.textContent = T.working;
			}
			if ( 'idle' === ev.detail.state ) {
				document.removeEventListener( 'qcw:voice', onWork );
			}
		} );
	}

	function buildBar() {
		var composer = root.querySelector( '#wp-chatbot-editor-container' );
		if ( ! composer || root.querySelector( '.qcw-vbar' ) ) {
			return;
		}
		bar = document.createElement( 'div' );
		bar.className = 'qcw-vbar';
		bar.hidden = true;
		bar.setAttribute( 'role', 'status' );
		bar.innerHTML = '<span class="qcw-vlv" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span><span class="qcw-vstatus"></span><span class="qcw-vclock">0:00</span><span class="qcw-vhint"></span>';
		bar.querySelector( '.qcw-vhint' ).textContent = T.sendsOnPause;
		composer.parentNode.insertBefore( bar, composer.nextSibling );
	}

	/* ---------- three-dot menu: "Read replies aloud" ---------- */

	function menuItem() {
		if ( ! D.read ) {
			return;
		}
		window.qcwMenuExtras = window.qcwMenuExtras || [];
		window.qcwMenuExtras.push( {
			act: 'voice-read',
			label: T.readReplies,
			icon: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9zM16.5 8.5a5 5 0 0 1 0 7"/></svg>',
			value: function () {
				return readOn() ? T.on : T.off;
			},
		} );
		document.addEventListener( 'qcw:menu', function ( ev ) {
			if ( 'voice-read' === ( ev.detail && ev.detail.act ) ) {
				var p = vp();
				p.read = ! readOn();
				saveVp( p );
				if ( ! p.read ) {
					stop();
				}
			}
		} );
	}

	/* ---------- start ---------- */

	function boot() {
		list = document.getElementById( 'wp-chatbot-messages-container' );
		if ( ! list || list.getAttribute( 'data-qcw-voice' ) ) {
			return;
		}
		list.setAttribute( 'data-qcw-voice', '1' );
		root = document.querySelector( '.qcw' ) || document;
		editor = document.getElementById( 'wp-chatbot-editor' );
		sendBtn = document.getElementById( 'wp-chatbot-send-message' );
		mic = document.getElementById( 'qcw-mic' );
		if ( mic ) {
			if ( ! SR && ! canRecord ) {
				mic.hidden = true;
			} else {
				buildBar();
				mic.addEventListener( 'click', function ( ev ) {
					ev.preventDefault();
					dictate();
				} );
			}
		}
		if ( list ) {
			list.addEventListener( 'click', function ( ev ) {
				var b = ev.target && ev.target.closest ? ev.target.closest( '.qcw-say' ) : null;
				if ( ! b ) {
					return;
				}
				ev.preventDefault();
				var li = b.closest( 'li' );
				if ( speakingLi === li ) {
					stop();
					return;
				}
				stop();
				markSpeaking( li );
				enqueue( answerText( li ) );
			} );
		}
		// A typed question (not ours) ends the "after a spoken question" window.
		if ( sendBtn ) {
			sendBtn.addEventListener( 'click', function () {
				if ( ! ourClick ) {
					voiceAsked = 0;
					stop();
				}
			}, true );
		}
		if ( editor ) {
			editor.addEventListener( 'keydown', function ( ev ) {
				if ( 'Enter' === ev.key && ! ev.shiftKey ) {
					voiceAsked = 0;
					stop();
				}
			}, true );
		}
		document.addEventListener( 'keydown', function ( ev ) {
			if ( 'Escape' === ev.key && ( listening || 'speaking' === state ) ) {
				if ( listening ) {
					listening.stop( false );
				}
				stop();
			}
		} );
		document.addEventListener( 'qcw:close', function () {
			if ( listening ) {
				listening.stop( false );
			}
			stop();
		} );
		watch();
	}

	tagAjax();
	menuItem();
	if ( canSynth ) {
		// Chrome loads its voices late.
		window.speechSynthesis.getVoices();
	}

	window.qcldVoice = {
		data: D,
		listen: listen,
		speak: speak,
		enqueue: enqueue,
		stop: stop,
		submit: submit,
		clean: clean,
		sentences: sentences,
		state: function () {
			return state;
		},
		isListening: function () {
			return !! listening;
		},
		setReadAfterVoice: function () {
			voiceAsked = Date.now();
		},
		waitForAnswer: waitForAnswer,
		toast: toast,
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
	document.addEventListener( 'qcld_wpbot_chat_loaded', boot );
}() );
