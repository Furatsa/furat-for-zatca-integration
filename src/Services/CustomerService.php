<?php
/**
 * Furat customer API service.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\API\ApiClient;
use FurafozaIntegration\API\ApiResponse;
use FurafozaIntegration\API\EndpointRegistry;

// Service that talks to the remote customer endpoints.
class CustomerService {
	// Low-level API client used for all customer requests.
	public function __construct( private readonly ApiClient $client ) {}

	/**
	 * Search for a customer by name.
	 *
	 * @param string $name The lookup name.
	 * @return ApiResponse The remote API response.
	 */
	public function search( string $name ): ApiResponse {
		// Send a post request to the customer search endpoint.
		return $this->client->post( EndpointRegistry::CUSTOMERS_SEARCH, array( 'name' => $name ) );
	}

	/**
	 * Create a new customer.
	 *
	 * @param array<string, mixed> $payload Customer payload data.
	 * @return ApiResponse The remote API response.
	 */
	public function create( array $payload ): ApiResponse {
		// Send a POST request to create the customer remotely.
		return $this->client->post( EndpointRegistry::CUSTOMERS_CREATE, $payload );
	}
}

