<?php
/**
 * Furat API client. Lightweight HTTP client for the Furat API
 *
 * @package FurafozaIntegration\API
 */

namespace FurafozaIntegration\API;

use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\SettingsRepository;
use WP_Error;

class ApiClient {
	// Store settings used for building authenticated requests.
	private readonly SettingsRepository $settings;
	// Logger for recording request/response details.
	private readonly Logger $logger;

	// Initialize the API client with required dependencies.
	public function __construct(
		SettingsRepository $settings,
		Logger $logger
	) {
		// Store the settings for API configuration.
		$this->settings = $settings;
		// Store the logger for diagnostic output.
		$this->logger = $logger;
	}

	/**
	 * Perform a GET request to the remote API.
	 *
	 * @param string $path The API endpoint path.
	 * @param array<string, mixed> $query Query parameters.
	 * @return ApiResponse The response object.
	 */
	public function get( string $path, array $query = array() ): ApiResponse {
		return $this->request( 'GET', $path, array(), $query );
	}

	/**
	 * Perform a POST request to the remote API.
	 *
	 * @param string $path The API endpoint path.
	 * @param array<string, mixed> $body Request body data.
	 * @return ApiResponse The response object.
	 */
	public function post( string $path, array $body = array() ): ApiResponse {
		return $this->request( 'POST', $path, $body );
	}

	/**
	 * Perform a PUT request to the remote API.
	 *
	 * @param string $path The API endpoint path.
	 * @param array<string, mixed> $body Request body data.
	 * @return ApiResponse The response object.
	 */
	public function put( string $path, array $body = array() ): ApiResponse {
		return $this->request( 'PUT', $path, $body );
	}

	/**
	 * Perform a generic HTTP request to the remote API.
	 *
	 * @param string $method The HTTP method (GET, POST, PUT, etc).
	 * @param string $path The API endpoint path.
	 * @param array<string, mixed> $body Request body data.
	 * @param array<string, mixed> $query Query parameters.
	 * @return ApiResponse The response object.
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
			'headers' => apply_filters( 'furafoza_api_headers', $headers, $path, $method ),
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
			401 => __( 'Unauthenticated Furat API request.', 'furat-for-zatca-integration' ),
			403 => __( 'Furat API access is forbidden.', 'furat-for-zatca-integration' ),
			404 => __( 'Furat API resource was not found.', 'furat-for-zatca-integration' ),
			422 => __( 'Furat API validation failed.', 'furat-for-zatca-integration' ),
			429 => __( 'Furat API rate limit reached.', 'furat-for-zatca-integration' ),
			500 => __( 'Furat API internal server error.', 'furat-for-zatca-integration' ),
			default => '',
		};
	}
}

