<?php
/**
 * Payment payload mapper.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\SettingsRepository;
use WC_Order;
use WC_Order_Refund;

class PaymentPayloadMapper {
	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * @return array<string, mixed>
	 */
	public function transaction_from_order( WC_Order $order ): array {
		$payment_id = $order->get_meta( '_furat_invoice_payment_id' );
		if ( ! $payment_id ) {
			$payment_id = $order->get_meta( '_furat_invoice_id' );
		}

		$gateway_id      = (string) $order->get_payment_method();
		$payment_type_id = $this->settings->payment_type_for_gateway( $gateway_id );

		$payload = array(
			'refrence_id'      => 'WC-' . $order->get_id(),
			'amount'           => (float) wc_format_decimal( $order->get_total() ),
			'payment_type_id'  => $payment_type_id,
			'payment_id'       => absint( $payment_id ),
			'isPaid'           => 1,
			'description'      => sprintf( 'WooCommerce payment for order #%s', $order->get_order_number() ),
			'transaction_date' => gmdate( 'Y-m-d' ),
		);

		return apply_filters( 'furat_wc_payment_payload', $payload, $order );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function refund_from_refund( WC_Order_Refund $refund, WC_Order $order ): array {
		$payload = array(
			'amount'         => abs( (float) wc_format_decimal( $refund->get_amount() ) ),
			'reason'         => $refund->get_reason() ?: sprintf( 'WooCommerce refund for order #%s', $order->get_order_number() ),
			'transaction_id' => absint( $order->get_meta( '_furat_transaction_id' ) ),
		);

		return apply_filters( 'furat_wc_refund_payload', $payload, $refund, $order );
	}
}

