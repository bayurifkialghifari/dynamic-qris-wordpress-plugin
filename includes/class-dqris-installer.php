<?php
/**
 * Installer, database schema, and scheduled events.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation, upgrades, and cron scheduling.
 */
final class DQris_Installer {

	/**
	 * Database version option.
	 */
	const DB_VERSION_OPTION = 'dqris_db_version';

	/**
	 * Activation routine.
	 *
	 * @return void
	 */
	public static function activate() {
		add_filter( 'cron_schedules', array( 'DQris_Plugin', 'cron_schedules' ) );
		self::create_tables();
		self::add_default_options();
		self::schedule_events();
		update_option( self::DB_VERSION_OPTION, DQRIS_VERSION, false );
	}

	/**
	 * Deactivation routine.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'dqris_check_pending_payments' );
		wp_clear_scheduled_hook( 'dqris_expire_transactions' );
		wp_clear_scheduled_hook( 'dqris_cleanup_webhook_logs' );
	}

	/**
	 * Create or upgrade tables when the stored version is outdated.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$current = get_option( self::DB_VERSION_OPTION, '' );

		if ( DQRIS_VERSION !== $current ) {
			self::create_tables();
			self::add_default_options();
			update_option( self::DB_VERSION_OPTION, DQRIS_VERSION, false );
		}

		self::schedule_events();
	}

	/**
	 * Add default settings without overwriting existing values.
	 *
	 * @return void
	 */
	private static function add_default_options() {
		$defaults = DQris_Settings::defaults();
		$existing = get_option( DQris_Settings::OPTION, array() );

		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		add_option( DQris_Settings::OPTION, array_merge( $defaults, $existing ), '', false );
	}

	/**
	 * Create plugin tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$transactions    = $wpdb->prefix . 'dqris_transactions';
		$webhook_logs    = $wpdb->prefix . 'dqris_webhook_logs';

		$sql_transactions = "CREATE TABLE {$transactions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(64) NOT NULL,
			source varchar(20) NOT NULL DEFAULT 'shortcode',
			order_id bigint(20) unsigned NULL,
			description text NULL,
			amount bigint(20) NOT NULL DEFAULT 0,
			unique_code int(11) NOT NULL DEFAULT 0,
			total_amount bigint(20) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			payment_link text NULL,
			provider varchar(32) NULL,
			provider_label varchar(64) NULL,
			provider_selector varchar(120) NULL,
			transaction_id varchar(190) NULL,
			issuer varchar(100) NULL,
			delivery_id varchar(190) NULL,
			created_at datetime NOT NULL,
			expires_at datetime NULL,
			paid_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY status (status),
			KEY source (source),
			KEY order_id (order_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql_webhook_logs = "CREATE TABLE {$webhook_logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			delivery_id varchar(190) NOT NULL,
			event varchar(64) NOT NULL DEFAULT 'payment.success',
			token varchar(64) NULL,
			status varchar(20) NOT NULL DEFAULT 'processing',
			http_status int(11) NOT NULL DEFAULT 0,
			payload longtext NULL,
			message text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY delivery_id (delivery_id),
			KEY token (token),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql_transactions );
		dbDelta( $sql_webhook_logs );
	}

	/**
	 * Schedule cron events based on current settings.
	 *
	 * @return void
	 */
	public static function schedule_events() {
		$settings = DQris_Settings::get();

		if ( ! empty( $settings['enable_cron'] ) ) {
			if ( ! wp_next_scheduled( 'dqris_check_pending_payments' ) ) {
				wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'dqris_five_minutes', 'dqris_check_pending_payments' );
			}
		} else {
			wp_clear_scheduled_hook( 'dqris_check_pending_payments' );
		}

		if ( ! wp_next_scheduled( 'dqris_expire_transactions' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'dqris_expire_transactions' );
		}

		if ( ! wp_next_scheduled( 'dqris_cleanup_webhook_logs' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'dqris_cleanup_webhook_logs' );
		}
	}
}
