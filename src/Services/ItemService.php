<?php
/**
 * Furat item API service. Service that talks to the remote item endpoints.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\API\ApiClient;
use FurafozaIntegration\API\ApiResponse;
use FurafozaIntegration\API\EndpointRegistry;

class ItemService {
	// Endpoint helper for item-specific paths.
	private EndpointRegistry $endpoints;

	// Store the API client and initialize the endpoint helper.
	public function __construct( private readonly ApiClient $client ) {
		// Create the endpoint registry used for item requests.
		$this->endpoints = new EndpointRegistry();
	}

	/**
	 * List all remote items.
	 *
	 * @return ApiResponse The remote API response.
	 */
	public function list(): ApiResponse {
		// Fetch the item collection endpoint.
		return $this->client->get( EndpointRegistry::ITEMS );
	}

	/**
	 * Create a remote item.
	 *
	 * @param array<string, mixed> $payload Item payload data.
	 * @return ApiResponse The remote API response.
	 */
	public function create( array $payload ): ApiResponse {
		// Send the payload to the item creation endpoint.
		return $this->client->post( EndpointRegistry::ITEMS, $payload );
	}

	/**
	 * Update a remote item by its Furat ID.
	 *
	 * @param int|string $furafoza_id The remote item ID.
	 * @param array<string, mixed> $payload Item payload data.
	 * @return ApiResponse The remote API response.
	 */
	public function update( int|string $furafoza_id, array $payload ): ApiResponse {
		// Send the payload to the item update endpoint.
		return $this->client->put( $this->endpoints->item( $furafoza_id ), $payload );
	}
}

