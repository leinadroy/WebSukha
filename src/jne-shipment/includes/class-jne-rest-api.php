<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API namespace: jne-shipment/v1
 *
 * GET  /tariff?from=&thru=&weight=          -> public tariff check
 * GET  /track/{awb}                          -> public tracking by AWB
 * GET  /orders/{order_id}/tracking           -> tracking for a specific order (owner or admin)
 * POST /orders/{order_id}/destination        -> set destination code for order (owner or admin)
 */
class JNE_Shipment_Rest_Api {

	private static $instance = null;
	const NAMESPACE_ = 'jne-shipment/v1';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_,
			'/tariff',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_tariff' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'from'   => array( 'required' => true, 'type' => 'string' ),
					'thru'   => array( 'required' => true, 'type' => 'string' ),
					'weight' => array( 'required' => true, 'type' => 'number' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/track/(?P<awb>[a-zA-Z0-9]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_tracking' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/orders/(?P<order_id>\d+)/tracking',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_order_tracking' ),
				'permission_callback' => array( $this, 'check_order_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/orders/(?P<order_id>\d+)/destination',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_order_destination' ),
				'permission_callback' => array( $this, 'check_order_permission' ),
				'args'                => array(
					'destination_code' => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);
	}

	public function check_order_permission( $request ) {
		$order_id = absint( $request['order_id'] );
		$order    = wc_get_order( $order_id );

		if ( ! $order ) {
			return new WP_Error( 'jne_order_not_found', __( 'Order tidak ditemukan.', 'jne-shipment' ), array( 'status' => 404 ) );
		}

		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		if ( is_user_logged_in() && $order->get_customer_id() === get_current_user_id() ) {
			return true;
		}

		return new WP_Error( 'jne_forbidden', __( 'Anda tidak memiliki akses ke order ini.', 'jne-shipment' ), array( 'status' => 403 ) );
	}

	public function get_tariff( $request ) {
		$from   = sanitize_text_field( $request['from'] );
		$thru   = sanitize_text_field( $request['thru'] );
		$weight = floatval( $request['weight'] );

		$result = JNE_Shipment_Api::check_tariff( $from, $thru, $weight );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'prices' => $result ) );
	}

	public function get_tracking( $request ) {
		$awb    = sanitize_text_field( $request['awb'] );
		$result = JNE_Shipment_Api::track_awb( $awb );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		return rest_ensure_response( $result );
	}

	public function get_order_tracking( $request ) {
		$order_id = absint( $request['order_id'] );
		$order    = wc_get_order( $order_id );

		return rest_ensure_response(
			array(
				'awb'     => $order->get_meta( '_jne_awb' ),
				'status'  => $order->get_meta( '_jne_status' ),
				'desc'    => $order->get_meta( '_jne_last_status_desc' ),
				'history' => $order->get_meta( '_jne_tracking_history' ),
			)
		);
	}

	public function set_order_destination( $request ) {
		$order_id = absint( $request['order_id'] );
		JNE_Shipment_Order_Meta::save_shipping_meta(
			$order_id,
			array( 'destination_code' => sanitize_text_field( $request['destination_code'] ) )
		);
		return rest_ensure_response( array( 'success' => true ) );
	}
}
