<?php
/**
 * WooCommerce settings tab. Renders and saves the plugin settings tab inside WooCommerce settings.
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

class SettingsPage {
	// Stored plugin settings.
	private SettingsRepository $settings;
	// API client used for fetching remote reference data.
	private ApiClient $api;
	// Logger for settings-related warnings.
	private Logger $logger;

	// Resolve page dependencies from the container.
	public function __construct( Container $container ) {
		// Resolve settings from the container.
		$this->settings = $container->get( SettingsRepository::class );
		// Resolve API client from the container.
		$this->api      = $container->get( ApiClient::class );
		// Resolve logger from the container.
		$this->logger   = $container->get( Logger::class );
	}

	// Register the WooCommerce settings tab and related output hooks.
	public function register(): void {
		// Add the Furat settings tab.
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_tab' ), 50 );
		// Render the settings page content.
		add_action( 'woocommerce_settings_tabs_furat', array( $this, 'render' ) );
		// Save the settings when WooCommerce updates the tab.
		add_action( 'woocommerce_update_options_furat', array( $this, 'save' ) );
		// Enqueue the tax-code helper script for the admin settings screen.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_tax_code_script' ) );
	}

	/**
	 * Add the Furat tab to WooCommerce settings.
	 *
	 * @param array<string, string> $tabs Tabs.
	 * @return array<string, string>
	 */
	public function add_tab( array $tabs ): array {
		$tabs['furat'] = __( 'Furat', 'furat-for-zatca-integration' );
		return $tabs;
	}

	/**
	 * Render the Furat settings page.
	 *
	 * @return void
	 */
	public function render(): void {
		$values = $this->settings->all();
		$fields = $this->fields( $values );
		$is_connected = 'yes' === ( $values['is_connected'] ?? 'no' );
		if ( ! $is_connected ) {
			$allowed = array( 'enabled', 'api_base_url', 'api_token' );
			$fields  = array_intersect_key( $fields, array_flip( $allowed ) );
		}
		?>
		<h2><?php esc_html_e( 'Furat Integration', 'furat-for-zatca-integration' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $fields as $key => $field ) : ?>
				<tr>
					<th scope="row"><label for="furat_wc_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
					<td><?php $this->render_field( $key, $field, $values[ $key ] ?? '' ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furat_wc_test_connection' ), 'furat_wc_test_connection' ) ); ?>">
				<?php esc_html_e( 'Test Connection', 'furat-for-zatca-integration' ); ?>
			</a>
			<?php if ( $is_connected ) : ?>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=furat-wc-tools' ) ); ?>">
				<?php esc_html_e( 'Furat Tools', 'furat-for-zatca-integration' ); ?>
			</a>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Save the Furat settings from the WooCommerce settings form.
	 *
	 * @return void
	 */
	public function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'woocommerce-settings' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$input = isset( $_POST['furat_wc_settings'] ) && is_array( $_POST['furat_wc_settings'] ) ? wp_unslash( $_POST['furat_wc_settings'] ) : array();
		update_option( SettingsRepository::OPTION, $this->settings->sanitize( $input ) );
	}

	/**
	 * Build the field definitions used by the settings page.
	 *
	 * @param array<string, mixed> $values Current values.
	 * @return array<string, array<string, mixed>>
	 */
	private function fields( array $values ): array {
		return array(
			'enabled'                 => array( 'label' => __( 'Enable integration', 'furat-for-zatca-integration' ), 'type' => 'checkbox' ),
			'api_base_url'            => array( 'label' => __( 'API Base URL', 'furat-for-zatca-integration' ), 'type' => 'url' ),
			'api_token'               => array( 'label' => __( 'API Key / Token', 'furat-for-zatca-integration' ), 'type' => 'password' ),
			'sync_mode'               => array( 'label' => __( 'Sync mode', 'furat-for-zatca-integration' ), 'type' => 'select', 'options' => array( 'manual' => 'Manual', 'automatic' => 'Automatic' ) ),
			'debug_mode'    		  => array( 'label' => __( 'Enable debug mode', 'furat-for-zatca-integration' ), 'type' => 'checkbox' ),
			'enable_customer_sync'    => array( 'label' => __( 'Enable customer sync', 'furat-for-zatca-integration' ), 'type' => 'checkbox' ),
			'enable_item_sync'        => array( 'label' => __( 'Enable item sync', 'furat-for-zatca-integration' ), 'type' => 'checkbox' ),
			'enable_invoice_sync'     => array( 'label' => __( 'Enable invoice sync', 'furat-for-zatca-integration' ), 'type' => 'checkbox' ),
			'enable_payment_sync'     => array( 'label' => __( 'Enable payment/refund sync', 'furat-for-zatca-integration' ), 'type' => 'checkbox' ),
			'webhook_secret'          => array( 'label' => __( 'Webhook secret', 'furat-for-zatca-integration' ), 'type' => 'password' ),
			'default_tax_rate'        => array( 'label' => __( 'Default tax rate', 'furat-for-zatca-integration' ), 'type' => 'number' ),
			'default_tax_type'        => array(
				'label'   => __( 'Default tax type', 'furat-for-zatca-integration' ),
				'type'    => 'select',
				'options' => $this->tax_type_options(),
			),
			'default_tax_code'        => array(
				'label'      => __( 'Default tax code', 'furat-for-zatca-integration' ),
				'type'       => 'select',
				'options'    => $this->tax_code_seed_options( (string) ( $values['default_tax_code'] ?? '' ) ),
				'attributes' => array( 'data-selected' => (string) ( $values['default_tax_code'] ?? '' ) ),
			),
			'default_tax_description' => array( 'label' => __( 'Default tax description', 'furat-for-zatca-integration' ), 'type' => 'text' ),
			'default_payment_type_id' => array(
				'label'   => __( 'Default payment type', 'furat-for-zatca-integration' ),
				'type'    => 'select',
				'options' => $this->payment_type_options(),
			),
			'default_currency_id'     => array(
				'label'   => __( 'Default currency', 'furat-for-zatca-integration' ),
				'type'    => 'select',
				'options' => $this->currency_options(),
			),
			'default_delivery_days'   => array( 'label' => __( 'Default delivery days', 'furat-for-zatca-integration' ), 'type' => 'number' ),
			'default_due_days'        => array( 'label' => __( 'Default payment due days', 'furat-for-zatca-integration' ), 'type' => 'number' ),
			'invoice_webhook_url'     => array( 'label' => __( 'Invoice webhook URL', 'furat-for-zatca-integration' ), 'type' => 'url' ),
			'order_statuses'          => array( 'label' => __( 'Order statuses mapping', 'furat-for-zatca-integration' ), 'type' => 'text' ),
			'max_retry_attempts'      => array( 'label' => __( 'Max retry attempts', 'furat-for-zatca-integration' ), 'type' => 'number' ),
		);
	}

	/**
	 * Render a single settings field based on its type.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return void
	 */
	private function render_field( string $key, array $field, mixed $value ): void {
		$name = 'furat_wc_settings[' . esc_attr( $key ) . ']';
		$id   = 'furat_wc_' . esc_attr( $key );
		$type = (string) $field['type'];

		if ( 'checkbox' === $type ) {
			printf( '<input type="checkbox" id="%s" name="%s" value="1" %s />', esc_attr( $id ), esc_attr( $name ), checked( 'yes', $value, false ) );
			return;
		}

		if ( 'select' === $type ) {
			$attributes = '';
			if ( isset( $field['attributes'] ) && is_array( $field['attributes'] ) ) {
				foreach ( $field['attributes'] as $attr => $attr_value ) {
					$attributes .= sprintf( ' %s="%s"', esc_attr( (string) $attr ), esc_attr( (string) $attr_value ) );
				}
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			printf( '<select id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $name ), $attributes );
			foreach ( (array) $field['options'] as $option => $label ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( $option ), selected( $option, $value, false ), esc_html( $label ) );
			}
			echo '</select>';
			return;
		}

		if ( 'password' === $type ) {
			$value = $this->settings->mask( (string) $value );
		}
		if ( 'order_statuses' === $key || is_array( $value ) ) {
			$value = implode( ',', (array) $value );
		}

		printf( '<input class="regular-text" type="%s" id="%s" name="%s" value="%s" />', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
	}

	/**
	 * Enqueue the admin script that keeps tax code options in sync.
	 *
	 * @return void
	 */
	public function enqueue_tax_code_script(): void {
		if ( ! $this->is_furat_settings_screen() ) {
			return;
		}

		$script = <<<'JS'
			window.furatWcTaxSettingsNonce = '__FURAT_TAX_CONSTANTS_NONCE__';
			(function($) {
				var taxConstants = null;
				var taxConstantsLoaded = false;
				var taxConstantsRequest = null;
				var taxTypeLabels = {
							S: __S_LABEL__,
							E: __E_LABEL__,
							Z: __Z_LABEL__,
							O: __O_LABEL__
				};

				function furat_escapeHtml(value) {
					return String(value)
						.replace(/&/g, '&amp;')
						.replace(/</g, '&lt;')
						.replace(/>/g, '&gt;')
						.replace(/"/g, '&quot;')
						.replace(/'/g, '&#039;');
				}

				function furat_fetchTaxConstants() {
					if (taxConstantsLoaded) {
						return $.Deferred().resolve(taxConstants || {}).promise();
					}
					if (taxConstantsRequest) {
						return taxConstantsRequest;
					}

					var ajaxUrl = window.ajaxurl || '';
					if (!ajaxUrl) {
						taxConstantsLoaded = true;
						taxConstants = {};
						return $.Deferred().resolve(taxConstants).promise();
					}

					taxConstantsRequest = $.ajax({
						url: ajaxUrl,
						method: 'POST',
						dataType: 'json',
						data: {
							action: 'furat_wc_tax_constants',
							nonce: window.furatWcTaxSettingsNonce || ''
						}
					}).then(function(response) {
						if (response && response.success && response.data) {
							taxConstants = response.data;
						} else {
							taxConstants = {};
						}
						taxConstantsLoaded = true;
						return taxConstants;
					}).fail(function() {
						taxConstantsLoaded = true;
						taxConstants = {};
						return taxConstants;
					});

					return taxConstantsRequest;
				}

				function furat_normalizeTaxTypes(types) {
					if ($.isArray(types)) {
						return types;
					}
					if (types && typeof types === 'object') {
						return Object.keys(types);
					}
					return [];
				}

				function furat_buildTaxTypeOptions(selected, availableTypes) {
							var options = '<option value="">' + furat_escapeHtml(__SELECT_TAX_TYPE__) + '</option>';
					var types = furat_normalizeTaxTypes(availableTypes);
					if (!types.length) {
						types = Object.keys(taxTypeLabels);
					}
					var hasSelected = false;
					$.each(types, function(index, value) {
						if (!value) {
							return undefined;
						}
						var label = taxTypeLabels[value] || value;
						var isSelected = String(value) === String(selected);
						if (isSelected) {
							hasSelected = true;
						}
						options += '<option value="' + furat_escapeHtml(value) + '"' + (isSelected ? ' selected="selected"' : '') + '>' + furat_escapeHtml(label) + '</option>';
					});
					if (selected && !hasSelected) {
						options = '<option value="' + furat_escapeHtml(selected) + '" selected="selected">' + furat_escapeHtml(selected) + '</option>' + options;
					}
					return options;
				}

				function furat_normalizeReasonMap(reasons) {
					if ($.isArray(reasons)) {
						var map = {};
						$.each(reasons, function(index, code) {
							if (code) {
								map[code] = code;
							}
						});
						return map;
					}
					if (reasons && typeof reasons === 'object') {
						return reasons;
					}
					return {};
				}

				function furat_getReasonMap(taxType) {
					var constants = taxConstants || {};
					var byName = constants.TAXES_NAME_REASONS || {};
					var reasons = furat_normalizeReasonMap(byName[taxType] || {});
					if ($.isEmptyObject(reasons)) {
						var byCode = constants.TAXES || {};
						reasons = furat_normalizeReasonMap(byCode[taxType] || {});
					}
					return reasons;
				}

				function furat_buildTaxCodeOptions(taxType, selected) {
							var options = '<option value="">' + furat_escapeHtml(__SELECT_TAX_CODE__) + '</option>';
					if (!taxType) {
						if (selected) {
							options = '<option value="' + furat_escapeHtml(selected) + '" selected="selected">' + furat_escapeHtml(selected) + '</option>' + options;
						}
						return options;
					}

					var reasons = furat_getReasonMap(taxType);
					var hasSelected = false;
					$.each(reasons, function(code, label) {
						var isSelected = String(code) === String(selected);
						if (isSelected) {
							hasSelected = true;
						}
						options += '<option value="' + furat_escapeHtml(code) + '"' + (isSelected ? ' selected="selected"' : '') + '>' + furat_escapeHtml(label) + '</option>';
					});
					if (selected && !hasSelected) {
						options = '<option value="' + furat_escapeHtml(selected) + '" selected="selected">' + furat_escapeHtml(selected) + '</option>' + options;
					}
					return options;
				}

				function furat_refreshTaxTypeOptions() {
					var $taxType = $('#furat_wc_default_tax_type');
					if (!$taxType.length) {
						return;
					}
					var selected = $taxType.val() || '';
					furat_fetchTaxConstants().always(function() {
						var constants = taxConstants || {};
						var availableTypes = constants.TaxTypes || constants.taxTypes || constants.tax_types || [];
						$taxType.html(furat_buildTaxTypeOptions(selected, availableTypes));
						$taxType.val(selected);
					});
				}

				function furat_refreshTaxCodeOptions() {
					var $taxType = $('#furat_wc_default_tax_type');
					var $taxCode = $('#furat_wc_default_tax_code');
					if (!$taxType.length || !$taxCode.length) {
						return;
					}
					var selected = $taxCode.attr('data-selected');
					if (selected === undefined || selected === null) {
						selected = $taxCode.val() || '';
					}
					var taxType = $taxType.val() || '';
					furat_fetchTaxConstants().always(function() {
						$taxCode.html(furat_buildTaxCodeOptions(taxType, selected));
						$taxCode.val(selected);
						$taxCode.removeAttr('data-selected');
						$taxCode.trigger('change');
					});
				}

				$(function() {
					furat_refreshTaxTypeOptions();
					furat_refreshTaxCodeOptions();
					$(document).on('change', '#furat_wc_default_tax_type', function() {
						var $taxCode = $('#furat_wc_default_tax_code');
						$taxCode.attr('data-selected', '');
						$taxCode.val('');
						furat_refreshTaxCodeOptions();
					});
				});
			})(jQuery);
JS;

				$script = str_replace( "__FURAT_TAX_CONSTANTS_NONCE__", wp_json_encode( wp_create_nonce( 'furat_wc_tax_constants' ) ), $script );
				$script = str_replace( "__S_LABEL__", wp_json_encode( __( 'Taxable supplies', 'furat-for-zatca-integration' ) ), $script );
				$script = str_replace( "__E_LABEL__", wp_json_encode( __( 'Exempt supplies', 'furat-for-zatca-integration' ) ), $script );
				$script = str_replace( "__Z_LABEL__", wp_json_encode( __( 'Zero-rated supplies', 'furat-for-zatca-integration' ) ), $script );
				$script = str_replace( "__O_LABEL__", wp_json_encode( __( 'Non-taxable supplies', 'furat-for-zatca-integration' ) ), $script );
				$script = str_replace( "__SELECT_TAX_TYPE__", wp_json_encode( __( 'Select tax type', 'furat-for-zatca-integration' ) ), $script );
				$script = str_replace( "__SELECT_TAX_CODE__", wp_json_encode( __( 'Select tax code', 'furat-for-zatca-integration' ) ), $script );

			wp_enqueue_script( 'jquery' );
			wp_add_inline_script( 'jquery', $script );
	}

	// Build the available tax type select options.
	private function tax_type_options(): array {
		return array(
			''  => __( 'Select tax type', 'furat-for-zatca-integration' ),
		'S' => __( 'Taxable supplies', 'furat-for-zatca-integration' ),
		'E' => __( 'Exempt supplies', 'furat-for-zatca-integration' ),
		'Z' => __( 'Zero-rated supplies', 'furat-for-zatca-integration' ),
		'O' => __( 'Non-taxable supplies', 'furat-for-zatca-integration' ),
		);
	}

	// Seed the tax code select options with the current value when present.
	private function tax_code_seed_options( string $current ): array {
		$options = array( '' => __( 'Select tax code', 'furat-for-zatca-integration' ) );
		if ( '' !== $current ) {
			$options[ $current ] = $current;
		}
		return $options;
	}

	/**
	 * Load payment type options for the settings screen.
	 *
	 * @return array<string, string>
	 */
	private function payment_type_options(): array {
		$options = get_transient( 'furat_wc_payment_types' );
		if ( is_array( $options ) && $options ) {
			return $options;
		}

		$response = $this->api->get( EndpointRegistry::PAYMENT_TYPES, array( 'per_page' => 100 ) );
		if ( ! $response->is_success() ) {
			$this->logger->warning( 'Furat payment types fetch failed (settings).', array( 'message' => $response->message() ) );
			return array( '' => __( 'Select payment type (unable to load)', 'furat-for-zatca-integration' ) );
		}

		$data = $response->data();
		$list = array();
		if ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$list = $data['data'];
		} elseif ( is_array( $data ) ) {
			$list = $data;
		}

		$options = array( '' => __( 'Select payment type', 'furat-for-zatca-integration' ) );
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
			set_transient( 'furat_wc_payment_types', $options, HOUR_IN_SECONDS );
		}

		return $options;
	}

	/**
	 * Load currency options for the settings screen.
	 *
	 * @return array<string, string>
	 */
	private function currency_options(): array {
		$options = get_transient( 'furat_wc_currencies' );
		if ( is_array( $options ) && $options ) {
			return $options;
		}

		$response = $this->api->get( EndpointRegistry::CURRENCIES, array( 'per_page' => 100 ) );
		if ( ! $response->is_success() ) {
			$this->logger->warning( 'Furat currencies fetch failed (settings).', array( 'message' => $response->message() ) );
			return array( '' => __( 'Select currency (unable to load)', 'furat-for-zatca-integration' ) );
		}

		$data = $response->data();
		$list = array();
		if ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$list = $data['data'];
		} elseif ( is_array( $data ) ) {
			$list = $data;
		}

		$options = array( '' => __( 'Select currency', 'furat-for-zatca-integration' ) );
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$id = $item['id'];
			if ( null === $id ) {
				continue;
			}

			$label = $item['currency'];
			$id = (string) absint( $id );
			if ( '' === $id ) {
				continue;
			}

			/* translators: %s: Currency ID */
				$label = '' !== (string) $label ? (string) $label : sprintf( __( 'Currency #%s', 'furat-for-zatca-integration' ), $id );
			$options[ $id ] = $label;
		}

		if ( count( $options ) > 1 ) {
			set_transient( 'furat_wc_currencies', $options, HOUR_IN_SECONDS );
		}

		return $options;
	}

	// Check whether the current admin page is the Furat settings screen.
	private function is_furat_settings_screen(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() || ! isset( $_GET['page'], $_GET['tab'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'wc-settings' === sanitize_key( $_GET['page'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			&& 'furat' === sanitize_key( $_GET['tab'] );
	}
}
