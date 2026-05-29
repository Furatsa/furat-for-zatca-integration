<?php
/**
 * Furat item API service.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\ApiResponse;
use FuratWooCommerce\API\EndpointRegistry;

class ItemService {
	private EndpointRegistry $endpoints;

	public function __construct( private readonly ApiClient $client ) {
		$this->endpoints = new EndpointRegistry();
	}

	public function list(): ApiResponse {
		return $this->client->get( EndpointRegistry::ITEMS );
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function create( array $payload ): ApiResponse {
		return $this->client->post( EndpointRegistry::ITEMS, $payload );
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function update( int|string $furat_id, array $payload ): ApiResponse {
		return $this->client->put( $this->endpoints->item( $furat_id ), $payload );
	}
}

