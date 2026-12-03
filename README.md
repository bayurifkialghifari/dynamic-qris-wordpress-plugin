# Karuhun QRIS for WordPress

Plugin WordPress untuk menerima pembayaran **QRIS dinamis** melalui gateway [kqris.web.id](https://kqris.web.id). Plugin bekerja dengan **WooCommerce** maupun **WordPress biasa** (non-WooCommerce), membuat transaksi di gateway, mengarahkan pembeli ke halaman pembayaran, lalu mengonfirmasi pembayaran lewat webhook bertanda tangan HMAC-SHA256.

- **Versi:** 1.0.3
- **Butuh:** WordPress 5.8+, PHP 7.4–8.5 (diuji di PHP 8.5)
- **WooCommerce:** 7.0+ (opsional)
- **Mata uang:** IDR
- **Lisensi:** MIT

## Fitur

- Gateway WooCommerce `QRIS Dinamis` dengan status order `on-hold` dan penyelesaian otomatis saat webhook lunas.
- Checkout shortcode untuk situs non-WooCommerce: nominal tetap atau input nominal manual.
- Halaman akun: saldo deposit, status langganan, biaya QRIS, provider aktif, dan status sesi ShopeePay/GoPay.
- Log transaksi lengkap (WooCommerce dan shortcode) dengan aksi **Cek Status** manual.
- Log webhook untuk debugging dan idempotency berdasarkan `x-karuhun-delivery`.
- Verifikasi signature `x-karuhun-signature`, validasi `event`, `token`, `status`, dan nominal.
- API key disimpan di server dan tidak pernah dikirim ke browser.
- Nonce, honeypot, dan rate limit pada checkout publik.
- Transaksi QRIS yang kedaluwarsa ditandai otomatis; order WooCommerce yang belum dibayar dibatalkan (bisa dimatikan lewat filter).
- Nonce checkout diperbarui lewat AJAX sehingga tetap valid pada halaman yang di-cache.
- Halaman pembayaran gateway dibuka di tab baru, sehingga halaman checkout toko tetap terbuka.

## Kebutuhan Gateway

1. Akun merchant kqris.web.id yang aktif.
2. API key merchant. Dapatkan dari [CMS kqris.web.id](https://kqris.web.id/cms) atau bot [@karuhunqris_bot](https://t.me/karuhunqris_bot).
3. Webhook secret dari halaman **Webhook** di CMS. Secret **tidak dapat** diambil lewat API key, jadi harus disalin manual.
4. Saldo deposit yang cukup (setiap pembuatan QRIS memotong biaya, umumnya Rp 50), atau langganan aktif.
5. Situs yang dapat diakses publik melalui HTTPS agar webhook gateway bisa menjangkau WordPress.

## Instalasi

### Dari file ZIP

1. Unduh rilis terbaru dari halaman [Releases](https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin/releases).
2. Buka **Plugins → Add New → Upload Plugin**, unggah ZIP, lalu aktifkan.
3. Buka **Karuhun QRIS → Pengaturan** dan isi konfigurasi.

### Dari Git

```bash
cd wp-content/plugins
git clone https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin.git
```

Lalu aktifkan plugin dari menu **Plugins**.

## Konfigurasi

Buka **Karuhun QRIS → Pengaturan**.

| Kolom | Keterangan |
| --- | --- |
| API Key | API key merchant dari CMS/bot. Disimpan di server. |
| Base URL | Default `https://kqris.web.id`. Ubah hanya untuk instance gateway lain. |
| URL Webhook | URL REST WordPress: `https://situs-anda/wp-json/dynamic-qris/v1/webhook`. Salin ke CMS bila memakai webhook default. |
| Webhook Secret | Secret dari CMS kqris.web.id, biasanya diawali `whsec_`. |
| Wajib Signature | Tolak webhook tanpa signature valid. Biarkan aktif. |
| Kirim Callback URL | Kirim `callback_url` per transaksi. Jika dimatikan, gateway memakai URL webhook default dari CMS. URL localhost/IP privat otomatis tidak dikirim karena ditolak gateway. |
| Cek Otomatis | Menanyakan status transaksi pending lewat WP-Cron setiap 5 menit. Transaksi kedaluwarsa tetap dibersihkan oleh event cron per jam. |
| Simpan Log Webhook | Lama retensi log webhook (1–365 hari). |

Setelah mengisi API key, klik **Tes Koneksi Sekarang** untuk memuat saldo dan provider aktif. Tombol ini memakai API key dan Base URL yang sedang diketik, jadi tidak perlu menyimpan dulu.

### Pengembangan Lokal (localhost)

Gateway menolak `callback_url` yang mengarah ke localhost, IP privat, atau hostname internal dengan pesan `Callback URL tidak valid`. Plugin otomatis menghilangkan `callback_url` pada kondisi tersebut sehingga transaksi tetap bisa dibuat, lalu status diperbarui lewat webhook default di CMS.

Jika ingin menguji webhook secara lokal, buka situs lewat tunnel publik (ngrok, Cloudflare Tunnel, dan sejenisnya) lalu isi URL tunnel tersebut melalui filter `dqris_callback_url`:

```php
add_filter( 'dqris_callback_url', function ( $url ) {
	return 'https://contoh.ngrok-free.app/wp-json/dynamic-qris/v1/webhook';
} );
```

### Webhook

Plugin mendaftarkan endpoint:

```text
POST /wp-json/dynamic-qris/v1/webhook
```

Header yang diverifikasi:

- `x-karuhun-signature` — `sha256=<hex>` dari raw body, HMAC-SHA256 dengan webhook secret.
- `x-karuhun-delivery` — UUID untuk idempotency.
- `x-karuhun-event` — `payment.success`.

Plugin juga memvalidasi `event`, `token`, `status`, dan `amount`. Payload dengan `is_test: true` dicatat tetapi tidak memenuhi order.

> Webhook harus dapat diakses publik lewat HTTPS. Gateway menolak callback ke alamat lokal/privat.

## WooCommerce

1. Aktifkan WooCommerce dan pastikan mata uang toko **IDR**.
2. Buka **WooCommerce → Settings → Payments**, aktifkan **QRIS Dinamis**.
3. Atur judul, deskripsi, dan instruksi sesuai kebutuhan.

Alur pembayaran:

1. Pembeli memilih QRIS Dinamis dan menekan **Place order**.
2. Plugin membuat transaksi `POST /v1/transaction`.
3. Order diubah ke `on-hold`, token/payment link/expiry disimpan sebagai order meta.
4. Plugin membuka `data.payment_link` di tab baru, lalu memindahkan tab toko ke halaman terima kasih pesanan.
5. Webhook `payment.success` menandai transaksi lunas dan menyelesaikan order.
6. Jika pembeli kembali ke halaman terima kasih, tautan pembayaran tetap ditampilkan selama order belum lunas.
7. Jika QRIS kedaluwarsa, transaksi ditandai `expired` dan order yang masih `on-hold`/`pending` dibatalkan otomatis. Gunakan filter `dqris_cancel_expired_order` untuk mempertahankan status order.

## WordPress Biasa (Shortcode)

Buat halaman lalu pasang shortcode.

Nominal tetap:

```text
[dynamic_qris_checkout amount="50000" description="Pembayaran Invoice #123"]
```

Input nominal manual (aktifkan dulu di **Karuhun QRIS → Checkout**):

```text
[dynamic_qris_checkout]
```

Atribut opsional:

| Atribut | Default | Keterangan |
| --- | --- | --- |
| `amount` | kosong | Nominal tetap. Wajib jika input manual tidak diaktifkan. |
| `description` | `Pembayaran QRIS` | Deskripsi transaksi yang dikirim ke gateway. |
| `title` | dari pengaturan | Judul form. |
| `button` | dari pengaturan | Teks tombol bayar. |
| `min_amount` | dari pengaturan | Batas bawah input manual. |
| `allow_custom_amount` | dari pengaturan | `yes` untuk mengizinkan input nominal. |
| `class` | kosong | Class CSS tambahan. |

Setelah submit, plugin membuat transaksi, menyimpan log, lalu membuka halaman pembayaran QRIS di tab baru. Halaman checkout asli tetap terbuka. Status diperbarui lewat webhook.

Nonce checkout dimuat ulang secara otomatis oleh JavaScript, jadi form tetap dapat dipakai pada halaman yang disajikan dari full-page cache. Tanpa JavaScript, nonce yang sudah kedaluwarsa akan meminta pengunjung memuat ulang halaman.

## Halaman Akun

Menu **Karuhun QRIS → Akun** menampilkan:

- Nama merchant, username, user ID, dan API key ter-mask.
- Saldo deposit dan biaya pembuatan QRIS.
- Status langganan, tanggal berakhir, sisa hari, dan harga langganan.
- Provider aktif beserta status merchant.
- Daftar semua provider: selector, kesiapan, QRIS statis, dan status sesi.
- Tombol **Cek Sesi** untuk ShopeePay/GoPay dan **Cek Semua Sesi**.

Provider `bank_transfer` dan `custom` tidak memakai sesi login. Hanya `shopee` dan `gopay` yang dicek melalui `GET /token-status`.

## Log dan Pengecekan Status

- **Karuhun QRIS → Transaksi** menampilkan seluruh transaksi, sumber (WooCommerce/shortcode), nominal, total bayar, status, provider, dan ID transaksi gateway.
- Tombol **Cek Status** memanggil `POST /v1/payment/check` untuk transaksi pending. Jika lunas, order WooCommerce ikut diselesaikan.
- **Karuhun QRIS → Webhook** menampilkan URL webhook, status konfigurasi, dan 20 pengiriman terbaru beserta payload.

## API Gateway yang Digunakan

| Metode | Endpoint | Fungsi |
| --- | --- | --- |
| `POST` | `/v1/transaction` | Membuat QRIS dinamis. |
| `GET` | `/v1/account` | Saldo, langganan, provider, dan status akun. |
| `POST` | `/v1/payment/check` | Memeriksa status pembayaran berdasarkan token. |
| `GET` | `/token-status?provider=<selector>` | Status sesi provider ShopeePay/GoPay. |

Semua permintaan memakai header `x-api-key`, `Accept: application/json`, dan `User-Agent`.

## Keamanan

- API key dan webhook secret tidak pernah dikirim ke browser pembeli.
- Webhook wajib memiliki delivery ID dan, secara default, signature HMAC-SHA256 yang valid.
- Nominal pembayaran dicocokkan dengan nominal transaksi sebelum fulfillment.
- Fulfillment bersifat idempotent: transaksi yang sudah `paid` tidak diproses ulang.
- Checkout publik memakai nonce WordPress, honeypot, dan rate limit per IP (default 5 percobaan / 10 menit).
- Payment link divalidasi agar host-nya sama dengan Base URL gateway.
- Nominal `total_amount` tidak boleh lebih kecil dari nominal transaksi.

## Pengembangan

```bash
# Cek sintaks semua file PHP
find . -name "*.php" -not -path "./vendor/*" -print0 | xargs -0 -n1 php -l
```

Struktur utama:

```text
dynamic-qris-wordpress.php          Bootstrap plugin
includes/class-dqris-*.php          Kelas inti, API client, gateway, webhook
admin/views/*.php                   Tampilan admin
templates/checkout-form.php         Template checkout front-end
assets/css|js                       Aset admin dan checkout
uninstall.php                       Pembersihan data saat uninstall
```

## Catatan

- Gateway menambahkan **kode unik harian**, sehingga total yang dibayar bisa beberapa rupiah lebih tinggi dari total order. Plugin menyimpan `amount` (nominal dasar) dan `total_amount` (total dibayar).
- API belum menyediakan parameter redirect balik ke toko; pembeli tetap berada di halaman sukses gateway.
- Provider default/aktif hanya dapat diubah dari CMS kqris.web.id atau bot Telegram, bukan dari plugin.

## Lisensi

[MIT](LICENSE) © 2026 Bayu Rifki Alghifari
