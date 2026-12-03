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

		$order->payment_complete( $transaction_id );
		$order->update_meta_data( '_dqris_status', 'paid' );
		$order->update_meta_data( '_dqris_transaction_id', $transaction_id );
		$order->update_meta_data( '_dqris_issuer', isset( $payload['issuer'] ) ? sanitize_text_field( $payload['issuer'] ) : '' );
		$order->update_meta_data( '_dqris_total_amount', isset( $payload['total_amount'] ) ? (int) $payload['total_amount'] : (int) $row->total_amount );
		$order->update_meta_data( '_dqris_paid_at', current_time( 'mysql', true ) );
		$order->add_order_note(
			sprintf(
				/* translators: 1: issuer, 2: total amount, 3: transaction ID. */
				__( 'Pembayaran QRIS diterima. Issuer: %1$s. Total dibayar: Rp %2$s. Transaction ID: %3$s.', 'dynamic-qris' ),
				! empty( $payload['issuer'] ) ? sanitize_text_field( $payload['issuer'] ) : '—',
				number_format_i18n( isset( $payload['total_amount'] ) ? (int) $payload['total_amount'] : (int) $row->total_amount, 0 ),
				$transaction_id ? $transaction_id : '—'
			)
		);
		$order->save();
	}
}
