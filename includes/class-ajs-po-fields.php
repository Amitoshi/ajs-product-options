<?php
/**
 * Option field definitions: types, price types, sanitising and reading a product's fields.
 *
 * A product's options are stored in the product meta "_ajs_po_fields" as a list:
 *
 *   array(
 *     'id'          => 'f3a9c1d2',          // stable, used in carts and orders
 *     'label'       => 'Size',
 *     'type'        => 'radio',             // select|radio|checkbox|text|number|file
 *     'required'    => true,
 *     'description' => 'Pick a sticker size',
 *     'price_type'  => 'none',              // for text/number/file fields
 *     'price'       => 0.0,
 *     'min' => 1, 'max' => 100, 'step' => 1, 'unit' => 'cm',   // number fields
 *     'max_length'  => 100,                 // text fields
 *     'choices'     => array(               // select/radio/checkbox fields
 *       array( 'id' => 'c81be4a0', 'label' => 'Large', 'price_type' => 'fixed', 'price' => 2.5 ),
 *     ),
 *   )
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Field schema helpers.
 */
class AJS_PO_Fields {

	const META_KEY   = '_ajs_po_fields';
	const MAX_FIELDS = 50;
	const MAX_CHOICE = 50;

	/**
	 * Field types.
	 *
	 * @return array type => label
	 */
	public static function types() {
		return array(
			'select'   => __( 'Dropdown', 'ajs-product-options' ),
			'radio'    => __( 'Radio buttons', 'ajs-product-options' ),
			'checkbox' => __( 'Checkboxes', 'ajs-product-options' ),
			'text'     => __( 'Text', 'ajs-product-options' ),
			'number'   => __( 'Number (price per unit)', 'ajs-product-options' ),
			'file'     => __( 'File upload', 'ajs-product-options' ),
		);
	}

	/**
	 * Types that have a list of choices.
	 *
	 * @return string[]
	 */
	public static function choice_types() {
		return array( 'select', 'radio', 'checkbox' );
	}

	/**
	 * Price types and the field types they apply to.
	 *
	 * - fixed:    amount added to the unit price
	 * - percent:  percentage of the product's own price
	 * - per_unit: entered number x amount (e.g. 12 cm x 0.50)
	 *
	 * @return array price type => array( label, types )
	 */
	public static function price_types() {
		return array(
			'none'     => array(
				'label' => __( 'No extra cost', 'ajs-product-options' ),
				'types' => array( 'select', 'radio', 'checkbox', 'text', 'number', 'file' ),
			),
			'fixed'    => array(
				'label' => __( 'Fixed amount', 'ajs-product-options' ),
				'types' => array( 'select', 'radio', 'checkbox', 'text', 'file' ),
			),
			'percent'  => array(
				'label' => __( 'Percentage of price', 'ajs-product-options' ),
				'types' => array( 'select', 'radio', 'checkbox', 'text' ),
			),
			'per_unit' => array(
				'label' => __( 'Price per unit', 'ajs-product-options' ),
				'types' => array( 'number' ),
			),
		);
	}

	/**
	 * Options of a product. Variations use their parent's options.
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return array[]
	 */
	public static function get_for_product( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( $product ) : $product;
		if ( ! $product instanceof WC_Product ) {
			return array();
		}
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
			if ( ! $product ) {
				return array();
			}
		}

		$fields = $product->get_meta( self::META_KEY, true );
		$fields = is_array( $fields ) ? $fields : array();

		/**
		 * Filters the option fields of a product.
		 *
		 * @param array      $fields  Fields.
		 * @param WC_Product $product Product (the parent for variations).
		 */
		return apply_filters( 'ajs_po_product_fields', $fields, $product );
	}

	/**
	 * Does the product have options?
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return bool
	 */
	public static function has_fields( $product ) {
		return (bool) self::get_for_product( $product );
	}

	/**
	 * Clean field settings posted from the product editor (or anywhere else).
	 * Fields without a label, and choice fields without choices, are dropped.
	 *
	 * @param mixed $raw Raw posted array.
	 * @return array[]
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$types       = self::types();
		$price_types = self::price_types();
		$clean       = array();
		$used_ids    = array();

		foreach ( $raw as $field ) {
			if ( ! is_array( $field ) || count( $clean ) >= self::MAX_FIELDS ) {
				continue;
			}

			$label = isset( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : '';
			$type  = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : '';
			if ( '' === $label || ! isset( $types[ $type ] ) ) {
				continue;
			}

			$item = array(
				'id'          => self::clean_id( $field['id'] ?? '', 'f', $used_ids ),
				'label'       => $label,
				'type'        => $type,
				'required'    => ! empty( $field['required'] ),
				'description' => isset( $field['description'] ) ? sanitize_text_field( (string) $field['description'] ) : '',
			);

			if ( in_array( $type, self::choice_types(), true ) ) {
				$item['choices'] = array();
				foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
					if ( ! is_array( $choice ) || count( $item['choices'] ) >= self::MAX_CHOICE ) {
						continue;
					}
					$choice_label = isset( $choice['label'] ) ? sanitize_text_field( (string) $choice['label'] ) : '';
					if ( '' === $choice_label ) {
						continue;
					}
					$item['choices'][] = array(
						'id'         => self::clean_id( $choice['id'] ?? '', 'c', $used_ids ),
						'label'      => $choice_label,
						'price_type' => self::clean_price_type( $choice['price_type'] ?? 'none', $type, $price_types ),
						'price'      => self::clean_amount( $choice['price'] ?? 0 ),
					);
				}
				if ( ! $item['choices'] ) {
					continue;
				}
			} else {
				$item['price_type'] = self::clean_price_type( $field['price_type'] ?? 'none', $type, $price_types );
				$item['price']      = self::clean_amount( $field['price'] ?? 0 );
			}

			if ( 'number' === $type ) {
				$min          = self::clean_amount( $field['min'] ?? 0 );
				$max          = self::clean_amount( $field['max'] ?? 0 );
				$item['min']  = max( 0.0, $min );
				$item['max']  = $max > $item['min'] ? $max : 0.0; // 0 = no maximum.
				$item['step'] = max( 0.0001, self::clean_amount( $field['step'] ?? 1 ) ?: 1.0 );
				$item['unit'] = isset( $field['unit'] ) ? substr( sanitize_text_field( (string) $field['unit'] ), 0, 20 ) : '';
			}

			if ( 'text' === $type ) {
				$length             = absint( $field['max_length'] ?? 100 );
				$item['max_length'] = $length ? min( 1000, $length ) : 100;
			}

			$clean[] = $item;
		}

		/**
		 * Filters option fields after they are cleaned, before they are saved.
		 *
		 * @param array $clean Clean fields.
		 * @param mixed $raw   Raw input.
		 */
		return apply_filters( 'ajs_po_sanitize_fields', $clean, $raw );
	}

	/**
	 * Short price note for a choice or field, e.g. "+$2.50", "+10%", "$0.50 / cm".
	 *
	 * @param string $price_type Price type.
	 * @param float  $price      Amount.
	 * @param string $unit       Unit for per-unit prices.
	 * @return string Plain text (no HTML).
	 */
	public static function price_note( $price_type, $price, $unit = '' ) {
		$price = (float) $price;
		if ( 'none' === $price_type || 0.0 === $price ) {
			return '';
		}

		$sign = $price < 0 ? '-' : '+';
		$abs  = abs( $price );

		switch ( $price_type ) {
			case 'percent':
				return $sign . wc_format_localized_decimal( $abs ) . '%';
			case 'per_unit':
				/* translators: 1: price, 2: unit such as "cm" */
				return sprintf( __( '%1$s / %2$s', 'ajs-product-options' ), self::plain_price( $price ), '' !== $unit ? $unit : __( 'unit', 'ajs-product-options' ) );
			default:
				return $sign . self::plain_price( $abs );
		}
	}

	/**
	 * A price as plain text with the currency symbol (wc_price() returns HTML).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function plain_price( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Keep a valid existing ID, or make a new random one. IDs stay the same when the
	 * admin edits labels, so carts and old orders still match.
	 *
	 * @param mixed  $id     Posted ID.
	 * @param string $prefix "f" for fields, "c" for choices.
	 * @param array  $used   IDs used so far (by reference), to avoid duplicates after copying a row.
	 * @return string
	 */
	private static function clean_id( $id, $prefix, array &$used ) {
		$id = is_string( $id ) ? strtolower( $id ) : '';
		if ( ! preg_match( '/^' . $prefix . '[a-f0-9]{8}$/', $id ) || isset( $used[ $id ] ) ) {
			do {
				$id = $prefix . substr( md5( wp_generate_uuid4() ), 0, 8 );
			} while ( isset( $used[ $id ] ) );
		}
		$used[ $id ] = true;
		return $id;
	}

	/**
	 * Price type, falling back to "none" when it doesn't fit the field type.
	 *
	 * @param mixed  $value       Posted value.
	 * @param string $field_type  Field type.
	 * @param array  $price_types Price type definitions.
	 * @return string
	 */
	private static function clean_price_type( $value, $field_type, array $price_types ) {
		$value = sanitize_key( (string) $value );
		return isset( $price_types[ $value ] ) && in_array( $field_type, $price_types[ $value ]['types'], true ) ? $value : 'none';
	}

	/**
	 * Decimal amount (negative allowed, e.g. a discount choice).
	 *
	 * @param mixed $value Posted value.
	 * @return float
	 */
	private static function clean_amount( $value ) {
		$value = is_scalar( $value ) ? wc_format_decimal( (string) $value ) : '';
		return is_numeric( $value ) ? round( (float) $value, 4 ) : 0.0;
	}
}
