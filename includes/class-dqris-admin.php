<?php
/**
 * Admin menus and assets.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers admin pages and shared assets.
 */
final class DQris_Admin {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Add the admin menu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'Dynamic QRIS', 'dynamic-qris' ),
			__( 'Dynamic QRIS', 'dynamic-qris' ),
			'manage_options',
			'dynamic-qris',
			array( 'DQris_Account_Page', 'render' ),
			'dashicons-money-alt',
			56
		);

		add_submenu_page(
			'dynamic-qris',
			__( 'Akun', 'dynamic-qris' ),
			__( 'Akun', 'dynamic-qris' ),
			'manage_options',
			'dynamic-qris',
			array( 'DQris_Account_Page', 'render' )
		);

		add_submenu_page(
			'dynamic-qris',
			__( 'Pengaturan', 'dynamic-qris' ),
			__( 'Pengaturan', 'dynamic-qris' ),
			'manage_options',
			'dynamic-qris-settings',
			array( 'DQris_Settings', 'render_page' )
		);

		add_submenu_page(
			'dynamic-qris',
			__( 'Checkout', 'dynamic-qris' ),
			__( 'Checkout', 'dynamic-qris' ),
			'manage_options',
			'dynamic-qris-checkout',
			array( 'DQris_Settings', 'render_checkout_page' )
		);

		add_submenu_page(
			'dynamic-qris',
			__( 'Transaksi', 'dynamic-qris' ),
			__( 'Transaksi', 'dynamic-qris' ),
			'manage_options',
			'dynamic-qris-transactions',
			array( 'DQris_Transactions', 'render_page' )
		);

		add_submenu_page(
			'dynamic-qris',
			__( 'Webhook', 'dynamic-qris' ),
			__( 'Webhook', 'dynamic-qris' ),
			'manage_options',
			'dynamic-qris-webhook',
			array( 'DQris_Webhook_Handler', 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets on plugin pages.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'dynamic-qris' ) ) {
			return;
		}

		wp_enqueue_style(
			'dqris-admin',
			DQRIS_URL . 'assets/css/admin.css',
			array(),
			DQRIS_VERSION
		);

		wp_enqueue_script(
			'dqris-admin',
			DQRIS_URL . 'assets/js/admin.js',
			array(),
			DQRIS_VERSION,
			true
		);

		wp_localize_script(
			'dqris-admin',
			'DQrisAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'dqris_admin' ),
				'messages' => array(
					'checking'  => __( 'Mengecek…', 'dynamic-qris' ),
					'copy'      => __( 'Salin', 'dynamic-qris' ),
					'copied'    => __( 'Tersalin', 'dynamic-qris' ),
					'error'     => __( 'Terjadi kesalahan.', 'dynamic-qris' ),
					'refreshing'=> __( 'Memuat ulang…', 'dynamic-qris' ),
				),
			)
		);
	}
}
