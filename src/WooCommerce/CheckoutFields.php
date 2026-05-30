<?php
/**
 * Custom checkout fields for Furat WooCommerce Integration.
 *
 * @package FuratWooCommerce\WooCommerce
 */

namespace FuratWooCommerce\WooCommerce;

defined( "ABSPATH" ) || exit;

class CheckoutFields {
	
	// Register all checkout field hooks and validations.
	public function register(): void {
		// Support WooCommerce Checkout Blocks.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'save_invoice_type_fields' ), 10, 2 );
		// Set default value for invoice type field in Checkout Blocks.
		if ( function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			add_filter( 'woocommerce_get_default_value_for_furat/invoice_type', array( $this, 'get_default_invoice_type_value' ), 10, 3 );
			$this->register_blocks_checkout_fields();
		}
		// Add JavaScript for conditional display.
		add_action( 'wp_footer', array( $this, 'add_checkout_script' ) );
	}

	/**
	 * Return the default invoice type for Checkout Blocks.
	 *
	 * @param mixed  $value    Current default value.
	 * @param string $group    Field group.
	 * @param mixed  $wc_object Customer or order object.
	 * @return string
	 */
	public function get_default_invoice_type_value( mixed $value, string $group, mixed $wc_object ): string {
		return is_string( $value ) && '' !== $value ? $value : 'simplified';
	}

	/**
	 * Save checkout block fields to plugin meta and user meta.
	 *
	 * @param \WC_Order         $order Order object.
	 * @param \WP_REST_Request   $request Request object.
	 * @throws \Exception When validation fails.
	 */
	public function save_invoice_type_fields( \WC_Order $order, \WP_REST_Request $request ): void {
		$additional_fields = (array) ( $request['additional_fields'] ?? array() );
		foreach ( $additional_fields as $key => $value ) {
			if ( strpos( $key, 'furat/' ) === 0 ) {
				$additional_fields[ str_replace( 'furat/', '', $key ) ] = sanitize_text_field( (string) ( $value ) );
				unset( $additional_fields[ $key ] );
			}
		}
		$additional_fields['bulding_no'] = sanitize_text_field( $request['billing_address']['furat/bulding_no'] ?? '' );
		$validation_errors = $this->validate_invoice_type_values( $additional_fields, $request['billing_address']['company'] );

		if ( $validation_errors->has_errors() ) {
			throw new \Exception( wp_kses_post( implode( '<br>', $validation_errors->get_error_messages() ) ) );
		}

		$this->persist_invoice_type_values( $order, $additional_fields );
	}

	/**
	 * Register WooCommerce Checkout Blocks fields.
	 */
	private function register_blocks_checkout_fields(): void {
		// WooCommerce Blocks additional fields currently support text/select/checkbox types.
		woocommerce_register_additional_checkout_field(
			array(
				'id'        => 'furat/invoice_type',
				'label'     => esc_html__( 'Invoice Type', 'furat-for-zatca-integration' ),
				'location'  => 'order',
				'type'      => 'select',
				'required'  => true,
				'optionalLabel' => esc_html__( 'Invoice Type (required)', 'furat-for-zatca-integration' ),
				'options'   => array(
					array(
						'value' => 'simplified',
						'label' => esc_html__( 'Simplified Invoice', 'furat-for-zatca-integration' ),
					),
					array(
						'value' => 'tax',
						'label' => esc_html__( 'Tax Invoice', 'furat-for-zatca-integration' ),
					),
				),
			)
		);
		woocommerce_register_additional_checkout_field(
			array(
				'id'         => 'furat/tax_id',
				'label'      => esc_html__( 'Tax ID (for Tax Invoice)', 'furat-for-zatca-integration' ),
				'location'   => 'order',
				'type'       => 'text',
				'required'   => false,
				'attributes' => array(
					'maxLength' => 15,
					'pattern'   => '^3\d{13}3$',
				),
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'         => 'furat/commercial_reg_no',
				'label'      => esc_html__( 'Commercial Registration Number (for Tax Invoice)', 'furat-for-zatca-integration' ),
				'location'   => 'order',
				'type'       => 'text',
				'required'   => false,
				'attributes' => array(
					'maxLength' => 10,
					'pattern'   => '^7\d{9}$',
				),
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'         => 'furat/bulding_no',
				'label'      => esc_html__( 'Building Number (for Tax Invoice)', 'furat-for-zatca-integration' ),
				'location'   => 'address',
				'type'       => 'text',
				'required'   => false,
				'attributes' => array(
					'maxLength' => 4,
					'pattern'   => '^[0-9]+$'
				),
			)
		);
	}

	/**
	 * Validate invoice type values.
	 *
	 * @param array $additional_fields Additional fields.
	 * @param string $billing_company Billing company name (used for tax invoice validation).
	 * @return \WP_Error
	 */
	private function validate_invoice_type_values( array $additional_fields, string|null $billing_company = '' ): \WP_Error {
		$errors = new \WP_Error();
		if ( 'tax' === $additional_fields['invoice_type'] ) {
			if ( empty( $additional_fields['tax_id'] ) ) {
				$errors->add( 'furat_tax_id_required', esc_html__( 'Please enter your Tax ID.', 'furat-for-zatca-integration' ) );
			} elseif ( ! preg_match( '/^3\d{13}3$/', $additional_fields['tax_id'] ) ) {
				$errors->add( 'furat_tax_id_invalid', esc_html__( 'Tax ID must be 15 digits, starting and ending with 3.', 'furat-for-zatca-integration' ) );
			}

			if ( empty( $additional_fields['commercial_reg_no'] ) ) {
				$errors->add( 'furat_commercial_reg_no_required', esc_html__( 'Please enter your Commercial Registration Number.', 'furat-for-zatca-integration' ) );
			} elseif ( ! preg_match( '/^7\d{9}$/', $additional_fields['commercial_reg_no'] ) ) {
				$errors->add( 'furat_commercial_reg_no_invalid', esc_html__( 'Commercial Registration Number must be 10 digits, starting with 7.', 'furat-for-zatca-integration' ) );
			}

			if ( empty( $additional_fields['bulding_no'] ) ) {
				$errors->add( 'furat_building_no_required', esc_html__( 'Please enter your Building Number.', 'furat-for-zatca-integration' ) );
			} elseif ( ! preg_match( '/^[0-9]+$/', $additional_fields['bulding_no'] ) ) {
				$errors->add( 'furat_building_no_invalid', esc_html__( 'Building Number must be numeric.', 'furat-for-zatca-integration' ) );
			}

			if ( empty( $billing_company ) ) {
				$errors->add( 'furat_billing_company_required', esc_html__( 'Please enter your Company Name.', 'furat-for-zatca-integration' ) );
			}

		}

		return $errors;
	}

	/**
	 * Persist invoice type values to order meta and user meta.
	 *
	 * @param \WC_Order $order Order object.
	 * @param array     $additional_fields Additional fields.
	 * @return void
	 */
	private function persist_invoice_type_values( \WC_Order $order, array $additional_fields): void {
		$order->update_meta_data( '_furat_invoice_type', $additional_fields['invoice_type'] );
		$fileds = ['tax_id', 'commercial_reg_no', 'bulding_no'];
		if ( 'tax' === $additional_fields['invoice_type'] ) {
			foreach ( $fileds as $field_key ) {
				if ( isset( $additional_fields[ $field_key ] ) ) {
					$order->update_meta_data( '_furat_' . $field_key, $additional_fields[ $field_key ] );
				}
			}
		} else {
			foreach ( $fileds as $field_key ) {
				$order->delete_meta_data( '_furat_' . $field_key );
			}
		}

		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			update_user_meta( $user_id, '_furat_invoice_type', $additional_fields['invoice_type'] );
			if ( 'tax' === $additional_fields['invoice_type'] ) {
				foreach ( $fileds as $field_key ) {
					if ( isset( $additional_fields[ $field_key ] ) ) {
						update_user_meta( $user_id, '_furat_' . $field_key, $additional_fields[ $field_key ] );
					}
				}
			} else {
				foreach ( $fileds as $field_key ) {
					delete_user_meta( $user_id, '_furat_' . $field_key );
				}
			}
		}
	}

	/**
	 * Add JavaScript for conditional display of fields on the checkout page.
	 */
	public function add_checkout_script(): void {
		// Only enqueue script on the checkout page and not on the order received endpoint.
		if ( is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) {
			?>
			<script type="text/javascript">
				jQuery(document).ready(function($) {
					var invoiceTypeFields = $('#furat_invoice_type_fields');
					var taxInvoiceFields = invoiceTypeFields.find('.furat-tax-invoice-field');
					var invoiceTypeRadios = invoiceTypeFields.find('input[name="furat_invoice_type"]');

					/**
					 * Toggles the visibility and required status of tax invoice fields.
					 */
					function toggleTaxInvoiceFields() {
						if ($('input[name="furat_invoice_type"]:checked').val() === 'tax') {
							taxInvoiceFields.closest('div').show();
							taxInvoiceFields.prop('required', true);
						} else {
							taxInvoiceFields.closest('div').hide();
							taxInvoiceFields.prop('required', false);
						}


						if ($('#order-furat-invoice_type option:selected').val() === 'tax') {
							$('#order-furat-tax_id, #order-furat-commercial_reg_no').closest('div').show();
							$('#order-furat-tax_id, #order-furat-commercial_reg_no').prop('required', true);
						} else {
							$('#order-furat-tax_id, #order-furat-commercial_reg_no').closest('div').hide();
							$('#order-furat-tax_id, #order-furat-commercial_reg_no').prop('required', false);
						}
					}

					// Set initial state on page load.
					toggleTaxInvoiceFields();

					// Toggle fields when a radio button is changed.
					invoiceTypeRadios.on('change', function() {
						toggleTaxInvoiceFields();
					});

					$('#order-furat-invoice_type').on('change', function() {
						toggleTaxInvoiceFields();
					});

					// Re-toggle fields on checkout update events (e.g., shipping method change).
					$(document.body).on('updated_checkout', function() {
						toggleTaxInvoiceFields();
					});
				});
			</script>
			<?php
		}
	}
}
