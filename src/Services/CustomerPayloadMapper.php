<?php
/**
 * Customer payload mapper.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use WC_Order;
use WP_User;

class CustomerPayloadMapper {
	/**
	 * @return array<string, mixed>
	 */
	public function from_user( WP_User $user ): array {
		$first = (string) get_user_meta( $user->ID, 'billing_first_name', true );
		$last  = (string) get_user_meta( $user->ID, 'billing_last_name', true );
		$name  = trim( $first . ' ' . $last );
		if ( '' === $name ) {
			$name = $user->display_name ?: $user->user_login;
		}

		$default_id  = (string) $user->ID;
		$has_arabic  = 1 === preg_match( '/\p{Arabic}/u', $name );
		$has_english = 1 === preg_match( '/[A-Za-z]/', $name );
		$name_ar     = $has_arabic ? $name : "العميل رقم #".$default_id;
		$name_en     = $has_english ? $name : "Customer #".$default_id;

		$payload = array(
			'name_ar'        => $name_ar,
			'name_en'        => $name_en,
			'tax_number'     => (string) get_user_meta( $user->ID, 'billing_vat_number', true ),
			'phone'          => (string) get_user_meta( $user->ID, 'billing_phone', true ),
			'email'          => $user->user_email,
			'address'        => trim( (string) get_user_meta( $user->ID, 'billing_address_1', true ) . ' ' . (string) get_user_meta( $user->ID, 'billing_address_2', true ) ),
			'buildingNumber' => '',
			'district'       => (string) get_user_meta( $user->ID, 'billing_state', true ),
			'city'           => (string) get_user_meta( $user->ID, 'billing_city', true ),
			'mailbox'        => (string) get_user_meta( $user->ID, 'billing_postcode', true ),
			'customer_type_id'     => 8, // 8,1,5
		);

		return apply_filters( 'furat_wc_customer_payload', array_filter( $payload, static fn ( mixed $value ): bool => '' !== $value && null !== $value ), $user );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function from_order( WC_Order $order ): array {
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $name ) {
			$name = $order->get_billing_company() ?: sprintf( 'Order %s Customer', $order->get_order_number() );
		}

		$default_id  = (string) $order->get_user_id();
		$has_arabic  = 1 === preg_match( '/\p{Arabic}/u', $name );
		$has_english = 1 === preg_match( '/[A-Za-z]/', $name );
		$name_ar     = $has_arabic ? $name : "العميل رقم #".$default_id;
		$name_en     = $has_english ? $name : "Customer #".$default_id;

		$payload = array(
			'name_ar'        => $name_ar,
			'name_en'        => $name_en,
			'tax_number'     => (string) $order->get_meta( '_billing_vat_number' ),
			'phone'          => $order->get_billing_phone(),
			'email'          => $order->get_billing_email(),
			'address'        => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
			'buildingNumber' => '',
			'district'       => $order->get_billing_state(),
			'city'           => $order->get_billing_city(),
			'mailbox'        => $order->get_billing_postcode(),
		);

		return apply_filters( 'furat_wc_customer_payload', array_filter( $payload, static fn ( mixed $value ): bool => '' !== $value && null !== $value ), $order );
	}
}

