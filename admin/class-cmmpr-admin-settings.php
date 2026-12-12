<?php
/**
 * Admin Settings.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Admin_Settings
 */
class CMMPR_Admin_Settings {

	/**
	 * Init hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		add_filter( 'pre_update_option_cmmpr_order_statuses', array( $this, 'sanitize_order_statuses' ), 10, 2 );

		add_action( 'admin_action_cmmpr_dismiss_equalization_notice', array( $this, 'handle_dismiss_equalization_notice' ) );
		add_action( 'admin_notices', array( $this, 'display_equalization_admin_notices' ) );
	}

	/**
	 * Enqueue specific assets for the dashboard.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_cmmpr-settings' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cmmpr-admin-dashboard', CMMPR_PLUGIN_URL . 'assets/css/admin/admin-dashboard.css', array(), CMMPR_VERSION );
	}

	/**
	 * Sanitize order statuses array.
	 */
	public function sanitize_order_statuses( $value, $old_value = array() ) {
		unset( $old_value );
		return is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : array();
	}

	/**
	 * Sanitize yes/no option values for register_setting().
	 *
	 * @param mixed $value Raw option value.
	 * @return string
	 */
	public function sanitize_yes_no( $value ) {
		return ( 'yes' === $value ) ? 'yes' : 'no';
	}

	/**
	 * Add submenu page to WooCommerce.
	 */
	public function add_settings_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Community Pricing Settings', 'community-pricing' ),
			__( 'Community Pricing Lite', 'community-pricing' ),
			'manage_options',
			'cmmpr-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting(
			'cmmpr_settings_group',
			'cmmpr_order_statuses',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_order_statuses' ),
				'default'           => array( 'wc-processing', 'wc-completed' ),
			)
		);
		register_setting(
			'cmmpr_settings_group',
			'cmmpr_consumer_trust_product_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);
		register_setting(
			'cmmpr_settings_group',
			'cmmpr_consumer_trust_cart_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);
		register_setting(
			'cmmpr_settings_group',
			'cmmpr_progress_bar_product_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);
	}

	/**
	 * Render settings page content with Sidebar interface.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only admin tab query.
		$current_tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$settings_updated = isset( $_GET['settings-updated'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $settings_updated ) {
			add_settings_error( 'cmmpr_messages', 'cmmpr_message', __( 'Settings Saved', 'community-pricing' ), 'updated' );
		}
		settings_errors( 'cmmpr_messages' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Community Pricing', 'community-pricing' ); ?></h1>

			<div class="notice notice-info inline" style="margin: 15px 0; border-left-color: #2271b1; padding: 12px 15px;">
				<p style="margin: 0; font-size: 13px; line-height: 1.5;">
					<?php esc_html_e( 'At campaign end this plugin calculates how much each eligible paid buyer overpaid relative to the final community price. You complete equalization outside WooCommerce. This plugin does not create WooCommerce refunds.', 'community-pricing' ); ?>
				</p>
			</div>

			<h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">
				<a href="?page=cmmpr-settings&tab=overview" class="nav-tab <?php echo $current_tab === 'overview' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Overview', 'community-pricing' ); ?></a>
				<a href="?page=cmmpr-settings&tab=settings" class="nav-tab <?php echo $current_tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Settings', 'community-pricing' ); ?></a>
				<a href="?page=cmmpr-settings&tab=logs" class="nav-tab <?php echo $current_tab === 'logs' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Campaign log', 'community-pricing' ); ?></a>
				<a href="?page=cmmpr-settings&tab=pro" class="nav-tab <?php echo $current_tab === 'pro' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Community Pricing PRO', 'community-pricing' ); ?></a>
			</h2>

			<div class="cmmpr-tab-content">
				<?php
				switch ( $current_tab ) {
					case 'settings':
						$this->render_settings_tab();
						break;
					case 'logs':
						$this->render_logs_tab();
						break;
					case 'pro':
						$this->render_pro_tab();
						break;
					case 'overview':
					default:
						$this->render_overview_tab();
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Overview Tab with Cards and Stats.
	 */
	private function render_overview_tab() {
		?>
		<div class="postbox" style="max-width: 800px;">
			<div class="postbox-header"><h2><?php esc_html_e( 'Welcome to Community Pricing', 'community-pricing' ); ?></h2></div>
			<div class="inside">
				<p><?php esc_html_e( 'Define a price threshold for your products and run a fair community campaign. This edition supports one percentage discount target per product.', 'community-pricing' ); ?></p>
				<p>
					<a href="https://communitypricingpro.com"><?php esc_html_e( 'Community Pricing PRO is a separate plugin.', 'community-pricing' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Settings Tab inside a card.
	 */
	private function render_settings_tab() {
		$order_statuses    = wc_get_order_statuses();
		$selected_statuses = get_option( 'cmmpr_order_statuses', array() );
		if ( empty( $selected_statuses ) ) {
			$selected_statuses = array( 'wc-processing', 'wc-completed' );
		}
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'cmmpr_settings_group' ); ?>
			
			<table class="form-table">
				<tr valign="top">
					<th scope="row"><?php esc_html_e( 'Eligible Order Statuses', 'community-pricing' ); ?></th>
					<td>
						<div class="cmmpr-status-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px;">
							<?php foreach ( $order_statuses as $key => $label ) : ?>
								<label>
									<input type="checkbox" name="cmmpr_order_statuses[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $selected_statuses ), true ); ?> />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><?php esc_html_e( 'Consumer trust & progress', 'community-pricing' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:8px;">
							<input type="hidden" name="cmmpr_consumer_trust_product_enabled" value="no" />
							<input type="checkbox" name="cmmpr_consumer_trust_product_enabled" value="yes" <?php checked( get_option( 'cmmpr_consumer_trust_product_enabled', 'yes' ), 'yes' ); ?> />
							<?php esc_html_e( 'Show “How community pricing works” panel on promotional product pages', 'community-pricing' ); ?>
						</label>
						<label style="display:block;margin-bottom:8px;">
							<input type="hidden" name="cmmpr_progress_bar_product_enabled" value="no" />
							<input type="checkbox" name="cmmpr_progress_bar_product_enabled" value="yes" <?php checked( get_option( 'cmmpr_progress_bar_product_enabled', 'yes' ), 'yes' ); ?> />
							<?php esc_html_e( 'Show progress bar on promotional product pages', 'community-pricing' ); ?>
						</label>
						<label style="display:block;margin-bottom:8px;">
							<input type="hidden" name="cmmpr_consumer_trust_cart_enabled" value="no" />
							<input type="checkbox" name="cmmpr_consumer_trust_cart_enabled" value="yes" <?php checked( get_option( 'cmmpr_consumer_trust_cart_enabled', 'yes' ), 'yes' ); ?> />
							<?php esc_html_e( 'Show unpaid hint under promotional cart lines', 'community-pricing' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Shortcodes: [cmmpr_consumer_trust] · [cmmpr_progress_bar].', 'community-pricing' ); ?>
						</p>
					</td>
				</tr>
			</table>
			
			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Separate paid plugin (Guideline 5) — modest, not a dashboard nag.
	 */
	private function render_pro_tab() {
		?>
		<div class="postbox" style="max-width: 800px; padding: 20px;">
			<h2 style="font-size: 22px; color: #1d2327; margin-top: 0;"><?php esc_html_e( 'Community Pricing PRO', 'community-pricing' ); ?></h2>

			<div style="background:#f0f6fb;border-left:4px solid #2271b1;padding:14px 16px;margin:16px 0;">
				<p style="margin:0 0 8px;font-size:15px;line-height:1.55;">
					<strong><?php esc_html_e( 'Equalization (main reason to upgrade)', 'community-pricing' ); ?></strong><br>
					<?php esc_html_e( 'When the campaign ends, this plugin calculates what you owe across eligible paid orders — you complete equalization manually. Community Pricing PRO is a separate plugin that automates Store Credit or payment gateway refunds where supported (Safety Guard, Manual Dispatch, and more).', 'community-pricing' ); ?>
				</p>
			</div>

			<p style="font-size:14px;line-height:1.55;color:#333;">
				<strong><?php esc_html_e( 'Support included:', 'community-pricing' ); ?></strong>
				<?php esc_html_e( 'ticket help for plugin defects within the stated requirements, or when behavior doesn’t match what we document — not campaign consulting or custom setup.', 'community-pricing' ); ?>
			</p>

			<p style="font-size:14px;line-height:1.55;color:#333;">
				<strong><?php esc_html_e( 'Growth package (secondary):', 'community-pricing' ); ?></strong>
				<?php esc_html_e( 'PRO also adds the Partner referral program, extended Global Log / audit trail and archives, unlimited thresholds (including fixed-amount discounts), and shopper timeline / rewards features.', 'community-pricing' ); ?>
			</p>

			<p style="font-size:13px;color:#555;background:#f6f7f7;padding:10px 12px;border-radius:4px;">
				<?php esc_html_e( 'Essential campaign logs are included so you can see what happened. Community Pricing PRO is a separate plugin with extended Global Log, legends, audit trail, and full campaign archives.', 'community-pricing' ); ?>
			</p>

			<p style="text-align:center;margin:28px 0 8px;">
				<a href="https://communitypricingpro.com" class="button button-primary"><?php esc_html_e( 'Community Pricing PRO on communitypricingpro.com', 'community-pricing' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Minimal campaign event log UI (F4.5) + PRO extended copy.
	 */
	private function render_logs_tab() {
		$filter_product = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Fetch extra rows so smoke/internal events can be filtered without emptying the table.
		$raw_events = CMMPR_Event_Logger::get_events( $filter_product, 80 );
		$events     = array();
		foreach ( (array) $raw_events as $row ) {
			if ( CMMPR_Event_Logger::is_internal_event( isset( $row['event_type'] ) ? $row['event_type'] : '' ) ) {
				continue;
			}
			$events[] = $row;
			if ( count( $events ) >= 50 ) {
				break;
			}
		}
		?>
		<div class="notice notice-info inline" style="margin:0 0 16px;max-width:960px;">
			<p style="margin:0;">
				<?php esc_html_e( 'Essential campaign logs are included so you can see what happened. Community Pricing PRO is a separate plugin with extended Global Log, legends, audit trail, and full campaign archives.', 'community-pricing' ); ?>
				<a href="https://communitypricingpro.com"><?php esc_html_e( 'Community Pricing PRO', 'community-pricing' ); ?></a>
			</p>
		</div>

		<form method="get" style="margin-bottom:12px;">
			<input type="hidden" name="page" value="cmmpr-settings" />
			<input type="hidden" name="tab" value="logs" />
			<label>
				<?php esc_html_e( 'Filter by product ID (optional):', 'community-pricing' ); ?>
				<input type="number" name="product_id" value="<?php echo $filter_product ? esc_attr( (string) $filter_product ) : ''; ?>" min="0" style="width:100px;" />
			</label>
			<?php submit_button( __( 'Filter', 'community-pricing' ), 'secondary', '', false ); ?>
		</form>

		<table class="widefat striped" style="max-width:960px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'When', 'community-pricing' ); ?></th>
					<th><?php esc_html_e( 'Product', 'community-pricing' ); ?></th>
					<th><?php esc_html_e( 'Event', 'community-pricing' ); ?></th>
					<th><?php esc_html_e( 'Details', 'community-pricing' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $events ) ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No campaign events logged yet.', 'community-pricing' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $events as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['created_at'] ); ?></td>
							<td>
								<?php
								$pid = (int) $row['product_id'];
								$p   = $pid ? wc_get_product( $pid ) : null;
								echo $p ? esc_html( $p->get_name() ) . ' (#' . esc_html( (string) $pid ) . ')' : '#' . esc_html( (string) $pid );
								?>
							</td>
							<td><?php echo esc_html( CMMPR_Event_Logger::format_event_label( $row['event_type'] ) ); ?></td>
							<td><?php echo esc_html( CMMPR_Event_Logger::format_event_details( $row['event_type'], isset( $row['event_data'] ) ? $row['event_data'] : array() ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Display admin notices for pending equalization amounts (no upgrade CTA).
	 */
	public function display_equalization_admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notices = get_option( 'cmmpr_pending_equalization_notices', array() );
		if ( empty( $notices ) ) {
			return;
		}

		foreach ( $notices as $product_id => $data ) {
			$dismiss_url = wp_nonce_url( admin_url( 'admin.php?action=cmmpr_dismiss_equalization_notice&product_id=' . $product_id ), 'cmmpr_dismiss_notice' );
			?>
			<div class="notice notice-warning is-dismissible" style="position: relative; padding-right: 38px;">
				<p>
					<strong><?php esc_html_e( 'Community Pricing', 'community-pricing' ); ?></strong>:
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %1$s: product name wrapped in strong tags, %2$d: order count, %3$s: HTML formatted total amount */
							__( 'Promotion for product "%1$s" has ended. Calculated equalization for %2$d order(s), total %3$s. Complete transfers outside WooCommerce; this plugin does not create refunds.', 'community-pricing' ),
							'<strong>' . esc_html( $data['product_name'] ) . '</strong>',
							(int) $data['count'],
							'<strong>' . wc_price( $data['amount'] ) . '</strong>'
						)
					);
					?>
				</p>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="notice-dismiss" style="text-decoration: none;"><span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice', 'community-pricing' ); ?></span></a>
			</div>
			<?php
		}
	}

	/**
	 * Dismiss equalization admin notice.
	 */
	public function handle_dismiss_equalization_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'community-pricing' ) );
		}

		check_admin_referer( 'cmmpr_dismiss_notice' );

		$product_id = isset( $_GET['product_id'] ) ? intval( $_GET['product_id'] ) : 0;
		if ( $product_id > 0 ) {
			$notices = get_option( 'cmmpr_pending_equalization_notices', array() );
			if ( isset( $notices[ $product_id ] ) ) {
				unset( $notices[ $product_id ] );
				update_option( 'cmmpr_pending_equalization_notices', $notices );
			}
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=cmmpr-settings' ) );
		exit;
	}
}
