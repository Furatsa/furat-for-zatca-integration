<?php
/**
 * WooCommerce logger wrapper.
 *
 * @package FuratWooCommerce\Logs
 */

namespace FuratWooCommerce\Logs;

use FuratWooCommerce\SettingsRepository;

class Logger {
	private const SOURCE = 'furat-for-woocommerce';

	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function debug( string $message, array $context = array() ): void {
		if ( $this->settings->is_debug() ) {
			$this->log( 'debug', $message, $context );
		}
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	private function log( string $level, string $message, array $context ): void {
		$context           = $this->settings->redact_context( $context );
		$context['source'] = self::SOURCE;

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, $context );
			return;
		}

		error_log( '[furat-for-woocommerce] ' . $level . ': ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

