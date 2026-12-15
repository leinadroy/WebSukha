<?php
/**
 * Plugin Name: JNE Shipment for WooCommerce
 * Plugin URI: https://appapp.id
 * Description: Integrasi JNE (Cek Tarif, Tracking, Generate AWB) untuk WooCommerce. Konfigurasi via WooCommerce Settings, log global & per-order, auto update status via cron queue, dan dukungan REST API.
 * Version: 1.1.2
 * Author: Appapp.id
 * Text Domain: jne-shipment
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JNE_SHIPMENT_VERSION', '1.1.2' );
define( 'JNE_SHIPMENT_FILE', __FILE__ );
define( 'JNE_SHIPMENT_PATH', plugin_dir_path( __FILE__ ) );
define( 'JNE_SHIPMENT_URL', plugin_dir_url( __FILE__ ) );
define( 'JNE_SHIPMENT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check WooCommerce is active before doing anything.
 */
function jne_shipment_woocommerce_missing_notice() {
	echo '<div class="notice notice-error"><p>';
	esc_html_e( 'JNE Shipment for WooCommerce membutuhkan plugin WooCommerce aktif.', 'jne-shipment' );
	echo '</p></div>';
}

function jne_shipment_init_plugin() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'jne_shipment_woocommerce_missing_notice' );
		return;
	}

	// Bundled Action Scheduler (safe to load; Woo/other plugins auto-detect latest version).
	if ( ! class_exists( 'ActionScheduler' ) ) {
		require_once JNE_SHIPMENT_PATH . 'lib/action-scheduler/action-scheduler.php';
	}

	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-logger.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-region-data.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-api.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-order-statuses.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-settings.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-shipping-method.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-order-data.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-order-meta.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-cron.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-admin-pages.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-rest-api.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-ajax.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-myaccount.php';
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-checkout-destination.php';

	JNE_Shipment_Logger::instance();
	JNE_Shipment_Order_Statuses::instance();
	JNE_Shipment_Settings::instance();
	JNE_Shipment_Order_Meta::instance();
	JNE_Shipment_Cron::instance();
	JNE_Shipment_Admin_Pages::instance();
	JNE_Shipment_Rest_Api::instance();
	JNE_Shipment_Ajax::instance();
	JNE_Shipment_My_Account::instance();
	JNE_Shipment_Checkout_Destination::instance();

	// Ensure region data tables/import exist even if plugin was updated
	// in-place without triggering the activation hook again.
	if ( get_option( 'jne_shipment_region_data_version', '' ) !== JNE_Shipment_Region_Data::DATA_VERSION ) {
		JNE_Shipment_Region_Data::create_tables();
		JNE_Shipment_Region_Data::maybe_import();
	}

	add_filter(
		'woocommerce_shipping_methods',
		function ( $methods ) {
			$methods['jne_shipment'] = 'JNE_Shipment_Shipping_Method';
			return $methods;
		}
	);
}
add_action( 'plugins_loaded', 'jne_shipment_init_plugin', 20 );

/**
 * Activation: create log table + default options.
 */
function jne_shipment_activate() {
	require_once JNE_SHIPMENT_PATH . 'includes/class-jne-install.php';
	JNE_Shipment_Install::install();

	// Register the My Account "jne-tracking" endpoint before flushing rules.
	add_rewrite_endpoint( 'jne-tracking', EP_ROOT | EP_PAGES );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'jne_shipment_activate' );

function jne_shipment_deactivate() {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'jne_shipment_check_all_active' );
	}
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'jne_shipment_deactivate' );

/**
 * Declare HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_filter( 'woocommerce_package_rates', 'log_available_shipping_methods', 10, 2 );

function log_available_shipping_methods( $rates, $package ) {
    // 1. Ambil data penting dari session/order saat ini
    $destination = $package['destination']; // Negara, Provinsi, Kota, Kode Pos
    $cart_total  = $package['contents_cost']; // Total belanjaan
    
    // 2. Format pesan log yang ingin dicatat
    $log_data  = "\n=== LOG SHIPPING METHODS FOR CURRENT SESSION ===" . PHP_EOL;
    $log_data .= "Tujuan: " . $destination['city'] . ", " . $destination['state'] . " " . $destination['postcode'] . PHP_EOL;
    $log_data .= "Total Belanja: " . $cart_total . PHP_EOL;
    $log_data .= "Daftar Ekspedisi Tersedia:" . PHP_EOL;

    if ( ! empty( $rates ) ) {
        foreach ( $rates as $rate_id => $rate ) {
            $log_data .= sprintf(
                "- ID: %s | Label: %s | Biaya: %s\n",
                $rate->get_id(),
                $rate->get_label(),
                $rate->get_cost()
            );
        }
    } else {
        $log_data .= "- Tidak ada opsi pengiriman yang tersedia.\n";
    }

    // 3. Catat ke WooCommerce Logger
    $logger  = wc_get_logger();
    $context = array( 'source' => 'shipping-session-log' );
    $logger->info( $log_data, $context );

    return $rates; // Kembalikan $rates agar checkout/cart tetap berjalan normal
}