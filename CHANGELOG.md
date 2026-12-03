# Changelog

Semua perubahan penting pada proyek ini didokumentasikan di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
dan proyek ini memakai [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.3] - 2026-12-03

### Changed

- Rebranding nama plugin menjadi **Karuhun QRIS** tanpa mengubah slug, text domain, atau nama opsi agar upgrade tetap aman.
- Tombol **Tes Koneksi** memakai API key dan Base URL yang sedang diketik, jadi pengguna tidak perlu menyimpan pengaturan lebih dulu.
- Layout halaman admin dan checkout dirapikan agar memanfaatkan lebar layar dan tidak menyisakan ruang kosong besar.
- Halaman pembayaran gateway dibuka di tab baru untuk WooCommerce dan checkout shortcode. Halaman checkout toko tetap terbuka, dengan halaman perantara lokal sebagai fallback jika browser memblokir tab baru.

### Added

- Filter `dqris_callback_url` untuk mengganti callback URL, misalnya saat pengembangan lokal memakai ngrok atau Cloudflare Tunnel.

### Fixed

- `callback_url` tidak lagi dikirim ketika situs berjalan di localhost, IP privat, atau hostname internal. Gateway menolak host tersebut dengan pesan `Callback URL tidak valid`, yang sebelumnya membuat pembuatan transaksi gagal.

## [1.0.2] - 2026-12-03

### Added

- Dukungan eksplisit PHP 8.0–8.5; CI kini menguji lint pada PHP 7.4 hingga 8.5.
- Refresh nonce checkout melalui AJAX sehingga form tetap berfungsi pada halaman yang disajikan dari full-page cache.
- Filter `dqris_cancel_expired_order` untuk menonaktifkan pembatalan order WooCommerce saat QRIS kedaluwarsa.
- Hook `dqris_payment_expired` setelah transaksi ditandai kedaluwarsa.

### Fixed

- Transaksi pending yang melewati `expires_at` kini ditandai `expired` oleh event cron per jam, bukan hanya saat dicek manual.
- Order WooCommerce yang masih `on-hold`/`pending` dibatalkan otomatis ketika QRIS kedaluwarsa.
- Fulfillment ulang memperbaiki order WooCommerce yang sebelumnya gagal diselesaikan meskipun transaksi sudah `paid`.
- `total_amount` webhook yang lebih kecil dari nominal transaksi ditolak.
- Endpoint status sesi yang mengembalikan HTTP non-2xx tetap dapat membaca `data.token_status`.
- Gateway WooCommerce tidak lagi dianggap tidak tersedia di halaman bayar ulang saat keranjang kosong.
- Cookie checkout memakai domain string yang aman untuk `setcookie()`.

## [1.0.1] - 2026-12-03

### Fixed

- Idempotency key checkout tidak lagi dipakai bersama oleh banyak pengunjung pada halaman yang di-cache.
- Validasi nominal minimum shortcode checkout kini konsisten saat input nominal manual dipakai.
- Redirect error checkout dibatasi ke host yang sama agar tidak menjadi open redirect.
- Pengecekan status transaksi tidak lagi menganggap hasil tanpa perubahan baris sebagai kegagalan.
- Proses checkout tanpa JavaScript tetap mendapat idempotency key yang unik.

## [1.0.0] - 2026-12-03

### Added

- Gateway WooCommerce **QRIS Dinamis** dengan pembuatan transaksi di `POST /v1/transaction`, penyimpanan token/payment link/expiry ke order meta, status `on-hold`, dan penyelesaian order otomatis dari webhook.
- Checkout shortcode `[dynamic_qris_checkout]` untuk WordPress non-WooCommerce, mendukung nominal tetap dan input nominal manual.
- Halaman akun merchant: saldo deposit, biaya QRIS, status dan harga langganan, provider aktif, daftar provider, serta pengecekan sesi ShopeePay/GoPay via `GET /token-status`.
- Log transaksi lengkap dengan filter status dan aksi **Cek Status** manual melalui `POST /v1/payment/check`.
- Log webhook dengan payload, status HTTP, dan idempotency berdasarkan `x-karuhun-delivery`.
- Verifikasi signature HMAC-SHA256 `x-karuhun-signature` dan validasi `event`, `token`, `status`, serta nominal.
- Pengaturan admin untuk API key, Base URL, Webhook Secret, URL webhook, wajib signature, callback URL per transaksi, cek otomatis, dan retensi log.
- Halaman pengaturan checkout: judul, deskripsi, teks tombol, batas nominal, dan opsi input nominal manual.
- Nonce, honeypot, dan rate limit per IP pada checkout publik.
- WP-Cron untuk mengecek transaksi pending setiap 5 menit dan membersihkan log webhook lama.
- Tombol tes koneksi, salin URL, tampilkan API key/secret, dan refresh data akun di admin.
- Dukungan WooCommerce HPOS (`custom_order_tables`).
- Dokumentasi `README.md`, `readme.txt`, dan workflow GitHub Actions untuk lint PHP.

[Unreleased]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/compare/v1.0.3...HEAD
[1.0.3]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases/tag/v1.0.3
[1.0.2]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases/tag/v1.0.2
[1.0.1]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases/tag/v1.0.1
[1.0.0]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases/tag/v1.0.0
