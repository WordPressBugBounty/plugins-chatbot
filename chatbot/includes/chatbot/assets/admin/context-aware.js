/**
 * Start Menu > Context Aware (CA3): the page rules editor and the preview.
 *
 * Rules are kept as JSON in the hidden field `qcld_wpbot_menu_page_rules` and saved with the
 * settings form (the chatbot module cleans them). Condition types come from the conditions library
 * (WPBot Pro, contract C-2) through `qcld_wpbot_chat/menu_rule_types`.
 */
( function ( $ ) {
	'use strict';

	var i18n = window.qcldContextAware || {};
	var t = function ( key, fallback ) {
		return i18n[ key ] || fallback;
	};
	var OPS = {
		is: '=', is_not: '≠', contains: t( 'contains', 'contains' ), not_contains: t( 'notContains', 'does not contain' ),
		'>=': '≥', '<=': '≤', '>': '>', '<': '<', '=': '=',
	};

	$( function () {
		var $section = $( '#section-flip-context' );
		var $json = $section.find( '.qcld-ca-rules-json' );
		var $rules = $section.find( '.qcld-ca-rules' );
		var dataEl = document.getElementById( 'qcld-ca-data' );
		if ( ! $section.length || ! dataEl ) {
			return;
		}
		var data = {};
		try {
			data = JSON.parse( dataEl.textContent || '{}' );
		} catch ( e ) {
			data = {};
		}
		// "Which buttons" after answers: greyed out until Context Aware is switched on.
		var $caOn = $section.find( 'input[name="qcld_wpbot_context_menu[enabled]"]' );
		var syncNext = function () {
			var on = $caOn.is( ':checked' );
			$section.find( '.qcld-ca-next' ).prop( 'disabled', ! on );
			$section.find( '.qcld-ca-next-off' ).prop( 'hidden', on );
		};
		$caOn.on( 'change', syncNext );
		syncNext();
		var items = data.items || [];
		var types = data.types || {};
		var rules = [];
		try {
			rules = JSON.parse( $json.val() || '[]' ) || [];
		} catch ( e ) {
			rules = [];
		}

		function select( options, value, cls, label ) {
			var $s = $( '<select></select>' ).addClass( cls ).attr( 'aria-label', label );
			$.each( options, function ( i, o ) {
				$( '<option></option>' ).val( o.value ).text( o.label ).prop( 'selected', String( o.value ) === String( value ) ).appendTo( $s );
			} );
			return $s;
		}

		function valueField( type, value ) {
			var def = types[ type ] || {};
			if ( $.isArray( def.value ) ) {
				return select( $.map( def.value, function ( v ) {
					return { value: v, label: v };
				} ), value, 'qcld-ca-c-value', t( 'value', 'Value' ) );
			}
			if ( 'yesno' === def.value ) {
				return select( [ { value: '1', label: t( 'yes', 'Yes' ) }, { value: '0', label: t( 'no', 'No' ) } ], value || '1', 'qcld-ca-c-value', t( 'value', 'Value' ) );
			}
			return $( '<input class="qcld-ca-c-value">' ).attr( { type: 'number' === def.value ? 'number' : 'text', 'aria-label': t( 'value', 'Value' ) } ).val( value || '' );
		}

		function conditionRow( cond ) {
			var typeOptions = $.map( types, function ( def, id ) {
				return { value: id, label: def.label || id };
			} );
			var type = cond.type || ( typeOptions[ 0 ] && typeOptions[ 0 ].value ) || '';
			var ops = ( types[ type ] && types[ type ].ops ) || [ 'is' ];
			var $row = $( '<div class="qcld-ca-cond"></div>' );
			$row.append( select( typeOptions, type, 'qcld-ca-c-type', t( 'condition', 'Condition' ) ) );
			$row.append( select( $.map( ops, function ( o ) {
				return { value: o, label: OPS[ o ] || o };
			} ), cond.op || ops[ 0 ], 'qcld-ca-c-op', t( 'operator', 'Comparison' ) ) );
			$row.append( valueField( type, cond.value ) );
			$row.append( $( '<button type="button" class="button-link qcld-ca-c-remove"></button>' ).text( t( 'removeCondition', 'Remove condition' ) ) );
			return $row;
		}

		function ruleCard( rule ) {
			var conds = ( rule.conditions && rule.conditions.rules ) || [];
			var $card = $( '<div class="qcld-ca-rule"></div>' );
			var $head = $( '<div class="qcld-ca-rule-head"></div>' ).appendTo( $card );
			$head.append( select( [
				{ value: 'first', label: t( 'first', 'Show first' ) },
				{ value: 'only', label: t( 'only', 'Show only' ) },
				{ value: 'hide', label: t( 'hide', 'Hide' ) },
			], rule.action || 'first', 'qcld-ca-r-action', t( 'action', 'Action' ) ) );
			$head.append( select( $.map( items, function ( it ) {
				return { value: it.id, label: it.label };
			} ), rule.item || ( items[ 0 ] && items[ 0 ].id ), 'qcld-ca-r-item', t( 'item', 'Item' ) ) );
			$head.append( $( '<span class="qcld-ca-when"></span>' ).text( t( 'when', 'when' ) ) );
			$head.append( select( [
				{ value: 'all', label: t( 'all', 'all conditions match' ) },
				{ value: 'any', label: t( 'any', 'any condition matches' ) },
			], ( rule.conditions && rule.conditions.match ) || 'all', 'qcld-ca-r-match', t( 'match', 'Match' ) ) );
			var $conds = $( '<div class="qcld-ca-conds"></div>' ).appendTo( $card );
			$.each( conds.length ? conds : [ {} ], function ( i, c ) {
				$conds.append( conditionRow( c ) );
			} );
			$card.append( $( '<button type="button" class="button-link qcld-ca-c-add"></button>' ).text( t( 'addCondition', 'Add a condition' ) ) );
			$card.append( $( '<label class="qcld-ca-greeting"></label>' ).text( t( 'greeting', 'Line above the menu (optional)' ) ).append( $( '<input type="text" class="qcld-ca-r-greeting">' ).val( rule.greeting || '' ) ) );
			$card.append( $( '<button type="button" class="button qcld-ca-r-remove"></button>' ).text( t( 'removeRule', 'Remove rule' ) ) );
			return $card;
		}

		function collect() {
			var out = [];
			$rules.children( '.qcld-ca-rule' ).each( function () {
				var $r = $( this );
				var conds = [];
				$r.find( '.qcld-ca-cond' ).each( function () {
					conds.push( {
						type: $( this ).find( '.qcld-ca-c-type' ).val(),
						op: $( this ).find( '.qcld-ca-c-op' ).val(),
						value: $( this ).find( '.qcld-ca-c-value' ).val(),
					} );
				} );
				out.push( {
					item: $r.find( '.qcld-ca-r-item' ).val(),
					action: $r.find( '.qcld-ca-r-action' ).val(),
					conditions: { match: $r.find( '.qcld-ca-r-match' ).val(), rules: conds },
					greeting: $r.find( '.qcld-ca-r-greeting' ).val(),
				} );
			} );
			$json.val( JSON.stringify( out ) );
			return out;
		}

		$.each( rules, function ( i, r ) {
			$rules.append( ruleCard( r ) );
		} );
		collect();

		$section.on( 'click', '.qcld-ca-add-rule', function () {
			$rules.append( ruleCard( {} ) );
			collect();
			$rules.children().last().find( 'select' ).first().trigger( 'focus' );
		} );
		// Page rule packs (SR1): the pack's rules for this site's items are added to the editor; they
		// are saved with the form, like rules added by hand.
		$section.on( 'click', '.qcld-ca-pack', function () {
			var $btn = $( this ).prop( 'disabled', true );
			var $note = $section.find( '.qcld-ca-pack-note' );
			$.post( window.ajaxurl, { action: 'qcld_wpbot_menu_pack', nonce: $section.find( '.qcld-ca-p-run' ).data( 'nonce' ), pack: $btn.data( 'pack' ) } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						$note.text( t( 'packFailed', 'The pack could not be added.' ) );
						return;
					}
					$.each( res.data.rules || [], function ( i, r ) {
						$rules.append( ruleCard( r ) );
					} );
					collect();
					var msg = ( res.data.rules || [] ).length + ' ' + t( 'packAdded', 'rules added. Check them in the preview, then save.' );
					if ( res.data.skipped && res.data.skipped.length ) {
						msg += ' ' + t( 'packSkipped', 'Skipped (not in your start menu):' ) + ' ' + res.data.skipped.join( ', ' );
					}
					$note.text( msg );
				} )
				.fail( function () {
					$note.text( t( 'packFailed', 'The pack could not be added.' ) );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
		$section.on( 'click', '.qcld-ca-r-remove', function () {
			$( this ).closest( '.qcld-ca-rule' ).remove();
			collect();
		} );
		$section.on( 'click', '.qcld-ca-c-add', function () {
			$( this ).siblings( '.qcld-ca-conds' ).append( conditionRow( {} ) );
			collect();
		} );
		$section.on( 'click', '.qcld-ca-c-remove', function () {
			$( this ).closest( '.qcld-ca-cond' ).remove();
			collect();
		} );
		// A new condition type changes its comparisons and value field.
		$section.on( 'change', '.qcld-ca-c-type', function () {
			var $row = $( this ).closest( '.qcld-ca-cond' );
			$row.replaceWith( conditionRow( { type: $( this ).val() } ) );
			collect();
		} );
		$section.on( 'change input', '.qcld-ca-rules select, .qcld-ca-rules input', collect );
		$section.closest( 'form' ).on( 'submit', collect );

		// Preview.
		$section.on( 'click', '.qcld-ca-p-run', function () {
			var $out = $section.find( '.qcld-ca-preview-out' ).text( t( 'loading', 'Working…' ) );
			$.post( window.ajaxurl, {
				action: 'qcld_wpbot_menu_preview',
				nonce: $( this ).data( 'nonce' ),
				page_type: $section.find( '.qcld-ca-p-type' ).val(),
				title: $section.find( '.qcld-ca-p-title' ).val(),
				url: $section.find( '.qcld-ca-p-url' ).val(),
				logged_in: $section.find( '.qcld-ca-p-logged' ).is( ':checked' ) ? 1 : '',
				question: $section.find( '.qcld-ca-p-question' ).val(),
				rules: JSON.stringify( collect() ),
			} ).done( function ( res ) {
				$out.empty();
				if ( ! res || ! res.success ) {
					$out.text( t( 'failed', 'The preview could not run.' ) );
					return;
				}
				var d = res.data;
				if ( d.greeting ) {
					$( '<p class="qcld-ca-p-greeting"></p>' ).text( d.greeting ).appendTo( $out );
				}
				$( '<h4></h4>' ).text( t( 'firstMenu', 'Start menu on this page' ) ).appendTo( $out );
				var $m = $( '<div class="qcld-mb-preview-row qcld-ca-p-menu"></div>' ).appendTo( $out );
				$.each( d.menu, function ( i, l ) {
					$( '<span class="qcld-mb-chip"></span>' ).text( l ).appendTo( $m );
				} );
				if ( $section.find( '.qcld-ca-p-question' ).val() ) {
					$( '<h4></h4>' ).text( t( 'afterAnswer', 'Related buttons after this question' ) ).appendTo( $out );
					var $r = $( '<div class="qcld-mb-preview-row qcld-ca-p-related"></div>' ).appendTo( $out );
					if ( ! d.related.length ) {
						$r.text( t( 'noRelated', 'No item matches closely enough: the whole start menu shows.' ) );
					}
					$.each( d.related, function ( i, l ) {
						$( '<span class="qcld-mb-chip"></span>' ).text( l ).appendTo( $r );
					} );
				}
			} ).fail( function () {
				$out.text( t( 'failed', 'The preview could not run.' ) );
			} );
		} );

		// Item keywords (SR3): Write with AI and Reset.
		var $kw = $section.find( '#qcld-ca-keywords' );
		var $status = $kw.find( '.qcld-ca-ai-status' );
		var nonce = $kw.data( 'nonce' );
		$kw.on( 'click', '.qcld-ca-ai-write', function () {
			var $btn = $( this ).prop( 'disabled', true );
			$status.text( t( 'writing', 'Writing…' ) );
			$.post( window.ajaxurl, { action: 'qcld_wpbot_menu_profiles_write', nonce: nonce } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						$status.text( ( res && res.data && res.data.message ) || t( 'writeFailed', 'The keywords could not be written.' ) );
						return;
					}
					$.each( res.data.profiles || {}, function ( key, p ) {
						var $row = $kw.find( 'tr' ).filter( function () {
							return $( this ).attr( 'data-key' ) === key;
						} );
						if ( ! $row.length || p.edited || ! p.keywords ) {
							return;
						}
						$row.find( '.qcld-ca-desc' ).val( p.description );
						$row.find( '.qcld-ca-words' ).val( p.keywords );
						$row.find( '.qcld-ca-badge' ).text( t( 'byAi', 'Written by AI' ) );
					} );
					$status.text( t( 'written', 'Done. Your own edits were kept.' ) );
				} )
				.fail( function () {
					$status.text( t( 'writeFailed', 'The keywords could not be written.' ) );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
		$kw.on( 'click', '.qcld-ca-kw-reset', function () {
			var $btn = $( this );
			var $row = $btn.closest( 'tr' );
			$.post( window.ajaxurl, { action: 'qcld_wpbot_menu_profiles_reset', nonce: nonce, key: $row.attr( 'data-key' ) } )
				.done( function ( res ) {
					if ( res && res.success ) {
						$row.find( '.qcld-ca-desc, .qcld-ca-words' ).val( '' );
						$row.find( '.qcld-ca-badge' ).text( '' );
						$btn.remove();
					}
				} );
		} );
	} );
}( window.jQuery ) );

/**
 * Start Menu > Items > Suggested questions (SR4): add a row, and Suggest questions with AI.
 */
( function ( $ ) {
	'use strict';

	var i18n = window.qcldContextAware || {};
	var t = function ( key, fallback ) {
		return i18n[ key ] || fallback;
	};

	$( function () {
		var $box = $( '#qcld-menu-questions' );
		if ( ! $box.length ) {
			return;
		}
		var $body = $box.find( '.qcld-mq-table tbody' );
		function row( q, i ) {
			var name = 'qcld_wpbot_menu_questions[' + i + ']';
			var $tr = $( '<tr></tr>' );
			$tr.append( $( '<td></td>' ).append( $( '<input type="checkbox" value="1">' ).attr( 'name', name + '[on]' ).prop( 'checked', !! q.on ).attr( 'aria-label', t( 'showQuestion', 'Show this question' ) ) ) );
			$tr.append(
				$( '<td></td>' )
					.append( $( '<input type="text" class="qcld-mq-text" maxlength="120">' ).attr( 'name', name + '[text]' ).val( q.text || '' ).attr( 'aria-label', t( 'question', 'Question' ) ) )
					.append( $( '<input type="hidden">' ).attr( 'name', name + '[source]' ).val( q.source || 'owner' ) )
			);
			var $rm = $( '<label class="qcld-mq-remove"></label>' ).append( $( '<input type="checkbox" value="1">' ).attr( 'name', name + '[remove]' ) ).append( ' ' + t( 'remove', 'Remove' ) );
			var $td = $( '<td></td>' ).append( $rm );
			if ( 'ai' === q.source ) {
				$td.append( ' ' ).append( $( '<span class="qcld-ca-badge"></span>' ).text( t( 'suggestedByAi', 'Suggested by AI' ) ) );
			}
			$tr.append( $td );
			return $tr;
		}
		$box.on( 'click', '.qcld-mq-add', function () {
			var $tr = row( { on: true, source: 'owner' }, $body.children().length );
			$body.append( $tr );
			$tr.find( '.qcld-mq-text' ).trigger( 'focus' );
		} );
		$box.on( 'click', '.qcld-mq-write', function () {
			var $btn = $( this ).prop( 'disabled', true );
			var $status = $box.find( '.qcld-mq-status' );
			$status.text( t( 'writing', 'Writing…' ) );
			$.post( window.ajaxurl, { action: 'qcld_wpbot_menu_questions_write', nonce: $box.data( 'nonce' ) } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						$status.text( ( res && res.data && res.data.message ) || t( 'questionsFailed', 'No questions could be suggested.' ) );
						return;
					}
					$body.empty();
					$.each( res.data.questions || [], function ( i, q ) {
						$body.append( row( q, i ) );
					} );
					$status.text( t( 'questionsAdded', 'New suggestions added. Tick the ones to show, then save.' ) );
				} )
				.fail( function () {
					$status.text( t( 'questionsFailed', 'No questions could be suggested.' ) );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	} );
}( window.jQuery ) );
