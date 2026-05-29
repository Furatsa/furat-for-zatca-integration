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
		add_filter( 'woocommerce_generate_furat_clear_cache_html', array( $this, 'render_clear_cache_field' ), 10, 4 );
		add_filter( 'experimental_woocommerce_admin_payment_reactify_render_sections', array( $this, 'filter_react_sections' ) );
		add_filter( 'woocommerce_settings_api_form_fields_bacs', array( $this, 'add_payment_type_field' ) );
		add_filter( 'woocommerce_settings_api_form_fields_cheque', array( $this, 'add_payment_type_field' ) );
		add_filter( 'woocommerce_settings_api_form_fields_cod', array( $this, 'add_payment_type_field' ) );
		add_filter( 'woocommerce_payment_gateways', array( $this, 'replace_offline_gateways' ), 5 );
		add_action( 'wc_payment_gateways_initialized', array( $this, 'register_gateway_fields' ) );
		add_action( 'admin_post_furat_wc_clear_payment_types', array( $this, 'clear_payment_types_cache' ) );
		add_action( 'admin_notices', array( $this, 'maybe_notice_cache_cleared' ) );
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

		$fields['furat_payment_types_cache'] = array(
			'title'       => __( 'Payment types cache', 'furat-for-woocommerce' ),
			'type'        => 'furat_clear_cache',
			'description' => __( 'Clear cached payment types and reload from Furat.', 'furat-for-woocommerce' ),
			'desc_tip'    => false,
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

	/**
	 * @param string $field_html
	 * @param string $key
	 * @param array<string, mixed> $data
	 * @param object $settings_api
	 */
	public function render_clear_cache_field( string $field_html, string $key, array $data, object $settings_api ): string {
		$defaults = array(
			'title'       => '',
			'description' => '',
		);
		$data = wp_parse_args( $data, $defaults );

		$return_url = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$action_url = add_query_arg(
			'furat_return',
			rawurlencode( $return_url ),
			admin_url( 'admin-post.php?action=furat_wc_clear_payment_types' )
		);
		$action_url = wp_nonce_url( $action_url, 'furat_wc_clear_payment_types' );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label><?php echo wp_kses_post( (string) $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<a class="button" href="<?php echo esc_url( $action_url ); ?>"><?php esc_html_e( 'Clear cache', 'furat-for-woocommerce' ); ?></a>
				<?php if ( ! empty( $data['description'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( (string) $data['description'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	public function clear_payment_types_cache(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'furat-for-woocommerce' ) );
		}

		check_admin_referer( 'furat_wc_clear_payment_types' );
		delete_transient( 'furat_wc_payment_types' );

		$return_url = isset( $_GET['furat_return'] ) ? rawurldecode( sanitize_text_field( wp_unslash( $_GET['furat_return'] ) ) ) : '';
		$return_url = $return_url ?: ( wp_get_referer() ?: admin_url( 'admin.php?page=wc-settings&tab=checkout' ) );
		$return_url = add_query_arg( 'furat_wc_cache_cleared', '1', $return_url );
		wp_safe_redirect( $return_url );
		exit;
	}

	public function maybe_notice_cache_cleared(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['furat_wc_cache_cleared'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'Furat payment types cache cleared.', 'furat-for-woocommerce' )
		);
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
