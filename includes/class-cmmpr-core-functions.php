<?php
/**
 * Core utility functions.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Core_Functions
 */
class CMMPR_Core_Functions {

	/**
	 * Check if a product is currently inside a valid promotion timeframe.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_product_in_promotion( $product_id ) {
		$is_enabled = get_post_meta( $product_id, '_cmmpr_promotion_enabled', true );
		if ( 'yes' !== $is_enabled ) {
			return false;
		}

		$start_date = get_post_meta( $product_id, '_cmmpr_promotion_start_date', true );
		$end_date   = get_post_meta( $product_id, '_cmmpr_promotion_end_date', true );

		if ( empty( $start_date ) || empty( $end_date ) ) {
			return false;
		}

		$current_time = current_time( 'Y-m-d H:i:s' );
		return ( $current_time >= $start_date && $current_time <= $end_date );
	}

	/**
	 * Get the thresholds associated with a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array Array of thresholds sorted by quantity descending.
	 */
	public static function get_product_thresholds( $product_id ) {
		$thresholds = get_post_meta( $product_id, '_cmmpr_pricing_thresholds', true );

		if ( empty( $thresholds ) || ! is_array( $thresholds ) ) {
			return array();
		}

		return CMMPR_Engine::lite_thresholds( $thresholds );
	}

	/**
	 * Collect all raw promotion data for a product as a plain-PHP array.
	 * This is the single point of truth consumed by CMMPR_Engine methods,
	 * making it trivial to swap the data source (WP meta → API → DB) later.
	 *
	 * @param int $product_id Product ID.
	 * @return array|null Null if product has no promotion configured.
	 */
	public static function get_product_promotion_data( $product_id ) {
		$is_enabled = get_post_meta( $product_id, '_cmmpr_promotion_enabled', true );
		if ( 'yes' !== $is_enabled ) {
			return null;
		}

		$start_date  = get_post_meta( $product_id, '_cmmpr_promotion_start_date', true );
		$end_date    = get_post_meta( $product_id, '_cmmpr_promotion_end_date', true );
		$total_sales = (int) get_post_meta( $product_id, '_cmmpr_current_promotion_sales', true );
		$thresholds  = self::get_product_thresholds( $product_id );

		if ( empty( $start_date ) || empty( $end_date ) ) {
			return null;
		}

		return array(
			'product_id'  => (int) $product_id,
			'start_date'  => $start_date,
			'end_date'    => $end_date,
			'total_sales' => $total_sales,
			'thresholds'  => $thresholds,
		);
	}

	/**
	 * Log errors specifically for this plugin to a separate WooCommerce log.
	 *
	 * @param string $message The message to log.
	 * @param string $level Logs level (e.g., 'error', 'info', 'debug').
	 */
	public static function log( $message, $level = 'info' ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$logger  = wc_get_logger();
		$context = array( 'source' => 'community-pricing' );
		$logger->log( $level, $message, $context );
	}

	/**
	 * Whether the product has an active WooCommerce sale price on simple or any variation.
	 *
	 * @param int $product_id Product or variation parent ID.
	 * @return bool
	 */
	public static function product_has_woocommerce_sale_price( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( (int) $variation_id );
				if ( $variation && self::has_nonempty_sale_price( $variation->get_sale_price( 'edit' ) ) ) {
					return true;
				}
			}
			return false;
		}

		return self::has_nonempty_sale_price( $product->get_sale_price( 'edit' ) );
	}

	/**
	 * Detect sale price from the current product save request (before WC persists meta).
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function product_has_woocommerce_sale_price_in_request( $product_id ) {
		if ( ! isset( $_POST['cmmpr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cmmpr_nonce'] ) ), 'cmmpr_save_pricing_fields' ) ) {
			return self::product_has_woocommerce_sale_price( $product_id );
		}

		if ( isset( $_POST['_sale_price'] ) && self::has_nonempty_sale_price( sanitize_text_field( wp_unslash( $_POST['_sale_price'] ) ) ) ) {
			return true;
		}

		if ( ! empty( $_POST['variable_sale_price'] ) && is_array( $_POST['variable_sale_price'] ) ) {
			foreach ( wp_unslash( $_POST['variable_sale_price'] ) as $sale_price ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via wc_clean below.
				if ( self::has_nonempty_sale_price( wc_clean( $sale_price ) ) ) {
					return true;
				}
			}
		}

		return self::product_has_woocommerce_sale_price( $product_id );
	}

	/**
	 * @param mixed $sale_price Raw sale price value.
	 * @return bool
	 */
	private static function has_nonempty_sale_price( $sale_price ) {
		if ( null === $sale_price || '' === $sale_price ) {
			return false;
		}
		return is_numeric( $sale_price ) && (float) $sale_price >= 0;
	}

	/**
	 * One-shot: set `_cmmpr_promotion_enabled=yes` when thresholds+dates exist and enabled is empty.
	 * Mirrors PRO `maybe_infer_promotion_enabled` for existing LITE installs (F2.1b).
	 *
	 * @return int Number of products updated.
	 */
	public static function infer_promotion_enabled_for_configured_products() {
		if ( get_option( 'cmmpr_infer_enabled_done' ) ) {
			return 0;
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_cmmpr_pricing_thresholds',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$updated = 0;
		foreach ( $query->posts as $product_id ) {
			$product_id = (int) $product_id;
			$enabled    = get_post_meta( $product_id, '_cmmpr_promotion_enabled', true );
			if ( '' !== $enabled && array() !== $enabled && null !== $enabled ) {
				continue;
			}

			$thresholds = get_post_meta( $product_id, '_cmmpr_pricing_thresholds', true );
			$start      = get_post_meta( $product_id, '_cmmpr_promotion_start_date', true );
			$end        = get_post_meta( $product_id, '_cmmpr_promotion_end_date', true );

			if ( empty( $thresholds ) || ! $start || ! $end ) {
				continue;
			}

			update_post_meta( $product_id, '_cmmpr_promotion_enabled', 'yes' );
			$updated++;
		}

		update_option( 'cmmpr_infer_enabled_done', '1', false );
		return $updated;
	}

}
