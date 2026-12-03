<?php
/**
 * Plugin bootstrap.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin coordinator.
 */
final class DQris_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var DQris_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return DQris_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_filter( 'plugin_action_links_' . DQRIS_BASENAME, array( __CLASS__, 'plugin_action_links' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( 'dqris_check_pending_payments', array( 'DQris_Transactions', 'cron_check_pending' ) );
		add_action( 'dqris_expire_transactions', array( 'DQris_Transactions', 'expire_stale' ) );
		add_action( 'dqris_cleanup_webhook_logs', array( 'DQris_Webhook_Log', 'cleanup' ) );

		DQris_Installer::maybe_upgrade();
		DQris_Settings::init();
		DQris_Admin::init();
		DQris_Account_Page::init();
		DQris_Transactions::init();
		DQris_Webhook_Handler::init();
		DQris_Checkout_Shortcode::init();
		DQris_Payment_Redirect::init();

		add_action( 'plugins_loaded', array( 'DQris_WooCommerce', 'init' ), 20 );
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'dynamic-qris', false, dirname( DQRIS_BASENAME ) . '/languages' );
	}

	/**
	 * Add settings link on the plugin list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function plugin_action_links( $links ) {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=dynamic-qris-settings' ) ),
			esc_html__( 'Pengaturan', 'dynamic-qris' )
		);

		array_unshift( $links, $settings );

		return $links;
	}

	/**
	 * Add a five-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! isset( $schedules['dqris_five_minutes'] ) ) {
			$schedules['dqris_five_minutes'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( 'Setiap 5 menit (Karuhun QRIS)', 'dynamic-qris' ),
			);
		}

		return $schedules;
	}
}
