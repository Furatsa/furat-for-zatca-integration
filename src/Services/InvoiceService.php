<?php
/**
 * Furat invoice API service.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\ApiResponse;
use FuratWooCommerce\API\EndpointRegistry;

class InvoiceService {
	private EndpointRegistry $endpoints;

	public function __construct( private readonly ApiClient $client ) {
		$this->endpoints = new EndpointRegistry();
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function create( array $payload ): ApiResponse {
		return $this->client->post( EndpointRegistry::INVOICES, $payload );
	}

	public function get( int|string $furat_id ): ApiResponse {
		return $this->client->get( $this->endpoints->invoice( $furat_id ) );
	}

	public function search_by_reference( string $reference ): ApiResponse {
		return $this->client->get( $this->endpoints->invoice_reference( $reference ) );
	}
}

