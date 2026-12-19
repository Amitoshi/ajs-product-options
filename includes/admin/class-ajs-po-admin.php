<?php
/**
 * Product editor: the "Options" tab in the Product data box.
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI and saving.
 */
class AJS_PO_Admin {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'copy_notice' ) );
	}

	/**
	 * Add the tab (simple and variable products).
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs['ajs_po'] = array(
			'label'    => __( 'Options', 'ajs-product-options' ),
			'target'   => 'ajs_po_options',
			'class'    => array( 'hide_if_grouped', 'hide_if_external' ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Tab content.
	 */
	public static function render_panel() {
		global $product_object;

		$fields = $product_object instanceof WC_Product ? $product_object->get_meta( AJS_PO_Fields::META_KEY, true ) : array();
		$fields = is_array( $fields ) ? $fields : array();
		$id     = $product_object instanceof WC_Product ? $product_object->get_id() : 0;
		?>
		<div id="ajs_po_options" class="panel woocommerce_options_panel hidden">
			<div class="ajs-po-admin">
				<input type="hidden" name="ajs_po_fields_present" value="1">

				<p class="ajs-po-intro">
					<?php esc_html_e( 'Options are shown above the Add to cart button. Prices are added to the product price for each item in the cart.', 'ajs-product-options' ); ?>
				</p>

				<div class="ajs-po-fields">
					<?php
					foreach ( $fields as $index => $field ) {
						self::render_field( $field, (string) $index, false );
					}
					?>
				</div>

				<p class="ajs-po-empty" <?php echo $fields ? 'hidden' : ''; ?>>
					<?php esc_html_e( 'No options yet.', 'ajs-product-options' ); ?>
				</p>

				<p class="ajs-po-toolbar">
					<button type="button" class="button button-primary ajs-po-add-field"><?php esc_html_e( 'Add option', 'ajs-product-options' ); ?></button>
					<span class="description"><?php esc_html_e( 'Options without a label, and choice lists without choices, are not saved.', 'ajs-product-options' ); ?></span>
				</p>

				<div class="options_group ajs-po-copy">
					<p class="form-field">
						<label for="ajs_po_copy_to"><?php esc_html_e( 'Copy options to', 'ajs-product-options' ); ?></label>
						<select class="wc-product-search" multiple="multiple" style="width:50%;" id="ajs_po_copy_to" name="ajs_po_copy_to[]"
							data-placeholder="<?php esc_attr_e( 'Search for products&hellip;', 'ajs-product-options' ); ?>"
							data-action="woocommerce_json_search_products"
							data-exclude="<?php echo esc_attr( (string) $id ); ?>"></select>
						<?php echo wc_help_tip( __( 'When you update this product, the products chosen here get the same options. Their own options are replaced.', 'ajs-product-options' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() escapes. ?>
					</p>
				</div>

				<script type="text/html" id="tmpl-ajs-po-field">
					<?php self::render_field( array(), '__FIELD__', true ); ?>
				</script>
				<script type="text/html" id="tmpl-ajs-po-choice">
					<?php self::render_choice( '__FIELD__', '__CHOICE__', array() ); ?>
				</script>
			</div>
		</div>
		<?php
	}

	/**
	 * One option box. Also used (with placeholders) as the template for new boxes.
	 *
	 * @param array  $field Field settings.
	 * @param string $index Array index in the form.
	 * @param bool   $open  Start expanded.
	 */
	private static function render_field( array $field, $index, $open ) {
		$field = wp_parse_args(
			$field,
			array(
				'id'          => '',
				'label'       => '',
				'type'        => 'select',
				'required'    => false,
				'description' => '',
				'price_type'  => 'none',
				'price'       => 0,
				'min'         => 0,
				'max'         => 0,
				'step'        => 1,
				'unit'        => '',
				'max_length'  => 100,
				'choices'     => array(),
			)
		);

		$name   = 'ajs_po_fields[' . $index . ']';
		$types  = AJS_PO_Fields::types();
		$uid    = 'ajs-po-' . $index;
		$choice = implode( ' ', AJS_PO_Fields::choice_types() );
		?>
		<div class="ajs-po-field<?php echo $open ? ' is-open' : ''; ?>" data-index="<?php echo esc_attr( $index ); ?>">
			<div class="ajs-po-field-head">
				<span class="ajs-po-handle dashicons dashicons-menu" title="<?php esc_attr_e( 'Drag to reorder', 'ajs-product-options' ); ?>"></span>
				<strong class="ajs-po-field-title"><?php echo esc_html( '' !== $field['label'] ? $field['label'] : __( 'New option', 'ajs-product-options' ) ); ?></strong>
				<span class="ajs-po-field-type"><?php echo esc_html( $types[ $field['type'] ] ?? '' ); ?></span>
				<?php if ( $field['required'] ) : ?>
					<span class="ajs-po-badge"><?php esc_html_e( 'Required', 'ajs-product-options' ); ?></span>
				<?php endif; ?>
				<span class="ajs-po-head-actions">
					<button type="button" class="button-link ajs-po-toggle" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>"><?php esc_html_e( 'Edit', 'ajs-product-options' ); ?></button>
					<button type="button" class="button-link button-link-delete ajs-po-remove-field"><?php esc_html_e( 'Remove', 'ajs-product-options' ); ?></button>
				</span>
			</div>

			<div class="ajs-po-field-body">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $field['id'] ); ?>">

				<div class="ajs-po-row">
					<label for="<?php echo esc_attr( $uid ); ?>-label"><?php esc_html_e( 'Label', 'ajs-product-options' ); ?></label>
					<input type="text" class="ajs-po-label-input" id="<?php echo esc_attr( $uid ); ?>-label" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $field['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Size', 'ajs-product-options' ); ?>">
				</div>

				<div class="ajs-po-row">
					<label for="<?php echo esc_attr( $uid ); ?>-type"><?php esc_html_e( 'Type', 'ajs-product-options' ); ?></label>
					<select class="ajs-po-type" id="<?php echo esc_attr( $uid ); ?>-type" name="<?php echo esc_attr( $name ); ?>[type]">
						<?php foreach ( $types as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $field['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="ajs-po-inline">
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[required]" value="1" <?php checked( $field['required'] ); ?>>
						<?php esc_html_e( 'Required', 'ajs-product-options' ); ?>
					</label>
				</div>

				<div class="ajs-po-row">
					<label for="<?php echo esc_attr( $uid ); ?>-desc"><?php esc_html_e( 'Help text', 'ajs-product-options' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-desc" name="<?php echo esc_attr( $name ); ?>[description]" value="<?php echo esc_attr( $field['description'] ); ?>">
				</div>

				<div class="ajs-po-section" data-types="<?php echo esc_attr( $choice ); ?>">
					<table class="widefat ajs-po-choices">
						<thead>
							<tr>
								<th class="ajs-po-col-handle"></th>
								<th><?php esc_html_e( 'Choice', 'ajs-product-options' ); ?></th>
								<th><?php esc_html_e( 'Price', 'ajs-product-options' ); ?></th>
								<th><?php esc_html_e( 'Amount', 'ajs-product-options' ); ?></th>
								<th class="ajs-po-col-remove"></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $field['choices'] as $c_index => $c ) {
								self::render_choice( $index, (string) $c_index, $c );
							}
							?>
						</tbody>
					</table>
					<p><button type="button" class="button ajs-po-add-choice"><?php esc_html_e( 'Add choice', 'ajs-product-options' ); ?></button></p>
				</div>

				<div class="ajs-po-row ajs-po-section" data-types="text number file">
					<label for="<?php echo esc_attr( $uid ); ?>-ptype"><?php esc_html_e( 'Price', 'ajs-product-options' ); ?></label>
					<select class="ajs-po-field-price-type" id="<?php echo esc_attr( $uid ); ?>-ptype" name="<?php echo esc_attr( $name ); ?>[price_type]">
						<?php foreach ( AJS_PO_Fields::price_types() as $value => $def ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" data-types="<?php echo esc_attr( implode( ' ', $def['types'] ) ); ?>" <?php selected( $field['price_type'], $value ); ?>><?php echo esc_html( $def['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="text" class="wc_input_decimal ajs-po-amount" name="<?php echo esc_attr( $name ); ?>[price]" value="<?php echo esc_attr( wc_format_localized_decimal( $field['price'] ) ); ?>" aria-label="<?php esc_attr_e( 'Amount', 'ajs-product-options' ); ?>">
				</div>

				<div class="ajs-po-row ajs-po-section" data-types="number">
					<label><?php esc_html_e( 'Number', 'ajs-product-options' ); ?></label>
					<span class="ajs-po-mini">
						<?php esc_html_e( 'Min', 'ajs-product-options' ); ?>
						<input type="text" class="wc_input_decimal" name="<?php echo esc_attr( $name ); ?>[min]" value="<?php echo esc_attr( wc_format_localized_decimal( $field['min'] ) ); ?>">
					</span>
					<span class="ajs-po-mini">
						<?php esc_html_e( 'Max', 'ajs-product-options' ); ?>
						<input type="text" class="wc_input_decimal" name="<?php echo esc_attr( $name ); ?>[max]" value="<?php echo esc_attr( $field['max'] ? wc_format_localized_decimal( $field['max'] ) : '' ); ?>" placeholder="<?php esc_attr_e( 'none', 'ajs-product-options' ); ?>">
					</span>
					<span class="ajs-po-mini">
						<?php esc_html_e( 'Step', 'ajs-product-options' ); ?>
						<input type="text" class="wc_input_decimal" name="<?php echo esc_attr( $name ); ?>[step]" value="<?php echo esc_attr( wc_format_localized_decimal( $field['step'] ) ); ?>">
					</span>
					<span class="ajs-po-mini">
						<?php esc_html_e( 'Unit', 'ajs-product-options' ); ?>
						<input type="text" name="<?php echo esc_attr( $name ); ?>[unit]" value="<?php echo esc_attr( $field['unit'] ); ?>" placeholder="cm">
					</span>
				</div>

				<div class="ajs-po-row ajs-po-section" data-types="text">
					<label for="<?php echo esc_attr( $uid ); ?>-maxlen"><?php esc_html_e( 'Max characters', 'ajs-product-options' ); ?></label>
					<input type="number" min="1" max="1000" id="<?php echo esc_attr( $uid ); ?>-maxlen" name="<?php echo esc_attr( $name ); ?>[max_length]" value="<?php echo esc_attr( (string) $field['max_length'] ); ?>" style="width:90px;">
				</div>

				<p class="ajs-po-section description" data-types="file">
					<?php
					printf(
						/* translators: 1: file types, 2: size in MB, 3: settings link */
						esc_html__( 'Allowed: %1$s, up to %2$s MB. Change this in %3$s.', 'ajs-product-options' ),
						esc_html( implode( ', ', AJS_PO_Settings::allowed_extensions() ) ),
						esc_html( (string) round( AJS_PO_Settings::max_upload_bytes() / MB_IN_BYTES, 1 ) ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . AJS_PO_Settings::SECTION ) ) . '">' . esc_html__( 'settings', 'ajs-product-options' ) . '</a>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * One choice row.
	 *
	 * @param string $field_index  Field index.
	 * @param string $choice_index Choice index.
	 * @param array  $choice       Choice settings.
	 */
	private static function render_choice( $field_index, $choice_index, array $choice ) {
		$choice = wp_parse_args(
			$choice,
			array(
				'id'         => '',
				'label'      => '',
				'price_type' => 'none',
				'price'      => 0,
			)
		);
		$name   = 'ajs_po_fields[' . $field_index . '][choices][' . $choice_index . ']';
		?>
		<tr class="ajs-po-choice">
			<td class="ajs-po-col-handle"><span class="ajs-po-choice-handle dashicons dashicons-menu"></span></td>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $choice['id'] ); ?>">
				<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $choice['label'] ); ?>" aria-label="<?php esc_attr_e( 'Choice', 'ajs-product-options' ); ?>">
			</td>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[price_type]" aria-label="<?php esc_attr_e( 'Price type', 'ajs-product-options' ); ?>">
					<?php foreach ( array( 'none', 'fixed', 'percent' ) as $value ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $choice['price_type'], $value ); ?>><?php echo esc_html( AJS_PO_Fields::price_types()[ $value ]['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<input type="text" class="wc_input_decimal" name="<?php echo esc_attr( $name ); ?>[price]" value="<?php echo esc_attr( wc_format_localized_decimal( $choice['price'] ) ); ?>" aria-label="<?php esc_attr_e( 'Amount', 'ajs-product-options' ); ?>">
			</td>
			<td class="ajs-po-col-remove">
				<button type="button" class="button-link button-link-delete ajs-po-remove-choice" aria-label="<?php esc_attr_e( 'Remove choice', 'ajs-product-options' ); ?>">&times;</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save options (and copy them to other products if asked).
	 *
	 * WooCommerce has already checked the "woocommerce_meta_nonce" and the user's
	 * edit_post capability before this hook runs (WC_Admin_Meta_Boxes::save_meta_boxes).
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by WooCommerce, see above.
		// Only when our tab was on the page (not quick edit or bulk edit).
		if ( empty( $_POST['ajs_po_fields_present'] ) ) {
			return;
		}

		$raw    = isset( $_POST['ajs_po_fields'] ) ? wp_unslash( $_POST['ajs_po_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in AJS_PO_Fields::sanitize().
		$fields = AJS_PO_Fields::sanitize( $raw );

		self::store( $product, $fields );

		$targets = isset( $_POST['ajs_po_copy_to'] ) ? array_unique( array_map( 'absint', (array) wp_unslash( $_POST['ajs_po_copy_to'] ) ) ) : array();
		// phpcs:enable

		$copied = 0;
		foreach ( $targets as $target_id ) {
			if ( ! $target_id || $target_id === $product->get_id() || ! current_user_can( 'edit_post', $target_id ) ) {
				continue;
			}
			$target = wc_get_product( $target_id );
			if ( ! $target || $target->is_type( 'variation' ) ) {
				continue;
			}
			self::store( $target, $fields );
			$target->save();
			++$copied;
		}

		if ( $copied ) {
			set_transient( 'ajs_po_copied_' . get_current_user_id(), $copied, MINUTE_IN_SECONDS );
		}

		/**
		 * Fires after a product's options are saved in the editor.
		 *
		 * @param WC_Product $product Product.
		 * @param array      $fields  Saved fields.
		 * @param int[]      $targets Products the options were copied to.
		 */
		do_action( 'ajs_po_options_saved', $product, $fields, $targets );
	}

	/**
	 * Set (or remove) the options meta on a product. The caller saves the product.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $fields  Clean fields.
	 */
	private static function store( WC_Product $product, array $fields ) {
		if ( $fields ) {
			$product->update_meta_data( AJS_PO_Fields::META_KEY, $fields );
		} else {
			$product->delete_meta_data( AJS_PO_Fields::META_KEY );
		}
	}

	/**
	 * "Options copied to N products" after saving.
	 */
	public static function copy_notice() {
		$key    = 'ajs_po_copied_' . get_current_user_id();
		$copied = get_transient( $key );
		if ( ! $copied ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
			sprintf(
				/* translators: %d: number of products */
				_n( 'Options copied to %d product.', 'Options copied to %d products.', (int) $copied, 'ajs-product-options' ),
				(int) $copied
			)
		) . '</p></div>';
	}

	/**
	 * Scripts and styles on the product editor only.
	 *
	 * @param string $hook Admin page.
	 */
	public static function enqueue( $hook ) {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( 'ajs-po-admin', AJS_PO_URL . 'assets/css/admin.css', array(), AJS_PO_VERSION );
		wp_enqueue_script( 'ajs-po-admin', AJS_PO_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable' ), AJS_PO_VERSION, true );
		wp_localize_script(
			'ajs-po-admin',
			'ajsPoAdmin',
			array(
				'choiceTypes'   => AJS_PO_Fields::choice_types(),
				'types'         => AJS_PO_Fields::types(),
				'newOption'     => __( 'New option', 'ajs-product-options' ),
				'confirmRemove' => __( 'Remove this option?', 'ajs-product-options' ),
			)
		);
	}
}
