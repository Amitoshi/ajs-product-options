/**
 * Live price preview for product options.
 *
 * Only a preview: the cart recalculates every price on the server.
 * jQuery is used because WooCommerce's variation form talks through jQuery
 * events (found_variation / reset_data).
 */
( function ( $ ) {
	'use strict';

	function formatPrice( amount, f ) {
		var negative = amount < 0;
		var parts = Math.abs( amount ).toFixed( f.decimals ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, f.thousand );
		var number = parts.join( f.decimal );
		return ( negative ? '-' : '' ) + f.pattern.replace( '%1$s', f.symbol ).replace( '%2$s', number );
	}

	/**
	 * What one rule adds, as displayed. Fixed and per-unit amounts get the tax ratio;
	 * percentages are taken from the displayed base, which already includes it.
	 */
	function amount( rule, base, ratio, units ) {
		var type = rule[ 0 ];
		var value = Number( rule[ 1 ] ) || 0;
		if ( 'fixed' === type ) {
			return value * ratio;
		}
		if ( 'percent' === type ) {
			return ( base || 0 ) * value / 100;
		}
		if ( 'per_unit' === type ) {
			return value * units * ratio;
		}
		return 0;
	}

	function init( box ) {
		var $box = $( box );
		var config = $box.data( 'config' );
		var $totals = $box.find( '.ajs-po-totals' );
		var $form = $box.closest( 'form.cart' );

		if ( ! config || ! $totals.length ) {
			return;
		}

		var base = config.base;

		function optionsTotal() {
			var total = 0;

			config.fields.forEach( function ( field ) {
				var $field = $box.find( '[data-field="' + field.id + '"]' );

				if ( field.choices ) {
					$field.find( 'select, input:checked' ).each( function () {
						var rule = field.choices[ $( this ).val() ];
						if ( rule ) {
							total += amount( rule, base, config.taxRatio, 1 );
						}
					} );
				} else if ( 'number' === field.type ) {
					var units = parseFloat( $field.find( 'input' ).val() );
					if ( ! isNaN( units ) ) {
						total += amount( field.price, base, config.taxRatio, units );
					}
				} else if ( 'file' === field.type ) {
					var input = $field.find( 'input[type="file"]' ).get( 0 );
					if ( input && input.files && input.files.length ) {
						total += amount( field.price, base, config.taxRatio, 1 );
					}
				} else if ( String( $field.find( 'input, textarea' ).val() || '' ).trim() ) {
					total += amount( field.price, base, config.taxRatio, 1 );
				}
			} );

			return total;
		}

		function update() {
			if ( null === base || undefined === base ) {
				$totals.prop( 'hidden', true );
				return;
			}
			var qty = Math.max( 1, parseFloat( $form.find( 'input.qty' ).val() ) || 1 );
			var extra = optionsTotal();

			$totals.find( '.ajs-po-total-options' ).text( formatPrice( extra, config.format ) );
			$totals.find( '.ajs-po-total-final' ).text(
				formatPrice( ( base + extra ) * qty, config.format ) + ( qty > 1 ? ' (' + qty + ' \u00d7 ' + formatPrice( base + extra, config.format ) + ')' : '' )
			);
			$totals.prop( 'hidden', false );
		}

		$box.on( 'change input', update );
		$form.on( 'change input', 'input.qty', update );

		// Variable products: the base price is the chosen variation's price.
		$form.on( 'found_variation', function ( event, variation ) {
			base = Number( variation.display_price );
			update();
		} );
		$form.on( 'reset_data', function () {
			base = null;
			update();
		} );

		update();
	}

	$( function () {
		$( '.ajs-po-options' ).each( function () {
			init( this );
		} );
	} );
} )( jQuery );
