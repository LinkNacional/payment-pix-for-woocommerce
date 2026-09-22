<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixAsaas;

final class LknPaymentPixForWoocommercePixAsaasBlocks extends AbstractPaymentMethodType
{
    private $gateway;

    protected $name = 'lkn_asaas_pix_for_woocommerce';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
        $this->gateway  = new LknPaymentPixForWoocommercePixAsaas();
    }

    public function is_active()
    {
        return $this->gateway->is_available();
    }

    public function get_payment_method_script_handles()
    {
        if (function_exists('has_block') && (has_block('woocommerce/checkout') || is_admin())) {
            wp_enqueue_style('woo-lkn-pix-for-woocommerce-asaas-style-blocks', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixAsaasBlocks.css', array(), '1.0.0', 'all');
        }

        wp_register_script(
            'lkn_asaas_pix_for_woocommerce-blocks-integration',
            plugin_dir_url(__FILE__) . '../Public/js/blockCheckout/LknPaymentPixForWoocommercePixAsaasBlocks.js',
            array(
                'wc-blocks-registry',
                'wc-settings',
                'wp-element',
                'wp-html-entities',
                'wp-i18n',
            ),
            '1.0.0',
            true
        );

        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('lkn_asaas_pix_for_woocommerce-blocks-integration');
        }

        return array('lkn_asaas_pix_for_woocommerce-blocks-integration');
    }

    public function get_payment_method_data()
    {
        return array(
            'title'               => $this->gateway->title,
            'description'         => $this->gateway->get_option('description'),
            'generate_pix_button' => $this->gateway->get_option('generate_pix_button'),
            'pixButton'           => __('Complete and Generate PIX', 'payment-gateway-pix-for-woocommerce'),
            'icon'                => plugin_dir_url(__FILE__) . 'assets/icons/pix.svg',
            'externalCpfNotice'   => __('CPF/CNPJ will be obtained from the form above.', 'payment-gateway-pix-for-woocommerce'),
            'supports'            => array_filter($this->gateway->supports, array($this->gateway, 'supports')),
        );
    }
}
