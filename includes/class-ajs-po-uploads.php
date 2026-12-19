<?php
/**
 * File upload options.
 *
 * - Files are checked (size, extension and real content type) before the item is added.
 * - They are stored in wp-content/uploads/ajs-product-options/ under a random name,
 *   never the customer's file name, with .htaccess/index.php so the folder can't be listed.
 * - While the item is in a cart the file sits in tmp/. When the order is created it moves
 *   to orders/. A daily cleanup deletes tmp/ files older than the setting (abandoned carts).
 * - Customers only ever see the original file name. Shop managers get a download link
 *   in the order screen, served through PHP after a capability and nonce check.
 *
 * Stored value: array( 'name' => original name, 'file' => 'tmp/abc123.png', 'type' => mime, 'size' => bytes ).
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uploads.
 */
class AJS_PO_Uploads {

	const DIR       = 'ajs-product-options';
	const CRON_HOOK = 'ajs_po_cleanup_uploads';

	/**
	 * Errors found while reading files in this request.
	 *
	 * @var string[]
	 */
	private static $errors = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'ajs_po_render_field_file', array( __CLASS__, 'render_field' ) );
		add_filter( 'ajs_po_submitted_values', array( __CLASS__, 'read_files' ), 10, 2 );
		add_filter( 'ajs_po_validation_errors', array( __CLASS__, 'add_errors' ) );
		add_action( 'ajs_po_order_item_created', array( __CLASS__, 'move_to_order' ), 10, 2 );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'admin_links' ), 10, 2 );
		add_action( 'admin_post_ajs_po_download', array( __CLASS__, 'download' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'schedule_cleanup' ) );
	}

	/**
	 * File input on the product page.
	 *
	 * @param array $field Field.
	 */
	public static function render_field( array $field ) {
		$extensions = AJS_PO_Settings::allowed_extensions();
		$accept     = implode( ',', array_map( static function ( $ext ) {
			return '.' . $ext;
		}, $extensions ) );

		printf(
			'<input type="file" id="%1$s" name="%2$s" accept="%3$s"%4$s>',
			esc_attr( 'ajs-po-' . $field['id'] ),
			esc_attr( 'ajs_po_file_' . $field['id'] ),
			esc_attr( $accept ),
			! empty( $field['required'] ) ? ' required' : ''
		);
		printf(
			'<p class="ajs-po-help">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: file types, 2: max size in MB */
					__( '%1$s, up to %2$s MB.', 'ajs-product-options' ),
					strtoupper( implode( ', ', $extensions ) ),
					round( AJS_PO_Settings::max_upload_bytes() / MB_IN_BYTES, 1 )
				)
			)
		);
	}

	/**
	 * Check uploaded files and keep the good ones in tmp/.
	 *
	 * @param array $values Values so far.
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function read_files( $values, $fields ) {
		foreach ( $fields as $field ) {
			if ( 'file' !== $field['type'] ) {
				continue;
			}

			$key = 'ajs_po_file_' . $field['id'];
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in AJS_PO_Cart::validate() before this filter runs.
			if ( empty( $_FILES[ $key ] ) || ! is_array( $_FILES[ $key ] ) || ! isset( $_FILES[ $key ]['error'] ) || is_array( $_FILES[ $key ]['error'] ) ) {
				continue;
			}
			$upload = $_FILES[ $key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- each part is checked below.

			if ( UPLOAD_ERR_NO_FILE === (int) $upload['error'] ) {
				continue;
			}

			$stored = self::store_upload( $upload, $field );
			if ( is_wp_error( $stored ) ) {
				self::$errors[] = $stored->get_error_message();
				continue;
			}
			$values[ $field['id'] ] = $stored;
		}
		return $values;
	}

	/**
	 * Merge file errors into the validation errors.
	 *
	 * @param string[] $errors Errors.
	 * @return string[]
	 */
	public static function add_errors( $errors ) {
		$errors       = array_merge( $errors, self::$errors );
		self::$errors = array();
		return $errors;
	}

	/**
	 * Validate one upload and move it into tmp/.
	 *
	 * @param array $upload $_FILES entry.
	 * @param array $field  Field.
	 * @return array|WP_Error Stored value.
	 */
	private static function store_upload( array $upload, array $field ) {
		$label = $field['label'];
		$error = (int) $upload['error'];

		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error || (int) $upload['size'] > AJS_PO_Settings::max_upload_bytes() ) {
			/* translators: 1: option label, 2: size in MB */
			return new WP_Error( 'ajs_po_size', sprintf( __( '"%1$s": the file is larger than %2$s MB.', 'ajs-product-options' ), $label, round( AJS_PO_Settings::max_upload_bytes() / MB_IN_BYTES, 1 ) ) );
		}
		if ( UPLOAD_ERR_OK !== $error || empty( $upload['tmp_name'] ) || ! is_uploaded_file( $upload['tmp_name'] ) ) {
			/* translators: %s: option label */
			return new WP_Error( 'ajs_po_upload', sprintf( __( '"%s": the file could not be uploaded. Please try again.', 'ajs-product-options' ), $label ) );
		}

		// Checks the extension and, for images and other known types, the real content.
		$name  = sanitize_file_name( wp_basename( (string) $upload['name'] ) );
		$check = wp_check_filetype_and_ext( $upload['tmp_name'], $name );
		$ext   = strtolower( (string) $check['ext'] );

		if ( ! $ext || ! $check['type'] || ! in_array( $ext, AJS_PO_Settings::allowed_extensions(), true ) ) {
			/* translators: 1: option label, 2: allowed types */
			return new WP_Error( 'ajs_po_type', sprintf( __( '"%1$s": this file type is not allowed. Allowed: %2$s.', 'ajs-product-options' ), $label, strtoupper( implode( ', ', AJS_PO_Settings::allowed_extensions() ) ) ) );
		}

		$dir = self::ensure_dir( 'tmp' );
		if ( ! $dir ) {
			return new WP_Error( 'ajs_po_dir', __( 'Uploads are not possible right now. Please contact the store.', 'ajs-product-options' ) );
		}

		// Random name: the original name is never used on disk.
		$file = 'tmp/' . strtolower( wp_generate_password( 32, false, false ) ) . '.' . $ext;
		if ( ! move_uploaded_file( $upload['tmp_name'], self::base_dir() . '/' . $file ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- standard way to keep an uploaded file.
			/* translators: %s: option label */
			return new WP_Error( 'ajs_po_move', sprintf( __( '"%s": the file could not be saved.', 'ajs-product-options' ), $label ) );
		}

		return array(
			'name' => '' !== $name ? $name : 'file.' . $ext,
			'file' => $file,
			'type' => $check['type'],
			'size' => (int) $upload['size'],
		);
	}

	/**
	 * Move files of an order item from tmp/ to orders/ and update the saved paths.
	 * If checkout runs again for the same cart (e.g. a failed payment is retried),
	 * the file is already in orders/ and is found there.
	 *
	 * @param WC_Order_Item_Product $item   Order item.
	 * @param array                 $values Cart item.
	 */
	public static function move_to_order( $item, $values ) {
		$saved   = $item->get_meta( '_ajs_po_values', true );
		$changed = false;

		foreach ( AJS_PO_Fields::get_for_product( $values['product_id'] ) as $field ) {
			$id = $field['id'];
			if ( 'file' !== $field['type'] || empty( $saved[ $id ]['file'] ) ) {
				continue;
			}

			$name = wp_basename( $saved[ $id ]['file'] );
			$dest = 'orders/' . $name;

			if ( self::ensure_dir( 'orders' ) ) {
				$src_path  = self::path( $saved[ $id ]['file'] );
				$dest_path = self::base_dir() . '/' . $dest;
				if ( $src_path && ! file_exists( $dest_path ) ) {
					rename( $src_path, $dest_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- same filesystem, inside uploads.
				}
				if ( file_exists( $dest_path ) ) {
					$saved[ $id ]['file'] = $dest;
					$changed              = true;
				}
			}
		}

		if ( $changed ) {
			$item->update_meta_data( '_ajs_po_values', $saved );
		}
	}

	/**
	 * Download links under the item in the admin order screen.
	 *
	 * @param int           $item_id Item ID.
	 * @param WC_Order_Item $item    Item.
	 */
	public static function admin_links( $item_id, $item ) {
		if ( ! $item instanceof WC_Order_Item_Product || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$saved = $item->get_meta( '_ajs_po_values', true );
		if ( ! is_array( $saved ) ) {
			return;
		}

		foreach ( $saved as $field_id => $value ) {
			if ( ! is_array( $value ) || empty( $value['file'] ) ) {
				continue;
			}
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'ajs_po_download',
						'item'   => (int) $item_id,
						'field'  => rawurlencode( (string) $field_id ),
					),
					admin_url( 'admin-post.php' )
				),
				'ajs_po_download_' . (int) $item_id
			);
			printf(
				'<p class="ajs-po-file-link"><a class="button button-small" href="%1$s">%2$s</a> <span class="description">%3$s</span></p>',
				esc_url( $url ),
				esc_html__( 'Download customer file', 'ajs-product-options' ),
				esc_html( $value['name'] . ' (' . size_format( (int) $value['size'] ) . ')' )
			);
		}
	}

	/**
	 * Stream a customer file to a shop manager.
	 */
	public static function download() {
		$item_id  = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		$field_id = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to download this file.', 'ajs-product-options' ), 403 );
		}
		check_admin_referer( 'ajs_po_download_' . $item_id );

		$item  = WC_Order_Factory::get_order_item( $item_id );
		$saved = $item instanceof WC_Order_Item_Product ? $item->get_meta( '_ajs_po_values', true ) : null;
		$value = is_array( $saved ) && isset( $saved[ $field_id ]['file'] ) ? $saved[ $field_id ] : null;
		$path  = $value ? self::path( $value['file'] ) : false;

		if ( ! $path ) {
			wp_die( esc_html__( 'File not found.', 'ajs-product-options' ), 404 );
		}

		nocache_headers();
		header( 'Content-Type: ' . ( $value['type'] ? $value['type'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', sanitize_file_name( $value['name'] ) ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Daily: delete tmp/ files older than the setting (carts that never became orders).
	 */
	public static function cleanup() {
		$dir = self::base_dir() . '/tmp';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$days   = max( 1, absint( get_option( 'ajs_po_cleanup_days', 7 ) ) );
		$cutoff = time() - $days * DAY_IN_SECONDS;

		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) && ! in_array( basename( $file ), array( 'index.php', '.htaccess' ), true ) && filemtime( $file ) < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Make sure the daily cleanup is scheduled.
	 */
	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Remove the scheduled cleanup (deactivation).
	 */
	public static function unschedule_cleanup() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Base folder: wp-content/uploads/ajs-product-options.
	 *
	 * @return string
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( $uploads['basedir'] ) . '/' . self::DIR;
	}

	/**
	 * Absolute path of a stored file, only if it really is inside our folder.
	 *
	 * @param string $relative Stored path, e.g. "orders/abc.png".
	 * @return string|false
	 */
	public static function path( $relative ) {
		$base = realpath( self::base_dir() );
		$path = realpath( self::base_dir() . '/' . ltrim( (string) $relative, '/\\' ) );

		if ( ! $base || ! $path || ! is_file( $path ) ) {
			return false;
		}
		// Blocks "../" tricks: the real path must start with our folder.
		return 0 === strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $base ) ) ) ? $path : false;
	}

	/**
	 * Create a sub folder (and the protection files) if needed.
	 *
	 * @param string $sub "tmp" or "orders".
	 * @return bool
	 */
	private static function ensure_dir( $sub ) {
		$base = self::base_dir();
		$dir  = $base . '/' . $sub;

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		foreach ( array( $base, $dir ) as $folder ) {
			if ( ! file_exists( $folder . '/index.php' ) ) {
				file_put_contents( $folder . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		// Apache: no direct access at all (downloads go through PHP). On nginx, add a rule (see README).
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			file_put_contents( $base . '/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return true;
	}
}
