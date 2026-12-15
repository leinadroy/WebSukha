<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans orders with status "JNE - Shipping" and queues an individual tracking
 * check for each via Action Scheduler (so a large number of orders doesn't
 * block a single cron run and retries are handled per-item).
 */
class JNE_Shipment_Cron {

	private static $instance = null;

	const SCAN_HOOK  = 'jne_shipment_check_all_active';
	const ITEM_HOOK  = 'jne_shipment_check_single_order';
	const GROUP      = 'jne-shipment';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( self::SCAN_HOOK, array( $this, 'scan_active_orders' ) );
		add_action( self::ITEM_HOOK, array( $this, 'check_single_order' ), 10, 1 );

		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::SCAN_HOOK, array(), self::GROUP ) ) {
			$this->reschedule();
		}
	}

	public function reschedule() {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		as_unschedule_all_actions( self::SCAN_HOOK, array(), self::GROUP );

		$interval = max( 60, absint( get_option( 'jne_shipment_cron_interval', 300 ) ) );
		as_schedule_recurring_action( time() + 60, $interval, self::SCAN_HOOK, array(), self::GROUP );

		JNE_Shipment_Logger::log( 'debug', 'cron', 'Cron rescheduled with interval ' . $interval . 's' );
	}

	/**
	 * Find all orders currently in "JNE - Shipping" status with an AWB set,
	 * and queue a tracking check for each (idempotent: skips if already queued).
	 */
	public function scan_active_orders() {
		$orders = wc_get_orders(
			array(
				'status'     => array( 'jne-shipping' ),
				'limit'      => -1,
				'return'     => 'ids',
			)
		);

		if ( empty( $orders ) ) {
			JNE_Shipment_Logger::log( 'verbose', 'cron', 'Scan run: no active shipping orders found.' );
			return;
		}

		JNE_Shipment_Logger::log( 'debug', 'cron', 'Scan run: queuing ' . count( $orders ) . ' order(s) for status check.' );

		foreach ( $orders as $order_id ) {
			$awb = get_post_meta( $order_id, '_jne_awb', true );
			if ( empty( $awb ) ) {
				continue;
			}

			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::ITEM_HOOK, array( 'order_id' => $order_id ), self::GROUP ) ) {
				continue; // Already queued, avoid duplicate.
			}

			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::ITEM_HOOK, array( 'order_id' => $order_id ), self::GROUP );
			}
		}
	}

	/**
	 * Queued action: check a single order's tracking status via API.
	 */
	public function check_single_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$awb = $order->get_meta( '_jne_awb' );
		if ( empty( $awb ) ) {
			return;
		}

		$result = JNE_Shipment_Api::track_awb( $awb, $order_id );

		if ( is_wp_error( $result ) ) {
			JNE_Shipment_Logger::log( 'error', 'cron', 'Auto-check gagal untuk order #' . $order_id . ': ' . $result->get_error_message(), array(), $order_id );
			return;
		}

		JNE_Shipment_Order_Meta::apply_tracking_result( $order_id, $result );
	}
}
