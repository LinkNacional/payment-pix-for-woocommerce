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
            '1.0.1',
            true
        );

        if (function_exists('has_block') && (has_block('woocommerce/checkout') || is_admin())) {
            wp_enqueue_style(
                'lkn_pix_for_woocommerce_cielo-blocks-style',
                plugin_dir_url(__FILE__) . '../Public/css/LknPaymentPixForWoocommercePixCieloBlocks.css',
                [],
                '1.0.1'
            );
        }

        return ['lkn_pix_for_woocommerce_cielo-blocks-integration'];
    }

    public function get_payment_method_data()
    {
        return [
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'label' => $this->get_setting('title'),
            'show_button' => $this->get_setting('show_button'),
            'pixButton' => __('Complete and Generate PIX', 'payment-gateway-pix-for-woocommerce'),
            'icon' => plugin_dir_url(__FILE__) . 'assets/icons/pix.svg',
            'externalCpfNotice' => __('CPF/CNPJ will be obtained from the form above.', 'payment-gateway-pix-for-woocommerce'),
            'supports' => array_filter($this->gateway->supports, [$this->gateway, 'supports'])
        ];
    }
}