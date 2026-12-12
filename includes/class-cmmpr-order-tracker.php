<?php
/**
 * Order Tracking Logic (LITE).
 *
 * HPOS-safe order meta via WC_Order CRUD. Product sales meta stays on product posts.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Order_Tracker
 */
class CMMPR_Order_Tracker {

	/**
	 * Init hooks.
	 */
	public function init() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_order_status_change' ), 10, 4 );
		add_action( 'woocommerce_before_save_order_items', array( $this, 'handle_order_item_changes' ), 10, 2 );

		// HPOS + legacy trash/delete/untrash (parity with PRO tracker).
		add_action( 'woocommerce_before_delete_order', array( $this, 'handle_order_before_delete' ), 10, 2 );
		add_action( 'woocommerce_before_trash_order', array( $this, 'handle_order_before_trash' ), 10, 2 );
		add_action( 'woocommerce_trash_order', array( $this, 'handle_order_trash' ), 10, 1 );
		add_action( 'woocommerce_untrash_order', array( $this, 'handle_order_untrash_hpos' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'handle_order_before_delete_legacy' ), 10, 1 );
		add_action( 'wp_trash_post', array( $this, 'handle_order_trash_legacy' ), 10, 1 );
		add_action( 'untrashed_post', array( $this, 'handle_order_untrash_legacy' ), 10, 1 );

		add_action( 'woocommerce_checkout_order_processed', array( $this, 'record_promo_products_in_order' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'record_promo_products_from_store_api' ), 10, 1 );

		add_action( 'woocommerce_order_fully_refunded', array( $this, 'handle_full_refund' ), 10, 1 );
		add_action( 'woocommerce_order_partially_refunded', array( $this, 'handle_partial_refund' ), 10, 2 );
	}

	/**
	 * Log promotional products when order is created/processed.
	 *
	 * @param int            $order_id Order ID.
	 * @param WC_Order|null  $order    Optional order object.
	 */
	public function record_promo_products_in_order( $order_id, $order = null ) {
		if ( ! $order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			return;
		}

		$promo_tracking = array();
		foreach ( $order->get_items() as $item ) {
			$product_id = $item->get_product_id();
			if ( CMMPR_Core_Functions::is_product_in_promotion( $product_id ) ) {
				$promo_tracking[ $product_id ] = $item->get_quantity();
			}
		}

		$order->update_meta_data( '_cmmpr_promo_products_tracking', $promo_tracking );
		$order->save();
	}

	/**
	 * Store API / Blocks checkout passes WC_Order.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function record_promo_products_from_store_api( $order ) {
		if ( $order instanceof WC_Order ) {
			$this->record_promo_products_in_order( $order->get_id(), $order );
		}
	}

	/**
	 * Order tracking meta.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private function get_promo_tracking( $order ) {
		$tracked = $order->get_meta( '_cmmpr_promo_products_tracking' );
		return is_array( $tracked ) ? $tracked : array();
	}

	/**
	 * Updates the sales count incrementally.
	 *
	 * @param int         $product_id          Product ID.
	 * @param int         $quantity_difference Positive or negative difference.
	 * @param string|null $source              Optional log source.
	 */
	private function update_product_sales_count( $product_id, $quantity_difference, $source = null ) {
		if ( 0 === (int) $quantity_difference ) {
			return;
		}

		$data = CMMPR_Core_Functions::get_product_promotion_data( $product_id );
		if ( null === $data ) {
			return;
		}

		$current_sales = (int) get_post_meta( $product_id, '_cmmpr_current_promotion_sales', true );
		$new_sales     = max( 0, $current_sales + (int) $quantity_difference );

		update_post_meta( $product_id, '_cmmpr_current_promotion_sales', $new_sales );

		$log_payload = array(
			'change'    => (int) $quantity_difference,
			'new_total' => $new_sales,
		);
		if ( null !== $source && '' !== $source ) {
			$log_payload['source'] = $source;
		}

		CMMPR_Event_Logger::log( $product_id, 'sale_update', $log_payload );
	}

	/**
	 * Whether a status slug is eligible for community sales counting.
	 *
	 * @param string $status Status with or without wc- prefix.
	 * @return bool
	 */
	private function is_eligible_counting_status( $status ) {
		$allowed = get_option( 'cmmpr_order_statuses', array( 'wc-processing', 'wc-completed' ) );
		if ( ! is_array( $allowed ) ) {
			$allowed = array( 'wc-processing', 'wc-completed' );
		}

		$normalized_allowed = array_map(
			function ( $s ) {
				return str_replace( 'wc-', '', (string) $s );
			},
			$allowed
		);

		return in_array( str_replace( 'wc-', '', (string) $status ), $normalized_allowed, true );
	}

	/**
	 * Roll back counted promo sales for an order (idempotent via tracking qty > 0).
	 *
	 * @param WC_Order $order  Order object.
	 * @param string   $source Log source key.
	 * @return bool
	 */
	private function rollback_order_sales( $order, $source ) {
		if ( ! $order ) {
			return false;
		}

		$tracked_items = $this->get_promo_tracking( $order );
		if ( empty( $tracked_items ) || ! is_array( $tracked_items ) ) {
			return false;
		}

		$changed = false;
		foreach ( $tracked_items as $product_id => $qty ) {
			$qty = (int) $qty;
			if ( $qty <= 0 ) {
				continue;
			}
			$this->update_product_sales_count( (int) $product_id, -$qty, $source );
			$tracked_items[ $product_id ] = 0;
			$changed                      = true;
		}

		if ( $changed ) {
			$order->update_meta_data( '_cmmpr_promo_products_tracking', $tracked_items );
			$order->save();
		}

		return $changed;
	}

	/**
	 * Restore counted promo sales after untrash when previous status was eligible.
	 *
	 * @param WC_Order $order           Order object.
	 * @param string   $previous_status Status before trash.
	 */
	private function restore_order_sales( $order, $previous_status ) {
		if ( ! $order || ! $this->is_eligible_counting_status( $previous_status ) ) {
			return;
		}

		$this->record_promo_products_in_order( $order->get_id(), $order );
		$order = wc_get_order( $order->get_id() );
		if ( ! $order ) {
			return;
		}

		$tracked_items = $this->get_promo_tracking( $order );
		if ( empty( $tracked_items ) || ! is_array( $tracked_items ) ) {
			return;
		}

		foreach ( $tracked_items as $product_id => $qty ) {
			$qty = (int) $qty;
			if ( $qty > 0 ) {
				$this->update_product_sales_count( (int) $product_id, $qty, 'order_untrashed' );
			}
		}
	}

	/**
	 * Add sales when state changes to eligible, remove when leaving eligible.
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $old_status Old status.
	 * @param string   $new_status New status.
	 * @param WC_Order $order      Order object.
	 */
	public function handle_order_status_change( $order_id, $old_status, $new_status, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		$is_paid_status  = $this->is_eligible_counting_status( $new_status );
		$was_paid_status = $this->is_eligible_counting_status( $old_status );

		$this->record_promo_products_in_order( $order_id, $order );
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$tracked_items = $this->get_promo_tracking( $order );
		if ( ! is_array( $tracked_items ) ) {
			$tracked_items = array();
		}

		if ( empty( $tracked_items ) && ! $is_paid_status ) {
			return;
		}

		if ( $is_paid_status && ! $was_paid_status ) {
			$old_normalized = str_replace( 'wc-', '', (string) $old_status );
			if ( 'trash' !== $old_normalized ) {
				foreach ( $tracked_items as $product_id => $qty ) {
					$qty = (int) $qty;
					if ( $qty > 0 ) {
						$this->update_product_sales_count( (int) $product_id, $qty );
					}
				}
			}
		} elseif ( ! $is_paid_status && $was_paid_status ) {
			if ( 'refunded' === str_replace( 'wc-', '', (string) $new_status ) ) {
				return;
			}
			$this->rollback_order_sales( $order, 'status_cancelled' );
		}
	}

	/**
	 * Handle Full Refunds.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_full_refund( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$this->rollback_order_sales( $order, 'full_refund' );
		}
	}

	/**
	 * Handle Partial Refunds.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public function handle_partial_refund( $order_id, $refund_id ) {
		$refund = wc_get_order( $refund_id );
		$order  = wc_get_order( $order_id );
		if ( ! $refund || ! $order ) {
			return;
		}

		$tracked_items = $this->get_promo_tracking( $order );
		if ( empty( $tracked_items ) || ! is_array( $tracked_items ) ) {
			return;
		}

		$changed = false;
		foreach ( $refund->get_items() as $item ) {
			$product_id        = $item->get_product_id();
			$refunded_quantity = abs( (int) $item->get_quantity() );

			if ( isset( $tracked_items[ $product_id ] ) && (int) $tracked_items[ $product_id ] > 0 && $refunded_quantity > 0 ) {
				$this->update_product_sales_count( (int) $product_id, -$refunded_quantity, 'partial_refund' );
				$tracked_items[ $product_id ] = max( 0, (int) $tracked_items[ $product_id ] - $refunded_quantity );
				$changed                      = true;
			}
		}

		if ( $changed ) {
			$order->update_meta_data( '_cmmpr_promo_products_tracking', $tracked_items );
			$order->save();
		}
	}

	/**
	 * Handle manual quantity item changes in backend order editor.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $items    Items payload.
	 */
	public function handle_order_item_changes( $order_id, $items ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$is_paid_status = $this->is_eligible_counting_status( $order->get_status() );
		$promo_tracking = $this->get_promo_tracking( $order );
		if ( ! is_array( $promo_tracking ) ) {
			$promo_tracking = array();
		}

		foreach ( $items as $item ) {
			$product_id       = is_object( $item ) ? $item->get_product_id() : ( isset( $item['product_id'] ) ? (int) $item['product_id'] : 0 );
			$current_quantity = is_object( $item ) ? (int) $item->get_quantity() : ( isset( $item['qty'] ) ? (int) $item['qty'] : 0 );

			if ( ! $product_id ) {
				continue;
			}

			if ( CMMPR_Core_Functions::is_product_in_promotion( $product_id ) ) {
				if ( isset( $promo_tracking[ $product_id ] ) ) {
					$previous_quantity = (int) $promo_tracking[ $product_id ];
					if ( $current_quantity !== $previous_quantity ) {
						$difference = $current_quantity - $previous_quantity;
						if ( $is_paid_status ) {
							$this->update_product_sales_count( $product_id, $difference, 'order_item_edit' );
						}
						$promo_tracking[ $product_id ] = $current_quantity;
					}
				} else {
					if ( $is_paid_status ) {
						$this->update_product_sales_count( $product_id, $current_quantity, 'order_item_edit' );
					}
					$promo_tracking[ $product_id ] = $current_quantity;
				}
			} elseif ( isset( $promo_tracking[ $product_id ] ) ) {
				if ( $is_paid_status ) {
					$this->update_product_sales_count( $product_id, -1 * (int) $promo_tracking[ $product_id ], 'order_item_edit' );
				}
				unset( $promo_tracking[ $product_id ] );
			}
		}

		$order->update_meta_data( '_cmmpr_promo_products_tracking', $promo_tracking );
		$order->save();
	}

	/**
	 * HPOS: permanent delete (before row removal).
	 *
	 * @param int            $order_id Order ID.
	 * @param WC_Order|mixed $order    Order instance.
	 */
	public function handle_order_before_delete( $order_id, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			$this->rollback_order_sales( $order, 'order_deleted' );
		}
	}

	/**
	 * HPOS: trash (before status change).
	 *
	 * @param int            $order_id Order ID.
	 * @param WC_Order|mixed $order    Order instance.
	 */
	public function handle_order_before_trash( $order_id, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			$this->rollback_order_sales( $order, 'order_trashed' );
		}
	}

	/**
	 * HPOS: trash (after) — idempotent second hook.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_order_trash( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$this->rollback_order_sales( $order, 'order_trashed' );
		}
	}

	/**
	 * HPOS: restore from trash.
	 *
	 * @param int    $order_id        Order ID.
	 * @param string $previous_status Status before trash.
	 */
	public function handle_order_untrash_hpos( $order_id, $previous_status ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$this->restore_order_sales( $order, $previous_status );
		}
	}

	/**
	 * Legacy CPT: before permanent delete.
	 *
	 * @param int $post_id Post ID.
	 */
	public function handle_order_before_delete_legacy( $post_id ) {
		if ( 'shop_order' !== get_post_type( $post_id ) ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order ) {
			$this->rollback_order_sales( $order, 'order_deleted' );
		}
	}

	/**
	 * Legacy CPT: trash.
	 *
	 * @param int $post_id Post ID.
	 */
	public function handle_order_trash_legacy( $post_id ) {
		if ( 'shop_order' !== get_post_type( $post_id ) ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order ) {
			$this->rollback_order_sales( $order, 'order_trashed' );
		}
	}

	/**
	 * Legacy CPT: untrash.
	 *
	 * @param int $post_id Post ID.
	 */
	public function handle_order_untrash_legacy( $post_id ) {
		if ( 'shop_order' !== get_post_type( $post_id ) ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order ) {
			$this->restore_order_sales( $order, $order->get_status() );
		}
	}
}
