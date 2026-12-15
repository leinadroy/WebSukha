<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Shipping_Method' ) ) {
	return;
}

class JNE_Shipment_Shipping_Method extends WC_Shipping_Method {

	/**
	 * JNE only operates 3 core service families across all routes: REG
	 * (Reguler), YES (Yakin Esok Sampai), and JTR (JNE Trucking). The
	 * dynamic per-route service_code (e.g. REG19) always maps back to one
	 * of these via service_display, so the checkbox list is a fixed set —
	 * no need to sample the API to discover it.
	 */
	const KNOWN_SERVICES = array( 'REG' => 'REG', 'YES' => 'YES', 'JTR' => 'JTR','SPS' => "Super Speed" );

	const HAVE_CTC = array( "CTC" => "REG", "CTCYES" => "YES", "CTCSPS" => "SPS" );

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'jne_shipment';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'JNE Shipment', 'jne-shipment' );
		$this->method_description = __( 'Menghitung ongkos kirim JNE secara real-time berdasarkan tarif API JNE.', 'jne-shipment' );
		$this->supports            = array(
			'shipping-zones',
			'instance-settings',
			'instance-settings-modal',
		);

		$this->init();
	}

	public function init() {
		$this->init_form_fields();
		$this->init_settings();

		$this->title                 = $this->get_option( 'title', __( 'JNE', 'jne-shipment' ) );
		$this->destination_meta_key  = $this->get_option( 'destination_meta_key', '' );
		$this->service_filter        = $this->get_option( 'service_filter', array() );
		if ( ! is_array( $this->service_filter ) ) {
			// Backward compatibility with the old comma-separated text value.
			$this->service_filter = array_filter( array_map( 'trim', explode( ',', (string) $this->service_filter ) ) );
		}

		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	protected function get_known_services() {
		return self::KNOWN_SERVICES;
	}

	public function init_form_fields() {
		$known_services = $this->get_known_services();
		$options        = array_combine( $known_services, $known_services );

		$this->instance_form_fields = array(
			'title'          => array(
				'title'       => __( 'Judul', 'jne-shipment' ),
				'type'        => 'text',
				'default'     => __( 'JNE', 'jne-shipment' ),
				'desc_tip'    => true,
			),
			'service_filter' => array(
				'title'       => __( 'Layanan yang Ditampilkan', 'jne-shipment' ),
				'type'        => 'checkboxgroup',
				'options'     => $options,
				'description' => __( 'Centang layanan yang ingin ditampilkan ke customer di checkout. Kosongkan semua (tidak dicentang) untuk menampilkan semua layanan (REG, YES, JTR) yang tersedia untuk setiap rute.', 'jne-shipment' ),
				'default'     => $options,
			),
		);
	}

	public function generate_checkboxgroup_html( $key, $data ) {
    $field_key = $this->get_field_key( $key );
    $defaults  = array(
        'title'       => '',
        'options'     => array(),
        'description' => '',
    );
    $data      = wp_parse_args( $data, $defaults );
    $saved_val = $this->get_option( $key, array() );

    if ( ! is_array( $saved_val ) ) {
        $saved_val = array();
    }

    ob_start();
    ?>
    <tr valign="top">
        <th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
        <td class="forminp">
            <fieldset>
                <legend class="screen-reader-text"><span><?php echo esc_html( $data['title'] ); ?></span></legend>
                <?php if ( empty( $data['options'] ) ) : ?>
                    <p class="description"><?php echo esc_html( $data['description'] ); ?></p>
                <?php else : ?>
                    <?php foreach ( $data['options'] as $value => $label ) : ?>
                        <label style="display:block;margin-bottom:4px;">
                            <input
                                type="checkbox"
                                name="<?php echo esc_attr( $field_key ); ?>[]"
                                value="<?php echo esc_attr( $value ); ?>"
                                <?php checked( in_array( $value, $saved_val, true ) ); ?>
                            />
                            <?php echo esc_html( $label ); ?>
                        </label>
                    <?php endforeach; ?>
                    <p class="description"><?php echo esc_html( $data['description'] ); ?></p>
                <?php endif; ?>
            </fieldset>
        </td>
    </tr>
    <?php
    return ob_get_clean();
}
public function validate_checkboxgroup_field( $key, $value ) {
    $field_key = $this->get_field_key( $key );
    $posted    = array();

    // 1. Cek di $_POST['data'] (Format Payload Modal Shipping Zone AJAX)
    if ( isset( $_POST['data'] ) && is_array( $_POST['data'] ) && isset( $_POST['data'][ $field_key ] ) ) { // phpcs:ignore
        $posted = (array) wp_unslash( $_POST['data'][ $field_key ] ); // phpcs:ignore
    }
    // 2. Fallback jika $_POST['data'] berupa URL-encoded string
    elseif ( isset( $_POST['data'] ) && is_string( $_POST['data'] ) ) { // phpcs:ignore
        parse_str( wp_unslash( $_POST['data'] ), $parsed_data ); // phpcs:ignore
        if ( isset( $parsed_data[ $field_key ] ) ) {
            $posted = (array) $parsed_data[ $field_key ];
        }
    }
    // 3. Fallback jika form dikirim tanpa AJAX
    elseif ( isset( $_POST[ $field_key ] ) ) { // phpcs:ignore
        $posted = (array) wp_unslash( $_POST[ $field_key ] ); // phpcs:ignore
    }

    return array_map( 'sanitize_text_field', $posted );
}
   
	/**
	 * Note: destination code (JNE city/district code) must be resolvable from the customer address.
	 * As JNE requires proprietary destination codes, this implementation expects the destination
	 * code to be supplied via the 'jne_destination_code' session/POST value set by a destination
	 * picker on the cart/checkout page (see public/js/checkout-destination.js) OR falls back to a
	 * filter hook `jne_shipment_resolve_destination_code` for custom mapping tables.
	 */
	public function calculate_shipping( $package = array() ) {
		$destination_code = $this->resolve_destination_code( $package );

		if ( empty( $destination_code ) ) {
			return; // Cannot calculate without destination code.
		}

		$origin_code = get_option( 'jne_shipment_origin_code', '' );
		if ( empty( $origin_code ) ) {
			return;
		}

		$weight = $this->get_package_weight( $package );

		$cache_key = 'jne_tariff_' . md5( $origin_code . $destination_code . $weight );
		$prices    = get_transient( $cache_key );

		if ( false === $prices ) {
			$prices = JNE_Shipment_Api::check_tariff( $origin_code, $destination_code, $weight );
			if ( is_wp_error( $prices ) ) {
				JNE_Shipment_Logger::log( 'error', 'tariff', 'Checkout tariff calc failed: ' . $prices->get_error_message() );
				return;
			}
			set_transient( $cache_key, $prices, 10 * MINUTE_IN_SECONDS );
		}

		if ( empty( $prices ) || ! is_array( $prices ) ) {
			return;
		}

		

		$allowed_services = (array) $this->service_filter;

		$known_services = $this->get_known_services();

		foreach ( $prices as $price_option ) {
			// Filter by service_display (stable label like REG/YES/OKE), not
			// service_code, since the code's numeric suffix varies per route.
			$service_check = $price_option['service_display'] ?? '';
			$has_ctc = false;
			if(str_starts_with( $service_check, "CTC" )){
				// remove CTC from string
				$service_check = substr( $service_check, 3 );
				$has_ctc = true;
			}
			if ( ! empty( $allowed_services ) && ! in_array( $service_check, $allowed_services, true ) ) {
				continue;
			}


			$etd = ((int)$price_option['etd_from'] == (int)$price_option['etd_thru']) 
				? $price_option['etd_from'] 
				: sprintf('%s-%s', $price_option['etd_from'], $price_option['etd_thru']);

			$unit = ($price_option['times'] == "D") ? "hari" : "jam";
			$service = $known_services[ $price_option['service_display'] ] ?? $price_option['service_display'];
			if($has_ctc && isset(self::HAVE_CTC[$price_option['service_display']])){
				$service = self::HAVE_CTC[$price_option['service_display']];
			}
			$rate = array(
				'id'      => $this->id . $this->instance_id . '_' . sanitize_title( $price_option['service_code'] ),
				'label'   => sprintf('%s - %s (%s %s)', $this->title, $service, $etd, $unit),
				'cost'    => floatval( $price_option['price'] ),
				'package' => $package,
				'meta_data' => array(
					'jne_service_code' => $price_option['service_code'],
					'jne_destination'  => $destination_code,
					'jne_weight'       => $weight,
				),
			);

			$this->add_rate( $rate );
		}
	}

	protected function get_package_weight( $package ) {
		$weight = 0;
		foreach ( $package['contents'] as $item ) {
			$product_weight = (float) $item['data']->get_weight();
			$weight        += $product_weight * $item['quantity'];
		}
		$weight = wc_get_weight( $weight, 'kg' );
		return $weight > 0 ? ceil( $weight ) : 1;
	}

	protected function resolve_destination_code( $package ) {
		$code = '';

		if ( isset( $_POST['jne_destination_code'] ) ) { // phpcs:ignore
			$code = sanitize_text_field( wp_unslash( $_POST['jne_destination_code'] ) ); // phpcs:ignore
		} elseif ( WC()->session && WC()->session->get( 'jne_destination_code' ) ) {
			$code = WC()->session->get( 'jne_destination_code' );
		}

		if(empty($code)){
			$search_code = JNE_Shipment_Region_Data::resolve_candidates($package['destination']['state'],$package['destination']['city'],$package['destination']['postcode']);

			if($search_code['resolved']){
				$code = $search_code['tariff_code'];
			}
		}
		

		/**
		 * Allow custom resolution (e.g. mapping WC postcode/city to JNE destination code table).
		 */
		return apply_filters( 'jne_shipment_resolve_destination_code', $code, $package );
	}
}
