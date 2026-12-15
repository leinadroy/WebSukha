<?php
/**
 * Beri akses Settings > Sukha PWA ke role Shop manager (manage_woocommerce).
 *
 * Plugin AppApp mendaftarkan halaman ini via add_options_page(..., 'manage_options', ...).
 * Untuk user tanpa manage_options, WordPress langsung menolak pendaftarannya,
 * jadi untuk Shop manager halaman didaftarkan ulang dengan capability manage_woocommerce.
 * Hasilnya: menu "Settings" muncul untuk Shop manager, hanya berisi "Sukha PWA".
 */
add_action( 'admin_menu', function () {
	if ( current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return; // Administrator tetap pakai menu bawaan plugin.
	}
	if ( ! class_exists( '\WPWCJWT\FullPlugin' ) ) {
		return;
	}

	global $_wp_submenu_nopriv;
	unset( $_wp_submenu_nopriv['options-general.php']['sukha-pwa-settings'] );

	add_options_page(
		'Sukha PWA Settings',
		'Sukha PWA',
		'manage_woocommerce',
		'sukha-pwa-settings',
		function () {
			// Render memakai fungsi bawaan plugin tanpa menjalankan constructor-nya lagi.
			$ref = new \ReflectionClass( '\WPWCJWT\FullPlugin' );
			$ref->newInstanceWithoutConstructor()->sukha_pwa_render_admin_page();
		}
	);
}, 999 );

// Izinkan Shop manager menyimpan form Sukha PWA (options.php).
add_filter( 'option_page_capability_sukha_pwa_settings', function () {
	return 'manage_woocommerce';
} );
