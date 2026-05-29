<?php
/**
 * Furat payment/refund API service.
 *
 * @package FuratWooCommerce\Services
 */

namespace FuratWooCommerce\Services;

use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\ApiResponse;
use FuratWooCommerce\API\EndpointRegistry;

class PaymentService {
	public function __construct( private readonly ApiClient $client ) {}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function create_transaction( array $payload ): ApiResponse {
		return $this->client->post( EndpointRegistry::TRANSACTIONS, $payload );
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	public function create_refund( array $payload ): ApiResponse {
		return $this->client->post( EndpointRegistry::REFUNDS, $payload );
	}
}

