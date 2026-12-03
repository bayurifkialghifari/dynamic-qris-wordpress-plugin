<?php
/**
 * Front-end checkout form.
 *
 * @var array       $vars
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$status_row = isset( $vars['status_row'] ) ? $vars['status_row'] : null;
$status_paid = $status_row && 'paid' === $status_row->status;
$status_pending = $status_row && 'pending' === $status_row->status;
$show_form = ! $status_paid;
?>
<div class="dqris-checkout <?php echo esc_attr( $vars['class'] ); ?>">
	<div class="dqris-checkout__card">
		<h2 class="dqris-checkout__title"><?php echo esc_html( $vars['title'] ); ?></h2>

		<?php if ( $vars['display_description'] ) : ?>
			<p class="dqris-checkout__description"><?php echo esc_html( $vars['display_description'] ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $vars['error'] ) ) : ?>
			<div class="dqris-checkout__alert dqris-checkout__alert--error" role="alert">
				<?php echo esc_html( $vars['error'] ); ?>
			</div>
		<?php endif; ?>

		<?php if ( $status_paid ) : ?>
			<div class="dqris-checkout__alert dqris-checkout__alert--success" role="status">
				<?php esc_html_e( 'Pembayaran sudah diterima. Terima kasih!', 'dynamic-qris' ); ?>
			</div>
			<dl class="dqris-checkout__summary">
				<dt><?php esc_html_e( 'Deskripsi', 'dynamic-qris' ); ?></dt>
				<dd><?php echo esc_html( $status_row->description ? $status_row->description : '—' ); ?></dd>
				<dt><?php esc_html_e( 'Total Dibayar', 'dynamic-qris' ); ?></dt>
				<dd><?php echo esc_html( DQris_Transactions::format_rupiah( $status_row->total_amount ) ); ?></dd>
			</dl>
		<?php elseif ( $status_pending ) : ?>
			<div class="dqris-checkout__alert dqris-checkout__alert--info" role="status">
				<?php esc_html_e( 'Masih ada pembayaran yang menunggu. Selesaikan pembayaran atau buat transaksi baru.', 'dynamic-qris' ); ?>
			</div>
			<dl class="dqris-checkout__summary">
				<dt><?php esc_html_e( 'Deskripsi', 'dynamic-qris' ); ?></dt>
				<dd><?php echo esc_html( $status_row->description ? $status_row->description : '—' ); ?></dd>
				<dt><?php esc_html_e( 'Nominal', 'dynamic-qris' ); ?></dt>
				<dd><?php echo esc_html( DQris_Transactions::format_rupiah( $status_row->amount ) ); ?></dd>
			</dl>
			<?php if ( $status_row->payment_link ) : ?>
				<p>
					<a class="dqris-checkout__button" href="<?php echo esc_url( $status_row->payment_link ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Lanjutkan Pembayaran', 'dynamic-qris' ); ?>
					</a>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $show_form ) : ?>
			<div class="dqris-checkout__amount">
				<?php if ( $vars['amount'] ) : ?>
					<span class="dqris-checkout__amount-label"><?php esc_html_e( 'Total Pembayaran', 'dynamic-qris' ); ?></span>
					<span class="dqris-checkout__amount-value"><?php echo esc_html( DQris_Transactions::format_rupiah( $vars['amount'] ) ); ?></span>
				<?php else : ?>
					<span class="dqris-checkout__amount-label"><?php esc_html_e( 'Isi Nominal', 'dynamic-qris' ); ?></span>
				<?php endif; ?>
			</div>

			<form class="dqris-checkout__form" action="<?php echo esc_url( $vars['action_url'] ); ?>" method="post" target="_blank" rel="noopener">
				<input type="hidden" name="action" value="dqris_checkout" />
				<input type="hidden" name="dqris_nonce" value="<?php echo esc_attr( $vars['nonce'] ); ?>" />
				<input type="hidden" name="dqris_checkout_id" value="<?php echo esc_attr( $vars['checkout_id'] ); ?>" />
				<input type="hidden" name="dqris_js" value="0" />
				<input type="hidden" name="dqris_fixed" value="<?php echo $vars['amount'] ? '1' : '0'; ?>" />

				<?php if ( $vars['amount'] ) : ?>
					<input type="hidden" name="dqris_amount" value="<?php echo esc_attr( $vars['amount'] ); ?>" />
					<input type="hidden" name="dqris_description" value="<?php echo esc_attr( $vars['transaction_description'] ); ?>" />
					<input type="hidden" name="dqris_sig" value="<?php echo esc_attr( $vars['signature'] ); ?>" />
				<?php else : ?>
					<input type="hidden" name="dqris_min_amount" value="<?php echo esc_attr( $vars['min_amount'] ); ?>" />
					<div class="dqris-checkout__field">
						<label for="dqris-custom-amount-<?php echo esc_attr( $vars['checkout_id'] ); ?>">
							<?php esc_html_e( 'Nominal (Rp)', 'dynamic-qris' ); ?>
						</label>
						<input
							type="number"
							inputmode="numeric"
							min="<?php echo esc_attr( $vars['min_amount'] ); ?>"
							max="<?php echo esc_attr( $vars['max_amount'] ); ?>"
							step="1"
							required
							id="dqris-custom-amount-<?php echo esc_attr( $vars['checkout_id'] ); ?>"
							name="dqris_custom_amount"
							placeholder="<?php echo esc_attr( number_format_i18n( $vars['min_amount'], 0 ) ); ?>"
						/>
						<p class="dqris-checkout__hint">
							<?php
							printf(
								/* translators: 1: minimum amount, 2: maximum amount. */
								esc_html__( 'Minimal Rp %1$s, maksimal Rp %2$s.', 'dynamic-qris' ),
								esc_html( number_format_i18n( $vars['min_amount'], 0 ) ),
								esc_html( number_format_i18n( $vars['max_amount'], 0 ) )
							);
							?>
						</p>
					</div>
				<?php endif; ?>

				<div class="dqris-checkout__honeypot" aria-hidden="true">
					<label for="dqris-website-<?php echo esc_attr( $vars['checkout_id'] ); ?>">Website</label>
					<input type="text" tabindex="-1" autocomplete="off" id="dqris-website-<?php echo esc_attr( $vars['checkout_id'] ); ?>" name="dqris_website" value="" />
				</div>

				<button type="submit" class="dqris-checkout__button">
					<?php echo esc_html( $vars['button'] ); ?>
				</button>

				<p class="dqris-checkout__hint dqris-checkout__hint--center">
					<?php esc_html_e( 'Halaman pembayaran QRIS yang aman akan terbuka di tab baru.', 'dynamic-qris' ); ?>
				</p>
			</form>
		<?php endif; ?>
	</div>
</div>
