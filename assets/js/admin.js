/**
 * Options tab in the product editor: add, remove, reorder options and choices.
 * Form field names use unique keys, and PHP keeps them in page order, so drag and
 * drop changes the saved order without any extra code.
 */
jQuery( function ( $ ) {
	'use strict';

	var $wrap = $( '.ajs-po-admin' );
	if ( ! $wrap.length ) {
		return;
	}

	var config = window.ajsPoAdmin || {};
	var $list = $wrap.find( '.ajs-po-fields' );
	var counter = 0;

	function uniqueKey( prefix ) {
		counter += 1;
		return prefix + Date.now().toString( 36 ) + counter;
	}

	function template( id ) {
		return $( '#' + id ).html() || '';
	}

	/** Show the parts of a box that fit its type, and only the price types that fit. */
	function applyType( $field ) {
		var type = $field.find( '.ajs-po-type' ).val();

		$field.find( '.ajs-po-section[data-types]' ).each( function () {
			$( this ).toggle( String( $( this ).data( 'types' ) ).split( ' ' ).indexOf( type ) !== -1 );
		} );

		var $priceType = $field.find( '.ajs-po-field-price-type' );
		$priceType.find( 'option' ).each( function () {
			var ok = String( $( this ).data( 'types' ) ).split( ' ' ).indexOf( type ) !== -1;
			$( this ).prop( 'disabled', ! ok ).prop( 'hidden', ! ok );
		} );
		if ( $priceType.find( 'option:selected' ).prop( 'disabled' ) ) {
			$priceType.val( 'none' );
		}

		$field.find( '.ajs-po-field-type' ).text( ( config.types || {} )[ type ] || type );

		// A new choice list starts with one empty row.
		if ( ( config.choiceTypes || [] ).indexOf( type ) !== -1 && ! $field.find( '.ajs-po-choice' ).length ) {
			addChoice( $field );
		}
	}

	function addChoice( $field ) {
		var html = template( 'tmpl-ajs-po-choice' )
			.replace( /__FIELD__/g, $field.data( 'index' ) )
			.replace( /__CHOICE__/g, uniqueKey( 'c' ) );
		var $row = $( html ).appendTo( $field.find( '.ajs-po-choices tbody' ) );
		return $row;
	}

	function updateEmpty() {
		$wrap.find( '.ajs-po-empty' ).prop( 'hidden', $list.find( '.ajs-po-field' ).length > 0 );
	}

	function makeChoicesSortable( $field ) {
		$field.find( '.ajs-po-choices tbody' ).sortable( {
			handle: '.ajs-po-choice-handle',
			axis: 'y',
			helper: function ( event, $tr ) {
				// Keep cell widths while dragging a table row.
				$tr.children().each( function () {
					$( this ).width( $( this ).width() );
				} );
				return $tr;
			},
		} );
	}

	// Existing boxes.
	$list.find( '.ajs-po-field' ).each( function () {
		applyType( $( this ) );
		makeChoicesSortable( $( this ) );
	} );

	$list.sortable( {
		handle: '.ajs-po-field-head .ajs-po-handle',
		items: '> .ajs-po-field',
		axis: 'y',
	} );

	$wrap.on( 'click', '.ajs-po-add-field', function () {
		var html = template( 'tmpl-ajs-po-field' ).replace( /__FIELD__/g, uniqueKey( 'n' ) );
		var $field = $( html ).appendTo( $list );
		applyType( $field );
		makeChoicesSortable( $field );
		updateEmpty();
		$field.find( '.ajs-po-label-input' ).trigger( 'focus' );
	} );

	$wrap.on( 'click', '.ajs-po-remove-field', function () {
		// eslint-disable-next-line no-alert
		if ( window.confirm( config.confirmRemove || 'Remove?' ) ) {
			$( this ).closest( '.ajs-po-field' ).remove();
			updateEmpty();
		}
	} );

	$wrap.on( 'click', '.ajs-po-toggle', function () {
		var $field = $( this ).closest( '.ajs-po-field' );
		$field.toggleClass( 'is-open' );
		$( this ).attr( 'aria-expanded', $field.hasClass( 'is-open' ) ? 'true' : 'false' );
	} );

	$wrap.on( 'change', '.ajs-po-type', function () {
		applyType( $( this ).closest( '.ajs-po-field' ) );
	} );

	$wrap.on( 'input', '.ajs-po-label-input', function () {
		$( this ).closest( '.ajs-po-field' ).find( '.ajs-po-field-title' ).text( $( this ).val() || config.newOption );
	} );

	$wrap.on( 'click', '.ajs-po-add-choice', function () {
		addChoice( $( this ).closest( '.ajs-po-field' ) ).find( 'input[type="text"]' ).first().trigger( 'focus' );
	} );

	$wrap.on( 'click', '.ajs-po-remove-choice', function () {
		$( this ).closest( '.ajs-po-choice' ).remove();
	} );
} );
