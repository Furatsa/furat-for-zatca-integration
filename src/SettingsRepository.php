<?php
/**
 * Settings access and sanitization. Provides access to plugin settings, defaults, sanitization, and masking helpers.
 *
 * @package FuratWooCommerce
 */

namespace FuratWooCommerce;

class SettingsRepository {
	// Option name used to store all plugin settings in WordPress.
	public const OPTION = 'furat_wc_settings';

	/**
	 * Return the default settings used when no saved options exist.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array(
			'enabled'                 => 'no',
			'is_connected'            => 'no',
			'api_base_url'            => 'https://{domain}.furat.sa/api/invoicing/v1',
			'api_token'               => '',
			'sync_mode'               => 'automatic',
			'debug_mode' 	  		  => 'no',
			'enable_customer_sync'    => 'yes',
			'enable_item_sync'        => 'yes',
			'enable_invoice_sync'     => 'yes',
			'enable_payment_sync'     => 'yes',
			'webhook_secret'          => '',
			'default_tax_rate'        => '15',
			'default_tax_type'        => 'S',
			'default_tax_code'        => 'VAT15',
			'default_tax_description' => 'ضريبة القيمة المضافة 15%',
			'default_payment_type_id' => '3',
			'default_currency_id'     => '1',
			'default_delivery_days'   => 0,
			'default_due_days'        => 0,
			'invoice_webhook_url'     => '',
			'order_statuses'          => array( 'processing', 'completed' ),
			'max_retry_attempts'      => 3,
		);
	}

	/**
	 * Retrieve all saved settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		// Load the raw settings option from WordPress.
		$settings = get_option( self::OPTION, array() );
		// Merge stored values with defaults so all expected keys exist.
		return wp_parse_args( is_array( $settings ) ? $settings : array(), $this->defaults() );
	}

	/**
	 * Get a single setting value by key.
	 *
	 * @param string $key The setting key.
	 * @param mixed $default The fallback value.
	 * @return mixed The stored setting value or the fallback.
	 */
	public function get( string $key, mixed $default = null ): mixed {
		// Read the merged settings array once, then return the requested key.
		$settings = $this->all();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Check whether the integration is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		// The integration is enabled only when the stored flag is set to yes.
		return 'yes' === $this->get( 'enabled', 'no' );
	}

	/**
	 * Check whether debug logging is enabled.
	 *
	 * @return bool
	 */
	public function is_debug(): bool {
		// Debug mode is driven by a dedicated settings flag.
		return 'yes' === $this->get( 'debug_mode', 'no' );
	}

	/**
	 * Get the configured API base URL.
	 *
	 * @return string
	 */
	public function api_base_url(): string {
		// Allow the base URL to be filtered before normalizing trailing slashes.
		return untrailingslashit( (string) apply_filters( 'furat_wc_api_base_url', $this->get( 'api_base_url', '' ) ) );
	}

	/**
	 * Get the configured API token.
	 *
	 * @return string
	 */
	public function api_token(): string {
		// API token is stored as a plain string value.
		return (string) $this->get( 'api_token', '' );
	}

	/**
	 * Get the configured webhook secret.
	 *
	 * @return string
	 */
	public function webhook_secret(): string {
		// Webhook secret is stored as a plain string value.
		return (string) $this->get( 'webhook_secret', '' );
	}

	/**
	 * Get the maximum number of retry attempts allowed for sync jobs.
	 *
	 * @return int
	 */
	public function max_retry_attempts(): int {
		// Always enforce at least one retry attempt.
		return max( 1, absint( $this->get( 'max_retry_attempts', 3 ) ) );
	}

	/**
	 * Resolve the payment type ID configured for a WooCommerce gateway.
	 *
	 * @param string $gateway_id The gateway identifier.
	 * @return int The payment type ID, or the fallback value.
	 */
	public function payment_type_for_gateway( string $gateway_id ): int {
		// Use the default payment type until a gateway-specific value is found.
		$fallback = absint( $this->get( 'default_payment_type_id', 1 ) );
		// Sanitize the gateway ID before building the WooCommerce settings key.
		$gateway_id = sanitize_key( $gateway_id );
		if ( '' === $gateway_id ) {
			return $fallback;
		}

		// Read the WooCommerce gateway settings for the requested gateway.
		$gateway_settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );
		if ( is_array( $gateway_settings ) ) {
			// Prefer the plugin-specific payment type setting when it exists.
			$value = $gateway_settings['furat_payment_type_id'] ?? '';
			if ( '' !== (string) $value ) {
				$value = absint( $value );
				return $value > 0 ? $value : $fallback;
			}
		}

		return $fallback;
	}

	/**
	 * Get the configured order statuses that are eligible for invoice sync.
	 *
	 * @return list<string>
	 */
	public function order_statuses(): array {
		// Load the raw value from settings and normalize it to an array of statuses.
		$value = $this->get( 'order_statuses', array( 'processing', 'completed' ) );
		if ( is_string( $value ) ) {
			// Support comma-separated values as well as arrays.
			$value = array_filter( array_map( 'trim', explode( ',', $value ) ) );
		}

		// Return unique sanitized status keys in array form.
		return array_values( array_unique( array_map( 'sanitize_key', is_array( $value ) ? $value : array() ) ) );
	}

	/**
	 * Sanitize raw settings input before saving.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input ): array {
		// Preserve the current settings so masked secrets can be retained when needed.
		$current = $this->all();

		// Normalize checkbox, text, URL, and numeric values into the expected storage format.
		$sanitized = array(
			'enabled'                 => ! empty( $input['enabled'] ) ? 'yes' : 'no',
			'is_connected'            => 'yes',
			'api_base_url'            => esc_url_raw( (string) ( $input['api_base_url'] ?? '' ) ),
			'api_token'               => $this->sanitize_secret( (string) ( $input['api_token'] ?? '' ), (string) $current['api_token'] ),
			'sync_mode'               => in_array( (string) ( $input['sync_mode'] ?? '' ), array( 'manual', 'automatic' ), true ) ? (string) $input['sync_mode'] : 'automatic',
			'enable_customer_sync'    => ! empty( $input['enable_customer_sync'] ) ? 'yes' : 'no',
			'debug_mode'    		  => ! empty( $input['debug_mode'] ) ? 'yes' : 'no',
			'enable_item_sync'        => ! empty( $input['enable_item_sync'] ) ? 'yes' : 'no',
			'enable_invoice_sync'     => ! empty( $input['enable_invoice_sync'] ) ? 'yes' : 'no',
			'enable_payment_sync'     => ! empty( $input['enable_payment_sync'] ) ? 'yes' : 'no',
			'webhook_secret'          => $this->sanitize_secret( (string) ( $input['webhook_secret'] ?? '' ), (string) $current['webhook_secret'] ),
			'default_tax_rate'        => (string) wc_format_decimal( $input['default_tax_rate'] ?? 15 ),
			'default_tax_type'        => sanitize_text_field( (string) ( $input['default_tax_type'] ?? 'S' ) ),
			'default_tax_code'        => sanitize_text_field( (string) ( $input['default_tax_code'] ?? 'VAT15' ) ),
			'default_tax_description' => sanitize_text_field( (string) ( $input['default_tax_description'] ?? '' ) ),
			'default_payment_type_id' => absint( $input['default_payment_type_id'] ?? 0 ),
			'default_currency_id'     => absint( $input['default_currency_id'] ?? 1 ),
			'default_delivery_days'   => max( 0, absint( $input['default_delivery_days'] ?? 3 ) ),
			'default_due_days'        => max( 0, absint( $input['default_due_days'] ?? 5 ) ),
			'invoice_webhook_url'     => esc_url_raw( (string) ( $input['invoice_webhook_url'] ?? '' ) ),
			'max_retry_attempts'      => max( 1, absint( $input['max_retry_attempts'] ?? 3 ) ),
		);

		// Normalize order statuses separately so both arrays and comma-separated strings are supported.
		$statuses = $input['order_statuses'] ?? array( 'processing', 'completed' );
		if ( is_string( $statuses ) ) {
			// Split comma-separated statuses and trim whitespace.
			$statuses = array_filter( array_map( 'trim', explode( ',', $statuses ) ) );
		}
		// Store unique sanitized status keys.
		$sanitized['order_statuses'] = array_values( array_unique( array_map( 'sanitize_key', is_array( $statuses ) ? $statuses : array() ) ) );

		return $sanitized;
	}

	/**
	 * Mask a secret value for display.
	 *
	 * @param string $secret The secret value.
	 * @return string The masked value.
	 */
	public function mask( string $secret ): string {
		// Return an empty string when there is nothing to mask.
		if ( '' === $secret ) {
			return '';
		}

		// Keep the last four characters visible to help identify the secret.
		return str_repeat( '*', max( 8, strlen( $secret ) - 4 ) ) . substr( $secret, -4 );
	}

	/**
	 * Redact sensitive fields from log context arrays.
	 *
	 * @param array<string, mixed> $context Log context.
	 * @return array<string, mixed>
	 */
	public function redact_context( array $context ): array {
		// Redact known sensitive keys and recurse into nested arrays.
		foreach ( $context as $key => $value ) {
			if ( preg_match( '/token|secret|authorization|api_key/i', (string) $key ) ) {
				$context[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = $this->redact_context( $value );
			}
		}

		return $context;
	}

	// Keep a previous secret value when the submitted value is empty or masked.
	private function sanitize_secret( string $value, string $current ): string {
		// Trim whitespace before validation.
		$value = trim( $value );

		// Preserve the existing value when the field is empty or contains a masked placeholder.
		if ( '' === $value || str_starts_with( $value, '********' ) ) {
			return $current;
		}

		// Otherwise sanitize the submitted secret normally.
		return sanitize_text_field( $value );
	}
}
