<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects everything needed to ship an order with JNE straight from the
 * order itself (destination code, service, weight, receiver & shipper data)
 * and builds the Pickup/Cashless API payload according to JNE's spec
 * (mandatory fields + max length per field).
 *
 * Shared by the order meta box, the "Kirim JNE" button in the order list,
 * the AJAX handlers and the auto-generate-on-status hook, so every entry
 * point sends exactly the same payload.
 */
class JNE_Shipment_Order_Data {

	/**
	 * Minimum weight (kg) accepted for a shipment.
	 */
	const MIN_WEIGHT = 1;

	/**
	 * Pickup/Cashless body fields: max length (bytes, per JNE docs) and
	 * whether JNE marks them as mandatory. Only fields we actually send are
	 * listed; order matters only for readability of logs.
	 */
	const PICKUP_FIELDS = array(
		'PICKUP_NAME'      => array( 50, true ),
		'PICKUP_DATE'      => array( 10, true ),
		'PICKUP_TIME'      => array( 30, true ),
		'PICKUP_PIC'       => array( 30, true ),
		'PICKUP_PIC_PHONE' => array( 30, true ),
		'PICKUP_ADDRESS'   => array( 300, true ),
		'PICKUP_DISTRICT'  => array( 30, true ),
		'PICKUP_CITY'      => array( 30, true ),
		'PICKUP_SERVICE'   => array( 30, true ),
		'PICKUP_VEHICLE'   => array( 100, true ),
		'BRANCH'           => array( 6, true ),
		'CUST_ID'          => array( 10, true ),
		'ORDER_ID'         => array( 20, true ),
		'SHIPPER_NAME'     => array( 30, true ),
		'SHIPPER_ADDR1'    => array( 85, true ),
		'SHIPPER_ADDR2'    => array( 85, true ),
		'SHIPPER_ADDR3'    => array( 85, false ),
		'SHIPPER_CITY'     => array( 20, true ),
		'SHIPPER_ZIP'      => array( 5, true ),
		'SHIPPER_REGION'   => array( 20, true ),
		'SHIPPER_COUNTRY'  => array( 20, false ),
		'SHIPPER_CONTACT'  => array( 20, true ),
		'SHIPPER_PHONE'    => array( 50, true ),
		'RECEIVER_NAME'    => array( 30, true ),
		'RECEIVER_ADDR1'   => array( 85, true ),
		'RECEIVER_ADDR2'   => array( 85, true ),
		'RECEIVER_ADDR3'   => array( 85, false ),
		'RECEIVER_CITY'    => array( 20, true ),
		'RECEIVER_ZIP'     => array( 5, true ),
		'RECEIVER_REGION'  => array( 20, true ),
		'RECEIVER_COUNTRY' => array( 20, false ),
		'RECEIVER_CONTACT' => array( 20, true ),
		'RECEIVER_PHONE'   => array( 50, true ),
		'ORIGIN_CODE'      => array( 10, true ),
		'DESTINATION_CODE' => array( 10, true ),
		'SERVICE_CODE'     => array( 10, true ),
		'WEIGHT'           => array( 14, true ),
		'QTY'              => array( 14, true ),
		'GOODS_DESC'       => array( 60, true ),
		'GOODS_AMOUNT'     => array( 20, true ),
		'INSURANCE_FLAG'   => array( 1, true ),
		'SPECIAL_INS'      => array( 60, true ),
		'MERCHANT_ID'      => array( 100, true ),
		'TYPE'             => array( 10, true ),
		'COD_FLAG'         => array( 3, false ),
	);

	/**
	 * Human hints shown when a mandatory field ends up empty, so the admin
	 * knows where to fix it.
	 */
	const FIELD_HINTS = array(
		'PICKUP_PIC_PHONE' => 'Telepon Pengirim (WooCommerce > Settings > JNE Shipment > Data Pengirim)',
		'SHIPPER_PHONE'    => 'Telepon Pengirim (WooCommerce > Settings > JNE Shipment > Data Pengirim)',
		'PICKUP_ADDRESS'   => 'Alamat Pengirim (Settings > Data Pengirim)',
		'SHIPPER_ADDR1'    => 'Alamat Pengirim (Settings > Data Pengirim)',
		'PICKUP_DISTRICT'  => 'Kecamatan Pengirim (Settings > Data Pengirim)',
		'PICKUP_CITY'      => 'Kota Pengirim (Settings > Data Pengirim)',
		'SHIPPER_CITY'     => 'Kota Pengirim (Settings > Data Pengirim)',
		'SHIPPER_ZIP'      => 'Kode Pos Pengirim (Settings > Data Pengirim)',
		'SHIPPER_REGION'   => 'Provinsi Pengirim (Settings > Data Pengirim)',
		'BRANCH'           => 'Kode Origin (Settings)',
		'ORIGIN_CODE'      => 'Kode Origin (Settings)',
		'CUST_ID'          => 'Username / Customer ID JNE (Settings)',
		'RECEIVER_NAME'    => 'Nama penerima di alamat order',
		'RECEIVER_CONTACT' => 'Nama penerima di alamat order',
		'RECEIVER_ADDR1'   => 'Alamat penerima di order',
		'RECEIVER_CITY'    => 'Kota penerima di order',
		'RECEIVER_ZIP'     => 'Kode pos penerima di order',
		'RECEIVER_REGION'  => 'Provinsi penerima di order',
		'RECEIVER_PHONE'   => 'No. telepon penerima/billing di order',
		'DESTINATION_CODE' => 'Kode Tujuan JNE (pilih di meta box order)',
		'SERVICE_CODE'     => 'Kode Layanan JNE (klik Cek Tarif di meta box order)',
	);

	/**
	 * Total product weight of the order in kg (weight x qty for every line
	 * item, converted from the store weight unit), never below MIN_WEIGHT.
	 */
	public static function get_order_weight( WC_Order $order ) {
		$weight = 0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}
			$weight += (float) $product->get_weight() * (float) $item->get_quantity();
		}
		$weight = (float) wc_get_weight( $weight, 'kg' );

		return self::normalize_weight( $weight );
	}

	public static function normalize_weight( $weight ) {
		$weight = round( (float) $weight, 2 );
		return $weight < self::MIN_WEIGHT ? (float) self::MIN_WEIGHT : $weight;
	}

	/**
	 * Returns the JNE shipping line of the order (if checked out with the
	 * JNE shipping method), or null.
	 */
	public static function get_jne_shipping_item( WC_Order $order ) {
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( $item instanceof WC_Order_Item_Shipping && 0 === strpos( (string) $item->get_method_id(), 'jne_shipment' ) ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Shipping address of the order, falling back to billing for any empty
	 * field (orders from the app often only fill one of them).
	 */
	public static function get_receiver_address( WC_Order $order ) {
		$shipping = $order->get_address( 'shipping' );
		$billing  = $order->get_address( 'billing' );
		$keys     = array( 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );
		$address  = array();

		$use_billing = empty( $shipping['address_1'] ) && empty( $shipping['city'] );
		foreach ( $keys as $key ) {
			$value           = $use_billing ? ( $billing[ $key ] ?? '' ) : ( $shipping[ $key ] ?? '' );
			$address[ $key ] = '' !== trim( (string) $value ) ? $value : ( $billing[ $key ] ?? '' );
		}
		if ( empty( $address['phone'] ) ) {
			$address['phone'] = $order->get_billing_phone();
		}
		if ( empty( $address['country'] ) ) {
			$address['country'] = 'ID';
		}
		return $address;
	}

	public static function state_name( $code, $country = 'ID' ) {
		if ( ! $code || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return (string) $code;
		}
		$states = WC()->countries->get_states( $country ? $country : 'ID' );
		return isset( $states[ $code ] ) ? html_entity_decode( $states[ $code ] ) : (string) $code;
	}

	/**
	 * Destination / service / weight for the order, taken automatically from
	 * the order (saved meta > JNE shipping line > address lookup > product
	 * weights). Each value carries its source so the UI can show where it
	 * came from.
	 *
	 * @return array {
	 *     destination_code, destination_source, destination_candidates,
	 *     service_code, service_source, weight, weight_source
	 * }
	 */
	public static function get_shipment_data( WC_Order $order ) {
		$item = self::get_jne_shipping_item( $order );

		// Destination code.
		$destination        = (string) $order->get_meta( '_jne_destination_code' );
		$destination_source = $destination ? 'saved' : '';
		$candidates         = array();
		if ( ! $destination && $item && $item->get_meta( 'jne_destination' ) ) {
			$destination        = (string) $item->get_meta( 'jne_destination' );
			$destination_source = 'checkout';
		}
		if ( ! $destination ) {
			$address  = self::get_receiver_address( $order );
			$resolved = JNE_Shipment_Region_Data::resolve_candidates(
				self::state_name( $address['state'], $address['country'] ),
				$address['city'],
				$address['postcode']
			);
			if ( ! empty( $resolved['resolved'] ) ) {
				$destination        = (string) $resolved['tariff_code'];
				$destination_source = 'address';
			} else {
				$candidates = $resolved['candidates'] ?? array();
			}
		}

		// Service code.
		$service        = (string) $order->get_meta( '_jne_service_code' );
		$service_source = $service ? (string) $order->get_meta( '_jne_service_source' ) : '';
		if ( ! $service && $item && $item->get_meta( 'jne_service_code' ) ) {
			$service        = (string) $item->get_meta( 'jne_service_code' );
			$service_source = 'checkout';
		}

		// Weight: products total unless the admin set it manually.
		if ( 'yes' === $order->get_meta( '_jne_weight_manual' ) && (float) $order->get_meta( '_jne_weight' ) > 0 ) {
			$weight        = self::normalize_weight( $order->get_meta( '_jne_weight' ) );
			$weight_source = 'manual';
		} else {
			$weight        = self::get_order_weight( $order );
			$weight_source = 'products';
		}

		return array(
			'destination_code'       => $destination,
			'destination_source'     => $destination_source,
			'destination_candidates' => $candidates,
			'service_code'           => $service,
			'service_source'         => $service_source ? $service_source : ( $service ? 'saved' : '' ),
			'weight'                 => $weight,
			'weight_source'          => $weight_source,
		);
	}

	/**
	 * Shipper / pickup data: plugin settings first, WooCommerce store
	 * address as fallback.
	 */
	public static function get_shipper() {
		$store_address = trim( get_option( 'woocommerce_store_address', '' ) . ' ' . get_option( 'woocommerce_store_address_2', '' ) );
		$base_location = wc_get_base_location();

		$shipper = array(
			'name'     => get_option( 'jne_shipment_shipper_name', '' ),
			'phone'    => get_option( 'jne_shipment_shipper_phone', '' ),
			'address'  => get_option( 'jne_shipment_shipper_address', '' ),
			'district' => get_option( 'jne_shipment_shipper_district', '' ),
			'city'     => get_option( 'jne_shipment_shipper_city', '' ),
			'region'   => get_option( 'jne_shipment_shipper_region', '' ),
			'zip'      => get_option( 'jne_shipment_shipper_zip', '' ),
		);

		// Pickup time from settings (HH:MM); falls back to the current time.
		$pickup_time            = trim( (string) get_option( 'jne_shipment_shipper_pickup_time', '' ) );
		$shipper['pickup_time'] = preg_match( '/^([01]\d|2[0-3]):[0-5]\d/', $pickup_time ) ? substr( $pickup_time, 0, 5 ) : wp_date( 'H:i' );

		$fallbacks = array(
			'name'     => get_bloginfo( 'name' ),
			'address'  => $store_address,
			'district' => get_option( 'woocommerce_store_city', '' ),
			'city'     => get_option( 'woocommerce_store_city', '' ),
			'region'   => self::state_name( $base_location['state'] ?? '', $base_location['country'] ?? 'ID' ),
			'zip'      => get_option( 'woocommerce_store_postcode', '' ),
		);

		foreach ( $fallbacks as $key => $value ) {
			if ( '' === trim( (string) $shipper[ $key ] ) ) {
				$shipper[ $key ] = $value;
			}
		}
		return $shipper;
	}

	/**
	 * Builds the Pickup/Cashless body for an order. Returns the payload array
	 * or a WP_Error listing every mandatory field still empty.
	 */
	public static function build_pickup_payload( WC_Order $order, $data = null ) {
		$data     = $data ? $data : self::get_shipment_data( $order );
		$origin   = get_option( 'jne_shipment_origin_code', '' );
		$shipper  = self::get_shipper();
		$receiver = self::get_receiver_address( $order );
		$cust_id  = get_option( 'jne_shipment_cust_id', '' );
		$cust_id  = $cust_id ? $cust_id : get_option( 'jne_shipment_username', '' );

		$shipper_lines  = self::split_address( $shipper['address'] );
		$receiver_name  = trim( $receiver['first_name'] . ' ' . $receiver['last_name'] );
		$receiver_lines = self::split_address( self::join_address( $receiver['address_1'], $receiver['address_2'] ) );
		$shipper_phone  = self::clean_phone( $shipper['phone'] );

		$args = array(
			'PICKUP_NAME'      => $shipper['name'],
			'PICKUP_DATE'      => wp_date( 'd-m-Y' ),
			'PICKUP_TIME'      => $shipper['pickup_time'],
			'PICKUP_PIC'       => $shipper['name'],
			'PICKUP_PIC_PHONE' => $shipper_phone,
			'PICKUP_ADDRESS'   => $shipper['address'],
			'PICKUP_DISTRICT'  => $shipper['district'],
			'PICKUP_CITY'      => $shipper['city'],
			'PICKUP_SERVICE'   => 'All',
			'PICKUP_VEHICLE'   => 'Motor',
			'BRANCH'           => JNE_Shipment_Api::derive_branch_code( $origin ),
			'CUST_ID'          => $cust_id,
			'ORDER_ID'         => substr( (string) $order->get_order_number(), 0, 8 ) . '-' . time(),
			'SHIPPER_NAME'     => $shipper['name'],
			'SHIPPER_ADDR1'    => $shipper_lines[0],
			'SHIPPER_ADDR2'    => $shipper_lines[1],
			'SHIPPER_ADDR3'    => $shipper_lines[2],
			'SHIPPER_CITY'     => self::short_city( $shipper['city'] ),
			'SHIPPER_ZIP'      => self::clean_zip( $shipper['zip'] ),
			'SHIPPER_REGION'   => $shipper['region'],
			'SHIPPER_COUNTRY'  => 'Indonesia',
			'SHIPPER_CONTACT'  => $shipper['name'],
			'SHIPPER_PHONE'    => $shipper_phone,
			'RECEIVER_NAME'    => $receiver_name,
			'RECEIVER_ADDR1'   => $receiver_lines[0],
			'RECEIVER_ADDR2'   => $receiver_lines[1],
			'RECEIVER_ADDR3'   => $receiver_lines[2],
			'RECEIVER_CITY'    => self::short_city( $receiver['city'] ),
			'RECEIVER_ZIP'     => self::clean_zip( $receiver['postcode'] ),
			'RECEIVER_REGION'  => self::state_name( $receiver['state'], $receiver['country'] ),
			'RECEIVER_COUNTRY' => 'Indonesia',
			'RECEIVER_CONTACT' => $receiver_name,
			'RECEIVER_PHONE'   => self::clean_phone( $receiver['phone'] ),
			'ORIGIN_CODE'      => $origin,
			'DESTINATION_CODE' => $data['destination_code'],
			'SERVICE_CODE'     => $data['service_code'],
			'WEIGHT'           => (string) self::normalize_weight( $data['weight'] ),
			'QTY'              => (string) max( 1, (int) $order->get_item_count() ),
			'GOODS_DESC'       => self::goods_description( $order ),
			'GOODS_AMOUNT'     => (string) max( 1, (int) round( (float) $order->get_total() - (float) $order->get_shipping_total() ) ),
			'INSURANCE_FLAG'   => 'N',
			'SPECIAL_INS'      => '-',
			'MERCHANT_ID'      => $shipper['name'],
			'TYPE'             => 'DROP',
			'COD_FLAG'         => 'NO',
		);

		/**
		 * Allow customizing the pickup/AWB payload before validation & sending.
		 */
		$args = apply_filters( 'jne_shipment_generate_awb_args', $args, $order );

		return self::finalize_payload( $args );
	}

	/**
	 * Cleans every value (plain single-line text, max length per JNE spec)
	 * and checks that all mandatory fields are filled.
	 */
	public static function finalize_payload( $args ) {
		$missing = array();

		foreach ( $args as $key => $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				$value = implode( ', ', array_filter( array_map( 'strval', (array) $value ) ) );
			}
			$value = self::clean_text( $value );

			if ( isset( self::PICKUP_FIELDS[ $key ] ) ) {
				list( $max, $required ) = self::PICKUP_FIELDS[ $key ];
				$value                  = self::truncate( $value, $max );
				if ( $required && '' === $value ) {
					$missing[] = $key;
				}
			}
			$args[ $key ] = $value;
		}

		if ( $missing ) {
			$labels = array_map(
				function ( $key ) {
					return isset( self::FIELD_HINTS[ $key ] ) ? $key . ' (' . self::FIELD_HINTS[ $key ] . ')' : $key;
				},
				$missing
			);
			return new WP_Error(
				'jne_missing_fields',
				__( 'Data wajib JNE masih kosong: ', 'jne-shipment' ) . implode( '; ', array_unique( $labels ) ),
				array( 'missing' => $missing )
			);
		}

		return $args;
	}

	/**
	 * Joins address_1 & address_2, dropping address_2's prefix when it
	 * repeats address_1 (some app orders store the full address in both).
	 */
	public static function join_address( $address_1, $address_2 ) {
		$address_1 = self::clean_text( $address_1 );
		$address_2 = self::clean_text( $address_2 );

		if ( '' !== $address_1 && 0 === stripos( $address_2, $address_1 ) ) {
			$address_2 = ltrim( substr( $address_2, strlen( $address_1 ) ), " ,.-\t" );
		}
		return trim( $address_1 . ( '' !== $address_2 ? ', ' . $address_2 : '' ), ' ,' );
	}

	/**
	 * Splits an address into 3 lines of max 85 chars on word boundaries.
	 * JNE rejects any parameter sent empty ("Please do not let paramaters
	 * empty"), so unused lines get "-" instead of "".
	 */
	public static function split_address( $address, $max = 85 ) {
		$words = preg_split( '/\s+/', self::clean_text( $address ), -1, PREG_SPLIT_NO_EMPTY );
		$lines = array( '', '', '' );
		$i     = 0;

		foreach ( $words as $word ) {
			$candidate = '' === $lines[ $i ] ? $word : $lines[ $i ] . ' ' . $word;
			if ( mb_strlen( $candidate ) <= $max ) {
				$lines[ $i ] = $candidate;
				continue;
			}
			if ( $i < 2 && '' !== $lines[ $i ] ) {
				++$i;
				$lines[ $i ] = $word;
				continue;
			}
			$lines[ $i ] = $candidate; // Last line: truncated later.
		}

		if ( '' !== $lines[0] ) {
			$lines[1] = '' !== $lines[1] ? $lines[1] : '-';
			$lines[2] = '' !== $lines[2] ? $lines[2] : '-';
		}
		return $lines;
	}

	/**
	 * JNE allows only 20 chars for city: strip the "Kota/Kabupaten
	 * Administrasi" prefixes before truncating (e.g. "Administrasi Jakarta
	 * Timur" -> "Jakarta Timur").
	 */
	public static function short_city( $city ) {
		$city = self::clean_text( $city );
		$city = preg_replace( '/^(kota\s+administrasi|kabupaten\s+administrasi|kab\.?\s+administrasi|administrasi)\s+/i', '', $city );
		if ( mb_strlen( $city ) > 20 ) {
			$city = preg_replace( '/^kabupaten\s+/i', 'Kab. ', $city );
		}
		return $city;
	}

	public static function clean_phone( $phone ) {
		return preg_replace( '/[^0-9]/', '', (string) $phone );
	}

	public static function clean_zip( $zip ) {
		return substr( preg_replace( '/[^0-9]/', '', (string) $zip ), 0, 5 );
	}

	public static function goods_description( WC_Order $order ) {
		$names = array();
		foreach ( $order->get_items() as $item ) {
			$names[] = $item->get_name() . ' x' . $item->get_quantity();
		}
		$desc = implode( ', ', $names );
		return '' !== $desc ? $desc : __( 'Barang Pesanan', 'jne-shipment' ) . ' #' . $order->get_order_number();
	}

	/**
	 * Single-line plain text without characters that JNE's security filter
	 * rejects (HTML/quotes/semicolons).
	 */
	public static function clean_text( $value ) {
		$value = wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) );
		$value = str_replace( array( '<', '>', '"', "'", '`', ';', '\\' ), '', $value );
		return trim( preg_replace( '/\s+/', ' ', $value ) );
	}

	public static function truncate( $value, $max ) {
		return mb_strlen( $value ) > $max ? rtrim( mb_substr( $value, 0, $max ) ) : $value;
	}
}
