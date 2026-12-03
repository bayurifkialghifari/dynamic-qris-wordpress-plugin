<?php
/**
 * Settings page view.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap dqris-wrap">
	<div class="dqris-page-header">
		<div>
			<h1><?php esc_html_e( 'Pengaturan Karuhun QRIS', 'dynamic-qris' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Hubungkan WordPress ke gateway QRIS dinamis kqris.web.id.', 'dynamic-qris' ); ?></p>
		</div>
		<div class="dqris-header-actions">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic-qris' ) ); ?>"><?php esc_html_e( 'Lihat Akun', 'dynamic-qris' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic-qris-webhook' ) ); ?>"><?php esc_html_e( 'Log Webhook', 'dynamic-qris' ); ?></a>
		</div>
	</div>

	<?php settings_errors( DQris_Settings::OPTION ); ?>

	<div class="dqris-layout">
		<div class="dqris-main">
			<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post" class="dqris-card">
				<?php
				settings_fields( DQris_Settings::GROUP );
				do_settings_sections( 'dynamic-qris-settings' );
				submit_button( __( 'Simpan Pengaturan', 'dynamic-qris' ) );
				?>
			</form>
		</div>

		<aside class="dqris-aside">
			<div class="dqris-card">
				<h2><?php esc_html_e( 'Langkah Cepat', 'dynamic-qris' ); ?></h2>
				<ol class="dqris-steps">
					<li><?php esc_html_e( 'Isi API key dari bot Telegram @karuhunqris_bot atau CMS kqris.web.id.', 'dynamic-qris' ); ?></li>
					<li><?php esc_html_e( 'Klik Tes Koneksi untuk memastikan API key valid.', 'dynamic-qris' ); ?></li>
					<li><?php esc_html_e( 'Salin Webhook Secret dari CMS kqris.web.id ke kolom di samping.', 'dynamic-qris' ); ?></li>
					<li><?php esc_html_e( 'Aktifkan gateway di WooCommerce atau pasang shortcode checkout.', 'dynamic-qris' ); ?></li>
				</ol>
			</div>

			<div class="dqris-card dqris-card--muted">
				<h2><?php esc_html_e( 'Butuh Bantuan?', 'dynamic-qris' ); ?></h2>
				<p>
					<a href="https://kqris.web.id/cms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Buka CMS Merchant', 'dynamic-qris' ); ?></a><br />
					<a href="https://kqris.web.id/reference" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Dokumentasi API', 'dynamic-qris' ); ?></a><br />
					<a href="https://t.me/karuhunqris_bot" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Bot Telegram', 'dynamic-qris' ); ?></a>
				</p>
			</div>
		</aside>
	</div>
</div>
