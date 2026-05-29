<?php
/**
 * Webhook signature verifier.
 *
 * @package FuratWooCommerce\Webhooks
 */

namespace FuratWooCommerce\Webhooks;

use FuratWooCommerce\SettingsRepository;
use WP_REST_Request;

class SignatureVerifier {
	public function __construct( private readonly SettingsRepository $settings ) {}

	public function verify( WP_REST_Request $request ): bool {
		$secret = $this->settings->webhook_secret();
		if ( '' === $secret ) {
			return false;
		}

		$body      = $request->get_body();
		$signature = $request->get_header( 'x-furat-signature' ) ?: $request->get_header( 'x-hub-signature-256' );
		if ( ! $signature ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $body, $secret );
		$signature = preg_replace( '/^sha256=/', '', trim( $signature ) );

		return is_string( $signature ) && hash_equals( $expected, $signature );
	}
}

