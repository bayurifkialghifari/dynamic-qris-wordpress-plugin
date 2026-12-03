<?php
/**
 * WooCommerce payment gateway.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Karuhun QRIS WooCommerce gateway.
 */
class DQris_WC_Gateway extends WC_Payment_Gateway {

	/**
	 * Instructions shown on the thank-you page.
	 *
	 * @var string
	 */
	public $instructions = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'dqris';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'QRIS Dinamis', 'dynamic-qris' );
		$this->method_description = __( 'Buat QRIS dinamis lewat kqris.web.id dan arahkan pembeli ke halaman pembayaran.', 'dynamic-qris' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title        = $this->get_option( 'title' );
		$this->description  = $this->get_option( 'description' );
		$this->instructions = $this->get_option( 'instructions' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Gateway form fields.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'      => array(
				'title'   => __( 'Aktifkan/Nonaktifkan', 'dynamic-qris' ),
				'type'    => 'checkbox',
				'label'   => __( 'Aktifkan QRIS Dinamis', 'dynamic-qris' ),
				'default' => 'no',
			),
			'title'        => array(
				'title'       => __( 'Judul', 'dynamic-qris' ),
				'type'        => 'text',
				'description' => __( 'Judul metode pembayaran di halaman checkout.', 'dynamic-qris' ),
				'default'     => __( 'QRIS Dinamis', 'dynamic-qris' ),
				'desc_tip'    => true,
			),
			'description'  => array(
				'title'       => __( 'Deskripsi', 'dynamic-qris' ),
				'type'        => 'textarea',
				'description' => __( 'Ditampilkan di bawah metode pembayaran.', 'dynamic-qris' ),
				'default'     => __( 'Bayar dengan QRIS. Nominal akhir dapat bertambah beberapa rupiah karena kode unik.', 'dynamic-qris' ),
			),
			'instructions' => array(
				'title'       => __( 'Instruksi', 'dynamic-qris' ),
				'type'        => 'textarea',
				'description' => __( 'Ditampilkan di halaman terima kasih jika pembeli kembali ke toko.', 'dynamic-qris' ),
				'default'     => __( 'Terima kasih. Pembayaran QRIS akan dikonfirmasi otomatis setelah lunas.', 'dynamic-qris' ),
			),
		);
	}

	/**
	 * Whether the gateway is available.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}

		$settings = DQris_Settings::get();

		if ( empty( $settings['api_key'] ) ) {
			return false;
		}

		if ( function_exists( 'get_woocommerce_currency' ) && 'IDR' !== get_woocommerce_currency() ) {
			return false;
		}

		if ( function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() && (float) WC()->cart->get_total( 'edit' ) <= 0 ) {
			return false;
		}

		return true;
	}

	/**
	 * Payment fields.
	 *
	 * @return void
	 */
	public function payment_fields() {
		if ( $this->description ) {
			echo wpautop( wp_kses_post( $this->description ) );
		}

		echo '<p class="dqris-wc-note">' . esc_html__( 'Total yang tertera di halaman QRIS bisa sedikit lebih besar karena kode unik harian.', 'dynamic-qris' ) . '</p>';
	}

	/**
	 * Process payment.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wc_add_notice( __( 'Order tidak ditemukan.', 'dynamic-qris' ), 'error' );

			return array( 'result' => 'failure' );
		}

		$existing_link    = (string) $order->get_meta( '_dqris_payment_link' );
		$existing_expires = (string) $order->get_meta( '_dqris_expires_at' );
		$existing_status  = (string) $order->get_meta( '_dqris_status' );
		$existing_token   = (string) $order->get_meta( '_dqris_token' );

		if ( $existing_link && 'pending' === $existing_status && $existing_expires && strtotime( $existing_expires . ' UTC' ) > time() ) {
			return array(
				'result'   => 'success',
				'redirect' => $existing_token
					? DQris_Payment_Redirect::url(
						$existing_token,
						$existing_link,
						$order->get_checkout_order_received_url()
					)
					: $existing_link,
			);
		}

		if ( $existing_token && 'pending' === $existing_status ) {
			DQris_Transactions::mark_expired_by_token( $existing_token );
		}

		$amount = (int) round( (float) $order->get_total() );

		if ( $amount <= 0 ) {
			wc_add_notice( __( 'Total order tidak valid untuk pembayaran QRIS.', 'dynamic-qris' ), 'error' );

			return array( 'result' => 'failure' );
		}

		$client = new DQris_Api_Client();

		if ( ! $client->is_configured() ) {
			wc_add_notice( __( 'Gateway QRIS belum dikonfigurasi.', 'dynamic-qris' ), 'error' );

			return array( 'result' => 'failure' );
		}

		$attempt = (int) $order->get_meta( '_dqris_attempt' ) + 1;
		$order->update_meta_data( '_dqris_attempt', $attempt );

		$description = sprintf(
			/* translators: %s: order number. */
			__( 'Order #%s', 'dynamic-qris' ),
			$order->get_order_number()
		);
		$description = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 500 ) : substr( $description, 0, 500 );
		$callback    = DQris_Settings::callback_url();
		$products    = array(
			array(
				'name'  => $description,
				'price' => $amount,
				'qty'   => 1,
			),
		);

		$result = $client->create_transaction(
			$amount,
			$description,
			$callback,
			$products,
			'wc_' . $order->get_id() . '_' . $attempt
		);

		if ( empty( $result['success'] ) ) {
			$order->add_order_note( sprintf( __( 'QRIS: gagal membuat transaksi. %s', 'dynamic-qris' ), $result['error'] ) );
			$order->save();
			wc_add_notice( $result['error'], 'error' );

			return array( 'result' => 'failure' );
		}

		$data         = $result['data'];
		$payment_link = isset( $data['payment_link'] ) ? (string) $data['payment_link'] : '';

		if ( ! $payment_link || ! $client->validate_payment_link( $payment_link ) ) {
			$order->add_order_note( __( 'QRIS: gateway mengembalikan payment link yang tidak valid.', 'dynamic-qris' ) );
			$order->save();
			wc_add_notice( __( 'Gateway mengembalikan payment link yang tidak valid.', 'dynamic-qris' ), 'error' );

			return array( 'result' => 'failure' );
		}

		$token = isset( $data['token'] ) ? sanitize_text_field( $data['token'] ) : '';
		$order->update_meta_data( '_dqris_token', $token );
		$order->update_meta_data( '_dqris_payment_link', esc_url_raw( $payment_link ) );
		$order->update_meta_data( '_dqris_expires_at', isset( $data['expires_at'] ) ? DQris_Transactions::to_utc_mysql( $data['expires_at'] ) : '' );
		$order->update_meta_data( '_dqris_status', 'pending' );
		$order->update_meta_data( '_dqris_amount', $amount );
		$order->update_meta_data( '_dqris_unique_code', isset( $data['unique_code'] ) ? (int) $data['unique_code'] : 0 );
		$order->update_meta_data( '_dqris_total_amount', isset( $data['amount'] ) ? (int) $data['amount'] : 0 );
		$order->update_meta_data( '_dqris_provider', isset( $data['provider'] ) ? sanitize_text_field( $data['provider'] ) : '' );
		$order->update_meta_data( '_dqris_provider_label', isset( $data['label'] ) ? sanitize_text_field( $data['label'] ) : '' );
		$order->update_meta_data( '_dqris_provider_selector', isset( $data['provider_selector'] ) ? sanitize_text_field( $data['provider_selector'] ) : '' );
		$order->save();

		DQris_Transactions::create_from_api(
			$data,
			array(
				'source'      => 'woocommerce',
				'order_id'    => $order->get_id(),
				'description' => $description,
			)
		);

		$order->update_status(
			'on-hold',
			sprintf(
				/* translators: 1: total amount including unique code, 2: unique code, 3: payment link. */
				__( 'Menunggu pembayaran QRIS. Total: Rp %1$s (kode unik Rp %2$s). Link: %3$s', 'dynamic-qris' ),
				number_format_i18n( isset( $data['amount'] ) ? (int) $data['amount'] : $amount, 0 ),
				number_format_i18n( isset( $data['unique_code'] ) ? (int) $data['unique_code'] : 0, 0 ),
				$payment_link
			)
		);

		if ( function_exists( 'wc_maybe_reduce_stock_levels' ) ) {
			wc_maybe_reduce_stock_levels( $order->get_id() );
		}

		return array(
			'result'   => 'success',
			'redirect' => DQris_Payment_Redirect::url(
				$token,
				$payment_link,
				$order->get_checkout_order_received_url()
			),
		);
	}

	/**
	 * Thank-you page content.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		if ( $this->instructions ) {
			echo wpautop( wp_kses_post( $this->instructions ) );
		}

		if ( 'paid' === $order->get_meta( '_dqris_status' ) ) {
			echo '<p><strong>' . esc_html__( 'Pembayaran QRIS sudah diterima.', 'dynamic-qris' ) . '</strong></p>';

			return;
		}

		$link = (string) $order->get_meta( '_dqris_payment_link' );

		if ( $link ) {
			echo '<p>' . esc_html__( 'Pembayaran belum dikonfirmasi. Lanjutkan pembayaran di halaman QRIS:', 'dynamic-qris' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Buka halaman pembayaran', 'dynamic-qris' ) . '</a></p>';
		}
	}
}
