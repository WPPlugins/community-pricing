<?php
/**
 * End-of-campaign equalization report (no WooCommerce refund objects).
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Equalization
 */
class CMMPR_Equalization {

	/**
	 * Calculate overpay vs final community price and record it for the merchant.
	 *
	 * @param int $product_id Product ID.
	 */
	public function record_campaign_equalization( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$current_sales = (int) get_post_meta( $product_id, '_cmmpr_current_promotion_sales', true );
		$thresholds    = get_post_meta( $product_id, '_cmmpr_pricing_thresholds', true );
		$start_date    = get_post_meta( $product_id, '_cmmpr_promotion_start_date', true );
		$end_date      = get_post_meta( $product_id, '_cmmpr_promotion_end_date', true );

		if ( empty( $thresholds ) || ! $start_date || ! $end_date ) {
			return;
		}

		$final_price = CMMPR_Engine::apply_discount(
			(float) $product->get_regular_price(),
			$current_sales,
			$thresholds
		);

		$statuses = get_option( 'cmmpr_order_statuses', array( 'wc-processing', 'wc-completed' ) );
		if ( ! is_array( $statuses ) || empty( $statuses ) ) {
			$statuses = array( 'wc-processing', 'wc-completed' );
		}

		$order_ids = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'limit'        => -1,
				'status'       => $statuses,
				'date_created' => "{$start_date}...{$end_date}",
				'return'       => 'ids',
			)
		);

		if ( empty( $order_ids ) ) {
			CMMPR_Event_Logger::log( $product_id, 'equalization_skipped', array( 'reason' => 'No orders found' ) );
			return;
		}

		$processed_count = 0;
		$total_amount    = 0.0;

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! is_a( $order, 'WC_Order' ) || is_a( $order, 'WC_Order_Refund' ) ) {
				continue;
			}

			$equalization_amount = 0.0;

			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_product_id() !== (int) $product_id ) {
					continue;
				}
				$qty = (int) $item->get_quantity();
				if ( $qty <= 0 ) {
					continue;
				}
				$decimals        = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
				$paid_unit_price = (float) $item->get_total() / $qty;
				if ( function_exists( 'wc_prices_include_tax' ) && wc_prices_include_tax() ) {
					$paid_unit_price += (float) $item->get_total_tax() / $qty;
				}
				$paid_unit_price = round( $paid_unit_price, $decimals );
				$final_unit      = round( (float) $final_price, $decimals );
				if ( $paid_unit_price > $final_unit ) {
					$equalization_amount += round( ( $paid_unit_price - $final_unit ) * $qty, $decimals );
				}
			}

			$equalization_amount = round( $equalization_amount, function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 );
			if ( $equalization_amount <= 0 ) {
				continue;
			}

			$final_price_plain = wp_strip_all_tags( html_entity_decode( (string) wc_price( $final_price ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
			$amount_plain      = wp_strip_all_tags( html_entity_decode( (string) wc_price( $equalization_amount ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );

			$order->add_order_note(
				sprintf(
					/* translators: 1: equalization amount, 2: final unit price */
					__( 'Community Pricing: calculated equalization %1$s (final community unit price: %2$s). Complete this outside WooCommerce; this plugin does not create a refund.', 'community-pricing' ),
					$amount_plain,
					$final_price_plain
				)
			);
			$order->update_meta_data( '_cmmpr_equalization_amount', wc_format_decimal( $equalization_amount, wc_get_price_decimals() ) );
			$order->update_meta_data( '_cmmpr_equalization_final_unit_price', wc_format_decimal( $final_price, wc_get_price_decimals() ) );
			$order->save();

			++$processed_count;
			$total_amount += $equalization_amount;

			CMMPR_Event_Logger::log(
				$product_id,
				'equalization_recorded',
				array(
					'order_id' => $order_id,
					'amount'   => $equalization_amount,
				)
			);
		}

		if ( $processed_count > 0 ) {
			$notices                = get_option( 'cmmpr_pending_equalization_notices', array() );
			$notices[ $product_id ] = array(
				'product_name' => $product->get_name(),
				'count'        => $processed_count,
				'amount'       => $total_amount,
			);
			update_option( 'cmmpr_pending_equalization_notices', $notices );
		}

		CMMPR_Event_Logger::log(
			$product_id,
			'equalization_batch_completed',
			array(
				'success'     => $processed_count,
				'final_price' => $final_price,
			)
		);
	}
}
