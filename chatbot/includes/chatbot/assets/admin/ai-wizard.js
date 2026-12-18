/* Setup wizard (owner, 4 and 13 December 2026): pick how the chatbot answers (Off-grid mode or
 * Connect AI), say what the bot should know (AI only), choose the extra tools, try the bot.
 * Owner, 17 December 2026: it starts with the four ways to use WPBot (Live chat only, AI chatbot
 * only, AI chatbot + live chat, Menu-based chatbot + live chat); the AI steps show only for the two
 * AI ways. "Connect AI →" still opens straight on Connect AI. */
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
		step: 'connect' === C.start ? 'mode' : 'way',
		// The four ways come first, except when "Connect AI →" opened the wizard.
		ways: 'connect' !== C.start,
		way: 'connect' === C.start ? '' : ( C.way || '' ),
		mode: 'connect' === C.start ? 'ai' : C.mode,
		tools: C.tools.map( function ( t ) {
			return { id: t.id, label: t.label, help: t.help, on: t.on, needsAi: t.needsAi };
		} ),
		visible: C.visible,
		counts: C.counts,
		readPending: false,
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

	// Off-grid path: 3 steps; Connect AI path: 4.
	function flow() {
		if ( ! S.ways ) {
			return 'ai' === S.mode ? [ 'mode', 'know', 'tools', 'ready' ] : [ 'mode', 'tools', 'ready' ];
		}
		return 'ai' === S.way || 'ai_live' === S.way ? [ 'way', 'mode', 'know', 'tools', 'ready' ] : [ 'way', 'tools', 'ready' ];
	}

	/* ---------- step 1: the four ways to use WPBot (AI chatbot + live chat is recommended) ---------- */
	var WAYS = [ 'live_only', 'ai', 'ai_live', 'menu_live' ];
	function stepWay() {
		var cards = WAYS.map( function ( id ) {
			var on = id === S.way;
			var ai = 'ai' === id || 'ai_live' === id;
			return '<button type="button" role="radio" aria-checked="' + ( on ? 'true' : 'false' ) + '" class="qcwz-mode qcwz-way' + ( on ? ' is-on' : '' ) + '" data-way="' + id + '">' +
				( 'ai_live' === id ? '<em class="qcwz-tag qcwz-rec">' + esc( T.recommended ) + '</em>' : '' ) +
				'<span class="qcwz-mode-h"><b>' + esc( T[ 'way_' + id ] ) + '</b><em class="qcwz-tag' + ( ai ? '' : ' is-ok' ) + '">' + esc( ai ? T.needsKey : T.noKey ) + '</em></span>' +
				'<strong>' + esc( T[ 'way_' + id + 'L' ] ) + '</strong></button>';
		} ).join( '' );
		return head( T.title ) +
			'<div class="qcwz-body"><h3>' + esc( T.wayH ) + '</h3><p class="qcwz-lead">' + esc( T.wayLead ) + '</p>' +
			'<div class="qcwz-modes qcwz-ways" role="radiogroup" aria-label="' + esc( T.wayH ) + '">' + cards + '</div>' +
			( S.error ? '<p class="qcwz-err" role="alert">' + esc( S.error ) + '</p>' : '' ) + '</div>' +
			'<div class="qcwz-foot"><button type="button" class="qcwz-btn is-ghost" data-do="later">' + esc( T.notNow ) + '</button><span class="qcwz-sp"></span>' +
			'<button type="button" class="qcwz-btn is-main" data-do="way"' + ( S.busy || ! S.way ? ' disabled' : '' ) + '>' + esc( T.continue ) + '</button></div>';
	}

	function saveWay() {
		S.busy = true;
		S.error = '';
		render();
		post( 'way', { way: S.way } ).then( function ( res ) {
			S.busy = false;
			if ( ! res || ! res.success ) {
				S.error = message( res );
				render();
				return;
			}
			S.changed = true;
			if ( 'ai' === S.way || 'ai_live' === S.way ) {
				S.mode = 'ai';
				S.step = 'mode';
			} else {
				S.mode = 'live_only' === S.way ? 'live' : 'offgrid';
				S.step = 'tools';
			}
			render();
			focusFirst();
		} ).catch( function () {
			S.busy = false;
			S.error = T.failed;
			render();
		} );
	}
	function head( title ) {
		var steps = flow();
		var n = steps.indexOf( S.step ) + 1;
		var bars = steps.map( function ( id, i ) {
			return '<i' + ( i < n ? ' class="on"' : '' ) + '></i>';
		} ).join( '' );
		return '<div class="qcwz-top"><h2 id="qcwz-t">' + esc( title ) + '</h2>' +
			'<span class="qcwz-step">' + esc( fmt( T.stepOf, n, steps.length ) ) + '</span>' +
			'<button type="button" class="qcwz-x" data-do="close" aria-label="' + esc( T.close ) + '">' + X + '</button></div>' +
			'<div class="qcwz-bar" aria-hidden="true">' + bars + '</div>';
	}
	function countsText( text ) {
		var ready = text === T.readFoot ? C.countsFoot : C.countsText;
		return ready || T.readStarting;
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
		var off = 'offgrid' === S.mode && ! S.ways;
		var modes = S.ways ? '' : '<div class="qcwz-modes" role="radiogroup" aria-label="' + esc( T.modeH ) + '">' +
			'<button type="button" role="radio" aria-checked="' + ( off ? 'true' : 'false' ) + '" class="qcwz-mode' + ( off ? ' is-on' : '' ) + '" data-mode="offgrid">' +
			'<span class="qcwz-mode-h"><b>' + esc( T.offgrid ) + '</b><em class="qcwz-tag is-ok">' + esc( T.worksNow ) + '</em></span>' +
			'<strong>' + esc( T.offgridLine ) + '</strong>' +
			( off ? '<ul><li>' + esc( T.offgrid1 ) + '</li><li>' + esc( T.offgrid2 ) + '</li><li>' + esc( T.offgrid3 ) + '</li></ul>' : '' ) + '</button>' +
			'<button type="button" role="radio" aria-checked="' + ( off ? 'false' : 'true' ) + '" class="qcwz-mode' + ( off ? '' : ' is-on' ) + '" data-mode="ai">' +
			'<span class="qcwz-mode-h"><b>' + esc( T.connectAi ) + '</b></span>' +
			'<strong>' + esc( T.aiLine ) + '</strong>' +
			( off ? '<ul><li>' + esc( T.ai1 ) + '</li><li>' + esc( T.ai2 ) + '</li><li>' + esc( T.ai3 ) + '</li></ul>' : '' ) + '</button></div>';
		if ( off ) {
			return head( T.title ) +
				'<div class="qcwz-body"><h3>' + esc( T.modeH ) + '</h3><p class="qcwz-lead">' + esc( T.modeLead ) + '</p>' + modes +
				'<p class="qcwz-note qcwz-counts">✓ ' + esc( countsText( T.readCounts ) ) + '</p>' +
				( S.error ? '<p class="qcwz-err" role="alert">' + esc( S.error ) + '</p>' : '' ) + '</div>' +
				'<div class="qcwz-foot"><button type="button" class="qcwz-btn is-ghost" data-do="later">' + esc( T.notNow ) + '</button><span class="qcwz-sp"></span>' +
				'<button type="button" class="qcwz-btn is-main" data-do="offgrid"' + ( S.busy ? ' disabled' : '' ) + '>' + esc( T.continue ) + '</button></div>';
		}
		return head( T.title ) +
			'<div class="qcwz-body"><h3>' + esc( T.modeH ) + '</h3><p class="qcwz-lead">' + esc( T.modeLead ) + '</p>' + modes +
			'<span class="qcwz-k">' + esc( T.aiService ) + '</span>' +
			'<div class="qcwz-cards" role="radiogroup" aria-label="' + esc( T.aiService ) + '">' + cards + '</div>' + fields +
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
		return head( T.title ) +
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

	function stepTools() {
		var rows = '<div class="qcwz-src qcwz-tool"><b>' + esc( T.chatbot ) + '</b><span class="qcwz-n">' + esc( T.chatbotHelp ) + '</span><span class="qcwz-on">' + esc( T.alwaysOn ) + '</span></div>' +
			S.tools.map( function ( t, i ) {
				return '<div class="qcwz-src qcwz-tool"><b>' + esc( t.label ) + '</b><span class="qcwz-n">' + esc( t.help ) + '</span>' +
					( t.needsAi && ( 'offgrid' === S.mode || 'live' === S.mode ) ? '<em class="qcwz-tag is-warn">' + esc( T.needsAi ) + '</em>' : '' ) +
					'<button type="button" role="switch" aria-checked="' + ( t.on ? 'true' : 'false' ) + '" class="qcwz-sw" data-tool="' + i + '" aria-label="' + esc( t.label ) + '"></button></div>';
			} ).join( '' );
		return head( T.title ) +
			'<div class="qcwz-body"><h3>' + esc( T.toolsH ) + '</h3><p class="qcwz-lead">' + esc( T.toolsLead ) + '</p>' +
			'<div class="qcwz-rows qcwz-tools">' + rows + '</div><p class="qcwz-help">' + esc( T.toolsFoot ) + '</p>' +
			( S.error ? '<p class="qcwz-err" role="alert">' + esc( S.error ) + '</p>' : '' ) + '</div>' +
			'<div class="qcwz-foot"><button type="button" class="qcwz-btn" data-do="back">' + esc( T.back ) + '</button><span class="qcwz-sp"></span>' +
			'<button type="button" class="qcwz-btn is-main" data-do="tools"' + ( S.busy ? ' disabled' : '' ) + '>' + esc( T.continue ) + '</button></div>';
	}

	function stepReadyOffgrid() {
		var chat = '<div class="qcwz-chat"><div class="qcwz-msgs" aria-live="polite">' +
			'<div class="qcwz-b is-bot">' + esc( fmt( T.hello, C.site || '' ) ) + '</div>' +
			S.chat.map( function ( m ) {
				return '<div class="qcwz-b is-' + m.who + '">' + ( m.html ? m.html : esc( m.text ) ) + '</div>';
			} ).join( '' ) + '</div>' +
			'<form class="qcwz-ask" data-do="ask"><input class="qcwz-in" name="q" autocomplete="off" placeholder="' + esc( T.askPh ) + '" aria-label="' + esc( T.askPh ) + '"><button type="submit" class="qcwz-btn is-main">' + esc( T.send ) + '</button></form></div>';
		return head( T.title ) +
			'<div class="qcwz-body"><h3>' + esc( T.readyOffH ) + '</h3><p class="qcwz-lead">' + esc( T.readyOffLead ) + '</p>' +
			'<div class="qcwz-done">' + chat + '<div>' +
			'<div class="qcwz-src qcwz-show"><b>' + esc( T.showH ) + '</b><button type="button" role="switch" aria-checked="' + ( S.visible ? 'true' : 'false' ) + '" class="qcwz-sw" data-visible="1" aria-label="' + esc( T.showH ) + '"></button></div>' +
			'<p class="qcwz-help">' + esc( T.showHelp ) + '</p>' +
			'<span class="qcwz-k">' + esc( T.nextSteps ) + '</span><ul class="qcwz-next">' +
			'<li><a href="' + esc( C.links.design ) + '">' + esc( T.customize ) + '</a></li>' +
			'<li><a href="' + esc( C.links.faq ) + '">' + esc( T.addFaq ) + '</a></li>' +
			'<li><a href="#" data-do="go-connect">' + esc( T.connectLink ) + '</a></li></ul>' +
			'<p class="qcwz-help qcwz-readtext" role="status">' + esc( countsText( T.readFoot ) ) + '</p>' +
			'</div></div></div>' +
			'<div class="qcwz-foot"><button type="button" class="qcwz-btn" data-do="back">' + esc( T.back ) + '</button><span class="qcwz-sp"></span><button type="button" class="qcwz-btn is-main" data-do="done">' + esc( T.done ) + '</button></div>';
	}

	function stepReadyLive() {
		return head( T.title ) +
			'<div class="qcwz-body"><h3>' + esc( T.readyH ) + '</h3><p class="qcwz-lead">' + esc( T.readyLiveLead ) + '</p>' +
			'<ul class="qcwz-next qcwz-live-next"><li>' + esc( T.readyLive1 ) + '</li><li>' + esc( T.readyLive2 ) + '</li><li>' + esc( T.readyLive3 ) + '</li></ul>' +
			'<p class="qcwz-train-links">' + ( C.liveInbox ? '<a class="qcwz-btn is-small" href="' + esc( C.liveInbox ) + '">' + esc( T.openInbox ) + ' →</a>' : '' ) +
			( C.liveSet ? '<a href="' + esc( C.liveSet ) + '">' + esc( T.liveSettings ) + ' →</a>' : '' ) + '</p>' +
			'<div class="qcwz-src qcwz-show"><b>' + esc( T.showH ) + '</b><button type="button" role="switch" aria-checked="' + ( S.visible ? 'true' : 'false' ) + '" class="qcwz-sw" data-visible="1" aria-label="' + esc( T.showH ) + '"></button></div>' +
			'<p class="qcwz-help">' + esc( T.showHelp ) + '</p></div>' +
			'<div class="qcwz-foot"><button type="button" class="qcwz-btn" data-do="back">' + esc( T.back ) + '</button><span class="qcwz-sp"></span><button type="button" class="qcwz-btn is-main" data-do="done">' + esc( T.done ) + '</button></div>';
	}

	function stepReady() {
		if ( 'live' === S.mode ) {
			return stepReadyLive();
		}
		if ( 'offgrid' === S.mode ) {
			return stepReadyOffgrid();
		}
		var chat = '<div class="qcwz-chat"><div class="qcwz-msgs" aria-live="polite">' +
			'<div class="qcwz-b is-bot">' + esc( fmt( T.hello, C.site || '' ) ) + '</div>' +
			S.chat.map( function ( m ) {
				return '<div class="qcwz-b is-' + m.who + '">' + esc( m.text ) + '</div>';
			} ).join( '' ) + '</div>' +
			'<form class="qcwz-ask" data-do="ask"><input class="qcwz-in" name="q" autocomplete="off" placeholder="' + esc( T.askPh ) + '" aria-label="' + esc( T.askPh ) + '"><button type="submit" class="qcwz-btn is-main">' + esc( T.send ) + '</button></form></div>';
		return head( T.readyH ) +
			'<div class="qcwz-body"><div class="qcwz-done"><div><h3>' + esc( T.tryH ) + '</h3><p class="qcwz-lead">' + esc( T.tryLead ) + '</p>' +
			'<div class="qcwz-prog" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + S.read.pct + '"><i style="width:' + S.read.pct + '%"></i></div>' +
			'<p class="qcwz-help qcwz-readtext" role="status">' + esc( S.read.text ) + '</p>' +
			'<div class="qcwz-train"><b>' + esc( T.trainH ) + '</b><p>' + esc( T.trainText ) + '</p>' +
			'<p class="qcwz-train-links"><a class="qcwz-btn is-small" href="' + esc( C.links.knowledge ) + '">' + esc( T.trainAdd ) + ' →</a>' +
			( C.links.training ? '<a href="' + esc( C.links.training ) + '" target="_blank" rel="noopener">' + esc( T.trainHow ) + ' ↗<span class="screen-reader-text"> ' + esc( T.newTab ) + '</span></a>' : '' ) + '</p></div>' +
			'<div class="qcwz-src qcwz-show"><b>' + esc( T.showH ) + '</b><button type="button" role="switch" aria-checked="' + ( S.visible ? 'true' : 'false' ) + '" class="qcwz-sw" data-visible="1" aria-label="' + esc( T.showH ) + '"></button></div>' +
			'<p class="qcwz-help">' + esc( T.showHelp ) + '</p>' +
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
		var html = 'way' === S.step ? stepWay() : 'mode' === S.step ? stepConnect() : 'know' === S.step ? stepKnow() : 'tools' === S.step ? stepTools() : stepReady();
		dialog.innerHTML = '<div class="qcwz-m">' + html + '</div>';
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
			S.step = 'know';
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

	/* ---------- tools ---------- */

	function saveTools() {
		S.busy = true;
		S.error = '';
		render();
		var on = S.tools.filter( function ( t ) {
			return t.on;
		} ).map( function ( t ) {
			return t.id;
		} );
		post( 'tools', { on: on } ).then( function ( res ) {
			S.busy = false;
			if ( ! res || ! res.success ) {
				S.error = message( res );
				render();
				return;
			}
			S.changed = true;
			S.step = 'ready';
			render();
			focusFirst();
			if ( 'read' === S.readPending ) {
				S.readPending = false;
				readSite();
			} else if ( 'none' === S.readPending ) {
				S.readPending = false;
				setRead( 100, T.readNone );
			} else if ( 'offgrid' === S.mode ) {
				// Off-grid: the keyword index is read in the background (first install started it).
				host( 'qcld_rag_core_sync', {} ).catch( function () {} );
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
			S.step = 'tools';
			S.readPending = chosen.length && S.embeds ? 'read' : 'none';
			render();
			focusFirst();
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
			if ( reply && reply.html && 'offgrid' === reply.source ) {
				// The passage and its Read more link, as visitors see it; buttons are left out here.
				var box = document.createElement( 'div' );
				box.innerHTML = reply.html;
				box.querySelectorAll( '.qcld-wpbot-choices, .qcld-wpbot-handoff, script, style' ).forEach( function ( n ) {
					n.remove();
				} );
				box.querySelectorAll( 'a' ).forEach( function ( a ) {
					a.setAttribute( 'target', '_blank' );
					a.setAttribute( 'rel', 'noopener' );
				} );
				thinking.html = box.innerHTML;
			}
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
		if ( 'mode' === S.step ) {
			el = dialog.querySelector( '.qcwz-mode.is-on' ) || el;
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
		S.step = S.ways ? 'way' : 'mode';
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
			var wayCard = e.target.closest( '[data-way]' );
			if ( wayCard ) {
				S.way = wayCard.getAttribute( 'data-way' );
				S.error = '';
				render();
				var picked = dialog.querySelector( '[data-way="' + S.way + '"]' );
				if ( picked ) {
					picked.focus();
				}
				return;
			}
			var mode = e.target.closest( '[data-mode]' );
			if ( mode ) {
				S.mode = mode.getAttribute( 'data-mode' );
				S.error = '';
				render();
				var chosen = dialog.querySelector( '.qcwz-mode.is-on' );
				if ( chosen ) {
					chosen.focus();
				}
				return;
			}
			var tool = e.target.closest( '[data-tool]' );
			if ( tool ) {
				var t = S.tools[ +tool.getAttribute( 'data-tool' ) ];
				t.on = ! t.on;
				tool.setAttribute( 'aria-checked', t.on ? 'true' : 'false' );
				return;
			}
			var vis = e.target.closest( '[data-visible]' );
			if ( vis ) {
				S.visible = ! S.visible;
				vis.setAttribute( 'aria-checked', S.visible ? 'true' : 'false' );
				post( 'visible', { visible: S.visible ? '1' : '0' } ).catch( function () {} );
				return;
			}
			var go = e.target.closest( '[data-do="go-connect"]' );
			if ( go ) {
				e.preventDefault();
				// From the no-AI ready step to Connect AI: the old two-way flow from here.
				S.ways = false;
				S.way = '';
				S.mode = 'ai';
				S.step = 'mode';
				render();
				focusFirst();
				return;
			}
			var act = e.target.closest( 'button[data-do]' );
			if ( ! act || act.disabled ) {
				return;
			}
			var what = act.getAttribute( 'data-do' );
			if ( 'close' === what ) {
				close();
			} else if ( 'done' === what ) {
				post( 'finish', {} ).catch( function () {} ).then( close );
			} else if ( 'later' === what ) {
				post( 'later', {} ).catch( function () {} );
				close();
			} else if ( 'way' === what ) {
				saveWay();
			} else if ( 'connect' === what ) {
				connect();
			} else if ( 'back' === what ) {
				var steps = flow();
				S.step = steps[ Math.max( 0, steps.indexOf( S.step ) - 1 ) ];
				S.error = '';
				render();
				focusFirst();
			} else if ( 'offgrid' === what ) {
				S.busy = true;
				render();
				post( 'mode', { mode: 'offgrid' } ).then( function ( res ) {
					S.busy = false;
					if ( ! res || ! res.success ) {
						S.error = message( res );
						render();
						return;
					}
					S.changed = true;
					S.step = 'tools';
					render();
					focusFirst();
				} ).catch( function () {
					S.busy = false;
					S.error = T.failed;
					render();
				} );
			} else if ( 'tools' === what ) {
				saveTools();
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
			var modeCard = e.target.closest && e.target.closest( '[data-mode]' );
			if ( modeCard && [ 'ArrowRight', 'ArrowDown', 'ArrowLeft', 'ArrowUp' ].indexOf( e.key ) !== -1 ) {
				e.preventDefault();
				dialog.querySelector( '[data-mode="' + ( 'offgrid' === modeCard.getAttribute( 'data-mode' ) ? 'ai' : 'offgrid' ) + '"]' ).click();
				return;
			}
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
			// The header's "Setup wizard" starts with the four ways again.
			S.ways = true;
			open();
		}
	} );
	if ( C.autoOpen ) {
		open();
		// Opened by ?wpbot-wizard (after activation, "Connect AI →"): a reload must not open it again.
		if ( window.history && window.history.replaceState && /[?&]wpbot-wizard=/.test( window.location.search ) ) {
			window.history.replaceState( null, '', window.location.href.replace( /([?&])wpbot-wizard=[^&#]*&?/, '$1' ).replace( /[?&](#|$)/, '$1' ) );
		}
	}
}() );
