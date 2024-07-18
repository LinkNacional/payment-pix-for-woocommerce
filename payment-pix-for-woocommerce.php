<?php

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

if ( ! extension_loaded('ionCube Loader')) {
	require_once 'payment-pix-for-woocommerce-file.php';
} else {
    // Deactivate plugin.
    if ( ! function_exists('deactivate_plugins') || ! function_exists('is_plugin_active')) {
        require_once ABSPATH . '/wp-admin/includes/plugin.php';
    }

    $lkn_cielo_api_pro_basename = plugin_basename(__FILE__);
    deactivate_plugins($lkn_cielo_api_pro_basename);

    if (isset($_GET['activate'])) {
        unset($_GET['activate']);
    }

    add_action('admin_notices', 'lknPaymentPixForWoocommercePluginRowMetaIoncubeInactiveNotice');
}

function lknPaymentPixForWoocommercePluginRowMetaIoncubeInactiveNotice(): void {
    $message = '<div id="message" class="error"><p><b>Atenção: </b>Este plugin necessita do <a href="https://www.ioncube.com/loaders.php" target="_blank">IonCube Loader</a> entre em contato com sua hospedagem.</p></div>';

    echo $message;
}
