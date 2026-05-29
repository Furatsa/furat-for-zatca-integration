<?php
/**
 * Settings access and sanitization.
 *
 * @package FuratWooCommerce
 */

namespace FuratWooCommerce;

class SettingsRepository {
	public const OPTION = 'furat_wc_settings';

	/**
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array(
			'enabled'                 => 'no',
			'is_connected'            => 'no',
			'api_base_url'            => 'https://your-domain.com/api/invoicing/v1',
			'api_token'               => '',
			'sync_mode'               => 'automatic',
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
	 * @return array<string, mixed>
	 */
	public function all(): array {
		$settings = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $settings ) ? $settings : array(), $this->defaults() );
	}

	public function get( string $key, mixed $default = null ): mixed {
		$settings = $this->all();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	public function is_enabled(): bool {
		return 'yes' === $this->get( 'enabled', 'no' );
	}

	public function is_debug(): bool {
		return 'yes' === $this->get( 'debug_mode', 'no' );
	}

	public function api_base_url(): string {
		return untrailingslashit( (string) apply_filters( 'furat_wc_api_base_url', $this->get( 'api_base_url', '' ) ) );
	}

	public function api_token(): string {
		return (string) $this->get( 'api_token', '' );
	}

	public function webhook_secret(): string {
		return (string) $this->get( 'webhook_secret', '' );
	}

	public function max_retry_attempts(): int {
		return max( 1, absint( $this->get( 'max_retry_attempts', 3 ) ) );
	}

	public function payment_type_for_gateway( string $gateway_id ): int {
		$fallback = absint( $this->get( 'default_payment_type_id', 1 ) );
		$gateway_id = sanitize_key( $gateway_id );
		if ( '' === $gateway_id ) {
			return $fallback;
		}

		$gateway_settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );
		if ( is_array( $gateway_settings ) ) {
			$value = $gateway_settings['furat_payment_type_id'] ?? '';
			if ( '' !== (string) $value ) {
				$value = absint( $value );
				return $value > 0 ? $value : $fallback;
			}
		}

		return $fallback;
	}

	/**
	 * @return list<string>
	 */
	public function order_statuses(): array {
		$value = $this->get( 'order_statuses', array( 'processing', 'completed' ) );
		if ( is_string( $value ) ) {
			$value = array_filter( array_map( 'trim', explode( ',', $value ) ) );
		}

		return array_values( array_unique( array_map( 'sanitize_key', is_array( $value ) ? $value : array() ) ) );
	}

	/**
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input ): array {
		$current = $this->all();

		$sanitized = array(
			'enabled'                 => ! empty( $input['enabled'] ) ? 'yes' : 'no',
			'is_connected'            => 'yes',
			'api_base_url'            => esc_url_raw( (string) ( $input['api_base_url'] ?? '' ) ),
			'api_token'               => $this->sanitize_secret( (string) ( $input['api_token'] ?? '' ), (string) $current['api_token'] ),
			'sync_mode'               => in_array( (string) ( $input['sync_mode'] ?? '' ), array( 'manual', 'automatic' ), true ) ? (string) $input['sync_mode'] : 'automatic',
			'enable_customer_sync'    => ! empty( $input['enable_customer_sync'] ) ? 'yes' : 'no',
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

		$statuses = $input['order_statuses'] ?? array( 'processing', 'completed' );
		if ( is_string( $statuses ) ) {
			$statuses = array_filter( array_map( 'trim', explode( ',', $statuses ) ) );
		}
		$sanitized['order_statuses'] = array_values( array_unique( array_map( 'sanitize_key', is_array( $statuses ) ? $statuses : array() ) ) );

		return $sanitized;
	}

	public function mask( string $secret ): string {
		if ( '' === $secret ) {
			return '';
		}

		return str_repeat( '*', max( 8, strlen( $secret ) - 4 ) ) . substr( $secret, -4 );
	}

	/**
	 * @param array<string, mixed> $context Log context.
	 * @return array<string, mixed>
	 */
	public function redact_context( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( preg_match( '/token|secret|authorization|api_key/i', (string) $key ) ) {
				$context[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = $this->redact_context( $value );
			}
		}

		return $context;
	}

	private function sanitize_secret( string $value, string $current ): string {
		$value = trim( $value );

		if ( '' === $value || str_starts_with( $value, '********' ) ) {
			return $current;
		}

		return sanitize_text_field( $value );
	}
}
