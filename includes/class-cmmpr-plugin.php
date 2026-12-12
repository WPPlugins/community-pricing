<?php
/**
 * Core plugin class file.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin orchestrator class.
 */
class CMMPR_Plugin {

	/**
	 * Constructor. Load required files.
	 */
	public function __construct() {
		$this->load_dependencies();
	}

	/**
	 * Load all requried core files.
	 */
	private function load_dependencies() {
		// Include platform-agnostic engine first (no WP/WC deps).
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-engine.php';

		// Include Core Logic.
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-db.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-event-logger.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-core-functions.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-pricing-logic.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-order-tracker.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-equalization.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-scheduler.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-consumer-messaging.php';
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-frontend-widgets.php';
		
		// Include Admin files if in admin area.
		if ( is_admin() ) {
			require_once CMMPR_PLUGIN_DIR . 'admin/class-cmmpr-admin-settings.php';
			require_once CMMPR_PLUGIN_DIR . 'admin/class-cmmpr-product-metaboxes.php';
		}
	}

	/**
	 * Hook everything up and run the plugin.
	 */
	public function run() {
		$this->check_action_scheduler();

		// Initialize the Admin components.
		if ( class_exists( 'CMMPR_Admin_Settings' ) ) {
			$admin_settings = new CMMPR_Admin_Settings();
			$admin_settings->init();
		}

		if ( class_exists( 'CMMPR_Product_Metaboxes' ) ) {
			$product_metaboxes = new CMMPR_Product_Metaboxes();
			$product_metaboxes->init();
		}

		// Initialize Core Components.
		if ( class_exists( 'CMMPR_Order_Tracker' ) ) {
			$order_tracker = new CMMPR_Order_Tracker();
			$order_tracker->init();
		}

		if ( class_exists( 'CMMPR_Pricing_Logic' ) ) {
			$pricing_logic = new CMMPR_Pricing_Logic();
			$pricing_logic->init();
		}

		if ( class_exists( 'CMMPR_Scheduler' ) ) {
			$scheduler = new CMMPR_Scheduler();
			$scheduler->init();
		}

		if ( class_exists( 'CMMPR_Consumer_Messaging' ) ) {
			CMMPR_Consumer_Messaging::init();
		}

		if ( class_exists( 'CMMPR_Frontend_Widgets' ) ) {
			CMMPR_Frontend_Widgets::init();
		}
	}

	/**
	 * Check if Action Scheduler is available.
	 * Bundled with WooCommerce >= 3.5.0 (Oct 2018).
	 * If missing, background processing is gracefully disabled and admin is notified.
	 *
	 * @return bool
	 */
	public function check_action_scheduler() {
		if ( class_exists( 'ActionScheduler' ) ) {
			return true;
		}

		// Flag so other classes can check and skip AS-dependent code.
		if ( ! defined( 'CMMPR_ACTION_SCHEDULER_MISSING' ) ) {
			define( 'CMMPR_ACTION_SCHEDULER_MISSING', true );
		}

		add_action( 'admin_notices', array( $this, 'render_action_scheduler_notice' ) );

		return false;
	}

	/**
	 * Render a prominent admin error notice when Action Scheduler is unavailable.
	 * Shown on every admin page until resolved.
	 */
	public function render_action_scheduler_notice() {
		$wc_version   = defined( 'WC_VERSION' ) ? WC_VERSION : __( 'unknown', 'community-pricing' );
		$upgrade_url  = 'https://woocommerce.com/document/updating-woocommerce/';
		$plugin_url   = 'https://wordpress.org/plugins/action-scheduler/';
		$install_url  = admin_url( 'plugin-install.php?s=action+scheduler&tab=search&type=term' );
		?>
		<div class="notice notice-error" style="padding:16px 16px 16px 14px; border-left:5px solid #b32d2e;">
			<p style="margin:0 0 8px; font-size:1.1em; font-weight:600;">
				&#9888;&nbsp;<?php esc_html_e( 'Community Pricing — Action Scheduler not found', 'community-pricing' ); ?>
			</p>
			<p style="margin:0 0 10px;">
				<?php
				printf(
					/* translators: %s: current WooCommerce version number */
					esc_html__( 'Your WooCommerce version (%s) does not include Action Scheduler. The plugin continues to work normally (pricing, promotions, order tracking) but background processing is disabled. Please resolve this to enable full functionality.', 'community-pricing' ),
					esc_html( $wc_version )
				);
				?>
			</p>
			<p style="margin:0 0 6px; font-weight:600;"><?php esc_html_e( 'To fix this, choose one option:', 'community-pricing' ); ?></p>
			<ol style="margin:0 0 0 20px; padding:0;">
				<li style="margin-bottom:6px;">
					<?php
					printf(
						wp_kses(
							/* translators: %s: URL to WooCommerce upgrade guide */
							__( '<strong>Recommended:</strong> Update WooCommerce to version 3.5.0 or later &mdash; Action Scheduler is included automatically. <a href="%s" target="_blank" rel="noopener noreferrer">Read the update guide &rarr;</a>', 'community-pricing' ),
							array(
								'strong' => array(),
								'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
							)
						),
						esc_url( $upgrade_url )
					);
					?>
				</li>
				<li>
					<?php
					printf(
						wp_kses(
							/* translators: %1$s: plugin page URL, %2$s: WP admin install URL */
							__( '<strong>Alternative:</strong> Install the free standalone <a href="%1$s" target="_blank" rel="noopener noreferrer">Action Scheduler plugin</a> from WordPress.org. <a href="%2$s">Search &amp; install it now &rarr;</a>', 'community-pricing' ),
							array(
								'strong' => array(),
								'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
							)
						),
						esc_url( $plugin_url ),
						esc_url( $install_url )
					);
					?>
				</li>
			</ol>
		</div>
		<?php
	}
}
