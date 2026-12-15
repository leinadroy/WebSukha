<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a "Lacak Kiriman" (Track Shipment) endpoint to WooCommerce My Account,
 * listing the customer's own orders that have a JNE AWB, with a detail/timeline
 * view and a "Konfirmasi Diterima" (finish/receive) action.
 */
class JNE_Shipment_My_Account {

	private static $instance = null;
	const ENDPOINT = 'jne-tracking';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'add_endpoint' ) );
		add_filter( 'query_vars', array( $this, 'add_query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_item' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render_endpoint' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_jne_shipment_customer_receive', array( $this, 'ajax_customer_receive' ) );
		add_action( 'wp_ajax_jne_shipment_customer_track', array( $this, 'ajax_customer_track' ) );
	}

	public function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public function add_query_var( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public function add_menu_item( $items ) {
		$new_items = array();
		foreach ( $items as $key => $label ) {
			$new_items[ $key ] = $label;
			if ( 'orders' === $key ) {
				$new_items[ self::ENDPOINT ] = __( 'Lacak Kiriman', 'jne-shipment' );
			}
		}
		if ( ! isset( $new_items[ self::ENDPOINT ] ) ) {
			$new_items[ self::ENDPOINT ] = __( 'Lacak Kiriman', 'jne-shipment' );
		}
		return $new_items;
	}

	public function enqueue_assets() {
		if ( ! is_account_page() ) {
			return;
		}
		wp_enqueue_style( 'jne-my-account', JNE_SHIPMENT_URL . 'public/css/my-account.css', array(), JNE_SHIPMENT_VERSION );
		wp_enqueue_script( 'jne-my-account', JNE_SHIPMENT_URL . 'public/js/my-account.js', array( 'jquery' ), JNE_SHIPMENT_VERSION, true );
		wp_localize_script(
			'jne-my-account',
			'JNEMyAccount',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'jne_shipment_customer' ),
				'i18n'     => array(
					'confirm_receive' => __( 'Konfirmasi bahwa Anda sudah menerima paket ini?', 'jne-shipment' ),
				),
			)
		);
	}

	/**
	 * Main endpoint render: shows a single order's detail if ?order_id= is present
	 * and belongs to the current user, otherwise shows the list of shipments.
	 */
	public function render_endpoint() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore

		if ( $order_id ) {
			$this->render_detail( $order_id );
		} else {
			$this->render_list();
		}
	}

	private function get_customer_shipment_orders() {
		return wc_get_orders(
			array(
				'customer' => get_current_user_id(),
				'limit'    => -1,
				'orderby'  => 'date',
				'order'    => 'DESC',
				'meta_query' => array(
					array(
						'key'     => '_jne_awb',
						'compare' => 'EXISTS',
					),
				),
			)
		);
	}

	private function render_list() {
		$orders = $this->get_customer_shipment_orders();
		?>
		<h3><?php esc_html_e( 'Lacak Kiriman JNE', 'jne-shipment' ); ?></h3>

		<?php if ( empty( $orders ) ) : ?>
			<p><?php esc_html_e( 'Belum ada pesanan dengan nomor resi JNE.', 'jne-shipment' ); ?></p>
		<?php else : ?>
			<table class="woocommerce-orders-table shop_table shop_table_responsive my_account_orders jne-shipment-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Pesanan', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Tanggal', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'No. Resi', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Status Pengiriman', 'jne-shipment' ); ?></th>
						<th>&nbsp;</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $orders as $order ) : ?>
						<?php
						$awb    = $order->get_meta( '_jne_awb' );
						$status = $order->get_meta( '_jne_status' );
						?>
						<tr>
							<td data-title="<?php esc_attr_e( 'Pesanan', 'jne-shipment' ); ?>">
								<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
							</td>
							<td data-title="<?php esc_attr_e( 'Tanggal', 'jne-shipment' ); ?>"><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></td>
							<td data-title="<?php esc_attr_e( 'No. Resi', 'jne-shipment' ); ?>"><?php echo esc_html( $awb ); ?></td>
							<td data-title="<?php esc_attr_e( 'Status', 'jne-shipment' ); ?>">
								<?php echo esc_html( $this->format_status_label( $order, $status ) ); ?>
							</td>
							<td>
								<a class="woocommerce-button button" href="<?php echo esc_url( wc_get_endpoint_url( self::ENDPOINT, '', wc_get_page_permalink( 'myaccount' ) ) . '?order_id=' . $order->get_id() ); ?>">
									<?php esc_html_e( 'Lihat Detail', 'jne-shipment' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	private function render_detail( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || $order->get_customer_id() !== get_current_user_id() ) {
			echo '<p>' . esc_html__( 'Pesanan tidak ditemukan atau Anda tidak memiliki akses.', 'jne-shipment' ) . '</p>';
			return;
		}

		$awb          = $order->get_meta( '_jne_awb' );
		$status       = $order->get_meta( '_jne_status' );
		$last_desc    = $order->get_meta( '_jne_last_status_desc' );
		$history      = $order->get_meta( '_jne_tracking_history' );
		$history      = is_array( $history ) ? array_reverse( $history ) : array();
		$is_delivered = 'jne-delivered' === $order->get_status();
		$is_shipping  = 'jne-shipping' === $order->get_status();

		?>
		<p>
			<a href="<?php echo esc_url( wc_get_endpoint_url( self::ENDPOINT, '', wc_get_page_permalink( 'myaccount' ) ) ); ?>">
				&larr; <?php esc_html_e( 'Kembali ke daftar', 'jne-shipment' ); ?>
			</a>
		</p>

		<h3>
			<?php
			printf(
				/* translators: %s order number */
				esc_html__( 'Lacak Kiriman - Pesanan #%s', 'jne-shipment' ),
				esc_html( $order->get_order_number() )
			);
			?>
		</h3>

		<div class="jne-tracking-detail" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
			<p><strong><?php esc_html_e( 'No. Resi:', 'jne-shipment' ); ?></strong> <?php echo esc_html( $awb ? $awb : '-' ); ?></p>
			<p>
				<strong><?php esc_html_e( 'Status:', 'jne-shipment' ); ?></strong>
				<span id="jne-customer-status"><?php echo esc_html( $this->format_status_label( $order, $status ) ); ?></span>
			</p>
			<?php if ( $last_desc ) : ?>
				<p id="jne-customer-last-desc"><em><?php echo esc_html( $last_desc ); ?></em></p>
			<?php endif; ?>

			<p>
				<button type="button" class="woocommerce-button button" id="jne-customer-track-btn">
					<?php esc_html_e( 'Perbarui Status', 'jne-shipment' ); ?>
				</button>

				<?php if ( $is_shipping && ! $is_delivered ) : ?>
					<button type="button" class="woocommerce-button button alt" id="jne-customer-receive-btn">
						<?php esc_html_e( 'Konfirmasi Diterima', 'jne-shipment' ); ?>
					</button>
				<?php endif; ?>
			</p>

			<p id="jne-customer-result" style="display:none;"></p>

			<h4><?php esc_html_e( 'Riwayat Pengiriman', 'jne-shipment' ); ?></h4>
			<ol class="jne-tracking-timeline" id="jne-customer-history">
				<?php if ( empty( $history ) ) : ?>
					<li><?php esc_html_e( 'Belum ada riwayat tracking.', 'jne-shipment' ); ?></li>
				<?php else : ?>
					<?php foreach ( $history as $item ) : ?>
						<li>
							<span class="jne-history-date"><?php echo esc_html( $item['date'] ?? '' ); ?></span>
							<span class="jne-history-desc"><?php echo esc_html( $item['desc'] ?? '' ); ?></span>
						</li>
					<?php endforeach; ?>
				<?php endif; ?>
			</ol>
		</div>
		<?php
	}

	private function format_status_label( $order, $raw_status ) {
		if ( 'jne-delivered' === $order->get_status() ) {
			return __( 'Diterima (Delivered)', 'jne-shipment' );
		}
		if ( $raw_status ) {
			return $raw_status;
		}
		return __( 'Belum ada update', 'jne-shipment' );
	}

	/**
	 * AJAX: customer requests a fresh tracking check for their own order.
	 */
	public function ajax_customer_track() {
		check_ajax_referer( 'jne_shipment_customer', 'nonce' );

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = $this->get_owned_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Pesanan tidak ditemukan.', 'jne-shipment' ) ) );
		}

		$awb = $order->get_meta( '_jne_awb' );
		if ( empty( $awb ) ) {
			wp_send_json_error( array( 'message' => __( 'Nomor resi belum tersedia.', 'jne-shipment' ) ) );
		}

		$result = JNE_Shipment_Api::track_awb( $awb, $order_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Gagal memuat status terbaru. Coba lagi nanti.', 'jne-shipment' ) ) );
		}

		JNE_Shipment_Order_Meta::apply_tracking_result( $order_id, $result );

		wp_send_json_success(
			array(
				'status'        => $this->format_status_label( wc_get_order( $order_id ), $order->get_meta( '_jne_status' ) ),
				'desc'          => $order->get_meta( '_jne_last_status_desc' ),
				'history'       => array_reverse( is_array( $order->get_meta( '_jne_tracking_history' ) ) ? $order->get_meta( '_jne_tracking_history' ) : array() ),
				'is_delivered'  => 'jne-delivered' === wc_get_order( $order_id )->get_status(),
			)
		);
	}

	/**
	 * AJAX: customer confirms receipt ("finish/receive" action) — moves the
	 * order to "JNE - Delivered" status, distinct from the automatic API-driven
	 * delivered detection, and logs who confirmed it.
	 */
	public function ajax_customer_receive() {
		check_ajax_referer( 'jne_shipment_customer', 'nonce' );

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = $this->get_owned_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Pesanan tidak ditemukan.', 'jne-shipment' ) ) );
		}

		if ( 'jne-delivered' === $order->get_status() ) {
			wp_send_json_error( array( 'message' => __( 'Pesanan ini sudah ditandai selesai.', 'jne-shipment' ) ) );
		}

		if ( 'jne-shipping' !== $order->get_status() ) {
			wp_send_json_error( array( 'message' => __( 'Pesanan belum berstatus sedang dikirim.', 'jne-shipment' ) ) );
		}

		$order->update_status( 'jne-delivered', __( 'Dikonfirmasi diterima oleh pembeli via halaman Lacak Kiriman.', 'jne-shipment' ) );
		$order->update_meta_data( '_jne_status', 'DELIVERED (dikonfirmasi pembeli)' );
		$order->save();

		JNE_Shipment_Logger::log( 'minimal', 'general', 'Order dikonfirmasi diterima oleh pembeli (customer_id: ' . get_current_user_id() . ')', array(), $order_id );

		wp_send_json_success(
			array(
				'message' => __( 'Terima kasih! Pesanan telah ditandai sebagai diterima.', 'jne-shipment' ),
				'status'  => $this->format_status_label( wc_get_order( $order_id ), '' ),
			)
		);
	}

	private function get_owned_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return null;
		}
		if ( ! is_user_logged_in() || $order->get_customer_id() !== get_current_user_id() ) {
			return null;
		}
		return $order;
	}
}
