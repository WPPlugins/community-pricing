<?php
/**
 * Platform-agnostic Event Logger.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Event_Logger
 */
class CMMPR_Event_Logger {

	/**
	 * Log an event to the database.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $type       Event type (e.g., 'sale', 'threshold_reached', 'manual_update').
	 * @param array  $data       Extra data related to the event.
	 * @return bool
	 */
	public static function log( $product_id, $type, $data = array() ) {
		global $wpdb;

		if ( ! class_exists( 'CMMPR_DB' ) ) {
			require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-db.php';
		}

		$table_name = CMMPR_DB::get_log_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom campaign log table (not posts/options).
		$result = $wpdb->insert(
			$table_name,
			array(
				'product_id' => absint( $product_id ),
				'event_type' => $type,
				'event_data' => wp_json_encode( $data ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Get events for a specific product.
	 *
	 * @param int $product_id Product ID.
	 * @param int $limit      Max events to return.
	 * @return array
	 */
	public static function get_events( $product_id = 0, $limit = 50 ) {
		global $wpdb;

		$product_id = absint( $product_id );
		$limit      = absint( $limit );
		if ( $limit < 1 ) {
			$limit = 50;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom log table; admin read of fresh rows.
		if ( $product_id > 0 ) {
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, product_id, event_type, event_data, created_at FROM {$wpdb->prefix}cmmpr_promotion_log WHERE product_id = %d ORDER BY created_at DESC LIMIT %d",
					$product_id,
					$limit
				),
				ARRAY_A
			);
		} else {
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, product_id, event_type, event_data, created_at FROM {$wpdb->prefix}cmmpr_promotion_log ORDER BY created_at DESC LIMIT %d",
					$limit
				),
				ARRAY_A
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( empty( $results ) || ! is_array( $results ) ) {
			return array();
		}

		foreach ( $results as &$row ) {
			$row['event_data'] = json_decode( $row['event_data'], true );
		}

		return $results;
	}

	/**
	 * Whether an event is internal/test-only (hidden from merchant Campaign log UI).
	 *
	 * @param string $type Event type.
	 * @return bool
	 */
	public static function is_internal_event( $type ) {
		$type = (string) $type;
		return 0 === strpos( $type, 'smoke_' );
	}

	/**
	 * Human label for a known event type (LITE-minimal — not PRO Global Log legend).
	 *
	 * @param string $type Event type.
	 * @return string
	 */
	public static function format_event_label( $type ) {
		$type   = (string) $type;
		$labels = array(
			'sale_update'                      => __( 'Sales counter updated', 'community-pricing' ),
			'promo_end_scheduled'              => __( 'Campaign end scheduled', 'community-pricing' ),
			'promo_sale_price_conflict_blocked'=> __( 'Enable blocked (sale price conflict)', 'community-pricing' ),
			'equalization_skipped'             => __( 'Equalization skipped', 'community-pricing' ),
			'equalization_recorded'            => __( 'Equalization recorded', 'community-pricing' ),
			'equalization_batch_completed'     => __( 'Equalization batch finished', 'community-pricing' ),
		);

		if ( isset( $labels[ $type ] ) ) {
			return $labels[ $type ];
		}

		return __( 'Campaign event', 'community-pricing' );
	}

	/**
	 * Human details for known payloads; key=value fallback for unknowns.
	 *
	 * @param string $type Event type.
	 * @param mixed  $data Event data (array preferred).
	 * @return string
	 */
	public static function format_event_details( $type, $data ) {
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$type = (string) $type;

		switch ( $type ) {
			case 'sale_update':
				$change = isset( $data['change'] ) ? (int) $data['change'] : 0;
				$total  = isset( $data['new_total'] ) ? (int) $data['new_total'] : 0;
				$sign   = $change > 0 ? '+' : '';
				$line   = sprintf(
					/* translators: 1: signed change, 2: new total */
					__( '%1$s%2$d → total %3$d', 'community-pricing' ),
					$sign,
					$change,
					$total
				);
				if ( ! empty( $data['source'] ) ) {
					$line .= ' (' . self::format_event_source( (string) $data['source'] ) . ')';
				}
				return $line;

			case 'promo_end_scheduled':
				if ( ! empty( $data['date'] ) ) {
					return sprintf(
						/* translators: %s: datetime */
						__( 'Ends: %s', 'community-pricing' ),
						(string) $data['date']
					);
				}
				break;

			case 'promo_sale_price_conflict_blocked':
				return __( 'WooCommerce sale price is set — community promo cannot be enabled.', 'community-pricing' );

			case 'equalization_skipped':
				if ( ! empty( $data['reason'] ) ) {
					return (string) $data['reason'];
				}
				break;

			case 'equalization_recorded':
				$parts = array();
				if ( isset( $data['order_id'] ) ) {
					$parts[] = sprintf(
						/* translators: %d: order ID */
						__( 'Order #%d', 'community-pricing' ),
						(int) $data['order_id']
					);
				}
				if ( isset( $data['amount'] ) ) {
					$parts[] = wc_price( (float) $data['amount'] );
				}
				if ( ! empty( $parts ) ) {
					return implode( ' · ', $parts );
				}
				break;

			case 'equalization_batch_completed':
				$parts = array();
				if ( isset( $data['success'] ) ) {
					$parts[] = sprintf(
						/* translators: %d: count */
						__( '%d recorded', 'community-pricing' ),
						(int) $data['success']
					);
				}
				if ( isset( $data['failed'] ) && (int) $data['failed'] > 0 ) {
					$parts[] = sprintf(
						/* translators: %d: count */
						__( '%d failed', 'community-pricing' ),
						(int) $data['failed']
					);
				}
				if ( isset( $data['final_price'] ) ) {
					$parts[] = sprintf(
						/* translators: %s: price HTML */
						__( 'Final price: %s', 'community-pricing' ),
						wp_strip_all_tags( wc_price( (float) $data['final_price'] ) )
					);
				}
				if ( ! empty( $parts ) ) {
					return implode( ' · ', $parts );
				}
				break;
		}

		return self::format_event_details_fallback( $data );
	}

	/**
	 * Short label for sale_update source codes.
	 *
	 * @param string $source Source slug.
	 * @return string
	 */
	public static function format_event_source( $source ) {
		$map = array(
			'order_trashed'   => __( 'order trashed', 'community-pricing' ),
			'order_untrashed' => __( 'order restored', 'community-pricing' ),
			'order_deleted'   => __( 'order deleted', 'community-pricing' ),
		);
		return isset( $map[ $source ] ) ? $map[ $source ] : str_replace( '_', ' ', $source );
	}

	/**
	 * Compact key=value fallback (no raw JSON dump).
	 *
	 * @param array $data Event data.
	 * @return string
	 */
	private static function format_event_details_fallback( array $data ) {
		if ( empty( $data ) ) {
			return '—';
		}
		$bits = array();
		foreach ( $data as $key => $value ) {
			if ( is_scalar( $value ) || null === $value ) {
				$bits[] = $key . '=' . (string) $value;
			} else {
				$bits[] = $key . '=' . wp_json_encode( $value );
			}
		}
		return implode( ', ', $bits );
	}
}
