/**
 * "Create a menu item" in the start menu builder (chatbot module 0.95.0): a dialog that makes or
 * edits a video, music, image, download, message, ask the AI, products, form or link item. A new item
 * goes straight into the Active menu (the builder saves the menu with the settings form); the item's
 * own fields are saved at once through the REST API.
 */
( function ( $ ) {
	'use strict';

	var D = window.qcldMenuCustomAdmin || {};
	var T = D.i18n || {};
	var ITEMS = D.items || {};
	var dialog = null;
	var current = null; // { id, item, box }

	function esc( s ) {
		return $( '<div>' ).text( null == s ? '' : String( s ) ).html();
	}

	function field( label, html, cls ) {
		return '<div class="qcld-mcd-field' + ( cls ? ' ' + cls : '' ) + '"><label>' + esc( label ) + html + '</label></div>';
	}

	function forms() {
		var out = [];
		var seen = {};
		$( '.qc_menu_list_container' ).first().find( '.qcld-chatbot-form, .qcld-chatbot-ai-form' ).each( function () {
			var $s = $( this );
			var attrs = {};
			if ( $s.attr( 'data-ai-form' ) !== undefined ) {
				attrs[ 'data-ai-form' ] = $s.attr( 'data-ai-form' );
			} else if ( $s.attr( 'data-form' ) ) {
				attrs[ 'data-form' ] = $s.attr( 'data-form' );
			} else {
				return;
			}
			var key = JSON.stringify( attrs );
			if ( ! seen[ key ] ) {
				seen[ key ] = true;
				out.push( { key: key, attrs: attrs, label: $.trim( $s.text() ) } );
			}
		} );
		return out;
	}

	function build() {
		var types = '';
		$.each( T.types || {}, function ( type, t ) {
			types += '<label class="qcld-mcd-type"><input type="radio" name="qcld-mcd-type" value="' + type + '"><span><b>' + esc( t[ 0 ] ) + '</b><small>' + esc( t[ 1 ] ) + '</small></span></label>';
		} );
		var by = '';
		$.each( T.by || {}, function ( k, v ) {
			by += '<option value="' + k + '">' + esc( v ) + '</option>';
		} );
		var cats = '';
		$.each( D.categories || [], function ( i, c ) {
			cats += '<option value="' + c.id + '">' + esc( c.name ) + '</option>';
		} );
		var kinds = '';
		$.each( T.linkKind || {}, function ( k, v ) {
			kinds += '<option value="' + k + '">' + esc( v ) + '</option>';
		} );
		var menu = '';
		$.each( D.menu || [], function ( i, m ) {
			menu += '<label class="qcld-mcd-check"><input type="checkbox" class="qcld-mcd-button" value="' + esc( m.id ) + '"> ' + esc( m.label ) + '</label>';
		} );
		var pages = '';
		$.each( D.pages || [], function ( i, p ) {
			pages += '<label class="qcld-mcd-check"><input type="checkbox" class="qcld-mcd-page" value="' + p.id + '"> ' + esc( p.title ) + '</label>';
		} );

		var $d = $(
			'<dialog class="qcld-mcd" aria-labelledby="qcld-mcd-title">' +
				'<form method="dialog" class="qcld-mcd-form" novalidate>' +
					'<h2 id="qcld-mcd-title"></h2>' +
					'<div class="qcld-mcd-row">' +
						field( T.label, '<input type="text" class="qcld-mcd-label" maxlength="80" required>', 'qcld-mcd-grow' ) +
						field( T.icon, '<input type="text" class="qcld-mcd-icon" maxlength="4">', 'qcld-mcd-small' ) +
					'</div>' +
					'<fieldset class="qcld-mcd-types"><legend>' + esc( T.does ) + '</legend>' + types + '</fieldset>' +

					'<div class="qcld-mcd-part" data-for="video audio">' +
						'<div class="qcld-mcd-row qcld-mcd-sources">' +
							'<label class="qcld-mcd-check"><input type="radio" name="qcld-mcd-source" value="youtube" checked> ' + esc( T.youtube ) + '</label>' +
							'<label class="qcld-mcd-check"><input type="radio" name="qcld-mcd-source" value="file"> ' + esc( T.file ) + '</label>' +
						'</div>' +
						field( T.ytLink, '<input type="url" class="qcld-mcd-youtube" placeholder="https://youtu.be/…">', 'qcld-mcd-yt' ) +
						'<div class="qcld-mcd-field qcld-mcd-file"><button type="button" class="button qcld-mcd-pick" data-kind="media">' + esc( T.choose ) + '</button><div class="qcld-mcd-previews"></div></div>' +
						'<label class="qcld-mcd-check qcld-mcd-muted-row"><input type="checkbox" class="qcld-mcd-muted"> ' + esc( T.muted ) + '</label>' +
					'</div>' +
					'<div class="qcld-mcd-part" data-for="image"><div class="qcld-mcd-field"><button type="button" class="button qcld-mcd-pick" data-kind="image">' + esc( T.chooseMany ) + '</button><div class="qcld-mcd-previews"></div></div></div>' +
					'<div class="qcld-mcd-part" data-for="download"><div class="qcld-mcd-field"><button type="button" class="button qcld-mcd-pick" data-kind="download">' + esc( T.choose ) + '</button><div class="qcld-mcd-previews"></div></div></div>' +
					'<div class="qcld-mcd-part" data-for="ai">' + field( T.question, '<input type="text" class="qcld-mcd-question" maxlength="300">' ) + '</div>' +
					'<div class="qcld-mcd-part" data-for="products">' +
						( D.store ? '' : '<p class="qcld-mcd-note">' + esc( T.noStore ) + '</p>' ) +
						'<div class="qcld-mcd-row">' +
							field( T.products, '<select class="qcld-mcd-by">' + by + '</select>' ) +
							field( T.category, '<select class="qcld-mcd-category">' + cats + '</select>', 'qcld-mcd-cat' ) +
							field( T.limit, '<input type="number" class="qcld-mcd-limit" min="1" max="12" value="6">', 'qcld-mcd-small' ) +
						'</div>' +
						field( T.ids, '<input type="text" class="qcld-mcd-ids" inputmode="numeric">', 'qcld-mcd-idrow' ) +
					'</div>' +
					'<div class="qcld-mcd-part" data-for="form">' + field( T.form, '<select class="qcld-mcd-formpick"></select>' ) + '<p class="qcld-mcd-note qcld-mcd-noforms" hidden>' + esc( T.noForms ) + '</p></div>' +
					'<div class="qcld-mcd-part" data-for="link">' +
						'<div class="qcld-mcd-row">' + field( '', '<select class="qcld-mcd-kind" aria-label="' + esc( T.linkValue ) + '">' + kinds + '</select>', 'qcld-mcd-auto' ) +
						field( T.linkValue, '<input type="text" class="qcld-mcd-value">', 'qcld-mcd-grow' ) + '</div>' +
						'<label class="qcld-mcd-check"><input type="checkbox" class="qcld-mcd-newtab"> ' + esc( T.newTab ) + '</label>' +
					'</div>' +

					'<div class="qcld-mcd-part" data-for="video audio image download message products">' +
						field( T.textUnder, '<textarea class="qcld-mcd-text" rows="2" maxlength="1000"></textarea>', 'qcld-mcd-textrow' ) +
						'<details class="qcld-mcd-more"><summary>' + esc( T.buttons ) + '</summary><div class="qcld-mcd-list">' + menu + '</div></details>' +
					'</div>' +
					'<details class="qcld-mcd-more"><summary>' + esc( T.pages ) + '</summary>' +
						'<input type="search" class="qcld-mcd-pagesearch" placeholder="' + esc( T.searchPages ) + '" aria-label="' + esc( T.searchPages ) + '">' +
						'<div class="qcld-mcd-list qcld-mcd-pages">' + pages + '</div></details>' +

					'<p class="qcld-mcd-error" role="alert" hidden></p>' +
					'<div class="qcld-mcd-actions">' +
						'<button type="button" class="button-link qcld-mcd-delete">' + esc( T.delete ) + '</button>' +
						'<span class="qcld-mcd-spacer"></span>' +
						'<button type="button" class="button qcld-mcd-cancel">' + esc( T.cancel ) + '</button> ' +
						'<button type="submit" class="button button-primary qcld-mcd-save"></button>' +
					'</div>' +
				'</form>' +
			'</dialog>'
		);
		$( 'body' ).append( $d );
		return $d;
	}

	function type() {
		return dialog.find( 'input[name="qcld-mcd-type"]:checked' ).val() || '';
	}

	function source() {
		return dialog.find( 'input[name="qcld-mcd-source"]:checked' ).val() || 'youtube';
	}

	function sync() {
		var t = type();
		dialog.find( '.qcld-mcd-part' ).each( function () {
			var on = ( ' ' + $( this ).attr( 'data-for' ) + ' ' ).indexOf( ' ' + t + ' ' ) !== -1;
			$( this ).prop( 'hidden', ! on );
		} );
		var file = 'file' === source();
		dialog.find( '.qcld-mcd-yt' ).prop( 'hidden', file );
		dialog.find( '[data-for="video audio"] .qcld-mcd-file' ).prop( 'hidden', ! file );
		dialog.find( '.qcld-mcd-muted-row' ).prop( 'hidden', 'video' !== t );
		var by = dialog.find( '.qcld-mcd-by' ).val();
		dialog.find( '.qcld-mcd-cat' ).prop( 'hidden', 'category' !== by );
		dialog.find( '.qcld-mcd-idrow' ).prop( 'hidden', 'ids' !== by );
		dialog.find( '.qcld-mcd-textrow label' ).contents().first()[ 0 ].nodeValue = 'message' === t ? T.message : T.textUnder;
		dialog.find( '.qcld-mcd-type' ).each( function () {
			$( this ).toggleClass( 'is-on', $( this ).find( 'input' ).is( ':checked' ) );
		} );
	}

	function previews( $part, list ) {
		var $p = $part.find( '.qcld-mcd-previews' ).empty();
		$.each( list, function ( i, m ) {
			$( '<span class="qcld-mcd-preview"></span>' )
				.attr( 'data-id', m.id )
				.append( m.thumb ? $( '<img alt="">' ).attr( 'src', m.thumb ) : '' )
				.append( $( '<span></span>' ).text( m.name || ( '#' + m.id ) ) )
				.append( $( '<button type="button" class="button-link qcld-mcd-unpick"></button>' ).attr( 'aria-label', T.remove + ' ' + ( m.name || '' ) ).text( '×' ) )
				.appendTo( $p );
		} );
	}

	function picked( $part ) {
		return $part.find( '.qcld-mcd-preview' ).map( function () {
			return parseInt( $( this ).attr( 'data-id' ), 10 );
		} ).get();
	}

	function pick( $btn ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var kind = $btn.attr( 'data-kind' );
		var t = type();
		var many = 'image' === kind;
		var lib = 'image' === kind ? 'image' : ( 'media' === kind ? t : null );
		var frame = window.wp.media( { title: $btn.text(), multiple: many ? 'add' : false, library: lib ? { type: lib } : {} } );
		frame.on( 'select', function () {
			var list = many ? previewsOf( $btn.closest( '.qcld-mcd-field' ) ) : [];
			frame.state().get( 'selection' ).each( function ( a ) {
				var j = a.toJSON();
				if ( list.length >= 8 && many ) {
					return;
				}
				if ( ! list.some( function ( x ) {
					return x.id === j.id;
				} ) ) {
					list.push( { id: j.id, name: j.filename || j.title, thumb: j.sizes && j.sizes.thumbnail ? j.sizes.thumbnail.url : ( 'image' === j.type ? j.url : '' ) } );
				}
			} );
			previews( $btn.closest( '.qcld-mcd-field' ), many ? list : list.slice( -1 ) );
		} );
		frame.open();
	}

	function previewsOf( $field ) {
		return $field.find( '.qcld-mcd-preview' ).map( function () {
			var $p = $( this );
			return { id: parseInt( $p.attr( 'data-id' ), 10 ), name: $p.find( 'span' ).text(), thumb: $p.find( 'img' ).attr( 'src' ) || '' };
		} ).get();
	}

	function fill( item ) {
		item = item || {};
		var t = item.type || 'video';
		dialog.find( '.qcld-mcd-label' ).val( item.label || '' );
		dialog.find( '.qcld-mcd-icon' ).val( item.icon || '' );
		dialog.find( 'input[name="qcld-mcd-type"][value="' + t + '"]' ).prop( 'checked', true );
		dialog.find( 'input[name="qcld-mcd-source"][value="' + ( item.source || 'youtube' ) + '"]' ).prop( 'checked', true );
		dialog.find( '.qcld-mcd-youtube' ).val( item.youtube ? 'https://youtu.be/' + item.youtube : '' );
		dialog.find( '.qcld-mcd-muted' ).prop( 'checked', !! item.muted );
		dialog.find( '.qcld-mcd-text' ).val( item.text || '' );
		dialog.find( '.qcld-mcd-question' ).val( item.question || '' );
		dialog.find( '.qcld-mcd-by' ).val( item.by || 'latest' );
		dialog.find( '.qcld-mcd-category' ).val( item.category ? String( item.category ) : dialog.find( '.qcld-mcd-category option' ).first().val() );
		dialog.find( '.qcld-mcd-limit' ).val( item.limit || 6 );
		dialog.find( '.qcld-mcd-ids' ).val( ( item.ids || [] ).join( ', ' ) );
		dialog.find( '.qcld-mcd-kind' ).val( item.kind || 'url' );
		dialog.find( '.qcld-mcd-value' ).val( item.value || '' );
		dialog.find( '.qcld-mcd-newtab' ).prop( 'checked', !! item.new_tab );
		dialog.find( '.qcld-mcd-button' ).each( function () {
			$( this ).prop( 'checked', ( item.buttons || [] ).indexOf( this.value ) !== -1 );
		} );
		dialog.find( '.qcld-mcd-page' ).each( function () {
			$( this ).prop( 'checked', ( item.pages || [] ).indexOf( parseInt( this.value, 10 ) ) !== -1 );
		} );
		dialog.find( '.qcld-mcd-previews' ).empty();
		var pv = item.previews || [];
		if ( 'image' === t ) {
			previews( dialog.find( '[data-for="image"] .qcld-mcd-field' ), pv );
		} else if ( 'download' === t ) {
			previews( dialog.find( '[data-for="download"] .qcld-mcd-field' ), pv );
		} else if ( 'file' === item.source ) {
			previews( dialog.find( '[data-for="video audio"] .qcld-mcd-file' ), pv );
		}
		var $fp = dialog.find( '.qcld-mcd-formpick' ).empty();
		var list = forms();
		var chosen = item.form ? JSON.stringify( item.form[ 'data-ai-form' ] !== undefined ? { 'data-ai-form': item.form[ 'data-ai-form' ] } : { 'data-form': item.form[ 'data-form' ] } ) : '';
		$.each( list, function ( i, f ) {
			$( '<option></option>' ).val( f.key ).text( f.label ).prop( 'selected', f.key === chosen ).appendTo( $fp );
		} );
		dialog.find( '.qcld-mcd-noforms' ).prop( 'hidden', list.length > 0 );
		dialog.find( '.qcld-mcd-error' ).prop( 'hidden', true ).text( '' );
		dialog.find( '.qcld-mcd-delete' ).prop( 'hidden', ! item.id );
		dialog.find( '#qcld-mcd-title' ).text( item.id ? T.edit : T.create );
		dialog.find( '.qcld-mcd-save' ).text( item.id ? T.saveEdit : T.save );
		dialog.find( '.qcld-mcd-pagesearch' ).val( '' ).trigger( 'input' );
		sync();
	}

	function collect() {
		var t = type();
		var item = {
			id: current && current.id ? current.id : '',
			type: t,
			label: $.trim( dialog.find( '.qcld-mcd-label' ).val() ),
			icon: $.trim( dialog.find( '.qcld-mcd-icon' ).val() ),
			text: dialog.find( '.qcld-mcd-text' ).val(),
			buttons: dialog.find( '.qcld-mcd-button:checked' ).map( function () {
				return this.value;
			} ).get(),
			pages: dialog.find( '.qcld-mcd-page:checked' ).map( function () {
				return parseInt( this.value, 10 );
			} ).get(),
		};
		if ( 'video' === t || 'audio' === t ) {
			item.source = source();
			item.youtube = $.trim( dialog.find( '.qcld-mcd-youtube' ).val() );
			item.file = picked( dialog.find( '[data-for="video audio"] .qcld-mcd-file' ) )[ 0 ] || 0;
			item.muted = dialog.find( '.qcld-mcd-muted' ).is( ':checked' );
		} else if ( 'image' === t ) {
			item.images = picked( dialog.find( '[data-for="image"]' ) );
		} else if ( 'download' === t ) {
			item.file = picked( dialog.find( '[data-for="download"]' ) )[ 0 ] || 0;
		} else if ( 'ai' === t ) {
			item.question = $.trim( dialog.find( '.qcld-mcd-question' ).val() );
		} else if ( 'products' === t ) {
			item.by = dialog.find( '.qcld-mcd-by' ).val();
			item.category = dialog.find( '.qcld-mcd-category' ).val();
			item.ids = dialog.find( '.qcld-mcd-ids' ).val();
			item.limit = parseInt( dialog.find( '.qcld-mcd-limit' ).val(), 10 ) || 6;
		} else if ( 'form' === t ) {
			try {
				item.form = JSON.parse( dialog.find( '.qcld-mcd-formpick' ).val() || '{}' );
			} catch ( e ) {
				item.form = {};
			}
		} else if ( 'link' === t ) {
			item.kind = dialog.find( '.qcld-mcd-kind' ).val();
			item.value = $.trim( dialog.find( '.qcld-mcd-value' ).val() );
			item.new_tab = dialog.find( '.qcld-mcd-newtab' ).is( ':checked' );
		}
		return item;
	}

	function spanFor( item, extra ) {
		var $s = $( '<span></span>' ).text( item.label );
		$.each( item.attrs || {}, function ( k, v ) {
			$s.attr( k, v );
		} );
		$s.addClass( extra );
		return $s;
	}

	function placeInLists( item, oldLabel, isNew ) {
		var id = item.id;
		// The "Available menu items" lists (one per language in WPBot Pro).
		$( '.qcld-mc-create-row' ).each( function () {
			var $ul = $( this ).parent();
			var $row = $ul.find( '.qcld-mc-row' ).filter( function () {
				return $( this ).find( '[data-made="' + id + '"]' ).length > 0;
			} );
			var $span = spanFor( item, 'qc_draggable_item' );
			if ( $row.length ) {
				$row.find( 'span[data-made]' ).replaceWith( $span );
			} else {
				$row = $( '<li class="qcld-mc-row"></li>' ).append( $span ).append(
					$( '<button type="button" class="button-link qcld-mc-edit"></button>' ).attr( 'data-made', id ).text( T.editShort || 'Edit' )
				);
				$( this ).before( $row );
			}
			if ( $.fn.draggable && $span.closest( '.qc_menu_list_area, .qc_menu_list_container' ).length ) {
				try {
					$span.draggable( { helper: 'clone', revert: 'invalid', connectToSortable: '#qc_menu_area, .qc_menu_area_container' } );
				} catch ( e ) {}
			}
		} );
		// Buttons already in an Active menu: the new label where it still had the old one, and the icon.
		$( '#qc_menu_area, .qc_menu_area_container' ).find( 'span[data-made="' + id + '"]' ).each( function () {
			var $s = $( this );
			var $x = $s.children().detach();
			if ( $.trim( $s.text() ) === oldLabel ) {
				$s.text( item.label );
			}
			$s.append( $x );
			if ( item.icon ) {
				$s.attr( 'data-qcld-icon', item.icon );
			} else {
				$s.removeAttr( 'data-qcld-icon' );
			}
		} );
		if ( isNew && current && current.$box ) {
			var $area = current.$box.find( '#qc_menu_area, .qc_menu_area_container' ).first();
			if ( $area.length ) {
				$area.append( spanFor( item, 'qc_draggable_item_remove' ) );
			}
		}
	}

	function request( method, path, body ) {
		return $.ajax( {
			url: D.rest + path,
			method: method,
			contentType: 'application/json',
			data: body ? JSON.stringify( body ) : undefined,
			headers: { 'X-WP-Nonce': D.nonce },
		} );
	}

	function error( text ) {
		dialog.find( '.qcld-mcd-error' ).text( text ).prop( 'hidden', false );
	}

	function open( id, $from ) {
		if ( ! dialog ) {
			dialog = build();
			bind();
		}
		current = { id: id || '', $box: $from.closest( '.qcld_wpbot_startmenu_area, .qc_menu_setup_area' ) };
		if ( ! current.$box.length ) {
			current.$box = $( 'body' );
		}
		fill( id ? ITEMS[ id ] : { type: 'video' } );
		if ( dialog[ 0 ].showModal ) {
			dialog[ 0 ].showModal();
		} else {
			dialog.attr( 'open', '' );
		}
		dialog.find( '.qcld-mcd-label' ).trigger( 'focus' );
	}

	function close() {
		if ( dialog[ 0 ].close ) {
			dialog[ 0 ].close();
		} else {
			dialog.removeAttr( 'open' );
		}
	}

	function bind() {
		dialog.on( 'change', 'input[name="qcld-mcd-type"], input[name="qcld-mcd-source"], .qcld-mcd-by', sync );
		dialog.on( 'click', '.qcld-mcd-pick', function () {
			pick( $( this ) );
		} );
		dialog.on( 'click', '.qcld-mcd-unpick', function () {
			$( this ).closest( '.qcld-mcd-preview' ).remove();
		} );
		dialog.on( 'change', '.qcld-mcd-button', function () {
			if ( dialog.find( '.qcld-mcd-button:checked' ).length > 4 ) {
				this.checked = false;
			}
		} );
		dialog.on( 'input', '.qcld-mcd-pagesearch', function () {
			var q = $.trim( this.value ).toLowerCase();
			dialog.find( '.qcld-mcd-pages .qcld-mcd-check' ).each( function () {
				var $l = $( this );
				$l.prop( 'hidden', '' !== q && $l.text().toLowerCase().indexOf( q ) === -1 && ! $l.find( 'input' ).is( ':checked' ) );
			} );
		} );
		dialog.on( 'click', '.qcld-mcd-cancel', close );
		dialog.on( 'click', '.qcld-mcd-delete', function () {
			if ( ! current.id || ! window.confirm( T.confirmDel ) ) {
				return;
			}
			var id = current.id;
			request( 'DELETE', '/' + id ).done( function () {
				delete ITEMS[ id ];
				$( '.qcld-mc-row' ).filter( function () {
					return $( this ).find( '[data-made="' + id + '"]' ).length > 0;
				} ).remove();
				$( '#qc_menu_area, .qc_menu_area_container' ).find( 'span[data-made="' + id + '"]' ).remove();
				close();
			} ).fail( function () {
				error( T.error );
			} );
		} );
		dialog.on( 'submit', '.qcld-mcd-form', function ( e ) {
			e.preventDefault();
			var item = collect();
			var isNew = ! item.id;
			var oldLabel = ! isNew && ITEMS[ item.id ] ? ITEMS[ item.id ].label : '';
			var $save = dialog.find( '.qcld-mcd-save' ).prop( 'disabled', true );
			request( 'POST', '', { item: item } ).done( function ( saved ) {
				ITEMS[ saved.id ] = saved;
				current.id = saved.id;
				placeInLists( saved, oldLabel, isNew );
				close();
			} ).fail( function ( x ) {
				error( x && x.responseJSON && x.responseJSON.message ? x.responseJSON.message : T.error );
			} ).always( function () {
				$save.prop( 'disabled', false );
			} );
		} );
	}

	// The builder hides list rows without an item: the Create button goes below the list instead (its
	// row stays, hidden, where new items are added).
	$( function () {
		$( '.qcld-mc-create-row' ).each( function () {
			var $row = $( this );
			var $box = $row.closest( '.qc_menu_list_container' );
			var $wrap = $( '<div class="qcld-mc-create-wrap"></div>' ).append( $row.find( '.qcld-mc-create' ) );
			if ( $box.length ) {
				$box.append( $wrap );
			} else {
				$row.parent().after( $wrap );
			}
			$row.prop( 'hidden', true );
		} );
	} );

	$( document ).on( 'click', '.qcld-mc-create', function ( e ) {
		e.preventDefault();
		open( '', $( this ) );
	} );
	$( document ).on( 'click', '.qcld-mc-edit', function ( e ) {
		e.preventDefault();
		e.stopPropagation();
		open( $( this ).attr( 'data-made' ), $( this ) );
	} );
	// The builder's double click adds a list item to the menu: not for the Create and Edit buttons.
	$( document ).on( 'dblclick', '.qcld-mc-create-row, .qcld-mc-edit', function ( e ) {
		e.stopImmediatePropagation();
	} );
}( jQuery ) );
