<?php
/**
 * Frontend widgets (LITE) — base progress bar, no amber / timeline.
 *
 * Public shortcode: [cmmpr_progress_bar] (D9).
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Frontend_Widgets
 */
class CMMPR_Frontend_Widgets {

	/**
	 * Register shortcode and auto display.
	 */
	public static function init() {
		add_shortcode( 'cmmpr_progress_bar', array( __CLASS__, 'render_progress_bar_shortcode' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'display_product_progress_bar' ), 16 );
	}

	/**
	 * Auto progress bar on product page when promo active.
	 */
	public static function display_product_progress_bar() {
		if ( 'yes' !== get_option( 'cmmpr_progress_bar_product_enabled', 'yes' ) ) {
			return;
		}
		global $product;
		if ( ! $product ) {
			return;
		}
		echo self::get_progress_bar_html( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * [cmmpr_progress_bar id="123"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function render_progress_bar_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => get_the_ID(),
			),
			$atts,
			'cmmpr_progress_bar'
		);

		return self::get_progress_bar_html( (int) $atts['id'] );
	}

	/**
	 * Progress toward the single LITE threshold (Mode A — community sales only).
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function get_progress_bar_html( $product_id ) {
		$product_id = (int) $product_id;
		$data       = CMMPR_Core_Functions::get_product_promotion_data( $product_id );
		if ( ! $data ) {
			return '';
		}

		$product = wc_get_product( $product_id );
		$regular = $product ? (float) $product->get_regular_price() : 0;

		$state = CMMPR_Engine::resolve_promotion_state(
			$regular > 0 ? $regular : 100,
			$data['total_sales'],
			$data['thresholds'],
			$data['start_date'],
			$data['end_date'],
			current_time( 'Y-m-d H:i:s' )
		);

		if ( empty( $state['is_active'] ) ) {
			return '';
		}

		$pct     = (float) $state['progress_pct'];
		$missing = (int) $state['units_missing'];
		$sold    = (int) $data['total_sales'];

		ob_start();
		?>
		<div class="cmmpr-progress-container" style="margin: 12px 0 8px;">
			<div class="cmmpr-progress-header" style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 5px; color: #555;">
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: units sold */
							_n( '%d unit sold', '%d units sold', $sold, 'community-pricing' ),
							$sold
						)
					);
					?>
				</span>
				<?php if ( $missing > 0 ) : ?>
					<span style="font-weight: 600; color: #d32f2f;">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: units missing to threshold */
								__( '%d to unlock discount!', 'community-pricing' ),
								$missing
							)
						);
						?>
					</span>
				<?php else : ?>
					<span style="font-weight: 600; color: #2e7d32;"><?php esc_html_e( 'Discount unlocked!', 'community-pricing' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="cmmpr-bar-bg" style="background: #e0e0e0; height: 14px; border-radius: 10px; overflow: hidden; position: relative; box-shadow: inset 0 1px 2px rgba(0,0,0,0.12);">
				<div class="cmmpr-bar-fill" style="width: <?php echo esc_attr( (string) min( 100, max( 0, $pct ) ) ); ?>%; background: linear-gradient(90deg, #43a047 0%, #2e7d32 100%); height: 100%; transition: width 0.6s ease;"></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
