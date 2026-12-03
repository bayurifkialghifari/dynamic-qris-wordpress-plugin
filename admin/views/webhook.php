<?php
/**
 * Webhook log view.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$has_secret = ! empty( $settings['webhook_secret'] );
?>
<div class="wrap dqris-wrap">
	<div class="dqris-page-header">
		<div>
			<h1><?php esc_html_e( 'Webhook', 'dynamic-qris' ); ?></h1>
			<p class="description"><?php esc_html_e( 'URL penerima notifikasi pembayaran dan log pengiriman dari gateway.', 'dynamic-qris' ); ?></p>
		</div>
		<div class="dqris-header-actions">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic-qris-settings' ) ); ?>"><?php esc_html_e( 'Pengaturan Webhook', 'dynamic-qris' ); ?></a>
		</div>
	</div>

	<div class="dqris-grid dqris-grid--2">
		<section class="dqris-card">
			<h2><?php esc_html_e( 'URL Webhook', 'dynamic-qris' ); ?></h2>
			<div class="dqris-field-with-action">
				<input type="text" class="large-text code" id="dqris-webhook-url-log" value="<?php echo esc_attr( $webhook_url ); ?>" readonly />
				<button type="button" class="button" data-dqris-copy="#dqris-webhook-url-log"><?php esc_html_e( 'Salin', 'dynamic-qris' ); ?></button>
			</div>
			<p class="description"><?php esc_html_e( 'Tempel URL ini di CMS kqris.web.id jika memakai webhook default. Plugin juga mengirim callback_url per transaksi.', 'dynamic-qris' ); ?></p>

			<dl class="dqris-dl">
				<dt><?php esc_html_e( 'Webhook Secret', 'dynamic-qris' ); ?></dt>
				<dd>
					<span class="dqris-badge <?php echo $has_secret ? 'is-success' : 'is-warning'; ?>">
						<?php echo $has_secret ? esc_html__( 'Sudah diatur', 'dynamic-qris' ) : esc_html__( 'Belum diatur', 'dynamic-qris' ); ?>
					</span>
				</dd>

				<dt><?php esc_html_e( 'Wajib Signature', 'dynamic-qris' ); ?></dt>
				<dd>
					<span class="dqris-badge <?php echo ! empty( $settings['require_signature'] ) ? 'is-success' : 'is-warning'; ?>">
						<?php echo ! empty( $settings['require_signature'] ) ? esc_html__( 'Aktif', 'dynamic-qris' ) : esc_html__( 'Nonaktif', 'dynamic-qris' ); ?>
					</span>
				</dd>

				<dt><?php esc_html_e( 'Callback per Transaksi', 'dynamic-qris' ); ?></dt>
				<dd>
					<span class="dqris-badge <?php echo ! empty( $settings['send_callback_url'] ) ? 'is-success' : 'is-neutral'; ?>">
						<?php echo ! empty( $settings['send_callback_url'] ) ? esc_html__( 'Aktif', 'dynamic-qris' ) : esc_html__( 'Nonaktif', 'dynamic-qris' ); ?>
					</span>
					<?php if ( ! empty( $settings['send_callback_url'] ) && '' === DQris_Settings::callback_url() ) : ?>
						<p class="dqris-inline-warning"><?php esc_html_e( 'URL situs tidak dapat diakses publik, jadi callback_url tidak dikirim dan gateway memakai webhook default dari CMS.', 'dynamic-qris' ); ?></p>
					<?php endif; ?>
				</dd>
			</dl>

			<?php if ( ! $has_secret ) : ?>
				<p class="dqris-inline-warning"><?php esc_html_e( 'Webhook secret belum diatur. Ambil dari CMS kqris.web.id halaman Webhook, lalu simpan di Pengaturan.', 'dynamic-qris' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="dqris-card">
			<h2><?php esc_html_e( 'Verifikasi Signature', 'dynamic-qris' ); ?></h2>
			<p><?php esc_html_e( 'Gateway mengirim header berikut:', 'dynamic-qris' ); ?></p>
			<ul class="dqris-list">
				<li><code>x-karuhun-signature</code> — HMAC-SHA256 dari raw body, format <code>sha256=&lt;hex&gt;</code></li>
				<li><code>x-karuhun-delivery</code> — UUID untuk idempotency</li>
				<li><code>x-karuhun-event</code> — <code>payment.success</code></li>
			</ul>
			<p><?php esc_html_e( 'Plugin menolak signature yang tidak valid, mencegah nominal tidak cocok, dan mengabaikan delivery ID yang sudah sukses.', 'dynamic-qris' ); ?></p>
			<p class="description"><?php esc_html_e( 'Gunakan tombol Uji coba webhook di CMS kqris.web.id untuk mengirim event simulasi.', 'dynamic-qris' ); ?></p>
		</section>
	</div>

	<section class="dqris-card">
		<div class="dqris-card-header">
			<div>
				<h2><?php esc_html_e( 'Log Pengiriman', 'dynamic-qris' ); ?></h2>
				<p class="description"><?php esc_html_e( '20 pengiriman terbaru. Log lama dibersihkan otomatis sesuai pengaturan retensi.', 'dynamic-qris' ); ?></p>
			</div>
		</div>

		<div class="dqris-table-wrap">
			<table class="widefat striped dqris-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Waktu', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Delivery ID', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Event', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Token', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Status', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'HTTP', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Pesan', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Payload', 'dynamic-qris' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="8"><?php esc_html_e( 'Belum ada pengiriman webhook.', 'dynamic-qris' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$payload_json = '';
							if ( ! empty( $row->payload ) ) {
								$decoded = json_decode( $row->payload, true );
								if ( is_array( $decoded ) ) {
									$payload_json = wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
								} else {
									$payload_json = (string) $row->payload;
								}
								if ( strlen( $payload_json ) > 4000 ) {
									$payload_json = ( function_exists( 'mb_substr' ) ? mb_substr( $payload_json, 0, 4000 ) : substr( $payload_json, 0, 4000 ) ) . "\n…";
								}
							}
							?>
							<tr>
								<td><?php echo esc_html( DQris_Transactions::format_datetime( $row->created_at ) ); ?></td>
								<td><code><?php echo esc_html( $row->delivery_id ); ?></code></td>
								<td><code><?php echo esc_html( $row->event ); ?></code></td>
								<td><code><?php echo esc_html( $row->token ? $row->token : '—' ); ?></code></td>
								<td>
									<span class="dqris-badge dqris-log-<?php echo esc_attr( $row->status ); ?>">
										<?php echo esc_html( ucfirst( $row->status ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( (int) $row->http_status ? (int) $row->http_status : '—' ); ?></td>
								<td><?php echo esc_html( $row->message ? $row->message : '—' ); ?></td>
								<td>
									<?php if ( $payload_json ) : ?>
										<details>
											<summary><?php esc_html_e( 'Lihat', 'dynamic-qris' ); ?></summary>
											<pre class="dqris-payload"><?php echo esc_html( $payload_json ); ?></pre>
										</details>
									<?php else : ?>
										<span class="dqris-muted">—</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $pages > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg(
									array(
										'page'  => 'dynamic-qris-webhook',
										'paged' => '%#%',
									),
									admin_url( 'admin.php' )
								),
								'format'    => '',
								'current'   => $paged,
								'total'     => $pages,
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</section>
</div>
