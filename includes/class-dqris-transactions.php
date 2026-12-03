<?php
/**
 * Transaction storage, fulfillment, and reconciliation.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transaction repository and business logic.
 */
final class DQris_Transactions {

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_dqris_check_status', array( __CLASS__, 'handle_admin_check_status' ) );
	}

	/**
	 * Transactions table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'dqris_transactions';
	}

	/**
	 * Insert a transaction row from an API response.
	 *
	 * @param array $data API data.
	 * @param array $args Context: source, order_id, description.
	 * @return int|false
	 */
	public static function create_from_api( $data, $args = array() ) {
		global $wpdb;

		$source      = isset( $args['source'] ) ? sanitize_key( $args['source'] ) : 'shortcode';
		$order_id    = isset( $args['order_id'] ) ? absint( $args['order_id'] ) : 0;
		$description = isset( $args['description'] ) ? (string) $args['description'] : '';

		$token = isset( $data['token'] ) ? sanitize_text_field( $data['token'] ) : '';

		if ( '' === $token ) {
			return false;
		}

		$expires_at = isset( $data['expires_at'] ) ? self::to_utc_mysql( $data['expires_at'] ) : null;

		$inserted = $wpdb->insert(
			self::table(),
			array(
				'token'             => $token,
				'source'            => $source,
				'order_id'          => $order_id ? $order_id : null,
				'description'       => $description,
				'amount'            => isset( $data['requested_amount'] ) ? (int) $data['requested_amount'] : (int) ( $data['amount'] ?? 0 ),
				'unique_code'       => isset( $data['unique_code'] ) ? (int) $data['unique_code'] : 0,
				'total_amount'      => isset( $data['amount'] ) ? (int) $data['amount'] : 0,
				'status'            => 'pending',
				'payment_link'      => isset( $data['payment_link'] ) ? esc_url_raw( $data['payment_link'] ) : '',
				'provider'          => isset( $data['provider'] ) ? sanitize_key( $data['provider'] ) : '',
				'provider_label'    => isset( $data['label'] ) ? sanitize_text_field( $data['label'] ) : '',
				'provider_selector' => isset( $data['provider_selector'] ) ? sanitize_text_field( $data['provider_selector'] ) : '',
				'created_at'        => current_time( 'mysql', true ),
				'expires_at'        => $expires_at,
			),
			array( '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get a transaction row by ID.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE id = %d',
				absint( $id )
			)
		);
	}

	/**
	 * Get a transaction row by token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE token = %s',
				(string) $token
			)
		);
	}

	/**
	 * Update a transaction row.
	 *
	 * @param int   $id   Row ID.
	 * @param array $data Data.
	 * @return bool
	 */
	public static function update( $id, $data ) {
		global $wpdb;

		$formats = array();
		foreach ( $data as $key => $value ) {
			if ( in_array( $key, array( 'amount', 'unique_code', 'total_amount', 'order_id' ), true ) ) {
				$formats[] = '%d';
			} else {
				$formats[] = '%s';
			}
		}

		$result = $wpdb->update(
			self::table(),
			$data,
			array( 'id' => absint( $id ) ),
			$formats,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Mark a pending transaction as expired by token.
	 *
	 * Used when an order starts a new payment attempt, so the superseded
	 * transaction is retired without touching the WooCommerce order.
	 *
	 * @param string $token Token.
	 * @return void
	 */
	public static function mark_expired_by_token( $token ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'expired' WHERE token = %s AND status = 'pending'",
				(string) $token
			)
		);
	}

	/**
	 * Mark stale pending transactions as expired.
	 *
	 * A grace period avoids racing the gateway webhook for a payment made
	 * just before the QRIS expired.
	 *
	 * @return int Number of transactions expired.
	 */
	public static function expire_stale() {
		global $wpdb;

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . " WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < %s ORDER BY id ASC LIMIT 50",
				$cutoff
			)
		);

		if ( ! is_array( $rows ) ) {
			return 0;
		}

		$expired = 0;

		foreach ( $rows as $row ) {
			if ( self::expire_row( $row ) ) {
				$expired++;
			}
		}

		return $expired;
	}

	/**
	 * Expire one pending row and notify integrations.
	 *
	 * @param object $row Transaction row.
	 * @return bool
	 */
	private static function expire_row( $row ) {
		global $wpdb;

		if ( ! is_object( $row ) || empty( $row->id ) ) {
			return false;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'expired' WHERE id = %d AND status = 'pending'",
				(int) $row->id
			)
		);

		if ( 1 !== (int) $updated ) {
			return false;
		}

		$fresh = self::get( $row->id );

		if ( ! $fresh ) {
			return true;
		}

		if ( 'woocommerce' === $fresh->source && $fresh->order_id ) {
			DQris_WooCommerce::expire_order( (int) $fresh->order_id, (string) $fresh->token );
		}

		/**
		 * Fires after a Dynamic QRIS transaction expires without payment.
		 *
		 * @param object $fresh Updated transaction row.
		 */
		do_action( 'dqris_payment_expired', $fresh );

		return true;
	}

	/**
	 * Fulfill a paid transaction exactly once.
	 *
	 * @param object $row         Transaction row.
	 * @param array  $payload     Webhook or check payload.
	 * @param string $delivery_id Optional delivery ID.
	 * @return array
	 */
	public static function fulfill( $row, $payload, $delivery_id = '' ) {
		global $wpdb;

		if ( ! $row ) {
			return array(
				'success' => false,
				'error'   => __( 'Transaksi tidak ditemukan.', 'dynamic-qris' ),
			);
		}

		if ( 'paid' === $row->status ) {
			/*
			 * A previous delivery may have marked the row paid but failed to
			 * update the order (for example after a fatal error). Re-running
			 * the completion is idempotent and repairs that state.
			 */
			if ( 'woocommerce' === $row->source && $row->order_id && class_exists( 'DQris_WooCommerce' ) && DQris_WooCommerce::order_needs_completion( (int) $row->order_id ) ) {
				DQris_WooCommerce::complete_order( (int) $row->order_id, $row, $payload );
			}

			return array(
				'success'   => true,
				'duplicate' => true,
			);
		}

		$payload_amount = isset( $payload['amount'] ) ? (int) $payload['amount'] : (int) $row->amount;

		if ( $payload_amount !== (int) $row->amount ) {
			return array(
				'success' => false,
				'error'   => __( 'Nominal pembayaran tidak cocok dengan nominal transaksi.', 'dynamic-qris' ),
			);
		}

		$reported_total = isset( $payload['total_amount'] ) && is_numeric( $payload['total_amount'] )
			? (int) $payload['total_amount']
			: 0;

		if ( $reported_total > 0 && $reported_total < (int) $row->amount ) {
			return array(
				'success' => false,
				'error'   => __( 'Total pembayaran lebih kecil dari nominal transaksi.', 'dynamic-qris' ),
			);
		}

		$total_amount   = $reported_total > 0 ? $reported_total : (int) $row->total_amount;
		$transaction_id = isset( $payload['transaction_id'] ) ? sanitize_text_field( $payload['transaction_id'] ) : '';
		$issuer         = isset( $payload['issuer'] ) ? sanitize_text_field( $payload['issuer'] ) : '';
		$paid_at        = isset( $payload['paid_at'] ) && $payload['paid_at'] ? self::to_utc_mysql( $payload['paid_at'] ) : current_time( 'mysql', true );

		$result = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'paid', total_amount = %d, transaction_id = %s, issuer = %s, paid_at = %s, delivery_id = %s WHERE id = %d AND status <> 'paid'",
				$total_amount,
				$transaction_id,
				$issuer,
				$paid_at,
				(string) $delivery_id,
				(int) $row->id
			)
		);

		if ( false === $result ) {
			return array(
				'success' => false,
				'error'   => __( 'Gagal memperbarui status transaksi.', 'dynamic-qris' ),
			);
		}

		if ( 0 === (int) $result ) {
			return array(
				'success'   => true,
				'duplicate' => true,
			);
		}

		$fresh = self::get( $row->id );

		if ( 'woocommerce' === $row->source && $row->order_id && class_exists( 'DQris_WooCommerce' ) ) {
			DQris_WooCommerce::complete_order( (int) $row->order_id, $fresh, $payload );
		}

		/**
		 * Fires after a Dynamic QRIS payment is confirmed.
		 *
		 * @param object $fresh   Updated transaction row.
		 * @param array  $payload Webhook or check payload.
		 */
		do_action( 'dqris_payment_success', $fresh, $payload );

		return array(
			'success'   => true,
			'duplicate' => false,
		);
	}

	/**
	 * Check a pending transaction against the gateway.
	 *
	 * @param int $id Row ID.
	 * @return array
	 */
	public static function check_status( $id ) {
		$row = self::get( $id );

		if ( ! $row ) {
			return array(
				'success' => false,
				'error'   => __( 'Transaksi tidak ditemukan.', 'dynamic-qris' ),
			);
		}

		if ( 'paid' === $row->status ) {
			return array(
				'success' => true,
				'paid'    => true,
				'message' => __( 'Transaksi sudah dibayar.', 'dynamic-qris' ),
			);
		}

		$client = new DQris_Api_Client();
		$result = $client->check_payment( $row->token );

		if ( empty( $result['success'] ) ) {
			return array(
				'success' => false,
				'error'   => $result['error'],
			);
		}

		$raw  = isset( $result['raw'] ) && is_array( $result['raw'] ) ? $result['raw'] : array();
		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();

		$paid = ! empty( $raw['paid'] ) || ( isset( $raw['status'] ) && 'success' === $raw['status'] );

		if ( $paid ) {
			$transaction = isset( $data['transaction'] ) && is_array( $data['transaction'] ) ? $data['transaction'] : array();
			$payload     = array(
				'event'          => 'payment.success',
				'token'          => $row->token,
				'status'         => 'success',
				'amount'         => (int) $row->amount,
				'total_amount'   => isset( $data['amount'] ) ? (int) $data['amount'] : (int) $row->total_amount,
				'transaction_id' => isset( $transaction['transactionId'] ) ? $transaction['transactionId'] : '',
				'issuer'         => isset( $transaction['issuer'] ) ? $transaction['issuer'] : '',
				'paid_at'        => current_time( 'mysql', true ),
			);

			$fulfilled = self::fulfill( $row, $payload, 'manual_' . $row->id . '_' . time() );

			if ( ! empty( $fulfilled['success'] ) ) {
				return array(
					'success' => true,
					'paid'    => true,
					'message' => __( 'Pembayaran berhasil dikonfirmasi.', 'dynamic-qris' ),
				);
			}

			return $fulfilled;
		}

		$expired = ( isset( $raw['status'] ) && 'expired' === $raw['status'] ) || ( $row->expires_at && strtotime( $row->expires_at . ' UTC' ) < time() );

		if ( $expired ) {
			self::expire_row( $row );

			return array(
				'success' => true,
				'paid'    => false,
				'expired' => true,
				'message' => __( 'Transaksi sudah kedaluwarsa.', 'dynamic-qris' ),
			);
		}

		return array(
			'success' => true,
			'paid'    => false,
			'message' => __( 'Pembayaran masih pending.', 'dynamic-qris' ),
		);
	}

	/**
	 * Handle manual check from the admin table.
	 *
	 * @return void
	 */
	public static function handle_admin_check_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak punya izin untuk melakukan aksi ini.', 'dynamic-qris' ) );
		}

		$id = absint( $_POST['transaction_id'] ?? 0 );

		check_admin_referer( 'dqris_check_status_' . $id );

		$result = self::check_status( $id );

		$args = array(
			'page' => 'dynamic-qris-transactions',
		);

		if ( ! empty( $result['paid'] ) ) {
			$args['dqris_notice'] = 'checked_paid';
		} elseif ( ! empty( $result['expired'] ) ) {
			$args['dqris_notice'] = 'checked_expired';
		} elseif ( ! empty( $result['success'] ) ) {
			$args['dqris_notice'] = 'checked_pending';
		} else {
			$args['dqris_notice'] = 'error';
			$args['dqris_message'] = rawurlencode( $result['error'] ?? __( 'Gagal mengecek status.', 'dynamic-qris' ) );
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Cron callback for pending transactions.
	 *
	 * @return void
	 */
	public static function cron_check_pending() {
		if ( get_transient( 'dqris_cron_lock' ) ) {
			return;
		}

		set_transient( 'dqris_cron_lock', 1, 5 * MINUTE_IN_SECONDS );

		self::expire_stale();

		$client = new DQris_Api_Client();

		if ( $client->is_configured() ) {
			$rows = self::query(
				array(
					'status'   => 'pending',
					'per_page' => 10,
					'page'     => 1,
					'from'     => gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS ),
				)
			);

			foreach ( $rows as $row ) {
				self::check_status( $row->id );
			}
		}

		delete_transient( 'dqris_cron_lock' );
	}

	/**
	 * Query transactions.
	 *
	 * @param array $args Query args: status, source, per_page, page, from.
	 * @return array
	 */
	public static function query( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'   => '',
			'source'   => '',
			'per_page' => 20,
			'page'     => 1,
			'from'     => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		if ( '' !== $args['source'] ) {
			$where[]  = 'source = %s';
			$params[] = sanitize_key( $args['source'] );
		}

		if ( '' !== $args['from'] ) {
			$where[]  = 'created_at >= %s';
			$params[] = $args['from'];
		}

		$per_page = max( 1, min( 100, absint( $args['per_page'] ) ) );
		$page     = max( 1, absint( $args['page'] ) );
		$offset   = ( $page - 1 ) * $per_page;
		$where_sql = implode( ' AND ', $where );

		$count_sql = 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE ' . $where_sql;

		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params );
		}

		$total = (int) $wpdb->get_var( $count_sql );

		$rows_sql = 'SELECT * FROM ' . self::table() . ' WHERE ' . $where_sql . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				$rows_sql,
				array_merge( $params, array( $per_page, $offset ) )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count transactions.
	 *
	 * @param array $args Query args.
	 * @return int
	 */
	public static function count( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status' => '',
			'source' => '',
			'from'   => '',
		);

		$args   = wp_parse_args( $args, $defaults );
		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		if ( '' !== $args['source'] ) {
			$where[]  = 'source = %s';
			$params[] = sanitize_key( $args['source'] );
		}

		if ( '' !== $args['from'] ) {
			$where[]  = 'created_at >= %s';
			$params[] = $args['from'];
		}

		$sql = 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where );

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Render the transactions admin page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page = 20;
		$rows     = self::query(
			array(
				'status'   => $status,
				'per_page' => $per_page,
				'page'     => $paged,
			)
		);
		$total    = self::count( array( 'status' => $status ) );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );

		include DQRIS_DIR . 'admin/views/transactions.php';
	}

	/**
	 * Convert any date string to a UTC MySQL datetime.
	 *
	 * @param string $value Date string.
	 * @return string
	 */
	public static function to_utc_mysql( $value ) {
		$timestamp = strtotime( (string) $value );

		if ( ! $timestamp ) {
			return current_time( 'mysql', true );
		}

		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * Format a stored UTC datetime in site timezone.
	 *
	 * @param string $value UTC datetime.
	 * @param string $format Date format.
	 * @return string
	 */
	public static function format_datetime( $value, $format = 'd M Y H:i' ) {
		if ( empty( $value ) ) {
			return '—';
		}

		$timestamp = strtotime( $value . ' UTC' );

		if ( ! $timestamp ) {
			return '—';
		}

		return wp_date( $format, $timestamp );
	}

	/**
	 * Human status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pending' => __( 'Pending', 'dynamic-qris' ),
			'paid'    => __( 'Dibayar', 'dynamic-qris' ),
			'expired' => __( 'Kedaluwarsa', 'dynamic-qris' ),
			'failed'  => __( 'Gagal', 'dynamic-qris' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( (string) $status );
	}

	/**
	 * Format Rupiah.
	 *
	 * @param int $amount Amount.
	 * @return string
	 */
	public static function format_rupiah( $amount ) {
		return 'Rp ' . number_format_i18n( (int) $amount, 0 );
	}
}
