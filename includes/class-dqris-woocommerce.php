<?php
/**
 * WooCommerce integration loader.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the WooCommerce gateway only when WooCommerce is available.
 */
final class DQris_WooCommerce {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos_compatibility' ) );

		if ( did_action( 'before_woocommerce_init' ) ) {
			self::declare_hpos_compatibility();
		}

		add_action( 'woocommerce_loaded', array( __CLASS__, 'load_gateway' ) );

		if ( did_action( 'woocommerce_loaded' ) || class_exists( 'WC_Payment_Gateway' ) ) {
			self::load_gateway();
		}
	}

	/**
	 * Declare HPOS compatibility.
	 *
	 * @return void
	 */
	public static function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DQRIS_FILE, true );
		}
	}

	/**
	 * Load the gateway class and filters.
	 *
	 * @return void
	 */
	public static function load_gateway() {
		if ( ! class_exists( 'WC_Payment_Gateway' ) || class_exists( 'DQris_WC_Gateway' ) ) {
			return;
		}

		require_once DQRIS_DIR . 'includes/class-dqris-wc-gateway.php';

		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateway' ) );
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allowed_redirect_hosts' ) );
	}

	/**
	 * Add the gateway to WooCommerce.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function register_gateway( $gateways ) {
		$gateways[] = 'DQris_WC_Gateway';

		return $gateways;
	}

	/**
	 * Allow redirects to the configured gateway host.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allowed_redirect_hosts( $hosts ) {
		$settings = DQris_Settings::get();
		$host     = wp_parse_url( $settings['base_url'], PHP_URL_HOST );

		if ( $host && ! in_array( $host, $hosts, true ) ) {
			$hosts[] = $host;
		}

		return $hosts;
	}

	/**
	 * Mark an order as expired when its QRIS transaction is no longer payable.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $token    Token of the transaction that expired.
	 * @return void
	 */
	public static function expire_order( $order_id, $token = '' ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order || $order->is_paid() ) {
			return;
		}

		$current_token = (string) $order->get_meta( '_dqris_token' );

		if ( '' !== (string) $token && '' !== $current_token && ! hash_equals( $current_token, (string) $token ) ) {
			// A newer payment attempt owns this order; leave it alone.
			return;
		}

		if ( ! in_array( $order->get_status(), array( 'on-hold', 'pending' ), true ) ) {
			return;
		}

		$note = __( 'QRIS: transaksi kedaluwarsa sebelum pembayaran diterima.', 'dynamic-qris' );

		$order->update_meta_data( '_dqris_status', 'expired' );

		/**
		 * Filter whether an unpaid order is cancelled when its QRIS expires.
		 *
		 * @param bool     $cancel Whether to cancel the order.
		 * @param WC_Order $order  Order object.
		 */
		if ( apply_filters( 'dqris_cancel_expired_order', true, $order ) ) {
			$order->update_status( 'cancelled', $note );
		} else {
			$order->add_order_note( $note );
		}

		$order->save();
	}

	/**
	 * Check whether an unpaid order still needs to be completed.
	 *
	 * Used by the duplicate-fulfillment repair path so repeated webhook
	 * deliveries do not keep adding notes to an already paid order.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function order_needs_completion( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order || $order->is_paid() ) {
			return false;
		}

		return in_array( $order->get_status(), array( 'on-hold', 'pending' ), true );
	}

	/**
	 * Complete a WooCommerce order after payment.
	 *
	 * @param int    $order_id Order ID.
	 * @param object $row      Transaction row.
	 * @param array  $payload  Payment payload.
	 * @return void
	 */
	public static function complete_order( $order_id, $row, $payload ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		if ( $order->is_paid() ) {
			$order->add_order_note( __( 'Webhook QRIS diterima, tetapi order sudah dibayar sebelumnya.', 'dynamic-qris' ) );
			$order->save();

			return;
		}

		$order_total = (int) round( (float) $order->get_total() );
		$row_amount  = (int) $row->amount;

		if ( $order_total !== $row_amount ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: order total, 2: QRIS amount. */
					__( 'QRIS: nominal tidak cocok. Total order Rp %1$s, nominal QRIS Rp %2$s.', 'dynamic-qris' ),
					number_format_i18n( $order_total, 0 ),
					number_format_i18n( $row_amount, 0 )
				)
			);
			$order->save();

			return;
		}

		$transaction_id = '';

		if ( ! empty( $payload['transaction_id'] ) ) {
			$transaction_id = sanitize_text_field( $payload['transaction_id'] );
		} elseif ( ! empty( $row->transaction_id ) ) {
			$transaction_id = sanitize_text_field( $row->transaction_id );
		}

		$issuer = '';

		if ( ! empty( $payload['issuer'] ) ) {
			$issuer = sanitize_text_field( $payload['issuer'] );
		} elseif ( ! empty( $row->issuer ) ) {
			$issuer = sanitize_text_field( $row->issuer );
		}

		$total_amount = ! empty( $payload['total_amount'] ) ? (int) $payload['total_amount'] : (int) $row->total_amount;

		$order->payment_complete( $transaction_id );
		$order->update_meta_data( '_dqris_status', 'paid' );
		$order->update_meta_data( '_dqris_transaction_id', $transaction_id );
		$order->update_meta_data( '_dqris_issuer', $issuer );
		$order->update_meta_data( '_dqris_total_amount', $total_amount );
		$order->update_meta_data( '_dqris_paid_at', ! empty( $row->paid_at ) ? $row->paid_at : current_time( 'mysql', true ) );
		$order->add_order_note(
			sprintf(
				/* translators: 1: issuer, 2: total amount, 3: transaction ID. */
				__( 'Pembayaran QRIS diterima. Issuer: %1$s. Total dibayar: Rp %2$s. Transaction ID: %3$s.', 'dynamic-qris' ),
				$issuer ? $issuer : '—',
				number_format_i18n( $total_amount, 0 ),
				$transaction_id ? $transaction_id : '—'
			)
		);
		$order->save();
	}
}
