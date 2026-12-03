<?php
/**
 * Webhook REST endpoint.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles payment.success webhooks from the gateway.
 */
final class DQris_Webhook_Handler {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the webhook route.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'dynamic-qris/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle an incoming webhook.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( $request ) {
		$raw         = (string) $request->get_body();
		$signature   = (string) $request->get_header( 'x-karuhun-signature' );
		$delivery_id = sanitize_text_field( (string) $request->get_header( 'x-karuhun-delivery' ) );
		$header_event = strtolower( sanitize_text_field( (string) $request->get_header( 'x-karuhun-event' ) ) );
		$settings    = DQris_Settings::get();
		$secret      = trim( (string) $settings['webhook_secret'] );
		$require     = ! empty( $settings['require_signature'] );

		if ( '' === $delivery_id ) {
			return new WP_Error(
				'dqris_missing_delivery',
				__( 'Header x-karuhun-delivery wajib dikirim.', 'dynamic-qris' ),
				array( 'status' => 400 )
			);
		}

		if ( $require ) {
			if ( '' === $secret ) {
				return new WP_Error(
					'dqris_missing_secret',
					__( 'Webhook secret belum diatur di plugin.', 'dynamic-qris' ),
					array( 'status' => 503 )
				);
			}

			if ( ! self::verify_signature( $raw, $signature, $secret ) ) {
				return new WP_Error(
					'dqris_invalid_signature',
					__( 'Signature webhook tidak valid.', 'dynamic-qris' ),
					array( 'status' => 401 )
				);
			}
		}

		$payload = json_decode( $raw, true );

		if ( ! is_array( $payload ) ) {
			return new WP_Error(
				'dqris_invalid_payload',
				__( 'Payload webhook bukan JSON yang valid.', 'dynamic-qris' ),
				array( 'status' => 400 )
			);
		}

		$event = isset( $payload['event'] ) ? strtolower( sanitize_text_field( $payload['event'] ) ) : $header_event;
		$token = isset( $payload['token'] ) ? sanitize_text_field( $payload['token'] ) : '';
		$is_test = ! empty( $payload['is_test'] );

		$begin = DQris_Webhook_Log::begin( $delivery_id, $event, $token, $raw );

		if ( empty( $begin['accepted'] ) ) {
			return new WP_REST_Response(
				array(
					'success'   => true,
					'duplicate' => true,
					'reason'    => $begin['reason'],
				),
				200
			);
		}

		if ( $is_test ) {
			DQris_Webhook_Log::finish( $delivery_id, 'success', 200, __( 'Test webhook diterima.', 'dynamic-qris' ) );

			return new WP_REST_Response(
				array(
					'success' => true,
					'test'    => true,
				),
				200
			);
		}

		if ( 'payment.success' !== $event ) {
			DQris_Webhook_Log::finish( $delivery_id, 'ignored', 200, __( 'Event tidak diproses.', 'dynamic-qris' ) );

			return new WP_REST_Response(
				array(
					'success' => true,
					'ignored' => true,
				),
				200
			);
		}

		if ( '' === $token || ( isset( $payload['status'] ) && 'success' !== $payload['status'] ) ) {
			DQris_Webhook_Log::finish( $delivery_id, 'failed', 400, __( 'Token atau status webhook tidak valid.', 'dynamic-qris' ) );

			return new WP_Error(
				'dqris_invalid_payload',
				__( 'Token atau status webhook tidak valid.', 'dynamic-qris' ),
				array( 'status' => 400 )
			);
		}

		if ( ! isset( $payload['amount'] ) || ! is_numeric( $payload['amount'] ) ) {
			DQris_Webhook_Log::finish( $delivery_id, 'failed', 400, __( 'Nominal webhook tidak valid.', 'dynamic-qris' ) );

			return new WP_Error(
				'dqris_invalid_amount',
				__( 'Nominal webhook tidak valid.', 'dynamic-qris' ),
				array( 'status' => 400 )
			);
		}

		$row = DQris_Transactions::get_by_token( $token );

		if ( ! $row ) {
			DQris_Webhook_Log::finish( $delivery_id, 'failed', 404, __( 'Transaksi dengan token tersebut tidak ditemukan.', 'dynamic-qris' ) );

			return new WP_Error(
				'dqris_unknown_token',
				__( 'Transaksi dengan token tersebut tidak ditemukan.', 'dynamic-qris' ),
				array( 'status' => 404 )
			);
		}

		$result = DQris_Transactions::fulfill( $row, $payload, $delivery_id );

		if ( empty( $result['success'] ) ) {
			DQris_Webhook_Log::finish( $delivery_id, 'failed', 400, $result['error'] );

			return new WP_Error(
				'dqris_fulfillment_failed',
				$result['error'],
				array( 'status' => 400 )
			);
		}

		DQris_Webhook_Log::finish( $delivery_id, 'success', 200, __( 'Pembayaran diproses.', 'dynamic-qris' ) );

		return new WP_REST_Response(
			array(
				'success'   => true,
				'duplicate' => ! empty( $result['duplicate'] ),
			),
			200
		);
	}

	/**
	 * Verify the HMAC signature.
	 *
	 * @param string $raw       Raw body.
	 * @param string $signature Header value.
	 * @param string $secret    Webhook secret.
	 * @return bool
	 */
	private static function verify_signature( $raw, $signature, $secret ) {
		$signature = trim( (string) $signature );

		if ( '' === $signature || '' === $secret ) {
			return false;
		}

		if ( 0 === strpos( $signature, 'sha256=' ) ) {
			$signature = substr( $signature, 7 );
		}

		if ( ! preg_match( '/^[a-f0-9]{64}$/i', $signature ) ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $raw, $secret );

		return hash_equals( strtolower( $expected ), strtolower( $signature ) );
	}

	/**
	 * Render the webhook admin page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page  = 20;
		$rows      = DQris_Webhook_Log::query(
			array(
				'per_page' => $per_page,
				'page'     => $paged,
			)
		);
		$total     = DQris_Webhook_Log::count();
		$pages     = max( 1, (int) ceil( $total / $per_page ) );
		$settings  = DQris_Settings::get();
		$webhook_url = DQris_Settings::webhook_url();

		include DQRIS_DIR . 'admin/views/webhook.php';
	}
}
