<?php
/**
 * Main plugin class.
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap.
 */
final class AJS_PO_Plugin {

	/**
	 * Instance.
	 *
	 * @var AJS_PO_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return AJS_PO_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		$this->includes();

		if ( is_admin() ) {
			AJS_PO_Admin::init();
		}

		AJS_PO_Frontend::init();
		AJS_PO_Cart::init();
		AJS_PO_Order::init();
		AJS_PO_Uploads::init();

		add_filter( 'woocommerce_get_sections_products', array( 'AJS_PO_Settings', 'add_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( 'AJS_PO_Settings', 'get_settings' ), 10, 2 );
	}

	/**
	 * Load class files.
	 */
	private function includes() {
		require_once AJS_PO_DIR . 'includes/class-ajs-po-fields.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-settings.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-submission.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-pricing.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-frontend.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-cart.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-order.php';
		require_once AJS_PO_DIR . 'includes/class-ajs-po-uploads.php';
		require_once AJS_PO_DIR . 'includes/admin/class-ajs-po-admin.php';
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'ajs-product-options', false, dirname( plugin_basename( AJS_PO_FILE ) ) . '/languages' );
	}

	/**
	 * Activation.
	 */
	public static function activate() {
	}

	/**
	 * Deactivation: stop the daily upload cleanup. No data is deleted here; see uninstall.php.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'ajs_po_cleanup_uploads' );
	}

	/**
	 * Notice when WooCommerce is missing.
	 */
	public function missing_woocommerce_notice() {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'AJS Product Options & Pricing needs WooCommerce to be installed and active.', 'ajs-product-options' ) . '</p></div>';
		}
	}
}
