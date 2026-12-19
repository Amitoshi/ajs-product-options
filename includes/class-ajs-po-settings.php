<?php
/**
 * Settings: WooCommerce > Settings > Products > Product options.
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Store-wide settings.
 */
class AJS_PO_Settings {

	const SECTION = 'ajs_product_options';

	/**
	 * Add the section link under the Products tab.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Product options', 'ajs-product-options' );
		return $sections;
	}

	/**
	 * Fields of our section.
	 *
	 * @param array  $settings Settings of the current section.
	 * @param string $section  Current section ID.
	 * @return array
	 */
	public static function get_settings( $settings, $section = '' ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		return array(
			array(
				'title' => __( 'Product options', 'ajs-product-options' ),
				'type'  => 'title',
				'desc'  => __( 'Options are added per product, in the "Options" tab of the Product data box. These settings apply to all products.', 'ajs-product-options' ),
				'id'    => 'ajs_po_options',
			),
			array(
				'title'   => __( 'Price summary', 'ajs-product-options' ),
				'desc'    => __( 'Show an options total and the final price under the options on the product page.', 'ajs-product-options' ),
				'id'      => 'ajs_po_show_totals',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'             => __( 'Max upload size (MB)', 'ajs-product-options' ),
				'id'                => 'ajs_po_max_upload_mb',
				'type'              => 'number',
				'default'           => '5',
				'css'               => 'width:80px;',
				'desc_tip'          => __( 'Also limited by the server\'s upload_max_filesize.', 'ajs-product-options' ),
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 100,
					'step' => 1,
				),
			),
			array(
				'title'    => __( 'Allowed file types', 'ajs-product-options' ),
				'id'       => 'ajs_po_file_types',
				'type'     => 'text',
				'default'  => 'jpg,jpeg,png,webp,pdf',
				'desc_tip' => __( 'Comma-separated extensions. Only types WordPress allows for uploads are accepted.', 'ajs-product-options' ),
			),
			array(
				'title'             => __( 'Remove unused uploads after (days)', 'ajs-product-options' ),
				'id'                => 'ajs_po_cleanup_days',
				'type'              => 'number',
				'default'           => '7',
				'css'               => 'width:80px;',
				'desc_tip'          => __( 'Files from carts that never became orders are deleted after this many days.', 'ajs-product-options' ),
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 365,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Delete data on uninstall', 'ajs-product-options' ),
				'desc'    => __( 'Remove plugin settings and product options when the plugin is deleted. Order data and files attached to orders are kept.', 'ajs-product-options' ),
				'id'      => 'ajs_po_delete_data',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ajs_po_options',
			),
		);
	}

	/**
	 * Max upload size in bytes (setting, capped by the server limit).
	 *
	 * @return int
	 */
	public static function max_upload_bytes() {
		$mb = absint( get_option( 'ajs_po_max_upload_mb', 5 ) );
		return (int) min( max( 1, $mb ) * MB_IN_BYTES, wp_max_upload_size() );
	}

	/**
	 * Allowed extensions, limited to what WordPress allows.
	 *
	 * @return string[]
	 */
	public static function allowed_extensions() {
		$wanted  = array_filter( array_map( 'sanitize_key', explode( ',', (string) get_option( 'ajs_po_file_types', 'jpg,jpeg,png,webp,pdf' ) ) ) );
		$allowed = array();
		foreach ( array_keys( get_allowed_mime_types() ) as $pattern ) {
			$allowed = array_merge( $allowed, explode( '|', $pattern ) );
		}

		/**
		 * Filters the file extensions customers may upload.
		 *
		 * @param string[] $extensions Extensions.
		 */
		return apply_filters( 'ajs_po_allowed_extensions', array_values( array_intersect( $wanted, $allowed ) ) );
	}
}
