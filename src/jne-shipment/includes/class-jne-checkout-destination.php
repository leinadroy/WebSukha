<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the JNE destination tariff_code from the customer's checkout
 * address (province/city/postcode) against the jne_destinations table, and
 * stores the resolved (or customer-picked) code into the WC session so the
 * JNE_Shipment_Shipping_Method can use it (see resolve_destination_code()).
 */
class JNE_Shipment_Checkout_Destination {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_routes() {
		register_rest_route(
			'jne-shipment/v1',
			'/resolve-destination',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'resolve_destination' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'province' => array( 'required' => false, 'type' => 'string' ),
					'city'     => array( 'required' => false, 'type' => 'string' ),
					'postcode' => array( 'required' => false, 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			'jne-shipment/v1',
			'/checkout-destination',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_checkout_destination' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'tariff_code' => array( 'required' => true, 'type' => 'string' ),
				),
			)
		);
	}

	public function resolve_destination( $request ) {
		$province = sanitize_text_field( $request->get_param( 'province' ) );
		$city     = sanitize_text_field( $request->get_param( 'city' ) );
		$postcode = sanitize_text_field( $request->get_param( 'postcode' ) );

		if ( empty( $city ) && empty( $postcode ) ) {
			return rest_ensure_response(
				array(
					'resolved'   => false,
					'candidates' => array(),
				)
			);
		}

		$result = JNE_Shipment_Region_Data::resolve_candidates( $province, $city, $postcode );
		return rest_ensure_response( $result );
	}

	public function set_checkout_destination( $request ) {
		$tariff_code = sanitize_text_field( $request->get_param( 'tariff_code' ) );

		if ( empty( $tariff_code ) ) {
			return new WP_Error( 'jne_missing_code', __( 'Kode tujuan wajib diisi.', 'jne-shipment' ), array( 'status' => 400 ) );
		}

		if ( ! WC()->session ) {
			wc_load_cart();
		}
		if ( WC()->session ) {
			WC()->session->set( 'jne_destination_code', $tariff_code );
		}

		return rest_ensure_response( array( 'success' => true, 'tariff_code' => $tariff_code ) );
	}

	public function enqueue_assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_enqueue_script( 'jne-checkout-destination', JNE_SHIPMENT_URL . 'public/js/checkout-destination.js', array( 'jquery', 'wc-checkout' ), JNE_SHIPMENT_VERSION, true );
		wp_localize_script(
			'jne-checkout-destination',
			'JNECheckoutDestination',
			array(
				'rest_url' => esc_url_raw( rest_url( 'jne-shipment/v1' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => array(
					'choose_label' => __( 'Pilih kecamatan/kelurahan tujuan pengiriman JNE:', 'jne-shipment' ),
					'placeholder'  => __( '-- Pilih lokasi tujuan --', 'jne-shipment' ),
					'resolved'     => __( 'Lokasi tujuan JNE terdeteksi otomatis.', 'jne-shipment' ),
				),
			)
		);
	}
}
