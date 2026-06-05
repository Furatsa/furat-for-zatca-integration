<?php
/**
 * Small service container.
 *
 * @package FurafozaIntegration\Support
 */

namespace FurafozaIntegration\Support;

use RuntimeException;

class Container {
	// Registered bindings (factory closures or objects).
	private array $bindings = array();

	// Cached singleton instances.
	private array $instances = array();

	/**
	 * Register a binding in the container.
	 *
	 * @param string $id The service ID.
	 * @param callable|object $resolver A factory closure or object instance.
	 * @return void
	 */
	public function set( string $id, callable|object $resolver ): void {
		// Store the binding.
		$this->bindings[ $id ] = $resolver;
		// Clear any cached instance when re-binding.
		unset( $this->instances[ $id ] );
	}

	/**
	 * Resolve a service from the container.
	 *
	 * @param string $id The service ID.
	 * @return object The resolved service instance.
	 * @throws RuntimeException When the service is not registered or factory fails.
	 */
	public function get( string $id ): object {
		// Return a cached instance if one exists.
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		// Throw if the service was never registered.
		if ( ! isset( $this->bindings[ $id ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new RuntimeException( 'Service not registered: ' . $id );
		}

		// Get the binding (factory or object).
		$resolver = $this->bindings[ $id ];
		// Call the factory if it's callable, otherwise use it as an object directly.
		$object   = is_callable( $resolver ) ? $resolver( $this ) : $resolver;

		// Verify that the resolver returned an object.
		if ( ! is_object( $object ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new RuntimeException( 'Service resolver must return an object: ' . $id );
		}

		// Cache the instance for future lookups.
		$this->instances[ $id ] = $object;

		// Return the resolved object.
		return $object;
	}
}

