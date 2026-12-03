<?php
/**
 * Account information page and AJAX handlers.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays merchant account, billing mode, and provider sessions.
 */
final class DQris_Account_Page {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_dqris_refresh_account', array( __CLASS__, 'ajax_refresh_account' ) );
		add_action( 'wp_ajax_dqris_check_session', array( __CLASS__, 'ajax_check_session' ) );
		add_action( 'wp_ajax_dqris_check_all_sessions', array( __CLASS__, 'ajax_check_all_sessions' ) );
		add_action( 'wp_ajax_dqris_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
	}

	/**
	 * Account cache key.
	 *
	 * @return string
	 */
	private static function account_cache_key() {
		$settings = DQris_Settings::get();

		return 'dqris_account_' . md5( $settings['base_url'] . '|' . $settings['api_key'] );
	}

	/**
	 * Session cache key.
	 *
	 * @param string $selector Provider selector.
	 * @return string
	 */
	private static function session_cache_key( $selector ) {
		$settings = DQris_Settings::get();

		return 'dqris_session_' . md5( $settings['base_url'] . '|' . $settings['api_key'] . '|' . $selector );
	}

	/**
	 * Get account data, cached for 60 seconds.
	 *
	 * @param bool $force Force refresh.
	 * @return array
	 */
	public static function get_account( $force = false ) {
		$client = new DQris_Api_Client();

		if ( ! $client->is_configured() ) {
			return array(
				'success' => false,
				'error'   => __( 'API key atau Base URL belum diatur.', 'dynamic-qris' ),
			);
		}

		$key = self::account_cache_key();

		if ( ! $force ) {
			$cached = get_transient( $key );

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$result = $client->get_account();

		if ( ! empty( $result['success'] ) ) {
			set_transient(
				$key,
				array(
					'success'    => true,
					'data'       => $result['data'],
					'fetched_at' => time(),
				),
				MINUTE_IN_SECONDS
			);
		}

		return $result;
	}

	/**
	 * Get a cached session result.
	 *
	 * @param string $selector Provider selector.
	 * @return array|null
	 */
	public static function get_cached_session( $selector ) {
		$cached = get_transient( self::session_cache_key( $selector ) );

		return is_array( $cached ) ? $cached : null;
	}

	/**
	 * Check one provider session and cache the result.
	 *
	 * @param string $selector Provider selector.
	 * @return array
	 */
	public static function check_session( $selector ) {
		$selector = sanitize_text_field( (string) $selector );

		if ( ! preg_match( '/^(shopee|gopay)(:[a-z0-9_-]{1,64})?$/', $selector ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Provider selector tidak valid.', 'dynamic-qris' ),
			);
		}

		$client = new DQris_Api_Client();
		$result = $client->get_token_status( $selector );

		if ( empty( $result['success'] ) ) {
			return array(
				'success' => false,
				'error'   => $result['error'],
			);
		}

		$data   = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		$status = isset( $data['token_status'] ) ? sanitize_text_field( $data['token_status'] ) : 'not_set';
		$msg    = isset( $data['message'] ) ? sanitize_text_field( $data['message'] ) : '';
		$cached = array(
			'token_status' => $status,
			'message'      => $msg,
			'checked_at'   => time(),
		);

		set_transient( self::session_cache_key( $selector ), $cached, 5 * MINUTE_IN_SECONDS );

		return array(
			'success' => true,
			'data'    => $cached,
		);
	}

	/**
	 * AJAX: refresh account cache.
	 *
	 * @return void
	 */
	public static function ajax_refresh_account() {
		self::check_ajax_permissions();

		$result = self::get_account( true );

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}

		wp_send_json_success( array( 'message' => __( 'Data akun diperbarui.', 'dynamic-qris' ) ) );
	}

	/**
	 * AJAX: check one provider session.
	 *
	 * @return void
	 */
	public static function ajax_check_session() {
		self::check_ajax_permissions();

		$selector = isset( $_POST['selector'] ) ? sanitize_text_field( wp_unslash( $_POST['selector'] ) ) : '';
		$result   = self::check_session( $selector );

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}

		wp_send_json_success( $result['data'] );
	}

	/**
	 * AJAX: check every available provider session.
	 *
	 * @return void
	 */
	public static function ajax_check_all_sessions() {
		self::check_ajax_permissions();

		$account = self::get_account();

		if ( empty( $account['success'] ) ) {
			wp_send_json_error( array( 'message' => $account['error'] ) );
		}

		$providers = isset( $account['data']['providers'] ) && is_array( $account['data']['providers'] ) ? $account['data']['providers'] : array();
		$sessions  = array();
		$count     = 0;

		foreach ( $providers as $provider ) {
			if ( $count >= 10 ) {
				break;
			}

			$name = isset( $provider['provider'] ) ? $provider['provider'] : '';

			if ( ! in_array( $name, array( 'shopee', 'gopay' ), true ) ) {
				continue;
			}

			$selector = isset( $provider['provider_selector'] ) ? $provider['provider_selector'] : '';
			$result   = self::check_session( $selector );

			if ( ! empty( $result['success'] ) ) {
				$sessions[ $selector ] = $result['data'];
			}

			$count++;
		}

		wp_send_json_success( array( 'sessions' => $sessions ) );
	}

	/**
	 * AJAX: test gateway connection.
	 *
	 * @return void
	 */
	public static function ajax_test_connection() {
		self::check_ajax_permissions();

		$has_override = isset( $_POST['api_key'] ) || isset( $_POST['base_url'] );

		if ( $has_override ) {
			$api_key  = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
			$base_url = isset( $_POST['base_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['base_url'] ) ) ) : '';
			$scheme   = wp_parse_url( $base_url, PHP_URL_SCHEME );
			$host     = wp_parse_url( $base_url, PHP_URL_HOST );

			if ( '' !== $base_url && ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ! $host ) ) {
				wp_send_json_error( array( 'message' => __( 'Base URL harus berupa URL http:// atau https:// yang valid.', 'dynamic-qris' ) ) );
			}

			$client = new DQris_Api_Client( $api_key, '' !== $base_url ? $base_url : null );
			$result = $client->get_account();
		} else {
			$result = self::get_account( true );
		}

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}

		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();

		wp_send_json_success(
			array(
				'message'  => __( 'Koneksi berhasil.', 'dynamic-qris' ),
				'balance'  => self::format_rupiah( $data['balance'] ?? 0 ),
				'provider' => $data['active_provider_selector'] ?? ( $data['active_provider'] ?? '—' ),
				'fee'      => self::format_rupiah( $data['qris_creation_fee'] ?? 0 ),
			)
		);
	}

	/**
	 * Shared AJAX permission check.
	 *
	 * @return void
	 */
	private static function check_ajax_permissions() {
		check_ajax_referer( 'dqris_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Anda tidak punya izin.', 'dynamic-qris' ) ) );
		}
	}

	/**
	 * Human label for a provider/session status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'valid'          => __( 'Sesi valid', 'dynamic-qris' ),
			'invalid'        => __( 'Sesi tidak valid', 'dynamic-qris' ),
			'not_set'        => __( 'Belum diatur', 'dynamic-qris' ),
			'not_configured' => __( 'Belum dikonfigurasi', 'dynamic-qris' ),
			'configured'     => __( 'Siap', 'dynamic-qris' ),
			'incomplete'     => __( 'Belum lengkap', 'dynamic-qris' ),
			'expired'        => __( 'Kedaluwarsa', 'dynamic-qris' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( (string) $status );
	}

	/**
	 * CSS class for a status badge.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_class( $status ) {
		if ( in_array( $status, array( 'valid', 'configured' ), true ) ) {
			return 'is-success';
		}

		if ( in_array( $status, array( 'invalid' ), true ) ) {
			return 'is-error';
		}

		if ( in_array( $status, array( 'not_set', 'not_configured', 'incomplete', 'expired' ), true ) ) {
			return 'is-warning';
		}

		return 'is-neutral';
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

	/**
	 * Render the account page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = DQris_Settings::get();
		$account  = self::get_account();
		$sessions = array();

		if ( ! empty( $account['success'] ) && ! empty( $account['data']['providers'] ) ) {
			foreach ( $account['data']['providers'] as $provider ) {
				$selector = isset( $provider['provider_selector'] ) ? $provider['provider_selector'] : '';

				if ( $selector ) {
					$session = self::get_cached_session( $selector );

					if ( $session ) {
						$sessions[ $selector ] = $session;
					}
				}
			}
		}

		include DQRIS_DIR . 'admin/views/account.php';
	}
}
