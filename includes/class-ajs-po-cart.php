<?php
/**
 * Add to cart: validation, cart item data, prices and display.
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart integration.
 */
class AJS_PO_Cart {

	/**
	 * Values read during validation, reused when the item is added (same request).
	 *
	 * @var array product ID => values
	 */
	private static $validated = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 3 );
	}

	/**
	 * Check the options before the product is added.
	 *
	 * Runs for the classic form, for ?add-to-cart= links and for the Store API
	 * (blocks). Without posted options, a product with required options can't be added.
	 *
	 * @param bool $passed     Passed so far.
	 * @param int  $product_id Product ID (parent for variations).
	 * @param int  $quantity   Quantity.
	 * @return bool
	 */
	public static function validate( $passed, $product_id, $quantity ) {
		$fields = AJS_PO_Fields::get_for_product( $product_id );
		if ( ! $passed || ! $fields ) {
			return $passed;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked right here.
		$posted = isset( $_POST['ajs_po'] ) && is_array( $_POST['ajs_po'] ) ? wp_unslash( $_POST['ajs_po'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in read().
		$nonce  = isset( $_POST[ AJS_PO_Submission::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ AJS_PO_Submission::NONCE_FIELD ] ) ) : '';
		// phpcs:enable

		/**
		 * Whether to check the product page nonce. Turn off if full-page caching keeps
		 * product pages longer than a nonce lives (12-24 hours).
		 *
		 * @param bool $check Check the nonce.
		 */
		if ( ( $posted || '' !== $nonce ) && apply_filters( 'ajs_po_verify_nonce', true ) && ! wp_verify_nonce( $nonce, AJS_PO_Submission::NONCE_ACTION ) ) {
			wc_add_notice( __( 'This page has expired. Please reload it and choose your options again.', 'ajs-product-options' ), 'error' );
			return false;
		}

		$values = AJS_PO_Submission::read( $fields, $posted );

		/**
		 * Filters the values before validation (the upload handler adds files here).
		 *
		 * @param array $values Values.
		 * @param array $fields Fields.
		 * @param int   $product_id Product ID.
		 */
		$values = apply_filters( 'ajs_po_submitted_values', $values, $fields, $product_id );

		$errors = AJS_PO_Submission::validate( $fields, $values );
		foreach ( $errors as $error ) {
			wc_add_notice( esc_html( $error ), 'error' );
		}
		if ( $errors ) {
			return false;
		}

		self::$validated[ (int) $product_id ] = $values;
		return $passed;
	}

	/**
	 * Values validated earlier in this request.
	 *
	 * @param int $product_id Product ID.
	 * @return array|null
	 */
	public static function get_validated( $product_id ) {
		return self::$validated[ (int) $product_id ] ?? null;
	}
}
