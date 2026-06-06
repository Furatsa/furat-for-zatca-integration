<?php
/**
 * Plugin bootstrap. Boots the plugin, registers services, and wires up all integrations.
 *
 * @package FurafozaIntegration
 */

namespace FurafozaIntegration;

defined( "ABSPATH" ) || exit;
use FurafozaIntegration\Admin\OrderListColumns;
use FurafozaIntegration\Admin\AdminActions;
use FurafozaIntegration\Admin\MetaBoxes;
use FurafozaIntegration\Admin\PaymentGatewayFields;
use FurafozaIntegration\Admin\ProductListColumns;
use FurafozaIntegration\Admin\SettingsPage;
use FurafozaIntegration\Admin\TaxRateFields;
use FurafozaIntegration\Admin\ToolsPage;
use FurafozaIntegration\API\ApiClient;
use FurafozaIntegration\API\EndpointRegistry;
use FurafozaIntegration\Database\Installer;
use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\Logs\Logger;
use FurafozaIntegration\Queue\QueueManager;
use FurafozaIntegration\Services\CustomerSyncService;
use FurafozaIntegration\Services\InvoiceSyncService;
use FurafozaIntegration\Services\ItemSyncService;
use FurafozaIntegration\Services\PaymentSyncService;
use FurafozaIntegration\Support\Container;
use FurafozaIntegration\Webhooks\SignatureVerifier;
use FurafozaIntegration\Webhooks\WebhookController;
use FurafozaIntegration\WooCommerce\Compatibility;
use FurafozaIntegration\WooCommerce\CheckoutFields;
use FurafozaIntegration\WooCommerce\ClassicCheckoutFields;
use FurafozaIntegration\WooCommerce\Hooks;

class Plugin {
	// Singleton instance for the plugin bootstrap.
	private static ?self $instance = null;

	// Dependency container used to resolve and share services.
	private Container $container;

	/**
	 * Get the singleton plugin instance.
	 *
	 * @return self The plugin bootstrap instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Run plugin activation tasks.
	 *
	 * @return void
	 */
	public static function activate(): void {
		// Load the installer and create or upgrade the plugin tables.
		require_once FURAFOZA_PATH . 'src/Database/Installer.php';
		( new Installer() )->install();
	}

	/**
	 * Run plugin deactivation tasks.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// Action Scheduler keeps historical actions intentionally.
	}

	/**
	 * Initialize the plugin container.
	 */
	private function __construct() {
		// Create the service container used throughout the plugin.
		$this->container = new Container();
	}

	/**
	 * Boot the plugin and register all runtime integrations.
	 *
	 * @return void
	 */
	public function boot(): void {
		// Declare WooCommerce compatibility and ensure the database is current.
		Compatibility::declare();
		$this->maybe_install();
		// Register services before checking runtime dependencies so notices can still resolve safely.
		$this->register_services();

		// Stop booting feature modules when WooCommerce or Action Scheduler are missing.
		if ( ! $this->dependencies_available() ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
			return;
		}

		// Register all admin, sync, and webhook modules only when dependencies exist.
		$this->container->get( SettingsPage::class )->register();
		$this->container->get( AdminActions::class )->register();
		$this->container->get( TaxRateFields::class )->register();
		$this->container->get( ToolsPage::class )->register();
		$this->container->get( MetaBoxes::class )->register();
		$this->container->get( PaymentGatewayFields::class )->register();
		$this->container->get( QueueManager::class )->register();
		$this->container->get( OrderListColumns::class )->register();
		$this->container->get( Hooks::class )->register();
		$this->container->get( CheckoutFields::class )->register();
		$this->container->get( ClassicCheckoutFields::class )->register();
		$this->container->get( WebhookController::class )->register();
		$this->container->get( ProductListColumns::class )->register();

		// Enqueue custom admin styles.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_global_admin_assets' ) );
	}

	/**
	 * Enqueue global admin styles.
	 *
	 * @return void
	 */
	public function enqueue_global_admin_assets(): void {
		wp_enqueue_style(
			'furafoza-admin-global',
			FURAFOZA_URL . 'assets/css/admin.css',
			array(),
			FURAFOZA_VERSION
		);
	}

	/**
	 * Get the plugin container.
	 *
	 * @return Container The shared service container.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Show an admin notice when required dependencies are missing.
	 *
	 * @return void
	 */
	public function dependency_notice(): void {
		// Render a single error notice for missing WooCommerce or Action Scheduler.
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Furat WooCommerce Integration requires WooCommerce and Action Scheduler to be active.', 'furat-for-zatca-integration' )
		);
	}

	/**
	 * Determine whether the required platform dependencies are available.
	 *
	 * @return bool True when WooCommerce and Action Scheduler are available.
	 */
	private function dependencies_available(): bool {
		// The plugin needs WooCommerce and Action Scheduler to operate.
		return class_exists( 'WooCommerce' ) && function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Install or upgrade the database schema when needed.
	 *
	 * @return void
	 */
	private function maybe_install(): void {
		// Re-run the installer whenever the stored schema version is outdated.
		if ( Installer::DB_VERSION !== get_option( 'furafoza_db_version' ) ) {
			( new Installer() )->install();
		}
	}

	/**
	 * Register all application services in the container.
	 *
	 * @return void
	 */
	private function register_services(): void {
		// Use a short alias for the container to keep registrations concise.
		$c = $this->container;

		// Core configuration and infrastructure services.
		$c->set( SettingsRepository::class, fn () => new SettingsRepository() );
		$c->set( Logger::class, fn ( Container $c ) => new Logger( $c->get( SettingsRepository::class ) ) );
		$c->set( EndpointRegistry::class, fn () => new EndpointRegistry() );
		$c->set( ApiClient::class, fn ( Container $c ) => new ApiClient( $c->get( SettingsRepository::class ), $c->get( Logger::class ) ) );
		$c->set( SyncHistoryRepository::class, fn () => new SyncHistoryRepository() );
		// Remote API wrappers.
		$c->set( \FurafozaIntegration\Services\CustomerService::class, fn ( Container $c ) => new \FurafozaIntegration\Services\CustomerService( $c->get( ApiClient::class ) ) );
		$c->set( \FurafozaIntegration\Services\ItemService::class, fn ( Container $c ) => new \FurafozaIntegration\Services\ItemService( $c->get( ApiClient::class ) ) );
		$c->set( \FurafozaIntegration\Services\InvoiceService::class, fn ( Container $c ) => new \FurafozaIntegration\Services\InvoiceService( $c->get( ApiClient::class ) ) );
		$c->set( \FurafozaIntegration\Services\PaymentService::class, fn ( Container $c ) => new \FurafozaIntegration\Services\PaymentService( $c->get( ApiClient::class ) ) );
		// Sync orchestration services.
		$c->set( CustomerSyncService::class, fn ( Container $c ) => new CustomerSyncService( $c ) );
		$c->set( ItemSyncService::class, fn ( Container $c ) => new ItemSyncService( $c ) );
		$c->set( InvoiceSyncService::class, fn ( Container $c ) => new InvoiceSyncService( $c ) );
		$c->set( PaymentSyncService::class, fn ( Container $c ) => new PaymentSyncService( $c ) );
		// Infrastructure services for queueing, admin UI, and webhooks.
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
		$c->set( OrderListColumns::class, fn ( Container $c ) => new OrderListColumns() );
		$c->set( ClassicCheckoutFields::class, fn ( Container $c ) => new ClassicCheckoutFields() );
		$c->set( ProductListColumns::class, fn ( Container $c ) => new ProductListColumns() );
	}
}
