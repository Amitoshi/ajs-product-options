<?php
/**
 * Add to cart: validation, cart item data, prices and display.
 *
 * Cart item key "ajs_po" => array( 'values' => field ID => value ).
 * Because the values are part of the cart item data, the same product with
 * different options becomes a separate cart line.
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
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 6 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'from_session' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_prices' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( __CLASS__, 'order_again' ), 10, 2 );
	}

	/**
	 * Check the options before the product is added.
	 *
	 * Runs for the classic form, for ?add-to-cart= links, for the Store API (blocks)
	 * and for "Order again". Without options, a product with required options can't be added.
	 *
	 * @param bool  $passed         Passed so far.
	 * @param int   $product_id     Product ID (parent for variations).
	 * @param int   $quantity       Quantity.
	 * @param int   $variation_id   Variation ID.
	 * @param array $variations     Variation attributes.
	 * @param array $cart_item_data Cart item data (set by "Order again").
	 * @return bool
	 */
	public static function validate( $passed, $product_id, $quantity, $variation_id = 0, $variations = array(), $cart_item_data = array() ) {
		$fields = AJS_PO_Fields::get_for_product( $product_id );
		if ( ! $passed || ! $fields ) {
			return $passed;
		}

		// "Order again": check the saved values against the product's current options.
		if ( isset( $cart_item_data['ajs_po']['values'] ) && is_array( $cart_item_data['ajs_po']['values'] ) ) {
			$saved = $cart_item_data['ajs_po']['values'];

			// Re-read the saved values with today's fields: a deleted field or choice gets dropped.
			$clean = AJS_PO_Submission::read( $fields, $saved );
			foreach ( $fields as $field ) {
				if ( 'file' === $field['type'] && isset( $saved[ $field['id'] ] ) ) {
					$clean[ $field['id'] ] = $saved[ $field['id'] ]; // Files can't be re-read from a form.
				}
			}

			ksort( $clean );
			ksort( $saved );
			$changed = wp_json_encode( $clean ) !== wp_json_encode( $saved );
			$errors  = $changed ? array( 'changed' ) : AJS_PO_Submission::validate( $fields, $clean );

			if ( $errors ) {
				/* translators: %s: product name */
				// WooCommerce runs notices through wp_kses when it prints them; escaping here would show &quot; in the block cart.
				wc_add_notice( sprintf( __( 'The options of "%s" have changed since you ordered it. Please choose them again.', 'ajs-product-options' ), wp_strip_all_tags( get_the_title( $product_id ) ) ), 'error' );
				return false;
			}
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
		 * @param array $values     Values.
		 * @param array $fields     Fields.
		 * @param int   $product_id Product ID.
		 */
		$values = apply_filters( 'ajs_po_submitted_values', $values, $fields, $product_id );

		$errors = AJS_PO_Submission::validate( $fields, $values );
		foreach ( $errors as $error ) {
			wc_add_notice( wp_strip_all_tags( $error ), 'error' ); // Plain text; WooCommerce escapes notices on output.
		}
		if ( $errors ) {
			return false;
		}

		self::$validated[ (int) $product_id ] = $values;
		return $passed;
	}

	/**
	 * Store the validated values with the cart item.
	 *
	 * @param array $data         Cart item data.
	 * @param int   $product_id   Product ID.
	 * @param int   $variation_id Variation ID.
	 * @return array
	 */
	public static function add_cart_item_data( $data, $product_id, $variation_id ) {
		if ( isset( $data['ajs_po'] ) ) {
			return $data; // Already set, e.g. by "Order again".
		}

		$values = self::$validated[ (int) $product_id ] ?? array();
		unset( self::$validated[ (int) $product_id ] );

		if ( $values ) {
			$data['ajs_po'] = array( 'values' => $values );
		}

		/**
		 * Fires when options are attached to a new cart item (the upload handler moves files here).
		 *
		 * @param array $data       Cart item data.
		 * @param int   $product_id Product ID.
		 */
		return apply_filters( 'ajs_po_cart_item_data', $data, $product_id, $variation_id );
	}

	/**
	 * Restore our data when the cart is loaded from the session.
	 *
	 * @param array $item   Cart item.
	 * @param array $stored Stored values.
	 * @return array
	 */
	public static function from_session( $item, $stored ) {
		if ( isset( $stored['ajs_po'] ) && is_array( $stored['ajs_po'] ) ) {
			$item['ajs_po'] = $stored['ajs_po'];
			self::apply_price( $item );
		}
		return $item;
	}

	/**
	 * Set option prices on every cart line (also runs for the Store API / blocks).
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function set_prices( $cart ) {
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['ajs_po'] ) ) {
				self::apply_price( $item );
			}
		}
	}

	/**
	 * Price for one cart line = fresh product price + options.
	 * The base is read from a fresh product object every time, so running this
	 * twice never adds the options twice.
	 *
	 * @param array $item Cart item.
	 */
	public static function apply_price( array $item ) {
		if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
			return;
		}

		$lines = self::get_lines( $item );
		$base  = self::base_price( $item );

		/**
		 * Filters the final unit price of a cart line with options.
		 *
		 * @param float $price Unit price.
		 * @param array $item  Cart item.
		 * @param array $lines Priced option lines.
		 */
		$price = (float) apply_filters( 'ajs_po_cart_item_price', max( 0.0, $base + AJS_PO_Pricing::total( $lines ) ), $item, $lines );

		$item['data']->set_price( $price );
	}

	/**
	 * Priced lines for a cart item.
	 *
	 * @param array $item Cart item.
	 * @return array[]
	 */
	public static function get_lines( array $item ) {
		if ( empty( $item['ajs_po']['values'] ) ) {
			return array();
		}
		return AJS_PO_Pricing::lines(
			AJS_PO_Fields::get_for_product( $item['product_id'] ),
			$item['ajs_po']['values'],
			self::base_price( $item )
		);
	}

	/**
	 * Product price before options.
	 *
	 * @param array $item Cart item.
	 * @return float
	 */
	private static function base_price( array $item ) {
		$product = wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] );
		$base    = $product ? (float) $product->get_price() : 0.0;

		/**
		 * Filters the base price that option prices (and percentages) are added to.
		 *
		 * @param float $base Base price.
		 * @param array $item Cart item.
		 */
		return (float) apply_filters( 'ajs_po_base_price', $base, $item );
	}

	/**
	 * Show the chosen options under the product name in cart, checkout and mini-cart.
	 *
	 * @param array $item_data Existing data.
	 * @param array $item      Cart item.
	 * @return array
	 */
	public static function item_data( $item_data, $item ) {
		foreach ( self::get_lines( $item ) as $line ) {
			$item_data[] = array(
				'key'   => $line['label'],
				'value' => self::line_text( $line ),
			);
		}
		return $item_data;
	}

	/**
	 * "Large (12 cm) (+$4.50)".
	 *
	 * @param array $line Priced line.
	 * @return string
	 */
	public static function line_text( array $line ) {
		$amount = (float) $line['amount'];
		if ( 0.0 === round( $amount, wc_get_price_decimals() ) ) {
			return $line['display'];
		}
		return $line['display'] . ' (' . ( $amount < 0 ? '-' : '+' ) . AJS_PO_Fields::plain_price( abs( $amount ) ) . ')';
	}

	/**
	 * "Order again": put the saved options back on the cart item.
	 *
	 * @param array                 $data Cart item data.
	 * @param WC_Order_Item_Product $item Order item.
	 * @return array
	 */
	public static function order_again( $data, $item ) {
		$values = $item->get_meta( '_ajs_po_values', true );
		if ( is_array( $values ) && $values ) {
			$data['ajs_po'] = array( 'values' => $values );
		}
		return $data;
	}
}
