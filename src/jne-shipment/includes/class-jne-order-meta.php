<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles per-order JNE meta: AWB, destination code, weight, service, tracking history.
 * Meta keys:
 *  _jne_awb              string
 *  _jne_destination_code string
 *  _jne_service_code     string
 *  _jne_weight           float
 *  _jne_status           string  (pending|shipping|delivered|cancelled)
 *  _jne_last_status_desc string
 *  _jne_tracking_history array (json)
 */
class JNE_Shipment_Order_Meta {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'populate_from_shipping_line' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_auto_generate_awb' ), 20, 4 );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'add_list_ship_action' ), 20, 2 );
	}

	/**
	 * "Kirim JNE" (truck icon) button in the Actions column of the
	 * WooCommerce order list (legacy & HPOS), for orders without an AWB yet.
	 * All shipment data is taken from the order (see JNE_Shipment_Order_Data).
	 */
	public function add_list_ship_action( $actions, $order ) {
		if ( ! $order instanceof WC_Order || ! current_user_can( 'manage_woocommerce' ) ) {
			return $actions;
		}
		if ( $order->get_meta( '_jne_awb' ) ) {
			return $actions;
		}
		$excluded = array( 'pending', 'cancelled', 'refunded', 'failed', 'checkout-draft', 'completed', 'jne-shipping', 'jne-delivered', 'trash' );
		if ( in_array( $order->get_status(), $excluded, true ) ) {
			return $actions;
		}

		$actions['jne_ship'] = array(
			'url'    => add_query_arg(
				array(
					'action'   => 'jne_shipment_noop',
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-ajax.php' )
			),
			'name'   => __( 'Kirim JNE', 'jne-shipment' ),
			'action' => 'jne_ship',
		);
		return $actions;
	}

	/**
	 * When a customer checks out using the JNE shipping method, the chosen
	 * rate already carries jne_service_code / jne_destination / jne_weight
	 * in its meta_data (see JNE_Shipment_Shipping_Method::calculate_shipping()).
	 * Copy those into order-level meta so the order meta box (and AWB
	 * generation) is pre-filled automatically — no manual re-entry needed.
	 * Only fills empty fields; never overwrites values already set (e.g. by
	 * an admin editing a manually-created order).
	 */
	public function populate_from_shipping_line( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Shipping ) {
				continue;
			}
			if ( strpos( $item->get_method_id(), 'jne_shipment' ) !== 0 ) {
				continue;
			}

			$service_code     = $item->get_meta( 'jne_service_code' );
			$destination_code = $item->get_meta( 'jne_destination' );
			$weight            = $item->get_meta( 'jne_weight' );

			if ( $service_code && ! $order->get_meta( '_jne_service_code' ) ) {
				$order->update_meta_data( '_jne_service_code', $service_code );
				$order->update_meta_data( '_jne_service_source', 'checkout' );
			}
			if ( $destination_code && ! $order->get_meta( '_jne_destination_code' ) ) {
				$order->update_meta_data( '_jne_destination_code', $destination_code );
			}
			if ( $weight && ! $order->get_meta( '_jne_weight' ) ) {
				$order->update_meta_data( '_jne_weight', $weight );
			}

			$order->save();

			JNE_Shipment_Logger::log( 'debug', 'general', 'Data JNE order terisi otomatis dari shipping method saat checkout.', array(), $order_id );
			break;
		}
	}

	public function add_meta_box() {
		$screen = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'jne_shipment_order_box',
			__( 'JNE Shipment', 'jne-shipment' ),
			array( $this, 'render_meta_box' ),
			$screen,
			'side',
			'high'
		);
	}

	public function enqueue_assets( $hook ) {
		global $post;
		$screen          = get_current_screen();
		$is_order_list   = $screen && 'edit-shop_order' === $screen->id;
		$is_order_screen = in_array( $hook, array( 'post.php', 'post-new.php' ), true )
			|| $is_order_list
			|| ( function_exists( 'wc_get_page_screen_id' ) && $screen && $screen->id === wc_get_page_screen_id( 'shop-order' ) );

		if ( ! $is_order_screen ) {
			return;
		}

		$localized = array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'jne_shipment_admin' ),
			'i18n'     => array(
				'loading'      => __( 'Menyiapkan data kiriman...', 'jne-shipment' ),
				'confirm'      => __( 'Kirim order ini dengan JNE dan buat resi sekarang?', 'jne-shipment' ),
				'sending'      => __( 'Membuat resi JNE...', 'jne-shipment' ),
				'success'      => __( 'Resi JNE berhasil dibuat: ', 'jne-shipment' ),
				'failed'       => __( 'Gagal: ', 'jne-shipment' ),
				'request_fail' => __( 'Request gagal.', 'jne-shipment' ),
			),
		);

		wp_enqueue_script( 'jne-order-meta', JNE_SHIPMENT_URL . 'admin/js/order-meta.js', array( 'jquery' ), JNE_SHIPMENT_VERSION, true );
		wp_localize_script( 'jne-order-meta', 'JNEOrderMeta', $localized );
		wp_enqueue_script( 'jne-order-list', JNE_SHIPMENT_URL . 'admin/js/order-list.js', array( 'jquery', 'jne-order-meta' ), JNE_SHIPMENT_VERSION, true );
		wp_enqueue_script( 'jne-region-autocomplete', JNE_SHIPMENT_URL . 'admin/js/region-autocomplete.js', array( 'jquery' ), JNE_SHIPMENT_VERSION, true );
		wp_enqueue_style( 'jne-admin', JNE_SHIPMENT_URL . 'admin/css/admin.css', array(), JNE_SHIPMENT_VERSION );
	}

	public function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Order tidak ditemukan.', 'jne-shipment' ) . '</p>';
			return;
		}

		$order_id          = $order->get_id();
		$awb               = $order->get_meta( '_jne_awb' );
		$data              = JNE_Shipment_Order_Data::get_shipment_data( $order );
		$destination_code  = $data['destination_code'];
		$service_code      = $data['service_code'];
		$weight            = $data['weight'];
		$receiver          = JNE_Shipment_Order_Data::get_receiver_address( $order );
		$jne_status        = $order->get_meta( '_jne_status' );
		$last_status_desc  = $order->get_meta( '_jne_last_status_desc' );
		$history           = $order->get_meta( '_jne_tracking_history' );
		$history           = is_array( $history ) ? $history : array();
		$payload           = $awb ? null : JNE_Shipment_Order_Data::build_pickup_payload( $order, $data );
		$source_labels     = array(
			'saved'    => __( 'Tersimpan', 'jne-shipment' ),
			'manual'   => __( 'Diubah manual', 'jne-shipment' ),
			'checkout' => __( 'Otomatis dari checkout', 'jne-shipment' ),
			'address'  => __( 'Otomatis dari alamat', 'jne-shipment' ),
			'products' => __( 'Otomatis dari berat produk', 'jne-shipment' ),
		);

		wp_nonce_field( 'jne_shipment_save_meta', 'jne_shipment_meta_nonce' );
		?>
		<div class="jne-meta-box" data-order-id="<?php echo esc_attr( $order_id ); ?>">
			<div class="jne-receiver-summary">
				<strong><?php esc_html_e( 'Penerima', 'jne-shipment' ); ?></strong><br/>
				<?php echo esc_html( trim( $receiver['first_name'] . ' ' . $receiver['last_name'] ) ); ?>
				<?php if ( $receiver['phone'] ) : ?>
					&middot; <?php echo esc_html( $receiver['phone'] ); ?>
				<?php endif; ?><br/>
				<span class="jne-muted">
					<?php
					echo esc_html(
						implode(
							', ',
							array_filter(
								array(
									JNE_Shipment_Order_Data::join_address( $receiver['address_1'], $receiver['address_2'] ),
									$receiver['city'],
									JNE_Shipment_Order_Data::state_name( $receiver['state'], $receiver['country'] ),
									$receiver['postcode'],
								)
							)
						)
					);
					?>
				</span>
			</div>
			<p>
				<label for="jne_destination_code_search"><strong><?php esc_html_e( 'Kode Tujuan JNE', 'jne-shipment' ); ?></strong>
					<?php if ( isset( $source_labels[ $data['destination_source'] ] ) ) : ?>
						<span class="jne-badge jne-badge-auto"><?php echo esc_html( $source_labels[ $data['destination_source'] ] ); ?></span>
					<?php endif; ?>
				</label>
				<?php if ( ! $destination_code && ! empty( $data['destination_candidates'] ) ) : ?>
					<select id="jne_destination_candidates" class="widefat" style="margin-bottom:4px;">
						<option value=""><?php esc_html_e( '-- Pilih kecamatan/kelurahan tujuan --', 'jne-shipment' ); ?></option>
						<?php foreach ( $data['destination_candidates'] as $candidate ) : ?>
							<option value="<?php echo esc_attr( $candidate['tariff_code'] ); ?>"><?php echo esc_html( $candidate['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<input
					type="text"
					id="jne_destination_code_search"
					class="widefat jne-region-autocomplete"
					data-region-type="destination"
					data-target="#jne_destination_code"
					value="<?php echo esc_attr( $destination_code ? JNE_Shipment_Region_Data::get_label( 'destination', $destination_code ) : '' ); ?>"
					placeholder="<?php esc_attr_e( 'Cari kota/kecamatan/kode pos...', 'jne-shipment' ); ?>"
					autocomplete="off"
				/>
				<input type="hidden" id="jne_destination_code" name="jne_destination_code" value="<?php echo esc_attr( $destination_code ); ?>" />
				<div class="jne-region-suggestions" style="display:none;"></div>
				<button type="button" class="button button-small" id="jne-resolve-from-address-btn" style="margin-top:6px;"><?php esc_html_e( 'Cari dari Alamat Order', 'jne-shipment' ); ?></button>
				<span id="jne-resolve-address-result" style="display:none;"></span>
			</p>
			<p>
				<label for="jne_service_code"><strong><?php esc_html_e( 'Kode Layanan', 'jne-shipment' ); ?></strong>
					<?php if ( isset( $source_labels[ $data['service_source'] ] ) ) : ?>
						<span class="jne-badge jne-badge-auto"><?php echo esc_html( $source_labels[ $data['service_source'] ] ); ?></span>
					<?php endif; ?>
				</label>
				<input type="text" id="jne_service_code" name="jne_service_code" class="widefat" value="<?php echo esc_attr( $service_code ); ?>" placeholder="mis. REG19" />
				<button type="button" class="button button-small" id="jne-check-tariff-btn" style="margin-top:6px;"><?php esc_html_e( 'Cek Tarif', 'jne-shipment' ); ?></button>
				<div id="jne-tariff-options" style="display:none;margin-top:6px;"></div>
			</p>
			<p>
				<label for="jne_weight"><strong><?php esc_html_e( 'Berat (kg)', 'jne-shipment' ); ?></strong>
					<span class="jne-badge jne-badge-auto"><?php echo esc_html( $source_labels[ $data['weight_source'] ] ); ?></span>
				</label>
				<input type="number" step="0.01" min="<?php echo esc_attr( JNE_Shipment_Order_Data::MIN_WEIGHT ); ?>" id="jne_weight" name="jne_weight" class="widefat" value="<?php echo esc_attr( $weight ); ?>" data-auto-weight="<?php echo esc_attr( JNE_Shipment_Order_Data::get_order_weight( $order ) ); ?>" />
				<span class="description"><?php esc_html_e( 'Minimal 1 kg.', 'jne-shipment' ); ?></span>
			</p>
			<p>
				<button type="button" class="button" id="jne-save-meta-btn"><?php esc_html_e( 'Simpan', 'jne-shipment' ); ?></button>
			</p>
			<?php if ( is_wp_error( $payload ) ) : ?>
				<div class="jne-missing-notice"><?php echo esc_html( $payload->get_error_message() ); ?></div>
			<?php endif; ?>
			<hr/>
			<p>
				<label for="jne_awb"><strong><?php esc_html_e( 'Nomor Resi (AWB)', 'jne-shipment' ); ?></strong></label>
				<input type="text" id="jne_awb" name="jne_awb" class="widefat" value="<?php echo esc_attr( $awb ); ?>" placeholder="Input manual atau generate" />
			</p>
			<p>
				<button type="button" class="button" id="jne-save-awb-btn"><?php esc_html_e( 'Simpan AWB Manual', 'jne-shipment' ); ?></button>
				<?php if ( ! $awb ) : ?>
					<button type="button" class="button button-primary jne-ship-btn" id="jne-generate-awb-btn"><span class="jne-truck-icon" aria-hidden="true"></span><?php esc_html_e( 'Kirim JNE', 'jne-shipment' ); ?></button>
				<?php endif; ?>
			</p>
			<p id="jne-awb-result" style="display:none;"></p>

			<?php if ( $awb ) : ?>
				<hr/>
				<p>
					<strong><?php esc_html_e( 'Status JNE:', 'jne-shipment' ); ?></strong>
					<span id="jne-current-status">
						<?php echo esc_html( $jne_status ? $jne_status : __( 'Belum dicek', 'jne-shipment' ) ); ?>
					</span>
				</p>
				<?php if ( $last_status_desc ) : ?>
					<p><em id="jne-last-desc"><?php echo esc_html( $last_status_desc ); ?></em></p>
				<?php endif; ?>
				<p>
					<button type="button" class="button" id="jne-track-now-btn"><?php esc_html_e( 'Cek Status Sekarang', 'jne-shipment' ); ?></button>
				</p>

				<?php if ( ! empty( $history ) ) : ?>
					<p><strong><?php esc_html_e( 'Riwayat Tracking:', 'jne-shipment' ); ?></strong></p>
					<ul class="jne-tracking-history" id="jne-tracking-history">
						<?php
						$reversed = array_reverse( $history );
						foreach ( array_slice( $reversed, 0, 8 ) as $item ) :
							?>
							<li>
								<span class="jne-history-date"><?php echo esc_html( $item['date'] ?? '' ); ?></span> -
								<span class="jne-history-desc"><?php echo esc_html( $item['desc'] ?? '' ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<ul class="jne-tracking-history" id="jne-tracking-history"></ul>
				<?php endif; ?>

				<p>
					<button type="button" class="button" id="jne-view-full-log-btn">
						<?php esc_html_e( 'Lihat Log Order Ini', 'jne-shipment' ); ?>
					</button>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Save destination/service/weight & manual AWB meta. Called via AJAX (see class-jne-ajax.php).
	 */
	public static function save_shipping_meta( $order_id, $data ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		if ( isset( $data['destination_code'] ) ) {
			$order->update_meta_data( '_jne_destination_code', sanitize_text_field( $data['destination_code'] ) );
		}
		if ( isset( $data['service_code'] ) ) {
			$service       = sanitize_text_field( $data['service_code'] );
			$shipping_item = JNE_Shipment_Order_Data::get_jne_shipping_item( $order );
			$from_checkout = $shipping_item && $service === (string) $shipping_item->get_meta( 'jne_service_code' );
			$order->update_meta_data( '_jne_service_code', $service );
			$order->update_meta_data( '_jne_service_source', $from_checkout ? 'checkout' : 'manual' );
		}
		if ( isset( $data['weight'] ) ) {
			$weight = JNE_Shipment_Order_Data::normalize_weight( $data['weight'] );
			$order->update_meta_data( '_jne_weight', $weight );
			// Only a weight that differs from the products total counts as a
			// manual override; otherwise keep following the products.
			if ( abs( $weight - JNE_Shipment_Order_Data::get_order_weight( $order ) ) > 0.001 ) {
				$order->update_meta_data( '_jne_weight_manual', 'yes' );
			} else {
				$order->delete_meta_data( '_jne_weight_manual' );
			}
		}
		$order->save();
		return true;
	}

	public static function save_awb( $order_id, $awb ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}
		$order->update_meta_data( '_jne_awb', sanitize_text_field( $awb ) );
		if ( ! $order->get_meta( '_jne_status' ) ) {
			$order->update_meta_data( '_jne_status', 'shipping' );
		}
		$order->save();

		JNE_Shipment_Logger::log( 'minimal', 'awb', 'AWB disimpan: ' . $awb, array(), $order_id );

		// Move order to "JNE - Shipping" status if not delivered/cancelled already.
		if ( ! in_array( $order->get_status(), array( 'jne-delivered', 'cancelled', 'refunded' ), true ) ) {
			$order->update_status( 'jne-shipping', __( 'Status diubah otomatis: resi JNE telah diinput.', 'jne-shipment' ) );
		}

		return true;
	}

	/**
	 * Update tracking result into order meta + history.
	 */
	public static function apply_tracking_result( $order_id, $tracking_data ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$pod_status  = isset( $tracking_data['cnote']['pod_status'] ) ? $tracking_data['cnote']['pod_status'] : '';
		$last_status = isset( $tracking_data['cnote']['last_status'] ) ? $tracking_data['cnote']['last_status'] : '';
		$history_raw = isset( $tracking_data['history'] ) && is_array( $tracking_data['history'] ) ? $tracking_data['history'] : array();

		$order->update_meta_data( '_jne_status', $pod_status ? $pod_status : 'shipping' );
		$order->update_meta_data( '_jne_last_status_desc', $last_status );
		$order->update_meta_data( '_jne_tracking_history', $history_raw );
		$order->save();

		if ( 'DELIVERED' === strtoupper( $pod_status ) && 'jne-delivered' !== $order->get_status() ) {
			$order->update_status( 'jne-delivered', __( 'Status diubah otomatis: paket telah diterima (DELIVERED) menurut JNE.', 'jne-shipment' ) );
		}

		JNE_Shipment_Logger::log( 'minimal', 'tracking', 'Status diperbarui: ' . $last_status, array( 'pod_status' => $pod_status ), $order_id );
	}

	/**
	 * Builds the Pickup/Cashless API payload and requests an AWB for the
	 * given order, saving the result on success. Shared by both the manual
	 * "Generate AWB Otomatis" button (meta box) and the auto-generate-on-
	 * status-change hook (see maybe_auto_generate_awb()), so behaviour stays
	 * identical whether triggered by an admin click or a status transition.
	 *
	 * Returns true on success, or a WP_Error describing why it failed (never
	 * throws) — callers decide how to surface that (AJAX response vs. log).
	 */
	public static function generate_awb_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'jne_order_not_found', __( 'Order tidak ditemukan.', 'jne-shipment' ) );
		}

		// Never create a second JNE shipment for the same order (double click,
		// list button + status hook, ...). Clear the AWB first to re-send.
		if ( $order->get_meta( '_jne_awb' ) ) {
			return new WP_Error( 'jne_awb_exists', __( 'Order ini sudah punya resi JNE: ', 'jne-shipment' ) . $order->get_meta( '_jne_awb' ) );
		}

		$data = JNE_Shipment_Order_Data::get_shipment_data( $order );

		if ( empty( $data['destination_code'] ) && ! empty( $data['destination_candidates'] ) ) {
			return new WP_Error( 'jne_destination_ambiguous', __( 'Alamat order cocok dengan beberapa kecamatan JNE. Buka order dan pilih Kode Tujuan terlebih dahulu.', 'jne-shipment' ) );
		}

		$args = JNE_Shipment_Order_Data::build_pickup_payload( $order, $data );
		if ( is_wp_error( $args ) ) {
			JNE_Shipment_Logger::log( 'error', 'awb', $args->get_error_message(), array(), $order_id );
			return $args;
		}

		$result = JNE_Shipment_Api::generate_awb( $args, $order_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Keep what was actually sent on the order for reference.
		$order->update_meta_data( '_jne_destination_code', $data['destination_code'] );
		$order->update_meta_data( '_jne_service_code', $data['service_code'] );
		$order->update_meta_data( '_jne_weight', $data['weight'] );
		$order->update_meta_data( '_jne_order_ref', $args['ORDER_ID'] );
		$order->save();

		self::save_awb( $order_id, $result );

		return $result; // The generated AWB string, on success.
	}

	/**
	 * Auto-generates an AWB when an order transitions into one of the
	 * statuses selected by the admin (WooCommerce > Settings > JNE Shipment
	 * > "Auto-Generate AWB pada Status"). Skips silently if the order
	 * already has an AWB, or if required data is missing (logged as an
	 * error so the admin can fill it in and use the manual button instead)
	 * — never blocks the status transition itself.
	 */
	public function maybe_auto_generate_awb( $order_id, $old_status, $new_status, $order ) {
		$trigger_statuses = get_option( 'jne_shipment_auto_awb_statuses', array() );
		$trigger_statuses = is_array( $trigger_statuses ) ? $trigger_statuses : array();

		if ( ! in_array( $new_status, $trigger_statuses, true ) ) {
			return;
		}

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		if ( $order->get_meta( '_jne_awb' ) ) {
			return; // Already has an AWB, nothing to do.
		}

		JNE_Shipment_Logger::log( 'debug', 'awb', 'Mencoba auto-generate AWB (status berubah ke: ' . $new_status . ').', array(), $order_id );

		$result = self::generate_awb_for_order( $order_id );

		if ( is_wp_error( $result ) ) {
			JNE_Shipment_Logger::log( 'error', 'awb', 'Auto-generate AWB gagal: ' . $result->get_error_message(), array(), $order_id );
			return;
		}

		JNE_Shipment_Logger::log( 'minimal', 'awb', 'AWB berhasil digenerate otomatis (status: ' . $new_status . '): ' . $result, array(), $order_id );
	}
}
