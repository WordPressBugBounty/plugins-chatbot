/* AI setup wizard (owner, 4 December 2026): connect an AI service, say what the bot should know, try it. */
(function () {
	'use strict';

	var cfgEl = document.getElementById( 'qcwz-config' );
	var root = document.getElementById( 'qcwz-root' );
	if ( ! cfgEl || ! root ) {
		return;
	}
	var C = JSON.parse( cfgEl.textContent );
	var T = C.text;
	var ORDER = Object.keys( C.providers );

	var S = {
		step: 1,
		provider: C.providers[ C.current ] ? C.current : ORDER[ 0 ],
		key: '',
		keyState: '', // '', checking, ok, error, saved
		keyMsg: '',
		voyage: C.voyage,
		ollama: { url: C.ollama.url || 'http://localhost', port: C.ollama.port || '11434', model: C.ollama.model || 'llama3' },
		model: '',
		budget: C.budget > 0 ? String( C.budget ) : '',
		busy: false,
		error: '',
		sources: C.sources.map( function ( s ) {
			return { id: s.id, label: s.label, count: s.count, on: s.on };
		} ),
		about: C.about,
		aboutLoading: false,
		tone: C.tone,
		scope: C.scope,
		embeds: true,
		read: { text: T.readingStart, pct: 0, done: false },
		chat: [],
		token: '',
		session: 'wizard-' + Math.random().toString( 36 ).slice( 2, 10 ),
		changed: false
	};
	var checkTimer = 0;
	var dialog = null;

	function esc( t ) {
		var d = document.createElement( 'div' );
		d.textContent = t == null ? '' : String( t );
		return d.innerHTML;
	}
	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text ).replace( /%(\d)\$[sd]|%[sd]/g, function ( m, n ) {
			return n ? args[ n - 1 ] : args[ i++ ];
		} );
	}
	function meta() {
		return C.providers[ S.provider ];
	}
	function post( step, data, nonce, action ) {
		var body = new FormData();
		body.append( 'action', action || C.action + '_' + step );
		body.append( 'nonce', nonce || C.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			var v = data[ k ];
			if ( Array.isArray( v ) ) {
				v.forEach( function ( x ) {
					body.append( k + '[]', x );
				} );
			} else {
				body.append( k, v == null ? '' : v );
			}
		} );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}
	function host( action, data ) {
		return post( '', data, C.hostNonce, action );
	}
	function message( res ) {
		var d = res && res.data;
		return ( d && ( d.message || ( typeof d === 'string' ? d : '' ) ) ) || T.failed;
	}

	/* ---------- markup ---------- */

	var X = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';

	function head( title, step ) {
		return '<div class="qcwz-top"><h2 id="qcwz-t">' + esc( title ) + '</h2>' +
			( step ? '<span class="qcwz-step">' + esc( fmt( T.stepOf, step, 2 ) ) + '</span>' : '' ) +
			'<button type="button" class="qcwz-x" data-do="close" aria-label="' + esc( T.close ) + '">' + X + '</button></div>' +
			( step ? '<div class="qcwz-bar" aria-hidden="true"><i class="on"></i><i' + ( step > 1 ? ' class="on"' : '' ) + '></i></div>' : '' );
	}

	function keyPill() {
		if ( 'checking' === S.keyState ) {
			return '<span class="qcwz-pill is-wait" role="status">' + esc( T.checking ) + '</span>';
		}
		if ( 'ok' === S.keyState || 'saved' === S.keyState ) {
			return '<span class="qcwz-pill is-ok" role="status">✓ ' + esc( T.connected ) + '</span>';
		}
		return '';
	}

	function stepConnect() {
		var m = meta();
		var cards = ORDER.map( function ( id ) {
			var p = C.providers[ id ];
			var on = id === S.provider;
			return '<button type="button" role="radio" aria-checked="' + ( on ? 'true' : 'false' ) + '" class="qcwz-card' + ( on ? ' is-on' : '' ) + '" data-provider="' + esc( id ) + '">' +
				( 0 === ORDER.indexOf( id ) ? '<em class="qcwz-tag">' + esc( T.recommended ) + '</em>' : '' ) +
				'<b>' + esc( p.label ) + '</b><span>' + esc( p.hint ) + '</span></button>';
		} ).join( '' );
		var fields;
		if ( 'ollama' === S.provider ) {
			fields = '<div class="qcwz-row3">' +
				'<label><span class="qcwz-k">' + esc( T.ollamaUrl ) + '</span><input class="qcwz-in" data-f="ollama.url" value="' + esc( S.ollama.url ) + '" autocomplete="off"></label>' +
				'<label><span class="qcwz-k">' + esc( T.ollamaPort ) + '</span><input class="qcwz-in" data-f="ollama.port" value="' + esc( S.ollama.port ) + '" inputmode="numeric" autocomplete="off"></label>' +
				'<label><span class="qcwz-k">' + esc( T.ollamaModel ) + '</span><input class="qcwz-in" data-f="ollama.model" value="' + esc( S.ollama.model ) + '" autocomplete="off"></label></div>' +
				'<p class="qcwz-help"><a href="' + esc( m.key_url ) + '" target="_blank" rel="noopener">' + esc( T.getOllama ) + ' ↗</a></p>';
		} else {
			var saved = '' === S.key && m.mask;
			fields = '<div class="qcwz-lrow"><label class="qcwz-k" for="qcwz-key">' + esc( fmt( T.keyLabel, m.label ) ) + '</label>' +
				'<a href="' + esc( m.key_url ) + '" target="_blank" rel="noopener">' + esc( T.getKey ) + ' ↗</a></div>' +
				'<div class="qcwz-field' + ( 'error' === S.keyState ? ' is-bad' : '' ) + '"><input id="qcwz-key" class="qcwz-bare" data-f="key" type="text" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true" data-form-type="other" placeholder="' + esc( saved ? m.mask : m.placeholder ) + '" value="' + esc( S.key ) + '" aria-describedby="qcwz-keyhelp">' + keyPill() + '</div>' +
				'<p class="qcwz-help" id="qcwz-keyhelp">' + esc( 'error' === S.keyState ? S.keyMsg : ( saved ? T.keySaved : T.keyHelp ) ) + '</p>';
			if ( 'claude' === S.provider ) {
				fields += '<label class="qcwz-k" for="qcwz-voyage">' + esc( T.voyageLabel ) + ' <a href="https://dash.voyageai.com/api-keys" target="_blank" rel="noopener">' + esc( T.getKey ) + ' ↗</a></label>' +
					'<div class="qcwz-field"><input id="qcwz-voyage" class="qcwz-bare" data-f="voyage" type="text" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true" placeholder="' + esc( S.voyage || 'pa-...' ) + '" value="' + esc( S.voyage && S.voyage.indexOf( '•' ) !== -1 ? '' : S.voyage ) + '"></div>' +
					'<p class="qcwz-help">' + esc( T.voyageHelp ) + '</p>';
			} else if ( ! m.embeds ) {
				fields += '<p class="qcwz-note">' + esc( T.noEmbedHelp ) + '</p>';
			}
		}
		return head( T.title, 1 ) +
			'<div class="qcwz-body"><h3>' + esc( T.connectH ) + '</h3><p class="qcwz-lead">' + esc( T.connectLead ) + '</p>' +
			'<div class="qcwz-cards" role="radiogroup" aria-label="' + esc( T.connectH ) + '">' + cards + '</div>' + fields +
			'<details class="qcwz-adv"><summary>' + esc( T.advanced ) + '</summary><div class="qcwz-row2">' +
			( 'ollama' === S.provider ? '' : '<label><span class="qcwz-k">' + esc( T.model ) + '</span><input class="qcwz-in" data-f="model" value="' + esc( S.model ) + '" placeholder="' + esc( m.model ) + '" autocomplete="off"><span class="qcwz-help">' + esc( T.modelHelp ) + '</span></label>' ) +
			'<label><span class="qcwz-k">' + esc( T.budget ) + '</span><input class="qcwz-in" data-f="budget" value="' + esc( S.budget ) + '" inputmode="decimal" placeholder="0"><span class="qcwz-help">' + esc( T.budgetHelp ) + '</span></label>' +
			'</div></details>' +
			( S.error ? '<p class="qcwz-err" role="alert">' + esc( S.error ) + '</p>' : '' ) + '</div>' +
			'<div class="qcwz-foot"><button type="button" class="qcwz-btn is-ghost" data-do="later">' + esc( T.notNow ) + '</button><span class="qcwz-sp"></span>' +
			'<button type="button" class="qcwz-btn is-main" data-do="connect"' + ( S.busy || 'checking' === S.keyState ? ' disabled' : '' ) + '>' + esc( S.busy ? T.checking : T.continue ) + '</button></div>';
	}

	function seg( name, value, choices ) {
		return '<div class="qcwz-seg" role="radiogroup">' + Object.keys( choices ).map( function ( id ) {
			var on = id === value;
			return '<button type="button" role="radio" aria-checked="' + ( on ? 'true' : 'false' ) + '" class="' + ( on ? 'is-on' : '' ) + '" data-seg="' + esc( name ) + '" data-v="' + esc( id ) + '">' + esc( choices[ id ] ) + '</button>';
		} ).join( '' ) + '</div>';
	}

	// "Anything" is offered only when it is the saved scope, so the wizard shows it unchanged.
	function scopeChoices() {
		var choices = { site: T.siteOnly, general: T.siteGeneral };
		if ( 'anything' === C.scope ) {
			choices.anything = T.anything;
		}
		return choices;
	}

	function stepKnow() {
		var rows = S.sources.length ? '<div class="qcwz-rows">' + S.sources.map( function ( s, i ) {
			return '<div class="qcwz-src"><button type="button" role="switch" aria-checked="' + ( s.on ? 'true' : 'false' ) + '" class="qcwz-sw" data-src="' + i + '" aria-label="' + esc( s.label ) + '"></button>' +
				'<span>' + esc( s.label ) + '</span><span class="qcwz-n">' + esc( fmt( 1 === s.count ? T.item : T.items, s.count ) ) + '</span></div>';
		} ).join( '' ) + '</div>' : '<p class="qcwz-note">' + esc( T.noSources ) + '</p>';
		return head( T.title, 2 ) +
			'<div class="qcwz-body"><h3>' + esc( T.knowH ) + '</h3><p class="qcwz-lead">' + esc( T.knowLead ) + '</p>' + rows +
			'<label class="qcwz-k" for="qcwz-about">' + esc( T.about ) + '</label>' +
			'<textarea id="qcwz-about" class="qcwz-in qcwz-ta" data-f="about" rows="3" placeholder="' + esc( S.aboutLoading ? T.aboutWriting : T.aboutPh ) + '"' + ( S.aboutLoading ? ' aria-busy="true"' : '' ) + '>' + esc( S.about ) + '</textarea>' +
			'<p class="qcwz-help">' + esc( S.aboutLoading ? T.aboutWriting : T.aboutHelp ) + '</p>' +
			'<div class="qcwz-row2"><div><span class="qcwz-k">' + esc( T.tone ) + '</span>' + seg( 'tone', S.tone, C.tones ) + '</div>' +
			'<div><span class="qcwz-k">' + esc( T.answerFrom ) + '</span>' + seg( 'scope', S.scope, scopeChoices() ) + '</div></div>' +
			( S.error ? '<p class="qcwz-err" role="alert">' + esc( S.error ) + '</p>' : '' ) + '</div>' +
			'<div class="qcwz-foot"><button type="button" class="qcwz-btn" data-do="back">' + esc( T.back ) + '</button><span class="qcwz-sp"></span>' +
			'<button type="button" class="qcwz-btn is-main" data-do="train"' + ( S.busy ? ' disabled' : '' ) + '>' + esc( T.train ) + '</button></div>';
	}

	function stepReady() {
		var chat = '<div class="qcwz-chat"><div class="qcwz-msgs" aria-live="polite">' +
			'<div class="qcwz-b is-bot">' + esc( fmt( T.hello, C.site || '' ) ) + '</div>' +
			S.chat.map( function ( m ) {
				return '<div class="qcwz-b is-' + m.who + '">' + esc( m.text ) + '</div>';
			} ).join( '' ) + '</div>' +
			'<form class="qcwz-ask" data-do="ask"><input class="qcwz-in" name="q" autocomplete="off" placeholder="' + esc( T.askPh ) + '" aria-label="' + esc( T.askPh ) + '"><button type="submit" class="qcwz-btn is-main">' + esc( T.send ) + '</button></form></div>';
		return head( T.readyH, 0 ) +
			'<div class="qcwz-body"><div class="qcwz-done"><div><h3>' + esc( T.tryH ) + '</h3><p class="qcwz-lead">' + esc( T.tryLead ) + '</p>' +
			'<div class="qcwz-prog" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + S.read.pct + '"><i style="width:' + S.read.pct + '%"></i></div>' +
			'<p class="qcwz-help qcwz-readtext" role="status">' + esc( S.read.text ) + '</p>' +
			'<div class="qcwz-train"><b>' + esc( T.trainH ) + '</b><p>' + esc( T.trainText ) + '</p>' +
			'<p class="qcwz-train-links"><a class="qcwz-btn is-small" href="' + esc( C.links.knowledge ) + '">' + esc( T.trainAdd ) + ' →</a>' +
			( C.links.training ? '<a href="' + esc( C.links.training ) + '" target="_blank" rel="noopener">' + esc( T.trainHow ) + ' ↗<span class="screen-reader-text"> ' + esc( T.newTab ) + '</span></a>' : '' ) + '</p></div>' +
			'<ul class="qcwz-next">' +
			'<li>' + esc( T.customize ) + '<a href="' + esc( C.links.design ) + '">' + esc( T.open ) + ' →</a></li>' +
			'<li>' + esc( T.setLimit ) + '<a href="' + esc( C.links.limits ) + '">' + esc( T.set ) + ' →</a></li>' +
			'</ul></div>' + chat + '</div></div>' +
			'<div class="qcwz-foot"><span class="qcwz-sp"></span><button type="button" class="qcwz-btn is-main" data-do="done">' + esc( T.done ) + '</button></div>';
	}

	function render( keepFocus ) {
		var active = document.activeElement;
		var focusSel = keepFocus && active && dialog.contains( active ) ? ( active.id ? '#' + active.id : ( active.getAttribute( 'data-f' ) ? '[data-f="' + active.getAttribute( 'data-f' ) + '"]' : '' ) ) : '';
		var caret = focusSel && typeof active.selectionStart === 'number' ? active.selectionStart : null;
		var adv = dialog.querySelector( '.qcwz-adv' );
		var advOpen = adv ? adv.open : false;
		dialog.innerHTML = '<div class="qcwz-m">' + ( 1 === S.step ? stepConnect() : 2 === S.step ? stepKnow() : stepReady() ) + '</div>';
		var adv2 = dialog.querySelector( '.qcwz-adv' );
		if ( adv2 && advOpen ) {
			adv2.open = true;
		}
		if ( focusSel ) {
			var el = dialog.querySelector( focusSel );
			if ( el ) {
				el.focus();
				if ( null !== caret && el.setSelectionRange ) {
					el.setSelectionRange( caret, caret );
				}
			}
		}
		var msgs = dialog.querySelector( '.qcwz-msgs' );
		if ( msgs ) {
			msgs.scrollTop = msgs.scrollHeight;
		}
	}

	/* ---------- step 1: connect ---------- */

	function keyValue() {
		return 'ollama' === S.provider ? '' : S.key;
	}
	function scheduleCheck() {
		clearTimeout( checkTimer );
		if ( 'ollama' !== S.provider && '' === S.key.trim() ) {
			S.keyState = meta().mask ? 'saved' : '';
			render( true );
			return;
		}
		checkTimer = setTimeout( checkKey, 600 );
	}
	function checkKey() {
		var asked = S.provider + '|' + keyValue() + '|' + S.ollama.url + '|' + S.ollama.port;
		S.keyState = 'checking';
		S.error = '';
		render( true );
		post( 'check', { provider: S.provider, key: keyValue(), model: 'ollama' === S.provider ? S.ollama.model : S.model, url: S.ollama.url, port: S.ollama.port } ).then( function ( res ) {
			if ( asked !== S.provider + '|' + keyValue() + '|' + S.ollama.url + '|' + S.ollama.port ) {
				return; // Changed meanwhile.
			}
			S.keyState = res && res.success ? 'ok' : 'error';
			S.keyMsg = res && res.success ? '' : message( res );
			render( true );
		} ).catch( function () {
			S.keyState = 'error';
			S.keyMsg = T.failed;
			render( true );
		} );
	}
	function connect() {
		if ( 'ollama' !== S.provider && '' === S.key.trim() && ! meta().mask ) {
			S.error = T.pasteKey;
			render();
			return;
		}
		S.busy = true;
		S.error = '';
		render();
		post( 'connect', {
			provider: S.provider,
			key: keyValue(),
			voyage: S.voyage && S.voyage.indexOf( '•' ) === -1 ? S.voyage : '',
			url: S.ollama.url,
			port: S.ollama.port,
			model: 'ollama' === S.provider ? S.ollama.model : S.model,
			budget: S.budget
		} ).then( function ( res ) {
			S.busy = false;
			if ( ! res || ! res.success ) {
				S.error = message( res );
				if ( 'ollama' !== S.provider ) {
					S.keyState = 'error';
					S.keyMsg = S.error;
				}
				render();
				return;
			}
			S.changed = true;
			S.embeds = !! res.data.embeds;
			S.keyState = 'ok';
			S.step = 2;
			render();
			focusFirst();
			if ( ! S.about ) {
				S.aboutLoading = true;
				render();
				post( 'about', {} ).then( function ( r ) {
					S.aboutLoading = false;
					if ( r && r.success && ! S.about ) {
						S.about = r.data.about || '';
					}
					render( true );
				} ).catch( function () {
					S.aboutLoading = false;
					render( true );
				} );
			}
		} ).catch( function () {
			S.busy = false;
			S.error = T.failed;
			render();
		} );
	}

	/* ---------- step 2: knowledge, then reading the site ---------- */

	function train() {
		S.busy = true;
		S.error = '';
		render();
		var chosen = S.sources.filter( function ( s ) {
			return s.on;
		} ).map( function ( s ) {
			return s.id;
		} );
		post( 'knowledge', { sources: chosen, about: S.about, tone: S.tone, scope: S.scope } ).then( function ( res ) {
			S.busy = false;
			if ( ! res || ! res.success ) {
				S.error = message( res );
				render();
				return;
			}
			S.step = 3;
			render();
			focusFirst();
			if ( ! chosen.length || ! S.embeds ) {
				setRead( 100, T.readNone );
				return;
			}
			readSite();
		} ).catch( function () {
			S.busy = false;
			S.error = T.failed;
			render();
		} );
	}

	function setRead( pct, text ) {
		S.read.pct = Math.max( 0, Math.min( 100, Math.round( pct ) ) );
		S.read.text = text;
		var bar = dialog.querySelector( '.qcwz-prog' );
		if ( bar ) {
			bar.setAttribute( 'aria-valuenow', String( S.read.pct ) );
			bar.firstChild.style.width = S.read.pct + '%';
			dialog.querySelector( '.qcwz-readtext' ).textContent = text;
		}
	}

	// WPBot Core's knowledge base: the same background job as "Sync now", carried on by WP-Cron when
	// this window is closed. Sources Core does not read are embedded item by item first.
	function readSite() {
		setRead( 2, T.readingStart );
		host( 'qcld_rag_core_sync', {} ).then( function ( res ) {
			if ( res && res.success && res.data && 'core' === res.data.mode ) {
				var job = res.data.job;
				legacy( true, function ( count ) {
					if ( ! job ) {
						setRead( 100, count ? fmt( T.readDone, count ) : T.readNone );
						return;
					}
					poll( job, Date.now(), 0 );
				} );
			} else if ( res && res.success ) {
				legacy( false, null );
			} else {
				setRead( 100, ( res && typeof res.data === 'string' && res.data ) || T.readFailed );
			}
		} ).catch( function () {
			legacy( false, null );
		} );
	}
	function poll( job, started, failures ) {
		host( 'qcld_rag_core_sync_status', { job: job } ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				setRead( 100, ( res && typeof res.data === 'string' && res.data ) || T.readFailed );
				return;
			}
			var d = res.data;
			var pct = d.read ? ( d.chunks ? 50 + d.ready / d.chunks * 50 : 100 ) : ( d.sync.total ? d.sync.done / d.sync.total * 50 : 3 );
			var total = d.read ? d.items : d.sync.total;
			var done = d.read ? d.items : d.sync.done;
			if ( d.finished ) {
				setRead( 100, fmt( T.readDone, d.items ) );
				return;
			}
			setRead( pct, total ? fmt( T.reading, done, total ) : T.readingStart );
			// Up to five minutes here; the rest goes on in the background.
			if ( Date.now() - started < 5 * 60 * 1000 && dialog.open ) {
				setTimeout( function () {
					poll( job, started, 0 );
				}, 1500 );
			}
		} ).catch( function () {
			if ( failures < 5 && dialog.open ) {
				setTimeout( function () {
					poll( job, started, failures + 1 );
				}, 4000 );
			}
		} );
	}
	// Item by item from this window (before WPBot Core's knowledge base, or the sources it does not read).
	function legacy( only, onDone ) {
		host( 'qcld_rag_get_embed_queue', { legacy_only: only ? 1 : 0 } ).then( function ( res ) {
			var queue = res && res.success && Array.isArray( res.data ) ? res.data : [];
			if ( ! queue.length ) {
				if ( onDone ) {
					onDone( 0 );
				} else {
					setRead( 100, res && res.success ? T.readNone : T.readFailed );
				}
				return;
			}
			if ( ! onDone ) {
				setRead( 1, T.readKeep );
			}
			var i = 0;
			var ok = 0;
			var next = function () {
				if ( i >= queue.length ) {
					if ( onDone ) {
						onDone( ok );
					} else {
						setRead( 100, fmt( T.readDone, ok ) );
					}
					return;
				}
				var item = queue[ i++ ];
				host( 'qcld_rag_process_item', { item_id: item.id, item_type: item.type } ).then( function ( r ) {
					ok += r && r.success ? 1 : 0;
				} ).catch( function () {} ).then( function () {
					if ( ! onDone ) {
						setRead( i / queue.length * 100, T.readKeep );
					}
					next();
				} );
			};
			next();
		} ).catch( function () {
			if ( onDone ) {
				onDone( 0 );
			} else {
				setRead( 100, T.readFailed );
			}
		} );
	}

	/* ---------- ready: a test chat through the real chatbot ---------- */

	function rest( path, body, headers ) {
		var h = { 'Content-Type': 'application/json', 'X-WP-Nonce': C.restNonce };
		Object.keys( headers || {} ).forEach( function ( k ) {
			h[ k ] = headers[ k ];
		} );
		return fetch( C.rest + path, { method: 'POST', credentials: 'same-origin', headers: h, body: JSON.stringify( body || {} ) } ).then( function ( r ) {
			return r.json();
		} );
	}
	function plain( html ) {
		var d = document.createElement( 'div' );
		d.innerHTML = html || '';
		return ( d.textContent || '' ).replace( /\s+\n/g, '\n' ).trim();
	}
	function ask( q ) {
		S.chat.push( { who: 'me', text: q } );
		S.chat.push( { who: 'bot', text: T.thinking } );
		render();
		var thinking = S.chat[ S.chat.length - 1 ];
		var send = function () {
			return rest( 'message', { text: q, session_id: S.session, stream: false, page_url: C.rest }, { 'X-WPBot-Token': S.token } );
		};
		( S.token ? Promise.resolve() : rest( 'token', {} ).then( function ( r ) {
			S.token = r && r.token ? r.token : '';
		} ) ).then( send ).then( function ( r ) {
			// The route answers with the reply itself (source, text, html); older versions wrapped it in reply.
			var reply = r && r.reply ? r.reply : r;
			var text = reply && ( reply.text || plain( reply.html ) );
			thinking.text = text || ( r && r.message ) || T.tryFailed;
			render();
			var input = dialog.querySelector( '.qcwz-ask input' );
			if ( input ) {
				input.focus();
			}
		} ).catch( function () {
			thinking.text = T.tryFailed;
			render();
		} );
	}

	/* ---------- dialog ---------- */

	function focusFirst() {
		var el = dialog.querySelector( '.qcwz-body input:not([type=hidden]), .qcwz-body textarea, .qcwz-body button' );
		if ( 1 === S.step ) {
			el = dialog.querySelector( '.qcwz-card.is-on' ) || el;
		}
		if ( el ) {
			el.focus();
		}
	}
	function open() {
		if ( ! dialog ) {
			dialog = document.createElement( 'dialog' );
			dialog.className = 'qcwz';
			dialog.setAttribute( 'aria-labelledby', 'qcwz-t' );
			// Its colours come from the admin design's tokens: the admin theme's own recolouring stays out.
			dialog.setAttribute( 'data-qa-skip', '' );
			root.appendChild( dialog );
			bind();
		}
		S.step = 1;
		S.key = '';
		S.error = '';
		S.keyState = meta().mask ? 'saved' : '';
		render();
		if ( dialog.showModal ) {
			if ( ! dialog.open ) {
				dialog.showModal();
			}
		} else {
			dialog.setAttribute( 'open', '' );
		}
		focusFirst();
	}
	function close() {
		if ( dialog && dialog.open ) {
			dialog.close();
		}
	}

	function bind() {
		dialog.addEventListener( 'close', function () {
			if ( S.changed ) {
				window.location.reload(); // AI Settings show the new provider, keys and switches.
			}
		} );
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target === dialog ) {
				close(); // The backdrop.
				return;
			}
			var card = e.target.closest( '[data-provider]' );
			if ( card ) {
				S.provider = card.getAttribute( 'data-provider' );
				S.key = '';
				S.model = '';
				S.error = '';
				S.keyState = meta().mask ? 'saved' : '';
				render();
				var picked = dialog.querySelector( '.qcwz-card.is-on' );
				if ( picked ) {
					picked.focus();
				}
				if ( 'ollama' === S.provider ) {
					scheduleCheck();
				}
				return;
			}
			var sw = e.target.closest( '[data-src]' );
			if ( sw ) {
				var s = S.sources[ +sw.getAttribute( 'data-src' ) ];
				s.on = ! s.on;
				sw.setAttribute( 'aria-checked', s.on ? 'true' : 'false' );
				return;
			}
			var sg = e.target.closest( '[data-seg]' );
			if ( sg ) {
				S[ sg.getAttribute( 'data-seg' ) ] = sg.getAttribute( 'data-v' );
				render();
				var again = dialog.querySelector( '[data-seg="' + sg.getAttribute( 'data-seg' ) + '"][data-v="' + sg.getAttribute( 'data-v' ) + '"]' );
				if ( again ) {
					again.focus();
				}
				return;
			}
			var act = e.target.closest( 'button[data-do]' );
			if ( ! act || act.disabled ) {
				return;
			}
			var what = act.getAttribute( 'data-do' );
			if ( 'close' === what || 'done' === what ) {
				close();
			} else if ( 'later' === what ) {
				post( 'later', {} ).catch( function () {} );
				close();
			} else if ( 'connect' === what ) {
				connect();
			} else if ( 'back' === what ) {
				S.step = 1;
				S.error = '';
				render();
				focusFirst();
			} else if ( 'train' === what ) {
				train();
			}
		} );
		dialog.addEventListener( 'input', function ( e ) {
			var f = e.target.getAttribute( 'data-f' );
			if ( ! f ) {
				return;
			}
			if ( 0 === f.indexOf( 'ollama.' ) ) {
				S.ollama[ f.slice( 7 ) ] = e.target.value;
				scheduleCheck();
			} else {
				S[ f ] = e.target.value;
				if ( 'key' === f ) {
					scheduleCheck();
				}
			}
		} );
		dialog.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var input = e.target.querySelector( 'input[name=q]' );
			var q = input ? input.value.trim() : '';
			if ( q ) {
				ask( q );
			}
		} );
		// Arrow keys move between the provider cards (a radio group).
		dialog.addEventListener( 'keydown', function ( e ) {
			var card = e.target.closest && e.target.closest( '[data-provider]' );
			if ( ! card || [ 'ArrowRight', 'ArrowDown', 'ArrowLeft', 'ArrowUp' ].indexOf( e.key ) === -1 ) {
				return;
			}
			e.preventDefault();
			var i = ORDER.indexOf( card.getAttribute( 'data-provider' ) ) + ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ? 1 : -1 );
			var id = ORDER[ ( i + ORDER.length ) % ORDER.length ];
			dialog.querySelector( '[data-provider="' + id + '"]' ).click();
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest && e.target.closest( '#wpbot-trigger-wizard' ) ) {
			e.preventDefault();
			open();
		}
	} );
	if ( C.autoOpen ) {
		open();
	}
}() );
