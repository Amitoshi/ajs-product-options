<?php
/**
 * Reads and validates what the customer chose on the product page.
 *
 * Values are keyed by field ID:
 *   select/radio => choice ID        checkbox => array of choice IDs
 *   text         => string           number   => float
 *   file         => array( name, path, type, size ) (see AJS_PO_Uploads)
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Submission parser.
 */
class AJS_PO_Submission {

	const NONCE_ACTION = 'ajs_po_add_to_cart';
	const NONCE_FIELD  = 'ajs_po_nonce';

	/**
	 * Clean values from a posted array. Unknown fields and choices are ignored.
	 * Does not check "required"; see validate().
	 *
	 * @param array $fields Product option fields.
	 * @param array $posted Posted values, already unslashed (wp_unslash( $_POST["ajs_po"] )).
	 * @return array field ID => value
	 */
	public static function read( array $fields, array $posted ) {
		$values = array();

		foreach ( $fields as $field ) {
			$id  = $field['id'];
			$raw = $posted[ $id ] ?? null;

			switch ( $field['type'] ) {
				case 'select':
				case 'radio':
					$choice = is_scalar( $raw ) ? sanitize_key( (string) $raw ) : '';
					if ( '' !== $choice && self::find_choice( $field, $choice ) ) {
						$values[ $id ] = $choice;
					}
					break;

				case 'checkbox':
					$picked = array();
					foreach ( (array) $raw as $choice ) {
						$choice = is_scalar( $choice ) ? sanitize_key( (string) $choice ) : '';
						if ( '' !== $choice && self::find_choice( $field, $choice ) ) {
							$picked[] = $choice;
						}
					}
					if ( $picked ) {
						$values[ $id ] = array_values( array_unique( $picked ) );
					}
					break;

				case 'text':
					$text = is_scalar( $raw ) ? trim( sanitize_text_field( (string) $raw ) ) : '';
					if ( '' !== $text ) {
						$values[ $id ] = $text;
					}
					break;

				case 'number':
					$number = is_scalar( $raw ) ? wc_format_decimal( (string) $raw ) : '';
					if ( '' !== $number && is_numeric( $number ) ) {
						$values[ $id ] = (float) $number;
					}
					break;
			}
		}

		return $values;
	}

	/**
	 * Check values against the field rules.
	 *
	 * @param array $fields Fields.
	 * @param array $values Values from read() (plus files).
	 * @return string[] Error messages (plain text).
	 */
	public static function validate( array $fields, array $values ) {
		$errors = array();

		foreach ( $fields as $field ) {
			$id    = $field['id'];
			$label = $field['label'];
			$has   = isset( $values[ $id ] ) && array() !== $values[ $id ] && '' !== $values[ $id ];

			if ( ! $has ) {
				if ( ! empty( $field['required'] ) ) {
					/* translators: %s: option label */
					$errors[] = sprintf( __( '"%s" is required.', 'ajs-product-options' ), $label );
				}
				continue;
			}

			$value = $values[ $id ];

			if ( 'text' === $field['type'] && function_exists( 'mb_strlen' ) && mb_strlen( $value ) > (int) $field['max_length'] ) {
				/* translators: 1: option label, 2: max characters */
				$errors[] = sprintf( __( '"%1$s" can be at most %2$d characters.', 'ajs-product-options' ), $label, (int) $field['max_length'] );
			}

			if ( 'number' === $field['type'] ) {
				$min  = (float) $field['min'];
				$max  = (float) $field['max'];
				$step = (float) $field['step'];

				if ( $value < $min || ( $max > 0 && $value > $max ) ) {
					$errors[] = $max > 0
						/* translators: 1: option label, 2: minimum, 3: maximum */
						? sprintf( __( '"%1$s" must be between %2$s and %3$s.', 'ajs-product-options' ), $label, wc_format_localized_decimal( $min ), wc_format_localized_decimal( $max ) )
						/* translators: 1: option label, 2: minimum */
						: sprintf( __( '"%1$s" must be at least %2$s.', 'ajs-product-options' ), $label, wc_format_localized_decimal( $min ) );
				} elseif ( $step > 0 ) {
					$steps = ( $value - $min ) / $step;
					if ( abs( $steps - round( $steps ) ) > 0.0001 ) {
						/* translators: 1: option label, 2: step */
						$errors[] = sprintf( __( '"%1$s" must be in steps of %2$s.', 'ajs-product-options' ), $label, wc_format_localized_decimal( $step ) );
					}
				}
			}
		}

		/**
		 * Filters validation errors for a product's options.
		 *
		 * @param string[] $errors Errors.
		 * @param array    $fields Fields.
		 * @param array    $values Values.
		 */
		return apply_filters( 'ajs_po_validation_errors', $errors, $fields, $values );
	}

	/**
	 * Find a choice of a field by ID.
	 *
	 * @param array  $field     Field.
	 * @param string $choice_id Choice ID.
	 * @return array|null
	 */
	public static function find_choice( array $field, $choice_id ) {
		foreach ( $field['choices'] ?? array() as $choice ) {
			if ( $choice['id'] === $choice_id ) {
				return $choice;
			}
		}
		return null;
	}
}
