<?php
/**
 * Furat API endpoint paths. Central registry for Furat API endpoint paths and builders.
 *
 * @package FurafozaIntegration\API
 */

namespace FurafozaIntegration\API;

class EndpointRegistry {
	// API endpoint for listing available currencies.
	public const CURRENCIES       = '/app/currencies';
	// API endpoint for fetching tax type constants.
	public const TAX_CONSTANTS    = '/app/tax-constants';
	// API endpoint for fetching payment type options.
	public const PAYMENT_TYPES    = '/app/paymentTypes';
	// API endpoint for searching existing customers by name.
	public const CUSTOMERS_SEARCH = '/app/customers-by-name';
	// API endpoint for creating new customers.
	public const CUSTOMERS_CREATE = '/app/add-customer';
	// API endpoint for items collection.
	public const ITEMS            = '/app/items';
	// API endpoint for invoices collection.
	public const INVOICES         = '/app/invoices';
	// API endpoint for creating transactions.
	public const TRANSACTIONS     = '/app/transactions';
	// API endpoint for creating refunds.
	public const REFUNDS          = '/app/refunds';

	/**
	 * Build the item-specific endpoint for a Furat item.
	 *
	 * @param int|string $id The remote item ID.
	 * @return string The endpoint path.
	 */
	public function item( int|string $id ): string {
		return self::ITEMS . '/' . rawurlencode( (string) $id );
	}

	/**
	 * Build the invoice-specific endpoint for a Furat invoice.
	 *
	 * @param int|string $id The remote invoice ID.
	 * @return string The endpoint path.
	 */
	public function invoice( int|string $id ): string {
		return self::INVOICES . '/' . rawurlencode( (string) $id );
	}

	/**
	 * Build the endpoint for looking up invoices by external reference.
	 *
	 * @param string $reference The external invoice reference.
	 * @return string The endpoint path.
	 */
	public function invoice_reference( string $reference ): string {
		return self::INVOICES . '/reference/' . rawurlencode( $reference );
	}
}

