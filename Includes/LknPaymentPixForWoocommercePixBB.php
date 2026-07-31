<?php
/**
 * Classe principal do gateway PIX BB
 *
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Includes
 * @author     Link Nacional <contato@linknacional.com>
 */

namespace Lkn\PaymentPixForWoocommerce\Includes;

defined('ABSPATH') || exit;

use WC_Payment_Gateway;
use WC_Order;
use WC_Logger;
use Exception;

/**
 * Gateway PIX BB para WooCommerce
 *
 * Implementa pagamento PIX através da API do BB
 */
class LknPaymentPixForWoocommercePixBB extends WC_Payment_Gateway
{
    /**
     * Ambiente de integração (sandbox ou production)
     */
    public $environment;

    /**
     * Chave PIX do BB 
     */
    public $pix_key;

    /**
     * Client ID da aplicação BB
     */
    public $client_id;

    /**
     * Client Secret da aplicação BB
     */
    public $client_secret;

    /**
     * App Key da aplicação BB (gw-dev-app-key)
     */
    public $app_key;

    /**
     * Tempo de expiração em minutos
     */
    public $expiry_minutes;

    /**
     * Gerar novo PIX após expiração
     */
    public $generate_pix_after_expiration;

    /**
     * Mostrar botão PIX
     */
    public $generate_pix_button;

    /**
     * Habilitar debug
     */
    public $debug;

    /**
     * Logger instance
     */
    public $logger;

    /**
     * Conteúdo do certificado .pem do BB
     */
    public $certificate_cert_content;

    /**
     * Conteúdo da chave privada do certificado
     */
    public $certificate_key_content;

    /**
     * Tempo de expiração do PIX em minutos 
     */
    public $pix_expiration_minutes;

    /**
     * Ocultar PIX após pagamento
     */
    public $hidde_paid_pix_statuses;

    /**
     * Status do pedido após pagamento confirmado
     */
    public $payment_complete_status;

    /**
     * Posição de exibição do PIX
     */
    public $pix_display_position;

    /**
     * URL do webhook para receber notificações
     */
    public $webhook_url;

    /**
     * Construtor da classe
     */
    public function __construct()
    {
        $this->id = 'lkn_pix_bb';
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->has_fields = true;
        $this->method_title = __('Pay with Pix Banco do Brasil', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = __('Payment via PIX through Banco do Brasil API', 'payment-gateway-pix-for-woocommerce');

        // Enable refunds
        $this->supports = array(
            'products',
            'refunds'
        );

        // Load configurations
        $this->init_form_fields();
        $this->init_settings();

        // Define properties
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled = $this->get_option('enabled');
        $this->environment = $this->get_option('environment', 'sandbox');
        $this->pix_key = $this->get_option('pix_key');
        $this->client_id = $this->get_option('client_id');
        $this->client_secret = $this->get_option('client_secret');
        $this->app_key = $this->get_option('app_key');
        $this->certificate_cert_content = $this->get_option('certificate_cert_content');
        $this->certificate_key_content = $this->get_option('certificate_key_content');
        $this->pix_expiration_minutes = $this->get_option('pix_expiration_minutes', 30);
        $this->generate_pix_after_expiration = $this->get_option('generate_pix_after_expiration', 'no');
        $this->generate_pix_button = $this->get_option('generate_pix_button', 'yes');
        $this->hidde_paid_pix_statuses = $this->get_option('hidde_paid_pix_statuses', array());
        $this->payment_complete_status = $this->get_option('payment_complete_status', 'processing');
        $this->pix_display_position = $this->get_option('pix_display_position', 'before');
        $this->debug = 'yes' === $this->get_option('debug', 'no');

        // Inicializar logger antes de qualquer uso
        if ($this->debug) {
            $this->logger = wc_get_logger();
        }

        // Debug: verificar certificados carregados
        if ($this->debug && isset($this->logger)) {
            if (!empty($this->certificate_cert_content)) {
                $this->logger->info('[Banco do Brasil PIX] Certificate loaded in constructor: ' . substr($this->certificate_cert_content, 0, 50) . '...', array('source' => $this->id));
            } else {
                $this->logger->warning('[Banco do Brasil PIX] No certificate content loaded in constructor', array('source' => $this->id));
            }

            if (!empty($this->certificate_key_content)) {
                $this->logger->info('[Banco do Brasil PIX] Private key loaded in constructor: ' . substr($this->certificate_key_content, 0, 50) . '...', array('source' => $this->id));
            } else {
                $this->logger->warning('[Banco do Brasil PIX] No private key content loaded in constructor', array('source' => $this->id));
            }
        }

        // Definir URL do webhook dinamicamente
        $this->webhook_url = get_rest_url(null, 'pixforwoo/bb_pix_webhook');

        // Hooks
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('wp_enqueue_scripts', array($this, 'checkoutScripts'));
        add_action('wp_ajax_lkn_pix_for_woocommerce_bb_save_settings', array($this, 'lkn_pix_for_woocommerce_bb_save_settings'));
        add_action('wp_ajax_pixforwoo_test_bb_pix_charge', array($this, 'pixforwoo_test_bb_pix_charge'));
        add_action('wp_ajax_pixforwoo_register_bb_webhook', array($this, 'pixforwoo_register_bb_webhook'));
        add_action('wp_ajax_pixforwoo_get_bb_webhook_status', array($this, 'pixforwoo_get_bb_webhook_status'));

        // Hook para substituir ID do gateway pelo título nas notas
        add_filter('woocommerce_new_order_note_data', array($this, 'add_gateway_name_to_notes'), 10, 2);
    }

    /**
     * Configurações dos campos do gateway no admin
     */
    public function init_form_fields()
    {
        $old_settings = get_option('woocommerce_' . $this->id . '_settings', array());
        $old_hidde = isset($old_settings['hidde_paid_pix']) ? $old_settings['hidde_paid_pix'] : 'yes';

        $this->form_fields = array(
            'title_general' => array(
                'title' => esc_attr__('General settings', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'enabled' => array(
                'title'   => esc_attr__('Enable/Disable', 'payment-gateway-pix-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enables payment with Pix', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to allow customers to pay using Pix.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => esc_attr__('Enable Pix Payment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Activate or deactivate Pix for your store.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable or disable Pix payment for your store.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title' => array(
                'title'       => esc_attr__('Title', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'text',
                'description' => __('This field controls the title which the user sees during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => __('Pay with Pix Banco do Brasil', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => esc_attr__('Description', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'description' => esc_attr__('Enter the description that will be shown to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => esc_attr__('Pay for your purchase with Pix using Banco do Brasil.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Description', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Description shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'environment' => array(
                'title' => esc_attr__('Environment', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'select',
                'description' => esc_attr__('Select the environment for Pix integration.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'production',
                'options' => array(
                    'sandbox'    => esc_attr__('Sandbox', 'payment-gateway-pix-for-woocommerce'),
                    'production' => esc_attr__('Production', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title' => esc_attr__('Environment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Choose between test or production environment.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Select the environment for Pix API requests.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'pix_key' => array(
                'title' => esc_attr__('Credentials', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'text',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your credentials.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Pix Key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Your registered Pix key at Banco do Brasil.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Pix key registered at Banco do Brasil.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'app_key' => array(
                'title' => esc_attr__('Banco do Brasil App Key', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your Banco do Brasil App Key (gw-dev-app-key).', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('App Key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by Banco do Brasil developer portal. Sent as gw-dev-app-key query parameter.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Banco do Brasil App Key for API requests.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'client_id' => array(
                'title' => esc_attr__('Banco do Brasil Client ID', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your Banco do Brasil Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client ID', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by Banco do Brasil for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Banco do Brasil Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'client_secret' => array(
                'title' => esc_attr__('Banco do Brasil Client Secret', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your Banco do Brasil Client Secret.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client Secret', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by Banco do Brasil for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Banco do Brasil Client Secret.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'certificate_cert' => array(
                'title' => esc_attr__('Certificates', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your certificate (.pem, .crt, .cert) and private key (.key) files.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'accept'  => '.pem,.crt,.cert',
                'block_title' => esc_attr__('Certificate (.pem/.crt)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Required for mTLS authentication with BB in production.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Upload the certificate file in PEM format. Both .pem and .crt extensions are accepted — they are the same format.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'certificate_key' => array(
                'title' => esc_attr__('Certificate .key File', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your private key file (.key).', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'accept'  => '.key,.pem',
                'block_title' => esc_attr__('Private Key (.key)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Required for mTLS authentication with BB in production.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Upload the private key file in PEM format. Must match the certificate above.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'certificate_cert'
            ),
            'additional_resources' => array(
                'title' => esc_attr__('Additional Resources', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'pix_expiration_minutes' => array(
                'title'             => esc_attr__('Expiration option', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'number',
                'description'       => esc_attr__('Set the expiration time for Pix payment.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 30,
                'desc_tip'          => true,
                'custom_attributes' => array(
                    'min' => 1,
                    'max' => 1440
                ),
                'block_title'       => esc_attr__('Pix Expiration Time (minutes)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Set how long Pix payment is valid.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Expiration time for Pix payment in minutes. For example, 1440 minutes is equivalent to 1 day (24 hours). Adjust this value according to your business needs.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'generate_pix_after_expiration' => array(
                'title' => esc_attr__('Generate Pix After Expiration', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable to generate a new Pix payment when the order status changes from cancelled or failed back to pending.', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to automatically generate a new Pix payment if the order returns to pending after being cancelled or failed.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'no',
                'block_title' => esc_attr__('Generate Pix After Expiration', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Automatically generate Pix for returned orders.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Generate a new Pix payment if the order returns to pending.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_expiration_minutes',
            ),
            'payment_complete_status' => array(
                'title'       => esc_attr__('Completed Payment Status', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Choose the status that will be automatically assigned after payment confirmation via webhook.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Completed Payment Status', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Automatically sets the order status after payment.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Using WooCommerce native order status translations
                    'processing' => _x('Processing', 'Order status', 'woocommerce'),
                    // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Using WooCommerce native order status translations
                    'on-hold'    => _x('On hold', 'Order status', 'woocommerce'),
                    // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Using WooCommerce native order status translations
                    'completed'  => _x('Completed', 'Order status', 'woocommerce'),
                ),
                'default'     => 'processing',
                'input_description' => esc_attr__('Defines the status that WooCommerce should assign to the order after a successful PIX payment confirmed by Banco do Brasil webhook.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'generate_pix_button' => array(
                'title' => esc_attr__('Enable Pix Button on Checkout', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Show Pix payment button during checkout', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to display the Pix payment button on the checkout page for customers.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'yes',
                'block_title' => esc_attr__('Pix Button on Checkout', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Show Pix payment button for customers.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Show Pix payment button on the checkout page.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'hidde_paid_pix_statuses' => array(
                'title' => esc_attr__('Hide Pix by order status', 'payment-gateway-pix-for-woocommerce'),
                'label' => esc_attr__('Select which order statuses hide the Pix QRCode', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'multiselect',
                'class' => 'wc-enhanced-select',
                'options' => wc_get_order_statuses(),
                'desc_tip'    => true,
                'description' => esc_attr__('Select the order statuses where the Pix QR Code should be hidden on the My Account page.', 'payment-gateway-pix-for-woocommerce'),
                'default' => ('yes' === $old_hidde)
                    ? array('wc-processing', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft')
                    : array(),
                'block_title' => esc_attr__('Hide Pix QRCode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Hide Pix QRCode for selected order statuses.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Hide Pix QRCode for customers with selected order statuses.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'pix_display_position' => array(
                'title' => esc_attr__('PIX Display Position', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'select',
                'description' => esc_attr__('Choose where to display the PIX QR Code on order details page.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'before',
                'options' => array(
                    'before' => esc_attr__('Before Order Table', 'payment-gateway-pix-for-woocommerce'),
                    'after' => esc_attr__('After Order Table', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title' => esc_attr__('PIX Position', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Control where PIX appears on order page.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Select position for PIX display on customer order details.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'developer' => array(
                'title' => esc_attr__('Developer', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'debug' => array(
                'title' => esc_attr__('Debug', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable debug logs.', 'payment-gateway-pix-for-woocommerce') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">' . __('See logs', 'payment-gateway-pix-for-woocommerce') . '</a>'),
                'description' => esc_attr__('Enable this option to log Pix payment events for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'default' =>  'no',
                'block_title' => esc_attr__('Debug Mode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'test_integration' => array(
                'title' => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'button',
                'label' => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Click to test the integration after saving your settings.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Test your Pix integration after saving.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Test your Pix integration after saving.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_settings' => array(
                'title' => esc_attr__('Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
                'description' => esc_attr__('Set up your webhook to automatically update WooCommerce order statuses when Pix payments are confirmed by Banco do Brasil.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_url' => array(
                'title' => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'text',
                'description' => esc_attr__('Banco do Brasil will send instant payment notifications to this endpoint. You do not need to edit this manually.', 'payment-gateway-pix-for-woocommerce'),
                'default' => get_rest_url(null, 'pixforwoo/bb_pix_webhook'),
                'custom_attributes' => array(
                    'readonly' => 'readonly'
                ),
                'block_title' => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('URL for Banco do Brasil notifications is used for payment confirmation', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('This URL receives automatic payment confirmations from Banco do Brasil.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'register_webhook' => array(
                'title' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'button',
                'label' => $this->get_webhook_button_label(),
                'description' => esc_attr__('Click to register this webhook URL in Banco do Brasil. This should be done once after configuration.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Register your notification endpoint.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Register your webhook endpoint with Banco do Brasil.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'webhook_url'
            ),
        );
    }

    /**
     * Renderiza página de opções personalizadas do admin
     */
    public function admin_options()
    {
        // Dados necessários para o template sem dependências externas
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        // SECURITY: Generate nonces securely for admin scripts  
        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixBBAdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_bb_settings_nonce'),
                'test_integration' => wp_create_nonce('pixforwoo_test_bb_pix_charge'),
                'register_webhook' => wp_create_nonce('pixforwoo_register_bb_webhook'),
                'ajax_url' => admin_url('admin-ajax.php'),
                'webhook_status' => $this->get_webhook_registration_status()
            )
        );

        // Toggle certificate fields based on environment (sandbox doesn't support mTLS)
        wp_add_inline_script('payment-pix-for-woo-admin-gateway-save-fields', '
            jQuery(document).ready(function($) {
                function toggleBBCertFields() {
                    var env = $("#environment").val();
                    var $certBlock = $("[data-field=\'certificate_cert\']");
                    if ($certBlock.length) {
                        if (env === "sandbox") {
                            $certBlock.hide();
                        } else {
                            $certBlock.show();
                        }
                    }
                }
                $("#environment").on("change", toggleBBCertFields);
                toggleBBCertFields();
            });
        ');

        wc_get_template(
            'pixForWoocommercePaymentAdminFields.php',
            array(
                'form_fields'  => $this->form_fields,
                'method_title' => $this->get_method_title(),
                'gateway'      => $this,
                'install_nonce' => wp_create_nonce('install-plugin_invoice-payment-for-woocommerce'),
                'plugin_slug' => 'invoice-payment-for-woocommerce',
                'invoice_plugin_installed' => $invoice_plugin_installed
            ),
            '',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    /**
     * Processa upload de arquivos
     */
    public function process_admin_options()
    {
        if (wp_doing_ajax()) {
            return;
        }

        $saved = parent::process_admin_options();

        // Skip certificate processing in sandbox — BB sandbox doesn't support mTLS
        $environment = $this->get_option('environment', 'production');
        if ($environment !== 'sandbox' && !empty($_FILES)) {
            $this->handle_certificate_upload('certificate_cert');
            $this->handle_certificate_upload('certificate_key');
        }

        return $saved;
    }

    /**
     * Manipula upload de certificados mTLS (.pem e .key)
     */
    private function handle_certificate_upload($field_name)
    {
        $option_key = $this->get_option_key() . '_' . $field_name . '_content';
        
        $file_key = $this->plugin_id . $this->id . '_' . $field_name;
        if (isset($_FILES[$file_key]) && 
            !empty($_FILES[$file_key]['tmp_name'])) {
            
            // SECURITY: Sanitize all $_FILES input following WordPress.org guidelines
            $file_name = isset($_FILES[$file_key]['name']) ? sanitize_file_name(wp_unslash($_FILES[$file_key]['name'])) : '';
            $tmp_name = isset($_FILES[$file_key]['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES[$file_key]['tmp_name'])) : '';
            
            // Validar tipo de arquivo conforme o campo
            $allowed_extensions = array();
            if ($field_name === 'certificate_cert') {
                $allowed_extensions = array('pem', 'crt', 'cert');
                $file_type = __('Certificate', 'payment-gateway-pix-for-woocommerce');
            } elseif ($field_name === 'certificate_key') {
                $allowed_extensions = array('key', 'pem');
                $file_type = __('Private Key', 'payment-gateway-pix-for-woocommerce');
            }
            
            $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);
            
            if (!in_array(strtolower($file_extension), $allowed_extensions)) {
                WC_Admin_Settings::add_error(
                    sprintf(
                        // translators: %1$s is the file type (e.g., "Certificate"), %2$s is the list of allowed extensions
                        __('Invalid file type for %1$s. Allowed: %2$s', 'payment-gateway-pix-for-woocommerce'),
                        $file_type,
                        implode(', ', $allowed_extensions)
                    )
                );
                return;
            }
            
            // Ler e validar o conteúdo
            $content = file_get_contents($tmp_name);
            if ($content === false) {
                WC_Admin_Settings::add_error(
                    // translators: %s is the certificate file type (e.g., "Certificate", "Private Key")
                    sprintf(__('Error reading %s file.', 'payment-gateway-pix-for-woocommerce'), $file_type)
                );
                return;
            }
            
            // Validação básica do conteúdo
            if ($field_name === 'certificate_cert' && strpos($content, '-----BEGIN CERTIFICATE-----') === false) {
                WC_Admin_Settings::add_error(__('Invalid certificate format. Must be PEM format.', 'payment-gateway-pix-for-woocommerce'));
                return;
            }
            
            if ($field_name === 'certificate_key' && strpos($content, '-----BEGIN') === false) {
                WC_Admin_Settings::add_error(__('Invalid private key format. Must be PEM format.', 'payment-gateway-pix-for-woocommerce'));
                return;
            }
            
            // Salvar como base64
            $encoded_content = base64_encode($content);
            $this->settings[$field_name . '_content'] = $encoded_content;
            update_option($option_key, $encoded_content);
            
            // Salvar também o nome do arquivo para referência
            $filename_key = $this->get_option_key() . '_' . $field_name . '_filename';
            update_option($filename_key, $file_name);
            
            WC_Admin_Settings::add_message(
                // translators: %s is the certificate file type (e.g., "Certificate", "Private Key")
                sprintf(__('%s uploaded successfully.', 'payment-gateway-pix-for-woocommerce'), $file_type)
            );
        }
    }

    /**
     * Enfileira scripts do frontend
     */
    public function payment_scripts()
    {
        if (!is_cart() && !is_checkout() && !isset($_GET['pay_for_order'])) {
            return;
        }

        if ('no' === $this->enabled) {
            return;
        }

        wp_enqueue_script(
            'lkn-pix-bb',
            plugin_dir_url(dirname(__FILE__)) . 'Public/js/LknPaymentPixForWoocommercePixBB.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_script(
            'lkn-pix-bb-shortcode',
            plugin_dir_url(dirname(__FILE__)) . 'Public/js/LknPaymentPixForWoocommercePixBBShortcode.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_localize_script('lkn-pix-bb', 'lknPixBB', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'check_payment_nonce' => wp_create_nonce('check_pix_bb_payment'),
            'gateway_id' => $this->id,
        ));
    }

    /**
     * Processa o pagamento
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        if (!$order) {
            wc_add_notice(__('Order not found.', 'payment-gateway-pix-for-woocommerce'), 'error');
            return array('result' => 'fail');
        }

        try {
            // Configurações do gateway
            $environment = $this->environment;
            $base_url = ($environment === 'sandbox')
                ? 'https://api.hm.bb.com.br/pix/v2/'
                : 'https://api.bb.com.br/pix/v2/';

            $pix_key = $this->pix_key;
            $client_id = $this->client_id;
            $client_secret = $this->client_secret;

            if (empty($pix_key) || empty($client_id) || empty($client_secret)) {
                throw new Exception(__('BB credentials not configured properly.', 'payment-gateway-pix-for-woocommerce'));
            }

            // CPF/CNPJ do checkout
            $cpf_cnpj_value = '';
            $cpf_cnpj_type = '';
            
            if (isset($_POST['lkn_pix_for_woocommerce_bb_cpf_cnpj'])) {
                $cpf_cnpj_value = sanitize_text_field(wp_unslash($_POST['lkn_pix_for_woocommerce_bb_cpf_cnpj']));
                $clean_value = preg_replace('/[^\d]/', '', $cpf_cnpj_value);
                $cpf_cnpj_type = (strlen($clean_value) == 11) ? 'cpf' : 'cnpj';
            }

            $extra_data = array(
                'cpf_cnpj_type' => $cpf_cnpj_type,
                'cpf_cnpj_value' => $cpf_cnpj_value,
                'expiration' => $this->pix_expiration_minutes * 60
            );

            // Criar cobrança PIX via BB
            $pix_result = LknPaymentPixForWoocommercePixBBEndpoint::create_pix_charge(
                $client_id,
                $client_secret,
                $base_url,
                $pix_key,
                $order,
                $extra_data,
                $this->app_key
            );

            if (!empty($pix_result['error'])) {
                throw new Exception($pix_result['error']);
            }

            $pixCopiaECola = $pix_result['pixCopiaECola'];
            $pixTxID = $pix_result['txid'];
            $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCopiaECola);

            // Salvar dados no pedido
            $order->update_meta_data('_pix_qrcode_emv', $pixCopiaECola);
            $order->update_meta_data('_pix_qrcode_image_url', $qrCodeUrl);
            $order->update_meta_data('_pix_txid', $pixTxID);
            $order->update_meta_data('_cpf_cnpj_type', $cpf_cnpj_type);
            $order->update_meta_data('_cpf_cnpj_value', $cpf_cnpj_value);
            
            $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
            $order->update_meta_data('_bb_pix_created', time() + $offset);
            $order->update_meta_data('_bb_pix_expiration', time() + $offset + $extra_data['expiration']);

            // Atualizar status do pedido
            $order->update_status('pending', __('Awaiting Pix payment.', 'payment-gateway-pix-for-woocommerce'));
            $order->add_order_note(
                sprintf(
                    /* translators: %1$s: gateway ID, %2$s: success message, %3$s: transaction label, %4$s: transaction ID, %5$s: amount label, %6$s: formatted price */
                    '[%s] %s - %s: %s - %s: %s',
                    $this->id,
                    __('PIX created successfully', 'payment-gateway-pix-for-woocommerce'),
                    __('TXID', 'payment-gateway-pix-for-woocommerce'),
                    $pixTxID,
                    __('Amount', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($order->get_total())
                )
            );
            $order->save();

            // Iniciar cron de verificação (usando nova função robusta)
            LknPaymentPixForWoocommercePixBBEndpoint::schedule_bb_pix_check($order_id);

            // Limpar carrinho
            WC()->cart->empty_cart();

            // Debug log
            if ($this->debug === true) {
                $this->logger->info('[Banco do Brasil PIX] Payment processed successfully for order ' . $order_id, array('source' => $this->id));
            }

            return array(
                'result' => 'success',
                'redirect' => $this->get_return_url($order)
            );

        } catch (Exception $e) {
            // translators: This message will be followed by the specific exception error message
            wc_add_notice(__('Payment error: ', 'payment-gateway-pix-for-woocommerce') . $e->getMessage(), 'error');
            
            if ($this->debug === true) {
                $this->logger->error('[Banco do Brasil PIX] Payment error for order ' . $order_id . ': ' . $e->getMessage(), array('source' => $this->id));
            }

            return array('result' => 'fail');
        }
    }

    /**
     * Campos do checkout
     */
    public function payment_fields()
    {
        $settings = get_option('woocommerce_lkn_pix_bb_settings', []);
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixBB.php',
            array(
                'generate_pix_button' => $generate_pix_button,
                'description' => $this->get_option('description'),
            ),
            'woocommerce/payment/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
        wp_enqueue_script(
            'lkn-pix-for-woocommerce-bb-shortcode',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixBBShortcode.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );
        wp_enqueue_script(
            'lkn-pix-for-woocommerce-bb-external-fields',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceBBExternalFields.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );
        wp_enqueue_style('lknPaymentPixForWoocommercePixBBCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixBB.css', array(), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION, 'all');
        wp_enqueue_style('lknPaymentPixForWoocommercePixBBCssFields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION, 'all');
    }

    /**
     * Save AJAX settings for BB
     */
    public function lkn_pix_for_woocommerce_bb_save_settings()
    {
        // SECURITY: Verify user capabilities before processing
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_bb_settings_nonce');

        // Determine environment early — used to decide whether to process certificates
        // The $_POST['settings'] value is sanitized right after decoding below.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_settings = isset($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : [];
        $environment = isset($raw_settings['environment']) ? sanitize_text_field($raw_settings['environment']) : 'production';
        $is_sandbox = ($environment === 'sandbox');

        // Skip certificate processing in sandbox — BB sandbox/homologação doesn't support mTLS
        if (! $is_sandbox) {
            $this->validate_certificate_uploads();
        }

        // Sanitize all settings
        $settings = [];
        foreach ($raw_settings as $key => $value) {
            if (is_string($value)) {
                $settings[$key] = sanitize_text_field($value);
            } elseif (is_array($value)) {
                $settings[$key] = map_deep($value, 'sanitize_text_field');
            }
        }

        if (!is_array($settings)) {
            wp_send_json_error(['message' => __('Invalid settings data', 'payment-gateway-pix-for-woocommerce')]);
        }

        if (isset($settings['pix_expiration_minutes'])) {
            $settings['pix_expiration_minutes'] = max(1, intval($settings['pix_expiration_minutes']));
        }

        // Validate required BB fields
        if (!empty($settings['enabled']) && $settings['enabled'] === 'yes') {
            if (empty($settings['client_id'])) {
                wp_send_json_error(['message' => __('Client ID is required when Banco do Brasil is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
            if (empty($settings['client_secret'])) {
                wp_send_json_error(['message' => __('Client Secret is required when Banco do Brasil is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
            if (empty($settings['pix_key'])) {
                wp_send_json_error(['message' => __('PIX Key is required when Banco do Brasil is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
            if (empty($settings['app_key'])) {
                wp_send_json_error(['message' => __('App Key (gw-dev-app-key) is required when Banco do Brasil is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
        }

        // Process certificate uploads ONLY in production (sandbox doesn't support mTLS)
        $has_cert = false;
        $has_key = false;

        if (! $is_sandbox) {
            $has_cert = !empty(sanitize_text_field(wp_unslash($_FILES['certificate_cert']['name'] ?? '')));
            $has_key = !empty(sanitize_text_field(wp_unslash($_FILES['certificate_key']['name'] ?? '')));

            // Process .pem/.crt file upload and convert to encoded format
            if ($has_cert) {
                $cert_filename = isset($_FILES['certificate_cert']['name']) ? sanitize_file_name(wp_unslash($_FILES['certificate_cert']['name'])) : '';
                $tmp_file = isset($_FILES['certificate_cert']['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES['certificate_cert']['tmp_name'])) : '';
                
                if (is_uploaded_file($tmp_file)) {
                    $file_content = file_get_contents($tmp_file);
                    if ($file_content !== false) {
                        $settings['certificate_cert_content'] = base64_encode($file_content);
                        $settings['certificate_cert_filename'] = $cert_filename;
                    } else {
                        wp_send_json_error(['message' => __('Failed to read certificate file.', 'payment-gateway-pix-for-woocommerce')]);
                    }
                } else {
                    wp_send_json_error(['message' => __('Failed to upload certificate file.', 'payment-gateway-pix-for-woocommerce')]);
                }
            }

            // Process .key file upload and convert to encoded format
            if ($has_key) {
                $key_filename = isset($_FILES['certificate_key']['name']) ? sanitize_file_name(wp_unslash($_FILES['certificate_key']['name'])) : '';
                $tmp_file = isset($_FILES['certificate_key']['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES['certificate_key']['tmp_name'])) : '';
                
                if (is_uploaded_file($tmp_file)) {
                    $file_content = file_get_contents($tmp_file);
                    if ($file_content !== false) {
                        $settings['certificate_key_content'] = base64_encode($file_content);
                        $settings['certificate_key_filename'] = $key_filename;
                    } else {
                        wp_send_json_error(['message' => __('Failed to read private key file.', 'payment-gateway-pix-for-woocommerce')]);
                    }
                } else {
                    wp_send_json_error(['message' => __('Failed to upload private key file.', 'payment-gateway-pix-for-woocommerce')]);
                }
            }

            // Preserve existing certificates if no new ones uploaded
            $old_settings = get_option('woocommerce_lkn_pix_bb_settings', []);

            if (!$has_cert && isset($old_settings['certificate_cert_content'])) {
                $settings['certificate_cert_content'] = $old_settings['certificate_cert_content'];
                $settings['certificate_cert_filename'] = $old_settings['certificate_cert_filename'] ?? '';
            }
            if (!$has_key && isset($old_settings['certificate_key_content'])) {
                $settings['certificate_key_content'] = $old_settings['certificate_key_content'];
                $settings['certificate_key_filename'] = $old_settings['certificate_key_filename'] ?? '';
            }
        }

        // Save settings to database
        // First, if in sandbox, preserve existing certificate data before overwriting
        if ($is_sandbox) {
            $old_settings = get_option('woocommerce_lkn_pix_bb_settings', []);
            if (isset($old_settings['certificate_cert_content'])) {
                $settings['certificate_cert_content'] = $old_settings['certificate_cert_content'];
                $settings['certificate_cert_filename'] = $old_settings['certificate_cert_filename'] ?? '';
            }
            if (isset($old_settings['certificate_key_content'])) {
                $settings['certificate_key_content'] = $old_settings['certificate_key_content'];
                $settings['certificate_key_filename'] = $old_settings['certificate_key_filename'] ?? '';
            }
        }

        update_option('woocommerce_lkn_pix_bb_settings', $settings);

        wp_send_json_success(['message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')]);
    }

    /**
     * Test BB PIX charge
     */
    public function pixforwoo_test_bb_pix_charge()
    {
        check_ajax_referer('pixforwoo_test_bb_pix_charge', 'pixforwoo_nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions', 'payment-gateway-pix-for-woocommerce'));
        }

        $settings = get_option('woocommerce_lkn_pix_bb_settings', []);
        
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        $environment = isset($settings['environment']) ? $settings['environment'] : 'sandbox';
        $certificate_cert = isset($settings['certificate_cert_content']) ? $settings['certificate_cert_content'] : '';
        $certificate_key = isset($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
        if (empty($client_id) || empty($client_secret)) {
            wp_send_json_error(__('Client ID and Client Secret are required for testing.', 'payment-gateway-pix-for-woocommerce'));
        }
        
        $base_url = ($environment === 'sandbox') 
            ? 'https://api.hm.bb.com.br/pix/v2'
            : 'https://api.bb.com.br/pix/v2';
        
        try {
            // Criar endpoint com settings completos
            $endpoint = new LknPaymentPixForWoocommercePixBBEndpoint();
            
            // Se temos certificados, usar teste com mTLS, senão usar teste simples
            if (!empty($certificate_cert) && !empty($certificate_key)) {
                $result = $endpoint->test_api_connectivity_with_certificates($settings);
            } else {
                $result = LknPaymentPixForWoocommercePixBBEndpoint::test_api_connectivity($client_id, $client_secret, $base_url);
            }
            
            if ($result['success']) {
                wp_send_json_success($result['data']);
            } else {
                wp_send_json_error($result['data']);
            }
        } catch (Exception $e) {
            wp_send_json_error(__('Test failed: ', 'payment-gateway-pix-for-woocommerce') . $e->getMessage());
        }
    }

    /**
     * WEBHOOK: Register webhook with Banco do Brasil API via AJAX
     */
    public function pixforwoo_register_bb_webhook()
    {
        // SECURITY: Verify user capabilities before processing
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        check_ajax_referer('pixforwoo_register_bb_webhook', 'pixforwoo_nonce');

        // Get current settings
        $settings = get_option('woocommerce_lkn_pix_bb_settings', []);

        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';

        if (empty($client_id) || empty($client_secret) || empty($pix_key)) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Missing required parameters: client_id, client_secret or pix_key.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        // Get webhook URL
        $webhook_url = get_rest_url(null, 'pixforwoo/bb_pix_webhook');

        // Register webhook with BB API (using existing method)
        $webhook_result = LknPaymentPixForWoocommercePixBBEndpoint::register_webhook();

        if ($webhook_result['success']) {
            // Save webhook registration status (following C6 pattern)
            update_option('lkn_bb_webhook_status', [
                'registered' => 'yes',
                'webhook_url' => $webhook_url,
                'registered_at' => gmdate('Y-m-d H:i:s')
            ]);

            wp_send_json_success([
                'status' => 'success',
                'message' => $webhook_result['message'],
                'webhook_url' => $webhook_url
            ]);
        } else {
            wp_send_json_error([
                'status' => 'error',
                'message' => isset($webhook_result['error']) ? $webhook_result['error'] : __('Failed to register webhook', 'payment-gateway-pix-for-woocommerce')
            ]);
        }

        wp_die();
    }

    /**
     * WEBHOOK: AJAX endpoint to get current webhook registration status
     */
    public function pixforwoo_get_bb_webhook_status()
    {
        // SECURITY: Verify user capabilities before processing
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_bb_settings_nonce', 'pixforwoo_nonce');

        wp_send_json_success([
            'webhook_status' => $this->get_webhook_registration_status()
        ]);
    }

    /**
     * WEBHOOK: Get webhook registration status from saved settings
     * @return array
     */
    private function get_webhook_registration_status()
    {
        $webhook_status = get_option('lkn_bb_webhook_status', []);
        
        if (!empty($webhook_status['registered']) && $webhook_status['registered'] === 'yes') {
            return [
                'registered' => true,
                'registered_at' => $webhook_status['registered_at'] ?? '',
                'webhook_url' => $webhook_status['webhook_url'] ?? ''
            ];
        }
        
        return [
            'registered' => false,
            'registered_at' => '',
            'webhook_url' => ''
        ];
    }

    /**
     * WEBHOOK: Get button label based on registration status
     * @return string
     */
    private function get_webhook_button_label()
    {
        $status = $this->get_webhook_registration_status();
        
        if ($status['registered']) {
            return esc_attr__('Webhook Already Registered', 'payment-gateway-pix-for-woocommerce');
        }
        
        return esc_attr__('Register Webhook with Banco do Brasil', 'payment-gateway-pix-for-woocommerce');
    }

    /**
     * Show PIX before order table
     */
    public function showPixBefore($order)
    {
        if (!$order || $order->get_payment_method() !== $this->id) {
            return;
        }

        // Only show before if position is set to 'before'
        if ($this->pix_display_position !== 'before') {
            return;
        }

        // Check if Pix should be hidden for selected order statuses
        if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->hidde_paid_pix_statuses)) {
            return;
        }

        $this->displayPixTemplate($order);
    }

    /**
     * Show PIX after order table
     */
    public function showPixAfter($order)
    {
        if (!$order || $order->get_payment_method() !== $this->id) {
            return;
        }

        // Only show after if position is set to 'after'
        if ($this->pix_display_position !== 'after') {
            return;
        }

        // Check if Pix should be hidden for selected order statuses
        if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->hidde_paid_pix_statuses)) {
            return;
        }

        $this->displayPixTemplate($order);
    }

    /**
     * Display PIX template with correct data (following SICOOB pattern)
     */
    private function displayPixTemplate($order)
    {
        // Get PIX data from order metadata (same keys as process_payment saves)
        $pix_code_emv = $order->get_meta('_pix_qrcode_emv');
        $pix_qr_image_url = $order->get_meta('_pix_qrcode_image_url');
        $pix_txid = $order->get_meta('_pix_txid');
        
        // Only display if we have PIX data
        if (empty($pix_code_emv)) {
            return;
        }
        
        // Get timestamps for dates
        $created_timestamp = $order->get_meta('_bb_pix_created');
        $expiration_timestamp = $order->get_meta('_bb_pix_expiration');
        
        $created_date_order = !empty($created_timestamp) ? date_i18n('d/m/Y H:i:s', intval($created_timestamp)) : '';
        $expiration_date = !empty($expiration_timestamp) ? date_i18n('d/m/Y H:i:s', intval($expiration_timestamp)) : '';
        
        // Format due date message
        $due_date_msg = '';
        if (!empty($expiration_date)) {
            $due_date_msg = sprintf(
                // translators: %s is the formatted expiration date and time
                __('Valid until: %s', 'payment-gateway-pix-for-woocommerce'),
                $expiration_date
            );
        }
        
        // Display template with correct variables (following SICOOB pattern)
        wc_get_template(
            'pixForWoocommercePaymentQRCodePixBB.php',
            array(
                'pixCodeBase64'     => '', // BB doesn't generate base64, only URL
                'pixCodeImageUrl'   => $pix_qr_image_url,
                'pixCodeEmv'        => $pix_code_emv,
                'currencyTxt'       => wc_price($order->get_total()),
                'dueDateMsg'        => $due_date_msg,
                'expirationPixDate' => $expiration_date,
                'donationId'        => $order->get_id(),
            ),
            'woocommerce/payment/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    /**
     * Enqueue checkout scripts
     */
    public function checkoutScripts()
    {
        if (is_admin() || (!is_checkout() && !is_order_received_page())) {
            return;
        }

        // Enqueue CSS (following C6 pattern)
        wp_enqueue_style(
            'payment-pix-for-woo-bb-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixBB.css',
            array(),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            'all'
        );

        wp_enqueue_script(
            'lkn-payment-pix-bb',
            plugin_dir_url(__FILE__) . '../Public/js/LknPaymentPixForWoocommercePixBB.js',
            array('jquery'),
            '1.0.0',
            true
        );

        // Enqueue QR Code page script (like SICOOB pattern)
        wp_enqueue_script(
            'lkn-payment-pix-for-woocommerce-bb',
            plugin_dir_url(__FILE__) . '../Public/js/LknPaymentPixForWoocommerceBB.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_localize_script('lkn-payment-pix-bb', 'lkn_pix_bb_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('lkn_pix_bb_nonce'),
        ));

        // Localização específica para BB QR Code page (seguindo padrão SICOOB)
        $expiredPaymentMsg = __('PIX payment expired', 'payment-gateway-pix-for-woocommerce');
        $api_url = rest_url('pixforwoo/verify_bb_pix_status');

        wp_localize_script(
            'lkn-payment-pix-for-woocommerce-bb',
            'phpVarsPixBB',
            array(
                'nextVerify'        => __('Next verification in (Number of attempts:', 'payment-gateway-pix-for-woocommerce'),
                'successPayment'    => __('Payment confirmed!', 'payment-gateway-pix-for-woocommerce'),
                'pixButton'         => __('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce'),
                'copiedSuccess'     => __('Copied!', 'payment-gateway-pix-for-woocommerce'),
                'copyError'         => __('Copy error', 'payment-gateway-pix-for-woocommerce'),
                'expiredPayment'    => $expiredPaymentMsg,
                'expiredPaymentDate' => __('PIX expired at:', 'payment-gateway-pix-for-woocommerce'),
                'rejectedPayment'   => __('Payment rejected', 'payment-gateway-pix-for-woocommerce'),
                'rejectedPaymentDate' => __('Rejected on:', 'payment-gateway-pix-for-woocommerce'),
                'apiUrl'            => $api_url,
            )
        );
    }
    
    /**
     * SECURITY: Validate certificate file uploads
     * Prevents upload of malicious files by checking extensions and MIME types
     */
    private function validate_certificate_uploads() 
    {
        $allowed_extensions = ['pem', 'key', 'crt', 'txt'];
        
        // Validate .pem/.crt file if uploaded
        $cert_filename = sanitize_text_field(wp_unslash($_FILES['certificate_cert']['name'] ?? ''));
        if (!empty($cert_filename)) {
            // Create sanitized file data array
            $cert_file_data = [
                'size' => intval($_FILES['certificate_cert']['size'] ?? 0),
                'name' => sanitize_text_field(wp_unslash($_FILES['certificate_cert']['name'] ?? '')),
                'tmp_name' => sanitize_text_field(wp_unslash($_FILES['certificate_cert']['tmp_name'] ?? ''))
            ];
            $this->validate_single_certificate_file(
                $cert_file_data,
                'cert',
                $allowed_extensions
            );
        }

        // Validate .key file if uploaded  
        $key_filename = sanitize_text_field(wp_unslash($_FILES['certificate_key']['name'] ?? ''));
        if (!empty($key_filename)) {
            // Create sanitized file data array
            $key_file_data = [
                'size' => intval($_FILES['certificate_key']['size'] ?? 0),
                'name' => sanitize_text_field(wp_unslash($_FILES['certificate_key']['name'] ?? '')),
                'tmp_name' => sanitize_text_field(wp_unslash($_FILES['certificate_key']['tmp_name'] ?? ''))
            ];
            $this->validate_single_certificate_file(
                $key_file_data,
                'key',
                $allowed_extensions
            );
        }
    }

    /**
     * SECURITY: Validate a single certificate file
     */
    private function validate_single_certificate_file($file, $expected_type, $allowed_extensions)
    {
        // Check file size limit (2MB max)
        $max_size = 2 * 1024 * 1024; // 2MB in bytes
        if ($file['size'] > $max_size) {
            wp_send_json_error(['message' => __('Certificate file is too large. Maximum size is 2MB.', 'payment-gateway-pix-for-woocommerce')], 400);
        }

        // Validate file extension (file data already sanitized)
        $filename = $file['name'];
        $file_extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (!in_array($file_extension, $allowed_extensions)) {
            wp_send_json_error([
                'message' => __('Invalid file extension. Only .pem, .crt, .key, and .txt files are allowed.', 'payment-gateway-pix-for-woocommerce')
            ], 400);
        }

        // Validate expected type matches extension
        $valid_extension = false;
        if ($expected_type === 'cert' && in_array($file_extension, ['pem', 'crt', 'txt'])) {
            $valid_extension = true;
        } elseif ($expected_type === 'key' && in_array($file_extension, ['key', 'pem', 'txt'])) {
            $valid_extension = true;
        }
        
        if (!$valid_extension) {
            if ($expected_type === 'cert') {
                wp_send_json_error([
                    'message' => __('File type mismatch. Expected .pem, .crt or .txt file for certificate.', 'payment-gateway-pix-for-woocommerce')
                ], 400);
            } else {
                wp_send_json_error([
                    'message' => __('File type mismatch. Expected .key, .pem or .txt file for private key.', 'payment-gateway-pix-for-woocommerce')
                ], 400);
            }
        }

        // Validate filename doesn't contain path traversal attempts
        if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            wp_send_json_error(['message' => __('Invalid filename.', 'payment-gateway-pix-for-woocommerce')], 400);
        }

        // Additional security: Check for PHP code in the file content
        $file_content = file_get_contents($file['tmp_name']);
        if ($file_content && preg_match('/<\?php|<\?=/i', $file_content)) {
            wp_send_json_error([
                'message' => __('Invalid certificate file content detected.', 'payment-gateway-pix-for-woocommerce')
            ], 400);
        }
    }

    /**
     * Schedule status check cron for BB PIX (DEPRECATED - usar LknPaymentPixForWoocommercePixBBEndpoint::schedule_bb_pix_check)
     * Delegates to endpoint following the same pattern as C6 and SICOOB
     */
    private function schedule_status_check($order_id)
    {
        // Redirecionar para nova função estática robusta
        return LknPaymentPixForWoocommercePixBBEndpoint::schedule_bb_pix_check($order_id);
    }

    /**
     * Substitui [lkn_pix_bb] pelo título do gateway nas notas do pedido
     */
    public function add_gateway_name_to_notes($note_data, $args)
    {
        if (isset($args['order_id'])) {
            $order = wc_get_order($args['order_id']);

            if ($order && $order->get_payment_method() === $this->id) {
                $pattern = '/\[' . preg_quote($this->id, '/') . '\]\s*/';
                if (preg_match($pattern, $note_data['comment_content'])) {
                    $note_data['comment_content'] = preg_replace($pattern, '', $note_data['comment_content']);
                    
                    if (strpos($note_data['comment_content'], 'PIX BB' . ' — ') === false) {
                        $note_data['comment_content'] = 'PIX BB' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }
        return $note_data;
    }

    /**
     * Process refund via BB PIX Devolution API
     *
     * @param int    $order_id Order ID.
     * @param float  $amount   Refund amount.
     * @param string $reason   Refund reason.
     * @return bool|\WP_Error True on success, WP_Error on failure.
     */
    public function process_refund($order_id, $amount = null, $reason = '')
    {
        $order = wc_get_order($order_id);

        if (! $order) {
            return new \WP_Error('invalid_order', __('Order not found.', 'payment-gateway-pix-for-woocommerce'));
        }

        if ($amount <= 0) {
            return new \WP_Error('invalid_amount', __('Refund amount must be greater than zero.', 'payment-gateway-pix-for-woocommerce'));
        }

        $result = LknPaymentPixForWoocommercePixBBEndpoint::process_refund($order, $amount, $reason);

        if (! $result['success']) {
            if ($this->debug === true && isset($this->logger)) {
                $this->logger->error('[Banco do Brasil PIX] Refund failed | Order #' . $order_id . ' | Amount: ' . $amount . ' | Error: ' . $result['message'], array('source' => $this->id));
            }

            return new \WP_Error('refund_error', $result['message']);
        }

        // translators: %1$s = gateway ID, %2$s = refund description, %3$s = amount label, %4$s = amount value, %5$s = devolution ID label, %6$s = devolution ID value
        $order->add_order_note(
            sprintf(
                '[%1$s] %2$s - %3$s: R$ %4$s - %5$s: %6$s',
                $this->id,
                __('PIX refund processed via Banco do Brasil', 'payment-gateway-pix-for-woocommerce'),
                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                number_format($amount, 2, ',', '.'),
                __('Devolution ID', 'payment-gateway-pix-for-woocommerce'),
                $result['devolution_id']
            )
        );

        if ($this->debug === true && isset($this->logger)) {
            $this->logger->info('[Banco do Brasil PIX] Refund processed | Order #' . $order_id . ' | Amount: ' . $amount . ' | Devolution ID: ' . $result['devolution_id'], array('source' => $this->id));
        }

        return true;
    }
}