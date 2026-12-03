<?php
/**
 * Account information view.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$data         = ! empty( $account['success'] ) && isset( $account['data'] ) ? $account['data'] : array();
$providers    = isset( $data['providers'] ) && is_array( $data['providers'] ) ? $data['providers'] : array();
$active       = isset( $data['active_provider_selector'] ) ? $data['active_provider_selector'] : ( $data['active_provider'] ?? '—' );
$subscription = ! empty( $data['subscription_active'] );
$balance      = isset( $data['balance'] ) ? (int) $data['balance'] : 0;
$fee          = isset( $data['qris_creation_fee'] ) ? (int) $data['qris_creation_fee'] : 0;
$remaining    = ( ! $subscription && $fee > 0 ) ? (int) floor( $balance / $fee ) : null;
$fetched_at   = isset( $account['fetched_at'] ) ? (int) $account['fetched_at'] : time();
?>
<div class="wrap dqris-wrap">
	<div class="dqris-page-header">
		<div>
			<h1><?php esc_html_e( 'Informasi Akun', 'dynamic-qris' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Ringkasan merchant, saldo, langganan, dan status sesi provider.', 'dynamic-qris' ); ?></p>
		</div>
		<div class="dqris-header-actions">
			<button type="button" class="button" id="dqris-refresh-account"><?php esc_html_e( 'Refresh', 'dynamic-qris' ); ?></button>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic-qris-settings' ) ); ?>"><?php esc_html_e( 'Pengaturan', 'dynamic-qris' ); ?></a>
		</div>
	</div>

	<?php if ( empty( $settings['api_key'] ) ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php
				printf(
					/* translators: %s: settings URL. */
					esc_html__( 'API key belum diatur. %s untuk menghubungkan gateway.', 'dynamic-qris' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=dynamic-qris-settings' ) ) . '">' . esc_html__( 'Buka pengaturan', 'dynamic-qris' ) . '</a>'
				);
				?>
			</p>
		</div>
	<?php elseif ( empty( $account['success'] ) ) : ?>
		<div class="notice notice-error">
			<p><?php echo esc_html( $account['error'] ?? __( 'Gagal memuat informasi akun.', 'dynamic-qris' ) ); ?></p>
		</div>
	<?php else : ?>
		<p class="dqris-meta">
			<?php
			printf(
				/* translators: %s: time. */
				esc_html__( 'Terakhir dimuat: %s', 'dynamic-qris' ),
				esc_html( wp_date( 'd M Y H:i', $fetched_at ) )
			);
			?>
		</p>

		<div class="dqris-grid dqris-grid--3">
			<section class="dqris-card">
				<h2><?php esc_html_e( 'Merchant', 'dynamic-qris' ); ?></h2>
				<dl class="dqris-dl">
					<dt><?php esc_html_e( 'Nama', 'dynamic-qris' ); ?></dt>
					<dd><?php echo esc_html( $data['first_name'] ?? '—' ); ?></dd>

					<dt><?php esc_html_e( 'Username', 'dynamic-qris' ); ?></dt>
					<dd><?php echo esc_html( ! empty( $data['username'] ) ? '@' . $data['username'] : '—' ); ?></dd>

					<dt><?php esc_html_e( 'User ID', 'dynamic-qris' ); ?></dt>
					<dd><code><?php echo esc_html( $data['user_id'] ?? '—' ); ?></code></dd>

					<dt><?php esc_html_e( 'API Key', 'dynamic-qris' ); ?></dt>
					<dd><code><?php echo esc_html( DQris_Api_Client::mask_key( $settings['api_key'] ) ); ?></code></dd>

					<dt><?php esc_html_e( 'Status Akun', 'dynamic-qris' ); ?></dt>
					<dd>
						<span class="dqris-badge <?php echo ! empty( $data['is_active'] ) ? 'is-success' : 'is-error'; ?>">
							<?php echo ! empty( $data['is_active'] ) ? esc_html__( 'Aktif', 'dynamic-qris' ) : esc_html__( 'Nonaktif', 'dynamic-qris' ); ?>
						</span>
					</dd>
				</dl>
			</section>

			<section class="dqris-card">
				<h2><?php esc_html_e( 'Saldo & Billing', 'dynamic-qris' ); ?></h2>

				<div class="dqris-billing-mode">
					<span class="dqris-badge <?php echo $subscription ? 'is-success' : 'is-neutral'; ?>">
						<?php echo $subscription ? esc_html__( 'Langganan aktif', 'dynamic-qris' ) : esc_html__( 'Mode deposit', 'dynamic-qris' ); ?>
					</span>
				</div>

				<dl class="dqris-dl">
					<dt><?php esc_html_e( 'Sisa Saldo', 'dynamic-qris' ); ?></dt>
					<dd class="dqris-strong"><?php echo esc_html( DQris_Account_Page::format_rupiah( $balance ) ); ?></dd>

					<dt><?php esc_html_e( 'Biaya QRIS', 'dynamic-qris' ); ?></dt>
					<dd><?php echo esc_html( DQris_Account_Page::format_rupiah( $fee ) ); ?> / transaksi</dd>

					<?php if ( $subscription ) : ?>
						<dt><?php esc_html_e( 'Langganan Berakhir', 'dynamic-qris' ); ?></dt>
						<dd>
							<?php
							echo ! empty( $data['subscription_expires_at'] )
								? esc_html( wp_date( 'd M Y H:i', strtotime( $data['subscription_expires_at'] ) ) )
								: '—';
							?>
						</dd>

						<dt><?php esc_html_e( 'Sisa Hari', 'dynamic-qris' ); ?></dt>
						<dd><?php echo esc_html( (int) ( $data['subscription_days_remaining'] ?? 0 ) ); ?> hari</dd>
					<?php else : ?>
						<dt><?php esc_html_e( 'Estimasi Transaksi', 'dynamic-qris' ); ?></dt>
						<dd>
							<?php
							echo null !== $remaining
								? esc_html( sprintf( __( '%d transaksi lagi', 'dynamic-qris' ), $remaining ) )
								: esc_html__( 'Tidak terbatas', 'dynamic-qris' );
							?>
						</dd>
					<?php endif; ?>

					<dt><?php esc_html_e( 'Harga Langganan', 'dynamic-qris' ); ?></dt>
					<dd>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: daily price, 2: monthly price. */
								__( '%1$s/hari atau %2$s/30 hari', 'dynamic-qris' ),
								DQris_Account_Page::format_rupiah( $data['subscription_price_per_day'] ?? 0 ),
								DQris_Account_Page::format_rupiah( $data['subscription_price_30d'] ?? 0 )
							)
						);
						?>
					</dd>
				</dl>

				<?php if ( ! $subscription && $fee > 0 && $balance < $fee ) : ?>
					<p class="dqris-inline-warning"><?php esc_html_e( 'Saldo tidak cukup untuk membuat QRIS. Top up saldo dulu lewat bot Telegram.', 'dynamic-qris' ); ?></p>
				<?php endif; ?>

				<p class="dqris-actions-inline">
					<a class="button button-secondary" href="https://t.me/karuhunqris_bot" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Top Up Saldo', 'dynamic-qris' ); ?></a>
				</p>
			</section>

			<section class="dqris-card">
				<h2><?php esc_html_e( 'Provider Aktif', 'dynamic-qris' ); ?></h2>
				<dl class="dqris-dl">
					<dt><?php esc_html_e( 'Provider', 'dynamic-qris' ); ?></dt>
					<dd><code><?php echo esc_html( $active ); ?></code></dd>

					<dt><?php esc_html_e( 'Label', 'dynamic-qris' ); ?></dt>
					<dd><?php echo esc_html( $data['active_provider_label'] ?? '—' ); ?></dd>

					<dt><?php esc_html_e( 'Status', 'dynamic-qris' ); ?></dt>
					<dd>
						<?php
						$active_provider = null;
						foreach ( $providers as $provider ) {
							if ( ! empty( $provider['active'] ) ) {
								$active_provider = $provider;
								break;
							}
						}

						$active_status = $active_provider ? (string) $active_provider['status'] : 'not_configured';
						?>
						<span class="dqris-badge <?php echo esc_attr( DQris_Account_Page::status_class( $active_status ) ); ?>">
							<?php echo esc_html( DQris_Account_Page::status_label( $active_status ) ); ?>
						</span>
					</dd>

					<dt><?php esc_html_e( 'Merchant', 'dynamic-qris' ); ?></dt>
					<dd>
						<?php
						$merchant_name = $active_provider ? ( $active_provider['merchant_name'] ?? '' ) : '';
						$merchant_city = $active_provider ? ( $active_provider['merchant_city'] ?? '' ) : '';
						echo esc_html( trim( $merchant_name . ( $merchant_city ? ' — ' . $merchant_city : '' ) ) ?: '—' );
						?>
					</dd>
				</dl>

				<p class="description"><?php esc_html_e( 'Provider default diubah dari CMS kqris.web.id atau bot Telegram. API publik belum menyediakan endpoint untuk mengganti provider aktif.', 'dynamic-qris' ); ?></p>

				<?php if ( ! empty( $active_provider['provider'] ) && 'bank_transfer' === $active_provider['provider'] ) : ?>
					<p class="dqris-inline-warning"><?php esc_html_e( 'Provider aktif adalah bank transfer. Transaksi akan memakai transfer bank, bukan QRIS.', 'dynamic-qris' ); ?></p>
				<?php endif; ?>
			</section>
		</div>

		<section class="dqris-card">
			<div class="dqris-card-header">
				<div>
					<h2><?php esc_html_e( 'Semua Provider', 'dynamic-qris' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Cek sesi ShopeePay/GoPay secara live. Hasil disimpan 5 menit.', 'dynamic-qris' ); ?></p>
				</div>
				<button type="button" class="button" id="dqris-check-all-sessions"><?php esc_html_e( 'Cek Semua Sesi', 'dynamic-qris' ); ?></button>
			</div>

			<?php if ( empty( $providers ) ) : ?>
				<p><?php esc_html_e( 'Belum ada provider yang terdaftar. Atur QRIS statis dan token di CMS kqris.web.id.', 'dynamic-qris' ); ?></p>
			<?php else : ?>
				<div class="dqris-table-wrap">
					<table class="widefat striped dqris-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Provider', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Label', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Selector', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Default', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Siap', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'QRIS Statis', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Sesi', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Merchant', 'dynamic-qris' ); ?></th>
								<th><?php esc_html_e( 'Aksi', 'dynamic-qris' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $providers as $provider ) : ?>
								<?php
								$selector    = isset( $provider['provider_selector'] ) ? (string) $provider['provider_selector'] : '';
								$name        = isset( $provider['provider'] ) ? (string) $provider['provider'] : '';
								$checkable   = in_array( $name, array( 'shopee', 'gopay' ), true );
								$session     = $selector && isset( $sessions[ $selector ] ) ? $sessions[ $selector ] : null;
								$session_status = $session ? (string) $session['token_status'] : (string) ( $provider['status'] ?? 'not_configured' );
								$session_msg    = $session ? (string) $session['message'] : '';
								$checked_at     = $session ? (int) $session['checked_at'] : 0;
								$merchant    = trim( ( $provider['merchant_name'] ?? '' ) . ( ! empty( $provider['merchant_city'] ) ? ' — ' . $provider['merchant_city'] : '' ) );
								?>
								<tr class="<?php echo ! empty( $provider['active'] ) ? 'dqris-row-active' : ''; ?>">
									<td><code><?php echo esc_html( $name ); ?></code></td>
									<td><?php echo esc_html( $provider['label'] ?? '—' ); ?></td>
									<td><code><?php echo esc_html( $selector ); ?></code></td>
									<td>
										<?php if ( ! empty( $provider['active'] ) ) : ?>
											<span class="dqris-badge is-success"><?php esc_html_e( 'Default', 'dynamic-qris' ); ?></span>
										<?php else : ?>
											<span class="dqris-muted">—</span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( ! empty( $provider['configured'] ) ) : ?>
											<span class="dqris-badge is-success"><?php esc_html_e( 'Ya', 'dynamic-qris' ); ?></span>
										<?php else : ?>
											<span class="dqris-badge is-warning"><?php esc_html_e( 'Belum', 'dynamic-qris' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( ! empty( $provider['has_qris_static'] ) ) : ?>
											<span class="dqris-badge is-success"><?php esc_html_e( 'Ada', 'dynamic-qris' ); ?></span>
										<?php else : ?>
											<span class="dqris-badge is-neutral"><?php esc_html_e( 'Belum', 'dynamic-qris' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( ! $checkable ) : ?>
											<span class="dqris-badge is-neutral"><?php esc_html_e( 'Tidak memakai sesi', 'dynamic-qris' ); ?></span>
										<?php else : ?>
											<span class="dqris-badge <?php echo esc_attr( DQris_Account_Page::status_class( $session_status ) ); ?>" data-dqris-session-status="<?php echo esc_attr( $selector ); ?>">
												<?php echo esc_html( DQris_Account_Page::status_label( $session_status ) ); ?>
											</span>
											<?php if ( $session_msg ) : ?>
												<span class="dqris-session-message"><?php echo esc_html( $session_msg ); ?></span>
											<?php endif; ?>
											<?php if ( $checked_at ) : ?>
												<span class="dqris-session-time"><?php echo esc_html( wp_date( 'd M H:i', $checked_at ) ); ?></span>
											<?php endif; ?>
										<?php endif; ?>
									</td>
									<td>
										<?php echo esc_html( $merchant ? $merchant : '—' ); ?>
										<?php if ( ! empty( $provider['bank_name'] ) ) : ?>
											<div class="dqris-muted"><?php echo esc_html( $provider['bank_name'] . ' — ' . ( $provider['account_number'] ?? '' ) ); ?></div>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( $checkable ) : ?>
											<button
												type="button"
												class="button button-small dqris-check-session"
												data-selector="<?php echo esc_attr( $selector ); ?>"
												data-checked="<?php echo $session ? '1' : '0'; ?>"
												data-auto="<?php echo ! empty( $provider['active'] ) && ! $session ? '1' : '0'; ?>"
											><?php esc_html_e( 'Cek Sesi', 'dynamic-qris' ); ?></button>
										<?php else : ?>
											<span class="dqris-muted">—</span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
