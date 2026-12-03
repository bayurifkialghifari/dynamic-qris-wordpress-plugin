<?php
/**
 * Uninstall routine.
 *
 * Removes plugin options, cached data, custom tables, and scheduled events.
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data for the current site.
 *
 * @return void
 */
function dqris_uninstall_site() {
	global $wpdb;

	$options = array(
		'dqris_settings',
		'dqris_db_version',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_dqris_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_dqris_' ) . '%'
		)
	);

	$tables = array(
		$wpdb->prefix . 'dqris_transactions',
		$wpdb->prefix . 'dqris_webhook_logs',
	);

	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	wp_clear_scheduled_hook( 'dqris_check_pending_payments' );
	wp_clear_scheduled_hook( 'dqris_expire_transactions' );
	wp_clear_scheduled_hook( 'dqris_cleanup_webhook_logs' );
}

if ( is_multisite() ) {
	$sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $sites as $site_id ) {
		switch_to_blog( (int) $site_id );
		dqris_uninstall_site();
		restore_current_blog();
	}
} else {
	dqris_uninstall_site();
}
