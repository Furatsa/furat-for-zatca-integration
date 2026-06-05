<?php
/**
 * Furat payment/refund API service. Service that talks to the remote payment and refund endpoints.
 *
 * @package FurafozaIntegration\Services
 */

namespace FurafozaIntegration\Services;

use FurafozaIntegration\API\ApiClient;
use FurafozaIntegration\API\ApiResponse;
use FurafozaIntegration\API\EndpointRegistry;

class PaymentService {
	// Low-level API client used for all payment requests.
	public function __construct( private readonly ApiClient $client ) {}

	/**
	 * Create a remote transaction.
	 *
	 * @param array<string, mixed> $payload Transaction payload data.
	 * @return ApiResponse The remote API response.
	 */
	public function create_transaction( array $payload ): ApiResponse {
		// Send the transaction payload to the remote transactions endpoint.
		return $this->client->post( EndpointRegistry::TRANSACTIONS, $payload );
	}

	/**
	 * Create a remote refund.
	 *
	 * @param array<string, mixed> $payload Refund payload data.
	 * @return ApiResponse The remote API response.
	 */
	public function create_refund( array $payload ): ApiResponse {
		// Send the refund payload to the remote refunds endpoint.
		return $this->client->post( EndpointRegistry::REFUNDS, $payload );
	}
}

