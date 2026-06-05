<?php
/**
 * Webhook signature verifier. Validates inbound webhook signatures from Furat.
 *
 * @package FurafozaIntegration\Webhooks
 */

namespace FurafozaIntegration\Webhooks;

use FurafozaIntegration\SettingsRepository;
use WP_REST_Request;

class SignatureVerifier {
	// Store settings for webhook secret retrieval.
	private readonly SettingsRepository $settings;

	// Initialize the verifier with required settings.
	public function __construct( SettingsRepository $settings ) {
		// Store settings for accessing the webhook secret.
		$this->settings = $settings;
	}

	/**
	 * Validate a webhook request signature.
	 *
	 * Supports both the Furat header format and GitHub format for compatibility
	 * with local testing and development.
	 *
	 * @param WP_REST_Request $request The incoming webhook request.
	 * @return bool True when the signature is valid.
	 */
	public function verify( WP_REST_Request $request ): bool {
		// Get the webhook secret from plugin settings.
		$secret = $this->settings->webhook_secret();
		// Return false if no secret is configured.
		if ( '' === $secret ) {
			return false;
		}

		// Get the request body.
		$body      = $request->get_body();
		// Try to get the Furat header first, fall back to GitHub format.
		$signature = $request->get_header( 'x-furat-signature' ) ?: $request->get_header( 'x-hub-signature-256' );
		// Return false if no signature header was provided.
		if ( ! $signature ) {
			return false;
		}

		// Compute the expected signature using HMAC-SHA256.
		$expected = hash_hmac( 'sha256', $body, $secret );
		// Remove the 'sha256=' prefix if present in the provided signature.
		$signature = preg_replace( '/^sha256=/', '', trim( $signature ) );

		// Use constant-time comparison to prevent timing attacks.
		return is_string( $signature ) && hash_equals( $expected, $signature );
	}
}

