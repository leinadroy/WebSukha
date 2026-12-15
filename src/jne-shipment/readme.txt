=== JNE Shipment for WooCommerce ===
Requires at least: 5.8
Requires PHP: 7.4
Tested up to: 6.6
Requires Plugins: woocommerce

Integrasi JNE (Cek Tarif, Tracking, Generate AWB) untuk WooCommerce.

== Fitur ==
1. Cek Tarif JNE — sebagai WooCommerce Shipping Method di checkout + REST API publik.
2. Trace Tracking JNE — per order (meta box) + REST API + auto-update via cron/queue (Action Scheduler).
3. Semua endpoint URL & kredensial (username/API key) dapat dikonfigurasi.
4. Pengaturan utama terintegrasi di WooCommerce > Settings > JNE Shipment (native WC Settings API).
5. Halaman WooCommerce > JNE Shipments — daftar order dengan resi, aksi Cek Status / Selesaikan / Batalkan.
6. Halaman WooCommerce > JNE Log — log global & per-order (klik "Lihat Log" pada order), level: error/minimal/debug/verbose.
7. Cron otomatis (interval dikonfigurasi di Settings) memindai order berstatus "JNE - Shipping" dan mengecek status via queue Action Scheduler (bundled, tanpa dependency composer manual).
8. Status order baru: "JNE - Shipping" dan "JNE - Delivered" (delivered otomatis di-set dari hasil tracking API JNE = DELIVERED).
9. Kompatibel HPOS (High-Performance Order Storage) WooCommerce.
10. Halaman "Lacak Kiriman" di My Account pembeli — daftar pesanan + AWB, detail riwayat tracking, tombol "Perbarui Status", dan aksi "Konfirmasi Diterima" (finish/receive) oleh pembeli sendiri (hanya muncul saat status "JNE - Shipping").

== Instalasi ==
1. Upload & aktifkan plugin seperti biasa (Plugins > Add New > Upload Plugin), atau extract ke wp-content/plugins/.
2. Pastikan WooCommerce aktif.
3. Buka WooCommerce > Settings > JNE Shipment, isi Username, API Key, Origin Code, dan pilih Environment (Sandbox/Live).
4. Klik "Tes Sekarang" untuk verifikasi koneksi.
5. Aktifkan shipping method "JNE Shipment" di WooCommerce > Settings > Shipping > (zona pengiriman) > Add shipping method.
6. Untuk resi otomatis, isi Kode Tujuan, Kode Layanan, dan Berat di meta box order lalu klik "Generate AWB Otomatis" (menggunakan API Pickup/Cashless JNE, TYPE=DROP).

== REST API ==
- GET  /wp-json/jne-shipment/v1/tariff?from=&thru=&weight=
- GET  /wp-json/jne-shipment/v1/track/{awb}
- GET  /wp-json/jne-shipment/v1/orders/{order_id}/tracking   (auth: pemilik order atau admin)
- POST /wp-json/jne-shipment/v1/orders/{order_id}/destination (auth: pemilik order atau admin)

== Kode Layanan (Service: REG, YES, JTR) ==
JNE hanya memiliki 3 keluarga layanan inti yang berlaku di semua rute: REG (Reguler), YES (Yakin Esok
Sampai), dan JTR (JNE Trucking). Kode lengkap yang dikembalikan API Cek Tarif (mis. REG19, YES19) selalu
merujuk balik ke salah satu dari 3 ini lewat field service_display, jadi daftar checklist di Shipping
Method (WooCommerce > Settings > Shipping > [zona] > JNE Shipment) sudah tetap berisi REG/YES/JTR —
admin tinggal centang mana yang ingin ditampilkan ke customer, tanpa perlu tahu kode dinamisnya.
Kosongkan semua centang untuk menampilkan seluruh layanan yang tersedia untuk tiap rute.

Untuk order manual (bukan dari checkout web), gunakan tombol "Cek Tarif" di meta box order untuk melihat
harga & memilih layanan secara langsung dari hasil API real-time.

== Kode Cabang (Branch) — Otomatis ==
Kode Cabang JNE (field BRANCH pada API Pickup/Cashless, mis. CBN000) TIDAK PERLU dipilih manual — plugin
menghitungnya otomatis dari 3 karakter awal Kode Origin + "000" (contoh: Kode Origin CBN20300 →
Kode Cabang CBN000). Nilai ini ditampilkan sebagai info read-only di WooCommerce > Settings > JNE
Shipment, dan dipakai otomatis setiap kali generate AWB.

== Auto-Generate AWB Berdasarkan Status Order ==
Di WooCommerce > Settings > JNE Shipment > bagian "Auto-Generate AWB", admin bisa mencentang status
order mana saja (termasuk status bawaan WooCommerce seperti Processing/Completed, maupun status
"JNE - Shipping"/"JNE - Delivered" dari plugin ini) yang akan otomatis memicu pembuatan AWB — tanpa
perlu klik manual di meta box order. Contoh: centang "Processing" agar setiap order yang diubah admin
ke status Processing langsung dibuatkan resi JNE (jika Kode Tujuan, Kode Layanan, dan Berat sudah
terisi — otomatis terisi bila order berasal dari checkout web).
Aturan:
- Hanya berjalan sekali per order: jika order sudah punya AWB, tidak akan digenerate ulang meski
  berpindah lagi ke status yang dicentang.
- Jika data belum lengkap saat auto-generate dicoba, kegagalan dicatat di JNE Log (bukan sebagai error
  yang menghentikan perubahan status) — admin bisa lengkapi data lalu generate manual dari meta box.
- Kosongkan semua centang untuk menonaktifkan fitur ini sepenuhnya (kembali ke generate manual saja).

== Data Wilayah (Cabang, Origin, Destinasi) ==
Plugin ini menyertakan data resmi JNE (cabang, kode origin/tarif asal, dan kode destinasi/tarif tujuan
hingga level kecamatan+kode pos) dalam custom table lokal, diimpor otomatis saat aktivasi:
- wp_jne_branches      (kode & nama cabang JNE, mis. MGL000 - JNE MAGELANG)
- wp_jne_origins       (kode & nama tarif asal, mis. CBN20300 - MAJALENGKA)
- wp_jne_destinations  (provinsi/kota/kecamatan/kelurahan/kode pos -> kode tarif tujuan)

Perbedaan Kode Origin vs Kode Cabang (Branch):
- Kode Origin  = kode TARIF asal, dipilih manual sesuai lokasi toko (dipakai untuk hitung ongkos kirim).
- Kode Cabang  = kode KANTOR/CABANG JNE fisik yang memproses pickup/drop-off saat generate AWB — dihitung
  OTOMATIS dari Kode Origin (3 karakter awal + "000"), lihat bagian "Kode Cabang (Branch) — Otomatis" di
  atas. wp_jne_branches tetap disimpan untuk menampilkan nama cabang (jika kodenya cocok) sebagai info.

Kode Tujuan (Destinasi) per Order:
- Otomatis di checkout: sistem mencocokkan alamat pembeli (provinsi > kota > kode pos) ke tabel
  jne_destinations secara bertahap (paling spesifik ke paling umum). Jika hasilnya lebih dari satu
  kandidat (karena satu kode pos bisa mencakup beberapa kecamatan/kelurahan), pembeli akan diminta
  memilih kecamatan/kelurahan tujuan lewat dropdown yang muncul otomatis di halaman checkout.
- Di admin (meta box order): gunakan tombol "Cari dari Alamat Order" untuk mencocokkan otomatis dari
  alamat pengiriman order, atau ketik manual di kolom pencarian (autocomplete).
- Data dapat diimpor ulang kapan saja lewat tombol "Impor Ulang Data" di WooCommerce > Settings >
  JNE Shipment (berguna jika Anda mengganti file data/*.csv.gz dengan data JNE yang lebih baru).

== Catatan Update ==
- Setelah update/instalasi, endpoint "Lacak Kiriman" di My Account membutuhkan permalink di-refresh.
  Ini sudah otomatis dijalankan (flush_rewrite_rules) saat plugin diaktifkan. Jika halaman 404, buka
  Settings > Permalinks dan klik "Save Changes" satu kali.
- Aksi "Konfirmasi Diterima" oleh pembeli hanya tersedia saat order berstatus "JNE - Shipping", dan akan
  memindahkan order ke "JNE - Delivered" + mencatat log bahwa konfirmasi berasal dari pembeli (bukan dari
  hasil auto-tracking API), sehingga bisa dibedakan di JNE Log/Order Notes.

== Catatan ==
- Kode tujuan (destination code) JNE adalah kode proprietary JNE (mis. BDO21216), bukan kode pos biasa.
  Untuk mapping otomatis dari alamat checkout ke kode JNE, gunakan filter `jne_shipment_resolve_destination_code`
  atau set session value `jne_destination_code` sebelum kalkulasi ongkir dijalankan.
- Payload "Generate AWB Otomatis" dapat disesuaikan lewat filter `jne_shipment_generate_awb_args`.
