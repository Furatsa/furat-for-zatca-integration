<?php
/**
 * Furat tools and diagnostics page. Renders the tools and diagnostics page for the plugin.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\Database\SyncHistoryRepository;
use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;

class ToolsPage {
	// Plugin settings used for checks and URLs.
	private SettingsRepository $settings;
	// Sync history repository used to display records.
	private SyncHistoryRepository $history;

	// Resolve dependencies from the container.
	public function __construct( Container $container ) {
		// Resolve settings from the container.
		$this->settings = $container->get( SettingsRepository::class );
		// Resolve history repository from the container.
		$this->history  = $container->get( SyncHistoryRepository::class );
	}

	// Register the admin menu and notice hooks.
	public function register(): void {
		// Add the tools submenu page.
		add_action( 'admin_menu', array( $this, 'menu' ) );
		// Show notices after redirects.
		add_action( 'admin_notices', array( $this, 'settings_notice' ) );
	}

	// Register the tools submenu under WooCommerce.
	public function menu(): void {
		add_submenu_page( 'woocommerce', __( 'Furat Tools', 'furat-for-zatca-integration' ), __( 'Furat Tools', 'furat-for-zatca-integration' ), 'manage_woocommerce', 'furafoza-tools', array( $this, 'render' ) );
	}

	/**
	 * Render admin notices based on redirect parameters.
	 *
	 * @return void
	 */
	public function settings_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['furafoza_notice'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = 'success' === sanitize_key( $_GET['furafoza_notice'] ) ? 'success' : 'error';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg  = sanitize_text_field( wp_unslash( $_GET['furafoza_notice_msg'] ?? '' ) );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $type ), esc_html( $msg ) );
	}

	/**
	 * Render the tools page content.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Furat Tools', 'furat-for-zatca-integration' ); ?></h1>
			<h2><?php esc_html_e( 'Health Check', 'furat-for-zatca-integration' ); ?></h2>
			<?php $bulk_count = filter_input( INPUT_GET, 'furafoza_bulk_count', FILTER_VALIDATE_INT ); ?>
			<?php if ( $bulk_count ) : ?>
				<div class="notice notice-success"><p><?php
									/* translators: %d: number of queued jobs */
									// phpcs:ignore WordPress.Security.NonceVerification.Recommended
									/* translators: %s: Number of queued jobs */
									echo esc_html( sprintf( __( 'Queued %d Furat jobs.', 'furat-for-zatca-integration' ), $bulk_count ) );
									?></p></div>
			<?php endif; ?>
			<ul>
				<li><?php echo esc_html( class_exists( 'WooCommerce' ) ? __( 'WooCommerce: available', 'furat-for-zatca-integration' ) : __( 'WooCommerce: missing', 'furat-for-zatca-integration' ) ); ?></li>
				<li><?php echo esc_html( function_exists( 'as_enqueue_async_action' ) ? __( 'Action Scheduler: available', 'furat-for-zatca-integration' ) : __( 'Action Scheduler: missing', 'furat-for-zatca-integration' ) ); ?></li>
				<li><?php echo esc_html( $this->settings->api_token() ? __( 'API token: configured', 'furat-for-zatca-integration' ) : __( 'API token: missing', 'furat-for-zatca-integration' ) ); ?></li>
				<li><?php echo esc_html( $this->settings->webhook_secret() ? __( 'Webhook secret: configured', 'furat-for-zatca-integration' ) : __( 'Webhook secret: missing', 'furat-for-zatca-integration' ) ); ?></li>
				<li><?php echo esc_html( 'Webhook URL: ' . rest_url( 'furafoza/v1/webhook' ) ); ?></li>
			</ul>
			<h2><?php esc_html_e( 'Bulk Sync', 'furat-for-zatca-integration' ); ?></h2>
			<p>
				<?php foreach ( array( 'customers' => __( 'Customers', 'furat-for-zatca-integration' ), 'products' => __( 'Products', 'furat-for-zatca-integration' ), 'orders' => __( 'Orders / Invoices', 'furat-for-zatca-integration' ), 'payments' => __( 'Payments', 'furat-for-zatca-integration' ) ) as $type => $label ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_bulk_sync&type=' . $type ), 'furafoza_bulk_sync' ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_export_history' ), 'furafoza_export_history' ) ); ?>"><?php esc_html_e( 'Export history', 'furat-for-zatca-integration' ); ?></a>
			</p>
			<h2><?php esc_html_e( 'Cache Management', 'furat-for-zatca-integration' ); ?></h2>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_clear_cache&cache_type=tax_constants' ), 'furafoza_clear_cache' ) ); ?>"><?php esc_html_e( 'Clear Tax Constants Cache', 'furat-for-zatca-integration' ); ?></a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_clear_cache&cache_type=currencies' ), 'furafoza_clear_cache' ) ); ?>"><?php esc_html_e( 'Clear Currencies Cache', 'furat-for-zatca-integration' ); ?></a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_clear_cache&cache_type=payment_types' ), 'furafoza_clear_cache' ) ); ?>"><?php esc_html_e( 'Clear Payment Types Cache', 'furat-for-zatca-integration' ); ?></a>
			</p>
			<h2><?php esc_html_e( 'Sync History', 'furat-for-zatca-integration' ); ?></h2>
			<?php $this->render_rows( $this->history->latest( false, 25 ) ); ?>
			<h2><?php esc_html_e( 'Failed Jobs', 'furat-for-zatca-integration' ); ?></h2>
			<?php $this->render_rows( $this->history->latest( true, 25 ) ); ?>
		</div>
		<?php
	}

	/**
	 * Render a table of sync history rows.
	 *
	 * @param list<array<string, mixed>> $rows Rows.
	 * @return void
	 */
	private function render_rows( array $rows ): void {
		echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Entity</th><th>Operation</th><th>Status</th><th>Furat ID</th><th>Attempts</th><th>Message</th><th>Updated</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">' . esc_html__( 'No rows found.', 'furat-for-zatca-integration' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			printf(
				'<tr><td>%d</td><td>%s #%d</td><td>%s</td><td>%s</td><td>%s</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				absint( $row['id'] ),
				esc_html( (string) $row['entity_type'] ),
				absint( $row['entity_id'] ),
				esc_html( (string) $row['operation'] ),
				esc_html( (string) $row['status'] ),
				esc_html( (string) $row['furafoza_id'] ),
				absint( $row['attempts'] ),
				esc_html( (string) $row['message'] ),
				esc_html( (string) $row['updated_at'] )
			);
		}
		echo '</tbody></table>';
	}
}
