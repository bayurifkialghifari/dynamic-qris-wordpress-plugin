<?php
/**
 * Webhook delivery log.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores webhook deliveries for idempotency and debugging.
 */
final class DQris_Webhook_Log {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'dqris_webhook_logs';
	}

	/**
	 * Get a delivery by ID.
	 *
	 * @param string $delivery_id Delivery ID.
	 * @return object|null
	 */
	public static function get( $delivery_id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE delivery_id = %s',
				(string) $delivery_id
			)
		);
	}

	/**
	 * Begin processing a delivery.
	 *
	 * @param string $delivery_id Delivery ID.
	 * @param string $event       Event name.
	 * @param string $token       Token.
	 * @param string $payload     Raw payload.
	 * @return array
	 */
	public static function begin( $delivery_id, $event, $token, $payload ) {
		global $wpdb;

		$delivery_id = (string) $delivery_id;
		$existing    = self::get( $delivery_id );

		if ( $existing ) {
			if ( 'success' === $existing->status ) {
				return array(
					'accepted' => false,
					'reason'   => 'duplicate',
				);
			}

			if ( 'processing' === $existing->status ) {
				return array(
					'accepted' => false,
					'reason'   => 'processing',
				);
			}

			$wpdb->update(
				self::table(),
				array(
					'status'     => 'processing',
					'http_status' => 0,
					'message'    => null,
					'payload'    => $payload,
					'token'      => $token,
					'event'      => $event,
					'updated_at' => current_time( 'mysql', true ),
				),
				array( 'delivery_id' => $delivery_id ),
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' ),
				array( '%s' )
			);

			return array(
				'accepted' => true,
				'reason'   => 'retry',
			);
		}

		$inserted = $wpdb->insert(
			self::table(),
			array(
				'delivery_id' => $delivery_id,
				'event'       => $event,
				'token'       => $token,
				'status'      => 'processing',
				'http_status' => 0,
				'payload'     => $payload,
				'created_at'  => current_time( 'mysql', true ),
				'updated_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			$existing = self::get( $delivery_id );

			if ( $existing && 'failed' === $existing->status ) {
				$wpdb->update(
					self::table(),
					array(
						'status'     => 'processing',
						'http_status' => 0,
						'message'    => null,
						'updated_at' => current_time( 'mysql', true ),
					),
					array( 'delivery_id' => $delivery_id ),
					array( '%s', '%d', '%s', '%s' ),
					array( '%s' )
				);

				return array(
					'accepted' => true,
					'reason'   => 'retry',
				);
			}

			return array(
				'accepted' => false,
				'reason'   => 'duplicate',
			);
		}

		return array(
			'accepted' => true,
			'reason'   => 'new',
		);
	}

	/**
	 * Finish a delivery.
	 *
	 * @param string $delivery_id Delivery ID.
	 * @param string $status      Status.
	 * @param int    $http_status HTTP status.
	 * @param string $message     Message.
	 * @return void
	 */
	public static function finish( $delivery_id, $status, $http_status, $message = '' ) {
		global $wpdb;

		$wpdb->update(
			self::table(),
			array(
				'status'      => $status,
				'http_status' => (int) $http_status,
				'message'     => (string) $message,
				'updated_at'  => current_time( 'mysql', true ),
			),
			array( 'delivery_id' => (string) $delivery_id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%s' )
		);
	}

	/**
	 * Query deliveries.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function query( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'per_page' => 20,
				'page'     => 1,
			)
		);

		$per_page = max( 1, min( 100, absint( $args['per_page'] ) ) );
		$page     = max( 1, absint( $args['page'] ) );
		$offset   = ( $page - 1 ) * $per_page;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
				$per_page,
				$offset
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count deliveries.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}

	/**
	 * Delete old deliveries.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;

		$days = max( 1, absint( DQris_Settings::get( 'log_retention_days', 30 ) ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . self::table() . ' WHERE created_at < %s',
				$cutoff
			)
		);
	}
}
