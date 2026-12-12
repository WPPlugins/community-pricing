<?php
/**
 * Database Handler for PRO version.
 *
 * @package CommunityPricing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CMMPR_DB
 */
class CMMPR_DB {

	/**
	 * Get the log table name.
	 *
	 * @return string
	 */
	public static function get_log_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'cmmpr_promotion_log';
	}

	/**
	 * Create or update the database table.
	 */
	public static function init_table() {
		global $wpdb;
		$table_name = self::get_log_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			product_id bigint(20) NOT NULL,
			event_type varchar(50) NOT NULL,
			event_data text NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY event_type (event_type)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
