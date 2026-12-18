/**
 * WPBot admin design, Still Water (owner, 7 December 2026): every WPBot page in the theme's shapes.
 *
 * Module screens keep Premium Studio's markup, with boxes of many classes. While Still Water is on
 * (html.qa-still), this script reads each element's real look once and adds a class:
 * - wpb-sw-panel: a box (a border or its own fill, at least 160 x 56 px) becomes a raised panel with
 *   large corners;
 * - wpb-sw-well: a box inside such a panel becomes a pressed well;
 * - wpb-sw-pill: a button or a link drawn as a button becomes a pill;
 * - wpb-sw-pad: a box whose text would touch its edge gets padding;
 * - wpb-sw-chip: a small badge or label with its own fill gets round ends;
 * - wpb-sw-room: a container that clips its boxes (overflow) gets room, so their shadows and corners show;
 * - wpb-sw-stepper: a number setting (a select of whole numbers or a number field) gets − and +;
 * - wpb-sw-roomy, wpb-sw-stack, wpb-sw-row: more padding in a tight panel, a gap under a panel in a
 *   plain flow, a wider gap in a row or grid of boxes.
 * assets/css/still.css draws the classes. Reads all happen before writes, content added later is
 * read too, and the classes go away when the user leaves Still Water.
 */
( function () {
	'use strict';

	var root = document.documentElement;
	// Parts never reshaped, with everything inside them.
	var SKIP_TREE = '#screen-meta, #screen-meta-links, .wpb-band, .wpb-pagehead, .wpb-subnav, .wpb-strip-slot, .wpb-more__menu, .qa-switch, .qa-pick, #wp-chatbot-chat-container, .wp-picker-container, .CodeMirror, .mce-container, [data-qa-skip], [data-wpb-sw-skip], svg';
	// Elements never reshaped themselves (their content may be).
	var SKIP_SELF = 'img, video, canvas, iframe, table, thead, tbody, tfoot, tr, td, th, input, select, textarea, option, label, ul.wpb-subnav__list, .wpb-sw-panel, .wpb-sw-well, .wpb-sw-pill, .wpb-sw-chip';
	var KNOWN = /(^|\s)(wpb-sw-panel|wpb-sw-well|wpb-sw-pill|wpb-sw-pad|wpb-sw-chip|wpb-sw-room|wpb-sw-roomy|wpb-sw-stack|wpb-sw-row|wpb-sw-glass|wpb-sw-tabbar|wpb-sw-tab)(\s|$)/;
	var observer = null;
	var queued = [];
	var timer = 0;

	function on() {
		return root.classList.contains( 'qa-still' ) && document.body && document.body.classList.contains( 'wpbot-design' );
	}

	function alpha( color ) {
		var m = /rgba?\(([^)]+)\)/.exec( color || '' );
		if ( ! m ) {
			return 0;
		}
		var p = m[ 1 ].split( /[\s,/]+/ ).filter( Boolean );
		return p.length > 3 ? parseFloat( p[ 3 ] ) : 1;
	}

	function bordered( cs ) {
		var n = 0;
		[ 'Top', 'Right', 'Bottom', 'Left' ].forEach( function ( side ) {
			if ( parseFloat( cs[ 'border' + side + 'Width' ] ) >= 1 && cs[ 'border' + side + 'Style' ] !== 'none' && alpha( cs[ 'border' + side + 'Color' ] ) > 0.15 ) {
				n++;
			}
		} );
		return n >= 3;
	}

	// Every button with words on it gets the one glass look (owner, 7 December 2026: "different button
	// styles and colors on different pages, give them all a unified look glass button"). Icon-only
	// buttons, switches, tabs, menu options and the steppers keep their own shapes.
	var BUTTONS = 'button, input[type="submit"], input[type="button"], input[type="reset"], a.button, .button, a[role="button"], .qcwp-btn, .submit-button';
	var NOT_BUTTONS = '[role="switch"], [role="tab"], [role="option"], [role="menuitem"], .notice-dismiss, .button-link, .wpb-subnav__item, .wpb-sw-stepper button, .qcwp-spend-arrow, .qcin-nav, .qcwpbot-shell__item, .handlediv, .wp-color-result, .wpb-more > button';
	function textButton( el, cs, r ) {
		if ( ! el.matches( BUTTONS ) || el.matches( NOT_BUTTONS ) ) {
			return false;
		}
		var text = ( el.tagName === 'INPUT' ? el.value : el.textContent ) || '';
		return text.trim().length >= 2 && r.width >= 48 && r.width <= 520 && r.height >= 22 && r.height <= 72 && cs.display !== 'none';
	}

	// A row of tabs a module draws itself (Social's analytics tabs, filters such as "All / Unread"):
	// three or more links or buttons side by side, one of them marked open. It gets the glass tab bar
	// of the WPBot tabs (owner, 7 December 2026). Page numbers and menus are not tabs.
	var ACTIVE = /(^|\s)(is-active|active|current|is-current|selected|is-selected|nav-tab-active)(\s|$)/;
	var NOT_TABS = '.tablenav, .pagination, .page-numbers, .wpb-more, [role="menu"], [role="listbox"], .wp-chatbot-tabs, .qcin-sidebar, .qcwpbot-sidebar, .qcwpbot-shell__menu, nav.wpb-subnav';
	function isActive( k ) {
		return ACTIVE.test( k.className ) || k.getAttribute( 'aria-current' ) || k.getAttribute( 'aria-selected' ) === 'true' || !! k.querySelector( ':scope > [aria-current], :scope > .active, :scope > .is-active, :scope > .current' );
	}
	function tabKids( el ) {
		if ( /^(A|BUTTON|LI|TD|TH|TR|TABLE|SELECT|LABEL)$/.test( el.tagName ) || el.matches( NOT_TABS ) || el.closest( NOT_TABS ) ) {
			return null;
		}
		var kids = Array.prototype.filter.call( el.children, function ( k ) {
			return /^(A|BUTTON|LI)$/.test( k.tagName ) && k.offsetParent !== null;
		} );
		if ( kids.length < 3 || kids.length !== el.children.length - el.querySelectorAll( ':scope > [hidden], :scope > .screen-reader-text, :scope > input[type="hidden"]' ).length ) {
			return null;
		}
		var top = kids[ 0 ].getBoundingClientRect().top;
		var ok = kids.every( function ( k ) {
			var r = k.getBoundingClientRect();
			return Math.abs( r.top - top ) < 8 && r.height <= 60 && r.width <= 360 && ( k.textContent || '' ).trim().length > 0;
		} );
		return ok && kids.some( isActive ) ? kids : null;
	}

	function buttonLike( el, cs, r ) {
		var tag = el.tagName;
		var isButton = tag === 'BUTTON' || el.getAttribute( 'role' ) === 'button' || ( tag === 'A' && ( /(^|[\s_-])(button|btn)([\s_-]|$)/i.test( el.className ) || bordered( cs ) || alpha( cs.backgroundColor ) > 0.5 ) );
		if ( ! isButton || el.getAttribute( 'role' ) === 'switch' || el.getAttribute( 'role' ) === 'tab' ) {
			return false;
		}
		return r.height >= 24 && r.height <= 60 && r.width <= 420 && ( bordered( cs ) || alpha( cs.backgroundColor ) > 0.5 );
	}

	// Text or a field inside the box comes within 6 px of its left or top edge (the first 40 text
	// pieces and fields are measured; a box's own padding counts, its border does not).
	function touches( box, r, cs ) {
		var left = r.left + parseFloat( cs.borderLeftWidth );
		var top = r.top + parseFloat( cs.borderTopWidth );
		var near = function ( rect ) {
			return rect.width > 2 && rect.height > 2 && rect.bottom > top && rect.right > left && ( rect.left - left < 6 || ( rect.top - top < 4 && rect.top - top > -2 ) );
		};
		var walker = document.createTreeWalker( box, NodeFilter.SHOW_TEXT );
		var n;
		var seen = 0;
		var range = document.createRange();
		while ( ( n = walker.nextNode() ) && seen < 40 ) {
			if ( ! n.textContent.trim() || ! n.parentElement || n.parentElement.closest( SKIP_TREE ) || n.parentElement.closest( 'table' ) ) {
				continue;
			}
			seen++;
			range.selectNodeContents( n );
			if ( near( range.getBoundingClientRect() ) ) {
				return true;
			}
		}
		var fields = box.querySelectorAll( 'input:not([type="hidden"]), select, textarea' );
		for ( var i = 0; i < fields.length && i < 20; i++ ) {
			if ( fields[ i ].offsetParent && near( fields[ i ].getBoundingClientRect() ) ) {
				return true;
			}
		}
		return false;
	}

	// One pass: read everything first, then write.
	function scan( start ) {
		if ( ! on() || ! start || start.nodeType !== 1 ) {
			return;
		}
		var nodes = [ start ].concat( Array.prototype.slice.call( start.querySelectorAll( '*' ) ) ).slice( 0, 6000 );
		var plan = [];
		var inTabs = [];
		nodes.forEach( function ( el ) {
			if ( el.closest( SKIP_TREE ) || inTabs.indexOf( el ) !== -1 ) {
				return;
			}
			var tabs = tabKids( el );
			if ( tabs ) {
				plan.push( [ el, 'wpb-sw-tabbar' ] );
				tabs.forEach( function ( k ) {
					plan.push( [ k, 'wpb-sw-tab' ] );
					inTabs.push( k );
					Array.prototype.forEach.call( k.querySelectorAll( '*' ), function ( d ) {
						inTabs.push( d );
					} );
				} );
				return;
			}
			if ( el.matches( BUTTONS ) ) {
				var bcs = window.getComputedStyle( el );
				if ( textButton( el, bcs, el.getBoundingClientRect() ) ) {
					plan.push( [ el, 'wpb-sw-glass' ] );
					return;
				}
			}
			if ( el.matches( SKIP_SELF ) ) {
				return;
			}
			var cs = window.getComputedStyle( el );
			if ( cs.display === 'none' || cs.display === 'inline' || cs.visibility === 'hidden' || cs.position === 'fixed' ) {
				return;
			}
			var r = el.getBoundingClientRect();
			if ( ! r.width || ! r.height ) {
				return;
			}
			if ( buttonLike( el, cs, r ) ) {
				plan.push( [ el, 'wpb-sw-pill' ] );
				return;
			}
			// Small labels and badges with their own fill ("Pro", counts): rounded like pills.
			if ( r.height >= 12 && r.height <= 30 && r.width <= 140 && alpha( cs.backgroundColor ) > 0.5 && ( el.textContent || '' ).trim().length <= 16 && ! el.querySelector( 'input, select, button' ) ) {
				plan.push( [ el, 'wpb-sw-chip' ] );
				return;
			}
			var filled = alpha( cs.backgroundColor ) > 0.5 && el.parentElement && cs.backgroundColor !== window.getComputedStyle( el.parentElement ).backgroundColor;
			if ( r.width >= 160 && r.height >= 56 && ( bordered( cs ) || ( filled && parseFloat( cs.borderTopLeftRadius ) >= 4 ) ) ) {
				plan.push( [ el, 'box' ] );
				// No room inside (text or a field runs into the rounded edge; owner, 7 December 2026): add some.
				if ( ( parseFloat( cs.paddingLeft ) < 6 || parseFloat( cs.paddingTop ) < 6 ) && touches( el, r, cs ) ) {
					plan.push( [ el, 'wpb-sw-pad' ] );
				}
			}
		} );
		// A box inside a container that clips (overflow) loses its shadow and its round corners at the
		// container's edge: such a container gets room around its boxes (owner, 7 December 2026).
		var rooms = [];
		plan.forEach( function ( item ) {
			if ( item[ 1 ] !== 'box' ) {
				return;
			}
			var a = item[ 0 ].parentElement;
			for ( var depth = 0; a && depth < 4 && a.id !== 'wpbody-content'; depth++, a = a.parentElement ) {
				var acs = window.getComputedStyle( a );
				if ( /hidden|auto|scroll|clip/.test( acs.overflowX + ' ' + acs.overflowY ) ) {
					if ( parseFloat( acs.paddingLeft ) < 12 || parseFloat( acs.paddingTop ) < 12 ) {
						rooms.push( a );
					}
					break;
				}
			}
		} );
		plan.forEach( function ( item ) {
			var el = item[ 0 ];
			if ( item[ 1 ] === 'box' ) {
				var outer = el.parentElement && el.parentElement.closest( '.wpb-sw-panel, .wpb-sw-well' );
				el.classList.add( outer ? 'wpb-sw-well' : 'wpb-sw-panel' );
			} else {
				el.classList.add( item[ 1 ] );
			}
		} );
		rooms.forEach( function ( a ) {
			a.classList.add( 'wpb-sw-room' );
		} );
		// More air: a panel with little padding gets more; a panel in a plain flow gets a gap below; a
		// row or grid of boxes gets a wider gap.
		var spaced = [];
		plan.forEach( function ( item ) {
			var el = item[ 0 ];
			if ( item[ 1 ] !== 'box' || ! el.classList.contains( 'wpb-sw-panel' ) ) {
				return;
			}
			var ecs = window.getComputedStyle( el );
			var pcs = el.parentElement ? window.getComputedStyle( el.parentElement ) : null;
			spaced.push( [
				el,
				parseFloat( ecs.paddingLeft ) < 22 && el.getBoundingClientRect().height >= 80,
				pcs && pcs.display === 'block' && el.nextElementSibling,
				pcs && /flex|grid/.test( pcs.display ) && parseFloat( pcs.columnGap || pcs.gap ) < 18 ? el.parentElement : null,
			] );
		} );
		spaced.forEach( function ( s ) {
			if ( s[ 1 ] ) {
				s[ 0 ].classList.add( 'wpb-sw-roomy' );
			}
			if ( s[ 2 ] ) {
				s[ 0 ].classList.add( 'wpb-sw-stack' );
			}
			if ( s[ 3 ] ) {
				s[ 3 ].classList.add( 'wpb-sw-row' );
			}
		} );
	}

	// Number settings as in the mockup (owner, 7 December 2026): a select whose choices are all numbers
	// (0, 0.5, 1 …), or a number field, gets − and + around its value. The field stays in the form (hidden)
	// and keeps the value; changes fire "change" and "input" as a person's would.
	function stepper( field ) {
		if ( field.closest( '.wpb-sw-stepper-wrap' ) || field.classList.contains( 'wpb-sw-stepped' ) || field.disabled || field.closest( SKIP_TREE ) ) {
			return;
		}
		var isSelect = field.tagName === 'SELECT';
		if ( isSelect ) {
			var opts = Array.prototype.slice.call( field.options );
			if ( field.multiple || opts.length < 2 || opts.length > 121 || ! opts.every( function ( o ) {
				return /^\s*-?\d+(\.\d+)?\s*$/.test( o.textContent ) && /^-?\d+(\.\d+)?$/.test( o.value );
			} ) ) {
				return;
			}
		}
		var label = ( field.getAttribute( 'aria-label' ) || ( field.labels && field.labels[ 0 ] && field.labels[ 0 ].textContent ) || '' ).trim();
		var box = document.createElement( 'span' );
		box.className = 'wpb-sw-stepper';
		var less = document.createElement( 'button' );
		var more = document.createElement( 'button' );
		var out = document.createElement( 'output' );
		less.type = more.type = 'button';
		less.textContent = '\u2212';
		more.textContent = '+';
		less.setAttribute( 'aria-label', label ? 'Less: ' + label : 'Less' );
		more.setAttribute( 'aria-label', label ? 'More: ' + label : 'More' );
		out.setAttribute( 'aria-live', 'polite' );
		box.appendChild( less );
		box.appendChild( out );
		box.appendChild( more );
		function show() {
			out.textContent = isSelect ? ( field.options[ field.selectedIndex ] || {} ).textContent || '' : field.value;
			if ( isSelect ) {
				less.disabled = field.selectedIndex <= 0;
				more.disabled = field.selectedIndex >= field.options.length - 1;
			}
		}
		function step( dir ) {
			if ( isSelect ) {
				field.selectedIndex = Math.max( 0, Math.min( field.options.length - 1, field.selectedIndex + dir ) );
			} else {
				try {
					if ( dir > 0 ) {
						field.stepUp();
					} else {
						field.stepDown();
					}
				} catch ( e ) {
					field.value = ( parseFloat( field.value ) || 0 ) + dir;
				}
			}
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			show();
		}
		less.addEventListener( 'click', function () {
			step( -1 );
		} );
		more.addEventListener( 'click', function () {
			step( 1 );
		} );
		field.addEventListener( 'change', show );
		field.parentNode.insertBefore( box, field );
		field.classList.add( 'wpb-sw-stepped' );
		field.setAttribute( 'tabindex', '-1' );
		show();
	}

	function steppers( start ) {
		if ( ! on() || ! start || start.nodeType !== 1 ) {
			return;
		}
		Array.prototype.forEach.call( start.querySelectorAll( 'select:not([multiple]), input[type="number"]' ), function ( f ) {
			if ( ! f.closest( 'table' ) && f.offsetParent !== null ) {
				stepper( f );
			}
		} );
	}

	function unscan() {
		Array.prototype.forEach.call( document.querySelectorAll( '.wpb-sw-stepper' ), function ( b ) {
			b.remove();
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '.wpb-sw-stepped' ), function ( f ) {
			f.classList.remove( 'wpb-sw-stepped' );
			f.removeAttribute( 'tabindex' );
		} );
		var all = document.querySelectorAll( '.wpb-sw-panel, .wpb-sw-well, .wpb-sw-pill, .wpb-sw-pad, .wpb-sw-chip, .wpb-sw-room, .wpb-sw-roomy, .wpb-sw-stack, .wpb-sw-row, .wpb-sw-glass, .wpb-sw-tabbar, .wpb-sw-tab' );
		for ( var i = 0; i < all.length; i++ ) {
			all[ i ].classList.remove( 'wpb-sw-panel', 'wpb-sw-well', 'wpb-sw-pill', 'wpb-sw-pad', 'wpb-sw-chip', 'wpb-sw-room', 'wpb-sw-roomy', 'wpb-sw-stack', 'wpb-sw-row', 'wpb-sw-glass', 'wpb-sw-tabbar', 'wpb-sw-tab' );
		}
	}

	function flush() {
		timer = 0;
		var list = queued;
		queued = [];
		list.forEach( function ( el ) {
			if ( el.isConnected ) {
				scan( el );
				steppers( el );
			}
		} );
	}

	function observe() {
		var content = document.getElementById( 'wpbody-content' );
		if ( observer || ! content || ! window.MutationObserver ) {
			return;
		}
		observer = new MutationObserver( function ( mutations ) {
			mutations.forEach( function ( m ) {
				Array.prototype.forEach.call( m.addedNodes, function ( n ) {
					if ( n.nodeType === 1 && ! KNOWN.test( n.className || '' ) && ! ( n.classList && n.classList.contains( 'wpb-sw-stepper' ) ) ) {
						queued.push( n );
					}
				} );
			} );
			if ( queued.length && ! timer ) {
				timer = window.setTimeout( flush, 250 );
			}
		} );
		observer.observe( content, { childList: true, subtree: true } );
	}

	function start() {
		if ( on() ) {
			scan( document.getElementById( 'wpbody-content' ) );
			steppers( document.getElementById( 'wpbody-content' ) );
			observe();
		}
	}

	// Fields shown later (page scripts reveal panels after load, tabs switch on click) get their
	// steppers then: hidden fields are left alone because some pages keep data in hidden selects.
	var later = 0;
	function stepLater() {
		window.clearTimeout( later );
		later = window.setTimeout( function () {
			steppers( document.getElementById( 'wpbody-content' ) );
		}, 250 );
	}
	window.addEventListener( 'load', stepLater );
	document.addEventListener( 'click', stepLater, true );

	// The theme changes on the page: draw the new shapes, or take them away; tabs that fit change too.
	document.addEventListener( 'qcld_admin_theme_change', function () {
		window.setTimeout( function () {
			if ( on() ) {
				start();
			} else {
				unscan();
			}
			try {
				window.dispatchEvent( new Event( 'resize' ) );
			} catch ( e ) {}
		}, 50 );
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
	// Late layouts (fonts, scripts that build the page): read once more.
	window.addEventListener( 'load', function () {
		if ( on() ) {
			scan( document.getElementById( 'wpbody-content' ) );
		}
	} );
}() );
