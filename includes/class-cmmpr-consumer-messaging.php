<?php
/**
 * Consumer-facing trust copy (LITE) — Mode A, honest vs PRO automation.
 *
 * Public shortcode: [cmmpr_consumer_trust] (D9).
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Consumer_Messaging
 */
class CMMPR_Consumer_Messaging {

	/**
	 * Register shortcode and frontend hooks.
	 */
	public static function init() {
		add_shortcode( 'cmmpr_consumer_trust', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'display_product_panel' ), 17 );
		add_action( 'woocommerce_after_cart_item_name', array( __CLASS__, 'display_cart_unpaid_hint' ), 10, 2 );
	}

	/**
	 * @param string $key product|cart
	 * @return bool
	 */
	public static function is_enabled_for( $key ) {
		$option = 'cmmpr_consumer_trust_' . $key . '_enabled';
		return 'yes' === get_option( $option, 'yes' );
	}

	/**
	 * Mode A trust bullets — no amber, no unpaid auto-sync, no auto refund claim.
	 *
	 * @return array<int, string>
	 */
	public static function get_trust_bullets() {
		return array(
			__( 'Community thresholds count only orders in your shop’s eligible statuses (configured in admin). Pending checkout or failed orders never inflate the counter.', 'community-pricing' ),
			__( 'The live product price changes only after eligible community sales — not from items sitting in your cart.', 'community-pricing' ),
			__( 'If you pay during the campaign and the final community price is lower, the shop calculates the difference at the end. Equalization is completed by the merchant.', 'community-pricing' ),
			__( 'An unpaid checkout does not count toward the community goal until the order reaches an eligible status.', 'community-pricing' ),
			__( 'Cancelling an unpaid order does not affect the community counter, because it was never counted.', 'community-pricing' ),
		);
	}

	/**
	 * Short reassurance line.
	 *
	 * @return string
	 */
	public static function get_safe_summary_line() {
		return __( 'Fair community pricing: only orders in eligible statuses move the threshold. Abandoned carts and pending checkout do not manipulate the counter.', 'community-pricing' );
	}

	/**
	 * One-line unpaid hint for cart (F3.4).
	 *
	 * @return string
	 */
	public static function get_cart_unpaid_hint() {
		return __( '↳ Not paid yet: this checkout does not count toward the community goal until the order reaches an eligible status.', 'community-pricing' );
	}

	/**
	 * @param mixed $yes
	 * @return bool
	 */
	private static function is_yes( $yes ) {
		return in_array( strtolower( (string) $yes ), array( '1', 'yes', 'true' ), true );
	}

	/**
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function render_progress_footer( $product_id ) {
		if ( $product_id <= 0 ) {
			return '';
		}

		$sales = (int) get_post_meta( (int) $product_id, '_cmmpr_current_promotion_sales', true );

		return '<p class="cmmpr-consumer-trust-progress" style="margin:8px 0 0;font-size:0.88em;color:#555;">'
			. esc_html(
				sprintf(
					/* translators: %d: eligible units counted toward the threshold */
					_n(
						'Current community progress: %d eligible unit counted toward the threshold.',
						'Current community progress: %d eligible units counted toward the threshold.',
						$sales,
						'community-pricing'
					),
					$sales
				)
			)
			. '</p>';
	}

	/**
	 * @param array<int, string> $bullets Bullets.
	 * @param string             $item_style CSS.
	 * @return string
	 */
	private static function render_bullet_list( $bullets, $item_style = 'margin-bottom:8px;' ) {
		$list = '';
		foreach ( $bullets as $bullet ) {
			$list .= '<li style="' . esc_attr( $item_style ) . '">' . esc_html( $bullet ) . '</li>';
		}
		return '<ul style="margin:0;padding-left:18px;">' . $list . '</ul>';
	}

	/**
	 * Trust panel HTML.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $args       compact|layout|open.
	 * @return string
	 */
	public static function render_trust_panel_html( $product_id = 0, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'compact' => false,
				'layout'  => 'accordion',
				'open'    => false,
			)
		);

		$title   = __( 'How community pricing works — transparent & fair', 'community-pricing' );
		$intro   = __( 'This promotion is designed to reward real purchases, not abandoned carts. Here is what you can expect:', 'community-pricing' );
		$teaser  = self::get_safe_summary_line();
		$bullets = self::get_trust_bullets();
		if ( $args['compact'] ) {
			$bullets = array_slice( $bullets, 0, 3 );
		}

		$footer      = self::render_progress_footer( (int) $product_id );
		$panel_style = 'margin-top:15px;background:#f0faf4;border:1px solid #c8e6c9;border-left:4px solid #2e7d32;padding:14px 16px;border-radius:4px;font-size:0.9em;color:#333;line-height:1.55;';

		if ( 'full' === $args['layout'] ) {
			return sprintf(
				'<div class="cmmpr-consumer-trust-panel cmmpr-consumer-trust-panel--full" style="%1$s">'
				. '<strong style="display:block;margin-bottom:8px;color:#1b5e20;font-size:1em;">%2$s</strong>'
				. '<p style="margin:0 0 10px;">%3$s</p>'
				. '%4$s'
				. '%5$s'
				. '</div>',
				esc_attr( $panel_style ),
				esc_html( $title ),
				esc_html( $intro ),
				self::render_bullet_list( $bullets ),
				$footer
			);
		}

		$open_attr = $args['open'] ? ' open' : '';
		$summary   = __( 'Read how community pricing works', 'community-pricing' );

		return sprintf(
			'<div class="cmmpr-consumer-trust-panel cmmpr-consumer-trust-panel--accordion" style="%1$s">'
			. '<strong style="display:block;margin-bottom:6px;color:#1b5e20;font-size:1em;">%2$s</strong>'
			. '<p class="cmmpr-consumer-trust-teaser" style="margin:0;color:#444;">%3$s</p>'
			. '%4$s'
			. '<details class="cmmpr-consumer-trust-details" style="margin-top:10px;"%5$s>'
			. '<summary style="cursor:pointer;font-weight:600;color:#1b5e20;">%6$s</summary>'
			. '<div style="margin-top:10px;padding-top:10px;border-top:1px solid #c8e6c9;">'
			. '<p style="margin:0 0 10px;">%7$s</p>'
			. '%8$s'
			. '</div>'
			. '</details>'
			. '</div>',
			esc_attr( $panel_style ),
			esc_html( $title ),
			esc_html( $teaser ),
			$footer,
			$open_attr,
			esc_html( $summary ),
			esc_html( $intro ),
			self::render_bullet_list( $bullets )
		);
	}

	/**
	 * Auto product panel when enabled and promo active.
	 */
	public static function display_product_panel() {
		if ( ! self::is_enabled_for( 'product' ) ) {
			return;
		}
		global $product;
		if ( ! $product || ! CMMPR_Core_Functions::is_product_in_promotion( $product->get_id() ) ) {
			return;
		}

		echo self::render_trust_panel_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			(int) $product->get_id(),
			array(
				'layout' => 'accordion',
				'open'   => false,
			)
		);
	}

	/**
	 * Cart line unpaid hint (F3.4).
	 *
	 * @param array  $cart_item Cart item.
	 * @param string $cart_item_key Key.
	 */
	public static function display_cart_unpaid_hint( $cart_item, $cart_item_key ) {
		unset( $cart_item_key );
		if ( ! self::is_enabled_for( 'cart' ) ) {
			return;
		}
		$product_id = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
		if ( $product_id <= 0 || ! CMMPR_Core_Functions::is_product_in_promotion( $product_id ) ) {
			return;
		}
		echo '<p class="cmmpr-cart-unpaid-hint" style="margin:4px 0 0;font-size:0.85em;color:#666;">'
			. esc_html( self::get_cart_unpaid_hint() )
			. '</p>';
	}

	/**
	 * [cmmpr_consumer_trust product_id="" compact="no" open="yes" layout="accordion"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product_id' => 0,
				'compact'    => 'no',
				'open'       => 'yes',
				'layout'     => 'accordion',
			),
			$atts,
			'cmmpr_consumer_trust'
		);

		$product_id = (int) $atts['product_id'];
		if ( $product_id <= 0 && function_exists( 'is_product' ) && is_product() ) {
			$product_id = (int) get_the_ID();
		}

		$layout = strtolower( (string) $atts['layout'] );
		if ( ! in_array( $layout, array( 'accordion', 'full' ), true ) ) {
			$layout = 'accordion';
		}

		return self::render_trust_panel_html(
			$product_id,
			array(
				'compact' => self::is_yes( $atts['compact'] ),
				'layout'  => $layout,
				'open'    => self::is_yes( $atts['open'] ),
			)
		);
	}
}
