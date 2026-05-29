<?php
/**
 * Furat customer API service.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\ApiResponse;
use FuratWooCommerce\API\EndpointRegistry;

class CustomerService {
	public function __construct( private readonly ApiClient $client ) {}

	public function search( string $name ): ApiResponse {
		return $this->client->get( EndpointRegistry::CUSTOMERS_SEARCH, array( 'name' => $name ) );
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function create( array $payload ): ApiResponse {
		return $this->client->post( EndpointRegistry::CUSTOMERS_CREATE, $payload );
	}
}

