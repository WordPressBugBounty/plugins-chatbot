/**
 * Lead capture in the chat (lead capture plan, step 2), on top of either host's chat script.
 *
 * - One visitor record (localStorage qcld_wpbot_visitor: name, email, source, consent, status,
 *   declinedUntil) decides every ask: a known email or name is never asked again; "No thanks" stops
 *   the bot's own asks for 30 days; at most one bot ask per visit, never during a flow (form, AI
 *   Action, product search, order status, the greeting's own questions).
 * - Asks: after the bot has helped (Nth good answer or a thumbs up), the form before the chat,
 *   "Email me this answer" under long answers, the transcript when the chat closes (and the window
 *   menu's "Email me this chat" in WPBot Free), and a coupon after a thumbs up.
 * - Every address gets the layer 1 checks here (format, typo hint, fakes) and layers 1-2 on the server.
 *
 * Reads the hosts' DOM only (#wp-chatbot-messages-container, li.wp-chatbot-msg, li.wp-chat-user-msg,
 * .qcld-like-dislike-icon), and writes the hosts' own keys (shopper, shopperemail) so their flows skip
 * what is known. Settings and texts: window.qcldLeadData (Leads\Lead_Capture::front_data()).
 */
( function () {
	'use strict';

	var D = window.qcldLeadData;
	if ( ! D || ! D.settings ) {
		return;
	}
	var S = D.settings;
	var T = D.texts || {};
	var KEY = 'qcld_wpbot_visitor';
	var booted = false;

	/* ---------- storage ---------- */

	function lsGet( k ) {
		try {
			return window.localStorage.getItem( k );
		} catch ( e ) {
			return null;
		}
	}
	function lsSet( k, v ) {
		try {
			window.localStorage.setItem( k, v );
		} catch ( e ) {}
	}
	function ssGet( k ) {
		try {
			return window.sessionStorage.getItem( k );
		} catch ( e ) {
			return null;
		}
	}
	function ssGetRaw( k ) {
		try {
			return window.sessionStorage.getItem( k );
		} catch ( e ) {
			return '';
		}
	}
	function ssSet( k, v ) {
		try {
			window.sessionStorage.setItem( k, v );
		} catch ( e ) {}
	}
	function setCookie( name, value ) {
		var d = new Date();
		d.setTime( d.getTime() + 365 * 86400000 );
		document.cookie = name + '=' + encodeURIComponent( value ) + ';expires=' + d.toUTCString() + ';path=/';
	}

	/* ---------- the visitor record ---------- */

	function record() {
		var r = {};
		try {
			r = JSON.parse( lsGet( KEY ) || '{}' ) || {};
		} catch ( e ) {
			r = {};
		}
		var legacyEmail = String( lsGet( 'shopperemail' ) || '' );
		if ( ! r.email && isEmailFormat( legacyEmail ) ) {
			r.email = legacyEmail;
			r.source = r.source || 'greeting';
		}
		var legacyName = String( lsGet( 'shopper' ) || '' );
		if ( ! r.name && legacyName && legacyName !== demoName() ) {
			r.name = legacyName;
		}
		if ( D.user && D.user.email && ! r.email ) {
			r.email = D.user.email;
			r.source = 'logged_in';
			r.status = 'verified';
		}
		if ( D.user && D.user.name && ! r.name ) {
			r.name = D.user.name;
			r.nameSource = 'logged_in';
		}
		return r;
	}
	function save( changes ) {
		var r = record();
		for ( var k in changes ) {
			if ( Object.prototype.hasOwnProperty.call( changes, k ) ) {
				r[ k ] = changes[ k ];
			}
		}
		r.updated = Date.now();
		// A logged-in user's account email stays in memory only: it is never written to this browser,
		// so the next person on a shared computer does not inherit it after logout (reviewer, round 2).
		var keep = {};
		for ( var p in r ) {
			if ( Object.prototype.hasOwnProperty.call( r, p ) ) {
				keep[ p ] = r[ p ];
			}
		}
		if ( 'logged_in' === keep.source ) {
			delete keep.email;
			delete keep.status;
			delete keep.source;
		}
		if ( 'logged_in' === keep.nameSource ) {
			delete keep.name;
			delete keep.nameSource;
		}
		lsSet( KEY, JSON.stringify( keep ) );
		// The hosts' own flows read these: they skip what is known (rule 1). Never in a cookie.
		if ( keep.email ) {
			lsSet( 'shopperemail', keep.email );
		}
		document.cookie = 'shopperemail=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
		if ( keep.name ) {
			lsSet( 'shopper', keep.name );
			setCookie( 'shopper', keep.name );
		}
		return r;
	}
	function demoName() {
		var o = window.wp_chatbot_obj || {};
		return String( o.shopper_demo_name || '' );
	}
	function knownEmail() {
		var r = record();
		return isEmailFormat( r.email ) ? r.email : '';
	}
	function declined() {
		var r = record();
		return r.declinedUntil && Number( r.declinedUntil ) > Date.now();
	}
	function decline() {
		save( { declinedUntil: Date.now() + Math.max( 1, S.declineDays || 30 ) * 86400000 } );
		// The greeting's own email question is not asked again either.
		if ( ! lsGet( 'shopperemail' ) ) {
			lsSet( 'shopperemail', 'no' );
		}
	}
	// Whether the visitor had given (or declined) an email when this visit began: when they had not and
	// now have, the greeting's own email step asked during this visit, which counts as its ask too.
	if ( null === ssGetRaw( 'qcld_lead_had_email' ) ) {
		ssSet( 'qcld_lead_had_email', lsGet( 'shopperemail' ) ? '1' : '0' );
	}
	function askedThisVisit() {
		if ( '1' === ssGet( 'qcld_lead_asked' ) ) {
			return true;
		}
		return '0' === ssGet( 'qcld_lead_had_email' ) && !! lsGet( 'shopperemail' );
	}
	function markAsked() {
		ssSet( 'qcld_lead_asked', '1' );
	}

	/* ---------- layer 1 email checks (the server repeats them) ---------- */

	var TYPOS = {
		'gmial.com': 'gmail.com', 'gmai.com': 'gmail.com', 'gmal.com': 'gmail.com', 'gmaill.com': 'gmail.com',
		'gamil.com': 'gmail.com', 'gnail.com': 'gmail.com', 'gmail.co': 'gmail.com', 'gmail.con': 'gmail.com',
		'hotmial.com': 'hotmail.com', 'hotmal.com': 'hotmail.com', 'hotmail.con': 'hotmail.com',
		'yaho.com': 'yahoo.com', 'yahooo.com': 'yahoo.com', 'yahoo.con': 'yahoo.com',
		'outlok.com': 'outlook.com', 'outlook.con': 'outlook.com', 'iclod.com': 'icloud.com', 'icloud.con': 'icloud.com'
	};
	function isEmailFormat( v ) {
		v = String( v || '' ).trim();
		// The rules of WordPress is_email(): long domains such as .marketing pass.
		if ( v.length < 6 || v.indexOf( '@', 1 ) < 0 ) {
			return false;
		}
		var at = v.lastIndexOf( '@' );
		var local = v.slice( 0, at );
		var domain = v.slice( at + 1 );
		if ( ! /^[a-zA-Z0-9!#$%&'*+\/=?^_`{|}~.-]+$/.test( local ) || /\.{2,}/.test( domain ) ) {
			return false;
		}
		var subs = domain.replace( /^\.+|\.+$/g, '' ).split( '.' );
		if ( subs.length < 2 ) {
			return false;
		}
		for ( var i = 0; i < subs.length; i++ ) {
			if ( ! /^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/i.test( subs[ i ] ) ) {
				return false;
			}
		}
		return true;
	}
	function suggestion( v ) {
		v = String( v || '' ).trim().toLowerCase();
		var at = v.lastIndexOf( '@' );
		if ( at < 0 ) {
			return '';
		}
		var domain = v.slice( at + 1 );
		var fixed = TYPOS[ domain ] || ( /\.(con|cmo|ocm|vom)$/.test( domain ) ? domain.replace( /\.(con|cmo|ocm|vom)$/, '.com' ) : '' );
		return fixed ? v.slice( 0, at + 1 ) + fixed : '';
	}
	function masked( email ) {
		var at = email.indexOf( '@' );
		return at > 0 ? email.charAt( 0 ) + '•••' + email.slice( at ) : email;
	}

	/* ---------- server ---------- */

	function post( action, data ) {
		var body = new window.FormData();
		body.append( 'action', action );
		body.append( 'nonce', D.nonce );
		for ( var k in data ) {
			if ( Object.prototype.hasOwnProperty.call( data, k ) ) {
				body.append( k, null == data[ k ] ? '' : data[ k ] );
			}
		}
		return window.fetch( D.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json().catch( function () {
				return { ok: false };
			} );
		} ).catch( function () {
			return { ok: false };
		} );
	}

	/* ---------- the chat ---------- */

	function container() {
		return document.getElementById( 'wp-chatbot-messages-container' );
	}
	// Whether the chat is in the middle of something the visitor must finish (never interrupt it).
	function busy() {
		var c = container();
		if ( ! c || c.querySelector( '.wp-chatbot-comment-loader' ) || c.querySelector( '.qcld-lead-card:not(.qcld-lead-done)' ) ) {
			return true;
		}
		var wild = String( lsGet( 'wildCard' ) || '0' );
		if ( '0' !== wild && '' !== wild && 'null' !== wild ) {
			return true;
		}
		if ( lsGet( 'default_asking_email' ) || lsGet( 'default_asking_phone' ) ) {
			return true;
		}
		var g = window.globalwpw;
		return !! ( g && ( g.is_in_ai_form || g.wpwIsWorking ) );
	}
	function bubble( html, extraClass ) {
		var c = container();
		if ( ! c ) {
			return null;
		}
		var li = document.createElement( 'li' );
		li.className = 'wp-chatbot-msg qcld-lead-msg ' + ( extraClass || '' );
		li.innerHTML = '<div class="wp-chatbot-paragraph qcld-lead-paragraph"></div>';
		li.firstChild.innerHTML = html;
		c.appendChild( li );
		var scroller = c.parentNode;
		if ( scroller && scroller.scrollHeight ) {
			scroller.scrollTop = scroller.scrollHeight;
		}
		return li;
	}
	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( ch ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ ch ];
		} );
	}
	function fmt( text, value ) {
		return String( text || '' ).replace( '%s', value );
	}
	function sessionId() {
		return String( lsGet( 'botsessionid' ) || '' );
	}
	function transcriptHtml() {
		var c = container();
		if ( ! c ) {
			return '';
		}
		var copy = c.cloneNode( true );
		var drop = copy.querySelectorAll( '.qcld-lead-msg, .qcld-wpbot-debug, .wp-chatbot-comment-loader' );
		for ( var i = 0; i < drop.length; i++ ) {
			drop[ i ].parentNode.removeChild( drop[ i ] );
		}
		return copy.innerHTML;
	}

	/* ---------- the email form (shared by every ask) ---------- */

	/**
	 * An inline email form in a card. opts: intro, source, withName, consent, submitLabel, onDone(email),
	 * onDecline(), mailKind (send this instead of saving a lead: answer, transcript, coupon), mailHtml.
	 */
	function emailCard( host, opts ) {
		var card = document.createElement( 'div' );
		card.className = 'qcld-lead-card';
		var nameField = '';
		var labelled = !! opts.labels;
		if ( opts.withName && 'no' !== S.askName ) {
			nameField = '<input type="text" class="qcld-lead-name" autocomplete="name" placeholder="' + esc( labelled ? T.name : ( 'required' === S.askName ? T.name : T.nameOptional ) ) + '" value="' + esc( record().name || '' ) + '"' + ( labelled && 'required' === S.askName ? ' required' : '' ) + '>';
			if ( labelled ) {
				nameField = '<label class="qcld-lead-f"><span>' + esc( 'required' === S.askName ? ( T.nameLabel || T.name ) : ( T.nameOptLabel || T.nameOptional ) ) + '</span>' + nameField + '</label>';
			}
		}
		var consent = '';
		if ( opts.consent && S.consent ) {
			consent = '<label class="qcld-lead-consent"><input type="checkbox" class="qcld-lead-consent-box"> <span>' + esc( T.consent ) + '</span>' +
				( T.privacyUrl ? ' <a href="' + esc( T.privacyUrl ) + '" target="_blank" rel="noopener">' + esc( T.privacy ) + '</a>' : '' ) + '</label>';
		}
		card.innerHTML = ( opts.intro ? '<p class="qcld-lead-intro">' + esc( opts.intro ) + '</p>' : '' ) +
			'<form class="qcld-lead-form" novalidate>' + nameField +
			( labelled ? '<label class="qcld-lead-f"><span>' + esc( T.emailLabel || T.email ) + '</span>' : '' ) +
			'<input type="email" class="qcld-lead-email" autocomplete="email" placeholder="' + esc( T.email ) + '" value="' + esc( knownEmail() ) + '"' + ( labelled ? ' required aria-describedby="qcld-lead-gate-note"' : '' ) + '>' +
			( labelled ? '</label>' : '' ) +
			consent +
			'<p class="qcld-lead-note" role="status" aria-live="polite"' + ( labelled ? ' id="qcld-lead-gate-note"' : '' ) + '></p>' +
			'<div class="qcld-lead-actions"><button type="submit" class="qcld-lead-send">' + esc( opts.submitLabel || T.send ) + '</button>' +
			( opts.onDecline ? '<button type="button" class="qcld-lead-skip">' + esc( T.noThanks ) + '</button>' : '' ) + '</div></form>';
		host.appendChild( card );
		var form = card.querySelector( 'form' );
		var note = card.querySelector( '.qcld-lead-note' );
		var misses = 0;
		var riskyOk = false;
		var code = '';
		function say( text, html, info ) {
			note.innerHTML = html ? text : esc( text );
			note.classList.toggle( 'qcld-lead-info', !! info );
			var field = card.querySelector( '.qcld-lead-email' );
			if ( field && ! info ) {
				// The field shows the problem until the visitor changes it (the form before the chat's design).
				field.classList.toggle( 'qcld-lead-bad', '' !== String( text || '' ) );
				field.setAttribute( 'aria-invalid', '' !== String( text || '' ) ? 'true' : 'false' );
			}
		}
		card.addEventListener( 'input', function ( ev ) {
			if ( ev.target && ev.target.classList && ev.target.classList.contains( 'qcld-lead-email' ) ) {
				ev.target.classList.remove( 'qcld-lead-bad' );
			}
		} );
		function done( email ) {
			card.classList.add( 'qcld-lead-done' );
			form.parentNode.removeChild( form );
			if ( opts.onDone ) {
				opts.onDone( email );
			}
		}
		function miss( text ) {
			misses++;
			// Never more than one retry: a second miss counts as "No thanks" (the chat never loops).
			if ( misses >= 2 && opts.onDecline ) {
				card.classList.add( 'qcld-lead-done' );
				form.parentNode.removeChild( form );
				opts.onDecline( true );
				return;
			}
			say( text );
		}
		if ( card.querySelector( '.qcld-lead-skip' ) ) {
			card.querySelector( '.qcld-lead-skip' ).addEventListener( 'click', function () {
				card.classList.add( 'qcld-lead-done' );
				form.parentNode.removeChild( form );
				opts.onDecline( false );
			} );
		}
		form.addEventListener( 'submit', function ( ev ) {
			ev.preventDefault();
			var codeInput = card.querySelector( '.qcld-lead-code' );
			if ( codeInput && card.classList.contains( 'qcld-lead-coding' ) ) {
				// Enter in the code field confirms the code (it used to ask for a new one).
				code = String( codeInput.value || '' ).replace( /\D/g, '' );
			}
			var emailInput = card.querySelector( '.qcld-lead-email' );
			var email = String( emailInput.value || '' ).trim();
			var nameInput = card.querySelector( '.qcld-lead-name' );
			var name = nameInput ? String( nameInput.value || '' ).trim() : '';
			if ( nameInput && 'required' === S.askName && '' === name ) {
				say( T.required );
				nameInput.focus();
				return;
			}
			if ( ! isEmailFormat( email ) ) {
				miss( T.notEmail );
				return;
			}
			var fix = suggestion( email );
			if ( fix && ! card.getAttribute( 'data-kept' ) ) {
				say( esc( fmt( T.didYouMean, fix ) ) + ' <button type="button" class="qcld-lead-fix">' + esc( T.yes ) + '</button> <button type="button" class="qcld-lead-keep">' + esc( T.keepMine ) + '</button>', true );
				note.querySelector( '.qcld-lead-fix' ).addEventListener( 'click', function () {
					emailInput.value = fix;
					say( '' );
				} );
				note.querySelector( '.qcld-lead-keep' ).addEventListener( 'click', function () {
					card.setAttribute( 'data-kept', '1' );
					say( '' );
				} );
				return;
			}
			var consentBox = card.querySelector( '.qcld-lead-consent-box' );
			var send = card.querySelector( '.qcld-lead-send' );
			send.disabled = true;
			var request;
			if ( opts.mailKind ) {
				request = post( 'qcld_wpbot_lead_mail', { kind: opts.mailKind, email: email, name: name || record().name || '', html: opts.mailHtml ? opts.mailHtml() : '', session_id: sessionId(), url: window.location.href, code: code } );
			} else {
				request = post( 'qcld_wpbot_lead_save', { email: email, name: name, source: opts.source, consent: consentBox && consentBox.checked ? '1' : '', code: code, risky_ok: riskyOk ? '1' : '', url: window.location.href, answer: opts.answer || '' } );
			}
			request.then( function ( res ) {
				send.disabled = false;
				res = res || {};
				if ( res.ok ) {
					save( { email: res.email || email, name: name || record().name || '', source: record().source || opts.source || '', status: res.status || record().status || 'valid', consent: consentBox && consentBox.checked ? 'marketing' : ( record().consent || 'contact' ) } );
					done( res.email || email );
					return;
				}
				if ( res.need_code ) {
					if ( code && form.querySelector( '.qcld-lead-code-row' ) ) {
						// A wrong code: say so and keep the same code (a new one would replace it).
						code = '';
						say( res.message || T.error );
						return;
					}
					askCode( email, res.message );
					return;
				}
				if ( 'disposable' === res.reason ) {
					if ( 'coupon' === opts.mailKind ) {
						miss( T.couponNoTemp );
						return;
					}
					if ( riskyOk || 'chat_form' === opts.source ) {
						miss( T.disposable );
						return;
					}
					say( esc( T.disposable ) + ' <button type="button" class="qcld-lead-anyway">' + esc( T.useAnyway ) + '</button>', true );
					note.querySelector( '.qcld-lead-anyway' ).addEventListener( 'click', function () {
						riskyOk = true;
						say( '' );
						send.click();
					} );
					return;
				}
				// The email checking service refused it (invalid, spam trap, do-not-mail...): one more try.
				if ( 'format' === res.reason || 'fake' === res.reason || 'no_mail_server' === res.reason || /^checker/.test( String( res.reason || '' ) ) ) {
					miss( 'format' === res.reason ? T.notEmail : T.noMail );
					return;
				}
				if ( 'limit' === res.reason || 'off' === res.reason ) {
					say( T.error );
					return;
				}
				say( T.error );
			} );
		} );
		function askCode( email, message ) {
			sendCode( email, 'chat_form' === opts.source ? 'chat' : ( opts.mailKind || 'lead' ) ).then( function ( sent ) {
				if ( ! sent.ok ) {
					say( sent.message || T.error );
					return;
				}
				say( message || fmt( T.codeSent, masked( email ) ), false, true );
				card.classList.add( 'qcld-lead-coding' );
				var row = document.createElement( 'div' );
				row.className = 'qcld-lead-code-row';
				row.innerHTML = '<input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="qcld-lead-code" placeholder="' + esc( T.code ) + '" aria-label="' + esc( T.code ) + '"> <button type="button" class="qcld-lead-verify">' + esc( T.verify ) + '</button> <button type="button" class="qcld-lead-resend" disabled>' + esc( T.resend ) + '</button> <button type="button" class="qcld-lead-other">' + esc( T.otherEmail ) + '</button>';
				var old = form.querySelector( '.qcld-lead-code-row' );
				if ( old ) {
					old.parentNode.removeChild( old );
				}
				form.insertBefore( row, note );
				row.querySelector( '.qcld-lead-code' ).focus();
				var resend = row.querySelector( '.qcld-lead-resend' );
				window.setTimeout( function () {
					resend.disabled = false;
				}, 30000 );
				resend.addEventListener( 'click', function () {
					resend.disabled = true;
					askCode( email );
				} );
				row.querySelector( '.qcld-lead-other' ).addEventListener( 'click', function () {
					row.parentNode.removeChild( row );
					card.classList.remove( 'qcld-lead-coding' );
					code = '';
					card.querySelector( '.qcld-lead-email' ).focus();
					say( '' );
				} );
				row.querySelector( '.qcld-lead-verify' ).addEventListener( 'click', function () {
					code = String( row.querySelector( '.qcld-lead-code' ).value || '' ).replace( /\D/g, '' );
					card.querySelector( '.qcld-lead-send' ).click();
				} );
			} );
		}
		return card;
	}
	function sendCode( email, purpose ) {
		return post( 'qcld_wpbot_lead_code', { email: email, 'for': purpose || 'lead' } );
	}

	/* ---------- ask after the bot has helped ---------- */

	function needsEmail() {
		return ! knownEmail() && ! declined() && ! askedThisVisit();
	}
	function askAfterHelp() {
		if ( 'after_help' !== S.askWhen || ! needsEmail() ) {
			return;
		}
		window.setTimeout( function () {
			if ( busy() || ! needsEmail() ) {
				return;
			}
			markAsked();
			var li = bubble( '', 'qcld-lead-ask' );
			if ( ! li ) {
				return;
			}
			emailCard( li.firstChild, {
				intro: T.askAfterHelp,
				source: 'after_help',
				withName: true,
				consent: true,
				onDone: function () {
					li.firstChild.insertAdjacentHTML( 'beforeend', '<p>' + esc( T.thanks ) + '</p>' );
				},
				onDecline: function () {
					decline();
				}
			} );
		}, 1200 );
	}

	/* ---------- good answers ---------- */

	// A bot reply to a visitor's message with some text of its own (not a menu, not one of ours).
	function isGoodAnswer( li ) {
		if ( ! li || ! li.classList || ! li.classList.contains( 'wp-chatbot-msg' ) || li.classList.contains( 'qcld-lead-msg' ) ) {
			return false;
		}
		if ( li.querySelector( '.wp-chatbot-comment-loader' ) ) {
			return false;
		}
		var p = li.querySelector( '.wp-chatbot-paragraph' ) || li;
		var copy = p.cloneNode( true );
		var drop = copy.querySelectorAll( '.qcld-chatbot-wildcard, .qcld-chatbot-default, .qcld-chatbot-suggest-email, .qcld-chatbot-suggest-phone, .qcld-wpbot-debug, button, .qcld-lead-tools' );
		for ( var i = 0; i < drop.length; i++ ) {
			drop[ i ].parentNode.removeChild( drop[ i ] );
		}
		var text = String( copy.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		if ( text.length < 40 ) {
			return false;
		}
		// It follows a visitor message (an answer, not the greeting).
		var prev = li.previousElementSibling;
		while ( prev && prev.classList.contains( 'wp-chatbot-msg' ) ) {
			prev = prev.previousElementSibling;
		}
		return !! ( prev && ( prev.classList.contains( 'wp-chat-user-msg' ) || prev.classList.contains( 'woo-chat-user-msg' ) ) );
	}
	function answerText( li ) {
		var p = li.querySelector( '.wp-chatbot-paragraph' ) || li;
		return String( p.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}
	function onBotMessage( li ) {
		if ( li.getAttribute( 'data-qcld-lead-seen' ) ) {
			return;
		}
		if ( li.querySelector( '.wp-chatbot-comment-loader' ) ) {
			return; // Seen again once the reply replaces the loader.
		}
		li.setAttribute( 'data-qcld-lead-seen', '1' );
		if ( ! isGoodAnswer( li ) ) {
			return;
		}
		var count = Number( ssGet( 'qcld_lead_good' ) || 0 ) + 1;
		ssSet( 'qcld_lead_good', String( count ) );
		if ( S.emailAnswer && answerText( li ).length >= Math.max( 0, S.emailAnswerMin || 0 ) ) {
			addEmailAnswer( li );
		}
		if ( count >= Math.max( 1, S.afterAnswers || 2 ) ) {
			askAfterHelp();
		}
	}

	/* ---------- Email me this answer ---------- */

	function addEmailAnswer( li ) {
		var p = li.querySelector( '.wp-chatbot-paragraph' ) || li;
		if ( p.querySelector( '.qcld-lead-tools' ) ) {
			return;
		}
		var tools = document.createElement( 'div' );
		tools.className = 'qcld-lead-tools';
		tools.innerHTML = '<button type="button" class="qcld-lead-email-answer">' + esc( T.emailAnswer ) + '</button>';
		p.appendChild( tools );
		var html = function () {
			var copy = p.cloneNode( true );
			var drop = copy.querySelectorAll( '.qcld-lead-tools, .qcld-wpbot-debug, .qcld-like-dislike-icon' );
			for ( var i = 0; i < drop.length; i++ ) {
				drop[ i ].parentNode.removeChild( drop[ i ] );
			}
			return copy.innerHTML;
		};
		tools.querySelector( 'button' ).addEventListener( 'click', function () {
			var email = knownEmail();
			if ( email ) {
				sendDirect( tools, 'answer', email, html );
				return;
			}
			tools.innerHTML = '';
			emailCard( tools, {
				source: 'email_answer',
				mailKind: 'answer',
				mailHtml: html,
				onDone: function ( sent ) {
					tools.innerHTML = '<span class="qcld-lead-sent">' + esc( fmt( T.sentTo, masked( sent ) ) ) + '</span>';
				}
			} );
		} );
	}
	// One tap for a known address: "Sent to m•••@example.com · Change".
	function sendDirect( host, kind, email, html, after ) {
		host.innerHTML = '<span class="qcld-lead-sent">…</span>';
		post( 'qcld_wpbot_lead_mail', { kind: kind, email: email, name: record().name || '', html: html ? html() : '', session_id: sessionId(), url: window.location.href } ).then( function ( res ) {
			if ( res && res.need_code ) {
				// The address must be confirmed with a code first: the card asks for it.
				host.innerHTML = '';
				emailCard( host, {
					mailKind: kind,
					mailHtml: html,
					onDone: function ( sent ) {
						host.innerHTML = '<span class="qcld-lead-sent">' + esc( fmt( T.sentTo, masked( sent ) ) ) + '</span>';
						if ( after ) {
							after();
						}
					}
				} );
				var send = host.querySelector( '.qcld-lead-send' );
				if ( send ) {
					send.click();
				}
				return;
			}
			if ( ! res || ! res.ok ) {
				host.innerHTML = '<span class="qcld-lead-sent">' + esc( T.error ) + '</span>';
				return;
			}
			host.innerHTML = '<span class="qcld-lead-sent">' + esc( fmt( T.sentTo, masked( email ) ) ) + '</span> · <button type="button" class="qcld-lead-change">' + esc( T.change ) + '</button>';
			host.querySelector( '.qcld-lead-change' ).addEventListener( 'click', function () {
				host.innerHTML = '';
				emailCard( host, {
					mailKind: kind,
					mailHtml: html,
					onDone: function ( sent ) {
						host.innerHTML = '<span class="qcld-lead-sent">' + esc( fmt( T.sentTo, masked( sent ) ) ) + '</span>';
					}
				} );
			} );
			if ( after ) {
				after();
			}
		} );
	}

	/* ---------- transcript ---------- */

	function visitorMessages() {
		var c = container();
		return c ? c.querySelectorAll( 'li.wp-chat-user-msg, li.woo-chat-user-msg' ).length : 0;
	}
	function offerTranscript( inChat ) {
		var email = knownEmail();
		var place;
		if ( inChat ) {
			var li = bubble( '<p>' + esc( T.transcriptAsk ) + '</p>', 'qcld-lead-transcript' );
			if ( ! li ) {
				return;
			}
			place = li.firstChild;
		} else {
			var old = document.querySelector( '.qcld-lead-pop' );
			if ( old ) {
				old.parentNode.removeChild( old );
			}
			var pop = document.createElement( 'div' );
			pop.className = 'qcld-lead-pop';
			pop.setAttribute( 'role', 'dialog' );
			pop.setAttribute( 'aria-label', T.transcriptAsk );
			pop.innerHTML = '<button type="button" class="qcld-lead-pop-close" aria-label="' + esc( T.noThanks ) + '">×</button><p>' + esc( T.transcriptAsk ) + '</p>';
			document.body.appendChild( pop );
			pop.querySelector( '.qcld-lead-pop-close' ).addEventListener( 'click', function () {
				pop.parentNode.removeChild( pop );
			} );
			place = pop;
		}
		var html = function () {
			return transcriptHtml();
		};
		if ( email ) {
			var row = document.createElement( 'div' );
			row.className = 'qcld-lead-tools';
			row.innerHTML = '<button type="button" class="qcld-lead-send-copy">' + esc( T.sendCopy ) + '</button>';
			place.appendChild( row );
			row.querySelector( 'button' ).addEventListener( 'click', function () {
				sendDirect( row, 'transcript', email, html );
			} );
			return;
		}
		emailCard( place, {
			source: 'transcript',
			mailKind: 'transcript',
			mailHtml: html,
			submitLabel: T.sendCopy,
			onDone: function ( sent ) {
				place.insertAdjacentHTML( 'beforeend', '<p class="qcld-lead-sent">' + esc( fmt( T.sentTo, masked( sent ) ) ) + '</p>' );
			},
			onDecline: function () {
				if ( place.classList.contains( 'qcld-lead-pop' ) && place.parentNode ) {
					place.parentNode.removeChild( place );
				}
			}
		} );
	}
	function onChatClose() {
		if ( ! S.transcript || '1' === ssGet( 'qcld_lead_transcript' ) || visitorMessages() < Math.max( 1, S.transcriptMin || 4 ) ) {
			return;
		}
		ssSet( 'qcld_lead_transcript', '1' );
		offerTranscript( false );
	}

	/* ---------- thumbs up: coupon, or the ask ---------- */

	function onThumb( link ) {
		var icon = link.querySelector( 'i, span' );
		var cls = ( link.className || '' ) + ' ' + ( icon ? icon.className : '' );
		if ( ! /thumbs-o-up|thumbs-up|like(?!.*dis)/i.test( cls ) || /dislike|thumbs-o-down|thumbs-down/i.test( cls ) ) {
			return;
		}
		window.setTimeout( function () {
			if ( S.coupon && '1' !== ssGet( 'qcld_lead_coupon' ) ) {
				ssSet( 'qcld_lead_coupon', '1' );
				offerCoupon();
				return;
			}
			if ( S.afterThumbsUp ) {
				askAfterHelp();
			}
		}, 400 );
	}
	function offerCoupon() {
		if ( 'show' === S.couponDelivery ) {
			// "Show the code" mode: the owner chose to show it, so it is in the page data.
			var code = String( D.couponCode || '' );
			var li = bubble( '<p>' + esc( T.couponShow ) + '</p><p class="qcld-lead-coupon"><code>' + esc( code ) + '</code> <button type="button" class="qcld-lead-copy">' + esc( T.copy ) + '</button></p>', 'qcld-lead-coupon-msg' );
			if ( li ) {
				li.querySelector( '.qcld-lead-copy' ).addEventListener( 'click', function ( ev ) {
					try {
						window.navigator.clipboard.writeText( code );
					} catch ( e ) {}
					ev.target.textContent = T.copied;
				} );
			}
			return;
		}
		var email = knownEmail();
		var li2 = bubble( '<p>' + esc( T.couponEmail ) + '</p>', 'qcld-lead-coupon-msg' );
		if ( ! li2 ) {
			return;
		}
		if ( email ) {
			var row = document.createElement( 'div' );
			row.className = 'qcld-lead-tools';
			li2.firstChild.appendChild( row );
			sendDirect( row, 'coupon', email, null );
			return;
		}
		markAsked(); // The coupon ask is this visit's ask (rule 4).
		emailCard( li2.firstChild, {
			source: 'thumbs_up',
			mailKind: 'coupon',
			onDone: function ( sent ) {
				li2.firstChild.insertAdjacentHTML( 'beforeend', '<p class="qcld-lead-sent">' + esc( fmt( T.couponSent, masked( sent ) ) ) + '</p>' );
			},
			onDecline: function () {}
		} );
	}

	/* ---------- the form before the chat ---------- */

	function formNeeded() {
		return 'before_chat' === S.askWhen && ! knownEmail() && '1' !== ssGet( 'qcld_lead_form_done' ) && ! ( S.formSkip && '1' === ssGet( 'qcld_lead_form_skipped' ) );
	}
	// The form before the chat (owner's design A, 4 December 2026): the window's header and message box
	// stay; the bot asks in its own bubble and the form is a card under it. The message box is greyed
	// until the visitor starts. Colours come from the window's tokens, so every window design matches.
	var lockWatch = null;
	function lockComposer( board, on ) {
		var editor = document.getElementById( 'wp-chatbot-editor' );
		var sendBtn = document.getElementById( 'wp-chatbot-send-message' );
		board.classList.toggle( 'qcld-lead-locked', on );
		if ( lockWatch ) {
			lockWatch.disconnect();
			lockWatch = null;
		}
		if ( editor ) {
			if ( on ) {
				editor.setAttribute( 'data-qcld-ph', editor.getAttribute( 'placeholder' ) || '' );
				editor.setAttribute( 'placeholder', T.formLocked || '' );
				editor.setAttribute( 'readonly', 'readonly' );
				editor.setAttribute( 'aria-disabled', 'true' );
				// The chat sets its own placeholder as it starts: keep "Add your email to start..." until
				// the visitor starts, and give the chat's text back afterwards.
				if ( window.MutationObserver ) {
					lockWatch = new window.MutationObserver( function () {
						var now = editor.getAttribute( 'placeholder' ) || '';
						if ( now !== ( T.formLocked || '' ) ) {
							editor.setAttribute( 'data-qcld-ph', now );
							editor.setAttribute( 'placeholder', T.formLocked || '' );
						}
					} );
					lockWatch.observe( editor, { attributes: true, attributeFilter: [ 'placeholder' ] } );
				}
			} else if ( editor.hasAttribute( 'data-qcld-ph' ) ) {
				editor.setAttribute( 'placeholder', editor.getAttribute( 'data-qcld-ph' ) );
				editor.removeAttribute( 'data-qcld-ph' );
				editor.removeAttribute( 'readonly' );
				editor.removeAttribute( 'aria-disabled' );
			}
		}
		if ( sendBtn ) {
			if ( on ) {
				sendBtn.setAttribute( 'aria-disabled', 'true' );
				sendBtn.setAttribute( 'tabindex', '-1' );
			} else {
				sendBtn.removeAttribute( 'aria-disabled' );
				sendBtn.removeAttribute( 'tabindex' );
			}
		}
	}
	// A window whose accent is the same colour as its bubbles (a white accent, say) would hide the
	// Start chat button: the button then takes the window's text colour instead.
	function contrast( a, b ) {
		function lum( c ) {
			var m = String( c ).match( /[\d.]+/g );
			if ( ! m || m.length < 3 ) {
				return null;
			}
			var v = m.slice( 0, 3 ).map( function ( x ) {
				x = parseFloat( x ) / 255;
				return x <= 0.03928 ? x / 12.92 : Math.pow( ( x + 0.055 ) / 1.055, 2.4 );
			} );
			return 0.2126 * v[ 0 ] + 0.7152 * v[ 1 ] + 0.0722 * v[ 2 ];
		}
		var la = lum( a );
		var lb = lum( b );
		if ( null === la || null === lb ) {
			return 21;
		}
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}
	function checkAccent( gate, card ) {
		var btn = card.querySelector( '.qcld-lead-send' );
		if ( ! btn || ! window.getComputedStyle ) {
			return;
		}
		if ( contrast( window.getComputedStyle( btn ).backgroundColor, window.getComputedStyle( card ).backgroundColor ) < 1.6 ) {
			gate.classList.add( 'qcld-lead-gate-plain' );
		}
	}
	// The look of the form before the chat (owner, 6 December 2026): card (the card in the chat),
	// sheet (a bottom sheet), hello (greets the visitor by name), and three welcome screens that merge
	// with the window's header: pass (a chat pass), departures (a departures board), ticket (calm).
	// Every look uses the same form (fields, consent, checks, code step); colours come from the window.
	var STYLES = [ 'card', 'sheet', 'hello', 'pass', 'departures', 'ticket' ];
	function formStyle() {
		var st = String( S.formStyle || 'card' );
		return -1 !== STYLES.indexOf( st ) ? st : 'card';
	}
	function isWelcome( style ) {
		return 'pass' === style || 'departures' === style || 'ticket' === style;
	}
	function botName( board ) {
		var n = board.querySelector( '.qcw-name' );
		return n ? String( n.textContent || '' ).trim() : '';
	}
	// A pass number that stays the same for this visit.
	function passNo() {
		var no = ssGet( 'qcld_lead_pass_no' );
		if ( ! /^\d{4}$/.test( String( no || '' ) ) ) {
			no = String( 1000 + Math.floor( Math.random() * 9000 ) );
			ssSet( 'qcld_lead_pass_no', no );
		}
		return no;
	}
	function initials( name ) {
		var parts = String( name || '' ).trim().split( /\s+/ ).filter( Boolean );
		return ( parts.length ? parts[ 0 ].charAt( 0 ) + ( parts.length > 1 ? parts[ parts.length - 1 ].charAt( 0 ) : '' ) : '' ).toUpperCase();
	}
	function firstName( name ) {
		return String( name || '' ).trim().split( /\s+/ )[ 0 ] || '';
	}
	// The welcome screens continue the header: its background (colour, gradient or glass) is painted on
	// a backdrop behind the header and the welcome's top part, so they read as one.
	function paintHero( board, hero ) {
		var head = board.querySelector( '.qcw-head' );
		if ( ! head || ! window.getComputedStyle ) {
			return function () {};
		}
		var cs = window.getComputedStyle( head );
		var back = document.createElement( 'div' );
		back.className = 'qcld-lead-backdrop';
		back.setAttribute( 'aria-hidden', 'true' );
		back.style.backgroundColor = cs.backgroundColor;
		back.style.backgroundImage = cs.backgroundImage;
		hero.style.color = cs.color;
		if ( '0px' !== cs.borderBottomWidth && 'none' !== cs.borderBottomStyle ) {
			hero.style.borderBottom = cs.borderBottomWidth + ' ' + cs.borderBottomStyle + ' ' + cs.borderBottomColor;
		}
		board.insertBefore( back, board.firstChild );
		board.classList.add( 'qcld-lead-welcome' );
		function size() {
			var top = board.getBoundingClientRect().top;
			back.style.height = Math.max( 0, Math.round( hero.getBoundingClientRect().bottom - top ) ) + 'px';
		}
		size();
		var ro = window.ResizeObserver ? new window.ResizeObserver( size ) : null;
		if ( ro ) {
			ro.observe( hero );
			ro.observe( head );
		}
		window.addEventListener( 'resize', size );
		var gate = hero.parentNode;
		if ( gate ) {
			gate.addEventListener( 'scroll', size, { passive: true } );
		}
		// The window opens with an animation: measure again once it has settled.
		window.setTimeout( size, 350 );
		return function () {
			if ( ro ) {
				ro.disconnect();
			}
			window.removeEventListener( 'resize', size );
			board.classList.remove( 'qcld-lead-welcome' );
			if ( back.parentNode ) {
				back.parentNode.removeChild( back );
			}
		};
	}
	// The start menu's first items, as topics the visitor can pick ("Popular destinations").
	function topicChips( host, list, onPick ) {
		var chips = host.querySelector( '.qcld-lead-topics' );
		( list || [] ).forEach( function ( label ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'qcld-lead-topic';
			b.textContent = label;
			b.setAttribute( 'aria-pressed', 'false' );
			b.addEventListener( 'click', function () {
				var on = 'true' !== b.getAttribute( 'aria-pressed' );
				Array.prototype.forEach.call( chips.querySelectorAll( '.qcld-lead-topic' ), function ( o ) {
					o.setAttribute( 'aria-pressed', 'false' );
				} );
				b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				onPick( on ? label : '' );
			} );
			chips.appendChild( b );
		} );
	}
	// After Start chat: run the topic the visitor picked, with the chat's own start menu button.
	function runTopic( label ) {
		if ( ! label ) {
			return;
		}
		var tries = 0;
		var timer = window.setInterval( function () {
			tries++;
			var c = container();
			var spans = c ? c.querySelectorAll( '[data-qcld-menu]' ) : [];
			for ( var i = spans.length - 1; i >= 0; i-- ) {
				if ( String( spans[ i ].textContent || '' ).trim() === label ) {
					window.clearInterval( timer );
					spans[ i ].setAttribute( 'data-qcld-topic-run', '1' );
					spans[ i ].click();
					return;
				}
			}
			if ( tries > 40 ) {
				window.clearInterval( timer );
			}
		}, 200 );
	}
	function showForm() {
		var board = document.getElementById( 'wp-chatbot-board-container' );
		if ( ! board || board.querySelector( '.qcld-lead-gate' ) || ! formNeeded() ) {
			return;
		}
		var style = formStyle();
		var welcome = isWelcome( style );
		var bot = botName( board );
		var no = passNo();
		var topic = '';
		var topics = ( D.topics || [] ).slice( 0, 'departures' === style ? 3 : 4 );
		var ownTitle = String( T.formTitleOwn || '' );
		var ownText = String( T.formTextOwn || '' );
		// Over the conversation only: the header (name, menu, close) stays usable.
		var area = board.querySelector( '.qcw-body' ) || board;
		var avatar = board.querySelector( '.qcw-head .qcw-av img, .qcw-av img' );
		var avatarSrc = avatar ? avatar.getAttribute( 'src' ) : '';
		var gate = document.createElement( 'div' );
		gate.className = 'qcld-lead-gate qcld-lead-s-' + style + ( avatarSrc ? '' : ' qcld-lead-gate-noav' );
		gate.setAttribute( 'role', 'region' );
		gate.setAttribute( 'aria-labelledby', 'qcld-lead-gate-title' );
		gate.setAttribute( 'data-style', style );
		var top = '';
		if ( 'card' === style ) {
			top = '<div class="qcld-lead-gate-ask">' +
				( avatarSrc ? '<span class="qcld-lead-gate-av"><img src="' + esc( avatarSrc ) + '" alt=""></span>' : '' ) +
				'<div class="qcld-lead-gate-bubble"><h3 id="qcld-lead-gate-title">' + esc( T.formTitle ) + '</h3><p>' + esc( T.formText ) + '</p></div></div>';
		} else if ( 'sheet' === style ) {
			top = '<div class="qcld-lead-sheet-dim"></div>';
		} else if ( 'departures' === style ) {
			var rows = topics.map( function ( label, i ) {
				return '<li><span class="qcld-lead-dep-t">' + esc( T.depNow ) + '</span><span class="qcld-lead-dep-n">' + esc( label ) + '</span><span class="qcld-lead-dep-s' + ( 0 === i ? ' qcld-lead-dep-b' : '' ) + '">' + esc( 0 === i ? T.depBoarding : T.depOnTime ) + '</span></li>';
			} ).join( '' );
			top = '<div class="qcld-lead-hero qcld-lead-board"><p class="qcld-lead-gate-no">' + esc( T.depGate ) + '</p>' +
				'<h3 id="qcld-lead-gate-title">' + esc( ownTitle || fmt( T.depTitle, bot || T.site ) ) + '</h3>' +
				( ownText ? '<p class="qcld-lead-hero-text">' + esc( ownText ) + '</p>' : '' ) +
				( rows ? '<ul class="qcld-lead-dep">' + rows + '</ul>' : '' ) +
				( T.formReply ? '<p class="qcld-lead-reply"><i></i>' + esc( T.formReply ) + '</p>' : '' ) + '</div>';
		} else if ( welcome ) {
			var title = ownTitle ? esc( ownTitle ) : esc( T.welcomeHi ) + '<br>' + esc( 'pass' === style ? T.welcomeWhere : T.welcomeHelp );
			var text = ownText || ( 'ticket' === style ? T.welcomeText : '' );
			top = '<div class="qcld-lead-hero"><h3 id="qcld-lead-gate-title">' + title + '</h3>' +
				( text ? '<p class="qcld-lead-hero-text">' + esc( text ) + '</p>' : '' ) +
				( T.formReply ? '<p class="qcld-lead-reply"><i></i>' + esc( T.formReply ) + '</p>' : '' ) + '</div>';
		}
		gate.innerHTML = top + '<div class="qcld-lead-gate-inner"></div>';
		area.appendChild( gate );
		board.classList.add( 'qcld-lead-gated' );
		area.classList.add( 'qcld-lead-gate-host' );
		if ( 'card' !== style && 'hello' !== style ) {
			board.classList.add( 'qcld-lead-nodock' );
		}
		lockComposer( board, true );
		var inner = gate.querySelector( '.qcld-lead-gate-inner' );
		var hero = gate.querySelector( '.qcld-lead-hero' );
		// A design can keep its header to itself (Pro's Island floats it as a capsule): --qcld-lead-hero: none.
		var flat = window.getComputedStyle && 'none' === String( window.getComputedStyle( board ).getPropertyValue( '--qcld-lead-hero' ) ).trim();
		if ( hero && flat ) {
			gate.classList.add( 'qcld-lead-flat' );
		}
		var unpaint = hero && ! flat && 'departures' !== style ? paintHero( board, hero ) : function () {};
		var boardEl = gate.querySelector( '.qcld-lead-board' );
		var gateNo = gate.querySelector( '.qcld-lead-gate-no' );
		if ( boardEl && gateNo && window.getComputedStyle && contrast( window.getComputedStyle( gateNo ).color, window.getComputedStyle( boardEl ).backgroundColor ) < 2 ) {
			boardEl.classList.add( 'qcld-lead-board-plain' );
		}
		function close() {
			unpaint();
			board.classList.remove( 'qcld-lead-gated', 'qcld-lead-nodock' );
			area.classList.remove( 'qcld-lead-gate-host' );
			lockComposer( board, false );
			if ( gate.parentNode ) {
				gate.parentNode.removeChild( gate );
			}
		}
		var labels = {
			card: T.startChat + ' →',
			sheet: T.startChat,
			hello: bot ? fmt( T.helloStart, bot ) : T.startChat,
			pass: T.board + ' →',
			departures: T.printPass + ' →',
			ticket: T.startChat + ' →'
		};
		markAsked(); // The form before the chat is this visit's ask (rule 4).
		var card = emailCard( inner, {
			source: 'chat_form',
			withName: true,
			consent: true,
			labels: true,
			submitLabel: labels[ style ],
			onDone: function ( email ) {
				ssSet( 'qcld_lead_form_done', '1' );
				close();
				// The greeting started behind the form and asked for the name: start it again now that the
				// name and email are known, so it greets by name (rule 2; website session, 30 November).
				if ( window.wpwKits && 'function' === typeof window.wpwKits.restartGreeting ) {
					try {
						window.wpwKits.restartGreeting();
					} catch ( e ) {}
				}
				var name = record().name || '';
				var mail = email || knownEmail();
				var who = [ name, mail ].filter( function ( v ) {
					return '' !== String( v ).trim();
				} ).join( ' · ' );
				var c = container();
				if ( who && c ) {
					var li = document.createElement( 'li' );
					li.className = 'wp-chatbot-msg qcld-lead-msg qcld-lead-who';
					li.setAttribute( 'data-qcld-lead-seen', '1' );
					if ( 'pass' === style || 'departures' === style ) {
						// The pass stays, small, at the top of the chat (owner's mockup, 6 December 2026).
						var now = new Date();
						var hhmm = ( '0' + now.getHours() ).slice( -2 ) + ':' + ( '0' + now.getMinutes() ).slice( -2 );
						li.className += ' qcld-lead-pass-mini';
						li.innerHTML = '<div class="qcld-lead-pass-mini-in"><p class="qcld-lead-pass-brand"><b>' + esc( T.chatPass ) + '</b><span>#' + esc( no ) + '</span></p>' +
							'<p class="qcld-lead-chatting-as">' + esc( who ) + '</p><p class="qcld-lead-pass-when">' + esc( fmt( T.boarded, hhmm ) ) + '</p></div>';
					} else {
						// "Chatting as Ann · ann@shop.com", the first line after Start chat (the owner's mockup).
						li.innerHTML = '<div class="wp-chatbot-paragraph qcld-lead-paragraph"><p class="qcld-lead-chatting-as">' + esc( fmt( T.chattingAs, who ) ) + '</p></div>';
					}
					c.insertBefore( li, c.firstChild );
				}
				runTopic( topic );
				var editor = document.getElementById( 'wp-chatbot-editor' );
				if ( editor ) {
					editor.focus();
				}
			}
		} );
		card.classList.add( 'qcld-lead-gate-card' );
		var form = card.querySelector( 'form' );
		var nameLabel = card.querySelector( '.qcld-lead-name' ) ? card.querySelector( '.qcld-lead-name' ).parentNode : null;
		var emailLabel = card.querySelector( '.qcld-lead-email' ).parentNode;
		var actions = card.querySelector( '.qcld-lead-actions' );
		function prepend( html ) {
			form.insertAdjacentHTML( 'afterbegin', html );
		}
		if ( 'sheet' === style ) {
			prepend( '<span class="qcld-lead-grab" aria-hidden="true"></span><h3 id="qcld-lead-gate-title">' + esc( ownTitle || T.sheetTitle ) + '</h3><p class="qcld-lead-sheet-text">' + esc( ownText || T.sheetText ) + '</p>' );
			var group = document.createElement( 'div' );
			group.className = 'qcld-lead-group';
			form.insertBefore( group, nameLabel || emailLabel );
			if ( nameLabel ) {
				group.appendChild( nameLabel );
			}
			group.appendChild( emailLabel );
		} else if ( 'hello' === style ) {
			prepend( '<span class="qcld-lead-hello-av" aria-hidden="true">' + ( avatarSrc ? '<img src="' + esc( avatarSrc ) + '" alt="">' : '' ) + '<b></b></span>' +
				'<h3 id="qcld-lead-gate-title">' + esc( ownTitle || T.helloTitle ) + '</h3><p class="qcld-lead-hello-text">' + esc( ownText || T.helloText ) + '</p>' );
			emailLabel.insertAdjacentHTML( 'afterend', '<p class="qcld-lead-ok" aria-live="polite"></p>' );
			var helloAv = form.querySelector( '.qcld-lead-hello-av' );
			var helloTitle = form.querySelector( '#qcld-lead-gate-title' );
			var ok = form.querySelector( '.qcld-lead-ok' );
			var react = function () {
				var nm = card.querySelector( '.qcld-lead-name' );
				var typed = nm ? String( nm.value || '' ).trim() : '';
				var ini = initials( typed );
				helloAv.querySelector( 'b' ).textContent = ini;
				helloAv.classList.toggle( 'qcld-lead-has-ini', '' !== ini );
				helloTitle.textContent = typed ? fmt( T.helloNamed, firstName( typed ) ) : ( ownTitle || T.helloTitle );
				var em = card.querySelector( '.qcld-lead-email' );
				var v = em ? String( em.value || '' ).trim() : '';
				var good = isEmailFormat( v ) && ! suggestion( v );
				if ( em ) {
					em.classList.toggle( 'qcld-lead-good', good );
				}
				ok.textContent = good ? T.looksGood : '';
			};
			form.addEventListener( 'input', react );
			react();
		} else if ( 'pass' === style ) {
			prepend( '<p class="qcld-lead-pass-brand"><b>' + esc( T.chatPass ) + '</b><span class="qcld-lead-pass-no">#' + esc( no ) + '</span></p>' );
			emailLabel.insertAdjacentHTML( 'afterend', '<div class="qcld-lead-route"><span><small>' + esc( T.from ) + '</small><b>' + esc( T.you ) + '</b></span><span class="qcld-lead-route-line" aria-hidden="true"></span><span><small>' + esc( T.to ) + '</small><b>' + esc( bot || T.site ) + '</b></span></div>' );
			actions.insertAdjacentHTML( 'afterend', '<span class="qcld-lead-barcode" aria-hidden="true"></span>' );
		} else if ( 'departures' === style ) {
			prepend( '<h3 class="qcld-lead-get-pass">' + esc( T.getPass ) + '</h3>' );
			var row = document.createElement( 'div' );
			row.className = 'qcld-lead-row';
			form.insertBefore( row, emailLabel );
			row.appendChild( emailLabel );
			row.appendChild( actions );
			if ( nameLabel && 'required' !== S.askName ) {
				nameLabel.classList.add( 'qcld-lead-hide' );
				form.insertBefore( nameLabel, row.nextSibling );
				var add = document.createElement( 'button' );
				add.type = 'button';
				add.className = 'qcld-lead-add-name';
				add.textContent = T.addName;
				form.insertBefore( add, nameLabel );
				add.addEventListener( 'click', function () {
					nameLabel.classList.remove( 'qcld-lead-hide' );
					add.parentNode.removeChild( add );
					nameLabel.querySelector( 'input' ).focus();
				} );
			}
		} else if ( 'ticket' === style ) {
			prepend( '<h3 class="qcld-lead-start-conv">' + esc( T.startConversation ) + '</h3>' );
			card.insertAdjacentHTML( 'beforeend', '<span class="qcld-lead-stub" aria-hidden="true"><span>' + esc( T.admitOne ) + ' · #' + esc( no ) + '</span></span>' );
		}
		checkAccent( gate, card );
		if ( welcome && 'departures' !== style && topics.length ) {
			inner.insertAdjacentHTML( 'beforeend', '<div class="qcld-lead-dest"><p class="qcld-lead-dest-label">' + esc( 'pass' === style ? T.destinations : T.topics ) + '</p><div class="qcld-lead-topics"></div></div>' );
			topicChips( inner.querySelector( '.qcld-lead-dest' ), topics, function ( label ) {
				topic = label;
			} );
		}
		if ( S.formSkip ) {
			// "No thanks, just chat" (an option, off by default): the chat opens with no lead saved and
			// nothing sent to the server; the form stays away for the rest of this visit.
			var skipRow = document.createElement( 'p' );
			skipRow.className = 'qcld-lead-skip-row';
			skipRow.innerHTML = '<button type="button" class="qcld-lead-just-chat">' + esc( 'sheet' === style ? T.notNow : T.justChat ) + '</button>';
			if ( welcome ) {
				inner.appendChild( skipRow );
			} else {
				( form || card ).appendChild( skipRow );
			}
			var skip = function () {
				ssSet( 'qcld_lead_form_skipped', '1' );
				close();
				var editor = document.getElementById( 'wp-chatbot-editor' );
				if ( editor ) {
					editor.focus();
				}
			};
			skipRow.querySelector( '.qcld-lead-just-chat' ).addEventListener( 'click', skip );
			if ( 'sheet' === style ) {
				// Swipe the sheet down to skip it, as on a phone.
				var y0 = null;
				card.addEventListener( 'touchstart', function ( ev ) {
					y0 = ev.touches && ev.touches[ 0 ] ? ev.touches[ 0 ].clientY : null;
				}, { passive: true } );
				card.addEventListener( 'touchend', function ( ev ) {
					var t = ev.changedTouches && ev.changedTouches[ 0 ];
					if ( null !== y0 && t && t.clientY - y0 > 70 && ! card.contains( document.activeElement ) ) {
						skip();
					}
					y0 = null;
				}, { passive: true } );
			}
		}
		if ( T.contactUrl ) {
			inner.insertAdjacentHTML( 'beforeend', '<p class="qcld-lead-alt">' + esc( T.preferNot ) + ' <a href="' + esc( T.contactUrl ) + '">' + esc( T.contactUs ) + '</a></p>' );
		}
		var input = gate.querySelector( '.qcld-lead-name:not(.qcld-lead-hide input)' );
		if ( ! input || ( input.closest && input.closest( '.qcld-lead-hide' ) ) ) {
			input = gate.querySelector( '.qcld-lead-email' );
		}
		if ( input ) {
			input.focus();
		}
	}

	/* ---------- exit survey (Pro) ---------- */

	// When the visitor is leaving the page: one question with answer buttons, then "Want us to email
	// you when that changes?". The answer is counted for the results and tags the lead in AI Marketing.
	function exitSurvey() {
		if ( ! S.exitSurvey || ! S.exitAnswers || ! S.exitAnswers.length || '1' === ssGet( 'qcld_lead_exit' ) ) {
			return;
		}
		if ( window.matchMedia && window.matchMedia( '(hover: none)' ).matches ) {
			return; // Phones have no "pointer leaves the page"; never interrupt them.
		}
		document.addEventListener( 'mouseout', function onOut( ev ) {
			if ( ev.relatedTarget || ev.clientY > 0 || '1' === ssGet( 'qcld_lead_exit' ) ) {
				return;
			}
			// Rule 4: at most one ask per visit, and never while the chat is in the middle of something.
			if ( askedThisVisit() || ( container() && busy() ) ) {
				return;
			}
			ssSet( 'qcld_lead_exit', '1' );
			markAsked();
			document.removeEventListener( 'mouseout', onOut );
			showExitSurvey();
		} );
	}
	function showExitSurvey() {
		var old = document.querySelector( '.qcld-lead-pop' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		var pop = document.createElement( 'div' );
		pop.className = 'qcld-lead-pop qcld-lead-exit';
		pop.setAttribute( 'role', 'dialog' );
		pop.setAttribute( 'aria-label', S.exitQuestion );
		var buttons = '';
		for ( var i = 0; i < S.exitAnswers.length; i++ ) {
			buttons += '<button type="button" class="qcld-lead-exit-answer" data-answer="' + esc( S.exitAnswers[ i ] ) + '">' + esc( S.exitAnswers[ i ] ) + '</button> ';
		}
		pop.innerHTML = '<button type="button" class="qcld-lead-pop-close" aria-label="' + esc( T.noThanks ) + '">×</button><p>' + esc( S.exitQuestion ) + '</p><div class="qcld-lead-actions">' + buttons + '</div>';
		document.body.appendChild( pop );
		pop.querySelector( '.qcld-lead-pop-close' ).addEventListener( 'click', function () {
			pop.parentNode.removeChild( pop );
		} );
		var picks = pop.querySelectorAll( '.qcld-lead-exit-answer' );
		for ( var j = 0; j < picks.length; j++ ) {
			picks[ j ].addEventListener( 'click', function ( ev ) {
				var answer = ev.currentTarget.getAttribute( 'data-answer' );
				post( 'qcld_wpbot_lead_exit', { answer: answer } );
				pop.innerHTML = '<button type="button" class="qcld-lead-pop-close" aria-label="' + esc( T.noThanks ) + '">×</button><p>' + esc( S.exitFollowup ) + '</p>';
				pop.querySelector( '.qcld-lead-pop-close' ).addEventListener( 'click', function () {
					pop.parentNode.removeChild( pop );
				} );
				var email = knownEmail();
				if ( email ) {
					post( 'qcld_wpbot_lead_save', { email: email, name: record().name || '', source: 'exit_survey', answer: answer, url: window.location.href } );
					pop.insertAdjacentHTML( 'beforeend', '<p class="qcld-lead-sent">' + esc( T.thanks ) + '</p>' );
					return;
				}
				if ( declined() ) {
					return;
				}
				emailCard( pop, {
					source: 'exit_survey',
					answer: answer,
					consent: true,
					onDone: function () {
						pop.insertAdjacentHTML( 'beforeend', '<p class="qcld-lead-sent">' + esc( T.thanks ) + '</p>' );
					},
					onDecline: function () {
						decline();
						if ( pop.parentNode ) {
							pop.parentNode.removeChild( pop );
						}
					}
				} );
			} );
		}
	}

	/* ---------- boot ---------- */

	function boot() {
		if ( booted ) {
			return;
		}
		var c = container();
		if ( ! c ) {
			return;
		}
		booted = true;
		// Earlier versions stored the account email: forget it once nobody is logged in.
		if ( ! ( D.user && D.user.email ) ) {
			try {
				var stored = JSON.parse( lsGet( KEY ) || '{}' ) || {};
				if ( 'logged_in' === stored.source ) {
					if ( stored.email && stored.email === lsGet( 'shopperemail' ) ) {
						try {
							window.localStorage.removeItem( 'shopperemail' );
						} catch ( e2 ) {}
					}
					delete stored.email;
					delete stored.status;
					delete stored.source;
					lsSet( KEY, JSON.stringify( stored ) );
				}
			} catch ( e ) {}
		}
		// Known details reach the hosts' keys at once (logged-in users are never asked).
		var r = record();
		if ( r.email || r.name ) {
			save( {} );
		}
		var seen = c.querySelectorAll( 'li.wp-chatbot-msg' );
		for ( var i = 0; i < seen.length; i++ ) {
			seen[ i ].setAttribute( 'data-qcld-lead-seen', '1' ); // History restored from an earlier page.
		}
		new window.MutationObserver( function ( list ) {
			for ( var m = 0; m < list.length; m++ ) {
				var target = list[ m ].target;
				var li = target && target.closest ? target.closest( 'li.wp-chatbot-msg' ) : null;
				if ( li ) {
					onBotMessage( li );
				}
				for ( var n = 0; n < list[ m ].addedNodes.length; n++ ) {
					var node = list[ m ].addedNodes[ n ];
					if ( node.nodeType === 1 && node.matches && node.matches( 'li.wp-chatbot-msg' ) ) {
						onBotMessage( node );
					}
				}
			}
		} ).observe( c, { childList: true, subtree: true } );

		document.addEventListener( 'click', function ( ev ) {
			var t = ev.target;
			var thumb = t && t.closest ? t.closest( '.qcld-like-dislike-icon a, .qcld-like-dislike-icon button' ) : null;
			if ( thumb ) {
				onThumb( thumb );
			}
			// WPBot Free has no handler for the window menu's "Email me this chat": answer it here. With
			// "Verify with a code: For every address", WPBot Pro's menu item and GoodBye transcript come
			// here too, because only this flow asks for the code.
			var mustVerify = 'all' === S.verify;
			if ( t && t.id === 'wp-chatbot-email-transcript' && ( typeof window.wpwTree === 'undefined' || mustVerify ) ) {
				if ( mustVerify ) {
					ev.preventDefault();
					ev.stopImmediatePropagation();
				}
				offerTranscript( true );
			}
			var bye = mustVerify && t && t.closest ? t.closest( '.qcld-goodbye-transcript-confirm[data-res="yes"]' ) : null;
			if ( bye ) {
				ev.preventDefault();
				ev.stopImmediatePropagation();
				offerTranscript( true );
			}
			if ( t && t.closest && t.closest( '#wp-chatbot-mobile-close, #wp-chatbot-desktop-close, #wp-chatbot-desktop-close1, .wp-chatbot-start-close' ) ) {
				window.setTimeout( onChatClose, 300 );
			}
		}, true );
		document.addEventListener( 'qcw:close', onChatClose );
		exitSurvey();
		document.addEventListener( 'qcw:open', showForm );
		var board = document.getElementById( 'wp-chatbot-board-container' );
		if ( board && board.classList.contains( 'active-chat-board' ) ) {
			showForm();
		}
	}

	window.qcldLeadCapture = {
		record: record,
		save: save,
		isEmailFormat: isEmailFormat,
		suggestion: suggestion,
		offerTranscript: offerTranscript,
		showExitSurvey: showExitSurvey,
		showForm: showForm
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
	document.addEventListener( 'qcld_wpbot_chat_loaded', boot );
	window.setTimeout( boot, 1500 );
}() );
