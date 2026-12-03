<?php
/**
 * Shortcode checkout for non-WooCommerce sites.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a checkout form and creates transactions through the gateway.
 */
final class DQris_Checkout_Shortcode {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'dynamic_qris_checkout', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_nopriv_dqris_checkout', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_dqris_checkout', array( __CLASS__, 'handle_submit' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_dqris_checkout_nonce', array( __CLASS__, 'ajax_refresh_nonce' ) );
		add_action( 'wp_ajax_nopriv_dqris_checkout_nonce', array( __CLASS__, 'ajax_refresh_nonce' ) );
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		wp_enqueue_style(
			'dqris-checkout',
			DQRIS_URL . 'assets/css/checkout.css',
			array(),
			DQRIS_VERSION
		);

		wp_enqueue_script(
			'dqris-checkout',
			DQRIS_URL . 'assets/js/checkout.js',
			array(),
			DQRIS_VERSION,
			true
		);

		wp_localize_script(
			'dqris-checkout',
			'DQrisCheckout',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonceAction' => 'dqris_checkout_nonce',
			)
		);
	}

	/**
	 * Return a fresh checkout nonce.
	 *
	 * Cached pages can contain a nonce that has already expired. The checkout
	 * script calls this endpoint on load so the form keeps working even when
	 * the page itself is served from a long-lived full-page cache.
	 *
	 * @return void
	 */
	public static function ajax_refresh_nonce() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';

		if ( 'POST' !== strtoupper( $method ) ) {
			wp_send_json_error( array( 'message' => __( 'Metode tidak didukung.', 'dynamic-qris' ) ), 405 );
		}

		nocache_headers();

		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( 'dqris_checkout' ),
			)
		);
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$settings = DQris_Settings::get();
		$atts     = shortcode_atts(
			array(
				'amount'              => '',
				'description'         => '',
				'title'               => '',
				'button'              => '',
				'min_amount'          => '',
				'allow_custom_amount' => '',
				'class'               => '',
			),
			$atts,
			'dynamic_qris_checkout'
		);

		$amount             = absint( $atts['amount'] );
		$custom_allowed     = '' === $atts['allow_custom_amount']
			? ! empty( $settings['checkout_allow_custom_amount'] )
			: in_array( strtolower( (string) $atts['allow_custom_amount'] ), array( '1', 'yes', 'true' ), true );
		$global_min         = max( 1, absint( $settings['checkout_min_amount'] ) );
		$global_max         = max( $global_min, absint( $settings['checkout_max_amount'] ) );
		$min_amount         = min(
			$global_max,
			max( $global_min, absint( '' !== $atts['min_amount'] ? $atts['min_amount'] : $global_min ) )
		);
		$max_amount         = $global_max;
		$title              = '' !== $atts['title'] ? $atts['title'] : $settings['checkout_title'];
		$display_description = '' !== $atts['description'] ? $atts['description'] : $settings['checkout_description'];
		$transaction_description = '' !== $atts['description'] ? $atts['description'] : __( 'Pembayaran QRIS', 'dynamic-qris' );
		$button             = '' !== $atts['button'] ? $atts['button'] : $settings['checkout_button_text'];
		$class              = sanitize_html_class( $atts['class'] );

		if ( ! $amount && ! $custom_allowed ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="dqris-checkout dqris-checkout--notice">' . esc_html__( 'Shortcode Dynamic QRIS membutuhkan atribut amount, atau aktifkan input nominal di halaman Checkout.', 'dynamic-qris' ) . '</div>';
			}

			return '';
		}

		$error = '';

		if ( isset( $_GET['dqris_error'] ) ) {
			$error = sanitize_text_field( wp_unslash( $_GET['dqris_error'] ) );
		}

		$status_row = null;
		$token      = isset( $_COOKIE['dqris_last_token'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['dqris_last_token'] ) ) : '';

		if ( '' !== $token ) {
			$status_row = DQris_Transactions::get_by_token( $token );
		}

		$checkout_id = wp_generate_uuid4();
		$signature   = hash_hmac( 'sha256', (string) $amount, wp_salt( 'nonce' ) );

		$vars = array(
			'amount'                  => $amount,
			'custom_allowed'          => $custom_allowed,
			'min_amount'              => $min_amount,
			'max_amount'              => $max_amount,
			'title'                   => $title,
			'display_description'     => $display_description,
			'transaction_description' => $transaction_description,
			'button'                  => $button,
			'class'                   => $class,
			'error'                   => $error,
			'status_row'              => $status_row,
			'checkout_id'             => $checkout_id,
			'signature'               => $signature,
			'action_url'              => admin_url( 'admin-post.php' ),
			'nonce'                   => wp_create_nonce( 'dqris_checkout' ),
		);

		ob_start();
		include DQRIS_DIR . 'templates/checkout-form.php';

		return (string) ob_get_clean();
	}

	/**
	 * Handle the checkout form submission.
	 *
	 * @return void
	 */
	public static function handle_submit() {
		$nonce = isset( $_POST['dqris_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['dqris_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'dqris_checkout' ) ) {
			self::redirect_error( __( 'Sesi checkout sudah kedaluwarsa. Silakan muat ulang halaman.', 'dynamic-qris' ) );
		}

		if ( ! empty( $_POST['dqris_website'] ) ) {
			self::redirect_error( __( 'Permintaan ditolak.', 'dynamic-qris' ) );
		}

		$settings    = DQris_Settings::get();
		$fixed       = ! empty( $_POST['dqris_fixed'] );
		$description = isset( $_POST['dqris_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dqris_description'] ) ) : '';
		$description = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 500 ) : substr( $description, 0, 500 );

		if ( $fixed ) {
			$amount    = absint( $_POST['dqris_amount'] ?? 0 );
			$signature = isset( $_POST['dqris_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['dqris_sig'] ) ) : '';
			$expected  = hash_hmac( 'sha256', (string) $amount, wp_salt( 'nonce' ) );

			if ( ! $amount || ! hash_equals( $expected, $signature ) ) {
				self::redirect_error( __( 'Nominal checkout tidak valid. Silakan muat ulang halaman.', 'dynamic-qris' ) );
			}
		} else {
			if ( empty( $settings['checkout_allow_custom_amount'] ) ) {
				self::redirect_error( __( 'Input nominal tidak diaktifkan.', 'dynamic-qris' ) );
			}

			$amount = absint( $_POST['dqris_custom_amount'] ?? 0 );
			$min    = max( 1, absint( $settings['checkout_min_amount'] ) );
			$max    = max( $min, absint( $settings['checkout_max_amount'] ) );
			$asked_min = absint( $_POST['dqris_min_amount'] ?? 0 );

			if ( $asked_min > 0 ) {
				$min = min( $max, max( $min, $asked_min ) );
			}

			if ( $amount < $min || $amount > $max ) {
				self::redirect_error(
					sprintf(
						/* translators: 1: minimum amount, 2: maximum amount. */
						__( 'Nominal harus antara Rp %1$s dan Rp %2$s.', 'dynamic-qris' ),
						number_format_i18n( $min, 0 ),
						number_format_i18n( $max, 0 )
					)
				);
			}

			$description = __( 'Pembayaran QRIS', 'dynamic-qris' );
		}

		if ( ! self::rate_limit_ok() ) {
			self::redirect_error( __( 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.', 'dynamic-qris' ) );
		}

		$client = new DQris_Api_Client();

		if ( ! $client->is_configured() ) {
			self::redirect_error( __( 'Gateway QRIS belum dikonfigurasi oleh admin.', 'dynamic-qris' ) );
		}

		$checkout_id = isset( $_POST['dqris_checkout_id'] ) ? sanitize_text_field( wp_unslash( $_POST['dqris_checkout_id'] ) ) : '';
		$checkout_id = preg_replace( '/[^a-zA-Z0-9\-]/', '', $checkout_id );

		/*
		 * Cached pages would otherwise hand the same idempotency key to every
		 * visitor. JavaScript replaces the server-rendered ID with a unique
		 * per-page-load ID; without JavaScript we generate a fresh one.
		 */
		if ( empty( $_POST['dqris_js'] ) || strlen( $checkout_id ) < 16 ) {
			$checkout_id = wp_generate_uuid4();
		}
		$callback    = ! empty( $settings['send_callback_url'] ) ? DQris_Settings::webhook_url() : '';
		$products    = array(
			array(
				'name'  => '' !== $description ? $description : __( 'Pembayaran QRIS', 'dynamic-qris' ),
				'price' => $amount,
				'qty'   => 1,
			),
		);

		$result = $client->create_transaction(
			$amount,
			$description,
			$callback,
			$products,
			'wp_' . ( $checkout_id ? $checkout_id : wp_generate_uuid4() )
		);

		if ( empty( $result['success'] ) ) {
			self::redirect_error( $result['error'] );
		}

		$data         = $result['data'];
		$payment_link = isset( $data['payment_link'] ) ? (string) $data['payment_link'] : '';

		if ( ! $payment_link || ! $client->validate_payment_link( $payment_link ) ) {
			self::redirect_error( __( 'Gateway mengembalikan payment link yang tidak valid.', 'dynamic-qris' ) );
		}

		$row_id = DQris_Transactions::create_from_api(
			$data,
			array(
				'source'      => 'shortcode',
				'description' => $description,
			)
		);

		if ( ! $row_id ) {
			self::redirect_error( __( 'Transaksi berhasil dibuat tetapi gagal disimpan. Hubungi admin.', 'dynamic-qris' ) );
		}

		$token = isset( $data['token'] ) ? sanitize_text_field( $data['token'] ) : '';

		if ( $token && ! headers_sent() ) {
			setcookie(
				'dqris_last_token',
				$token,
				array(
					'expires'  => time() + HOUR_IN_SECONDS,
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}

		wp_redirect( $payment_link );
		exit;
	}

	/**
	 * Simple per-IP rate limiter.
	 *
	 * @return bool
	 */
	private static function rate_limit_ok() {
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key     = 'dqris_rate_' . md5( $ip );
		$limit   = (int) apply_filters( 'dqris_checkout_rate_limit', 5 );
		$current = (int) get_transient( $key );

		if ( $current >= $limit ) {
			return false;
		}

		set_transient( $key, $current + 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Redirect back with an error message.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private static function redirect_error( $message ) {
		$back = wp_get_referer();

		if ( ! $back ) {
			$back = home_url( '/' );
		}

		$back_host = wp_parse_url( $back, PHP_URL_HOST );
		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		if ( ! $back_host || ! $home_host || strtolower( $back_host ) !== strtolower( $home_host ) ) {
			$back = home_url( '/' );
		}

		$back = remove_query_arg( 'dqris_error', $back );
		$url  = add_query_arg( 'dqris_error', rawurlencode( (string) $message ), $back );

		wp_safe_redirect( $url );
		exit;
	}
}
