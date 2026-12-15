# WebSukha

Kode backend WordPress + WooCommerce untuk **BLM Livin Sukha** (`api.blmofficial.id`), toko yang melayani PWA Sukha di aplikasi Mandiri Livin.

## Isi repo

| Path | Isi |
|---|---|
| `src/jne-shipment/` | Source plugin **JNE Shipment for WooCommerce**: cek tarif, tracking, generate AWB |
| `jne-shipment/` | Rilis plugin JNE per versi (`.zip`) beserta diff antar versi |
| `paxel-shipping/` | Rilis plugin **Paxel Shipping** per versi (`.zip`) beserta diff |
| `snippets/` | Snippet PHP yang dipasang lewat plugin **Code Snippets** di production |
| `appapp-wc-api.zip` | Plugin **AppApp Woocommerce API**: REST API untuk PWA Sukha (login JWT, produk, cart, checkout) dan halaman *Settings → Sukha PWA* |
| `*-asli.zip` | Versi asli plugin sebelum dimodifikasi, sebagai pembanding |
| `blm-batasi-aksi-order.zip`, `blm-blokir-debug-log.zip` | Plugin kecil buatan sendiri |

## Snippets

### `sukha-pwa-shop-manager.php`

Snippet ini terpasang di production sebagai Code Snippets **#18** (scope: admin). Fungsinya memberi role **Shop manager** akses ke *Settings → Sukha PWA*, supaya Shop manager bisa membuka/menutup toko dan mengubah running text serta notice.

- Plugin AppApp mendaftarkan halaman itu dengan `add_options_page(..., 'manage_options', ...)`, sehingga untuk user tanpa `manage_options` halaman tersebut tidak pernah terdaftar.
- Untuk user yang punya `manage_woocommerce` tapi bukan admin, snippet ini mendaftarkan ulang halaman yang sama. Isinya dirender oleh fungsi bawaan plugin.
- Snippet ini juga mengizinkan Shop manager menyimpan form tersebut lewat filter `option_page_capability_sukha_pwa_settings`.
- Shop manager hanya melihat *Sukha PWA* di menu Settings. Halaman pengaturan WordPress lainnya tetap khusus admin.

Cara pasang: **Snippets → Add New**, tempel isi file tanpa baris `<?php`, pilih *Only run in administration area*, lalu aktifkan.

## Catatan

- **Bug yang diketahui:** di plugin AppApp, option `pwa_sukha_biller_code` terdaftar di grup `sukha_pwa_settings` tetapi tidak punya field di form. Akibatnya, setiap kali halaman Sukha PWA disimpan, nilainya dikosongkan. Option ini dipakai untuk `callback_url` di response checkout (`src/FullPlugin.php` di dalam `appapp-wc-api.zip`, sekitar baris 2472).
- **Jangan commit data sensitif.** API key disimpan di `wp-config.php` (`SUKHA_PRIVATE_KEY`, `SUKHA_PUBLIC_KEY`, `PAXEL_API_KEY`) atau di pengaturan plugin, bukan di repo. Laporan order (`.xlsx`), PDF, dan contoh payload sudah dikecualikan lewat `.gitignore`.
