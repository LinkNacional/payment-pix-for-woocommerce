<?php

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerce;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerceActivator;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerceDeactivator;

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://linknacional.com.br
 * @since             1.0.0
 * @package           LknPaymentPixForWoocommerce
 *
 * @wordpress-plugin
 * Plugin Name:       Payment Gateway Pix for Woocommerce
 * Plugin URI:        https://linknacional.com.br/wordpress
 * Description:       This is a description of the plugin.
 * Version:           1.0.0
 * Author:            Link Nacional
 * Author URI:        https://linknacional.com.br/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       payment-pix-for-woocommerce
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION', '1.0.0' );

if ( ! defined('PAYMENT_PIX_FOR_WOOCOMMERCE_FILE')) {
    define('PAYMENT_PIX_FOR_WOOCOMMERCE_FILE', __DIR__ . '/lkn-integration-rede-for-woocommerce.php');
}

if ( ! defined('PAYMENT_PIX_FOR_WOOCOMMERCE_DIR')) {
    define('PAYMENT_PIX_FOR_WOOCOMMERCE_DIR', plugin_dir_path(PAYMENT_PIX_FOR_WOOCOMMERCE_FILE));
}

if ( ! defined('PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL')) {
    define('PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL', plugin_dir_url(PAYMENT_PIX_FOR_WOOCOMMERCE_FILE));
}

if ( ! defined('PAYMENT_PIX_FOR_WOOCOMMERCE_BASENAME')) {
    define('PAYMENT_PIX_FOR_WOOCOMMERCE_BASENAME', plugin_basename(PAYMENT_PIX_FOR_WOOCOMMERCE_FILE));
}

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-payment-pix-for-woocommerce-activator.php
 */
function activate_payment_pix_for_woocommerce() {
	LknPaymentPixForWoocommerceActivator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-payment-pix-for-woocommerce-deactivator.php
 */
function deactivate_payment_pix_for_woocommerce() {
	LknPaymentPixForWoocommerceDeactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_payment_pix_for_woocommerce' );
register_deactivation_hook( __FILE__, 'deactivate_payment_pix_for_woocommerce' );

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_payment_pix_for_woocommerce() {

	$plugin = new LknPaymentPixForWoocommerce();
	$plugin->run();

}
run_payment_pix_for_woocommerce();