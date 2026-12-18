/**
 * The visitor's own language (owner, 16 and 17 December 2026). Loads with the chat window, after the
 * first touch (never before).
 *
 * Order: the visitor's choice in the chat → the language they wrote in → the page's translation
 * (<html lang> in another language than the site's) → the browser's languages → the site's language.
 * Only the 30 languages the server allows (window.qcldVisitorLang.allowed).
 *
 * - Every chat request (admin-ajax.php and the chat's REST routes) carries X-WPBot-Lang.
 * - In another language than the site's, the chat's texts come from GET …/language/{locale} and are
 *   put in place before the conversation starts (the launcher waits for window.qcldWpbotHold).
 * - window.qcldWpbotSetLanguage( locale ) switches later (the language the visitor writes in).
 * - Kept in localStorage with the conversation (no cookie); a new conversation detects again.
 */
( function () {
	'use strict';

	var D = window.qcldVisitorLang || {};
	if ( ! D.on || window.qcldVisitorLangReady ) {
		return;
	}
	window.qcldVisitorLangReady = true;

	var KEY = 'qcld_wpbot_lang';
	var WRITTEN = 'qcld_wpbot_lang_written';
	var allowed = D.allowed || [];
	var site = D.site || 'en_US';
	var ALIASES = { no: 'nb_NO', nn: 'nb_NO', iw: 'he_IL', in: 'id_ID' };
	var current = '';
	var applied = '';

	function base( locale ) {
		return String( locale || '' ).split( /[-_]/ )[ 0 ].toLowerCase();
	}

	function has( locale ) {
		return allowed.indexOf( locale ) !== -1;
	}

	// One of the allowed locales for a tag (de, de-AT, zh-Hant-TW, pt-PT, no), or ''.
	function resolve( tag ) {
		if ( 'string' !== typeof tag || ! tag ) {
			return '';
		}
		var parts = tag.toLowerCase().split( /[-_]/ );
		var lang = parts[ 0 ];
		if ( ! /^[a-z]{2,3}$/.test( lang ) ) {
			return '';
		}
		var region = '';
		var script = '';
		for ( var i = 1; i < parts.length; i++ ) {
			if ( 4 === parts[ i ].length ) {
				script = parts[ i ];
			} else if ( 2 === parts[ i ].length ) {
				region = parts[ i ].toUpperCase();
			}
		}
		if ( ALIASES[ lang ] ) {
			return has( ALIASES[ lang ] ) ? ALIASES[ lang ] : '';
		}
		if ( 'zh' === lang ) {
			var pick = 'hant' === script || /^(TW|HK|MO)$/.test( region ) ? 'zh_TW' : 'zh_CN';
			return has( pick ) ? pick : '';
		}
		if ( region && has( lang + '_' + region ) ) {
			return lang + '_' + region;
		}
		for ( var j = 0; j < allowed.length; j++ ) {
			// The main locale of a language comes first in the list (de_DE before de_AT).
			if ( base( allowed[ j ] ) === lang ) {
				return allowed[ j ];
			}
		}
		return '';
	}

	function stored( key ) {
		try {
			return window.localStorage.getItem( key ) || '';
		} catch ( e ) {
			return '';
		}
	}

	function store( key, value ) {
		try {
			if ( value ) {
				window.localStorage.setItem( key, value );
			} else {
				window.localStorage.removeItem( key );
			}
		} catch ( e ) {}
	}

	function choose() {
		// A conversation in progress keeps its language; a new one detects again.
		var inProgress = !! stored( 'wpwHitory' );
		if ( inProgress && resolve( stored( KEY ) ) ) {
			return resolve( stored( KEY ) );
		}
		store( WRITTEN, '' );
		// The visitor's own choice in the chat (WPBot Pro's language menu).
		var picked = resolve( stored( 'wpbot_visitor_language' ) );
		if ( picked ) {
			return picked;
		}
		// The page's translation (WPML, Polylang, Weglot, TranslatePress set <html lang>).
		var page = resolve( document.documentElement.getAttribute( 'lang' ) || '' );
		if ( page && base( page ) !== base( site ) ) {
			return page;
		}
		var langs = navigator.languages && navigator.languages.length ? navigator.languages : [ navigator.language || '' ];
		for ( var i = 0; i < langs.length; i++ ) {
			var found = resolve( langs[ i ] );
			if ( found ) {
				return found;
			}
		}
		return site;
	}

	/* ---------- every chat request carries the language ---------- */

	function chatUrl( url ) {
		url = String( url || '' );
		if ( /^https?:\/\//i.test( url ) && 0 !== url.indexOf( window.location.origin ) ) {
			return false;
		}
		return /admin-ajax\.php|\/wp-json\/(wpbot|qcld|wpchatbot)|[?&]rest_route=/.test( url );
	}

	function prefilter() {
		var $ = window.jQuery;
		if ( ! $ || ! $.ajaxPrefilter || $.qcldVisitorLang ) {
			return;
		}
		$.qcldVisitorLang = true;
		$.ajaxPrefilter( function ( options, original, xhr ) {
			if ( current && chatUrl( options.url ) ) {
				xhr.setRequestHeader( 'X-WPBot-Lang', current );
			}
		} );
	}

	if ( window.fetch && ! window.fetch.qcldVisitorLang ) {
		var nativeFetch = window.fetch;
		var wrapped = function ( input, init ) {
			try {
				var url = 'string' === typeof input ? input : ( input && input.url ) || '';
				if ( current && chatUrl( url ) ) {
					init = init || {};
					var headers = new window.Headers( init.headers || ( input && input.headers ) || {} );
					headers.set( 'X-WPBot-Lang', current );
					init.headers = headers;
				}
			} catch ( e ) {}
			return nativeFetch.call( this, input, init );
		};
		wrapped.qcldVisitorLang = true;
		window.fetch = wrapped;
	}

	/* ---------- the chat's texts in that language ---------- */

	function setObj( obj, key, value ) {
		if ( ! obj || ! Object.prototype.hasOwnProperty.call( obj, key ) || null === value || undefined === value ) {
			return;
		}
		var before = obj[ key ];
		if ( before && 'object' === typeof before && ! Array.isArray( before ) ) {
			// A text per language (WPBot Pro's language menu): the chat picks its own.
			return;
		}
		if ( Array.isArray( before ) && ! Array.isArray( value ) ) {
			value = [ value ];
		} else if ( 'string' === typeof before && Array.isArray( value ) ) {
			value = value.length ? value[ 0 ] : before;
		}
		if ( '' === value || ( Array.isArray( value ) && ! value.length ) ) {
			return;
		}
		obj[ key ] = value;
	}

	function applyObj( obj, pack ) {
		if ( ! obj || 'object' !== typeof obj ) {
			return;
		}
		Object.keys( pack.texts || {} ).forEach( function ( option ) {
			var value = pack.texts[ option ];
			[ option.replace( /^qlcd_wp_chatbot_/, '' ), option.replace( /^qlcd_wp_/, '' ), option ].forEach( function ( key ) {
				setObj( obj, key, value );
			} );
		} );
		if ( 'string' === typeof pack.start_menu && pack.start_menu ) {
			setObj( obj, 'start_menu', pack.start_menu );
		}
		obj.language = pack.locale;
		if ( Object.prototype.hasOwnProperty.call( obj, 'rtl' ) ) {
			obj.rtl = pack.rtl ? 1 : 0;
		}
	}

	function first( value ) {
		return Array.isArray( value ) ? ( value[ 0 ] || '' ) : ( value || '' );
	}

	function applyWindow( pack ) {
		var texts = pack.texts || {};
		document.querySelectorAll( '#wp-chatbot-ball-container, .qcw' ).forEach( function ( el ) {
			el.setAttribute( 'lang', pack.tag || pack.locale );
			el.setAttribute( 'dir', pack.rtl ? 'rtl' : 'ltr' );
			el.classList.toggle( 'wp-chatbot-rtl', !! pack.rtl );
		} );
		var placeholder = first( texts.qlcd_wp_chatbot_send_a_msg );
		document.querySelectorAll( '#wp-chatbot-editor' ).forEach( function ( el ) {
			if ( placeholder ) {
				el.setAttribute( 'placeholder', placeholder );
			}
		} );
		var name = first( texts.qlcd_wp_chatbot_agent );
		if ( name ) {
			document.querySelectorAll( '.qcw .qcw-name' ).forEach( function ( el ) {
				el.textContent = name;
			} );
		}
		if ( pack.window ) {
			window.qcwStrings = Object.assign( window.qcwStrings || {}, pack.window );
			if ( 'function' === typeof window.qcwSetStrings ) {
				window.qcwSetStrings( pack.window );
			}
		}
		if ( window.qcldVoiceData ) {
			window.qcldVoiceData.language = pack.tag || pack.locale;
		}
	}

	function apply( pack ) {
		if ( ! pack || ! pack.locale || pack.locale !== current ) {
			return;
		}
		applyObj( window.wp_chatbot_obj, pack );
		if ( window.globalwpw && window.globalwpw.settings ) {
			applyObj( window.globalwpw.settings.obj, pack );
		}
		applyWindow( pack );
		applied = pack.locale;
		document.dispatchEvent( new CustomEvent( 'qcld:language', { detail: { locale: pack.locale, rtl: !! pack.rtl } } ) );
	}

	function fetchPack( locale ) {
		return window.fetch( D.rest + encodeURIComponent( locale ), { credentials: 'same-origin' } ).then( function ( r ) {
			return r.ok ? r.json() : null;
		} ).then( apply ).catch( function () {} );
	}

	function use( locale ) {
		current = locale;
		store( KEY, locale );
		window.qcldWpbotLang = locale;
		if ( window.wp_chatbot_obj ) {
			window.wp_chatbot_obj.language = locale;
		}
		if ( base( locale ) === base( site ) && applied === '' ) {
			// The page already carries the site's language: nothing to fetch.
			return Promise.resolve();
		}
		return fetchPack( locale );
	}

	/**
	 * Switch the chat to a language (the language the visitor writes in, or a choice in the chat).
	 *
	 * @param {string} locale    Locale or tag.
	 * @param {boolean} written  It is the language the visitor writes in.
	 * @return {Promise} Done.
	 */
	window.qcldWpbotSetLanguage = function ( locale, written ) {
		var next = resolve( locale );
		if ( ! next || next === current ) {
			return Promise.resolve();
		}
		if ( written ) {
			store( WRITTEN, next );
		}
		return use( next );
	};
	window.qcldWpbotLanguage = function () {
		return current;
	};

	/* ---------- the language the visitor writes in ---------- */

	var WORDS = {
		en: 'the and you is are what how can my do your for to of in it this that with have please would want need',
		es: 'el la los las de que y en un una es por para con no se mi tu como qué cómo quiero tengo puedo hola gracias necesito',
		fr: 'le la les des et est un une que pour pas je vous mon ma avec bonjour merci comment quel quelle besoin voudrais',
		de: 'der die das und ist ich du sie nicht ein eine mit für wie was kann haben bitte danke hallo mein meine möchte brauche',
		it: 'il lo la gli le di che e un una per non sono mi ti come cosa vorrei posso grazie ciao ho bisogno',
		pt: 'o a os as de que e um uma para não com eu você meu minha como quero posso obrigado olá preciso',
		nl: 'de het een en is ik je u niet van voor met wat hoe kan mijn graag dank hallo wil',
		pl: 'i w na nie to jest się że co jak czy mój moja proszę dziękuję cześć jestem chcę',
		tr: 've bir bu için ne nasıl ben sen değil var mı mi lütfen teşekkür merhaba istiyorum',
		id: 'dan yang di ini itu saya anda tidak apa bagaimana untuk dengan bisa terima kasih halo ingin',
		ms: 'dan yang di ini itu saya awak tidak apa bagaimana untuk dengan boleh terima kasih mahu tak',
		sv: 'och att det är en ett jag du inte på för med vad hur kan tack hej vill',
		da: 'og at det er en et jeg du ikke på for med hvad hvordan kan tak hej vil',
		nb: 'og at det er en et jeg du ikke på for med hva hvordan kan takk hei vil',
		fi: 'ja on ei se että minä sinä mitä miten voi kiitos hei olen haluan',
	};
	var LEX = {};
	Object.keys( WORDS ).forEach( function ( lang ) {
		LEX[ lang ] = {};
		WORDS[ lang ].split( ' ' ).forEach( function ( w ) {
			LEX[ lang ][ w ] = 1;
		} );
	} );

	function count( text, re ) {
		var m = text.match( re );
		return m ? m.length : 0;
	}

	// The language of a message, when it is clear ('' otherwise).
	function detect( text ) {
		text = String( text || '' ).trim();
		if ( text.length < 2 ) {
			return '';
		}
		var letters = count( text, /\p{L}/gu ) || 1;
		var scripts = [
			[ /[\u0600-\u06FF]/g, function () {
				return count( text, /[ٹڈڑںےۓ]/g ) ? 'ur' : ( count( text, /[پچژگ]/g ) ? 'fa' : 'ar' );
			} ],
			[ /[\u0590-\u05FF]/g, 'he' ],
			[ /[\u0400-\u04FF]/g, function () {
				return count( text, /[їєіґЇЄІҐ]/g ) ? 'uk' : 'ru';
			} ],
			[ /[\u0370-\u03FF]/g, 'el' ],
			[ /[\u0E00-\u0E7F]/g, 'th' ],
			[ /[\u0900-\u097F]/g, 'hi' ],
			[ /[\u0980-\u09FF]/g, 'bn' ],
			[ /[\uAC00-\uD7AF]/g, 'ko' ],
			[ /[\u3040-\u30FF]/g, 'ja' ],
			[ /[\u4E00-\u9FFF]/g, function () {
				return count( text, /[這們個說來時會對還為學國實際點過經應]/g ) ? 'zh-TW' : 'zh-CN';
			} ],
		];
		for ( var i = 0; i < scripts.length; i++ ) {
			var n = count( text, scripts[ i ][ 0 ] );
			if ( n >= 2 && n / letters >= 0.5 ) {
				return 'function' === typeof scripts[ i ][ 1 ] ? scripts[ i ][ 1 ]() : scripts[ i ][ 1 ];
			}
		}
		if ( count( text, /[ăâđêôơư]/gi ) >= 2 || count( text, /[ạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]/gi ) >= 2 ) {
			return 'vi';
		}
		var words = text.toLowerCase().match( /[\p{L}']+/gu ) || [];
		if ( words.length < 3 ) {
			return '';
		}
		var scores = {};
		words.forEach( function ( w ) {
			Object.keys( LEX ).forEach( function ( lang ) {
				if ( LEX[ lang ][ w ] ) {
					scores[ lang ] = ( scores[ lang ] || 0 ) + 1;
				}
			} );
		} );
		// Letters that only some of the similar languages use.
		if ( count( text, /[æø]/gi ) ) {
			scores.sv = ( scores.sv || 0 ) - 2;
		}
		if ( count( text, /[äö]/gi ) && ! count( text, /[ü]/gi ) ) {
			scores.da = ( scores.da || 0 ) - 2;
			scores.nb = ( scores.nb || 0 ) - 2;
		}
		var ranked = Object.keys( scores ).sort( function ( a, b ) {
			return scores[ b ] - scores[ a ];
		} );
		var best = ranked[ 0 ];
		if ( ! best || scores[ best ] < 2 || ( ranked[ 1 ] && scores[ ranked[ 1 ] ] >= scores[ best ] ) ) {
			return '';
		}
		return best;
	}
	window.qcldWpbotDetectLanguage = detect;

	function sending() {
		var editor = document.getElementById( 'wp-chatbot-editor' );
		var lang = editor ? detect( editor.value ) : '';
		var next = lang ? resolve( lang ) : '';
		if ( next && next !== current ) {
			// Before the chat's own handler sends it, so this message already carries the new language.
			window.qcldWpbotSetLanguage( next, true );
		}
	}
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key && ! e.shiftKey && e.target && 'wp-chatbot-editor' === e.target.id ) {
			sending();
		}
	}, true );
	document.addEventListener( 'click', function ( e ) {
		if ( e.target && e.target.closest && e.target.closest( '#wp-chatbot-send-message' ) ) {
			sending();
		}
	}, true );

	prefilter();
	document.addEventListener( 'qcld_wpbot_chat_loaded', prefilter );

	var written = resolve( stored( WRITTEN ) );
	var start = written && stored( 'wpwHitory' ) ? written : choose();
	window.qcldWpbotHold = window.qcldWpbotHold || [];
	window.qcldWpbotHold.push( use( start ) );
}() );
