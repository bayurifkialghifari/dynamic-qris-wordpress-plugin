# Changelog

Semua perubahan penting pada proyek ini didokumentasikan di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
dan proyek ini memakai [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

[Unreleased]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/compare/v1.0.1...HEAD
[1.0.1]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases/tag/v1.0.1
[1.0.0]: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases/tag/v1.0.0
