<?php
/**
 * Customer payload mapper. Maps WordPress and WooCommerce customer data into the payload format expected by Furat.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

// Import the WooCommerce order type for order-based payload mapping.
use WC_Order;
// Import the WordPress user type for user-based payload mapping.
use WP_User;

class CustomerPayloadMapper {
	/**
	 * Build a customer payload from a WordPress user.
	 *
	 * @param WP_User $user The WordPress user to map.
	 * @return array<string, mixed> The mapped Furat customer payload.
	 */
	public function from_user( WP_User $user ): array {
		// Read the user's billing first name from user meta.
		$first = (string) get_user_meta( $user->ID, 'billing_first_name', true );
		// Read the user's billing last name from user meta.
		$last  = (string) get_user_meta( $user->ID, 'billing_last_name', true );
		// Read the invoice type to determine whether this user is a tax customer.
		$invoice_type = (string) get_user_meta( $user->ID, '_furafoza_invoice_type', true );
		// Build the display name from either company or personal name depending on invoice type.
		$name  = $invoice_type === 'tax'? get_user_meta( $user->ID, 'billing_company', true ) :trim( $first . ' ' . $last );
		// Fall back to the display name or login name when no billing name is available.
		if ( '' === $name ) {
			$name = $user->display_name ?: $user->user_login;
		}

		// Use the user ID as a fallback identifier when building localized names.
		$default_id  = (string) $user->ID;
		// Detect whether the name already contains Arabic characters.
		$has_arabic  = 1 === preg_match( '/\p{Arabic}/u', $name );
		// Detect whether the name already contains Latin characters.
		$has_english = 1 === preg_match( '/[A-Za-z]/', $name );
		// Prefer the real name if it is Arabic; otherwise generate an Arabic fallback label.
		$name_ar     = $has_arabic ? $name : "العميل رقم #".$default_id;
		// Prefer the real name if it is English; otherwise generate an English fallback label.
		$name_en     = $has_english ? $name : "Customer #".$default_id;

		// Build the payload that will be sent to the remote customer API.
		$payload = array(
			// Arabic customer name used by the remote system.
			'name_ar'        => $name_ar,
			// English customer name used by the remote system.
			'name_en'        => $name_en,
			// Tax identification number stored in user meta.
			'tax_number'     => (string) get_user_meta( $user->ID, '_furafoza_tax_id', true ),
			// Commercial registration number stored in user meta.
			'license_number' => (string) get_user_meta( $user->ID, '_furafoza_commercial_reg_no', true ),
			// Billing phone number.
			'phone'          => (string) get_user_meta( $user->ID, 'billing_phone', true ),
			// WordPress user email address.
			'email'          => $user->user_email,
			// Concatenate the billing address lines into one address string.
			'address'        => trim( (string) get_user_meta( $user->ID, 'billing_address_1', true ) . ' ' . (string) get_user_meta( $user->ID, 'billing_address_2', true ) ),
			// Building number stored in custom user meta.
			'buildingNumber' => (string) get_user_meta( $user->ID, '_furafoza_bulding_no', true ),
			// Billing state or district.
			'district'       => (string) get_user_meta( $user->ID, 'billing_state', true ),
			// Billing city.
			'city'           => (string) get_user_meta( $user->ID, 'billing_city', true ),
			// Billing postal code used as mailbox information.
			'mailbox'        => (string) get_user_meta( $user->ID, 'billing_postcode', true ),
			// Remote customer type ID depends on whether the invoice type is tax.
			'customer_type_id'     => $invoice_type=== 'tax' ? 1 : 8, // 8,1,5
		);

		// Remove empty values, then allow other code to modify the payload before it is used.
		return apply_filters( 'furafoza_customer_payload', array_filter( $payload, static fn ( mixed $value ): bool => '' !== $value && null !== $value ), $user );
	}

	/**
	 * Build a customer payload from a WooCommerce order.
	 *
	 * @param WC_Order $order The WooCommerce order to map.
	 * @return array<string, mixed> The mapped Furat customer payload.
	 */
	public function from_order( WC_Order $order ): array {
		// Read the invoice type from the order meta so we can decide how to build the name.
		$invoice_type = (string) $order->get_meta( '_furafoza_invoice_type' );
		
		// Build the display name from company or personal billing data depending on invoice type.
		$name = $invoice_type === 'tax'? $order->get_meta('billing_company' ) :trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		// Fall back to company name or a generated order label when no name is available.
		if ( '' === $name ) {
			$name = $order->get_billing_company() ?: sprintf( 'Order %s Customer', $order->get_order_number() );
		}

		// Detect whether the name already contains Arabic characters.
		$has_arabic  = 1 === preg_match( '/\p{Arabic}/u', $name );
		// Detect whether the name already contains Latin characters.
		$has_english = 1 === preg_match( '/[A-Za-z]/', $name );
		// Prefer the real Arabic name; otherwise generate an Arabic fallback label.
		$name_ar     = $has_arabic ? $name : "عميل طلب ".$order->get_order_number();
		// Prefer the real English name; otherwise generate an English fallback label.
		$name_en     = $has_english ? $name : "Customer for Order ".$order->get_order_number();

		// Build the payload that will be sent to the remote customer API.
		$payload = array(
			// Arabic customer name used by the remote system.
			'name_ar'        => $name_ar,
			// English customer name used by the remote system.
			'name_en'        => $name_en,
			// Tax identification number stored on the order.
			'tax_number'     => (string) $order->get_meta( '_furafoza_tax_id' ),
			// Commercial registration number stored on the order.
			'license_number' => (string) $order->get_meta( '_furafoza_commercial_reg_no' ),
			// Billing phone number from the order.
			'phone'          => $order->get_billing_phone(),
			// Billing email address from the order.
			'email'          => $order->get_billing_email(),
			// Concatenate both billing address lines into one address string.
			'address'        => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
			// Building number stored in order meta.
			'buildingNumber' => (string) $order->get_meta( '_furafoza_bulding_no' ),
			// Billing state or district.
			'district'       => $order->get_billing_state(),
			// Billing city.
			'city'           => $order->get_billing_city(),
			// Billing postal code used as mailbox information.
			'mailbox'        => $order->get_billing_postcode(),
			// Remote customer type ID depends on whether the invoice type is tax.
			'customer_type_id'     => $invoice_type === 'tax' ? 1 : 8
		);

		// Remove empty values, then allow other code to modify the payload before it is used.
		return apply_filters( 'furafoza_customer_payload', array_filter( $payload, static fn ( mixed $value ): bool => '' !== $value && null !== $value ), $order );
	}
}

