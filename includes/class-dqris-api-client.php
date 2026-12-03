<?php
/**
 * HTTP client for the Karuhun QRIS gateway.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around the WordPress HTTP API.
 */
final class DQris_Api_Client {

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Base URL.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Constructor.
	 *
	 * @param string|null $api_key  Optional API key override.
	 * @param string|null $base_url Optional base URL override.
	 */
	public function __construct( $api_key = null, $base_url = null ) {
		$settings       = DQris_Settings::get();
		$this->api_key  = null !== $api_key ? (string) $api_key : (string) $settings['api_key'];
		$this->base_url = untrailingslashit( null !== $base_url ? (string) $base_url : (string) $settings['base_url'] );
	}

	/**
	 * Whether the client has enough configuration to make requests.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== trim( $this->api_key ) && '' !== trim( $this->base_url );
	}

	/**
	 * Get the configured base URL.
	 *
	 * @return string
	 */
	public function get_base_url() {
		return $this->base_url;
	}

	/**
	 * Mask an API key for display.
	 *
	 * @param string $key API key.
	 * @return string
	 */
	public static function mask_key( $key ) {
		$key = (string) $key;

		if ( '' === $key ) {
			return '';
		}

		if ( strlen( $key ) <= 12 ) {
			return str_repeat( '•', max( 4, strlen( $key ) - 2 ) ) . substr( $key, -2 );
		}

		return substr( $key, 0, 8 ) . str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/**
	 * Make a request to the gateway.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path relative to base URL.
	 * @param array|null $body   Optional JSON body.
	 * @param array      $args   Extra options: idempotency_key, timeout.
	 * @return array
	 */
	public function request( $method, $path, $body = null, $args = array() ) {
		if ( ! $this->is_configured() ) {
			return $this->error( __( 'API key atau Base URL belum diatur.', 'dynamic-qris' ) );
		}

		$url     = $this->base_url . '/' . ltrim( $path, '/' );
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'Karuhun-QRIS-WordPress/' . DQRIS_VERSION,
			'x-api-key'  => $this->api_key,
		);

		if ( ! empty( $args['idempotency_key'] ) ) {
			$headers['Idempotency-Key'] = (string) $args['idempotency_key'];
		}

		$request_args = array(
			'method'      => strtoupper( $method ),
			'headers'     => $headers,
			'timeout'     => isset( $args['timeout'] ) ? absint( $args['timeout'] ) : 25,
			'redirection' => 0,
			'sslverify'   => (bool) apply_filters( 'dqris_sslverify', true ),
		);

		if ( null !== $body ) {
			$request_args['headers']['Content-Type'] = 'application/json';
			$request_args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $request_args );

		if ( is_wp_error( $response ) ) {
			return $this->error( $response->get_error_message() );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			return $this->error(
				__( 'Respons gateway tidak valid.', 'dynamic-qris' ),
				$status,
				$raw
			);
		}

		if ( $status < 200 || $status >= 300 ) {
			$message = isset( $decoded['error'] ) ? (string) $decoded['error'] : sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Gateway mengembalikan HTTP %d.', 'dynamic-qris' ),
				$status
			);

			$error = $this->error( $message, $status, $decoded );

			if ( isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
				$error['data'] = $decoded['data'];
			}

			return $error;
		}

		if ( empty( $decoded['success'] ) ) {
			$message = isset( $decoded['error'] ) ? (string) $decoded['error'] : __( 'Permintaan gateway gagal.', 'dynamic-qris' );

			$error = $this->error( $message, $status, $decoded );

			if ( isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
				$error['data'] = $decoded['data'];
			}

			return $error;
		}

		return array(
			'success' => true,
			'status'  => $status,
			'data'    => isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array(),
			'raw'     => $decoded,
		);
	}

	/**
	 * Get merchant account information.
	 *
	 * @return array
	 */
	public function get_account() {
		return $this->request( 'GET', '/v1/account' );
	}

	/**
	 * Create a transaction.
	 *
	 * @param int      $amount          Requested amount.
	 * @param string   $description     Description.
	 * @param string   $callback_url    Optional callback URL.
	 * @param array    $products        Optional product lines.
	 * @param string   $idempotency_key Optional idempotency key.
	 * @return array
	 */
	public function create_transaction( $amount, $description, $callback_url = '', $products = array(), $idempotency_key = '' ) {
		$body = array(
			'amount'      => (int) $amount,
			'description' => (string) $description,
		);

		if ( '' !== trim( (string) $callback_url ) ) {
			$body['callback_url'] = (string) $callback_url;
		}

		if ( ! empty( $products ) ) {
			$body['products'] = $products;
		}

		return $this->request(
			'POST',
			'/v1/transaction',
			$body,
			array(
				'idempotency_key' => $idempotency_key,
				'timeout'         => 35,
			)
		);
	}

	/**
	 * Check a payment by token.
	 *
	 * @param string $token QRIS token.
	 * @return array
	 */
	public function check_payment( $token ) {
		return $this->request(
			'POST',
			'/v1/payment/check',
			array(
				'token' => (string) $token,
				'wait'  => false,
			),
			array( 'timeout' => 35 )
		);
	}

	/**
	 * Get provider session status.
	 *
	 * @param string $selector Provider selector, e.g. shopee:default.
	 * @return array
	 */
	public function get_token_status( $selector ) {
		$result = $this->request( 'GET', '/token-status?provider=' . rawurlencode( (string) $selector ) );

		/*
		 * The gateway answers `success: false` for `not_set` and `invalid`
		 * sessions but still returns a usable `data.token_status`. Treat that
		 * as a successful status lookup instead of a transport error.
		 */
		if ( empty( $result['success'] ) && ! empty( $result['data']['token_status'] ) ) {
			return array(
				'success' => true,
				'status'  => (int) ( $result['status'] ?? 200 ),
				'data'    => $result['data'],
				'raw'     => $result['raw'] ?? null,
			);
		}

		return $result;
	}

	/**
	 * Validate that a payment link uses the configured gateway host.
	 *
	 * @param string $url Payment link.
	 * @return bool
	 */
	public function validate_payment_link( $url ) {
		$url  = (string) $url;
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$base = wp_parse_url( $this->base_url, PHP_URL_HOST );
		$type = wp_parse_url( $url, PHP_URL_SCHEME );

		return $host && $base && strtolower( $host ) === strtolower( $base ) && in_array( strtolower( (string) $type ), array( 'http', 'https' ), true );
	}

	/**
	 * Build an error result.
	 *
	 * @param string $message Error message.
	 * @param int    $status  HTTP status.
	 * @param mixed  $raw     Raw response.
	 * @return array
	 */
	private function error( $message, $status = 0, $raw = null ) {
		return array(
			'success' => false,
			'status'  => (int) $status,
			'error'   => (string) $message,
			'raw'     => $raw,
		);
	}
}
