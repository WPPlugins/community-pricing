<?php
/**
 * Action Scheduler bridge for campaign-end equalization report.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_Scheduler
 */
class CMMPR_Scheduler {

	/**
	 * Init hooks.
	 */
	public function init() {
		add_action( 'cmmpr_process_promotion_end', array( $this, 'trigger_equalization' ), 10, 1 );
	}

	/**
	 * Schedule or reschedule the end-of-promotion processing.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $end_date   Datetime string.
	 */
	public static function schedule_promo_end( $product_id, $end_date ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$timestamp = strtotime( $end_date );
		if ( false === $timestamp || $timestamp < time() ) {
			return;
		}

		as_unschedule_all_actions( 'cmmpr_process_promotion_end', array( 'product_id' => $product_id ) );
		as_schedule_single_action( $timestamp, 'cmmpr_process_promotion_end', array( 'product_id' => $product_id ) );

		CMMPR_Event_Logger::log( $product_id, 'promo_end_scheduled', array( 'date' => $end_date ) );
	}

	/**
	 * Callback triggered by Action Scheduler.
	 *
	 * @param int $product_id Product ID.
	 */
	public function trigger_equalization( $product_id ) {
		if ( ! class_exists( 'CMMPR_Equalization' ) ) {
			require_once CMMPR_PLUGIN_DIR . 'includes/class-cmmpr-equalization.php';
		}

		$manager = new CMMPR_Equalization();
		$manager->record_campaign_equalization( $product_id );
	}
}
