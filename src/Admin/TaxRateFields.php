<?php
/**
 * Extra Furat fields for WooCommerce tax rates. Adds custom Furat tax-rate fields and persists them with WooCommerce tax rates.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( "ABSPATH" ) || exit;

class TaxRateFields {
	/**
	 * Raw AJAX changes captured before WooCommerce saves them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $pending_changes = array();

	// Register hooks used to extend the WooCommerce tax rate editor.
	public function register(): void {
		add_action( 'admin_footer', array( $this, 'print_tax_rate_template_patch' ), 1 );
		$tax_rates_save_ajax_hook = 'wp_ajax_' . 'woocommerce_tax_rates_save_changes';
		add_action( $tax_rates_save_ajax_hook, array( $this, 'capture_ajax_changes' ), 0 );
		add_action( 'woocommerce_tax_rate_added', array( $this, 'save_added_rate_meta' ), 10, 2 );
		add_action( 'woocommerce_tax_rate_updated', array( $this, 'save_updated_rate_meta' ), 10, 2 );
		add_action( 'woocommerce_tax_rate_deleted', array( $this, 'delete_rate_meta' ) );
	}

	/**
	 * Print the JavaScript patch used to inject Furat tax-rate fields.
	 *
	 * @return void
	 */
	public function print_tax_rate_template_patch(): void {
		if ( ! $this->is_standard_tax_rates_screen() ) {
			return;
		}

		$meta = $this->get_all_meta();
		$script = <<<'JS'
			window.furafozaTaxRateMeta = __FURAFOZA_TAX_RATE_META__;
			window.furafozaTaxConstantsNonce = __FURAFOZA_TAX_CONSTANTS_NONCE__;
			(function($, wp) {
				var taxConstants = null;
				var taxConstantsLoaded = false;
				var taxConstantsRequest = null;
				var taxTypeLabels = {
					S: __S_LABEL__,
					E: __E_LABEL__,
					Z: __Z_LABEL__,
					O: __O_LABEL__
				};
				var ratesObserver = null;
				var ratesObserverTarget = null;
				var ratesObserverConfig = { childList: true, subtree: true };
				var refreshTimer = null;
				var isRefreshing = false;

				function furafoza_escapeHtml(value) {
					return String(value)
						.replace(/&/g, '&amp;')
						.replace(/</g, '&lt;')
						.replace(/>/g, '&gt;')
						.replace(/"/g, '&quot;')
						.replace(/'/g, '&#039;');
				}

				function furafoza_fetchTaxConstants() {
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
							action: 'furafoza_tax_constants',
							nonce: window.furafozaTaxConstantsNonce || ''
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

				function furafoza_buildTaxTypeOptions(selected) {
					var options = '<option value="">' + furafoza_escapeHtml('__SELECT_TAX_TYPE__') + '</option>';
					$.each(taxTypeLabels, function(value, label) {
						var isSelected = String(value) === String(selected);
						options += '<option value="' + furafoza_escapeHtml(value) + '"' + (isSelected ? ' selected="selected"' : '') + '>' + furafoza_escapeHtml(label) + '</option>';
					});
					if (selected && !taxTypeLabels[selected]) {
						options = '<option value="' + furafoza_escapeHtml(selected) + '" selected="selected">' + furafoza_escapeHtml(selected) + '</option>' + options;
					}
					return options;
				}

				function furafoza_normalizeReasonMap(reasons) {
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

				function furafoza_getReasonMap(taxType) {
					var constants = taxConstants || {};
					var byName = constants.TAXES_NAME_REASONS || {};
					var reasons = furafoza_normalizeReasonMap(byName[taxType] || {});
					if ($.isEmptyObject(reasons)) {
						var byCode = constants.TAXES || {};
						reasons = furafoza_normalizeReasonMap(byCode[taxType] || {});
					}
					return reasons;
				}

				function furafoza_buildExemptionOptions(taxType, selected) {
					var options = '<option value="">' + furafoza_escapeHtml('__SELECT_EXEMPTION_REASON__') + '</option>';
					if (!taxType) {
						if (selected) {
							options = '<option value="' + furafoza_escapeHtml(selected) + '" selected="selected">' + furafoza_escapeHtml(selected) + '</option>' + options;
						}
						return options;
					}

					var reasons = furafoza_getReasonMap(taxType);
					var hasSelected = false;
					$.each(reasons, function(code, label) {
						var isSelected = String(code) === String(selected);
						if (isSelected) {
							hasSelected = true;
						}
						options += '<option value="' + furafoza_escapeHtml(code) + '"' + (isSelected ? ' selected="selected"' : '') + '>' + furafoza_escapeHtml(label) + '</option>';
					});
					if (selected && !hasSelected) {
						options = '<option value="' + furafoza_escapeHtml(selected) + '" selected="selected">' + furafoza_escapeHtml(selected) + '</option>' + options;
					}
					return options;
				}

				function furafoza_refreshFuratTaxFields() {
					if (isRefreshing) {
						return;
					}
					isRefreshing = true;
					if (ratesObserver) {
						ratesObserver.disconnect();
					}

					$('.wc_tax_rates tbody tr').each(function() {
						var $row = $(this);
						var $taxSelect = $row.find('select[data-attribute="furafoza_tax_type"]');
						var $reasonSelect = $row.find('select[data-attribute="furafoza_exemption_reason"]');

						if ($taxSelect.length) {
							var selectedTax = $taxSelect.attr('data-selected') || $taxSelect.val() || '';
							$taxSelect.html(furafoza_buildTaxTypeOptions(selectedTax));
							$taxSelect.val(selectedTax);
							$taxSelect.removeAttr('data-selected');
						}

						if ($reasonSelect.length) {
							var selectedReason = $reasonSelect.attr('data-selected') || $reasonSelect.val() || '';
							$reasonSelect.attr('data-selected', selectedReason);
						}
					});

					furafoza_fetchTaxConstants().always(function() {
						$('.wc_tax_rates tbody tr').each(function() {
							var $row = $(this);
							var $taxSelect = $row.find('select[data-attribute="furafoza_tax_type"]');
							var $reasonSelect = $row.find('select[data-attribute="furafoza_exemption_reason"]');
							if (!$reasonSelect.length) {
								return;
							}
							var selectedReason = $reasonSelect.attr('data-selected') || $reasonSelect.val() || '';
							var taxType = $taxSelect.val() || '';
							$reasonSelect.html(furafoza_buildExemptionOptions(taxType, selectedReason));
							$reasonSelect.val(selectedReason);
							$reasonSelect.removeAttr('data-selected');
						});
						isRefreshing = false;
						furafoza_observeRatesTable();
					});
				}

				function furafoza_observeRatesTable() {
					if (!window.MutationObserver) {
						return;
					}
					if (!ratesObserver) {
						ratesObserver = new MutationObserver(function(mutations) {
							if (isRefreshing || refreshTimer) {
								return;
							}
							var shouldRefresh = false;
							$.each(mutations, function(index, mutation) {
								if (mutation.addedNodes && mutation.addedNodes.length) {
									shouldRefresh = true;
									return false;
								}
								return undefined;
							});
							if (!shouldRefresh) {
								return;
							}
							refreshTimer = window.setTimeout(function() {
								refreshTimer = null;
								furafoza_refreshFuratTaxFields();
							}, 50);
						});
					}
					if (!ratesObserverTarget) {
						ratesObserverTarget = document.getElementById('rates');
					}
					if (!ratesObserverTarget) {
						return;
					}
					ratesObserver.disconnect();
					ratesObserver.observe(ratesObserverTarget, ratesObserverConfig);
				}

				function furafoza_patchRates(rates) {
					var meta = window.furafozaTaxRateMeta || {};
					$.each(rates || [], function(index, rate) {
						var rowMeta = meta[rate.tax_rate_id] || {};
						rate.furafoza_tax_type = rate.furafoza_tax_type || rowMeta.tax_type || '';
						rate.furafoza_exemption_reason = rate.furafoza_exemption_reason || rowMeta.exemption_reason || '';
					});
					return rates;
				}

				if (window.htmlSettingsTaxLocalizeScript) {
					window.htmlSettingsTaxLocalizeScript.rates = furafoza_patchRates(window.htmlSettingsTaxLocalizeScript.rates);
					window.htmlSettingsTaxLocalizeScript.default_rate.furafoza_tax_type = '';
					window.htmlSettingsTaxLocalizeScript.default_rate.furafoza_exemption_reason = '';
				}

				var template = document.getElementById('tmpl-wc-tax-table-row');
				if (template && template.innerHTML.indexOf('furafoza_tax_type') === -1) {
					template.innerHTML = template.innerHTML.replace(
						'<td class="apply_to_shipping">',
						'<td class="furafoza-tax-type"><select class="furafoza-tax-type-field" name="furafoza_tax_type[{{ data.tax_rate_id }}]" data-attribute="furafoza_tax_type" data-selected="{{ data.furafoza_tax_type }}"></select></td>' +
						'<td class="furafoza-exemption-reason"><select class="furafoza-exemption-reason-field" name="furafoza_exemption_reason[{{ data.tax_rate_id }}]" data-attribute="furafoza_exemption_reason" data-selected="{{ data.furafoza_exemption_reason }}"></select></td>' +
						'<td class="apply_to_shipping">'
					);
				}

				$('.wc_tax_rates thead tr th.apply_to_shipping, .wc_tax_rates thead tr th').last().before('<th width="10%">tax_type</th><th width="14%">exemption_reason</th>');
				$('.wc_tax_rates tfoot th, #rates th[colspan]').attr('colspan', 11);

				$(function() {
					setTimeout(furafoza_refreshFuratTaxFields, 0);
					furafoza_observeRatesTable();
					$(document).on('change', 'select[data-attribute="furafoza_tax_type"]', function() {
						var $taxSelect = $(this);
						var $row = $taxSelect.closest('tr');
						var $reasonSelect = $row.find('select[data-attribute="furafoza_exemption_reason"]');
						var selectedReason = '';
						var taxType = $taxSelect.val() || '';
						furafoza_fetchTaxConstants().always(function() {
							$reasonSelect.html(furafoza_buildExemptionOptions(taxType, selectedReason));
							$reasonSelect.val(selectedReason);
						});
					});
					$(document).on('click', '#rates .add', function() {
						setTimeout(furafoza_refreshFuratTaxFields, 0);
					});
				});

				if (window.Backbone && Backbone.ajax && !Backbone.ajax.furafozaPatched) {
					var originalAjax = Backbone.ajax;
					Backbone.ajax = function(options) {
						if (options && options.data && options.data.action === 'woocommerce_tax_rates_save_changes') {
							var originalSuccess = options.success;
							options.success = function(response, textStatus, xhr) {
								var changes = options.data.changes || {};
								var newRowChanges = [];
								$.each(changes, function(changeId, change) {
									if (change && change.newRow) {
										newRowChanges.push(change);
									}
								});
								if (response && response.data && response.data.rates) {
									$.each(response.data.rates, function(index, rate) {
										var change = changes[rate.tax_rate_id] || {};
										if ((!change.furafoza_tax_type && !change.furafoza_exemption_reason) && newRowChanges.length && !window.furafozaTaxRateMeta[rate.tax_rate_id]) {
											change = newRowChanges.shift();
										}
										rate.furafoza_tax_type = change.furafoza_tax_type || (window.furafozaTaxRateMeta[rate.tax_rate_id] || {}).tax_type || '';
										rate.furafoza_exemption_reason = change.furafoza_exemption_reason || (window.furafozaTaxRateMeta[rate.tax_rate_id] || {}).exemption_reason || '';
										window.furafozaTaxRateMeta[rate.tax_rate_id] = {
											tax_type: rate.furafoza_tax_type,
											exemption_reason: rate.furafoza_exemption_reason
										};
									});
									furafoza_refreshFuratTaxFields();
								}
								return originalSuccess ? originalSuccess.call(this, response, textStatus, xhr) : undefined;
							};
						}
						return originalAjax.call(this, options);
					};
					Backbone.ajax.furafozaPatched = true;
				}
			})(jQuery, window.wp);
JS;

		$script = str_replace( '__FURAFOZA_TAX_RATE_META__', wp_json_encode( $meta ), $script );
		$script = str_replace( "__FURAFOZA_TAX_CONSTANTS_NONCE__", wp_json_encode( wp_create_nonce( 'furafoza_tax_constants' ) ), $script );
		$script = str_replace( "__S_LABEL__", wp_json_encode( __( 'Taxable supplies', 'furat-for-zatca-integration' ) ), $script );
		$script = str_replace( "__E_LABEL__", wp_json_encode( __( 'Exempt supplies', 'furat-for-zatca-integration' ) ), $script );
		$script = str_replace( "__Z_LABEL__", wp_json_encode( __( 'Zero-rated supplies', 'furat-for-zatca-integration' ) ), $script );
		$script = str_replace( "__O_LABEL__", wp_json_encode( __( 'Non-taxable supplies', 'furat-for-zatca-integration' ) ), $script );
		$script = str_replace( "__SELECT_TAX_TYPE__", wp_json_encode( __( 'Select tax type', 'furat-for-zatca-integration' ) ), $script );
		$script = str_replace( "'__SELECT_EXEMPTION_REASON__'", wp_json_encode( __( 'Select exemption reason', 'furat-for-zatca-integration' ) ), $script );
		wp_add_inline_script( 'wc-settings-tax', $script, 'before' );
	}

	/**
	 * Capture AJAX tax-rate changes before WooCommerce saves them.
	 *
	 * @return void
	 */
	public function capture_ajax_changes(): void {
		if ( ! isset( $_POST['changes'] ) || ! is_array( $_POST['changes'] ) ) {
			return;
		}

		$current_class = ! empty( $_POST['current_class'] ) ? sanitize_key( wp_unslash( $_POST['current_class'] ) ) : '';
		$nonce         = isset( $_POST['wc_tax_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wc_tax_nonce'] ) ) : '';

		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( $nonce, 'wc_tax_nonce-class:' . $current_class ) ) {
			return;
		}

		$this->pending_changes = map_deep( wp_unslash( $_POST['changes'] ), 'sanitize_text_field' );

		foreach ( $this->pending_changes as $tax_rate_id => $change ) {
			if ( ! is_array( $change ) || ! is_numeric( $tax_rate_id ) ) {
				continue;
			}

			// WooCommerce only fires woocommerce_tax_rate_updated when one of its native fields changed.
			// Save Furat-only edits here so changing only these columns is still persisted.
			$this->save_meta_from_change( absint( $tax_rate_id ), $change );
		}
	}

	/**
	 * Persist Furat metadata for a newly added tax rate.
	 *
	 * @param array<string, mixed> $tax_rate Tax rate.
	 * @return void
	 */
	public function save_added_rate_meta( int $tax_rate_id, array $tax_rate ): void {
		foreach ( $this->pending_changes as $key => $change ) {
			if ( empty( $change['newRow'] ) ) {
				continue;
			}

			$this->save_meta_from_change( $tax_rate_id, $change );
			unset( $this->pending_changes[ $key ] );
			return;
		}
	}

	/**
	 * Persist Furat metadata for an updated tax rate.
	 *
	 * @param array<string, mixed> $tax_rate Tax rate.
	 * @return void
	 */
	public function save_updated_rate_meta( int $tax_rate_id, array $tax_rate ): void {
		if ( isset( $this->pending_changes[ $tax_rate_id ] ) ) {
			$this->save_meta_from_change( $tax_rate_id, $this->pending_changes[ $tax_rate_id ] );
		}
	}

	// Delete cached metadata when a tax rate is removed.
	public function delete_rate_meta( int $tax_rate_id ): void {
		global $wpdb;

		$wpdb->delete( $wpdb->prefix . 'furafoza_tax_rate_meta', array( 'tax_rate_id' => $tax_rate_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Save a single tax-rate metadata change to the custom table.
	 *
	 * @param array<string, mixed> $change Change row.
	 * @return void
	 */
	private function save_meta_from_change( int $tax_rate_id, array $change ): void {
		if ( ! array_key_exists( 'furafoza_tax_type', $change ) && ! array_key_exists( 'furafoza_exemption_reason', $change ) ) {
			return;
		}

		global $wpdb;

		$now = current_time( 'mysql' );
		$existing = $this->get_meta_for_rate( $tax_rate_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace(
			$wpdb->prefix . 'furafoza_tax_rate_meta',
			array(
				'tax_rate_id'       => $tax_rate_id,
				'tax_type'          => sanitize_text_field( (string) ( $change['furafoza_tax_type'] ?? $existing['tax_type'] ) ),
				'exemption_reason'  => sanitize_text_field( (string) ( $change['furafoza_exemption_reason'] ?? $existing['exemption_reason'] ) ),
				'created_at'        => $now,
				'updated_at'        => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Fetch saved metadata for a specific tax rate.
	 *
	 * @return array{tax_type:string, exemption_reason:string}
	 */
	private function get_meta_for_rate( int $tax_rate_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT tax_type, exemption_reason FROM {$wpdb->prefix}furafoza_tax_rate_meta WHERE tax_rate_id = %d",
				$tax_rate_id
			),
			ARRAY_A
		);

		return array(
			'tax_type'         => (string) ( $row['tax_type'] ?? '' ),
			'exemption_reason' => (string) ( $row['exemption_reason'] ?? '' ),
		);
	}

	/**
	 * Fetch all saved tax-rate metadata.
	 *
	 * @return array<int, array{tax_type:string, exemption_reason:string}>
	 */
	private function get_all_meta(): array {
		global $wpdb;

		$table = $wpdb->prefix . 'furafoza_tax_rate_meta';
		$rows  = $wpdb->get_results( "SELECT tax_rate_id, tax_type, exemption_reason FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$meta  = array();

		foreach ( $rows ?: array() as $row ) {
			$meta[ (int) $row['tax_rate_id'] ] = array(
				'tax_type'         => (string) $row['tax_type'],
				'exemption_reason' => (string) $row['exemption_reason'],
			);
		}

		return $meta;
	}

	// Detect whether the current admin screen is the standard WooCommerce tax rates screen.
	private function is_standard_tax_rates_screen(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() || ! isset( $_GET['page'], $_GET['tab'], $_GET['section'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'wc-settings' === sanitize_key( $_GET['page'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			&& 'tax' === sanitize_key( $_GET['tab'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			&& 'standard' === sanitize_key( $_GET['section'] );
	}
}
