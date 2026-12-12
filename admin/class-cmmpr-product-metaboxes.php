<?php
/**
 * Product Metaboxes (LITE Version).
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Product_Metaboxes
 */
class CMMPR_Product_Metaboxes {

	/**
	 * Init hooks.
	 */
	public function init() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_pricing_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_pricing_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_dynamic_pricing_fields' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
	}

	/**
	 * Add custom tab to WooCommerce Product Data metabox.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_pricing_tab( $tabs ) {
		$tabs['cmmpr_pricing'] = array(
			'label'    => __( 'Community Pricing', 'community-pricing' ),
			'target'   => 'cmmpr_pricing_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 70,
		);
		return $tabs;
	}

	/**
	 * Render the content panel for the custom tab.
	 */
	public function render_pricing_panel() {
		global $post;
		?>
		<div id="cmmpr_pricing_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group cmmpr_options_group" style="padding: 12px;">
					<h4 style="margin: 0 0 15px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
					<?php esc_html_e( 'Community Pricing', 'community-pricing' ); ?>
				</h4>

				<?php wp_nonce_field( 'cmmpr_save_pricing_fields', 'cmmpr_nonce' ); ?>

				<div class="cmmpr-lite-settings">
					<?php
					woocommerce_wp_checkbox(
						array(
							'id'              => '_cmmpr_promotion_enabled',
							'label'           => __( 'Enable Community Pricing', 'community-pricing' ),
							'description'     => __( 'Activate the promotional campaign for this product.', 'community-pricing' ),
							'unchecked_value' => 'no',
						)
					);

					if ( CMMPR_Core_Functions::product_has_woocommerce_sale_price( (int) $post->ID ) ) {
						echo '<div class="notice notice-error inline" style="margin:12px 0;padding:10px 12px;"><p style="margin:0;">';
						echo esc_html__( 'This product has a WooCommerce Sale price. Community Pricing cannot be active until you remove the Sale price from the General tab.', 'community-pricing' );
						echo '</p></div>';
					}

					woocommerce_wp_text_input(
						array(
							'id'          => '_cmmpr_promotion_name',
							'label'       => __( 'Promotion Name', 'community-pricing' ),
							'description' => __( 'Give a name to this promotion.', 'community-pricing' ),
							'desc_tip'    => true,
						)
					);

					woocommerce_wp_text_input(
						array(
							'id'    => '_cmmpr_promotion_start_date',
							'label' => __( 'Start Date', 'community-pricing' ),
							'type'  => 'datetime-local',
						)
					);

					woocommerce_wp_text_input(
						array(
							'id'    => '_cmmpr_promotion_end_date',
							'label' => __( 'End Date', 'community-pricing' ),
							'type'  => 'datetime-local',
						)
					);
					?>

					<div style="background: #fdfdfd; border: 1px solid #e5e5e5; padding: 15px; margin-top: 20px; border-radius: 4px;">
						<p style="margin-top: 0; font-weight: 600; color: #333;"><?php esc_html_e( 'Single Discount Threshold', 'community-pricing' ); ?></p>

						<?php
						$thresholds = get_post_meta( $post->ID, '_cmmpr_pricing_thresholds', true );
						$threshold  = ( ! empty( $thresholds ) && is_array( $thresholds ) ) ? $thresholds[0] : array( 'quantity' => '', 'discount' => '' );
						?>

						<div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
							<div style="display: flex; align-items: center; gap: 5px;">
								<label style="margin: 0; float: none; width: auto;"><strong><?php esc_html_e( 'Quantity:', 'community-pricing' ); ?></strong></label>
								<input type="number" name="cmmpr_threshold_quantity[]" value="<?php echo esc_attr( $threshold['quantity'] ); ?>" style="width: 70px; margin: 0;" placeholder="10" />
							</div>
							<div style="display: flex; align-items: center; gap: 5px;">
								<label style="margin: 0; float: none; width: auto;"><strong><?php esc_html_e( 'Discount (%):', 'community-pricing' ); ?></strong></label>
								<input type="number" step="0.01" name="cmmpr_threshold_discount[]" value="<?php echo esc_attr( $threshold['discount'] ); ?>" style="width: 70px; margin: 0;" placeholder="5" />
							</div>
						</div>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Set one sales quantity and a percentage discount.', 'community-pricing' ); ?>
						</p>
					</div>

					<p style="font-size: 13px; color: #666; margin-top: 15px; padding: 8px 12px; background: #f9f9f9; border-left: 3px solid #2271b1;">
						<?php esc_html_e( 'At campaign end the plugin calculates equalization amounts. You complete them outside WooCommerce. This plugin does not create WooCommerce refunds.', 'community-pricing' ); ?>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save product metabox fields (LITE).
	 *
	 * @param int $post_id Product ID.
	 */
	public function save_dynamic_pricing_fields( $post_id ) {
		if ( ! isset( $_POST['cmmpr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cmmpr_nonce'] ) ), 'cmmpr_save_pricing_fields' ) ) {
			return;
		}

		$is_enabled = isset( $_POST['_cmmpr_promotion_enabled'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['_cmmpr_promotion_enabled'] ) )
			? 'yes'
			: 'no';

		$has_sale_price = CMMPR_Core_Functions::product_has_woocommerce_sale_price_in_request( (int) $post_id );
		if ( 'yes' === $is_enabled && $has_sale_price ) {
			$sale_check = CMMPR_Engine::validate_promotion_sale_price_exclusivity( true );
			$is_enabled = 'no';
			if ( function_exists( 'WC' ) && WC()->session ) {
				// Prefer admin notice via transient for product save context.
			}
			set_transient(
				'cmmpr_sale_price_conflict_' . get_current_user_id(),
				$sale_check['error'],
				45
			);
			CMMPR_Event_Logger::log(
				$post_id,
				'promo_sale_price_conflict_blocked',
				array( 'reason' => 'woocommerce_sale_price_present' )
			);
		}

		update_post_meta( $post_id, '_cmmpr_promotion_enabled', $is_enabled );

		$promotion_name = isset( $_POST['_cmmpr_promotion_name'] ) ? sanitize_text_field( wp_unslash( $_POST['_cmmpr_promotion_name'] ) ) : '';
		$start_date_raw = isset( $_POST['_cmmpr_promotion_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['_cmmpr_promotion_start_date'] ) ) : '';
		$end_date_raw   = isset( $_POST['_cmmpr_promotion_end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['_cmmpr_promotion_end_date'] ) ) : '';

		$start_date = '';
		$end_date   = '';
		if ( ! empty( $start_date_raw ) ) {
			$start_dt = date_create( $start_date_raw, wp_timezone() );
			$start_date = $start_dt ? $start_dt->format( 'Y-m-d H:i:s' ) : '';
		}
		if ( ! empty( $end_date_raw ) ) {
			$end_dt   = date_create( $end_date_raw, wp_timezone() );
			$end_date = $end_dt ? $end_dt->format( 'Y-m-d H:i:s' ) : '';
		}

		update_post_meta( $post_id, '_cmmpr_promotion_name', $promotion_name );
		update_post_meta( $post_id, '_cmmpr_promotion_start_date', $start_date );
		update_post_meta( $post_id, '_cmmpr_promotion_end_date', $end_date );

		if ( isset( $_POST['cmmpr_threshold_quantity'][0], $_POST['cmmpr_threshold_discount'][0] ) ) {
			$qty = intval( wp_unslash( $_POST['cmmpr_threshold_quantity'][0] ) );
			$dsc = floatval( wp_unslash( $_POST['cmmpr_threshold_discount'][0] ) );

			if ( $qty > 0 && $dsc > 0 ) {
				$thresholds = array(
					array(
						'quantity' => $qty,
						'discount' => number_format( $dsc, 2, '.', '' ),
						'type'     => 'percentage',
					),
				);
				update_post_meta( $post_id, '_cmmpr_pricing_thresholds', $thresholds );
			} else {
				delete_post_meta( $post_id, '_cmmpr_pricing_thresholds' );
			}
		}

		if ( $end_date ) {
			CMMPR_Scheduler::schedule_promo_end( $post_id, $end_date );
		}
	}

	/**
	 * Enqueue admin scripts + sale-price conflict notice.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function enqueue_admin_scripts( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( 'cmmpr-admin-product', CMMPR_PLUGIN_URL . 'assets/css/admin/admin-product.css', array(), CMMPR_VERSION );
		wp_enqueue_script( 'cmmpr-admin-js', CMMPR_PLUGIN_URL . 'assets/js/admin/admin-product.js', array( 'jquery' ), CMMPR_VERSION, true );
		wp_localize_script(
			'cmmpr-admin-js',
			'cmmpr_admin_i18n',
			array(
				'end_required'   => __( 'Enter an end date for the promotion.', 'community-pricing' ),
				'start_required' => __( 'Enter a start date for the promotion.', 'community-pricing' ),
				'invalid_dates'  => __( 'The dates entered are not valid.', 'community-pricing' ),
				'end_after'      => __( 'The end date must be after the start date.', 'community-pricing' ),
			)
		);

		$msg = get_transient( 'cmmpr_sale_price_conflict_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'cmmpr_sale_price_conflict_' . get_current_user_id() );
			add_action(
				'admin_notices',
				function () use ( $msg ) {
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
				}
			);
		}
	}
}
