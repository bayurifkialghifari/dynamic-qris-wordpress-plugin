<?php
/**
 * Plugin settings.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage, Settings API fields, and custom form handlers.
 */
final class DQris_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'dqris_settings';

	/**
	 * Settings group.
	 */
	const GROUP = 'dqris_settings_group';

	/**
	 * Return default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'                    => '',
			'base_url'                   => 'https://kqris.web.id',
			'webhook_secret'             => '',
			'require_signature'          => 1,
			'send_callback_url'          => 1,
			'checkout_title'             => 'Pembayaran QRIS',
			'checkout_description'       => 'Scan QRIS dengan aplikasi e-wallet atau mobile banking untuk menyelesaikan pembayaran.',
			'checkout_button_text'       => 'Bayar dengan QRIS',
			'checkout_min_amount'        => 1000,
			'checkout_max_amount'        => 10000000,
			'checkout_allow_custom_amount' => 0,
			'checkout_page_id'           => 0,
			'enable_cron'                => 1,
			'log_retention_days'         => 30,
		);
	}

	/**
	 * Get one setting or all settings.
	 *
	 * @param string|null $key     Optional key.
	 * @param mixed       $default Fallback value.
	 * @return mixed
	 */
	public static function get( $key = null, $default = null ) {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = array_merge( self::defaults(), $stored );

		if ( null === $key ) {
			return $settings;
		}

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Update a subset of settings.
	 *
	 * @param array $values Values to merge.
	 * @return array
	 */
	public static function update( $values ) {
		$settings = array_merge( self::get(), (array) $values );
		update_option( self::OPTION, $settings, false );
		self::clear_cache();
		DQris_Installer::schedule_events();

		return $settings;
	}

	/**
	 * Webhook URL exposed by this site.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( 'dynamic-qris/v1/webhook' );
	}

	/**
	 * Whether a URL host is reachable from the public internet.
	 *
	 * The gateway rejects callback URLs that point to localhost, private
	 * networks, or reserved IP ranges. Local/staging WordPress installs must
	 * omit callback_url and use the default webhook configured in the CMS.
	 *
	 * @param string $url URL to inspect.
	 * @return bool
	 */
	public static function is_public_url( $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}

		$host = strtolower( trim( $host, '[]' ) );

		if ( in_array( $host, array( 'localhost', 'localhost.localdomain', 'host.docker.internal', 'host.containers.internal' ), true ) ) {
			return false;
		}

		foreach ( array( '.local', '.localhost', '.internal', '.lan', '.home', '.test' ) as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return false;
			}
		}

		// Single-label hostnames (for example "wordpress") are not public.
		if ( false === strpos( $host, '.' ) && false === strpos( $host, ':' ) ) {
			return false;
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}

		return true;
	}

	/**
	 * Callback URL to send with a transaction.
	 *
	 * Returns an empty string when the site is not publicly reachable so the
	 * gateway falls back to the webhook configured in the CMS instead of
	 * rejecting the whole transaction.
	 *
	 * @return string
	 */
	public static function callback_url() {
		$settings = self::get();

		if ( empty( $settings['send_callback_url'] ) ) {
			return '';
		}

		$url = self::webhook_url();

		if ( ! self::is_public_url( $url ) ) {
			$url = '';
		}

		/**
		 * Filter the callback URL sent to the gateway.
		 *
		 * Useful for local development through a tunnel (ngrok, Cloudflare
		 * Tunnel, etc.) while keeping the WordPress site URL on localhost.
		 *
		 * @param string $url      Callback URL, or an empty string when the
		 *                         site host is not publicly reachable.
		 * @param array  $settings Current plugin settings.
		 */
		return (string) apply_filters( 'dqris_callback_url', $url, $settings );
	}

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_dqris_save_checkout', array( __CLASS__, 'handle_save_checkout' ) );
		add_action( 'admin_post_dqris_create_checkout_page', array( __CLASS__, 'handle_create_checkout_page' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
	}

	/**
	 * Register Settings API fields.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'dqris_connection',
			__( 'Koneksi Gateway', 'dynamic-qris' ),
			array( __CLASS__, 'section_connection' ),
			'dynamic-qris-settings'
		);

		add_settings_field(
			'api_key',
			__( 'API Key', 'dynamic-qris' ),
			array( __CLASS__, 'field_api_key' ),
			'dynamic-qris-settings',
			'dqris_connection'
		);

		add_settings_field(
			'base_url',
			__( 'Base URL', 'dynamic-qris' ),
			array( __CLASS__, 'field_base_url' ),
			'dynamic-qris-settings',
			'dqris_connection'
		);

		add_settings_field(
			'test_connection',
			__( 'Tes Koneksi', 'dynamic-qris' ),
			array( __CLASS__, 'field_test_connection' ),
			'dynamic-qris-settings',
			'dqris_connection'
		);

		add_settings_section(
			'dqris_webhook',
			__( 'Webhook', 'dynamic-qris' ),
			array( __CLASS__, 'section_webhook' ),
			'dynamic-qris-settings'
		);

		add_settings_field(
			'webhook_url',
			__( 'URL Webhook', 'dynamic-qris' ),
			array( __CLASS__, 'field_webhook_url' ),
			'dynamic-qris-settings',
			'dqris_webhook'
		);

		add_settings_field(
			'webhook_secret',
			__( 'Webhook Secret', 'dynamic-qris' ),
			array( __CLASS__, 'field_webhook_secret' ),
			'dynamic-qris-settings',
			'dqris_webhook'
		);

		add_settings_field(
			'require_signature',
			__( 'Wajib Signature', 'dynamic-qris' ),
			array( __CLASS__, 'field_require_signature' ),
			'dynamic-qris-settings',
			'dqris_webhook'
		);

		add_settings_field(
			'send_callback_url',
			__( 'Kirim Callback URL', 'dynamic-qris' ),
			array( __CLASS__, 'field_send_callback_url' ),
			'dynamic-qris-settings',
			'dqris_webhook'
		);

		add_settings_section(
			'dqris_advanced',
			__( 'Lanjutan', 'dynamic-qris' ),
			array( __CLASS__, 'section_advanced' ),
			'dynamic-qris-settings'
		);

		add_settings_field(
			'enable_cron',
			__( 'Cek Otomatis', 'dynamic-qris' ),
			array( __CLASS__, 'field_enable_cron' ),
			'dynamic-qris-settings',
			'dqris_advanced'
		);

		add_settings_field(
			'log_retention_days',
			__( 'Simpan Log Webhook', 'dynamic-qris' ),
			array( __CLASS__, 'field_log_retention_days' ),
			'dynamic-qris-settings',
			'dqris_advanced'
		);
	}

	/**
	 * Sanitize the main settings form.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$settings = self::get();

		if ( array_key_exists( 'api_key', $input ) ) {
			$settings['api_key'] = sanitize_text_field( $input['api_key'] );
		}

		if ( array_key_exists( 'base_url', $input ) ) {
			$base_url = esc_url_raw( trim( $input['base_url'] ) );
			$scheme   = wp_parse_url( $base_url, PHP_URL_SCHEME );
			$host     = wp_parse_url( $base_url, PHP_URL_HOST );

			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ! $host ) {
				add_settings_error(
					self::OPTION,
					'dqris_base_url',
					__( 'Base URL harus berupa URL http:// atau https:// yang valid.', 'dynamic-qris' )
				);
			} else {
				$settings['base_url'] = untrailingslashit( $base_url );
			}
		}

		if ( array_key_exists( 'webhook_secret', $input ) ) {
			$settings['webhook_secret'] = sanitize_text_field( $input['webhook_secret'] );
		}

		$settings['require_signature'] = empty( $input['require_signature'] ) ? 0 : 1;
		$settings['send_callback_url'] = empty( $input['send_callback_url'] ) ? 0 : 1;
		$settings['enable_cron']       = empty( $input['enable_cron'] ) ? 0 : 1;

		if ( array_key_exists( 'log_retention_days', $input ) ) {
			$settings['log_retention_days'] = min( 365, max( 1, absint( $input['log_retention_days'] ) ) );
		}

		return $settings;
	}

	/**
	 * Clear plugin transients.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_dqris_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_dqris_' ) . '%'
			)
		);
	}

	/**
	 * React to option updates.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $new_value New value.
	 * @return void
	 */
	public static function on_update( $old_value, $new_value ) {
		self::clear_cache();
		DQris_Installer::schedule_events();

		unset( $old_value, $new_value );
	}

	/**
	 * Connection section description.
	 *
	 * @return void
	 */
	public static function section_connection() {
		echo '<p>' . esc_html__( 'Masukkan API key merchant dari kqris.web.id. API key hanya disimpan di server WordPress dan tidak pernah dikirim ke browser pembeli.', 'dynamic-qris' ) . '</p>';
	}

	/**
	 * Webhook section description.
	 *
	 * @return void
	 */
	public static function section_webhook() {
		echo '<p>' . esc_html__( 'Salin Webhook Secret dari CMS kqris.web.id. Secret ini dipakai untuk memverifikasi header x-karuhun-signature.', 'dynamic-qris' ) . '</p>';
	}

	/**
	 * Advanced section description.
	 *
	 * @return void
	 */
	public static function section_advanced() {
		echo '<p>' . esc_html__( 'Cek otomatis memakai WP-Cron untuk menanyakan status transaksi pending ke gateway. WP-Cron hanya berjalan saat ada kunjungan atau cron server.', 'dynamic-qris' ) . '</p>';
	}

	/**
	 * API key field.
	 *
	 * @return void
	 */
	public static function field_api_key() {
		$settings = self::get();
		?>
		<div class="dqris-field-with-action">
			<input type="password" class="regular-text code" id="dqris-api-key" name="<?php echo esc_attr( self::OPTION ); ?>[api_key]" value="<?php echo esc_attr( $settings['api_key'] ); ?>" autocomplete="off" />
			<button type="button" class="button" data-dqris-toggle="#dqris-api-key" aria-label="<?php esc_attr_e( 'Tampilkan API key', 'dynamic-qris' ); ?>"><?php esc_html_e( 'Lihat', 'dynamic-qris' ); ?></button>
		</div>
		<p class="description"><?php esc_html_e( 'Format umum: sqg_live_... Dapatkan dari bot Telegram @karuhunqris_bot atau CMS kqris.web.id.', 'dynamic-qris' ); ?></p>
		<?php
	}

	/**
	 * Base URL field.
	 *
	 * @return void
	 */
	public static function field_base_url() {
		$settings = self::get();
		?>
		<input type="url" class="regular-text code" name="<?php echo esc_attr( self::OPTION ); ?>[base_url]" value="<?php echo esc_attr( $settings['base_url'] ); ?>" />
		<p class="description"><?php esc_html_e( 'Default: https://kqris.web.id. Ganti hanya jika memakai instance gateway lain.', 'dynamic-qris' ); ?></p>
		<?php
	}

	/**
	 * Test connection field.
	 *
	 * @return void
	 */
	public static function field_test_connection() {
		?>
		<button type="button" class="button button-secondary" id="dqris-test-connection"><?php esc_html_e( 'Tes Koneksi Sekarang', 'dynamic-qris' ); ?></button>
		<span id="dqris-test-result" class="dqris-inline-result" role="status" aria-live="polite"></span>
		<p class="description"><?php esc_html_e( 'Tes koneksi memakai API key dan Base URL yang sedang diisi, tanpa perlu menyimpan dulu.', 'dynamic-qris' ); ?></p>
		<?php
	}

	/**
	 * Webhook URL field.
	 *
	 * @return void
	 */
	public static function field_webhook_url() {
		$url = self::webhook_url();
		?>
		<div class="dqris-field-with-action">
			<input type="text" class="large-text code" id="dqris-webhook-url" value="<?php echo esc_attr( $url ); ?>" readonly />
			<button type="button" class="button" data-dqris-copy="#dqris-webhook-url"><?php esc_html_e( 'Salin', 'dynamic-qris' ); ?></button>
		</div>
		<p class="description"><?php esc_html_e( 'Tempel URL ini di CMS kqris.web.id jika ingin memakai webhook default, atau biarkan plugin mengirim callback_url per transaksi.', 'dynamic-qris' ); ?></p>
		<?php
	}

	/**
	 * Webhook secret field.
	 *
	 * @return void
	 */
	public static function field_webhook_secret() {
		$settings = self::get();
		?>
		<div class="dqris-field-with-action">
			<input type="password" class="regular-text code" id="dqris-webhook-secret" name="<?php echo esc_attr( self::OPTION ); ?>[webhook_secret]" value="<?php echo esc_attr( $settings['webhook_secret'] ); ?>" autocomplete="off" />
			<button type="button" class="button" data-dqris-toggle="#dqris-webhook-secret" aria-label="<?php esc_attr_e( 'Tampilkan webhook secret', 'dynamic-qris' ); ?>"><?php esc_html_e( 'Lihat', 'dynamic-qris' ); ?></button>
		</div>
		<p class="description"><?php esc_html_e( 'Ambil dari CMS kqris.web.id halaman Webhook. Secret biasanya diawali whsec_.', 'dynamic-qris' ); ?></p>
		<?php
	}

	/**
	 * Require signature field.
	 *
	 * @return void
	 */
	public static function field_require_signature() {
		$settings = self::get();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[require_signature]" value="1" <?php checked( ! empty( $settings['require_signature'] ) ); ?> />
			<?php esc_html_e( 'Tolak webhook tanpa signature yang valid', 'dynamic-qris' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Sangat disarankan tetap aktif. Nonaktifkan hanya untuk pengujian lokal.', 'dynamic-qris' ); ?></p>
		<?php
	}

	/**
	 * Send callback URL field.
	 *
	 * @return void
	 */
	public static function field_send_callback_url() {
		$settings = self::get();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[send_callback_url]" value="1" <?php checked( ! empty( $settings['send_callback_url'] ) ); ?> />
			<?php esc_html_e( 'Kirim callback_url webhook WordPress pada setiap transaksi', 'dynamic-qris' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Jika dimatikan, gateway memakai Webhook URL default dari CMS kqris.web.id.', 'dynamic-qris' ); ?></p>
		<?php if ( ! empty( $settings['send_callback_url'] ) && '' === self::callback_url() ) : ?>
			<p class="dqris-inline-warning"><?php esc_html_e( 'Situs ini berjalan di localhost atau jaringan privat. callback_url tidak akan dikirim karena gateway menolaknya; gunakan tunnel (ngrok/Cloudflare Tunnel) dan filter dqris_callback_url untuk menguji webhook.', 'dynamic-qris' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Enable cron field.
	 *
	 * @return void
	 */
	public static function field_enable_cron() {
		$settings = self::get();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_cron]" value="1" <?php checked( ! empty( $settings['enable_cron'] ) ); ?> />
			<?php esc_html_e( 'Cek transaksi pending otomatis setiap 5 menit', 'dynamic-qris' ); ?>
		</label>
		<?php
	}

	/**
	 * Log retention field.
	 *
	 * @return void
	 */
	public static function field_log_retention_days() {
		$settings = self::get();
		?>
		<input type="number" min="1" max="365" step="1" class="small-text" name="<?php echo esc_attr( self::OPTION ); ?>[log_retention_days]" value="<?php echo esc_attr( $settings['log_retention_days'] ); ?>" />
		<span><?php esc_html_e( 'hari', 'dynamic-qris' ); ?></span>
		<?php
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get();
		include DQRIS_DIR . 'admin/views/settings.php';
	}

	/**
	 * Render the checkout settings page.
	 *
	 * @return void
	 */
	public static function render_checkout_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get();
		include DQRIS_DIR . 'admin/views/checkout.php';
	}

	/**
	 * Save checkout display settings.
	 *
	 * @return void
	 */
	public static function handle_save_checkout() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak punya izin untuk mengubah pengaturan ini.', 'dynamic-qris' ) );
		}

		check_admin_referer( 'dqris_save_checkout' );

		$current = self::get();
		$values  = array(
			'checkout_title'               => sanitize_text_field( wp_unslash( $_POST['checkout_title'] ?? '' ) ),
			'checkout_description'         => sanitize_textarea_field( wp_unslash( $_POST['checkout_description'] ?? '' ) ),
			'checkout_button_text'         => sanitize_text_field( wp_unslash( $_POST['checkout_button_text'] ?? '' ) ),
			'checkout_min_amount'          => max( 1, absint( $_POST['checkout_min_amount'] ?? $current['checkout_min_amount'] ) ),
			'checkout_max_amount'          => max( 1, absint( $_POST['checkout_max_amount'] ?? $current['checkout_max_amount'] ) ),
			'checkout_allow_custom_amount' => empty( $_POST['checkout_allow_custom_amount'] ) ? 0 : 1,
		);

		if ( $values['checkout_max_amount'] < $values['checkout_min_amount'] ) {
			$values['checkout_max_amount'] = $values['checkout_min_amount'];
		}

		self::update( $values );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'dynamic-qris-checkout',
					'dqris_notice' => 'checkout_saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Create a checkout page with the shortcode.
	 *
	 * @return void
	 */
	public static function handle_create_checkout_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak punya izin untuk membuat halaman checkout.', 'dynamic-qris' ) );
		}

		check_admin_referer( 'dqris_create_checkout_page' );

		$page_id = absint( self::get( 'checkout_page_id' ) );

		if ( $page_id && get_post( $page_id ) ) {
			wp_safe_redirect( get_edit_post_link( $page_id, 'url' ) );
			exit;
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Pembayaran QRIS', 'dynamic-qris' ),
				'post_content' => '[dynamic_qris_checkout]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'         => 'dynamic-qris-checkout',
						'dqris_notice' => 'page_error',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		self::update( array( 'checkout_page_id' => (int) $page_id ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'dynamic-qris-checkout',
					'dqris_notice' => 'page_created',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
