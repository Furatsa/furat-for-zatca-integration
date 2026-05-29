<?php
/**
 * Custom checkout fields for Furat WooCommerce Integration.
 *
 * @package FuratWooCommerce\WooCommerce
 */

namespace FuratWooCommerce\WooCommerce;

defined( "ABSPATH" ) || exit;

use FuratWooCommerce\Support\Container;
use FuratWooCommerce\SettingsRepository;

class CheckoutFields {

	private SettingsRepository $settings;

	public function __construct( Container $container ) {
		$this->settings = $container->get( SettingsRepository::class );
	}

	public function register(): void {
		// Add custom fields HTML after payment options.
		add_action( 'woocommerce_review_order_after_payment', array( $this, 'add_invoice_type_fields_html' ) );
		// Save custom fields data to order meta and user meta.
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_invoice_type_fields' ), 10, 2 );
		// Validate custom fields.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_invoice_type_fields' ), 10, 2 );
		// Add JavaScript for conditional display.
		add_action( 'wp_footer', array( $this, 'add_checkout_script' ) );
	}

	/**
	 * Add custom invoice type fields to the checkout page.
	 */
	public function add_invoice_type_fields_html(): void {
		// Only display if the plugin is enabled.
		if ( ! $this->settings->is_enabled() ) {
			return;
		}

		$current_invoice_type = $this->get_saved_invoice_type() ?: 'simplified';

		echo '<div id="furat_invoice_type_fields">';
		echo '<h3>' . esc_html__( 'Invoice Type', 'furat-for-woocommerce' ) . '</h3>';

		// Radio buttons for invoice type.
		woocommerce_form_field(
			'furat_invoice_type',
			array(
				'type'        => 'radio',
				'class'       => array( 'form-row-wide' ),
				'options'     => array(
					'simplified' => esc_html__( 'Simplified Invoice', 'furat-for-woocommerce' ),
					'tax'        => esc_html__( 'Tax Invoice', 'furat-for-woocommerce' ),
				),
				'default'     => $current_invoice_type,
				'label_class' => array( 'woocommerce-form__label-for-radio' ),
				'input_class' => array( 'furat-invoice-type-radio' ),
			),
			$current_invoice_type
		);

		// Tax ID field (initially hidden).
		woocommerce_form_field(
			'furat_tax_id',
			array(
				'type'        => 'text',
				'class'       => array( 'form-row-wide', 'furat-tax-invoice-field' ),
				'label'       => esc_html__( 'Tax ID', 'furat-for-woocommerce' ),
				'placeholder' => esc_html__( 'Enter 15-digit Tax ID (starts and ends with 3)', 'furat-for-woocommerce' ),
				'required'    => false, // Conditionally required by JS and validation.
				'default'     => $this->get_saved_tax_id(), // Pre-fill with saved value.
			),
			$this->get_saved_tax_id() // Pass default value for rendering.
		);

		// Commercial Registration Number field (initially hidden).
		woocommerce_form_field(
			'furat_commercial_reg_no',
			array(
				'type'        => 'text',
				'class'       => array( 'form-row-wide', 'furat-tax-invoice-field' ),
				'label'       => esc_html__( 'Commercial Registration Number', 'furat-for-woocommerce' ),
				'placeholder' => esc_html__( 'Enter 10-digit Commercial Registration Number (starts with 7)', 'furat-for-woocommerce' ),
				'required'    => false, // Conditionally required by JS and validation.
				'default'     => $this->get_saved_commercial_reg_no(), // Pre-fill with saved value.
			),
			$this->get_saved_commercial_reg_no() // Pass default value for rendering.
		);

		echo '</div>';
	}

	/**
	 * Get saved invoice type for the current user.
	 *
	 * @return string The saved invoice type, or an empty string if not found.
	 */
	private function get_saved_invoice_type(): string {
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			return (string) get_user_meta( $user_id, '_furat_invoice_type', true ) ?: 'simplified';
		}
		return '';
	}

	/**
	 * Get saved tax ID for the current user.
	 *
	 * @return string The saved tax ID, or an empty string if not found.
	 */
	private function get_saved_tax_id(): string {
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			return (string) get_user_meta( $user_id, '_furat_tax_id', true );
		}
		return '';
	}

	/**
	 * Get saved commercial registration number for the current user.
	 *
	 * @return string The saved commercial registration number, or an empty string if not found.
	 */
	private function get_saved_commercial_reg_no(): string {
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			return (string) get_user_meta( $user_id, '_furat_commercial_reg_no', true );
		}
		return '';
	}

	/**
	 * Save custom invoice type fields to order meta and user meta.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $data     Checkout data.
	 */
	public function save_invoice_type_fields( int $order_id, array $data ): void {
		$invoice_type      = sanitize_text_field( $data['furat_invoice_type'] ?? '' );
		$tax_id            = sanitize_text_field( $data['furat_tax_id'] ?? '' );
		$commercial_reg_no = sanitize_text_field( $data['furat_commercial_reg_no'] ?? '' );

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$order->update_meta_data( '_furat_invoice_type', $invoice_type );
		if ( 'tax' === $invoice_type ) {
			$order->update_meta_data( '_furat_tax_id', $tax_id );
			$order->update_meta_data( '_furat_commercial_reg_no', $commercial_reg_no );
		} else {
			// Clear tax-related meta if simplified invoice is selected.
			$order->delete_meta_data( '_furat_tax_id' );
			$order->delete_meta_data( '_furat_commercial_reg_no' );
		}
		$order->save();

		// Save to user meta for future purchases if user is logged in.
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			update_user_meta( $user_id, '_furat_invoice_type', $invoice_type );
			if ( 'tax' === $invoice_type ) {
				update_user_meta( $user_id, '_furat_tax_id', $tax_id );
				update_user_meta( $user_id, '_furat_commercial_reg_no', $commercial_reg_no );
			} else {
				delete_user_meta( $user_id, '_furat_tax_id' );
				delete_user_meta( $user_id, '_furat_commercial_reg_no' );
			}
		}
	}

	/**
	 * Validate custom invoice type fields.
	 *
	 * @param array    $data   Checkout data.
	 * @param \WP_Error $errors Validation errors.
	 */
	public function validate_invoice_type_fields( array $data, \WP_Error $errors ): void {
		$invoice_type      = sanitize_text_field( $data['furat_invoice_type'] ?? '' );
		$tax_id            = sanitize_text_field( $data['furat_tax_id'] ?? '' );
		$commercial_reg_no = sanitize_text_field( $data['furat_commercial_reg_no'] ?? '' );

		if ( 'tax' === $invoice_type ) {
			if ( empty( $tax_id ) ) {
				$errors->add( 'furat_tax_id_required', esc_html__( 'Please enter your Tax ID.', 'furat-for-woocommerce' ) );
			} elseif ( ! preg_match( '/^3\d{13}3$/', $tax_id ) ) {
				$errors->add( 'furat_tax_id_invalid', esc_html__( 'Tax ID must be 15 digits, starting and ending with 3.', 'furat-for-woocommerce' ) );
			}

			if ( empty( $commercial_reg_no ) ) {
				$errors->add( 'furat_commercial_reg_no_required', esc_html__( 'Please enter your Commercial Registration Number.', 'furat-for-woocommerce' ) );
			} elseif ( ! preg_match( '/^7\d{9}$/', $commercial_reg_no ) ) {
				$errors->add( 'furat_commercial_reg_no_invalid', esc_html__( 'Commercial Registration Number must be 10 digits, starting with 7.', 'furat-for-woocommerce' ) );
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
							taxInvoiceFields.closest('.form-row').show();
							taxInvoiceFields.prop('required', true);
						} else {
							taxInvoiceFields.closest('.form-row').hide();
							taxInvoiceFields.prop('required', false);
						}
					}

					// Set initial state on page load.
					toggleTaxInvoiceFields();

					// Toggle fields when a radio button is changed.
					invoiceTypeRadios.on('change', function() {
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
