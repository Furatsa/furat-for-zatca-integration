<?php
/**
 * Payment payload mapper. Maps orders and refunds into payment-related payloads.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\SettingsRepository;
use WC_Order;
use WC_Order_Refund;

class PaymentPayloadMapper {
	// Store settings used when mapping payment payloads.
	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * Build a transaction payload from a WooCommerce order.
	 *
	 * @param WC_Order $order The WooCommerce order.
	 * @return array<string, mixed> The transaction payload.
	 */
	public function transaction_from_order( WC_Order $order ): array {
		// Try the invoice payment ID first, then fall back to the invoice ID.
		$payment_id = $order->get_meta( '_furafoza_invoice_payment_id' );
		if ( ! $payment_id ) {
			$payment_id = $order->get_meta( '_furafoza_invoice_id' );
		}

		// Resolve the remote payment type from the WooCommerce gateway.
		$gateway_id      = (string) $order->get_payment_method();
		$payment_type_id = $this->settings->payment_type_for_gateway( $gateway_id );

		// Build the payment transaction payload expected by the remote API.
		$payload = array(
			'refrence_id'      => 'WC-' . $order->get_id(),
			'amount'           => (float) wc_format_decimal( $order->get_total() ),
			'payment_type_id'  => $payment_type_id,
			'payment_id'       => absint( $payment_id ),
			'isPaid'           => 1,
			'description'      => sprintf( 'WooCommerce payment for order #%s', $order->get_order_number() ),
			'transaction_date' => gmdate( 'Y-m-d' ),
		);

		// Allow the payload to be customized before it is used.
		return apply_filters( 'furafoza_payment_payload', $payload, $order );
	}

	/**
	 * Build a refund payload from a WooCommerce refund and order.
	 *
	 * @param WC_Order_Refund $refund The WooCommerce refund.
	 * @param WC_Order $order The parent WooCommerce order.
	 * @return array<string, mixed> The refund payload.
	 */
	public function refund_from_refund( WC_Order_Refund $refund, WC_Order $order ): array {
		// Build the refund payload with the refund amount and parent transaction ID.
		$payload = array(
			'amount'         => abs( (float) wc_format_decimal( $refund->get_amount() ) ),
			'reason'         => $refund->get_reason() ?: sprintf( 'WooCommerce refund for order #%s', $order->get_order_number() ),
			'transaction_id' => absint( $order->get_meta( '_furafoza_transaction_id' ) ),
		);

		// Allow the refund payload to be customized before it is used.
		return apply_filters( 'furafoza_refund_payload', $payload, $refund, $order );
	}
}

