<?php
/**
 * Product page: option fields above the Add to cart button.
 *
 * @package AJS_Product_Options
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
class AJS_PO_Frontend {

	/**
	 * Product IDs whose fields were already printed (some themes fire the hook twice).
	 *
	 * @var int[]
	 */
	private static $rendered = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );

		// Products with options must be configured on the product page, not added from a list.
		add_filter( 'woocommerce_product_add_to_cart_url', array( __CLASS__, 'loop_add_to_cart_url' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'loop_add_to_cart_text' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_description', array( __CLASS__, 'loop_add_to_cart_description' ), 20, 2 );
		add_filter( 'woocommerce_product_supports', array( __CLASS__, 'no_ajax_add_to_cart' ), 20, 3 );
		add_filter( 'woocommerce_product_has_options', array( __CLASS__, 'has_options' ), 20, 2 );
	}

	/**
	 * Register assets.
	 */
	public static function register_assets() {
		wp_register_style( 'ajs-po-frontend', AJS_PO_URL . 'assets/css/frontend.css', array(), AJS_PO_VERSION );
		wp_register_script( 'ajs-po-frontend', AJS_PO_URL . 'assets/js/frontend.js', array( 'jquery' ), AJS_PO_VERSION, true );
	}

	/**
	 * Print the option fields.
	 */
	public static function render() {
		global $product;

		if ( ! $product instanceof WC_Product || in_array( $product->get_id(), self::$rendered, true ) ) {
			return;
		}

		$fields = AJS_PO_Fields::get_for_product( $product );
		if ( ! $fields ) {
			return;
		}
		self::$rendered[] = $product->get_id();

		wp_enqueue_style( 'ajs-po-frontend' );

		// After a failed add to cart, keep what the customer picked.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only used to refill the form; escaped on output.
		$posted = isset( $_POST['ajs_po'] ) && is_array( $_POST['ajs_po'] ) ? AJS_PO_Submission::read( $fields, wp_unslash( $_POST['ajs_po'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in read().

		wp_enqueue_script( 'ajs-po-frontend' );

		?>
		<div class="ajs-po-options" data-product-id="<?php echo esc_attr( (string) $product->get_id() ); ?>" data-config="<?php echo esc_attr( (string) wp_json_encode( self::price_config( $product, $fields ) ) ); ?>">
			<?php wp_nonce_field( AJS_PO_Submission::NONCE_ACTION, AJS_PO_Submission::NONCE_FIELD, false ); ?>
			<?php
			foreach ( $fields as $field ) {
				self::render_field( $field, $posted[ $field['id'] ] ?? null );
			}

			/**
			 * Fires after the option fields, inside the options block.
			 *
			 * @param WC_Product $product Product.
			 * @param array      $fields  Fields.
			 */
			do_action( 'ajs_po_after_fields', $product, $fields );
			?>

			<?php if ( 'yes' === get_option( 'ajs_po_show_totals', 'yes' ) ) : ?>
				<div class="ajs-po-totals" aria-live="polite" hidden>
					<div class="ajs-po-totals-row">
						<span><?php esc_html_e( 'Options', 'ajs-product-options' ); ?></span>
						<span class="ajs-po-total-options"></span>
					</div>
					<div class="ajs-po-totals-row ajs-po-totals-row--final">
						<span><?php esc_html_e( 'Total', 'ajs-product-options' ); ?></span>
						<span class="ajs-po-total-final"></span>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What the live price preview needs: price rules (no labels), the base price
	 * as displayed (with or without tax, like the shop shows it), and the price format.
	 * The cart always recalculates on the server; this is only a preview.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $fields  Fields.
	 * @return array
	 */
	private static function price_config( WC_Product $product, array $fields ) {
		$rules = array();
		foreach ( $fields as $field ) {
			$rule = array(
				'id'   => $field['id'],
				'type' => $field['type'],
			);
			if ( isset( $field['choices'] ) ) {
				$rule['choices'] = array();
				foreach ( $field['choices'] as $choice ) {
					$rule['choices'][ $choice['id'] ] = array( $choice['price_type'], (float) $choice['price'] );
				}
			} else {
				$rule['price'] = array( $field['price_type'], (float) $field['price'] );
			}
			$rules[] = $rule;
		}

		return array(
			'fields'   => $rules,
			// Variable products: the base comes from the chosen variation (found_variation event).
			'base'     => $product->is_type( 'variable' ) ? null : (float) wc_get_price_to_display( $product ),
			// Tax factor so fixed amounts display like the product price (incl./excl. tax).
			'taxRatio' => (float) wc_get_price_to_display( $product, array( 'price' => 100 ) ) / 100,
			'format'   => array(
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'pattern'  => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
				'decimals' => wc_get_price_decimals(),
				'decimal'  => wc_get_price_decimal_separator(),
				'thousand' => wc_get_price_thousand_separator(),
			),
		);
	}

	/**
	 * One option.
	 *
	 * @param array $field Field.
	 * @param mixed $value Current value.
	 */
	private static function render_field( array $field, $value ) {
		$id       = $field['id'];
		$dom_id   = 'ajs-po-' . $id;
		$name     = 'ajs_po[' . $id . ']';
		$required = ! empty( $field['required'] );
		$group    = in_array( $field['type'], array( 'radio', 'checkbox' ), true );
		$tag      = $group ? 'fieldset' : 'div';

		printf(
			'<%1$s class="ajs-po-option ajs-po-type-%2$s" data-field="%3$s" data-type="%2$s">',
			esc_attr( $tag ),
			esc_attr( $field['type'] ),
			esc_attr( $id )
		);

		$label = esc_html( $field['label'] ) . ( $required ? ' <abbr class="required" title="' . esc_attr__( 'required', 'ajs-product-options' ) . '">*</abbr>' : '' );
		$note  = self::field_note( $field );
		if ( '' !== $note ) {
			$label .= ' <span class="ajs-po-price">(' . esc_html( $note ) . ')</span>';
		}

		if ( $group ) {
			echo '<legend class="ajs-po-label">' . $label . '</legend>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		} else {
			echo '<label class="ajs-po-label" for="' . esc_attr( $dom_id ) . '">' . $label . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}

		if ( '' !== $field['description'] ) {
			echo '<p class="ajs-po-help" id="' . esc_attr( $dom_id ) . '-help">' . esc_html( $field['description'] ) . '</p>';
		}

		$described = '' !== $field['description'] ? ' aria-describedby="' . esc_attr( $dom_id ) . '-help"' : '';
		$req_attr  = $required ? ' required' : '';

		switch ( $field['type'] ) {
			case 'select':
				echo '<select id="' . esc_attr( $dom_id ) . '" name="' . esc_attr( $name ) . '"' . $described . $req_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				echo '<option value="">' . esc_html__( 'Choose an option', 'ajs-product-options' ) . '</option>';
				foreach ( $field['choices'] as $choice ) {
					printf(
						'<option value="%1$s" %2$s>%3$s</option>',
						esc_attr( $choice['id'] ),
						selected( $value, $choice['id'], false ),
						esc_html( self::choice_text( $choice ) )
					);
				}
				echo '</select>';
				break;

			case 'radio':
			case 'checkbox':
				$input_name = 'checkbox' === $field['type'] ? $name . '[]' : $name;
				foreach ( $field['choices'] as $i => $choice ) {
					$checked = 'checkbox' === $field['type'] ? in_array( $choice['id'], (array) $value, true ) : $value === $choice['id'];
					printf(
						'<label class="ajs-po-choice"><input type="%1$s" name="%2$s" value="%3$s" %4$s%5$s> %6$s</label>',
						esc_attr( $field['type'] ),
						esc_attr( $input_name ),
						esc_attr( $choice['id'] ),
						checked( $checked, true, false ),
						( 'radio' === $field['type'] && $required && 0 === $i ) ? ' required' : '',
						esc_html( self::choice_text( $choice ) )
					);
				}
				break;

			case 'text':
				printf(
					'<input type="text" id="%1$s" name="%2$s" value="%3$s" maxlength="%4$d"%5$s%6$s>',
					esc_attr( $dom_id ),
					esc_attr( $name ),
					esc_attr( is_string( $value ) ? $value : '' ),
					(int) $field['max_length'],
					$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					$req_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
				);
				break;

			case 'number':
				printf(
					'<span class="ajs-po-number"><input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$s" %5$s step="%6$s" inputmode="decimal"%7$s%8$s>%9$s</span>',
					esc_attr( $dom_id ),
					esc_attr( $name ),
					esc_attr( null !== $value ? (string) $value : '' ),
					esc_attr( (string) $field['min'] ),
					$field['max'] > 0 ? 'max="' . esc_attr( (string) $field['max'] ) . '"' : '',
					esc_attr( (string) $field['step'] ),
					$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					$req_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
					'' !== $field['unit'] ? ' <span class="ajs-po-unit">' . esc_html( $field['unit'] ) . '</span>' : ''
				);
				break;

			default:
				/**
				 * Render a field type added by another plugin (or the file type, see AJS_PO_Uploads).
				 *
				 * @param array $field Field.
				 * @param mixed $value Current value.
				 */
				do_action( 'ajs_po_render_field_' . $field['type'], $field, $value );
		}

		echo '</' . esc_attr( $tag ) . '>';
	}

	/**
	 * Choice label with its price, e.g. "Large (12 cm) (+$4.50)".
	 *
	 * @param array $choice Choice.
	 * @return string
	 */
	private static function choice_text( array $choice ) {
		$note = AJS_PO_Fields::price_note( $choice['price_type'], $choice['price'] );
		return '' !== $note ? $choice['label'] . ' (' . $note . ')' : $choice['label'];
	}

	/**
	 * Price note shown next to a non-choice field's label.
	 *
	 * @param array $field Field.
	 * @return string
	 */
	private static function field_note( array $field ) {
		if ( in_array( $field['type'], AJS_PO_Fields::choice_types(), true ) ) {
			return '';
		}
		return AJS_PO_Fields::price_note( $field['price_type'], $field['price'], $field['unit'] ?? '' );
	}

	/**
	 * In product lists, link to the product page instead of adding to cart.
	 *
	 * @param string     $url     URL.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function loop_add_to_cart_url( $url, $product ) {
		return $product->is_type( 'simple' ) && AJS_PO_Fields::has_fields( $product ) ? $product->get_permalink() : $url;
	}

	/**
	 * "Select options" in product lists.
	 *
	 * @param string     $text    Text.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function loop_add_to_cart_text( $text, $product ) {
		return $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() && AJS_PO_Fields::has_fields( $product )
			? __( 'Select options', 'ajs-product-options' )
			: $text;
	}

	/**
	 * Screen reader label for that button.
	 *
	 * @param string     $text    Text.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function loop_add_to_cart_description( $text, $product ) {
		return $product->is_type( 'simple' ) && AJS_PO_Fields::has_fields( $product )
			/* translators: %s: product name */
			? sprintf( __( 'Select options for &ldquo;%s&rdquo;', 'ajs-product-options' ), $product->get_name() )
			: $text;
	}

	/**
	 * No AJAX add to cart from lists for products with options.
	 *
	 * @param bool       $supports Supports.
	 * @param string     $feature  Feature.
	 * @param WC_Product $product  Product.
	 * @return bool
	 */
	public static function no_ajax_add_to_cart( $supports, $feature, $product ) {
		return 'ajax_add_to_cart' === $feature && AJS_PO_Fields::has_fields( $product ) ? false : $supports;
	}

	/**
	 * Tell WooCommerce (and the blocks) that the product has options.
	 *
	 * @param bool       $has     Has options.
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function has_options( $has, $product ) {
		return $has || AJS_PO_Fields::has_fields( $product );
	}
}
