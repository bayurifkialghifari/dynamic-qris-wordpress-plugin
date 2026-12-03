=== Karuhun QRIS for WordPress ===
Contributors: bayurifkialghifari
Tags: qris, woocommerce, payment gateway, kqris, indonesia
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.3
License: MIT
License URI: https://opensource.org/licenses/MIT

Terima pembayaran QRIS dinamis di WooCommerce atau WordPress biasa lewat gateway kqris.web.id.

== Description ==

Karuhun QRIS for WordPress menghubungkan situs WordPress Anda ke gateway [kqris.web.id](https://kqris.web.id). Plugin membuat QRIS dinamis untuk setiap transaksi, mengarahkan pembeli ke halaman pembayaran gateway, lalu mengonfirmasi pembayaran secara otomatis melalui webhook bertanda tangan HMAC-SHA256.

**Fitur utama**

* Gateway WooCommerce dengan status order on-hold dan penyelesaian otomatis setelah webhook lunas.
* Checkout untuk situs non-WooCommerce melalui shortcode `[dynamic_qris_checkout]`, dengan nominal tetap atau input nominal manual.
* Halaman informasi akun: saldo, status langganan, provider aktif, dan status sesi ShopeePay/GoPay.
* Log transaksi lengkap dengan tombol Cek Status manual.
* Log webhook dan idempotency berdasarkan header `x-karuhun-delivery`.
* Verifikasi signature `x-karuhun-signature` dan validasi nominal.
* API key hanya disimpan di server dan tidak pernah dikirim ke browser.

**Batasan**

* Hanya mendukung mata uang IDR.
* Gateway menambahkan kode unik harian, sehingga total yang dibayar bisa beberapa rupiah lebih tinggi dari total order.
* Setelah pembayaran, pembeli tetap berada di halaman sukses kqris.web.id karena API belum menyediakan parameter redirect balik ke toko.
* Provider aktif hanya dapat diubah melalui CMS kqris.web.id atau bot Telegram.

== Installation ==

1. Unggah folder plugin ke `/wp-content/plugins/`, atau unggah file ZIP melalui **Plugins → Add New → Upload Plugin**.
2. Aktifkan plugin melalui menu **Plugins**.
3. Buka **Karuhun QRIS → Pengaturan**, isi API key dari [CMS kqris.web.id](https://kqris.web.id/cms) atau bot [@karuhunqris_bot](https://t.me/karuhunqris_bot).
4. Klik **Tes Koneksi Sekarang**.
5. Salin **Webhook Secret** dari halaman Webhook di CMS ke kolom **Webhook Secret**.
6. Untuk WooCommerce, aktifkan gateway **QRIS Dinamis** di **WooCommerce → Settings → Payments**.
7. Untuk WordPress biasa, buat halaman dan pasang shortcode `[dynamic_qris_checkout amount="50000" description="Invoice #123"]`, atau aktifkan input nominal manual di **Karuhun QRIS → Checkout**.

== Frequently Asked Questions ==

= Dari mana mendapatkan API key? =

Dari CMS kqris.web.id atau bot Telegram @karuhunqris_bot.

= Kenapa webhook secret harus disalin manual? =

API key tidak dapat mengambil webhook secret. Secret hanya ditampilkan di CMS kqris.web.id halaman Webhook.

= Kenapa nominal yang dibayar berbeda beberapa rupiah? =

Gateway menambahkan kode unik harian agar pembayaran dapat dicocokkan secara otomatis. Plugin memvalidasi nominal dasar dan menyimpan total pembayaran.

= Apakah pembeli kembali ke toko setelah membayar? =

Belum. API gateway belum menyediakan parameter redirect balik, jadi pembeli tetap di halaman sukses kqris.web.id. Status order tetap diperbarui melalui webhook.

= Apakah plugin mendukung PHP 8? =

Ya. Plugin kompatibel dengan PHP 7.4 sampai PHP 8.5, termasuk PHP 8.4 dan 8.5. Seluruh file di-lint pada PHP 8.5 dan diuji dengan PHPCompatibility.

= Mengapa muncul pesan "Callback URL tidak valid"? =

Gateway menolak callback yang mengarah ke localhost atau IP privat. Plugin otomatis tidak mengirim `callback_url` jika host situs tidak dapat diakses publik, sehingga transaksi tetap berjalan dan webhook memakai URL default dari CMS. Untuk pengujian webhook lokal, gunakan tunnel seperti ngrok atau Cloudflare Tunnel, lalu override lewat filter `dqris_callback_url`.

= Apakah plugin mendukung mata uang lain? =

Tidak. Plugin hanya mendukung IDR.

== Screenshots ==

1. Halaman informasi akun dan status provider.
2. Pengaturan koneksi dan webhook.
3. Log transaksi dengan aksi Cek Status.
4. Checkout shortcode di situs non-WooCommerce.

== Changelog ==

= 1.0.3 =
* Rebranding plugin menjadi Karuhun QRIS.
* Tes Koneksi memakai API key dan Base URL yang sedang diisi tanpa perlu menyimpan pengaturan dulu.
* `callback_url` tidak lagi dikirim jika situs berjalan di localhost, IP privat, atau hostname internal sehingga transaksi tidak gagal dengan pesan "Callback URL tidak valid".
* Filter baru `dqris_callback_url` untuk mengarahkan callback ke tunnel saat pengembangan lokal.
* Layout halaman admin dan checkout dirapikan agar memanfaatkan lebar layar.
* Halaman pembayaran gateway dibuka di tab baru; halaman checkout toko tetap terbuka.

= 1.0.2 =
* Dukungan eksplisit PHP 8.0–8.5, diuji dengan lint pada PHP 8.4 dan 8.5.
* Nonce checkout diperbarui lewat AJAX agar form tetap valid pada halaman yang di-cache.
* Transaksi pending yang melewati masa berlaku kini ditandai kedaluwarsa otomatis, termasuk saat Cek Status manual.
* Order WooCommerce yang belum dibayar dibatalkan otomatis ketika QRIS kedaluwarsa, dengan filter `dqris_cancel_expired_order` untuk menonaktifkannya.
* Fulfillment ulang kini memperbaiki order WooCommerce yang gagal diselesaikan pada percobaan sebelumnya.
* Validasi `total_amount` webhook dan penanganan respons non-2xx dari endpoint status sesi diperbaiki.
* Gateway WooCommerce tetap tersedia di halaman bayar ulang meskipun keranjang kosong.

= 1.0.1 =
* Memperbaiki idempotency key checkout yang bisa dipakai bersama oleh banyak pengunjung pada halaman yang di-cache.
* Memperbaiki validasi nominal minimum pada shortcode checkout dengan input nominal manual.
* Memperbaiki redirect error checkout agar tetap berada di host yang sama.
* Memperbaiki pengecekan status transaksi agar hasil tanpa perubahan baris tidak dianggap gagal.

= 1.0.0 =
* Rilis awal.
* Gateway WooCommerce dan checkout shortcode.
* Verifikasi webhook HMAC-SHA256 dan idempotency delivery.
* Halaman akun, log transaksi, log webhook, dan Cek Status manual.
