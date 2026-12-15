<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around JNE REST endpoints (Tariff, Trace/Tracking, Pickup/Cashless for AWB).
 * All URLs & credentials are configurable via WooCommerce settings.
 */
class JNE_Shipment_Api {

	public static function get_env() {
		return get_option( 'jne_shipment_env', 'sandbox' );
	}

	public static function get_credentials() {
		return array(
			'username' => get_option( 'jne_shipment_username', '' ),
			'api_key'  => get_option( 'jne_shipment_api_key', '' ),
		);
	}

	protected static function get_base_url() {
		$env = self::get_env();
		return 'live' === $env
			? rtrim( get_option( 'jne_shipment_live_url', '' ), '/' )
			: rtrim( get_option( 'jne_shipment_sandbox_url', '' ), '/' );
	}

	protected static function get_pickup_url() {
		$env = self::get_env();
		return 'live' === $env
			? get_option( 'jne_shipment_pickup_live_url', '' )
			: get_option( 'jne_shipment_pickup_sandbox_url', '' );
	}

	/**
	 * Generic POST request (application/x-www-form-urlencoded) as per JNE docs.
	 */
	protected static function request( $url, $body, $source, $order_id = null ) {
		JNE_Shipment_Logger::log( 'verbose', $source, 'Request to ' . $url, array( 'body' => self::mask_credentials( $body ) ), $order_id );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
					'Accept'       => 'application/json',
					'User-Agent'   => 'WordPress-JNE-Shipment-Plugin/' . JNE_SHIPMENT_VERSION,
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			JNE_Shipment_Logger::log( 'error', $source, 'HTTP error: ' . $response->get_error_message(), array(), $order_id );
			return new WP_Error( 'jne_http_error', $response->get_error_message() );
		}

		$code       = wp_remote_retrieve_response_code( $response );
		$raw_body   = wp_remote_retrieve_body( $response );
		$data       = json_decode( $raw_body, true );

		JNE_Shipment_Logger::log( 'debug', $source, 'Response (' . $code . ') from ' . $url, array( 'response' => $data ? $data : $raw_body ), $order_id );

		if ( $code < 200 || $code >= 300 ) {
			JNE_Shipment_Logger::log( 'error', $source, 'Non-2xx HTTP status: ' . $code, array( 'response' => $raw_body ), $order_id );
			return new WP_Error( 'jne_bad_status', 'JNE API returned HTTP ' . $code, $data );
		}

		if ( null === $data ) {
			JNE_Shipment_Logger::log( 'error', $source, 'Invalid JSON response', array( 'raw' => $raw_body ), $order_id );
			return new WP_Error( 'jne_invalid_json', 'Invalid JSON response from JNE API' );
		}

		if ( isset( $data['status'] ) && false === $data['status'] ) {
			$err = isset( $data['error'] ) ? $data['error'] : 'Unknown JNE API error';
			JNE_Shipment_Logger::log( 'error', $source, 'JNE API error: ' . $err, array( 'response' => $data ), $order_id );
			return new WP_Error( 'jne_api_error', $err, $data );
		}

		return $data;
	}

	private static function mask_credentials( $body ) {
		if ( isset( $body['api_key'] ) ) {
			$body['api_key'] = substr( $body['api_key'], 0, 4 ) . '***';
		}
		return $body;
	}

	/**
	 * Check tariff. $from / $thru = origin/destination codes, $weight in kg.
	 * Returns array of price options or WP_Error.
	 */
	public static function check_tariff( $from, $thru, $weight, $order_id = null ) {
		$creds = self::get_credentials();
		$url   = self::get_base_url() . '/tracing/api/pricedev';

		$body = array(
			'username' => $creds['username'],
			'api_key'  => $creds['api_key'],
			'from'     => $from,
			'thru'     => $thru,
			'weight'   => $weight,
		);

		$result = self::request( $url, $body, 'tariff', $order_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['price'] ) ? $result['price'] : array();
	}

	/**
	 * Trace / track shipment by AWB (cnote number).
	 */
	public static function track_awb( $awb, $order_id = null ) {
		$creds = self::get_credentials();
		$url   = self::get_base_url() . '/tracing/api/list/v1/cnote/' . rawurlencode( $awb );

		$body = array(
			'username' => $creds['username'],
			'api_key'  => $creds['api_key'],
		);

		return self::request( $url, $body, 'tracking', $order_id );
	}

	/**
	 * Generate AWB via Pickup/Cashless API (TYPE=DROP for e-commerce drop-off, no scheduled pickup).
	 * $args should contain all mandatory pickup/cashless fields; see build_pickup_body().
	 */
	public static function generate_awb( $args, $order_id = null ) {
		$creds = self::get_credentials();
		$url   = self::get_pickup_url();

		if ( empty( $url ) ) {
			return new WP_Error( 'jne_no_pickup_url', __( 'URL Pickup/Cashless API belum dikonfigurasi.', 'jne-shipment' ) );
		}

		$body = array_merge(
			array(
				'username' => $creds['username'],
				'api_key'  => $creds['api_key'],
			),
			$args
		);

		$result = self::request( $url, $body, 'awb', $order_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! empty( $result['detail'][0]['cnote_no'] ) && 'success' === strtolower( $result['detail'][0]['status'] ?? '' ) ) {
			return $result['detail'][0]['cnote_no'];
		}

		$reason = $result['detail'][0]['reason'] ?? __( 'Gagal generate AWB (respons tidak dikenali).', 'jne-shipment' );
		JNE_Shipment_Logger::log( 'error', 'awb', 'AWB generation failed: ' . $reason, array( 'response' => $result ), $order_id );
		return new WP_Error( 'jne_awb_failed', $reason, $result );
	}

	/**
	 * Test connection using current settings (simple tariff call against origin==destination is invalid,
	 * so we just validate credentials by hitting tariff with dummy weight & same code, tolerating "not found").
	 */
	public static function test_connection( $from, $thru, $weight = 1 ) {
		$result = self::check_tariff( $from, $thru, $weight );
		if ( is_wp_error( $result ) && 'jne_api_error' !== $result->get_error_code() ) {
			return $result;
		}
		// Even a "Price Not Found" business error means credentials + URL are valid.
		return true;
	}

	/**
	 * Derives the JNE branch/office code from the Origin Code: the first 3
	 * letters of the origin's tariff code followed by "000" (this matches
	 * the pattern in JNE's own branch list, e.g. origin CBN20300 -> branch
	 * CBN000). Used for the BRANCH field when generating an AWB, so admins
	 * never need to pick/know a separate branch code.
	 */
	public static function derive_branch_code( $origin_code ) {
		$origin_code = strtoupper( trim( (string) $origin_code ) );
		if ( strlen( $origin_code ) < 3 ) {
			return '';
		}
		return substr( $origin_code, 0, 3 ) . '000';
	}
}
