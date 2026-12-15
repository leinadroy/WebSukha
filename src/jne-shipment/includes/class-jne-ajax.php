<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JNE_Shipment_Ajax {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_jne_shipment_test_connection', array( $this, 'test_connection' ) );
		add_action( 'wp_ajax_jne_shipment_save_meta', array( $this, 'save_meta' ) );
		add_action( 'wp_ajax_jne_shipment_save_awb', array( $this, 'save_awb' ) );
		add_action( 'wp_ajax_jne_shipment_generate_awb', array( $this, 'generate_awb' ) );
		add_action( 'wp_ajax_jne_shipment_track_now', array( $this, 'track_now' ) );
		add_action( 'wp_ajax_jne_shipment_order_action', array( $this, 'order_action' ) );
		add_action( 'wp_ajax_jne_shipment_check_tariff_admin', array( $this, 'check_tariff_admin' ) );
		add_action( 'wp_ajax_jne_shipment_search_region', array( $this, 'search_region' ) );
		add_action( 'wp_ajax_jne_shipment_reimport_region_data', array( $this, 'reimport_region_data' ) );
		add_action( 'wp_ajax_jne_shipment_resolve_order_destination', array( $this, 'resolve_order_destination' ) );
		add_action( 'wp_ajax_jne_shipment_check_tariff_for_order', array( $this, 'check_tariff_for_order' ) );
		add_action( 'wp_ajax_jne_shipment_preview_shipment', array( $this, 'preview_shipment' ) );
	}

	/**
	 * Summary of what will be sent to JNE for an order (used by the "Kirim
	 * JNE" button in the order list to confirm before creating the AWB).
	 */
	public function preview_shipment() {
		$this->verify();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order tidak ditemukan.', 'jne-shipment' ) ) );
		}
		if ( $order->get_meta( '_jne_awb' ) ) {
			wp_send_json_error( array( 'message' => __( 'Order ini sudah punya resi JNE: ', 'jne-shipment' ) . $order->get_meta( '_jne_awb' ) ) );
		}

		$data = JNE_Shipment_Order_Data::get_shipment_data( $order );
		if ( empty( $data['destination_code'] ) && ! empty( $data['destination_candidates'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Alamat order cocok dengan beberapa kecamatan JNE. Buka order dan pilih Kode Tujuan terlebih dahulu.', 'jne-shipment' ) ) );
		}

		$payload = JNE_Shipment_Order_Data::build_pickup_payload( $order, $data );
		if ( is_wp_error( $payload ) ) {
			wp_send_json_error( array( 'message' => $payload->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'order_number' => $order->get_order_number(),
				'receiver'     => $payload['RECEIVER_NAME'],
				'city'         => $payload['RECEIVER_CITY'],
				'destination'  => $payload['DESTINATION_CODE'],
				'service'      => $payload['SERVICE_CODE'],
				'weight'       => $payload['WEIGHT'],
			)
		);
	}

	private function verify( $capability = 'manage_woocommerce' ) {
		check_ajax_referer( 'jne_shipment_admin', 'nonce' );
		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'Anda tidak memiliki izin.', 'jne-shipment' ) ), 403 );
		}
	}

	public function test_connection() {
		$this->verify();
		$origin = isset( $_POST['origin'] ) ? sanitize_text_field( wp_unslash( $_POST['origin'] ) ) : '';
		if ( empty( $origin ) ) {
			wp_send_json_error( array( 'message' => __( 'Isi Origin Code terlebih dahulu.', 'jne-shipment' ) ) );
		}
		$result = JNE_Shipment_Api::test_connection( $origin, $origin, 1 );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Koneksi berhasil! Kredensial & URL valid.', 'jne-shipment' ) ) );
	}

	public function save_meta() {
		$this->verify();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( array( 'message' => __( 'Order tidak valid.', 'jne-shipment' ) ) );
		}
		JNE_Shipment_Order_Meta::save_shipping_meta(
			$order_id,
			array(
				'destination_code' => sanitize_text_field( wp_unslash( $_POST['destination_code'] ?? '' ) ),
				'service_code'     => sanitize_text_field( wp_unslash( $_POST['service_code'] ?? '' ) ),
				'weight'           => wp_unslash( $_POST['weight'] ?? 0 ),
			)
		);
		wp_send_json_success( array( 'message' => __( 'Data JNE order tersimpan.', 'jne-shipment' ) ) );
	}

	public function save_awb() {
		$this->verify();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$awb      = isset( $_POST['awb'] ) ? sanitize_text_field( wp_unslash( $_POST['awb'] ) ) : '';
		if ( ! $order_id || empty( $awb ) ) {
			wp_send_json_error( array( 'message' => __( 'Nomor AWB wajib diisi.', 'jne-shipment' ) ) );
		}
		JNE_Shipment_Order_Meta::save_awb( $order_id, $awb );
		wp_send_json_success( array( 'message' => __( 'AWB tersimpan.', 'jne-shipment' ), 'awb' => $awb ) );
	}

	public function generate_awb() {
		$this->verify();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		$result = JNE_Shipment_Order_Meta::generate_awb_for_order( $order_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'AWB berhasil digenerate.', 'jne-shipment' ), 'awb' => $result ) );
	}

	public function track_now() {
		$this->verify();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order tidak ditemukan.', 'jne-shipment' ) ) );
		}
		$awb = $order->get_meta( '_jne_awb' );
		if ( empty( $awb ) ) {
			wp_send_json_error( array( 'message' => __( 'AWB belum diisi.', 'jne-shipment' ) ) );
		}

		$result = JNE_Shipment_Api::track_awb( $awb, $order_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		JNE_Shipment_Order_Meta::apply_tracking_result( $order_id, $result );

		wp_send_json_success(
			array(
				'message' => __( 'Status tracking diperbarui.', 'jne-shipment' ),
				'status'  => $order->get_meta( '_jne_status' ),
				'desc'    => $order->get_meta( '_jne_last_status_desc' ),
				'history' => $order->get_meta( '_jne_tracking_history' ),
			)
		);
	}

	/**
	 * Used from the "Shipment List" admin page: cancel / finish / view actions.
	 */
	public function order_action() {
		$this->verify();
		$order_id   = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$action_key = isset( $_POST['jne_action'] ) ? sanitize_key( $_POST['jne_action'] ) : '';
		$order      = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order tidak ditemukan.', 'jne-shipment' ) ) );
		}

		switch ( $action_key ) {
			case 'cancel':
				$status = $order->get_meta( '_jne_status' );
				if ( in_array( strtoupper( (string) $status ), array( 'ON PROCESS', 'ON TRANSIT', 'DELIVERED' ), true ) ) {
					wp_send_json_error( array( 'message' => __( 'Order sedang dalam pengiriman aktif, tidak dapat dibatalkan.', 'jne-shipment' ) ) );
				}
				$order->update_status( 'cancelled', __( 'Dibatalkan manual via JNE Shipment List.', 'jne-shipment' ) );
				JNE_Shipment_Logger::log( 'minimal', 'general', 'Order dibatalkan manual.', array(), $order_id );
				wp_send_json_success( array( 'message' => __( 'Order dibatalkan.', 'jne-shipment' ) ) );
				break;

			case 'finish':
				$order->update_status( 'jne-delivered', __( 'Ditandai selesai manual via JNE Shipment List.', 'jne-shipment' ) );
				JNE_Shipment_Logger::log( 'minimal', 'general', 'Order ditandai selesai manual.', array(), $order_id );
				wp_send_json_success( array( 'message' => __( 'Order ditandai selesai.', 'jne-shipment' ) ) );
				break;

			case 'track':
				$awb = $order->get_meta( '_jne_awb' );
				if ( empty( $awb ) ) {
					wp_send_json_error( array( 'message' => __( 'AWB belum diisi.', 'jne-shipment' ) ) );
				}
				$result = JNE_Shipment_Api::track_awb( $awb, $order_id );
				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
				}
				JNE_Shipment_Order_Meta::apply_tracking_result( $order_id, $result );
				wp_send_json_success( array( 'message' => __( 'Status diperbarui.', 'jne-shipment' ), 'status' => $order->get_meta( '_jne_status' ) ) );
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Aksi tidak dikenal.', 'jne-shipment' ) ) );
		}
	}

	public function check_tariff_admin() {
		$this->verify();
		$from   = sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) );
		$thru   = sanitize_text_field( wp_unslash( $_POST['thru'] ?? '' ) );
		$weight = floatval( $_POST['weight'] ?? 1 );

		$result = JNE_Shipment_Api::check_tariff( $from, $thru, $weight );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'prices' => $result ) );
	}

	/**
	 * Generic autocomplete search for origin/branch/destination fields,
	 * backed by the local jne_origins / jne_branches / jne_destinations tables.
	 */
	public function search_region() {
		$this->verify();
		$type = isset( $_POST['region_type'] ) ? sanitize_key( wp_unslash( $_POST['region_type'] ) ) : '';
		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';

		if ( strlen( $term ) < 2 ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		switch ( $type ) {
			case 'origin':
				$results = JNE_Shipment_Region_Data::search_origins( $term );
				break;
			case 'branch':
				$results = JNE_Shipment_Region_Data::search_branches( $term );
				break;
			case 'destination':
				$results = JNE_Shipment_Region_Data::search_destinations( $term );
				break;
			default:
				$results = array();
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Re-runs the bundled CSV import (admin-triggered, e.g. after updating
	 * the plugin with fresh JNE reference data files).
	 */
	public function reimport_region_data() {
		$this->verify();
		JNE_Shipment_Region_Data::maybe_import( true );
		$counts = JNE_Shipment_Region_Data::counts();
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: branch count, 2: origin count, 3: destination count */
					__( 'Impor selesai. Cabang: %1$d, Origin: %2$d, Destinasi: %3$d.', 'jne-shipment' ),
					$counts['branches'],
					$counts['origins'],
					$counts['destinations']
				),
			)
		);
	}

	/**
	 * Attempts to resolve destination candidates from an order's shipping
	 * (or billing, if shipping empty) address — used by the "Cari dari Alamat
	 * Order" button in the order meta box.
	 */
	public function resolve_order_destination() {
		$this->verify();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order tidak ditemukan.', 'jne-shipment' ) ) );
		}

		$address = $order->get_address( 'shipping' );
		if ( empty( $address['city'] ) && empty( $address['postcode'] ) ) {
			$address = $order->get_address( 'billing' );
		}

		$state_name = $address['state'] ? $this->wc_state_to_name( $address['state'], $address['country'] ?? 'ID' ) : '';

		$result = JNE_Shipment_Region_Data::resolve_candidates( $state_name, $address['city'] ?? '', $address['postcode'] ?? '' );

		wp_send_json_success( $result );
	}

	private function wc_state_to_name( $code, $country ) {
		if ( ! class_exists( 'WC_Countries' ) ) {
			return $code;
		}
		$countries = new WC_Countries();
		$states    = $countries->get_states( $country );
		return isset( $states[ $code ] ) ? $states[ $code ] : $code;
	}

	/**
	 * Live tariff check for the order meta box "Cek Tarif" button — uses the
	 * store's Origin Code (Settings) and the destination/weight currently in
	 * the (possibly unsaved) form fields, so the admin can pick the right
	 * service_code without needing to already know JNE's dynamic codes.
	 */
	public function check_tariff_for_order() {
		$this->verify();

		$order_id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$destination = isset( $_POST['destination_code'] ) ? sanitize_text_field( wp_unslash( $_POST['destination_code'] ) ) : '';
		$weight      = isset( $_POST['weight'] ) ? floatval( $_POST['weight'] ) : 0;
		$origin      = get_option( 'jne_shipment_origin_code', '' );

		if ( empty( $origin ) ) {
			wp_send_json_error( array( 'message' => __( 'Kode Origin belum diatur di WooCommerce > Settings > JNE Shipment.', 'jne-shipment' ) ) );
		}
		if ( empty( $destination ) ) {
			wp_send_json_error( array( 'message' => __( 'Isi Kode Tujuan terlebih dahulu.', 'jne-shipment' ) ) );
		}
		if ( empty( $weight ) ) {
			wp_send_json_error( array( 'message' => __( 'Isi Berat (kg) terlebih dahulu.', 'jne-shipment' ) ) );
		}

		$result = JNE_Shipment_Api::check_tariff( $origin, $destination, $weight, $order_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( empty( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Tidak ada layanan tersedia untuk rute/berat ini.', 'jne-shipment' ) ) );
		}

		wp_send_json_success( array( 'prices' => $result ) );
	}

}
