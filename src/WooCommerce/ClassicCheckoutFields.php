<?php
/**
 * Classic checkout fields for Furat WooCommerce Integration (shortcode checkout).
 *
 * Mirrors the Checkout Blocks behavior for classic/shortcode checkout forms:
 * - Registers fields via `woocommerce_checkout_fields` filter
 * - Validates on `woocommerce_checkout_process`
 * - Persists values to order meta and user meta on `woocommerce_checkout_update_order_meta`
 * - Adds frontend JS to toggle tax fields visibility
 *
 * @package FurafozaIntegration\WooCommerce
 */

namespace FurafozaIntegration\WooCommerce;

defined( 'ABSPATH' ) || exit;

use WC_Order;

class ClassicCheckoutFields {

    /**
     * Register hooks for classic checkout integration.
     */
    public function register(): void {
        add_filter( 'woocommerce_checkout_fields', array( $this, 'add_checkout_fields' ) );
        add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout_fields' ) );
        add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_checkout_fields' ), 10, 2 );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_script' ) );
    }

    /**
     * Add the Furat fields to the checkout form (classic shortcode checkout).
     *
     * @param array $fields Existing checkout fields.
     * @return array
     */
    public function add_checkout_fields( array $fields ): array {
        // Order/location fields (not part of billing/shipping addresses).
        $fields['order']['furafoza_invoice_type'] = array(
            'type'        => 'select',
            'label'       => esc_html__( 'Invoice Type', 'furat-for-zatca-integration' ),
            'required'    => true,
            'options'     => array(
                'simplified' => esc_html__( 'Simplified Invoice', 'furat-for-zatca-integration' ),
                'tax'        => esc_html__( 'Tax Invoice', 'furat-for-zatca-integration' ),
            ),
            'class'       => array( 'form-row-wide' ),
        );

        // Tax ID and Commercial Registration fields (order-level text fields).
        $fields['order']['furafoza_tax_id'] = array(
            'type'        => 'text',
            'label'       => esc_html__( 'Tax ID (for Tax Invoice)', 'furat-for-zatca-integration' ),
            'required'    => false,
            'class'       => array( 'form-row-wide', 'furafoza-tax-invoice-field' ),
            'custom_attributes' => array(
                'maxlength' => 15,
                'pattern'   => '^3\d{13}3$',
            ),
        );

        $fields['order']['furafoza_commercial_reg_no'] = array(
            'type'        => 'text',
            'label'       => esc_html__( 'Commercial Registration Number (for Tax Invoice)', 'furat-for-zatca-integration' ),
            'required'    => false,
            'class'       => array( 'form-row-wide', 'furafoza-tax-invoice-field' ),
            'custom_attributes' => array(
                'maxlength' => 10,
                'pattern'   => '^7\d{9}$',
            ),
        );

        // Building number in billing address so it persists with address data.
        $fields['billing']['furafoza_bulding_no'] = array(
            'type'        => 'text',
            'label'       => esc_html__( 'Building Number (for Tax Invoice)', 'furat-for-zatca-integration' ),
            'required'    => false,
            'class'       => array( 'form-row-wide', 'furafoza-tax-invoice-field' ),
            'custom_attributes' => array(
                'maxlength' => 4,
                'pattern'   => '^[0-9]+$',
            ),
        );

        return $fields;
    }

    /**
     * Retrieve a posted value from several possible shapes (flat or grouped arrays).
     *
     * @param string $key Field key to read.
     * @param array $posted Optional posted data provided by the checkout hook.
     * @return string
     */
    private function get_posted_value( string $key, array $posted = array() ): string {
        // Prefer the $posted array when available (hooked data).
        if ( ! empty( $posted ) ) {
            // Direct value
            if ( isset( $posted[ $key ] ) ) {
                return sanitize_text_field( (string) $posted[ $key ] );
            }
        }

        // Check standard keys or keys with billing_ prefix.
        if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }
        $billing_key = 'billing_' . $key;
        if ( isset( $_POST[ $billing_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return sanitize_text_field( wp_unslash( (string) $_POST[ $billing_key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        }

        return '';
    }

    /**
     * Validate the Furat fields during checkout for classic checkout.
     * Adds WooCommerce notices on failure.
     */
    public function validate_checkout_fields(): void {
        $invoice_type = $this->get_posted_value( 'furafoza_invoice_type' );

        if ( 'tax' === $invoice_type ) {
            $tax_id = $this->get_posted_value( 'furafoza_tax_id' );
            $commercial = $this->get_posted_value( 'furafoza_commercial_reg_no' );
            $building = $this->get_posted_value( 'furafoza_bulding_no' );
            $billing_company = $this->get_posted_value( 'billing_company' );

            if ( '' === $tax_id ) {
                wc_add_notice( esc_html__( 'Please enter your Tax ID.', 'furat-for-zatca-integration' ), 'error' );
            } elseif ( ! preg_match( '/^3\d{13}3$/', $tax_id ) ) {
                wc_add_notice( esc_html__( 'Tax ID must be 15 digits, starting and ending with 3.', 'furat-for-zatca-integration' ), 'error' );
            }

            if ( '' === $commercial ) {
                wc_add_notice( esc_html__( 'Please enter your Commercial Registration Number.', 'furat-for-zatca-integration' ), 'error' );
            } elseif ( ! preg_match( '/^7\d{9}$/', $commercial ) ) {
                wc_add_notice( esc_html__( 'Commercial Registration Number must be 10 digits, starting with 7.', 'furat-for-zatca-integration' ), 'error' );
            }

            if ( '' === $building ) {
                wc_add_notice( esc_html__( 'Please enter your Building Number.', 'furat-for-zatca-integration' ), 'error' );
            } elseif ( ! preg_match( '/^[0-9]+$/', $building ) ) {
                wc_add_notice( esc_html__( 'Building Number must be numeric.', 'furat-for-zatca-integration' ), 'error' );
            }

            if ( '' === $billing_company ) {
                wc_add_notice( esc_html__( 'Please enter your Company Name.', 'furat-for-zatca-integration' ), 'error' );
            }
        }
    }

    /**
     * Save posted Furat fields into order meta and user meta (if logged in).
     *
     * @param int $order_id
     * @param array $posted
     */
    public function save_checkout_fields( int $order_id, array $posted = array() ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order instanceof WC_Order ) {
            return;
        }

        $invoice_type = $this->get_posted_value( 'furafoza_invoice_type', $posted ) ?: 'simplified';
        $order->update_meta_data( '_furafoza_invoice_type', $invoice_type );

        $fields = array( 'tax_id', 'commercial_reg_no', 'bulding_no' );

        if ( 'tax' === $invoice_type ) {
            foreach ( $fields as $fk ) {
                $key = 'furafoza_' . $fk;
                $val = $this->get_posted_value( $key, $posted );
                if ( '' !== $val ) {
                    $order->update_meta_data( '_furafoza_' . $fk, $val );
                }
            }
        } else {
            foreach ( $fields as $fk ) {
                $order->delete_meta_data( '_furafoza_' . $fk );
            }
        }

        $order->save();

        if ( is_user_logged_in() ) {
            $user_id = get_current_user_id();
            update_user_meta( $user_id, '_furafoza_invoice_type', $invoice_type );
            if ( 'tax' === $invoice_type ) {
                foreach ( $fields as $fk ) {
                    $key = 'furafoza_' . $fk;
                    $val = $this->get_posted_value( $key, $posted );
                    if ( '' !== $val ) {
                        update_user_meta( $user_id, '_furafoza_' . $fk, $val );
                    }
                }
            } else {
                foreach ( $fields as $fk ) {
                    delete_user_meta( $user_id, '_furafoza_' . $fk );
                }
            }
        }
    }

    /**
     * Enqueue JavaScript to toggle the tax invoice fields visibility on classic checkout.
     */
    public function enqueue_checkout_script(): void {
        if ( ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
            return;
        }

        $script = <<<'JS'
            jQuery(function($){
                function furafoza_toggleTaxFields() {
                    var val = $('#furafoza_invoice_type').length ? $('#furafoza_invoice_type').val() : $('select[name="furafoza_invoice_type"]').val();
                    if ( val === 'tax' ) {
                        $('.furafoza-tax-invoice-field').closest('p,div').show();
                        $('.furafoza-tax-invoice-field').prop('required', true);
                    } else {
                        $('.furafoza-tax-invoice-field').closest('p,div').hide();
                        $('.furafoza-tax-invoice-field').prop('required', false);
                    }
                }

                furafoza_toggleTaxFields();
                $(document.body).on('updated_checkout change', furafoza_toggleTaxFields );
                $(document).on('change', 'select[name="furafoza_invoice_type"], #furafoza_invoice_type', furafoza_toggleTaxFields );
            });
JS;

        wp_enqueue_script( 'jquery' );
        wp_add_inline_script( 'jquery', $script );
    }
}
