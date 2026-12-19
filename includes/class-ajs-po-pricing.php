<?php
/**
 * Price calculation for chosen options.
 *
 * All amounts are per item (the cart multiplies by quantity):
 *   fixed    -> + amount
 *   percent  -> + base price x amount / 100
 *   per_unit -> + entered number x amount
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pricing.
 */
class AJS_PO_Pricing {

	/**
	 * One line per answered option, with what it adds to the unit price.
	 *
	 * @param array $fields Fields of the product.
	 * @param array $values Chosen values.
	 * @param float $base   Product (or variation) price before options.
	 * @return array[] Each: field_id, label, type, display, amount.
	 */
	public static function lines( array $fields, array $values, $base ) {
		$lines = array();
		$base  = (float) $base;

		foreach ( $fields as $field ) {
			$id = $field['id'];
			if ( ! isset( $values[ $id ] ) ) {
				continue;
			}
			$value   = $values[ $id ];
			$amount  = 0.0;
			$display = '';

			switch ( $field['type'] ) {
				case 'select':
				case 'radio':
				case 'checkbox':
					$labels = array();
					foreach ( (array) $value as $choice_id ) {
						$choice = AJS_PO_Submission::find_choice( $field, (string) $choice_id );
						if ( $choice ) {
							$labels[] = $choice['label'];
							$amount  += self::amount( $choice['price_type'], (float) $choice['price'], $base, 1.0 );
						}
					}
					$display = implode( ', ', $labels );
					break;

				case 'number':
					$display = wc_format_localized_decimal( (float) $value ) . ( '' !== $field['unit'] ? ' ' . $field['unit'] : '' );
					$amount  = self::amount( $field['price_type'], (float) $field['price'], $base, (float) $value );
					break;

				case 'file':
					$display = is_array( $value ) && isset( $value['name'] ) ? (string) $value['name'] : '';
					$amount  = self::amount( $field['price_type'], (float) $field['price'], $base, 1.0 );
					break;

				default: // text and custom types.
					$display = is_scalar( $value ) ? (string) $value : '';
					$amount  = self::amount( $field['price_type'] ?? 'none', (float) ( $field['price'] ?? 0 ), $base, 1.0 );
			}

			if ( '' === $display ) {
				continue;
			}

			$lines[] = array(
				'field_id' => $id,
				'label'    => $field['label'],
				'type'     => $field['type'],
				'display'  => $display,
				'amount'   => round( $amount, wc_get_price_decimals() + 2 ),
			);
		}

		/**
		 * Filters the priced option lines.
		 *
		 * @param array $lines  Lines.
		 * @param array $fields Fields.
		 * @param array $values Values.
		 * @param float $base   Base price.
		 */
		return apply_filters( 'ajs_po_price_lines', $lines, $fields, $values, $base );
	}

	/**
	 * Sum of the lines.
	 *
	 * @param array[] $lines Lines from lines().
	 * @return float
	 */
	public static function total( array $lines ) {
		return (float) array_sum( wp_list_pluck( $lines, 'amount' ) );
	}

	/**
	 * Amount for one price rule.
	 *
	 * @param string $type     Price type.
	 * @param float  $price    Amount from the settings.
	 * @param float  $base     Product price.
	 * @param float  $quantity Units (for per_unit).
	 * @return float
	 */
	public static function amount( $type, $price, $base, $quantity ) {
		switch ( $type ) {
			case 'fixed':
				return $price;
			case 'percent':
				return $base * $price / 100;
			case 'per_unit':
				return $price * $quantity;
			default:
				return 0.0;
		}
	}
}
