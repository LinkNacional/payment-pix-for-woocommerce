<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class LknPaymentPixForWoocommercePixCieloBlocks extends AbstractPaymentMethodType
{
    private $gateway;
    protected $name = 'lkn_cielo_pix_for_woocommerce';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_lkn_cielo_pix_for_woocommerce_settings', []);
        $this->gateway = new LknPaymentPixForWoocommercePixCielo();
    }

    public function is_active()
    {
        return $this->gateway->is_available();
    }

    public function get_payment_method_script_handles()
    {
        /*wp_enqueue_style('woo-lkn-pix-for-woocommerce-c6-style-blocks', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixC6Blocks.css', array(), '1.0.0', 'all');*/
        wp_register_script(
            'lkn_pix_for_woocommerce_cielo-blocks-integration',
            plugin_dir_url(__FILE__) . '../Public/js/blockCheckout/LknPaymentPixForWoocommercePixCieloBlocks.js',
            [
                'wc-blocks-registry',
                'wc-settings',
                'wp-element',
                'wp-html-entities',
                'wp-i18n',
            ],
            '1.0.0',
            true
        );
        /*$script_path = '/build/checkout.js';
        $script_asset_path = plugin_dir_path(__FILE__) . '../build/checkout.asset.php';
        $script_asset = file_exists($script_asset_path)
            ? require($script_asset_path)
            : array(
                'dependencies' => array(),//LknPaymentPixForWoocommercePixCieloBlocks.js
                'version' => '1.2.0'
            );
        $script_url = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'build/checkout.js';

        wp_register_script(
            'wc-lkn-cielo-pix-payments-blocks',
            $script_url,
            $script_asset['dependencies'],
            $script_asset['version'],
            true
        );*/

        // if (function_exists('wp_set_script_translations')) {
        //     wp_set_script_translations('wc-lkn-cielo-pix-payments-blocks', 'gateway-de-pagamento-pix-para-woocommerce');
        // }

        return ['lkn_pix_for_woocommerce_cielo-blocks-integration'];
    }

    public function get_payment_method_data()
    {
        return [
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'label' => $this->get_setting('title'),
            'supports' => array_filter($this->gateway->supports, [$this->gateway, 'supports'])
        ];
    }
}