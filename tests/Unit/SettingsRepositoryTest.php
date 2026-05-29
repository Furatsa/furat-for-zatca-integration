<?php
/**
 * Settings repository smoke test.
 *
 * @package FuratWooCommerce\Tests
 */

use FuratWooCommerce\SettingsRepository;
use PHPUnit\Framework\TestCase;

class SettingsRepositoryTest extends TestCase {
	public function test_mask_hides_secret(): void {
		$settings = new SettingsRepository();

		$this->assertStringEndsWith( '1234', $settings->mask( 'token-1234' ) );
		$this->assertStringContainsString( '*', $settings->mask( 'token-1234' ) );
	}
}

