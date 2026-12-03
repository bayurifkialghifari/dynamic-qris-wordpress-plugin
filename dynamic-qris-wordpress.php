<?php
/**
 * Plugin Name: Karuhun QRIS for WordPress
 * Plugin URI: https://github.com/bayurifkialghifari/dynamic-qris-wordpress-plugin
 * Description: Terima pembayaran QRIS dinamis di WooCommerce atau WordPress biasa lewat gateway kqris.web.id.
 * Version: 1.0.3
 * Author: Bayu Rifki Alghifari
 * Author URI: https://github.com/bayurifkialghifari
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: dynamic-qris
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 10.5
 *
 * @package DynamicQRIS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DQRIS_VERSION', '1.0.3' );
define( 'DQRIS_FILE', __FILE__ );
define( 'DQRIS_DIR', plugin_dir_path( __FILE__ ) );
define( 'DQRIS_URL', plugin_dir_url( __FILE__ ) );
define( 'DQRIS_BASENAME', plugin_basename( __FILE__ ) );

require_once DQRIS_DIR . 'includes/class-dqris-installer.php';
require_once DQRIS_DIR . 'includes/class-dqris-settings.php';
require_once DQRIS_DIR . 'includes/class-dqris-api-client.php';
require_once DQRIS_DIR . 'includes/class-dqris-transactions.php';
require_once DQRIS_DIR . 'includes/class-dqris-webhook-log.php';
require_once DQRIS_DIR . 'includes/class-dqris-webhook-handler.php';
require_once DQRIS_DIR . 'includes/class-dqris-checkout-shortcode.php';
require_once DQRIS_DIR . 'includes/class-dqris-payment-redirect.php';
require_once DQRIS_DIR . 'includes/class-dqris-account-page.php';
require_once DQRIS_DIR . 'includes/class-dqris-admin.php';
require_once DQRIS_DIR . 'includes/class-dqris-woocommerce.php';
require_once DQRIS_DIR . 'includes/class-dqris-plugin.php';

register_activation_hook( __FILE__, array( 'DQris_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DQris_Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'DQris_Plugin', 'instance' ), 5 );
