<?php
/**
 * Transactions admin view.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$notice  = isset( $_GET['dqris_notice'] ) ? sanitize_key( wp_unslash( $_GET['dqris_notice'] ) ) : '';
$message = isset( $_GET['dqris_message'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['dqris_message'] ) ) ) : '';
$filters = array(
	''        => __( 'Semua', 'dynamic-qris' ),
	'pending' => __( 'Pending', 'dynamic-qris' ),
	'paid'    => __( 'Dibayar', 'dynamic-qris' ),
	'expired' => __( 'Kedaluwarsa', 'dynamic-qris' ),
	'failed'  => __( 'Gagal', 'dynamic-qris' ),
);
?>
<div class="wrap dqris-wrap">
	<div class="dqris-page-header">
		<div>
			<h1><?php esc_html_e( 'Transaksi', 'dynamic-qris' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Riwayat transaksi WooCommerce dan checkout shortcode.', 'dynamic-qris' ); ?></p>
		</div>
		<div class="dqris-header-actions">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic-qris-webhook' ) ); ?>"><?php esc_html_e( 'Log Webhook', 'dynamic-qris' ); ?></a>
		</div>
	</div>

	<?php if ( 'checked_paid' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Pembayaran berhasil dikonfirmasi.', 'dynamic-qris' ); ?></p></div>
	<?php elseif ( 'checked_pending' === $notice ) : ?>
		<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Pembayaran masih pending.', 'dynamic-qris' ); ?></p></div>
	<?php elseif ( 'checked_expired' === $notice ) : ?>
		<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Transaksi sudah kedaluwarsa.', 'dynamic-qris' ); ?></p></div>
	<?php elseif ( 'error' === $notice ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $message ? $message : __( 'Gagal mengecek status transaksi.', 'dynamic-qris' ) ); ?></p></div>
	<?php endif; ?>

	<div class="dqris-card">
		<ul class="subsubsub">
			<?php $i = 0; ?>
			<?php foreach ( $filters as $key => $label ) : ?>
				<?php
				$url = add_query_arg(
					array(
						'page'   => 'dynamic-qris-transactions',
						'status' => $key,
					),
					admin_url( 'admin.php' )
				);
				?>
				<li>
					<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $status === $key ? 'current' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
					<?php echo $i < count( $filters ) - 1 ? ' |' : ''; ?>
				</li>
				<?php $i++; ?>
			<?php endforeach; ?>
		</ul>

		<div class="dqris-table-wrap">
			<table class="widefat striped dqris-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Tanggal', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Sumber', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Deskripsi', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Nominal', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Total Bayar', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Status', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Provider', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Transaksi', 'dynamic-qris' ); ?></th>
						<th><?php esc_html_e( 'Aksi', 'dynamic-qris' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="9"><?php esc_html_e( 'Belum ada transaksi.', 'dynamic-qris' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$order_link = '';
							if ( 'woocommerce' === $row->source && $row->order_id ) {
								$order_link = admin_url( 'post.php?post=' . absint( $row->order_id ) . '&action=edit' );

								if ( function_exists( 'wc_get_order' ) ) {
									$order = wc_get_order( $row->order_id );
									if ( $order ) {
										$order_link = $order->get_edit_order_url();
									}
								}
							}
							?>
							<tr>
								<td>
									<div><?php echo esc_html( DQris_Transactions::format_datetime( $row->created_at ) ); ?></div>
									<?php if ( $row->paid_at ) : ?>
										<div class="dqris-muted"><?php echo esc_html( DQris_Transactions::format_datetime( $row->paid_at ) ); ?></div>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( 'woocommerce' === $row->source ) : ?>
										<?php if ( $order_link ) : ?>
											<a href="<?php echo esc_url( $order_link ); ?>"><?php echo esc_html( sprintf( __( 'Order #%s', 'dynamic-qris' ), $row->order_id ) ); ?></a>
										<?php else : ?>
											<?php echo esc_html( sprintf( __( 'Order #%s', 'dynamic-qris' ), $row->order_id ) ); ?>
										<?php endif; ?>
									<?php else : ?>
										<span class="dqris-badge is-neutral"><?php esc_html_e( 'Shortcode', 'dynamic-qris' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( $row->description ? $row->description : '—' ); ?>
									<div class="dqris-muted"><code><?php echo esc_html( $row->token ); ?></code></div>
								</td>
								<td><?php echo esc_html( DQris_Transactions::format_rupiah( $row->amount ) ); ?></td>
								<td><?php echo esc_html( DQris_Transactions::format_rupiah( $row->total_amount ) ); ?></td>
								<td>
									<span class="dqris-badge dqris-status-<?php echo esc_attr( $row->status ); ?>">
										<?php echo esc_html( DQris_Transactions::status_label( $row->status ) ); ?>
									</span>
								</td>
								<td>
									<?php echo esc_html( $row->provider_selector ? $row->provider_selector : ( $row->provider ? $row->provider : '—' ) ); ?>
								</td>
								<td>
									<?php if ( $row->transaction_id ) : ?>
										<code><?php echo esc_html( $row->transaction_id ); ?></code>
									<?php else : ?>
										<span class="dqris-muted">—</span>
									<?php endif; ?>
									<?php if ( $row->issuer ) : ?>
										<div class="dqris-muted"><?php echo esc_html( $row->issuer ); ?></div>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( 'pending' === $row->status ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="dqris_check_status" />
											<input type="hidden" name="transaction_id" value="<?php echo esc_attr( $row->id ); ?>" />
											<?php wp_nonce_field( 'dqris_check_status_' . $row->id ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Cek Status', 'dynamic-qris' ); ?></button>
										</form>
									<?php endif; ?>
									<?php if ( $row->payment_link ) : ?>
										<a class="dqris-link-small" href="<?php echo esc_url( $row->payment_link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Buka Link', 'dynamic-qris' ); ?></a>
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
										'page'   => 'dynamic-qris-transactions',
										'status' => $status,
										'paged'  => '%#%',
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
	</div>
</div>
