<?php
/**
 * Community Pricing engine — platform-agnostic pricing core.
 *
 * This class contains ZERO dependencies on WordPress, WooCommerce or any
 * other platform-specific API. Every method works with plain PHP primitives
 * (float, int, array, string) so the same logic can be reused verbatim in
 * PrestaShop modules, Shopify apps, or any future SaaS connector.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Engine
 *
 * Stateless calculation engine. Instantiate or call statically — no state is
 * stored, every method is a pure function.
 */
class CMMPR_Engine {

	/**
	 * Calculate the discounted price given raw promotion data.
	 *
	 * Platform-agnostic: no WP/WC calls anywhere in this method.
	 *
	 * @param float $regular_price  The product's original/regular price.
	 * @param int   $total_sales    Total units sold during the promotion so far.
	 * @param array $thresholds     Array of thresholds, sorted descending by quantity.
	 *                              Expected format per threshold: ['quantity' => int, 'value' => float, 'type' => string]
	 * @return float The new price, or the original price if no threshold applies.
	 */
	public static function apply_discount( $regular_price, $total_sales, array $thresholds ) {
		$regular_price = (float) $regular_price;
		$total_sales   = (int) $total_sales;
		$thresholds    = self::lite_thresholds( $thresholds );

		if ( $regular_price <= 0 || empty( $thresholds ) ) {
			return $regular_price;
		}

		$threshold = $thresholds[0];
		$qty       = (int) $threshold['quantity'];
		$value     = (float) $threshold['discount'];

		if ( $total_sales < $qty ) {
			return $regular_price;
		}

		$new_price = self::calculate_percentage_price( $regular_price, $value );
		return ( $new_price > 0 && $new_price < $regular_price ) ? $new_price : $regular_price;
	}

	/**
	 * This plugin supports one percentage threshold only.
	 *
	 * @param array $thresholds Raw threshold list.
	 * @return array Zero or one threshold with type percentage.
	 */
	public static function lite_thresholds( array $thresholds ) {
		if ( empty( $thresholds ) ) {
			return array();
		}

		$chosen = null;
		foreach ( $thresholds as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$type = isset( $row['type'] ) ? (string) $row['type'] : 'percentage';
			if ( 'percentage' !== $type && '' !== $type ) {
				continue;
			}
			$qty = isset( $row['quantity'] ) ? (int) $row['quantity'] : 0;
			if ( $qty <= 0 ) {
				continue;
			}
			$chosen = array(
				'quantity' => $qty,
				'discount' => isset( $row['discount'] ) ? (float) $row['discount'] : 0,
				'type'     => 'percentage',
			);
			break;
		}

		return $chosen ? array( $chosen ) : array();
	}

	/**
	 * Percentage discount only.
	 *
	 * @param float $regular_price Base price.
	 * @param float $value         Percent 0–100.
	 * @return float
	 */
	private static function calculate_percentage_price( $regular_price, $value ) {
		$discount_pct = (float) $value;
		if ( $discount_pct <= 0 ) {
			return $regular_price;
		}
		if ( $discount_pct > 100 ) {
			$discount_pct = 100;
		}
		return $regular_price * ( 1 - ( $discount_pct / 100 ) );
	}

	/**
	 * Validate that a list of thresholds is logical.
	 * - Quantities must be strictly increasing.
	 * - Resulting prices must be strictly decreasing.
	 *
	 * @param float $regular_price The product regular price.
	 * @param array $thresholds    The unsorted input thresholds.
	 * @return array {
	 *   @type bool  $valid   Whether the thresholds are logical.
	 *   @type string $error   Error message if invalid.
	 * }
	 */
	public static function validate_threshold_congruity( $regular_price, array $thresholds ) {
		$thresholds = self::lite_thresholds( $thresholds );
		if ( empty( $thresholds ) ) {
			return array( 'valid' => true, 'error' => '' );
		}

		$t     = $thresholds[0];
		$qty   = (int) $t['quantity'];
		$value = (float) $t['discount'];
		$price = self::calculate_percentage_price( (float) $regular_price, $value );

		if ( $qty <= 0 ) {
			return array(
				'valid' => false,
				'error' => 'Quantity must be greater than zero.',
			);
		}

		if ( $price >= (float) $regular_price ) {
			return array(
				'valid' => false,
				'error' => 'The resulting price must be lower than the regular price.',
			);
		}

		if ( $price <= 0 ) {
			return array(
				'valid' => false,
				'error' => 'The discount cannot reduce the product price to zero.',
			);
		}

		return array( 'valid' => true, 'error' => '' );
	}

	/**
	 * Resolve the full promotion state for a product as a plain-PHP array.
	 *
	 * @param float  $regular_price  Regular price.
	 * @param int    $total_sales    Units sold so far in the promotion.
	 * @param array  $thresholds     Sorted descending by quantity.
	 * @param string $start_date     ISO-8601 promo start datetime ("Y-m-d H:i:s").
	 * @param string $end_date       ISO-8601 promo end datetime ("Y-m-d H:i:s").
	 * @param string $current_time   Current datetime string for comparison.
	 * @return array
	 */
	public static function resolve_promotion_state(
		$regular_price,
		$total_sales,
		array $thresholds,
		$start_date,
		$end_date,
		$current_time
	) {
		$state = array(
			'is_active'         => false,
			'current_price'     => (float) $regular_price,
			'active_threshold'  => null,
			'next_threshold'    => null,
			'active_discount'   => 0,
			'next_discount'     => null,
			'next_qty'          => null,
			'units_missing'     => 0,
			'progress_pct'      => 0.0,
			'start_date'        => $start_date,
			'end_date'          => $end_date,
			'total_sales'       => (int) $total_sales,
		);

		// Check date range.
		if ( empty( $start_date ) || empty( $end_date ) ) {
			return $state;
		}
		if ( $current_time < $start_date || $current_time > $end_date ) {
			return $state;
		}

		$state['is_active'] = true;

		$thresholds = self::lite_thresholds( $thresholds );
		if ( empty( $thresholds ) ) {
			return $state;
		}

		$total_sales   = (int) $total_sales;
		$regular_price = (float) $regular_price;
		$threshold     = $thresholds[0];
		$qty           = (int) $threshold['quantity'];

		$active_t = null;
		$next_t   = null;
		if ( $total_sales >= $qty ) {
			$active_t = $threshold;
		} else {
			$next_t = $threshold;
		}

		$state['active_threshold'] = $active_t;
		$state['next_threshold']   = $next_t;
		$state['current_price']    = self::apply_discount( $regular_price, $total_sales, $thresholds );
		$state['active_discount']  = $active_t ? (float) $active_t['discount'] : 0;
		$state['next_discount']    = $next_t ? (float) $next_t['discount'] : null;
		$state['next_qty']         = $next_t ? (int) $next_t['quantity'] : null;

		// Progress toward next threshold.
		if ( null !== $next_t ) {
			$next_qty                = (int) $next_t['quantity'];
			$prev_qty                = $active_t ? (int) $active_t['quantity'] : 0;
			$band_size               = $next_qty - $prev_qty;
			$progress_in_band        = $total_sales - $prev_qty;
			$state['units_missing']  = max( 0, $next_qty - $total_sales );
			$state['progress_pct']   = ( $band_size > 0 )
				? min( 100.0, round( ( $progress_in_band / $band_size ) * 100, 1 ) )
				: 100.0;
		} else {
			$state['units_missing'] = 0;
			$state['progress_pct']  = 100.0;
		}

		return $state;
	}

	/**
	 * Sort thresholds array descending by quantity (highest first).
	 *
	 * @param array $thresholds Raw unsorted thresholds.
	 * @return array
	 */
	public static function sort_thresholds( array $thresholds ) {
		usort( $thresholds, function ( $a, $b ) {
			return (int) $b['quantity'] - (int) $a['quantity'];
		} );
		return $thresholds;
	}

	/**
	 * Community promos cannot run while a WooCommerce sale price is set on the product.
	 *
	 * @param bool $has_sale_price Whether a WC sale price is present.
	 * @return array{valid:bool,error:string}
	 */
	public static function validate_promotion_sale_price_exclusivity( $has_sale_price ) {
		if ( $has_sale_price ) {
			return array(
				'valid' => false,
				'error' => __( 'Community Pricing cannot be enabled while a WooCommerce Sale price is set on this product. Remove the Sale price from the General tab — the community promotion already manages the discount for this item.', 'community-pricing' ),
			);
		}

		return array(
			'valid' => true,
			'error' => '',
		);
	}
}
