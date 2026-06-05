<?php
/**
 * WooCommerce logger wrapper.
 *
 * @package FurafozaIntegration\Logs
 */

namespace FurafozaIntegration\Logs;

use FurafozaIntegration\SettingsRepository;

class Logger {
	// Identifier used to mark all logs from this plugin.
	private const SOURCE = 'furat-for-zatca-integration';

	// Store settings for checking debug mode.
	private readonly SettingsRepository $settings;

	// Initialize the logger with required settings.
	public function __construct( SettingsRepository $settings ) {
		// Store the settings for debug flag checks.
		$this->settings = $settings;
	}

	/**
	 * Log a debug-level message when debugging is enabled.
	 *
	 * @param string $message The message to log.
	 * @param array<string, mixed> $context Additional context data.
	 * @return void
	 */
	public function debug( string $message, array $context = array() ): void {
		// Only log debug messages when debugging is enabled.
		if ( $this->settings->is_debug() ) {
			$this->log( 'debug', $message, $context );
		}
	}

	/**
	 * Log an info-level message.
	 *
	 * @param string $message The message to log.
	 * @param array<string, mixed> $context Additional context data.
	 * @return void
	 */
	public function info( string $message, array $context = array() ): void {
		// Log the info message.
		$this->log( 'info', $message, $context );
	}

	/**
	 * Log a warning-level message.
	 *
	 * @param string $message The message to log.
	 * @param array<string, mixed> $context Additional context data.
	 * @return void
	 */
	public function warning( string $message, array $context = array() ): void {
		// Log the warning message.
		$this->log( 'warning', $message, $context );
	}

	/**
	 * Log an error-level message.
	 *
	 * @param string $message The message to log.
	 * @param array<string, mixed> $context Additional context data.
	 * @return void
	 */
	public function error( string $message, array $context = array() ): void {
		// Log the error message.
		$this->log( 'error', $message, $context );
	}

	/**
	 * Log a message at the specified level using WooCommerce logging.
	 *
	 * @param string $level The log level (debug, info, warning, error).
	 * @param string $message The message to log.
	 * @param array<string, mixed> $context Additional context data.
	 * @return void
	 */
	private function log( string $level, string $message, array $context ): void {
		// Strip sensitive data from the context before logging.
		$context           = $this->settings->redact_context( $context );
		// Add the plugin source identifier to the context.
		$context['source'] = self::SOURCE;

		// Use WooCommerce logger if available.
		if ( function_exists( 'wc_get_logger' ) ) {
			// Log using the WooCommerce logger with the full context.
			wc_get_logger()->log( $level, $message, $context );
			//return;
		}

		// Fall back to PHP error_log when WooCommerce logger is not available.
		error_log( '[furat-for-zatca-integration] ' . $level . ': ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

