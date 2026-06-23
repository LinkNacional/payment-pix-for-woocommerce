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
        return [
            'title' => $this->gateway->title,
            'description' => $this->gateway->get_option('description'),
            'generate_pix_button' => $this->gateway->get_option('generate_pix_button'),
            'pixButton' => __('Complete and Generate PIX', 'payment-gateway-pix-for-woocommerce'),
            'icon' => plugin_dir_url(__FILE__) . 'assets/icons/pix.svg',
            'externalCpfNotice' => __('CPF/CNPJ will be obtained from the form above.', 'payment-gateway-pix-for-woocommerce'),
            'supports' => array_filter($this->gateway->supports, array($this->gateway, 'supports')),
        ];
    }
}