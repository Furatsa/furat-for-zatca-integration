<?php
/**
 * COD gateway with Furat field injection.
 *
 * @package FurafozaIntegration\WooCommerce\Gateways
 */

namespace FurafozaIntegration\WooCommerce\Gateways;

class CodGateway extends \WC_Gateway_COD {
	// Initialize form fields and apply Furat field filters for REST/React compatibility.
	public function init_form_fields() {
		parent::init_form_fields();

		// Apply settings API filters so custom fields appear in REST/React screens.
		$this->form_fields = $this->get_form_fields();
	}
}
