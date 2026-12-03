<?php
/**
 * Payment redirect page.
 *
 * Opens the gateway payment page in a new browser tab while the shop tab
 * stays open. This keeps the buyer on the store and avoids losing the
 * checkout page when the gateway takes over the current tab.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a small standalone page that forwards to the gateway.
 */
final class DQris_Payment_Redirect {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ) );
	}

	/**
	 * Build the local redirect URL.
	 *
	 * @param string $token        Transaction token.
	 * @param string $payment_link Gateway payment link.
	 * @param string $return_url   URL to open in the current tab.
	 * @return string
	 */
	public static function url( $token, $payment_link = '', $return_url = '' ) {
		$args = array(
			'dqris_pay' => (string) $token,
		);

		if ( '' !== (string) $payment_link ) {
			$args['dqris_link'] = (string) $payment_link;
		}

		if ( '' !== (string) $return_url ) {
			$args['dqris_return'] = (string) $return_url;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Render the redirect page when requested.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		if ( ! isset( $_GET['dqris_pay'] ) ) {
			return;
		}

		$token = preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) wp_unslash( $_GET['dqris_pay'] ) );
		$token = is_string( $token ) ? $token : '';

		if ( '' === $token ) {
			return;
		}

		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow', true );

		$row   = DQris_Transactions::get_by_token( $token );
		$link  = $row && isset( $row->payment_link ) ? (string) $row->payment_link : '';
		$client = new DQris_Api_Client();

		if ( '' === $link && isset( $_GET['dqris_link'] ) ) {
			$candidate = esc_url_raw( wp_unslash( $_GET['dqris_link'] ) );

			if ( $client->validate_payment_link( $candidate ) ) {
				$link = $candidate;
			}
		}

		if ( '' !== $link && ! $client->validate_payment_link( $link ) ) {
			$link = '';
		}

		$return_url = '';

		if ( isset( $_GET['dqris_return'] ) ) {
			$return_url = esc_url_raw( wp_unslash( $_GET['dqris_return'] ) );
			$return_url = wp_validate_redirect( $return_url, '' );
		}

		$status      = $row && isset( $row->status ) ? (string) $row->status : '';
		$is_paid     = 'paid' === $status;
		$is_pending  = '' === $status || 'pending' === $status;
		$amount      = $row && isset( $row->total_amount ) ? (int) $row->total_amount : 0;
		$description = $row && isset( $row->description ) ? (string) $row->description : '';
		$expires_at  = $row && ! empty( $row->expires_at ) ? (string) $row->expires_at : '';
		$title       = $is_paid
			? __( 'Pembayaran diterima', 'dynamic-qris' )
			: __( 'Membuka halaman pembayaran', 'dynamic-qris' );
		?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow" />
	<title><?php echo esc_html( $title ); ?></title>
	<style>
		*{box-sizing:border-box}
		body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#f1f5f9;color:#0f172a;font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
		.card{width:100%;max-width:460px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;box-shadow:0 24px 50px -30px rgba(15,23,42,.45)}
		h1{margin:0 0 8px;font-size:22px;line-height:1.3}
		p{margin:0 0 14px}
		.muted{color:#64748b}
		.amount{font-size:26px;font-weight:700;margin:0 0 6px}
		.alert{padding:12px 14px;border-radius:10px;font-size:14px;margin:16px 0}
		.alert--info{background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8}
		.alert--success{background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d}
		.alert--warning{background:#fffbeb;border:1px solid #fde68a;color:#92400e}
		.button{display:block;width:100%;padding:14px 18px;border-radius:10px;background:#2563eb;color:#fff;text-align:center;text-decoration:none;font-weight:700;margin:18px 0 10px}
		.button:hover{background:#1d4ed8;color:#fff}
		.links{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;font-size:14px;margin-top:14px}
		.links a{color:#2563eb;text-decoration:none}
		.links a:hover{text-decoration:underline}
	</style>
</head>
<body>
	<main class="card">
		<h1><?php echo esc_html( $title ); ?></h1>

		<?php if ( $is_paid ) : ?>
			<div class="alert alert--success"><?php esc_html_e( 'Pembayaran QRIS sudah dikonfirmasi.', 'dynamic-qris' ); ?></div>
		<?php elseif ( ! $is_pending ) : ?>
			<div class="alert alert--warning"><?php esc_html_e( 'Transaksi ini sudah tidak aktif. Silakan buat pembayaran baru.', 'dynamic-qris' ); ?></div>
		<?php endif; ?>

		<?php if ( $amount > 0 ) : ?>
			<p class="amount">Rp <?php echo esc_html( number_format_i18n( $amount, 0 ) ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $description ) : ?>
			<p class="muted"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>

		<?php if ( $is_pending && '' !== $link ) : ?>
			<div class="alert alert--info"><?php esc_html_e( 'Halaman pembayaran dibuka di tab baru. Jika tab baru tidak muncul, klik tombol di bawah.', 'dynamic-qris' ); ?></div>
			<a class="button" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Buka Halaman Pembayaran', 'dynamic-qris' ); ?></a>
			<p id="dqris-new-tab-note" class="muted" hidden><?php esc_html_e( 'Browser memblokir tab baru. Gunakan tombol di atas untuk melanjutkan pembayaran.', 'dynamic-qris' ); ?></p>
		<?php elseif ( $is_pending ) : ?>
			<div class="alert alert--warning"><?php esc_html_e( 'Link pembayaran tidak tersedia. Hubungi admin toko.', 'dynamic-qris' ); ?></div>
		<?php endif; ?>

		<?php if ( '' !== $expires_at && $is_pending ) : ?>
			<p class="muted"><?php esc_html_e( 'Selesaikan pembayaran sebelum batas waktu yang tertera di halaman QRIS.', 'dynamic-qris' ); ?></p>
		<?php endif; ?>

		<div class="links">
			<?php if ( '' !== $return_url ) : ?>
				<a href="<?php echo esc_url( $return_url ); ?>"><?php esc_html_e( 'Lihat pesanan', 'dynamic-qris' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Kembali ke toko', 'dynamic-qris' ); ?></a>
		</div>
	</main>

	<?php if ( $is_pending && '' !== $link ) : ?>
	<script>
		( function () {
			var link = <?php echo wp_json_encode( $link ); ?>;
			var note = document.getElementById( 'dqris-new-tab-note' );
			var opened = null;

			try {
				opened = window.open( link, '_blank' );
			} catch ( error ) {
				opened = null;
			}

			if ( opened ) {
				try {
					opened.opener = null;
				} catch ( error ) {}
			} else if ( note ) {
				note.hidden = false;
			}
		} )();
	</script>
	<?php endif; ?>
</body>
</html>
		<?php
		exit;
	}
}
