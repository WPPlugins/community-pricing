<?php
/**
 * Plugin Name:       Community Pricing for WooCommerce
 * Plugin URI:        https://communitypricingpro.com/how-community-pricing-works/
 * Description:       Community pricing for WooCommerce: one threshold, live price from paid sales, essential logs. At campaign end LITE calculates equalization - you complete it manually (PRO automates).
 * Version:           2.0.3
 * Requires at least: 6.2
 * Tested up to:      7.2
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            MMC Plugins
 * Author URI:        https://profiles.wordpress.org/mmcplugins/
 * Text Domain:       community-pricing
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Collision Check: Prevent Lite and Pro from being active at the same time.
 * If PRO is already active, LITE deactivates itself (no confirm dialog).
 */
add_action( 'admin_init', function() {
	if ( ! is_admin() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! is_plugin_active( 'wc-community-pricing-pro/wc-community-pricing-pro.php' ) ) {
		return;
	}

	deactivate_plugins( plugin_basename( __FILE__ ) );
	set_transient( 'cmmpr_pro_collision_notice', 1, 60 );

	add_action(
		'admin_notices',
		function () {
			if ( ! get_transient( 'cmmpr_pro_collision_notice' ) ) {
				return;
			}
			delete_transient( 'cmmpr_pro_collision_notice' );
			echo '<div class="notice notice-warning is-dismissible"><p>';
			echo esc_html__( 'Community Pricing FREE: PRO is already active, so FREE was deactivated automatically to avoid conflicts.', 'community-pricing' );
			echo ' ';
			echo esc_html__( 'Keep PRO only. Use PRO Sync Tools if you need to align campaigns that were configured in FREE.', 'community-pricing' );
			echo '</p></div>';
		}
	);
});

// Define constants.
define( 'CMMPR_VERSION', '2.0.3' );
define( 'CMMPR_PLUGIN_FILE', __FILE__ );
define( 'CMMPR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CMMPR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Minimum requirements (D10 confirmed F5.0 — keep in sync with readme.txt / plugin header).
define( 'CMMPR_MIN_WC_VERSION', '8.0.0' );
define( 'CMMPR_MIN_PHP_VERSION', '8.0.0' );

/**
 * Check if WooCommerce is active and version is compatible.
 *
 * @return bool
 */
function cmmpr_check_woocommerce_active() {
	if ( version_compare( PHP_VERSION, CMMPR_MIN_PHP_VERSION, '<' ) ) {
		return false;
	}

	if ( ! class_exists( 'WooCommerce' ) ) {
		return false;
	}

	if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, CMMPR_MIN_WC_VERSION, '<' ) ) {
		return false;
	}

	return true;
}

/**
 * Initialize the plugin.
 */
function cmmpr_init_plugin() {
	if ( ! cmmpr_check_woocommerce_active() ) {
		add_action( 'admin_notices', 'cmmpr_missing_woocommerce_notice' );
		return;
	}

	require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-plugin.php';

	$plugin = new CMMPR_Plugin();
	$plugin->run();
}
add_action( 'plugins_loaded', 'cmmpr_init_plugin' );

/**
 * Admin notice if WooCommerce is missing.
 */
function cmmpr_missing_woocommerce_notice() {
	if ( version_compare( PHP_VERSION, CMMPR_MIN_PHP_VERSION, '<' ) ) {
		$message = sprintf(
			/* translators: %s: minimum PHP version */
			esc_html__( 'Community Pricing for WooCommerce requires PHP %s or later.', 'community-pricing' ),
			CMMPR_MIN_PHP_VERSION
		);
	} else {
		$message = sprintf(
			/* translators: %s: minimum WooCommerce version */
			esc_html__( 'Community Pricing for WooCommerce requires WooCommerce %s or later to be installed and active.', 'community-pricing' ),
			CMMPR_MIN_WC_VERSION
		);
	}
	?>
	<div class="notice notice-error">
		<p><?php echo esc_html( $message ); ?></p>
	</div>
	<?php
}

/**
 * Activation hook logic.
 */
function cmmpr_activate_plugin() {
	require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-db.php';
	require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-core-functions.php';
	CMMPR_DB::init_table();
	CMMPR_Core_Functions::infer_promotion_enabled_for_configured_products();
}
register_activation_hook( __FILE__, 'cmmpr_activate_plugin' );

/**
 * One-shot upgrade path when plugin is already active (F2.1b without re-activate).
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'CMMPR_PLUGIN_DIR' ) ) {
			return;
		}
		if ( ! function_exists( 'cmmpr_check_woocommerce_active' ) || ! cmmpr_check_woocommerce_active() ) {
			return;
		}
		require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-core-functions.php';
		if ( get_option( 'cmmpr_infer_enabled_done' ) ) {
			return;
		}
		CMMPR_Core_Functions::infer_promotion_enabled_for_configured_products();
	},
	20
);

// Support for HPOS.
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
});
