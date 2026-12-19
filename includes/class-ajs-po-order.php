<?php
/**
 * Orders: save chosen options to the order line items.
 *
 * Each option becomes a visible item meta line ("Size: Large (+$4.50)"), which
 * WooCommerce shows by itself in the admin order screen, order emails, the
 * thank-you page and My Account. Two hidden meta keys keep the raw data:
 *
 *   _ajs_po_values  field ID => value (used by "Order again")
 *   _ajs_po_lines   priced lines at the time of the order (for reports/integrations)
 *
 * Everything goes through WC_Order_Item_Product, so it works with HPOS and
 * with both the classic and the block checkout.
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order integration.
 */
class AJS_PO_Order {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'add_item_meta' ), 10, 3 );
	}

	/**
	 * Copy the options from the cart item to the order item.
	 *
	 * @param WC_Order_Item_Product $item     Order item.
	 * @param string                $cart_key Cart item key.
	 * @param array                 $values   Cart item.
	 */
	public static function add_item_meta( $item, $cart_key, $values ) {
		if ( empty( $values['ajs_po']['values'] ) ) {
			return;
		}

		$lines = AJS_PO_Cart::get_lines( $values );

		foreach ( $lines as $line ) {
			$item->add_meta_data( $line['label'], AJS_PO_Cart::line_text( $line ) );
		}

		$item->add_meta_data( '_ajs_po_values', $values['ajs_po']['values'], true );
		$item->add_meta_data( '_ajs_po_lines', $lines, true );

		/**
		 * Fires after options are added to an order item (the upload handler moves files here).
		 *
		 * @param WC_Order_Item_Product $item   Order item.
		 * @param array                 $values Cart item.
		 * @param array                 $lines  Priced lines.
		 */
		do_action( 'ajs_po_order_item_created', $item, $values, $lines );
	}
}
