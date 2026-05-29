<?php
/**
 * Plugin bootstrap.
 *
 * @package FuratWooCommerce
 */

namespace FuratWooCommerce;

defined( "ABSPATH" ) || exit;

use FuratWooCommerce\Admin\AdminActions;
use FuratWooCommerce\Admin\MetaBoxes;
use FuratWooCommerce\Admin\PaymentGatewayFields;
use FuratWooCommerce\Admin\SettingsPage;
use FuratWooCommerce\Admin\TaxRateFields;
use FuratWooCommerce\Admin\ToolsPage;
use FuratWooCommerce\API\ApiClient;
use FuratWooCommerce\API\EndpointRegistry;
use FuratWooCommerce\Database\Installer;
use FuratWooCommerce\Database\SyncHistoryRepository;
use FuratWooCommerce\Logs\Logger;
use FuratWooCommerce\Queue\QueueManager;
use FuratWooCommerce\Services\CustomerSyncService;
use FuratWooCommerce\Services\InvoiceSyncService;
use FuratWooCommerce\Services\ItemSyncService;
use FuratWooCommerce\Services\PaymentSyncService;
use FuratWooCommerce\Support\Container;
use FuratWooCommerce\Webhooks\SignatureVerifier;
use FuratWooCommerce\Webhooks\WebhookController;
use FuratWooCommerce\WooCommerce\Compatibility;
use FuratWooCommerce\WooCommerce\CheckoutFields;
use FuratWooCommerce\WooCommerce\Hooks;

class Plugin {
	private static ?self $instance = null;

	private Container $container;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public static function activate(): void {
		require_once FURAT_WC_PATH . 'src/Database/Installer.php';
		( new Installer() )->install();
	}

	public static function deactivate(): void {
		// Action Scheduler keeps historical actions intentionally.
	}

	private function __construct() {
		$this->container = new Container();
	}

	public function boot(): void {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain( 'furat-for-woocommerce', false, dirname( plugin_basename( FURAT_WC_FILE ) ) . '/languages' );

		Compatibility::declare();
		$this->maybe_install();
		$this->register_services();

		if ( ! $this->dependencies_available() ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
			return;
		}

		$this->container->get( SettingsPage::class )->register();
		$this->container->get( AdminActions::class )->register();
		$this->container->get( TaxRateFields::class )->register();
		$this->container->get( ToolsPage::class )->register();
		$this->container->get( MetaBoxes::class )->register();
		$this->container->get( PaymentGatewayFields::class )->register();
		$this->container->get( QueueManager::class )->register();
		$this->container->get( Hooks::class )->register();
		$this->container->get( CheckoutFields::class )->register();
		$this->container->get( WebhookController::class )->register();
	}

	public function container(): Container {
		return $this->container;
	}

	public function dependency_notice(): void {
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Furat WooCommerce Integration requires WooCommerce and Action Scheduler to be active.', 'furat-for-woocommerce' )
		);
	}

	private function dependencies_available(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'as_enqueue_async_action' );
	}

	private function maybe_install(): void {
		if ( Installer::DB_VERSION !== get_option( 'furat_wc_db_version' ) ) {
			( new Installer() )->install();
		}
	}

	private function register_services(): void {
		$c = $this->container;

		$c->set( SettingsRepository::class, fn () => new SettingsRepository() );
		$c->set( Logger::class, fn ( Container $c ) => new Logger( $c->get( SettingsRepository::class ) ) );
		$c->set( EndpointRegistry::class, fn () => new EndpointRegistry() );
		$c->set( ApiClient::class, fn ( Container $c ) => new ApiClient( $c->get( SettingsRepository::class ), $c->get( Logger::class ) ) );
		$c->set( SyncHistoryRepository::class, fn () => new SyncHistoryRepository() );
		$c->set( \FuratWooCommerce\Services\CustomerService::class, fn ( Container $c ) => new \FuratWooCommerce\Services\CustomerService( $c->get( ApiClient::class ) ) );
		$c->set( \FuratWooCommerce\Services\ItemService::class, fn ( Container $c ) => new \FuratWooCommerce\Services\ItemService( $c->get( ApiClient::class ) ) );
		$c->set( \FuratWooCommerce\Services\InvoiceService::class, fn ( Container $c ) => new \FuratWooCommerce\Services\InvoiceService( $c->get( ApiClient::class ) ) );
		$c->set( \FuratWooCommerce\Services\PaymentService::class, fn ( Container $c ) => new \FuratWooCommerce\Services\PaymentService( $c->get( ApiClient::class ) ) );
		$c->set( CustomerSyncService::class, fn ( Container $c ) => new CustomerSyncService( $c ) );
		$c->set( ItemSyncService::class, fn ( Container $c ) => new ItemSyncService( $c ) );
		$c->set( InvoiceSyncService::class, fn ( Container $c ) => new InvoiceSyncService( $c ) );
		$c->set( PaymentSyncService::class, fn ( Container $c ) => new PaymentSyncService( $c ) );
		$c->set( QueueManager::class, fn ( Container $c ) => new QueueManager( $c ) );
		$c->set( SettingsPage::class, fn ( Container $c ) => new SettingsPage( $c ) );
		$c->set( AdminActions::class, fn ( Container $c ) => new AdminActions( $c ) );
		$c->set( TaxRateFields::class, fn () => new TaxRateFields() );
		$c->set( ToolsPage::class, fn ( Container $c ) => new ToolsPage( $c ) );
		$c->set( MetaBoxes::class, fn ( Container $c ) => new MetaBoxes( $c ) );
		$c->set( PaymentGatewayFields::class, fn ( Container $c ) => new PaymentGatewayFields( $c ) );
		$c->set( Hooks::class, fn ( Container $c ) => new Hooks( $c ) );
		$c->set( SignatureVerifier::class, fn ( Container $c ) => new SignatureVerifier( $c->get( SettingsRepository::class ) ) );
		$c->set( WebhookController::class, fn ( Container $c ) => new WebhookController( $c ) );
		$c->set( CheckoutFields::class, fn ( Container $c ) => new CheckoutFields( $c ) );
	}
}
