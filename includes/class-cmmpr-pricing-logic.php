<?php
/**
 * Pricing Logic.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Pricing_Logic
 */
class CMMPR_Pricing_Logic {

	/**
	 * Initialize hooks.
	 */
	public function init() {
		// Update price on the frontend product page and all WooCommerce price queries.
		add_filter( 'woocommerce_product_get_price', array( $this, 'calculate_dynamic_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'calculate_dynamic_price' ), 10, 2 );

		// Also update the formatted price HTML in shop/category/search loops.
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 10, 2 );

		add_action( 'woocommerce_single_product_summary', array( $this, 'display_promotion_info' ), 15 );

		add_action( 'woocommerce_review_order_after_cart_contents', array( $this, 'display_equalization_info_at_checkout' ) );
		add_action( 'woocommerce_email_order_meta', array( $this, 'display_equalization_info_in_email' ), 10, 3 );
	}

	/**
	 * Calculate dynamic price based on thresholds and total sales.
	 *
	 * @param float      $price   Current regular/sale price.
	 * @param WC_Product $product Product object.
	 * @return float
	 */
	public function calculate_dynamic_price( $price, $product ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return $price;
		}

		$product_id = $product->get_id();
		$data       = CMMPR_Core_Functions::get_product_promotion_data( $product_id );

		if ( null === $data ) {
			return $price;
		}

		// Resolve via platform-agnostic engine.
		$state = CMMPR_Engine::resolve_promotion_state(
			$product->get_regular_price(),
			$data['total_sales'],
			$data['thresholds'],
			$data['start_date'],
			$data['end_date'],
			current_time( 'Y-m-d H:i:s' )
		);

		if ( ! $state['is_active'] ) {
			return $price;
		}

		$new_price = $state['current_price'];
		return ( $new_price < (float) $price && $new_price > 0 ) ? $new_price : $price;
	}

	/**
	 * Filter the formatted price HTML to show dynamic price in shop/archive loops.
	 * Shows "original_price → discounted_price" when a discount is active.
	 *
	 * @param string     $price_html Original price HTML.
	 * @param WC_Product $product    Product object.
	 * @return string
	 */
	public function filter_price_html( $price_html, $product ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return $price_html;
		}

		$product_id = $product->get_id();

		if ( ! CMMPR_Core_Functions::is_product_in_promotion( $product_id ) ) {
			return $price_html;
		}

		$regular_price = (float) $product->get_regular_price();
		$dynamic_price = $this->calculate_dynamic_price( $regular_price, $product );

		// Only alter HTML if the price actually decreased.
		if ( $dynamic_price >= $regular_price || $dynamic_price <= 0 ) {
			return $price_html;
		}

		$regular_html = wc_price( $regular_price );
		$sale_html    = wc_price( $dynamic_price );

		return '<del aria-hidden="true">' . $regular_html . '</del> <ins>' . $sale_html . '</ins>';
	}

	/**
	 * Display the promotional sales text below product price.
	 */
	public function display_promotion_info() {
		global $product;

		$product_id = $product->get_id();
		$data       = CMMPR_Core_Functions::get_product_promotion_data( $product_id );

		if ( null === $data ) {
			return;
		}

		// Resolve full state via platform-agnostic engine.
		$state = CMMPR_Engine::resolve_promotion_state(
			$product->get_regular_price(),
			$data['total_sales'],
			$data['thresholds'],
			$data['start_date'],
			$data['end_date'],
			current_time( 'Y-m-d H:i:s' )
		);

		if ( ! $state['is_active'] ) {
			return;
		}

		$start_fmt   = date_i18n( get_option( 'date_format' ), strtotime( $state['start_date'] ) );
		$end_fmt     = date_i18n( get_option( 'date_format' ), strtotime( $state['end_date'] ) );
		$total_sales = $state['total_sales'];

		echo '<div class="cmmpr-promotion-sales-notice" style="background-color: #f7f9fa; border-left: 4px solid #ff7a59; padding: 15px; margin: 15px 0 25px 0; border-radius: 3px; border-top: 1px solid #eee; border-right: 1px solid #eee; border-bottom: 1px solid #eee;">';
		echo '<strong style="display: flex; align-items: center; gap: 8px; color: #ff7a59; margin-bottom: 8px; font-size: 1.1em;">';
		echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>';
		echo esc_html__( 'Active Promotion!', 'community-pricing' );
		echo '</strong>';

		echo '<p style="margin: 0 0 10px; color: #444; font-size: 0.95em; line-height: 1.5; border-bottom: 1px solid #eee; padding-bottom: 10px;">';
		echo esc_html__( 'The price of this product decreases as more copies are sold during the promotional period. The more the community buys, the lower the price gets — for everyone!', 'community-pricing' );
		echo '</p>';

		// Active discount.
		if ( $state['active_discount'] > 0 ) {
			echo '<p style="margin: 0 0 6px; color: #2e7d32; font-weight: 600;">';
			printf(
				/* translators: 1: discount percentage */
				esc_html__( '✓ A discount of %1$s%% is currently active on this product!', 'community-pricing' ),
				esc_html( $state['active_discount'] )
			);
			echo '</p>';
		}

		// FOMO: next threshold.
		if ( null !== $state['next_qty'] ) {
			echo '<p style="margin: 0 0 6px; color: #555; font-size: 0.95em;">';
			printf(
				esc_html(
					/* translators: 1: units still needed, 2: discount percentage */
					_n(
						'Only %1$d more unit to unlock a %2$s%% discount!',
						'Only %1$d more units to unlock a %2$s%% discount!',
						(int) $state['units_missing'],
						'community-pricing'
					)
				),
				(int) $state['units_missing'],
				esc_html( $state['next_discount'] )
			);
			echo '</p>';
		}

		// Dates + total sales.
		echo '<p style="margin: 0; color: #888; font-size: 0.88em;">';
		if ( $total_sales > 0 ) {
			printf(
				/* translators: 1: start date, 2: end date, 3: units sold phrase */
				esc_html__( 'Promotion from %1$s to %2$s — %3$s so far.', 'community-pricing' ),
				esc_html( $start_fmt ),
				esc_html( $end_fmt ),
				esc_html(
					sprintf(
						/* translators: %d: number of copies sold */
						_n( '%d copy sold', '%d copies sold', $total_sales, 'community-pricing' ),
						$total_sales
					)
				)
			);
		} else {
			printf(
				/* translators: 1: start date, 2: end date */
				esc_html__( 'Promotion from %1$s to %2$s — be among the first to participate!', 'community-pricing' ),
				esc_html( $start_fmt ),
				esc_html( $end_fmt )
			);
		}
		echo '</p>';
		echo '</div>';
	}

	/**
	 * Display equalization notice at checkout if a community product is in cart.
	 */
	public function display_equalization_info_at_checkout() {
		if ( $this->cart_has_dynamic_product() ) {
			echo '<tr class="cmmpr-equalization-info"><td colspan="2" style="background:#f9f9f9; padding: 10px; border: 1px dashed #2271b1; font-size: 0.9em;">';
			echo '<strong>' . esc_html__( 'Community Pricing:', 'community-pricing' ) . '</strong> ';
			echo esc_html__( 'Items in this cart are part of a community promotion. At campaign end the shop calculates any price difference; equalization is completed by the merchant.', 'community-pricing' );
			echo '</td></tr>';
		}
	}

	/**
	 * Display equalization notice in order emails.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $sent_to_admin Admin email.
	 * @param bool     $plain_text Plain text.
	 */
	public function display_equalization_info_in_email( $order, $sent_to_admin, $plain_text ) {
		if ( $sent_to_admin ) {
			return;
		}

		$has_dynamic = false;
		foreach ( $order->get_items() as $item ) {
			$product_id = $item->get_product_id();
			if ( ! empty( get_post_meta( $product_id, '_cmmpr_pricing_thresholds', true ) ) ) {
				$has_dynamic = true;
				break;
			}
		}

		if ( $has_dynamic ) {
			if ( $plain_text ) {
				echo "\n" . esc_html__( 'COMMUNITY PRICING NOTICE:', 'community-pricing' ) . "\n";
				echo esc_html__( 'This order includes a community promotion product. If the final community price is lower than what you paid, the shop will calculate the difference at campaign end. Equalization is completed by the merchant.', 'community-pricing' ) . "\n";
			} else {
				echo '<div style="margin-bottom: 20px; padding: 15px; background: #f0f6fb; border-left: 5px solid #2271b1;">';
				echo '<h3>' . esc_html__( 'Community Promotion', 'community-pricing' ) . '</h3>';
				echo '<p>' . esc_html__( 'Thank you for participating! If the community unlocks a lower final price than you paid, the shop calculates the difference when the campaign ends. Equalization is completed by the merchant.', 'community-pricing' ) . '</p>';
				echo '</div>';
			}
		}
	}

	/**
	 * Helper: Check if cart has a product with dynamic pricing.
	 */
	private function cart_has_dynamic_product() {
		if ( ! WC()->cart || ! is_object( WC()->cart ) ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( ! empty( get_post_meta( $cart_item['product_id'], '_cmmpr_pricing_thresholds', true ) ) ) {
				return true;
			}
		}
		return false;
	}

}
