<?php
/**
 * Furat API client.
 *
 * @package FuratWooCommerce\API
 */

namespace FuratWooCommerce\API;

use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\SettingsRepository;
use WP_Error;

/**
 * Lightweight HTTP client for the Furat API.
 */
class ApiClient {
	public function __construct(
		private readonly SettingsRepository $settings,
		private readonly Logger $logger
	) {}

	/**
	 * @param array<string, mixed> $query Query parameters.
	 */
	public function get( string $path, array $query = array() ): ApiResponse {
		return $this->request( 'GET', $path, array(), $query );
	}

	/**
	 * @param array<string, mixed> $body Body.
	 */
	public function post( string $path, array $body = array() ): ApiResponse {
		return $this->request( 'POST', $path, $body );
	}

	/**
	 * @param array<string, mixed> $body Body.
	 */
	public function put( string $path, array $body = array() ): ApiResponse {
		return $this->request( 'PUT', $path, $body );
	}

	/**
	 * @param array<string, mixed> $body Body.
	 * @param array<string, mixed> $query Query.
	 */
	public function request( string $method, string $path, array $body = array(), array $query = array() ): ApiResponse {
		// Build the final URL first so request logging always reflects the real target.
		$url = $this->settings->api_base_url() . '/' . ltrim( $path, '/' );
		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}

		// Send Bearer-authenticated JSON requests unless the caller is doing a GET.
		$headers = array(
			'Accept'        => 'application/json',
			'Authorization' => 'Bearer ' . $this->settings->api_token(),
		);

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 30,
			'headers' => apply_filters( 'furat_wc_api_headers', $headers, $path, $method ),
		);

		if ( 'GET' !== strtoupper( $method ) ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$this->logger->debug( 'Furat API request.', array( 'method' => $method, 'url' => $url, 'body' => $body ) );

		// Transport errors are returned as a failed ApiResponse so callers can handle them uniformly.
		$response = wp_remote_request( $url, $args );
		if ( $response instanceof WP_Error ) {
			$this->logger->error( 'Furat API transport error.', array( 'error' => $response->get_error_message(), 'url' => $url ) );
			return new ApiResponse( false, 0, null, $response->get_error_message() );
		}

		// Normalize the response payload once so downstream services work with a consistent shape.
		$status  = (int) wp_remote_retrieve_response_code( $response );
		$raw     = (string) wp_remote_retrieve_body( $response );
		$headers = wp_remote_retrieve_headers( $response );
		$data    = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$data = null;
		}

		$message = $this->extract_message( $data, $status );
		$success = $status >= 200 && $status < 300;

		$log_context = array( 'status' => $status, 'message' => $message, 'path' => $path );
		$success ? $this->logger->debug( 'Furat API response.', $log_context ) : $this->logger->warning( 'Furat API error response.', $log_context );

		return new ApiResponse( $success, $status, is_array( $data ) ? $data : null, $message, is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers );
	}

	/**
	 * @param mixed $data Parsed data.
	 * @return string Human-readable error message when the API did not provide one.
	 */
	private function extract_message( mixed $data, int $status ): string {
		if ( is_array( $data ) && isset( $data['message'] ) ) {
			return (string) json_encode( $data );
		}

		return match ( $status ) {
			401 => __( 'Unauthenticated Furat API request.', 'furat-for-woocommerce' ),
			403 => __( 'Furat API access is forbidden.', 'furat-for-woocommerce' ),
			404 => __( 'Furat API resource was not found.', 'furat-for-woocommerce' ),
			422 => __( 'Furat API validation failed.', 'furat-for-woocommerce' ),
			429 => __( 'Furat API rate limit reached.', 'furat-for-woocommerce' ),
			500 => __( 'Furat API internal server error.', 'furat-for-woocommerce' ),
			default => '',
		};
	}
}

