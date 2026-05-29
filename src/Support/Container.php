<?php
/**
 * Small service container.
 *
 * @package FuratWooCommerce\Support
 */

namespace FuratWooCommerce\Support;

use RuntimeException;

class Container {
	/**
	 * @var array<string, callable|object>
	 */
	private array $bindings = array();

	/**
	 * @var array<string, object>
	 */
	private array $instances = array();

	public function set( string $id, callable|object $resolver ): void {
		$this->bindings[ $id ] = $resolver;
		unset( $this->instances[ $id ] );
	}

	public function get( string $id ): object {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->bindings[ $id ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new RuntimeException( 'Service not registered: ' . $id );
		}

		$resolver = $this->bindings[ $id ];
		$object   = is_callable( $resolver ) ? $resolver( $this ) : $resolver;

		if ( ! is_object( $object ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new RuntimeException( 'Service resolver must return an object: ' . $id );
		}

		$this->instances[ $id ] = $object;

		return $object;
	}
}

