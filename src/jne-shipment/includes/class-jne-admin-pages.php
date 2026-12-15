<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JNE_Shipment_Admin_Pages {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_pages() {
		add_submenu_page(
			'woocommerce',
			__( 'JNE Shipment List', 'jne-shipment' ),
			__( 'JNE Shipments', 'jne-shipment' ),
			'manage_woocommerce',
			'jne-shipment-list',
			array( $this, 'render_shipment_list_page' )
		);

		add_submenu_page(
			'woocommerce',
			__( 'JNE Shipment Log', 'jne-shipment' ),
			__( 'JNE Log', 'jne-shipment' ),
			'manage_woocommerce',
			'jne-shipment-log',
			array( $this, 'render_log_page' )
		);
	}

	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'woocommerce_page_jne-shipment-list', 'woocommerce_page_jne-shipment-log' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'jne-admin', JNE_SHIPMENT_URL . 'admin/css/admin.css', array(), JNE_SHIPMENT_VERSION );
		wp_enqueue_script( 'jne-admin-list', JNE_SHIPMENT_URL . 'admin/js/admin-list.js', array( 'jquery' ), JNE_SHIPMENT_VERSION, true );
		wp_localize_script(
			'jne-admin-list',
			'JNEAdminList',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'jne_shipment_admin' ),
				'i18n'     => array(
					'confirm_cancel' => __( 'Yakin ingin membatalkan order ini?', 'jne-shipment' ),
					'confirm_finish' => __( 'Tandai order ini sebagai selesai (Delivered)?', 'jne-shipment' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/*  Shipment List Page                                               */
	/* ---------------------------------------------------------------- */

	public function render_shipment_list_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin.', 'jne-shipment' ) );
		}

		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore
		$status   = isset( $_GET['jne_status_filter'] ) ? sanitize_key( wp_unslash( $_GET['jne_status_filter'] ) ) : ''; // phpcs:ignore
		$per_page = 20;

		$statuses = $status ? array( $status ) : array( 'jne-shipping', 'jne-delivered', 'processing' );

		$query_args = array(
			'status' => $statuses,
			'limit'  => $per_page,
			'page'   => $paged,
			'meta_query' => array(
				array(
					'key'     => '_jne_awb',
					'compare' => 'EXISTS',
				),
			),
			'orderby' => 'date',
			'order'   => 'DESC',
		);

		$results     = wc_get_orders( array_merge( $query_args, array( 'paginate' => true ) ) );
		$orders      = $results->orders;
		$total_pages = $results->max_num_pages;

		?>
		<div class="wrap woocommerce">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'JNE Shipment List', 'jne-shipment' ); ?></h1>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=jne-shipment-list' ) ); ?>" class="<?php echo empty( $status ) ? 'current' : ''; ?>"><?php esc_html_e( 'Semua Aktif', 'jne-shipment' ); ?></a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'jne_status_filter', 'jne-shipping' ) ); ?>" class="<?php echo 'jne-shipping' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'Shipping', 'jne-shipment' ); ?></a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'jne_status_filter', 'jne-delivered' ) ); ?>" class="<?php echo 'jne-delivered' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'Delivered', 'jne-shipment' ); ?></a></li>
			</ul>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Order', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Pelanggan', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'AWB', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Status Order', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Status JNE', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Terakhir Update', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Aksi', 'jne-shipment' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $orders ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'Tidak ada order dengan AWB JNE ditemukan.', 'jne-shipment' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $orders as $order ) : ?>
							<?php
							$awb          = $order->get_meta( '_jne_awb' );
							$jne_status   = $order->get_meta( '_jne_status' );
							$last_desc    = $order->get_meta( '_jne_last_status_desc' );
							$can_cancel   = ! in_array( strtoupper( (string) $jne_status ), array( 'ON PROCESS', 'ON TRANSIT', 'DELIVERED' ), true );
							$is_delivered = 'jne-delivered' === $order->get_status();
							?>
							<tr data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
								<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a></td>
								<td><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></td>
								<td><?php echo esc_html( $awb ? $awb : '-' ); ?></td>
								<td><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></td>
								<td>
									<?php echo esc_html( $jne_status ? $jne_status : __( 'Belum dicek', 'jne-shipment' ) ); ?>
									<?php if ( $last_desc ) : ?>
										<br/><small><?php echo esc_html( $last_desc ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $order->get_date_modified() ? $order->get_date_modified()->date_i18n( 'd M Y H:i' ) : '-' ); ?></td>
								<td class="jne-actions">
									<button class="button button-small jne-list-action" data-action="track" title="<?php esc_attr_e( 'Cek Status', 'jne-shipment' ); ?>"><?php esc_html_e( 'Cek Status', 'jne-shipment' ); ?></button>
									<?php if ( ! $is_delivered ) : ?>
										<button class="button button-small jne-list-action" data-action="finish" title="<?php esc_attr_e( 'Selesaikan', 'jne-shipment' ); ?>"><?php esc_html_e( 'Selesaikan', 'jne-shipment' ); ?></button>
									<?php endif; ?>
									<?php if ( $can_cancel && ! $is_delivered ) : ?>
										<button class="button button-small button-link-delete jne-list-action" data-action="cancel" title="<?php esc_attr_e( 'Batalkan', 'jne-shipment' ); ?>"><?php esc_html_e( 'Batalkan', 'jne-shipment' ); ?></button>
									<?php endif; ?>
									<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=jne-shipment-log&order_id=' . $order->get_id() ) ); ?>"><?php esc_html_e( 'Lihat Log', 'jne-shipment' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $total_pages,
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------- */
	/*  Global / Per-order Log Page                                       */
	/* ---------------------------------------------------------------- */

	public function render_log_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin.', 'jne-shipment' ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore
		$level    = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore
		$source   = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore

		$result = JNE_Shipment_Logger::get_logs(
			array(
				'order_id' => $order_id,
				'level'    => $level,
				'source'   => $source,
				'search'   => $search,
				'paged'    => $paged,
				'per_page' => 30,
			)
		);

		$rows        = $result['rows'];
		$total       = $result['total'];
		$total_pages = ceil( $total / 30 );

		?>
		<div class="wrap woocommerce">
			<h1 class="wp-heading-inline">
				<?php
				if ( $order_id ) {
					printf(
						/* translators: %d order id */
						esc_html__( 'JNE Log - Order #%d', 'jne-shipment' ),
						absint( $order_id )
					);
				} else {
					esc_html_e( 'JNE Shipment Log (Global)', 'jne-shipment' );
				}
				?>
			</h1>

			<form method="get">
				<input type="hidden" name="page" value="jne-shipment-log" />
				<?php if ( $order_id ) : ?>
					<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>" />
				<?php endif; ?>
				<p class="search-box" style="display:flex; gap:8px; align-items:center; margin:1em 0;">
					<select name="level">
						<option value=""><?php esc_html_e( 'Semua Level', 'jne-shipment' ); ?></option>
						<?php foreach ( array( 'error', 'minimal', 'debug', 'verbose' ) as $lvl ) : ?>
							<option value="<?php echo esc_attr( $lvl ); ?>" <?php selected( $level, $lvl ); ?>><?php echo esc_html( ucfirst( $lvl ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="source">
						<option value=""><?php esc_html_e( 'Semua Sumber', 'jne-shipment' ); ?></option>
						<?php foreach ( array( 'tariff', 'tracking', 'awb', 'cron', 'general' ) as $src ) : ?>
							<option value="<?php echo esc_attr( $src ); ?>" <?php selected( $source, $src ); ?>><?php echo esc_html( ucfirst( $src ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Cari pesan...', 'jne-shipment' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'jne-shipment' ); ?></button>
					<?php if ( $order_id ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=jne-shipment-log' ) ); ?>"><?php esc_html_e( 'Lihat Semua (Global)', 'jne-shipment' ); ?></a>
					<?php endif; ?>
				</p>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:140px;"><?php esc_html_e( 'Waktu', 'jne-shipment' ); ?></th>
						<th style="width:80px;"><?php esc_html_e( 'Order', 'jne-shipment' ); ?></th>
						<th style="width:80px;"><?php esc_html_e( 'Level', 'jne-shipment' ); ?></th>
						<th style="width:90px;"><?php esc_html_e( 'Sumber', 'jne-shipment' ); ?></th>
						<th><?php esc_html_e( 'Pesan', 'jne-shipment' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'Tidak ada log ditemukan.', 'jne-shipment' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row->created_at ); ?></td>
								<td>
									<?php if ( $row->order_id ) : ?>
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=jne-shipment-log&order_id=' . $row->order_id ) ); ?>">#<?php echo esc_html( $row->order_id ); ?></a>
									<?php else : ?>
										-
									<?php endif; ?>
								</td>
								<td><span class="jne-log-level jne-log-level-<?php echo esc_attr( $row->level ); ?>"><?php echo esc_html( strtoupper( $row->level ) ); ?></span></td>
								<td><?php echo esc_html( $row->source ); ?></td>
								<td>
									<?php echo esc_html( $row->message ); ?>
									<?php if ( ! empty( $row->context ) ) : ?>
										<details>
											<summary><?php esc_html_e( 'Detail', 'jne-shipment' ); ?></summary>
											<pre style="white-space:pre-wrap;word-break:break-all;"><?php echo esc_html( $row->context ); ?></pre>
										</details>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%' ),
									'format'  => '',
									'current' => $paged,
									'total'   => $total_pages,
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
