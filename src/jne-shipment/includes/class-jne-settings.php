<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a "JNE Shipment" settings tab under WooCommerce > Settings,
 * fully native to WC Settings API (compatible styling/behaviour).
 */
class JNE_Shipment_Settings {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_settings_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_jne_shipment', array( $this, 'settings_tab' ) );
		add_action( 'woocommerce_update_options_jne_shipment', array( $this, 'update_settings' ) );
		add_action( 'woocommerce_admin_field_jne_test_connection', array( $this, 'render_test_connection_field' ) );
		add_action( 'woocommerce_admin_field_jne_region_select', array( $this, 'render_region_select_field' ) );
		add_action( 'woocommerce_admin_field_jne_region_status', array( $this, 'render_region_status_field' ) );
		add_action( 'woocommerce_admin_field_jne_branch_preview', array( $this, 'render_branch_preview_field' ) );
		add_action( 'woocommerce_admin_field_jne_status_checkboxes', array( $this, 'render_status_checkboxes_field' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( 'woocommerce_page_wc-settings' !== $hook || ! isset( $_GET['tab'] ) || 'jne_shipment' !== $_GET['tab'] ) { // phpcs:ignore
			return;
		}
		wp_enqueue_script( 'jne-region-autocomplete', JNE_SHIPMENT_URL . 'admin/js/region-autocomplete.js', array( 'jquery' ), JNE_SHIPMENT_VERSION, true );
		wp_localize_script(
			'jne-region-autocomplete',
			'JNERegionData',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'jne_shipment_admin' ),
			)
		);
		wp_enqueue_style( 'jne-admin', JNE_SHIPMENT_URL . 'admin/css/admin.css', array(), JNE_SHIPMENT_VERSION );
	}

	public function add_settings_tab( $tabs ) {
		$tabs['jne_shipment'] = __( 'JNE Shipment', 'jne-shipment' );
		return $tabs;
	}

	public function get_settings() {
		return array(
			array(
				'title' => __( 'Pengaturan API JNE', 'jne-shipment' ),
				'type'  => 'title',
				'desc'  => __( 'Konfigurasi koneksi ke API JNE (Tariff, Tracking, Pickup/AWB). Semua nilai dapat diubah kapan saja.', 'jne-shipment' ),
				'id'    => 'jne_shipment_general',
			),
			array(
				'title'   => __( 'Environment', 'jne-shipment' ),
				'id'      => 'jne_shipment_env',
				'type'    => 'select',
				'options' => array(
					'sandbox' => __( 'Sandbox', 'jne-shipment' ),
					'live'    => __( 'Live / Production', 'jne-shipment' ),
				),
				'default' => 'sandbox',
			),
			array(
				'title'    => __( 'Username API', 'jne-shipment' ),
				'id'       => 'jne_shipment_username',
				'type'     => 'text',
				'desc'     => __( 'Diberikan JNE via email (mis. TESTAPI untuk sandbox).', 'jne-shipment' ),
				'desc_tip' => true,
			),
			array(
				'title'    => __( 'API Key', 'jne-shipment' ),
				'id'       => 'jne_shipment_api_key',
				'type'     => 'password',
				'desc'     => __( 'API key JNE Anda.', 'jne-shipment' ),
				'desc_tip' => true,
			),
			array(
				'title'    => __( 'Kode Origin (Kota Asal - Tarif)', 'jne-shipment' ),
				'id'       => 'jne_shipment_origin_code',
				'type'     => 'jne_region_select',
				'region_type' => 'origin',
				'desc'     => __( 'Kode tarif asal lokasi toko Anda (dipilih dari data JNE), dipakai untuk hitung ongkir. Pilih sekali sesuai lokasi toko.', 'jne-shipment' ),
				'desc_tip' => true,
			),
			array(
				'type' => 'jne_branch_preview',
				'id'   => 'jne_shipment_branch_preview_field',
			),
			array(
				'title'    => __( 'Customer ID JNE (CUST_ID)', 'jne-shipment' ),
				'id'       => 'jne_shipment_cust_id',
				'type'     => 'text',
				'desc'     => __( 'Opsional, maks 10 karakter. Kosongkan untuk memakai Username API.', 'jne-shipment' ),
				'desc_tip' => true,
				'custom_attributes' => array( 'maxlength' => 10 ),
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_general' ),

			array(
				'title' => __( 'Data Pengirim (Pickup / Shipper)', 'jne-shipment' ),
				'type'  => 'title',
				'desc'  => __( 'Dipakai saat membuat resi (API Pickup/Cashless). Semua kolom wajib menurut JNE. Kolom kosong memakai alamat toko di WooCommerce > Settings > General, kecuali Telepon yang wajib diisi di sini.', 'jne-shipment' ),
				'id'    => 'jne_shipment_shipper',
			),
			array(
				'title'             => __( 'Nama Pengirim', 'jne-shipment' ),
				'id'                => 'jne_shipment_shipper_name',
				'type'              => 'text',
				'placeholder'       => get_bloginfo( 'name' ),
				'desc'              => __( 'Maks 20 karakter untuk kontak (lebih panjang akan dipotong).', 'jne-shipment' ),
				'desc_tip'          => true,
				'custom_attributes' => array( 'maxlength' => 30 ),
			),
			array(
				'title'             => __( 'Telepon Pengirim', 'jne-shipment' ),
				'id'                => 'jne_shipment_shipper_phone',
				'type'              => 'text',
				'placeholder'       => '6281234567890',
				'desc'              => __( 'Wajib. Dipakai untuk PICKUP_PIC_PHONE & SHIPPER_PHONE.', 'jne-shipment' ),
				'desc_tip'          => true,
				'custom_attributes' => array( 'maxlength' => 30 ),
			),
			array(
				'title'       => __( 'Alamat Pengirim', 'jne-shipment' ),
				'id'          => 'jne_shipment_shipper_address',
				'type'        => 'textarea',
				'placeholder' => trim( get_option( 'woocommerce_store_address', '' ) . ' ' . get_option( 'woocommerce_store_address_2', '' ) ),
				'css'         => 'width:400px;height:60px;',
			),
			array(
				'title'       => __( 'Kecamatan Pengirim', 'jne-shipment' ),
				'id'          => 'jne_shipment_shipper_district',
				'type'        => 'text',
				'placeholder' => 'mis. Palmerah',
			),
			array(
				'title'       => __( 'Kota Pengirim', 'jne-shipment' ),
				'id'          => 'jne_shipment_shipper_city',
				'type'        => 'text',
				'placeholder' => get_option( 'woocommerce_store_city', '' ),
			),
			array(
				'title'       => __( 'Provinsi Pengirim', 'jne-shipment' ),
				'id'          => 'jne_shipment_shipper_region',
				'type'        => 'text',
				'placeholder' => 'mis. DKI Jakarta',
			),
			array(
				'title'             => __( 'Kode Pos Pengirim', 'jne-shipment' ),
				'id'                => 'jne_shipment_shipper_zip',
				'type'              => 'text',
				'placeholder'       => get_option( 'woocommerce_store_postcode', '' ),
				'custom_attributes' => array( 'maxlength' => 5 ),
			),
			array(
				'title'    => __( 'Jam Pickup', 'jne-shipment' ),
				'id'       => 'jne_shipment_shipper_pickup_time',
				'type'     => 'time',
				'css'      => 'width:120px;',
				'desc'     => __( 'Dipakai untuk PICKUP_TIME (format HH:MM). Kosongkan untuk memakai jam saat resi dibuat.', 'jne-shipment' ),
				'desc_tip' => true,
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_shipper' ),

			array(
				'title' => __( 'Auto-Generate AWB', 'jne-shipment' ),
				'type'  => 'title',
				'desc'  => __( 'Pilih status order mana yang otomatis memicu pembuatan AWB (picking/resi) tanpa perlu klik manual. Order harus sudah punya Kode Tujuan, Kode Layanan, dan Berat terisi (otomatis jika berasal dari checkout) sebelum bisa di-generate. Kosongkan semua untuk menonaktifkan fitur ini (generate hanya lewat tombol manual di meta box order).', 'jne-shipment' ),
				'id'    => 'jne_shipment_auto_awb_info',
			),
			array(
				'type' => 'jne_status_checkboxes',
				'id'   => 'jne_shipment_auto_awb_statuses',
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_auto_awb_info' ),

			array(
				'title' => __( 'URL Endpoint', 'jne-shipment' ),
				'type'  => 'title',
				'desc'  => __( 'URL dasar API JNE. Ubah hanya jika JNE memberi endpoint berbeda.', 'jne-shipment' ),
				'id'    => 'jne_shipment_urls',
			),
			array(
				'title'   => __( 'Base URL (Sandbox)', 'jne-shipment' ),
				'id'      => 'jne_shipment_sandbox_url',
				'type'    => 'text',
				'default' => 'https://apiv2.jne.co.id:10202',
			),
			array(
				'title'   => __( 'Base URL (Live)', 'jne-shipment' ),
				'id'      => 'jne_shipment_live_url',
				'type'    => 'text',
				'default' => 'https://apiv2.jne.co.id:10205',
			),
			array(
				'title'   => __( 'Pickup/Cashless URL (Sandbox)', 'jne-shipment' ),
				'id'      => 'jne_shipment_pickup_sandbox_url',
				'type'    => 'text',
				'default' => 'https://apiv2.jne.co.id:10202/pickupcashless',
				'desc'    => __( 'Digunakan untuk generate AWB otomatis.', 'jne-shipment' ),
				'desc_tip' => true,
			),
			array(
				'title'   => __( 'Pickup/Cashless URL (Live)', 'jne-shipment' ),
				'id'      => 'jne_shipment_pickup_live_url',
				'type'    => 'text',
				'default' => 'https://apiv2.jne.co.id:10206/pickupcashless',
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_urls' ),

			array(
				'title' => __( 'Uji Koneksi', 'jne-shipment' ),
				'type'  => 'title',
				'id'    => 'jne_shipment_test',
			),
			array(
				'type' => 'jne_test_connection',
				'id'   => 'jne_shipment_test_button',
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_test' ),

			array(
				'title' => __( 'Logging & Cron', 'jne-shipment' ),
				'type'  => 'title',
				'id'    => 'jne_shipment_logging',
			),
			array(
				'title'   => __( 'Level Logging', 'jne-shipment' ),
				'id'      => 'jne_shipment_log_level',
				'type'    => 'select',
				'options' => array(
					'error'   => __( 'Error saja (minimal, direkomendasikan untuk produksi)', 'jne-shipment' ),
					'minimal' => __( 'Minimal (error + info penting)', 'jne-shipment' ),
					'debug'   => __( 'Debug (termasuk response API)', 'jne-shipment' ),
					'verbose' => __( 'Verbose (termasuk request API, paling detail)', 'jne-shipment' ),
				),
				'default' => 'error',
			),
			array(
				'title'             => __( 'Retensi Log (hari)', 'jne-shipment' ),
				'id'                => 'jne_shipment_log_retention_days',
				'type'              => 'number',
				'default'           => 30,
				'custom_attributes' => array( 'min' => 0, 'step' => 1 ),
				'desc'              => __( 'Log lebih lama dari ini akan otomatis dihapus. Isi 0 untuk menyimpan selamanya.', 'jne-shipment' ),
				'desc_tip'          => true,
			),
			array(
				'title'             => __( 'Interval Cek Status Otomatis (detik)', 'jne-shipment' ),
				'id'                => 'jne_shipment_cron_interval',
				'type'              => 'number',
				'default'           => 300,
				'custom_attributes' => array( 'min' => 60, 'step' => 60 ),
				'desc'              => __( 'Seberapa sering sistem mengecek status pengiriman order aktif (status "JNE - Shipping"). Minimal 60 detik.', 'jne-shipment' ),
				'desc_tip'          => true,
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_logging' ),

			array(
				'title' => __( 'Data Wilayah JNE', 'jne-shipment' ),
				'type'  => 'title',
				'desc'  => __( 'Data cabang, kode origin, dan kode tujuan (destinasi) JNE tersimpan lokal di database (diimpor dari data resmi JNE saat aktivasi plugin), sehingga tidak perlu mengetik manual.', 'jne-shipment' ),
				'id'    => 'jne_shipment_region_info',
			),
			array(
				'type' => 'jne_region_status',
				'id'   => 'jne_shipment_region_status_field',
			),
			array( 'type' => 'sectionend', 'id' => 'jne_shipment_region_info' ),
		);
	}

	public function settings_tab() {
		woocommerce_admin_fields( $this->get_settings() );
	}

	public function update_settings() {
		woocommerce_update_options( $this->get_settings() );

		// Explicitly persist the status-checkboxes field: it's a custom
		// field type not recognized by WC core's save routine, so we handle
		// it ourselves to avoid relying on WC's default-case fallback.
		$posted = isset( $_POST['jne_shipment_auto_awb_statuses'] ) ? (array) wp_unslash( $_POST['jne_shipment_auto_awb_statuses'] ) : array(); // phpcs:ignore
		update_option( 'jne_shipment_auto_awb_statuses', array_map( 'sanitize_key', $posted ) );

		// Reschedule cron if interval changed.
		if ( class_exists( 'JNE_Shipment_Cron' ) ) {
			JNE_Shipment_Cron::instance()->reschedule();
		}
	}

	public function render_test_connection_field( $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Tes Koneksi API', 'jne-shipment' ); ?></th>
			<td class="forminp">
				<button type="button" class="button" id="jne-test-connection-btn"><?php esc_html_e( 'Tes Sekarang', 'jne-shipment' ); ?></button>
				<span id="jne-test-connection-result" style="margin-left:10px;"></span>
				<p class="description"><?php esc_html_e( 'Menggunakan Kode Origin sebagai asal & tujuan (dummy) untuk memverifikasi username/API key & URL.', 'jne-shipment' ); ?></p>
				<script>
				jQuery(function($){
					$('#jne-test-connection-btn').on('click', function(e){
						e.preventDefault();
						var $btn = $(this), $result = $('#jne-test-connection-result');
						$btn.prop('disabled', true);
						$result.text('<?php echo esc_js( __( 'Menguji...', 'jne-shipment' ) ); ?>');
						$.post(ajaxurl, {
							action: 'jne_shipment_test_connection',
							nonce: '<?php echo esc_js( wp_create_nonce( 'jne_shipment_admin' ) ); ?>',
							origin: $('#jne_shipment_origin_code_code').val()
						}).done(function(resp){
							$result.text(resp.data && resp.data.message ? resp.data.message : (resp.success ? 'OK' : 'Gagal'));
							$result.css('color', resp.success ? 'green' : 'red');
						}).fail(function(){
							$result.text('<?php echo esc_js( __( 'Request gagal.', 'jne-shipment' ) ); ?>').css('color', 'red');
						}).always(function(){
							$btn.prop('disabled', false);
						});
					});
				});
				</script>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a searchable dropdown (autocomplete) backed by jne_origins or
	 * jne_branches tables, via the generic region-search AJAX endpoint.
	 * The underlying option value is stored in a hidden input named/ID'd
	 * exactly as $field['id'], keeping woocommerce_update_options() working
	 * unmodified; a visible "_code" text input provides the search UI.
	 */
	public function render_region_select_field( $field ) {
		$option_value = get_option( $field['id'], '' );
		$label        = $option_value ? JNE_Shipment_Region_Data::get_label( $field['region_type'], $option_value ) : '';
		$tooltip      = ! empty( $field['desc_tip'] ) ? wc_help_tip( $field['desc'] ) : '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field['id'] ); ?>_code"><?php echo esc_html( $field['title'] ); ?></label>
				<?php echo wp_kses_post( $tooltip ); ?>
			</th>
			<td class="forminp">
				<input
					type="text"
					id="<?php echo esc_attr( $field['id'] ); ?>_code"
					class="regular-text jne-region-autocomplete"
					data-region-type="<?php echo esc_attr( $field['region_type'] ); ?>"
					data-target="#<?php echo esc_attr( $field['id'] ); ?>"
					value="<?php echo esc_attr( $label ); ?>"
					placeholder="<?php esc_attr_e( 'Ketik untuk mencari...', 'jne-shipment' ); ?>"
					autocomplete="off"
				/>
				<input type="hidden" name="<?php echo esc_attr( $field['id'] ); ?>" id="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $option_value ); ?>" />
				<div class="jne-region-suggestions" style="display:none;"></div>
				<?php if ( empty( $field['desc_tip'] ) && ! empty( $field['desc'] ) ) : ?>
					<p class="description"><?php echo esc_html( $field['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public function render_region_status_field() {
		$counts = JNE_Shipment_Region_Data::counts();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status Data', 'jne-shipment' ); ?></th>
			<td class="forminp">
				<p>
					<?php
					printf(
						/* translators: 1: branch count, 2: origin count, 3: destination count */
						esc_html__( 'Cabang: %1$s data | Kode Origin: %2$s data | Kode Destinasi: %3$s data', 'jne-shipment' ),
						'<strong>' . esc_html( number_format_i18n( $counts['branches'] ) ) . '</strong>',
						'<strong>' . esc_html( number_format_i18n( $counts['origins'] ) ) . '</strong>',
						'<strong>' . esc_html( number_format_i18n( $counts['destinations'] ) ) . '</strong>'
					);
					?>
				</p>
				<button type="button" class="button" id="jne-reimport-region-btn"><?php esc_html_e( 'Impor Ulang Data', 'jne-shipment' ); ?></button>
				<span id="jne-reimport-region-result" style="margin-left:10px;"></span>
				<script>
				jQuery(function($){
					$('#jne-reimport-region-btn').on('click', function(e){
						e.preventDefault();
						var $btn = $(this), $result = $('#jne-reimport-region-result');
						$btn.prop('disabled', true);
						$result.text('<?php echo esc_js( __( 'Mengimpor ulang, mohon tunggu...', 'jne-shipment' ) ); ?>');
						$.post(ajaxurl, {
							action: 'jne_shipment_reimport_region_data',
							nonce: '<?php echo esc_js( wp_create_nonce( 'jne_shipment_admin' ) ); ?>'
						}).done(function(resp){
							$result.text(resp.data && resp.data.message ? resp.data.message : 'Selesai.');
							if (resp.success) { setTimeout(function(){ location.reload(); }, 1000); }
						}).always(function(){
							$btn.prop('disabled', false);
						});
					});
				});
				</script>
			</td>
		</tr>
		<?php
	}

	/**
	 * Displays the auto-derived branch code (first 3 chars of Origin Code +
	 * "000") — read-only info, not a stored option. Actual computation
	 * happens on the fly wherever the branch code is needed (see
	 * JNE_Shipment_Api::derive_branch_code()).
	 */
	public function render_branch_preview_field() {
		$origin = get_option( 'jne_shipment_origin_code', '' );
		$branch = JNE_Shipment_Api::derive_branch_code( $origin );
		$label  = $branch ? JNE_Shipment_Region_Data::get_label( 'branch', $branch ) : '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Kode Cabang JNE (Branch)', 'jne-shipment' ); ?></th>
			<td class="forminp">
				<?php if ( $branch ) : ?>
					<p><code style="font-size:14px;"><?php echo esc_html( $branch ); ?></code> <?php echo esc_html( $label && $label !== $branch ? '- ' . $label : '' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Akan terisi otomatis setelah Kode Origin di atas dipilih & disimpan.', 'jne-shipment' ); ?></p>
				<?php endif; ?>
				<p class="description">
					<?php esc_html_e( 'Dihitung otomatis: 3 karakter awal Kode Origin + "000" (contoh: CBN20300 → CBN000). Tidak perlu diisi manual.', 'jne-shipment' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Checkbox list of all WooCommerce order statuses (including the
	 * plugin's own "JNE - Shipping" / "JNE - Delivered"), for choosing which
	 * status transitions should auto-trigger AWB generation. Saves as a
	 * plain array via WC_Admin_Settings' default handling (field id used as
	 * the checkbox name with [] suffix), same as any other custom field type
	 * not explicitly handled in WC core's save switch.
	 */
	public function render_status_checkboxes_field() {
		$field_id = 'jne_shipment_auto_awb_statuses';
		$selected = get_option( $field_id, array() );
		$selected = is_array( $selected ) ? $selected : array();

		$all_statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Auto-Generate AWB pada Status', 'jne-shipment' ); ?></th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php esc_html_e( 'Auto-Generate AWB pada Status', 'jne-shipment' ); ?></span></legend>
					<?php foreach ( $all_statuses as $status_key => $label ) : ?>
						<?php $slug = str_replace( 'wc-', '', $status_key ); ?>
						<label style="display:block;margin-bottom:4px;">
							<input
								type="checkbox"
								name="<?php echo esc_attr( $field_id ); ?>[]"
								value="<?php echo esc_attr( $slug ); ?>"
								<?php checked( in_array( $slug, $selected, true ) ); ?>
							/>
							<?php echo wp_kses_post( $label ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<?php
	}
}
