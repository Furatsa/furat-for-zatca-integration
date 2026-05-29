<?php
/**
 * Invoice payload mapper.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\SettingsRepository;
use WC_Order;

class InvoicePayloadMapper {
	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * @return array<string, mixed>
	 */
	public function from_order( WC_Order $order, int|string $customer_id ): array {
		$created_timestamp       = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		$default_tax_rate        = (float) $this->settings->get( 'default_tax_rate', 15 );
		$default_tax_type        = (string) $this->settings->get( 'default_tax_type', 'S' );
		$default_tax_code        = (string) $this->settings->get( 'default_tax_code', 'VAT15' );
		$default_tax_description = (string) $this->settings->get( 'default_tax_description', 'ضريبة القيمة المضافة 15%' );
		$items = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product  = $item->get_product();
			$furat_id = $product ? $product->get_meta( '_furat_item_id' ) : '';
			if ( ! $furat_id ) {
				continue;
			}

			$tax_meta = $this->get_item_tax_meta( $item );
			$tax_type = $tax_meta['tax_type'] ?: $default_tax_type;
			$tax_code = $tax_meta['tax_code'] ?: $default_tax_code;
			$tax_desc = $tax_meta['exemption_reason'] ?: $default_tax_description;
			$price    = (float) wc_format_decimal( $order->get_item_total( $item, false, false ) );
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


			$items[] = $line;
		}

		$discounts_charges = array();
		$shipping_total    = (float) wc_format_decimal( $order->get_shipping_total() );
		if ( $shipping_total > 0 ) {
			$shipping_tax = (float) wc_format_decimal( $order->get_shipping_tax() );
			$shipping_tax_percent = $this->get_tax_percent_from_totals( $shipping_total, $shipping_tax, $default_tax_rate );
			$discounts_charges[] = array(
				'type'               => 'charge',
				'value_type'         => 'fixed',
				'value'              => $shipping_total,
				'reason'             => __( 'Shipping', 'furat-for-woocommerce' ),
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

		$payments    = array( $this->get_payment_schedule( $order ) );
		$transaction = $this->get_transaction_payload( $order, $created_timestamp );

		$webhook = (string) $this->settings->get( 'invoice_webhook_url', '' );
		if ( '' === $webhook ) {
			$webhook = rest_url( 'furat/v1/webhook' );
		}
		$webhook = $webhook ?: null;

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

		return apply_filters( 'furat_wc_invoice_payload', $payload, $order );
	}

	/**
	 * @return array{tax_type:string, tax_code:string, exemption_reason:string}
	 */
	private function get_item_tax_meta( \WC_Order_Item_Product $item ): array {
		$taxes       = $item->get_taxes();
		$rate_ids    = array_filter( array_keys( (array) ( $taxes['total'] ?? array() ) ) );
		$tax_rate_id = absint( reset( $rate_ids ) );

		if ( ! $tax_rate_id ) {
			return array( 'tax_type' => '', 'tax_code' => '', 'exemption_reason' => '' );
		}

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

		return array(
			'tax_type'         => $tax_type,
			'tax_code'         => $this->tax_code_from_type( $tax_type ),
			'exemption_reason' => (string) ( $row['exemption_reason'] ?? '' ),
		);
	}

	private function get_item_tax_percent( \WC_Order_Item_Product $item ): float {
		$subtotal = (float) $item->get_subtotal();
		$tax      = array_sum( (array) ( $item->get_taxes()['subtotal'] ?? array() ) );

		if ( $subtotal > 0 && $tax > 0 ) {
			return (float) wc_format_decimal( ( $tax / $subtotal ) * 100 );
		}

		return (float) $this->settings->get( 'default_tax_rate', 15 );
	}

	private function get_delivery_date( WC_Order $order ): string {
		$timestamp = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		return $this->format_datetime( strtotime( '+' . absint( $this->settings->get( 'default_delivery_days', 3 ) ) . ' days', $timestamp ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_payment_schedule( WC_Order $order ): array {
		$timestamp        = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		$total_after_vat  = (float) wc_format_decimal( $order->get_total() );
		$vat              = (float) wc_format_decimal( $order->get_total_tax() );
		$total_before_vat = (float) wc_format_decimal( max( 0, $total_after_vat - $vat ) );

		return array(
			'due_date'         => $this->format_datetime( strtotime( '+' . absint( $this->settings->get( 'default_due_days', 5 ) ) . ' days', $timestamp ) ),
			'vat'              => $vat,
			'price_before_vat' => $total_before_vat,
			'price_after_vat'  => $total_after_vat,
			'description'      => __( 'دفعة كاملة', 'furat-for-woocommerce' ),
			'is_include_tax'   => 0,
			'percentage'       => 100,
			'total'            => $total_after_vat,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_transaction_payload( WC_Order $order, int $timestamp ): array {
		$gateway_id      = (string) $order->get_payment_method();
		$payment_type_id = $this->settings->payment_type_for_gateway( $gateway_id );

		return array(
			'amount'           => (float) wc_format_decimal( $order->get_total() ),
			'payment_type_id'  => $payment_type_id,
			'transaction_date' => $this->format_datetime( $timestamp ),
			'description'      => sprintf( 'WooCommerce payment for order #%s', $order->get_order_number() ),
		);
	}

	private function get_tax_percent_from_totals( float $total, float $tax, float $default_rate ): float {
		if ( $total > 0 && $tax > 0 ) {
			return (float) wc_format_decimal( ( $tax / $total ) * 100 );
		}

		return $default_rate;
	}

	private function is_customer_data_complete( WC_Order $order ): bool {
		$fields = array(
			$order->get_billing_first_name(),
			$order->get_billing_last_name(),
			$order->get_billing_email(),
			$order->get_billing_phone(),
			$order->get_billing_address_1(),
			$order->get_billing_city(),
			$order->get_billing_country(),
		);

		foreach ( $fields as $field ) {
			if ( '' === trim( (string) $field ) ) {
				return false;
			}
		}

		return true;
	}

	private function format_datetime( int $timestamp ): string {
		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	private function tax_code_from_type( string $tax_type ): string {
		if ( '' === $tax_type ) {
			return '';
		}

		$upper = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $tax_type ) ?: $tax_type );
		if ( str_starts_with( $upper, 'VAT' ) && preg_match( '/\d+$/', $upper ) ) {
			return $upper;
		}

		return (string) $this->settings->get( 'default_tax_code', 'VAT15' );
	}
}