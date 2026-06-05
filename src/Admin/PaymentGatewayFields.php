<?php
/**
 * Adds Furat payment type selection to WooCommerce gateways.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\API\ApiClient;
use FurafozaIntegration\API\EndpointRegistry;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;
use FurafozaIntegration\WooCommerce\Gateways\BacsGateway;
use FurafozaIntegration\WooCommerce\Gateways\ChequeGateway;
use FurafozaIntegration\WooCommerce\Gateways\CodGateway;
use WC_Payment_Gateway;
use WC_Payment_Gateways;

// Adds Furat payment-type configuration fields to WooCommerce gateways.
class PaymentGatewayFields {
	// Plugin settings repository.
	private SettingsRepository $settings;
	// API client used to fetch payment types.
	private ApiClient $api;
	// Logger for gateway-field related warnings.
	private Logger $logger;

	/**
	 * @var array<string, string>
	 */
	private array $payment_type_options = array();

	private bool $payment_types_loaded = false;

	// Resolve dependencies required for gateway field rendering.
	public function __construct( Container $container ) {
		// Resolve settings from the container.
		$this->settings = $container->get( SettingsRepository::class );
		// Resolve API client from the container.
		$this->api      = $container->get( ApiClient::class );
		// Resolve logger from the container.
		$this->logger   = $container->get( Logger::class );
	}

	// Register filters and hooks for gateway field injection.
	public function register(): void {
		// React admin sections filter.
		add_filter( 'experimental_woocommerce_admin_payment_reactify_render_sections', array( $this, 'filter_react_sections' ) );
		// Classic BACS settings fields.
		add_filter( 'woocommerce_settings_api_form_fields_bacs', array( $this, 'add_payment_type_field' ) );
		// Classic Cheque settings fields.
		add_filter( 'woocommerce_settings_api_form_fields_cheque', array( $this, 'add_payment_type_field' ) );
		// Classic COD settings fields.
		add_filter( 'woocommerce_settings_api_form_fields_cod', array( $this, 'add_payment_type_field' ) );
		// Swap offline gateway classes.
		add_filter( 'woocommerce_payment_gateways', array( $this, 'replace_offline_gateways' ), 5 );
		// Register dynamic fields once gateways are initialized.
		add_action( 'wc_payment_gateways_initialized', array( $this, 'register_gateway_fields' ) );
	}

	/**
	 * Remove offline gateway sections from WooCommerce React settings when connected.
	 *
	 * @param array<int, string> $sections
	 * @return array<int, string>
	 */
	public function filter_react_sections( array $sections ): array {
		if ( 'yes' !== $this->settings->get( 'is_connected', 'no' ) ) {
			return $sections;
		}

		return array_values( array_diff( $sections, array( 'cod', 'bacs', 'cheque' ) ) );
	}

	/**
	 * Replace the default offline gateway classes with plugin wrappers.
	 *
	 * @param array<int, mixed> $gateways
	 * @return array<int, mixed>
	 */
	public function replace_offline_gateways( array $gateways ): array {
		foreach ( $gateways as $index => $gateway ) {
			if ( 'WC_Gateway_BACS' === $gateway ) {
				$gateways[ $index ] = BacsGateway::class;
				continue;
			}

			if ( 'WC_Gateway_Cheque' === $gateway ) {
				$gateways[ $index ] = ChequeGateway::class;
				continue;
			}

			if ( 'WC_Gateway_COD' === $gateway ) {
				$gateways[ $index ] = CodGateway::class;
			}
		}

		return $gateways;
	}

	/**
	 * Register payment type fields on each available payment gateway.
	 *
	 * @param WC_Payment_Gateways $gateways The gateway registry.
	 * @return void
	 */
	public function register_gateway_fields( WC_Payment_Gateways $gateways ): void {
		foreach ( $gateways->payment_gateways() as $gateway_id => $gateway ) {
			add_filter( 'woocommerce_settings_api_form_fields_' . $gateway_id, array( $this, 'add_payment_type_field' ) );
			add_filter( 'woocommerce_settings_api_sanitized_fields_' . $gateway_id, array( $this, 'strip_non_option_fields' ) );
			$this->maybe_patch_gateway_form_fields( $gateway );
		}
	}

	/**
	 * Add the Furat payment type select field to gateway settings.
	 *
	 * @param array<string, array<string, mixed>> $fields
	 * @return array<string, array<string, mixed>>
	 */
	public function add_payment_type_field( array $fields ): array {
		if ( 'yes' !== $this->settings->get( 'is_connected', 'no' ) ) {
			return $fields;
		}

		if ( isset( $fields['furafoza_payment_type_id'] ) ) {
			return $fields;
		}

		$options = $this->get_payment_type_options();
		if ( empty( $options ) ) {
			$options = array( '' => __( 'Use default (unable to load types)', 'furat-for-zatca-integration' ) );
		}

		$fields['furafoza_payment_type_id'] = array(
			'title'       => __( 'Furat payment type', 'furat-for-zatca-integration' ),
			'type'        => 'select',
			'description' => __( 'Used when syncing payments/invoices to Furat.', 'furat-for-zatca-integration' ),
			'desc_tip'    => true,
			'options'     => $options,
			'default'     => '',
		);
		return $fields;
	}

	/**
	 * Remove plugin-only fields from saved gateway settings.
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	public function strip_non_option_fields( array $settings ): array {
		unset( $settings['furafoza_payment_types_cache'] );
		return $settings;
	}

	// Patch a gateway form field list in-place when supported.
	private function maybe_patch_gateway_form_fields( WC_Payment_Gateway $gateway ): void {
		if ( ! method_exists( $gateway, 'init_form_fields' ) ) {
			return;
		}

		$gateway->init_form_fields();
		if ( ! is_array( $gateway->form_fields ) ) {
			return;
		}

		$gateway->form_fields = $this->add_payment_type_field( $gateway->form_fields );
	}

	/**
	 * Load and cache the available remote payment types.
	 *
	 * @return array<string, string>
	 */
	private function get_payment_type_options(): array {
		if ( $this->payment_types_loaded ) {
			return $this->payment_type_options;
		}

		$this->payment_types_loaded = true;

		$options = get_transient( 'furafoza_payment_types' );
		if ( is_array( $options ) && $options ) {
			$this->payment_type_options = $options;
			return $options;
		}

		$response = $this->api->get( EndpointRegistry::PAYMENT_TYPES, ['per_page' => 100] );
		if ( ! $response->is_success() ) {
			$this->logger->warning( 'Furat payment types fetch failed.', array( 'message' => $response->message() ) );
			$this->payment_type_options = array();
			return $this->payment_type_options;
		}

		$data = $response->data();
		$list = array();
		if ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$list = $data['data'];
		} elseif ( is_array( $data ) ) {
			$list = $data;
		}

		$options = array( '' => __( 'Use default', 'furat-for-zatca-integration' ) );
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$id = $item['id'];
			if ( null === $id ) {
				continue;
			}

			$label = $item['title'];
			$id = (string) absint( $id );
			if ( '' === $id ) {
				continue;
			}

				/* translators: %s: Payment type ID */
				$label = '' !== (string) $label ? (string) $label : sprintf( __( 'Payment type #%s', 'furat-for-zatca-integration' ), $id );
			$options[ $id ] = $label;
		}

		if ( count( $options ) > 1 ) {
			set_transient( 'furafoza_payment_types', $options, HOUR_IN_SECONDS );
		}

		$this->payment_type_options = $options;
		return $options;
	}
}
