<?php
/**
 * Suporte a Blocks/Gutenberg para PIX Bradesco
 *
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Includes
 * @author     Link Nacional <contato@linknacional.com>
 */

namespace Lkn\PaymentPixForWoocommerce\Includes;

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Integração com WooCommerce Blocks para PIX Bradesco
 */
final class LknPaymentPixForWoocommercePixBradescoBlocks extends AbstractPaymentMethodType
{
    /**
     * Nome do gateway
     */
    protected $name = 'lkn_pix_bradesco';

    /**
     * Gateway instance
     */
    private $gateway;

    /**
     * Inicializar
     */
    public function initialize()
    {
        $this->settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
        $gateways = WC()->payment_gateways->payment_gateways();
        $this->gateway = $gateways[$this->name];
    }

    /**
     * Verifica se gateway está ativo
     */
    public function is_active()
    {
        return $this->gateway->is_available();
    }

    /**
     * Registra scripts para o block
     */
    public function get_payment_method_script_handles()
    {
        // Only enqueue CSS if we're actually in the block context
        if (function_exists('has_block') && (has_block('woocommerce/checkout') || is_admin())) {
            wp_enqueue_style('woo-lkn-payment-pix-for-woocommerce-bradesco-style-blocks', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixBradescoBlocks.css', array(), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION, 'all');
        }
        
        $script_path = 'Public/js/blockCheckout/LknPaymentPixForWoocommercePixBradescoBlocks.js';
        $script_asset_path = plugin_dir_path(dirname(__FILE__)) . 'Public/js/blockCheckout/LknPaymentPixForWoocommercePixBradescoBlocks.asset.php';
        $script_asset = file_exists($script_asset_path)
            ? require($script_asset_path)
            : array(
                'dependencies' => array(),
                'version' => PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION
            );

        wp_register_script(
            'lkn-pix-bradesco-blocks',
            plugin_dir_url(dirname(__FILE__)) . $script_path,
            $script_asset['dependencies'],
            $script_asset['version'],
            true
        );

        // Localizar dados para o script
        wp_localize_script(
            'lkn-pix-bradesco-blocks',
            'lknPixBradescoBlocks',
            array(
                'title' => $this->gateway->title,
                'description' => $this->gateway->description,
                'supports' => array_filter($this->gateway->supports, array($this->gateway, 'supports')),
                'icon' => $this->gateway->icon,
            )
        );

        return array('lkn-pix-bradesco-blocks');
    }

    /**
     * Retorna dados para o script
     */
    public function get_payment_method_data()
    {
        // Get Brazilian Fields plugin settings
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
            'supports' => array_filter($this->gateway->supports, array($this->gateway, 'supports')),
        ];
    }
}