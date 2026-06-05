<?php
/**
 * Admin meta boxes. Renders Furat-related meta boxes and profile panels in the WordPress admin.
 *
 * @package FurafozaIntegration\Admin
 */

namespace FurafozaIntegration\Admin;

defined( "ABSPATH" ) || exit;

use FurafozaIntegration\SettingsRepository;
use FurafozaIntegration\Support\Container;
use WC_Order;

class MetaBoxes {
	// Settings repository used for configuration.
	private SettingsRepository $settings;

	// Resolve settings from the container.
	public function __construct( Container $container ) {
		// Resolve settings from the container.
		$this->settings = $container->get( SettingsRepository::class );
	}

	/**
	 * Register all meta boxes and panel hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_order_box' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_panel' ) );
		add_action( 'show_user_profile', array( $this, 'user_panel' ) );
		add_action( 'edit_user_profile', array( $this, 'user_panel' ) );
	}

	/**
	 * Add the order sidebar box that shows Furat invoice state.
	 *
	 * @return void
	 */
	public function add_order_box(): void {
		add_meta_box( 'furafoza_order', __( 'Furat Invoice', 'furat-for-zatca-integration' ), array( $this, 'render_order_box' ), wc_get_page_screen_id( 'shop-order' ), 'side', 'default' );
	}

	/**
	 * Render the Furat invoice summary for the current order.
	 *
	 * @param mixed $post_or_order The order post object or WC_Order instance.
	 * @return void
	 */
	public function render_order_box( mixed $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID ?? 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$invoice_id = (string) $order->get_meta( '_furafoza_invoice_id' );
		$transaction_id = (string) $order->get_meta( '_furafoza_transaction_id' );
		$refund_id = (string) $order->get_meta( '_furafoza_refund_id' );
		$status     = (string) $order->get_meta( '_furafoza_invoice_status' );
		$refund_pdf_url      = (string) $order->get_meta( '_furafoza_refund_pdf_url' );
		$transaction_pdf_url      = (string) $order->get_meta( '_furafoza_transaction_pdf_url' );
		$error      = (string) $order->get_meta( '_furafoza_invoice_last_error' );
		?>
		<p><strong><?php esc_html_e( 'Invoice ID:', 'furat-for-zatca-integration' ); ?></strong> <?php echo esc_html( $invoice_id ?: '-' ); ?></p>
		<p><strong><?php esc_html_e( 'Transaction ID:', 'furat-for-zatca-integration' ); ?></strong> <?php echo esc_html( $transaction_id ?: '-' ); ?></p>
		<?php if ( $refund_id ) : ?>
		<p><strong><?php esc_html_e( 'Refund ID:', 'furat-for-zatca-integration' ); ?></strong> <?php echo esc_html( $refund_id ?: '-' ); ?></p>
		<?php endif; ?>
		<p><strong><?php esc_html_e( 'Status:', 'furat-for-zatca-integration' ); ?></strong> <?php echo esc_html( $status ?: '-' ); ?></p>
		<?php if ( $error ) : ?>
			<p><strong><?php esc_html_e( 'Last error:', 'furat-for-zatca-integration' ); ?></strong> <?php echo esc_html( $error ); ?></p>
		<?php endif; ?>
		<p>
			<?php if ( $invoice_id ) : ?>
				<?php
				$furafoza_order_url = str_replace( '/api/invoicing/v1', '', $this->settings->api_base_url() ) . '/invoicing/show-order/' . rawurlencode( $invoice_id ) . '/invoices';
				?>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $furafoza_order_url ); ?>"><?php esc_html_e( 'Open in Furat', 'furat-for-zatca-integration' ); ?></a>
			
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_resync_invoice&order_id=' . $order->get_id() ), 'furafoza_resync_invoice' ) ); ?>"><?php esc_html_e( 'Re-sync invoice', 'furat-for-zatca-integration' ); ?></a>
			<?php endif; ?>
			<?php if ( $transaction_pdf_url ) : ?>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $transaction_pdf_url ); ?>"><?php esc_html_e( 'e-Invoice', 'furat-for-zatca-integration' ); ?></a>
			<?php endif; ?>
			<?php if ( $refund_pdf_url ) : ?>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $refund_pdf_url ); ?>"><?php esc_html_e( 'e-Refund', 'furat-for-zatca-integration' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Show the Furat item mapping field on the product edit screen.
	 *
	 * @return void
	 */
	public function product_panel(): void {
		global $product_object;
		if ( ! $product_object ) {
			return;
		}
		echo '<div class="options_group">';
		wp_nonce_field( 'furafoza_save_product_panel', 'furafoza_product_panel_nonce' );
		woocommerce_wp_text_input( array( 'id' => '_furafoza_item_id', 'label' => __( 'Furat item ID', 'furat-for-zatca-integration' ), 'value' => $product_object->get_meta( '_furafoza_item_id' ), 'desc_tip' => true, 'description' => __( 'Stored Furat item identifier.', 'furat-for-zatca-integration' ) ) );
		printf( '<p class="form-field"><a class="button" href="%s">%s</a></p>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_manual_sync&type=item&id=' . $product_object->get_id() ), 'furafoza_manual_sync' ) ), esc_html__( 'Sync with Furat', 'furat-for-zatca-integration' ) );
		echo '</div>';
	}

	/**
	 * Persist the custom Furat item ID when the product is saved.
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return void
	 */
	public function save_product_panel( int $product_id ): void {
		if ( ! isset( $_POST['furafoza_product_panel_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['furafoza_product_panel_nonce'] ) ), 'furafoza_save_product_panel' ) ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['_furafoza_item_id'] ) ) {
			$product->update_meta_data( '_furafoza_item_id', sanitize_text_field( wp_unslash( $_POST['_furafoza_item_id'] ) ) );
			$product->save();
		}
	}

	/**
	 * Display the stored customer mapping on the user profile page.
	 *
	 * @param \WP_User $user The WordPress user being edited.
	 * @return void
	 */
	public function user_panel( \WP_User $user ): void {
		?>
		<h2><?php esc_html_e( 'Furat Customer', 'furat-for-zatca-integration' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><?php esc_html_e( 'Furat customer ID', 'furat-for-zatca-integration' ); ?></th>
				<td>
					<code><?php echo esc_html( (string) get_user_meta( $user->ID, '_furafoza_customer_id', true ) ?: '-' ); ?></code>
					<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=furafoza_manual_sync&type=customer&id=' . $user->ID ), 'furafoza_manual_sync' ) ); ?>"><?php esc_html_e( 'Sync with Furat', 'furat-for-zatca-integration' ); ?></a></p>
				</td>
			</tr>
		</table>
		<?php
	}
}
