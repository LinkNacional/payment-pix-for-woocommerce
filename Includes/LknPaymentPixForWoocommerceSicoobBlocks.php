<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixSicoob;

final class LknPaymentPixForWoocommerceSicoobBlocks extends AbstractPaymentMethodType
{
    private $gateway;
    protected $name = 'lkn_pix_for_woocommerce_sicoob';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $this->gateway = new LknPaymentPixForWoocommercePixSicoob();
    }

    public function is_active()
    {
        return $this->gateway->is_available();
    }

    public function get_payment_method_script_handles()
    {
        wp_enqueue_style('woo-lkn-pix-for-woocommerce-sicoob-style-blocks', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommerceSicoobBlocks.css', array(), '1.0.0', 'all');
        wp_register_script(
            'lkn_pix_for_woocommerce_sicoob-blocks-integration',
            plugin_dir_url(__FILE__) . '../Public/js/blockCheckout/LknPaymentPixForWoocommerceSicoobBlocks.js',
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
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('lkn_pix_for_woocommerce_sicoob-blocks-integration');
        }

        return [ 'lkn_pix_for_woocommerce_sicoob-blocks-integration' ];
    }

    public function get_payment_method_data()
    {
        // Check for Brazilian checkout field plugins
        $wcbcf_settings = get_option('wcbcf_settings');
        $woo_better_calc_person_type = get_option('woo_better_calc_person_type_select', 'none');
        
        $brazilian_fields_active = is_plugin_active('woocommerce-extra-checkout-fields-for-brazil/woocommerce-extra-checkout-fields-for-brazil.php');
        $woo_better_active = is_plugin_active('woo-better-shipping-calculator-for-brazil/wc-better-shipping-calculator-for-brazil.php') || is_plugin_active('wc-better-shipping-calculator-for-brazil/wc-better-shipping-calculator-for-brazil.php');
        
        // Determine if we should use external CPF/CNPJ fields
        $use_external_cpf_field = false;
        $external_cpf_source = 'none';
        
        // Check Brazilian Fields plugin
        if ($brazilian_fields_active && is_array($wcbcf_settings) && "1" === $wcbcf_settings['person_type']) {
            $use_external_cpf_field = true;
            $external_cpf_source = 'brazilian_fields';
        }
        // Check Woo Better Calculator plugin 
        elseif ($woo_better_active && 'none' !== $woo_better_calc_person_type) {
            $use_external_cpf_field = true;
            $external_cpf_source = 'woo_better';
        }

        return [
            'title' => $this->gateway->title,
            'description' => $this->gateway->get_option('description'),
            'generate_pix_button' => $this->gateway->get_option('generate_pix_button'),
            'pixButton' => __('Complete and Generate PIX', 'payment-gateway-pix-for-woocommerce'),
            'icon' => plugin_dir_url(__FILE__) . 'assets/icons/pix.svg',
            'use_external_cpf_field' => $use_external_cpf_field,
            'external_cpf_source' => $external_cpf_source,
        ];
    }
}