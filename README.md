# AJS Product Options & Pricing

Extra product options that change the price, without a paid add-ons plugin.
For stores that sell things made to order: stickers, prints, signs, engraving, custom clothing.

It grew out of a real store I built (Sticker Orchard): stickers had size and lamination
options with their own prices, plus an artwork upload. This plugin does that in a reusable way.

![Product page with options and live price](screenshots/product-page.png)

## Features

- An **Options** tab in the product editor (simple and variable products).
- Field types: **dropdown, radio buttons, checkboxes, text, number, file upload**.
- Each choice can add a **fixed amount** or a **percentage** of the product price.
  A number field can charge a **price per unit** (e.g. width × $0.40 per cm).
- Required or optional fields, help text, min/max/step for numbers, max length for text.
- **Live price** on the product page: options total and final price, including the chosen
  variation and the quantity.
- Validation on add to cart, then the options are stored with the cart item, the price is
  recalculated on the server, and the choices show in **cart, checkout, mini cart, order
  emails, My Account and the admin order screen**.
- **File uploads** checked for size and real file type, stored under a random name in a
  protected folder; only shop managers get a download link.
- **Copy options** to other products from the same tab.
- **Order again** puts the same options back in the cart (if they still exist).

## Requirements

- WordPress 6.2+, PHP 7.4+, WooCommerce 8.0+ (tested with WordPress 7.2 and WooCommerce 11.4)
- A product page that uses WooCommerce's classic add-to-cart form (classic themes such as
  Storefront). Block-theme product templates are not tested yet.

## Install

1. Copy the `ajs-product-options` folder to `wp-content/plugins/` and activate it.
2. Edit a product, open **Product data > Options**, click **Add option**.
3. Store-wide settings: **WooCommerce > Settings > Products > Product options**.

## How prices work

Option amounts are added to the unit price, so the cart multiplies them by the quantity.

| Price type | Example | Adds per item |
|---|---|---|
| Fixed amount | Large +4.50 | 4.50 |
| Percentage | Gloss +10% on a 5.00 product | 0.50 (of the product's own price) |
| Price per unit | Width 10 cm at 0.40 | 4.00 |

Example from the demo store, a 5.00 sticker: Large (+4.50), Gloss (+10%), Kiss-cut (+0.50),
width 10 cm (+4.00), custom text (+1.50) = **16.00 per sticker**.

The cart price is always worked out on the server from the product's current price, in
`woocommerce_before_calculate_totals`. The live price on the product page is only a preview.

## Settings

| Setting | Default |
|---|---|
| Price summary on the product page | On |
| Max upload size (MB) | 5 (also capped by the server limit) |
| Allowed file types | jpg, jpeg, png, webp, pdf (only types WordPress allows) |
| Remove unused uploads after (days) | 7 |
| Delete data on uninstall | Off |

## Data

- Product options: product meta `_ajs_po_fields` (array of fields with stable IDs).
- Cart item: `ajs_po.values` (field ID => value), which also makes different options separate lines.
- Order item: one visible meta line per option (`Size: Large (12 cm) (+$4.50)`), plus hidden
  `_ajs_po_values` and `_ajs_po_lines`.
- Files: `wp-content/uploads/ajs-product-options/tmp` while in a cart, `orders/` after checkout.

## Uploaded files and nginx

The folder has an `.htaccess` that blocks direct access on Apache. **nginx ignores .htaccess**,
so add this to the site config:

```nginx
location ^~ /wp-content/uploads/ajs-product-options/ {
    deny all;
}
```

Without it the files are still never linked anywhere public: names are 32 random characters,
customers only see their original file name, and admins download through PHP.

## Hooks

**Filters**

| Hook | Use it to |
|---|---|
| `ajs_po_product_fields` | Change a product's fields (e.g. add global options to a category). |
| `ajs_po_sanitize_fields` | Adjust fields before they're saved. |
| `ajs_po_submitted_values` | Change submitted values before validation. |
| `ajs_po_validation_errors` | Add your own validation rules. |
| `ajs_po_cart_item_data` | Change the data stored with the cart item. |
| `ajs_po_price_lines` | Change how each option is priced. |
| `ajs_po_base_price` | Change the price that options and percentages are based on. |
| `ajs_po_cart_item_price` | Change the final unit price of a line. |
| `ajs_po_allowed_extensions` | Change allowed upload types. |
| `ajs_po_verify_nonce` | Turn off the product page nonce check (see Security). |

**Actions**: `ajs_po_options_saved`, `ajs_po_after_fields`, `ajs_po_render_field_{type}`
(add your own field type), `ajs_po_order_item_created`.

## Security

- Field settings from the editor are cleaned field by field; unknown types and price types
  are dropped. Customer input is checked against the product's fields: only known choices,
  numbers within min/max/step, text length.
- The product form has a nonce. If full-page caching keeps product pages longer than a nonce
  lives (12–24 hours), turn the check off with `add_filter( 'ajs_po_verify_nonce', '__return_false' );`.
  Prices are always calculated on the server, so a stale page can't change what's charged.
- Uploads: size limit, extension and real content type (`wp_check_filetype_and_ext`), random
  stored name, protected folder, download only with `edit_shop_orders` + nonce, and a path check
  so a stored path can't point outside the folder.
- All output is escaped.

## Compatibility

- **HPOS**: compatible; order data goes through `WC_Order_Item_Product` only.
- **Cart and Checkout blocks**: compatible. Prices and option lines work in the block cart and
  checkout (they use the same cart hooks); tested with the block cart.
- Products with options get a "Select options" button in shop lists instead of AJAX add to cart,
  and report `has_options()` so block product grids can do the same. Adding them through the
  Store API without options is refused when a field is required.

## Screenshots

| Product page with live price | Options tab in the product editor | Block cart with the chosen options |
|---|---|---|
| ![](screenshots/product-page.png) | ![](screenshots/editor.png) | ![](screenshots/cart.png) |

## What I'd add next

- Conditional logic (show "Lamination" only when "Large" is picked).
- Option groups saved once and assigned to many products or whole categories.
- One-time fees per order line (e.g. a setup fee that doesn't multiply by quantity).
- Image swatches for choices.
- Unit tests for the pricing and validation classes.

## License

GPLv2 or later.
