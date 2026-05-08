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

        wp_enqueue_style(
            'lkn_pix_for_woocommerce_cielo-blocks-style',
            plugin_dir_url(__FILE__) . '../Public/css/LknPaymentPixForWoocommercePixCieloBlocks.css',
            [],
            '1.0.1'
        );

        return ['lkn_pix_for_woocommerce_cielo-blocks-integration'];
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
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'label' => $this->get_setting('title'),
            'generate_pix_button' => $this->get_setting('generate_pix_button'),
            'pixButton' => $this->get_setting('pixButton'),
            'icon' => plugin_dir_url(__FILE__) . '../Public/images/pix-icon.svg',
            'use_external_cpf_field' => $use_external_cpf_field,
            'external_cpf_source' => $external_cpf_source,
            'supports' => array_filter($this->gateway->supports, [$this->gateway, 'supports'])
        ];
    }
}