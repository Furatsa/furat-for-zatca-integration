<?php
/**
 * Furat invoice API service. Service that talks to the remote invoice endpoints.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\ApiResponse;
use FuratWooCommerce\API\EndpointRegistry;

class InvoiceService {
	// Helper for building invoice-specific endpoint paths.
	private EndpointRegistry $endpoints;

	// Store the API client and initialize the endpoint helper.
	public function __construct( private readonly ApiClient $client ) {
		// Create the endpoint registry used for invoice lookups.
		$this->endpoints = new EndpointRegistry();
	}

	/**
	 * Create a new invoice remotely.
	 *
	 * @param array<string, mixed> $payload Invoice payload data.
	 * @return ApiResponse The remote API response.
	 */
	public function create( array $payload ): ApiResponse {
		// Send the invoice payload to the remote create endpoint.
		return $this->client->post( EndpointRegistry::INVOICES, $payload );
	}

	/**
	 * Fetch a remote invoice by its Furat ID.
	 *
	 * @param int|string $furat_id The remote invoice ID.
	 * @return ApiResponse The remote API response.
	 */
	public function get( int|string $furat_id ): ApiResponse {
		// Resolve the invoice endpoint for the requested ID.
		return $this->client->get( $this->endpoints->invoice( $furat_id ) );
	}

	/**
	 * Search invoices by reference.
	 *
	 * @param string $reference The invoice reference string.
	 * @return ApiResponse The remote API response.
	 */
	public function search_by_reference( string $reference ): ApiResponse {
		// Query the invoice reference endpoint.
		return $this->client->get( $this->endpoints->invoice_reference( $reference ) );
	}
}

