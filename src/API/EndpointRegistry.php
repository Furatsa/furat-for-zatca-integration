<?php
/**
 * Furat API endpoint paths.
 *
 * @package FuratWooCommerce\API
 */

namespace FuratWooCommerce\API;

class EndpointRegistry {
	public const CURRENCIES       = '/app/currencies';
	public const TAX_CONSTANTS    = '/app/tax-constants';
	public const PAYMENT_TYPES    = '/app/paymentTypes';
	public const CUSTOMERS_SEARCH = '/app/customers-by-name';
	public const CUSTOMERS_CREATE = '/app/add-customer';
	public const ITEMS            = '/app/items';
	public const INVOICES         = '/app/invoices';
	public const TRANSACTIONS     = '/app/transactions';
	public const REFUNDS          = '/app/refunds';

	public function item( int|string $id ): string {
		return self::ITEMS . '/' . rawurlencode( (string) $id );
	}

	public function invoice( int|string $id ): string {
		return self::INVOICES . '/' . rawurlencode( (string) $id );
	}

	public function invoice_reference( string $reference ): string {
		return self::INVOICES . '/reference/' . rawurlencode( $reference );
	}
}

