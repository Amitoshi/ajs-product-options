<?php
/**
 * Plugin Name:          AJS Product Options & Pricing
 * Plugin URI:           https://github.com/Amitoshi/ajs-product-options
 * Description:          Extra product options (select, radio, checkbox, text, number, file upload) that change the price: fixed amount, percentage or price per unit. No paid add-ons plugin needed.
 * Version:              1.0.0
 * Author:               Amit Jyoti Shaw
 * Author URI:           https://amitjyotishaw.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ajs-product-options
 * Domain Path:          /languages
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.4
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

define( 'AJS_PO_VERSION', '1.0.0' );
define( 'AJS_PO_FILE', __FILE__ );
define( 'AJS_PO_DIR', plugin_dir_path( __FILE__ ) );
define( 'AJS_PO_URL', plugin_dir_url( __FILE__ ) );

/*
 * Order data is written only through WC_Order_Item_Product meta, so HPOS is fine.
 * Prices are set in woocommerce_before_calculate_totals, which the Store API (Cart and
 * Checkout blocks) also runs, and option lines show through woocommerce_get_item_data.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

require_once AJS_PO_DIR . 'includes/class-ajs-po-plugin.php';

register_activation_hook( __FILE__, array( 'AJS_PO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AJS_PO_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'AJS_PO_Plugin', 'instance' ) );
