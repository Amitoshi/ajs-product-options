<?php
/**
 * Runs when the plugin is deleted.
 *
 * Only when "Delete data on uninstall" is on: removes the settings, every product's
 * options and files left in carts. Orders are never changed: their option lines and
 * the files attached to them (uploads/ajs-product-options/orders) are kept.
 *
 * @package AJS_Product_Options
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'ajs_po_cleanup_uploads' );

if ( 'yes' !== get_option( 'ajs_po_delete_data', 'no' ) ) {
	return;
}

foreach ( array( 'ajs_po_show_totals', 'ajs_po_max_upload_mb', 'ajs_po_file_types', 'ajs_po_cleanup_days', 'ajs_po_delete_data' ) as $ajs_po_option ) {
	delete_option( $ajs_po_option );
}

// Product options (one meta key per product).
delete_post_meta_by_key( '_ajs_po_fields' );

// Files from carts that never became orders.
$ajs_po_uploads = wp_upload_dir( null, false );
$ajs_po_tmp     = untrailingslashit( $ajs_po_uploads['basedir'] ) . '/ajs-product-options/tmp';
if ( is_dir( $ajs_po_tmp ) ) {
	foreach ( (array) glob( $ajs_po_tmp . '/*' ) as $ajs_po_file ) {
		if ( is_file( $ajs_po_file ) ) {
			wp_delete_file( $ajs_po_file );
		}
	}
	rmdir( $ajs_po_tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
