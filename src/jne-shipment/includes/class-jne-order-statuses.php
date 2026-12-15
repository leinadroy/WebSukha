<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JNE_Shipment_Order_Statuses {

	private static $instance = null;

	const STATUS_SHIPPING  = 'wc-jne-shipping';
	const STATUS_DELIVERED = 'wc-jne-delivered';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_statuses' ) );
		add_filter( 'wc_order_statuses', array( $this, 'register_status_labels' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( $this, 'add_to_reports' ) );
	}

	public function register_statuses() {
		register_post_status(
			self::STATUS_SHIPPING,
			array(
				'label'                     => _x( 'JNE - Shipping', 'Order status', 'jne-shipment' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'JNE - Shipping <span class="count">(%s)</span>', 'JNE - Shipping <span class="count">(%s)</span>', 'jne-shipment' ),
			)
		);

		register_post_status(
			self::STATUS_DELIVERED,
			array(
				'label'                     => _x( 'JNE - Delivered', 'Order status', 'jne-shipment' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'JNE - Delivered <span class="count">(%s)</span>', 'JNE - Delivered <span class="count">(%s)</span>', 'jne-shipment' ),
			)
		);
	}

	public function register_status_labels( $order_statuses ) {
		$new_statuses = array();

		foreach ( $order_statuses as $key => $label ) {
			$new_statuses[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$new_statuses[ self::STATUS_SHIPPING ]  = _x( 'JNE - Shipping', 'Order status', 'jne-shipment' );
				$new_statuses[ self::STATUS_DELIVERED ] = _x( 'JNE - Delivered', 'Order status', 'jne-shipment' );
			}
		}

		if ( ! isset( $new_statuses[ self::STATUS_SHIPPING ] ) ) {
			$new_statuses[ self::STATUS_SHIPPING ]  = _x( 'JNE - Shipping', 'Order status', 'jne-shipment' );
			$new_statuses[ self::STATUS_DELIVERED ] = _x( 'JNE - Delivered', 'Order status', 'jne-shipment' );
		}

		return $new_statuses;
	}

	public function add_to_reports( $statuses ) {
		$statuses[] = 'jne-shipping';
		$statuses[] = 'jne-delivered';
		return $statuses;
	}
}
