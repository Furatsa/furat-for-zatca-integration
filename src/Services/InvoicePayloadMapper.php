<?php
/**
 * Invoice payload mapper. Builds invoice payloads from WooCommerce orders.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\SettingsRepository;
use WC_Order;

class InvoicePayloadMapper {
	// Store plugin settings used while constructing invoice payloads.
	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * Build an invoice payload from a WooCommerce order.
	 *
	 * @param WC_Order $order The WooCommerce order.
	 * @param int|string $customer_id The remote customer ID.
	 * @return array<string, mixed> The invoice payload.
	 */
	public function from_order( WC_Order $order, int|string $customer_id ): array {
		// Use the order creation date when available, otherwise fall back to now.
		$created_timestamp       = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		// Read default tax settings used across the payload.
		$default_tax_rate        = (float) $this->settings->get( 'default_tax_rate', 15 );
		$default_tax_type        = (string) $this->settings->get( 'default_tax_type', 'S' );
		$default_tax_code        = (string) $this->settings->get( 'default_tax_code', 'VAT15' );
		$default_tax_description = (string) $this->settings->get( 'default_tax_description', 'VAT 15%' );
		// Collect invoice line items after filtering out products without remote item IDs.
		$items = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			/** @var \WC_Order_Item_Product $item */
			// Resolve the product linked to this order line.
			$product  = $item->get_product();
			// Read the remote item ID from the product meta.
			$furat_id = $product ? $product->get_meta( '_furat_item_id' ) : '';
			// Skip order lines that cannot be mapped to a remote item.
			if ( ! $furat_id ) {
				continue;
			}

			// Load any item-specific tax metadata stored in the plugin database.
			$tax_meta = $this->get_item_tax_meta( $item );
			$tax_type = $tax_meta['tax_type'] ?: $default_tax_type;
			$tax_code = $tax_meta['tax_code'] ?: $default_tax_code;
			$tax_desc = $tax_meta['exemption_reason'] ?: $default_tax_description;
			// Convert the WooCommerce line total to a decimal amount.
			$price    = (float) wc_format_decimal( $order->get_item_total( $item, false, false ) );
			// Build the remote invoice line structure expected by Furat.
			$line = array(
				'id'                => absint( $furat_id ),
				'name'              => $item->get_name(),
				'price'             => $price,
				'quantity'          => (float) $item->get_quantity(),
				'tax'               => $this->get_item_tax_percent( $item ),
				'description'       => $item->get_name(),
				'taxType'           => $tax_type,
				'tax_type'          => $tax_type,
				'tax_code'          => $tax_code,
				'tax_description'   => $tax_desc,
			);


			// Append the mapped line to the invoice items list.
			$items[] = $line;
		}

		// Build the shipping charge as a separate discount/charge entry when needed.
		$discounts_charges = array();
		$shipping_total    = (float) wc_format_decimal( $order->get_shipping_total() );
		if ( $shipping_total > 0 ) {
			// Derive shipping tax percentage from the shipping total and shipping tax.
			$shipping_tax = (float) wc_format_decimal( $order->get_shipping_tax() );
			$shipping_tax_percent = $this->get_tax_percent_from_totals( $shipping_total, $shipping_tax, $default_tax_rate );
			// Add shipping as a charge entry in the invoice payload.
			$discounts_charges[] = array(
				'type'               => 'charge',
				'value_type'         => 'fixed',
				'value'              => $shipping_total,
				'reason'             => __( 'Shipping', 'furat-for-zatca-integration' ),
				'tax_type'           => 'S',
				'tax_code'           => $default_tax_code,
				'tax_description'    => $default_tax_description,
				'vat_percentage'     => $shipping_tax_percent,
				'tax_percentage'     => $shipping_tax_percent,
				'amount'             => $shipping_total,
				'calculated_amount'  => $shipping_total,
				'is_item_discount'   => false,
			);
		}

		// Map any order coupons into discount entries.
		foreach ( $order->get_items( 'coupon' ) as $coupon_item ) {
			/** @var \WC_Order_Item_Coupon $coupon_item */
			$discount_total = (float) wc_format_decimal( $coupon_item->get_discount() );
			if ( $discount_total <= 0 ) {
				continue;
			}

			// Coupon tax (if any) and derived percentage.
			$discount_tax = (float) wc_format_decimal( $coupon_item->get_discount_tax() );
			$discount_tax_percent = $this->get_tax_percent_from_totals( $discount_total, $discount_tax, $default_tax_rate );

			$reason_code = (string) $coupon_item->get_code();

			// Use a translatable label including the coupon code.
			/* translators: %s: coupon code */
			$reason = sprintf( __( 'Coupon: %s', 'furat-for-zatca-integration' ), $reason_code );

			$discounts_charges[] = array(
				'type'               => 'discount',
				'value_type'         => 'fixed',
				'value'              => $discount_total,
				'reason'             => $reason,
				'tax_type'           => $default_tax_type,
				'tax_code'           => $default_tax_code,
				'tax_description'    => $default_tax_description,
				'vat_percentage'     => $discount_tax_percent,
				'tax_percentage'     => $discount_tax_percent,
				'amount'             => $discount_total,
				'calculated_amount'  => $discount_total,
				'is_item_discount'   => false,
			);
		}

		// Build payment and transaction structures for the invoice.
		$payments    = array( $this->get_payment_schedule( $order ) );
		$transaction = $this->get_transaction_payload( $order, $created_timestamp );

		// Use the configured webhook URL or fall back to the plugin webhook endpoint.
		$webhook = (string) $this->settings->get( 'invoice_webhook_url', '' );
		if ( '' === $webhook ) {
			$webhook = rest_url( 'furat/v1/webhook' );
		}
		$webhook = $webhook ?: null;

		// Assemble the final invoice payload.
		$payload = array(
			'customer_id'          => absint( $customer_id ),
			'currency_id'          => absint( $this->settings->get( 'default_currency_id', 1 ) ),
			'currency_rate'        => 1,
			'date'                 => $this->format_datetime( $created_timestamp ),
			'delivery_date'        => $this->get_delivery_date( $order ),
			'tax_type'             => $default_tax_type,
			'tax'                  => $default_tax_rate,
			'tax_code'             => $default_tax_code,
			'tax_description'      => $default_tax_description,
			'paymentsCount'         => count( $payments ),
			'webhook'               => $webhook,
			'items'                 => $items,
			'payments'              => $payments,
			'transaction'           => $transaction,
			'discountsCharges'      => $discounts_charges,
			'hasValidDiscountsCharges' => ! empty( $discounts_charges ),
		);

		// Allow other code to customize the invoice payload before it is sent.
		return apply_filters( 'furat_wc_invoice_payload', $payload, $order );
	}

	/**
	 * Read tax metadata for a specific order line item.
	 *
	 * @param \WC_Order_Item_Product $item The WooCommerce order item.
	 * @return array{tax_type:string, tax_code:string, exemption_reason:string} Tax metadata values.
	 */
	private function get_item_tax_meta( \WC_Order_Item_Product $item ): array {
		// Read the order item taxes and derive the first tax rate ID if present.
		$taxes       = $item->get_taxes();
		$rate_ids    = array_filter( array_keys( (array) ( $taxes['total'] ?? array() ) ) );
		$tax_rate_id = absint( reset( $rate_ids ) );

		// Return empty metadata when the item has no tax rate attached.
		if ( ! $tax_rate_id ) {
			return array( 'tax_type' => '', 'tax_code' => '', 'exemption_reason' => '' );
		}

		// Query the plugin tax-rate metadata table for the resolved tax rate ID.
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT tax_type, exemption_reason FROM {$wpdb->prefix}furat_wc_tax_rate_meta WHERE tax_rate_id = %d",
				$tax_rate_id
			),
			ARRAY_A
		);

		$tax_type = (string) ( $row['tax_type'] ?? '' );

		// Map the stored tax type into a tax code and preserve any exemption reason.
		return array(
			'tax_type'         => $tax_type,
			'tax_code'         => $this->tax_code_from_type( $tax_type ),
			'exemption_reason' => (string) ( $row['exemption_reason'] ?? '' ),
		);
	}

	// Compute the tax percentage from subtotal and tax amounts.
	private function get_item_tax_percent( \WC_Order_Item_Product $item ): float {
		// Use subtotal and subtotal tax when the data is available.
		$subtotal = (float) $item->get_subtotal();
		$tax      = array_sum( (array) ( $item->get_taxes()['subtotal'] ?? array() ) );

		// Fall back to the configured default tax rate when calculation is not possible.
		if ( $subtotal > 0 && $tax > 0 ) {
			return (float) wc_format_decimal( ( $tax / $subtotal ) * 100 );
		}

		return (float) $this->settings->get( 'default_tax_rate', 15 );
	}

	// Build the invoice delivery date using the configured delivery delay.
	private function get_delivery_date( WC_Order $order ): string {
		// Base the date on the order creation time when available.
		$timestamp = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		return $this->format_datetime( strtotime( '+' . absint( $this->settings->get( 'default_delivery_days', 3 ) ) . ' days', $timestamp ) );
	}

	/**
	 * Build the payment schedule section of the invoice payload.
	 *
	 * @param WC_Order $order The WooCommerce order.
	 * @return array<string, mixed> The payment schedule payload.
	 */
	private function get_payment_schedule( WC_Order $order ): array {
		// Base all payment dates on the order creation timestamp.
		$timestamp        = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		// Read totals used to compute values before and after VAT.
		$total_after_vat  = (float) wc_format_decimal( $order->get_total() );
		$vat              = (float) wc_format_decimal( $order->get_total_tax() );
		$total_before_vat = (float) wc_format_decimal( max( 0, $total_after_vat - $vat ) );

		// Return a single full-payment schedule line.
		return array(
			'due_date'         => $this->format_datetime( strtotime( '+' . absint( $this->settings->get( 'default_due_days', 5 ) ) . ' days', $timestamp ) ),
			'vat'              => $vat,
			'price_before_vat' => $total_before_vat,
			'price_after_vat'  => $total_after_vat,
			'description'      => __( 'Full payment', 'furat-for-zatca-integration' ),
			'is_include_tax'   => 0,
			'percentage'       => 100,
			'total'            => $total_after_vat,
		);
	}

	/**
	 * Build the transaction section of the invoice payload.
	 *
	 * @param WC_Order $order The WooCommerce order.
	 * @param int $timestamp The transaction timestamp.
	 * @return array<string, mixed> The transaction payload.
	 */
	private function get_transaction_payload( WC_Order $order, int $timestamp ): array {
		// Resolve the payment gateway ID so the remote payment type can be mapped.
		$gateway_id      = (string) $order->get_payment_method();
		$payment_type_id = $this->settings->payment_type_for_gateway( $gateway_id );

		// Return the transaction structure expected by the remote API.
		return array(
			'amount'           => (float) wc_format_decimal( $order->get_total() ),
			'payment_type_id'  => $payment_type_id,
			'transaction_date' => $this->format_datetime( $timestamp ),
			'description'      => sprintf( 'WooCommerce payment for order #%s', $order->get_order_number() ),
		);
	}

	// Derive a tax percentage from total and tax values.
	private function get_tax_percent_from_totals( float $total, float $tax, float $default_rate ): float {
		// Use the calculated percentage when the data is available.
		if ( $total > 0 && $tax > 0 ) {
			return (float) wc_format_decimal( ( $tax / $total ) * 100 );
		}

		return $default_rate;
	}

	// Check whether the order contains the minimum customer data required for syncing.
	private function is_customer_data_complete( WC_Order $order ): bool {
		// Collect the core billing fields that should not be empty.
		$fields = array(
			$order->get_billing_first_name(),
			$order->get_billing_last_name(),
			$order->get_billing_email(),
			$order->get_billing_phone(),
			$order->get_billing_address_1(),
			$order->get_billing_city(),
			$order->get_billing_country(),
		);

		// Return false as soon as a required field is missing.
		foreach ( $fields as $field ) {
			if ( '' === trim( (string) $field ) ) {
				return false;
			}
		}

		return true;
	}

	// Format timestamps in the UTC date-time format expected by the API.
	private function format_datetime( int $timestamp ): string {
		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	// Normalize a tax type into the remote tax code format.
	private function tax_code_from_type( string $tax_type ): string {
		// Empty tax type produces an empty tax code.
		if ( '' === $tax_type ) {
			return '';
		}

		// Clean the tax type so it can be matched against VAT-style codes.
		$upper = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $tax_type ) ?: $tax_type );
		// Reuse VAT-style values when they already include a numeric suffix.
		if ( str_starts_with( $upper, 'VAT' ) && preg_match( '/\d+$/', $upper ) ) {
			return $upper;
		}

		// Fall back to the configured default tax code.
		return (string) $this->settings->get( 'default_tax_code', 'VAT15' );
	}
}