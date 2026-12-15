<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JNE_Shipment_Install {

	public static function install() {
		self::create_tables();
		self::create_default_options();

		require_once JNE_SHIPMENT_PATH . 'includes/class-jne-region-data.php';
		JNE_Shipment_Region_Data::create_tables();
		JNE_Shipment_Region_Data::maybe_import();

		if ( ! wp_next_scheduled( 'jne_shipment_check_all_active' ) && function_exists( 'as_schedule_recurring_action' ) ) {
			as_schedule_recurring_action( time() + 60, 5 * MINUTE_IN_SECONDS, 'jne_shipment_check_all_active', array(), 'jne-shipment' );
		}

		update_option( 'jne_shipment_version', JNE_SHIPMENT_VERSION );
	}

	public static function create_tables() {
		global $wpdb;

		$table           = $wpdb->prefix . 'jne_shipment_logs';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NULL,
			level VARCHAR(20) NOT NULL DEFAULT 'info',
			source VARCHAR(50) NOT NULL DEFAULT 'general',
			message TEXT NOT NULL,
			context LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY level (level),
			KEY source (source),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	public static function create_default_options() {
		$defaults = array(
			'jne_shipment_env'          => 'sandbox',
			'jne_shipment_sandbox_url'  => 'https://apiv2.jne.co.id:10202',
			'jne_shipment_live_url'     => 'https://apiv2.jne.co.id:10205',
			'jne_shipment_pickup_sandbox_url' => 'https://apiv2.jne.co.id:10202/pickupcashless',
			'jne_shipment_pickup_live_url'    => 'https://apiv2.jne.co.id:10206/pickupcashless',
			'jne_shipment_username'    => '',
			'jne_shipment_api_key'     => '',
			'jne_shipment_origin_code' => '',
			'jne_shipment_log_level'   => 'error',
			'jne_shipment_cron_interval' => 300,
			'jne_shipment_log_retention_days' => 30,
			'jne_shipment_auto_awb_statuses' => array(),
		);

		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( $key, false ) ) {
				add_option( $key, $value );
			}
		}
	}
}
