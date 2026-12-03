<?php
/**
 * Checkout display settings view.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$notice = isset( $_GET['dqris_notice'] ) ? sanitize_key( wp_unslash( $_GET['dqris_notice'] ) ) : '';
$page_id = absint( $settings['checkout_page_id'] );
?>
<div class="wrap dqris-wrap">
	<div class="dqris-page-header">
		<div>
			<h1><?php esc_html_e( 'Checkout WordPress', 'dynamic-qris' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Atur tampilan checkout untuk situs non-WooCommerce, lalu gunakan shortcode di halaman mana pun.', 'dynamic-qris' ); ?></p>
		</div>
		<div class="dqris-header-actions">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic-qris-settings' ) ); ?>"><?php esc_html_e( 'Pengaturan Gateway', 'dynamic-qris' ); ?></a>
		</div>
	</div>

	<?php if ( 'checkout_saved' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Pengaturan checkout disimpan.', 'dynamic-qris' ); ?></p></div>
	<?php elseif ( 'page_created' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Halaman checkout berhasil dibuat.', 'dynamic-qris' ); ?></p></div>
	<?php elseif ( 'page_error' === $notice ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Halaman checkout gagal dibuat. Coba lagi.', 'dynamic-qris' ); ?></p></div>
	<?php endif; ?>

	<div class="dqris-layout">
		<div class="dqris-main">
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="dqris-card">
				<input type="hidden" name="action" value="dqris_save_checkout" />
				<?php wp_nonce_field( 'dqris_save_checkout' ); ?>

				<h2><?php esc_html_e( 'Tampilan Checkout', 'dynamic-qris' ); ?></h2>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dqris-checkout-title"><?php esc_html_e( 'Judul', 'dynamic-qris' ); ?></label></th>
						<td><input type="text" class="regular-text" id="dqris-checkout-title" name="checkout_title" value="<?php echo esc_attr( $settings['checkout_title'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="dqris-checkout-description"><?php esc_html_e( 'Deskripsi', 'dynamic-qris' ); ?></label></th>
						<td><textarea class="large-text" rows="3" id="dqris-checkout-description" name="checkout_description"><?php echo esc_textarea( $settings['checkout_description'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="dqris-checkout-button"><?php esc_html_e( 'Teks Tombol', 'dynamic-qris' ); ?></label></th>
						<td><input type="text" class="regular-text" id="dqris-checkout-button" name="checkout_button_text" value="<?php echo esc_attr( $settings['checkout_button_text'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="dqris-checkout-min"><?php esc_html_e( 'Nominal Minimum', 'dynamic-qris' ); ?></label></th>
						<td>
							<input type="number" min="1" step="1" class="small-text" id="dqris-checkout-min" name="checkout_min_amount" value="<?php echo esc_attr( $settings['checkout_min_amount'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Berlaku untuk input nominal manual.', 'dynamic-qris' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dqris-checkout-max"><?php esc_html_e( 'Nominal Maksimum', 'dynamic-qris' ); ?></label></th>
						<td>
							<input type="number" min="1" step="1" class="small-text" id="dqris-checkout-max" name="checkout_max_amount" value="<?php echo esc_attr( $settings['checkout_max_amount'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Batas atas untuk mencegah penyalahgunaan biaya pembuatan QRIS.', 'dynamic-qris' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Input Nominal', 'dynamic-qris' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="checkout_allow_custom_amount" value="1" <?php checked( ! empty( $settings['checkout_allow_custom_amount'] ) ); ?> />
								<?php esc_html_e( 'Izinkan pembeli mengisi nominal sendiri', 'dynamic-qris' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Setiap pembuatan QRIS memotong saldo merchant. Aktifkan hanya jika perlu, dan pastikan rate limit tetap wajar.', 'dynamic-qris' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Simpan Tampilan', 'dynamic-qris' ) ); ?>
			</form>

			<div class="dqris-card">
				<h2><?php esc_html_e( 'Shortcode', 'dynamic-qris' ); ?></h2>
				<p><?php esc_html_e( 'Nominal tetap:', 'dynamic-qris' ); ?></p>
				<p><code class="dqris-code-block">[dynamic_qris_checkout amount="50000" description="Pembayaran Invoice #123"]</code></p>
				<p><?php esc_html_e( 'Input nominal manual (harus diaktifkan di atas):', 'dynamic-qris' ); ?></p>
				<p><code class="dqris-code-block">[dynamic_qris_checkout]</code></p>
				<p><?php esc_html_e( 'Atribut opsional: title, button, min_amount, allow_custom_amount="yes", class.', 'dynamic-qris' ); ?></p>
			</div>
		</div>

		<aside class="dqris-aside">
			<div class="dqris-card">
				<h2><?php esc_html_e( 'Halaman Checkout', 'dynamic-qris' ); ?></h2>
				<?php if ( $page_id && get_post( $page_id ) ) : ?>
					<p><?php esc_html_e( 'Halaman checkout sudah tersedia.', 'dynamic-qris' ); ?></p>
					<p>
						<a class="button" href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Lihat Halaman', 'dynamic-qris' ); ?></a>
						<a class="button" href="<?php echo esc_url( get_edit_post_link( $page_id, 'url' ) ); ?>"><?php esc_html_e( 'Edit', 'dynamic-qris' ); ?></a>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'Buat halaman checkout otomatis dengan shortcode input nominal manual.', 'dynamic-qris' ); ?></p>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="dqris_create_checkout_page" />
						<?php wp_nonce_field( 'dqris_create_checkout_page' ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Buat Halaman Checkout', 'dynamic-qris' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="dqris-card dqris-card--muted">
				<h2><?php esc_html_e( 'Catatan', 'dynamic-qris' ); ?></h2>
				<p><?php esc_html_e( 'Setelah pembeli menekan tombol bayar, WordPress membuat transaksi di gateway lalu mengarahkan pembeli ke halaman pembayaran QRIS. Status diperbarui lewat webhook.', 'dynamic-qris' ); ?></p>
			</div>
		</aside>
	</div>
</div>
