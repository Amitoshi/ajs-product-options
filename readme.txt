=== AJS Product Options & Pricing ===
Contributors: amitoshi
Tags: woocommerce, product options, product add-ons, custom price, file upload
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add product options that change the price: dropdowns, radio buttons, checkboxes, text, numbers and file uploads.

== Description ==

Add extra options to any simple or variable product, without a paid add-ons plugin.

* Field types: dropdown, radio buttons, checkboxes, text, number and file upload.
* Each choice can add a fixed amount or a percentage. Number fields can charge a price per unit (e.g. width x price per cm).
* Required or optional fields, help text, number limits and text length.
* Live price on the product page (options total and final price, with variations and quantity).
* Options are validated, stored with the cart item and priced on the server.
* Choices show in the cart, checkout, mini cart, emails, My Account and the admin order screen.
* File uploads are checked, stored under a random name in a protected folder, and only shop managers can download them.
* Copy options from one product to others.
* "Order again" brings back the same options.
* Works with HPOS and the Cart and Checkout blocks.

= For developers =

Filters: `ajs_po_product_fields`, `ajs_po_sanitize_fields`, `ajs_po_submitted_values`, `ajs_po_validation_errors`, `ajs_po_cart_item_data`, `ajs_po_price_lines`, `ajs_po_base_price`, `ajs_po_cart_item_price`, `ajs_po_allowed_extensions`, `ajs_po_verify_nonce`.

Actions: `ajs_po_options_saved`, `ajs_po_after_fields`, `ajs_po_render_field_{type}`, `ajs_po_order_item_created`.

== Installation ==

1. Upload the `ajs-product-options` folder to `/wp-content/plugins/` and activate it (WooCommerce must be active).
2. Edit a product and open Product data > Options.
3. Store settings: WooCommerce > Settings > Products > Product options.

On nginx, block direct access to `wp-content/uploads/ajs-product-options/` (see README.md).

== Frequently Asked Questions ==

= Are percentages based on the price with other options added? =

No. A percentage is always of the product's (or variation's) own price.

= Does the quantity multiply option prices? =

Yes. Option prices are added to the unit price.

= What happens to uploaded files from abandoned carts? =

They are deleted by a daily task after the number of days set in the settings.

== Screenshots ==

1. Product page with options and live price.
2. Options tab in the product editor.
3. Options in the block cart.

== Changelog ==

= 1.0.0 =
* First release.
