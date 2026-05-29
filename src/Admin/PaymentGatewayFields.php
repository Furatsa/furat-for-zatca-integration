<?php
/**
 * Adds Furat payment type selection to WooCommerce gateways.
 *
 * @package FuratWooCommerce\Admin
 */

namespace FuratWooCommerce\Admin;

defined( "ABSPATH" ) || exit;

use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\EndpointRegistry;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\SettingsRepository;
use FuratWooCommerce\Support\Container;
use FuratWooCommerce\WooCommerce\Gateways\BacsGateway;
use FuratWooCommerce\WooCommerce\Gateways\ChequeGateway;
use FuratWooCommerce\WooCommerce\Gateways\CodGateway;
use WC_Payment_Gateway;
use WC_Payment_Gateways;

class PaymentGatewayFields {
	private SettingsRepository $settings;
	private ApiClient $api;
	private Logger $logger;

	/**
	 * @var array<string, string>
	 */
	private array $payment_type_options = array();

	private bool $payment_types_loaded = false;

	public function __construct( Container $container ) {
		$this->settings = $container->get( SettingsRepository::class );
		$this->api      = $container->get( ApiClient::class );
		$this->logger   = $container->get( Logger::class );
	}

	public function register(): void {
		add_filter( 'experimental_woocommerce_admin_payment_reactify_render_sections', array( $this, 'filter_react_sections' ) );
		add_filter( 'woocommerce_settings_api_form_fields_bacs', array( $this, 'add_payment_type_field' ) );
		add_filter( 'woocommerce_settings_api_form_fields_cheque', array( $this, 'add_payment_type_field' ) );
		add_filter( 'woocommerce_settings_api_form_fields_cod', array( $this, 'add_payment_type_field' ) );
		add_filter( 'woocommerce_payment_gateways', array( $this, 'replace_offline_gateways' ), 5 );
		add_action( 'wc_payment_gateways_initialized', array( $this, 'register_gateway_fields' ) );
	}

	/**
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

	public function register_gateway_fields( WC_Payment_Gateways $gateways ): void {
		foreach ( $gateways->payment_gateways() as $gateway_id => $gateway ) {
			add_filter( 'woocommerce_settings_api_form_fields_' . $gateway_id, array( $this, 'add_payment_type_field' ) );
			add_filter( 'woocommerce_settings_api_sanitized_fields_' . $gateway_id, array( $this, 'strip_non_option_fields' ) );
			$this->maybe_patch_gateway_form_fields( $gateway );
		}
	}

	/**
	 * @param array<string, array<string, mixed>> $fields
	 * @return array<string, array<string, mixed>>
	 */
	public function add_payment_type_field( array $fields ): array {
		if ( 'yes' !== $this->settings->get( 'is_connected', 'no' ) ) {
			return $fields;
		}

		if ( isset( $fields['furat_payment_type_id'] ) ) {
			return $fields;
		}

		$options = $this->get_payment_type_options();
		if ( empty( $options ) ) {
			$options = array( '' => __( 'Use default (unable to load types)', 'furat-for-woocommerce' ) );
		}

		$fields['furat_payment_type_id'] = array(
			'title'       => __( 'Furat payment type', 'furat-for-woocommerce' ),
			'type'        => 'select',
			'description' => __( 'Used when syncing payments/invoices to Furat.', 'furat-for-woocommerce' ),
			'desc_tip'    => true,
			'options'     => $options,
			'default'     => '',
		);
		return $fields;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	public function strip_non_option_fields( array $settings ): array {
		unset( $settings['furat_payment_types_cache'] );
		return $settings;
	}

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
	 * @return array<string, string>
	 */
	private function get_payment_type_options(): array {
		if ( $this->payment_types_loaded ) {
			return $this->payment_type_options;
		}

		$this->payment_types_loaded = true;

		$options = get_transient( 'furat_wc_payment_types' );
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

		$options = array( '' => __( 'Use default', 'furat-for-woocommerce' ) );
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
				$label = '' !== (string) $label ? (string) $label : sprintf( __( 'Payment type #%s', 'furat-for-woocommerce' ), $id );
			$options[ $id ] = $label;
		}

		if ( count( $options ) > 1 ) {
			set_transient( 'furat_wc_payment_types', $options, HOUR_IN_SECONDS );
		}

		$this->payment_type_options = $options;
		return $options;
	}
}
