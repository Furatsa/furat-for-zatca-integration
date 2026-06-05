<?php
/**
 * API response value object.
 *
 * @package FurafozaIntegration\API
 */

namespace FurafozaIntegration\API;

class ApiResponse {
	/**
	 * @param array<string, mixed>|list<mixed>|null $data Parsed response data.
	 * @param array<string, mixed>                  $headers Headers.
	 */
	public function __construct(
		private readonly bool $success,
		private readonly int $status_code,
		private readonly array|null $data,
		private readonly string $message = '',
		private readonly array $headers = array()
	) {}

	public function is_success(): bool {
		return $this->success;
	}

	public function status_code(): int {
		return $this->status_code;
	}

	/**
	 * @return array<string, mixed>|list<mixed>|null
	 */
	public function data(): ?array {
		return $this->data;
	}

	public function message(): string {
		return $this->message;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function headers(): array {
		return $this->headers;
	}

	public function id(): int|string|null {
		$data = $this->data;
		if ( isset( $data['data']['id'] ) ) {
			return $data['data']['id'];
		}
		if ( isset( $data['id'] ) ) {
			return $data['id'];
		}

		return null;
	}
}

