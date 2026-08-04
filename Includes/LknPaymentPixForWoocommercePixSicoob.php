<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixSicoob extends WC_Payment_Gateway
{
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = 'lkn_pix_for_woocommerce_sicoob';
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title = $this->get_option('title', 'Pix SICOOB');
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Pix SICOOB', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enable automatic payment confirmation through a SICOOB account', 'payment-gateway-pix-for-woocommerce');

        // Enable refunds
        $this->supports = array(
            'products',
            'refunds'
        );

        $this->init_form_fields();
        $this->init_settings();

        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');
        
        // Hook para substituir ID do gateway pelo título nas notas
        add_filter('woocommerce_new_order_note_data', array($this, 'add_gateway_name_to_notes'), 10, 2);
    }

    public function showPixBefore($orderWCID)
    {
        $pix_position = $this->get_option('pix_display_position', 'before');
        
        // Só mostra PIX neste hook se configurado para 'before'
        if ($pix_position === 'before') {
            $this->displayPix($orderWCID);
        }
    }

    public function showPixAfter($orderWCID)
    {
        $pix_position = $this->get_option('pix_display_position', 'before');
        
        // Só mostra PIX neste hook se configurado para 'after'
        if ($pix_position === 'after') {
            $this->displayPix($orderWCID);
        }
    }

    private function displayPix($orderWCID)
    {
        $order = wc_get_order($orderWCID);

        if ($order->get_payment_method() == 'lkn_pix_for_woocommerce_sicoob') {
            if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->get_option('hidde_paid_pix_statuses', array()))) {
                return;
            }

            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);

            $created_timestamp = $order->get_meta('_sicoob_pix_created');
            $created_date_order = !empty($created_timestamp) ? date_i18n('d/m/Y H:i:s', intval($created_timestamp)) : '';

            $expiration_timestamp = $order->get_meta('_sicoob_pix_expiration');
            $expirationPixDate = !empty($expiration_timestamp) ? date_i18n('d/m/Y H:i:s', intval($expiration_timestamp)) : '';

            $generate_after_exp = isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no';
            $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
            $now = time() + $offset;

            // Se está marcado para gerar novo Pix, pedido cancelado e expirado
            if (
                $generate_after_exp === 'yes' &&
                ($order->get_status() === 'cancelled' || $order->get_status() === 'failed') &&
                !empty($expiration_timestamp) &&
                $now > intval($expiration_timestamp)
            ) {
                // Muda status para pendente
                $order->update_status('pending', __('Awaiting payment - PIX regenerated after expiration.', 'payment-gateway-pix-for-woocommerce'));
                $order->add_order_note('[' . $this->id . '] ' . __('Order returned to pending payment and new Pix generated after expiration.', 'payment-gateway-pix-for-woocommerce'));

                // Dados necessários para gerar novo Pix
                $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
                $base_url = ($environment === 'sandbox')
                    ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
                    : 'https://api.sicoob.com.br/pix/api/v2';

                $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';
                $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
                $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';

                // CPF/CNPJ do pedido
                $cpfCnpjType = $order->get_meta('_cpf_cnpj_type');
                $cpfCnpjValue = $order->get_meta('_cpf_cnpj_value');

                $extra_data = [
                    'cpf_cnpj_type' => $cpfCnpjType,
                    'cpf_cnpj_value' => $cpfCnpjValue,
                    'expiration' => isset($settings['pix_expiration_minutes'])
                        ? intval($settings['pix_expiration_minutes']) * 60
                        : 1440 * 60
                ];

                // Gera novo Pix
                $pix_result = LknPaymentPixForWoocommerceSicoobEndpoint::create_pix_charge(
                    $access_token,
                    $base_url,
                    $pix_key,
                    $order,
                    $extra_data
                );

                if (!empty($pix_result['error'])) {
                    // translators: This message will be followed by the specific error message from the PIX API
                    $order->add_order_note('[' . $this->id . '] ' . __('Error generating new Pix: ', 'payment-gateway-pix-for-woocommerce') . $pix_result['error']);
                    $order->save();
                    return;
                }

                $pixCopiaECola = $pix_result['pixCopiaECola'];
                $pixTxID = $pix_result['txid'];
                $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCopiaECola);

                // Atualiza metadados do Pix
                $order->update_meta_data('_pix_qrcode_emv', $pixCopiaECola);
                $order->update_meta_data('_pix_qrcode_image_url', $qrCodeUrl);
                $order->update_meta_data('_pix_txid', $pixTxID);
                $order->update_meta_data('_sicoob_pix_created', time() + $offset);
                $order->update_meta_data('_sicoob_pix_expiration', time() + $offset + $extra_data['expiration']);
                $order->save();

                // Inicia o cron de verificação de status do PIX SICOOB
                LknPaymentPixForWoocommerceSicoobEndpoint::schedule_sicoob_pix_check($orderWCID);

                // Atualiza datas para template
                $created_date_order = date_i18n('d/m/Y H:i:s', time() + $offset);
                $expirationPixDate = date_i18n('d/m/Y H:i:s', time() + $offset + $extra_data['expiration']);
            }

            wc_get_template(
                'pixForWoocommercePaymentQRCodePixSicoob.php',
                array(
                    'pixCodeBase64'    => $order->get_meta('_pix_qrcode_base64'),
                    'pixCodeImageUrl'  => $order->get_meta('_pix_qrcode_image_url'),
                    'pixCodeEmv'       => $order->get_meta('_pix_qrcode_emv'),
                    'currencyTxt'      => wc_price($order->get_total()),
                    'dueDateMsg'       => $created_date_order,
                    'expirationPixDate' => $expirationPixDate,
                    'donationId'       => $order->get_id()
                ),
                'woocommerce/payment/',
                plugin_dir_path(__FILE__) . 'templates/'
            );
        }
    }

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
                'default'     => __('Pay with Pix SICOOB', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => esc_attr__('Description', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'description' => esc_attr__('Enter the description that will be shown to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => esc_attr__('Pay for your purchase with Pix using SICOOB Bank.', 'payment-gateway-pix-for-woocommerce'),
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
                'description' => esc_attr__('Enter your PIX key registered at SICOOB. For sandbox testing, you can use any valid format like CPF (12345678901), email, phone, or random key.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Pix Key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Your registered Pix key at SICOOB.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Production: Use your real PIX key registered at SICOOB. Sandbox: Use any valid format (ex: 12345678901).', 'payment-gateway-pix-for-woocommerce'),
            ),
            'client_id' => array(
                'title' => esc_attr__('SICOOB Client ID', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your SICOOB Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client ID', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by SICOOB for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your SICOOB Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'access_token' => array(
                'title' => esc_attr__('SICOOB Access Token', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your SICOOB Access Token (Bearer token).', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Access Token', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Bearer token provided by SICOOB for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your SICOOB Bearer Access Token.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'additional_resources' => array(
                'title' => esc_attr__('Additional Resources', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'pix_expiration_minutes' => array(
                'title'             => esc_attr__('Expiration option', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'number',
                'description'       => esc_attr__('Set the expiration time for Pix payment.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 1440, // 24 horas em minutos
                'desc_tip'          => true,
                'custom_attributes' => array(
                    'min' => 1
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
                'default' =>  'yes',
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
                'description' => esc_attr__('Set up your webhook to automatically update WooCommerce order statuses when Pix payments are confirmed by SICOOB.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_url' => array(
                'title' => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'text',
                'description' => esc_attr__('SICOOB will send instant payment notifications to this endpoint. You do not need to edit this manually.', 'payment-gateway-pix-for-woocommerce'),
                'default' => LknPaymentPixForWoocommerceSicoobEndpoint::get_webhook_url(),
                'custom_attributes' => array(
                    'readonly' => 'readonly'
                ),
                'block_title' => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('URL for SICOOB notifications is used for payment confirmation', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('This URL receives automatic payment confirmations from SICOOB.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'register_webhook' => array(
                'title' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'button',
                'label' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Register the webhook URL with SICOOB to receive automatic payment confirmations.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Configure automatic payment notifications.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Configure automatic payment notifications.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'webhook_url'
            ),
        );
    }

    /**
     * Substitui o ID do gateway pelo título nas notas dos pedidos
     * @param array $note_data Dados da nota
     * @param array $args Argumentos adicionais
     * @return array Dados da nota modificados
     */
    public function add_gateway_name_to_notes($note_data, $args)
    {
        // Verificar se é uma nota de mudança de status e se o pedido usa este gateway
        if (isset($args['order_id'])) {
            $order = wc_get_order($args['order_id']);

            if ($order && $order->get_payment_method() === $this->id) {
                // PRIMEIRO: Verificar se o texto contém [$this->id] - só processa se existir
                $pattern = '/\[' . preg_quote($this->id, '/') . '\]\s*/';
                if (preg_match($pattern, $note_data['comment_content'])) {
                    // Remover o padrão [$this->id] e espaço após ele
                    $note_data['comment_content'] = preg_replace($pattern, '', $note_data['comment_content']);
                    
                    // Verificar se o prefixo já existe para evitar duplicação
                    if (strpos($note_data['comment_content'], 'PIX SICOOB' . ' — ') === false) {
                        // Adicionar prefixo com nome do gateway
                        $note_data['comment_content'] = 'PIX SICOOB' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }
        return $note_data;
    }

    public function get_logger()
    {
        if ($this->log) {
            return $this->log;
        }
        $this->log = wc_get_logger();
        return $this->log;
    }

    public function payment_fields()
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixSicoob.php',
            array(
                'generate_pix_button' => $generate_pix_button,
                'description' => $this->get_option('description'),
            ),
            'woocommerce/payment/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            wc_add_notice(__('Order not found.', 'payment-gateway-pix-for-woocommerce'), 'error');
            return array('result' => 'fail');
        }

        try {
            // Configurações do gateway
            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
            
            $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
            $base_url = ($environment === 'sandbox')
                ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
                : 'https://api.sicoob.com.br/pix/api/v2';

            $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';
            $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
            $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';

            if (empty($pix_key) || empty($client_id) || empty($access_token)) {
                throw new Exception(__('SICOOB credentials not configured properly.', 'payment-gateway-pix-for-woocommerce'));
            }

            // CPF/CNPJ do checkout
            $cpf_cnpj_value = '';
            $cpf_cnpj_type = '';
            
            if (isset($_POST['lkn_pix_for_woocommerce_sicoob_cpf_cnpj'])) {
                $cpf_cnpj_value = sanitize_text_field(wp_unslash($_POST['lkn_pix_for_woocommerce_sicoob_cpf_cnpj']));
                $clean_value = preg_replace('/[^\d]/', '', $cpf_cnpj_value);
                $cpf_cnpj_type = (strlen($clean_value) == 11) ? 'cpf' : 'cnpj';
            }

            $extra_data = [
                'cpf_cnpj_type' => $cpf_cnpj_type,
                'cpf_cnpj_value' => $cpf_cnpj_value,
                'expiration' => isset($settings['pix_expiration_minutes'])
                    ? intval($settings['pix_expiration_minutes']) * 60
                    : 1440 * 60
            ];

            // Criar cobrança PIX via SICOOB
            $pix_result = LknPaymentPixForWoocommerceSicoobEndpoint::create_pix_charge(
                $access_token,
                $base_url,
                $pix_key,
                $order,
                $extra_data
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
            $order->update_meta_data('_sicoob_pix_created', time() + $offset);
            $order->update_meta_data('_sicoob_pix_expiration', time() + $offset + $extra_data['expiration']);

            // Atualizar status do pedido
            $order->update_status('pending', __('Awaiting Pix payment.', 'payment-gateway-pix-for-woocommerce'));
            $order->add_order_note(
                sprintf(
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

            // Iniciar cron de verificação
            LknPaymentPixForWoocommerceSicoobEndpoint::schedule_sicoob_pix_check($order_id);

            // Limpar carrinho
            WC()->cart->empty_cart();

            // Debug log
            if ($this->debug === 'yes') {
                $this->log->info('[SICOOB PIX] Payment processed successfully for order ' . $order_id, array('source' => $this->id));
            }

            return array(
                'result' => 'success',
                'redirect' => $this->get_return_url($order)
            );

        } catch (Exception $e) {
            // translators: This message will be followed by the specific exception error message
            wc_add_notice(__('Payment error: ', 'payment-gateway-pix-for-woocommerce') . $e->getMessage(), 'error');
            
            if ($this->debug === 'yes') {
                $this->log->error('[SICOOB PIX] Payment error for order ' . $order_id . ': ' . $e->getMessage(), array('source' => $this->id));
            }

            return array('result' => 'fail');
        }
    }

    public function checkoutScripts()
    {
        if (is_admin() || (!is_checkout() && !is_order_received_page())) {
            return;
        }

        wp_enqueue_script('lkn-payment-pix-for-woocommerce-sicoob', plugin_dir_url(__FILE__) . '../Public/js/LknPaymentPixForWoocommerceSicoob.js', array('jquery'), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION, true);
        wp_enqueue_script('lkn-payment-pix-for-woocommerce-sicoob-shortcode', plugin_dir_url(__FILE__) . '../Public/js/LknPaymentPixForWoocommerceSicoobShortcode.js', array('jquery'), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION, true);

        wp_enqueue_script(
            'lkn-payment-pix-for-woocommerce-sicoob-external-fields',
            plugin_dir_url(__FILE__) . '../Public/js/LknPaymentPixForWoocommerceSicoobExternalFields.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_style('lkn-payment-pix-for-woocommerce-sicoob', plugin_dir_url(__FILE__) . '../Public/css/LknPaymentPixForWoocommerceSicoob.css', array(), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION);

        // Localização específica para SICOOB (evita conflitos com C6)
        $expiredPaymentMsg = __('PIX payment expired', 'payment-gateway-pix-for-woocommerce');
        $api_url = rest_url('pixforwoo/verify_sicoob_pix_status');

        wp_localize_script(
            'lkn-payment-pix-for-woocommerce-sicoob',
            'phpVarsPixSicoob',
            array(
                'nextVerify'        => __('Next verification in (Number of attempts:', 'payment-gateway-pix-for-woocommerce'),
                'successPayment'    => __('Payment confirmed!', 'payment-gateway-pix-for-woocommerce'),
                'pixButton'         => __('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce'),
                'copy'              => __('COPY', 'payment-gateway-pix-for-woocommerce'),
                'copied'            => __('COPIED!', 'payment-gateway-pix-for-woocommerce'),
                'shareTitle'        => __('Share PIX code', 'payment-gateway-pix-for-woocommerce'),
                'shareError'        => __('Your browser does not support sharing.', 'payment-gateway-pix-for-woocommerce'),
                'expiredPayment'    => $expiredPaymentMsg,
                'expiredPaymentDate' => __('Pix expired at:', 'payment-gateway-pix-for-woocommerce'),
                'rejectedPayment'   => __('PIX payment rejected', 'payment-gateway-pix-for-woocommerce'),
                'rejectedPaymentDate' => __('Pix rejected at:', 'payment-gateway-pix-for-woocommerce'),
                'checking'          => __('Checking...', 'payment-gateway-pix-for-woocommerce'),
                'copiedSuccess'     => __('Copied!', 'payment-gateway-pix-for-woocommerce'),
                'copyError'         => __('Copy error', 'payment-gateway-pix-for-woocommerce'),
                'apiUrl'            => $api_url,
            )
        );
    }

    // AJAX callbacks for admin functions
    public function lkn_pix_for_woocommerce_sicoob_save_settings()
    {
        // SECURITY: Verify user capabilities before processing
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_sicoob_settings_nonce');

        // The $_POST['settings'] value is sanitized right after decoding below.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $settings = isset($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : [];

        foreach ($settings as $key => $value) {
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

        // SICOOB specific: No certificate files, just token-based authentication
        // Validate required SICOOB fields
        if (!empty($settings['enabled']) && $settings['enabled'] === 'yes') {
            if (empty($settings['client_id'])) {
                wp_send_json_error(['message' => __('Client ID is required when SICOOB is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
            if (empty($settings['access_token'])) {
                wp_send_json_error(['message' => __('Access Token is required when SICOOB is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
            if (empty($settings['pix_key'])) {
                wp_send_json_error(['message' => __('PIX Key is required when SICOOB is enabled.', 'payment-gateway-pix-for-woocommerce')]);
            }
        }

        // Save settings to database
        update_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', $settings);

        wp_send_json_success(['message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')]);
    }

    public function pixforwoo_test_sicoob_pix_charge()
    {
        check_ajax_referer('pixforwoo_test_sicoob_pix_charge', 'pixforwoo_nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions', 'payment-gateway-pix-for-woocommerce'));
        }

        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        
        // Teste básico de conectividade
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
            : 'https://api.sicoob.com.br/pix/api/v2';

        $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';

        if (empty($access_token)) {
            wp_send_json_error(__('Access token not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        if (empty($client_id)) {
            wp_send_json_error(__('Client ID not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        if (empty($pix_key)) {
            wp_send_json_error(__('PIX key not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        // ETAPA 1: Test API connectivity
        $test_result = LknPaymentPixForWoocommerceSicoobEndpoint::test_api_connectivity($access_token, $base_url, $client_id);
        
        if (!$test_result['success']) {
            wp_send_json_error($test_result['error']);
        }

        // ETAPA 2: Criar cobrança PIX de teste
        try {
            // Criar pedido simulado com valores fixos
            $test_timestamp = time();
            $test_id = 'TEST-SIC-' . $test_timestamp;
            
            $fake_order = new class($test_id) {
                private $test_id;
                
                public function __construct($id) {
                    $this->test_id = $id;
                }
                
                public function get_total() {
                    return 10.00;
                }
                
                public function get_order_number() {
                    return $this->test_id;
                }
                
                public function get_billing_first_name() {
                    return 'João';
                }
                
                public function get_billing_last_name() {
                    return 'Silva';
                }
            };

            $extra_data = [
                'cpf_cnpj_type' => 'cpf',
                'cpf_cnpj_value' => '12345678901',
                'expiration' => 3600 // 1 hora
            ];

            // Criar cobrança PIX via SICOOB
            $pix_result = LknPaymentPixForWoocommerceSicoobEndpoint::create_pix_charge(
                $access_token,
                $base_url,
                $pix_key,
                $fake_order,
                $extra_data
            );

            if (!empty($pix_result['error'])) {
                // translators: This message will be followed by the specific error message from the PIX creation test
                wp_send_json_error(__('PIX creation test failed: ', 'payment-gateway-pix-for-woocommerce') . $pix_result['error']);
            }

            // Validar resposta
            if (empty($pix_result['pixCopiaECola']) || empty($pix_result['txid'])) {
                wp_send_json_error(__('Invalid PIX response - missing required fields', 'payment-gateway-pix-for-woocommerce'));
            }

            // Gerar URL do QR Code
            $pixCopiaECola = $pix_result['pixCopiaECola'];
            $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCopiaECola);

            // Sucesso - retornar dados essenciais do QR Code
            wp_send_json_success([
                'status' => 'success',
                'message' => __('PIX test successfully created.', 'payment-gateway-pix-for-woocommerce'),
                'qrcode_url' => $qrCodeUrl,
                'pix_code' => $pixCopiaECola
            ]);

        } catch (Exception $e) {
            // translators: This message will be followed by the specific exception error message
            wp_send_json_error(__('Test error: ', 'payment-gateway-pix-for-woocommerce') . $e->getMessage());
        }
    }

    public function pixforwoo_register_sicoob_webhook()
    {
        check_ajax_referer('pixforwoo_register_sicoob_webhook', 'pixforwoo_nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions', 'payment-gateway-pix-for-woocommerce'));
        }

        $webhook_result = LknPaymentPixForWoocommerceSicoobEndpoint::register_webhook();
        
        if ($webhook_result['success']) {
            wp_send_json_success(__('Webhook registered successfully!', 'payment-gateway-pix-for-woocommerce'));
        } else {
            wp_send_json_error($webhook_result['error']);
        }
    }

    public function pixforwoo_get_sicoob_webhook_status()
    {
        check_ajax_referer('lkn_pix_for_woocommerce_sicoob_settings_nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions', 'payment-gateway-pix-for-woocommerce'));
        }

        $status_result = LknPaymentPixForWoocommerceSicoobEndpoint::get_webhook_status();
        
        if ($status_result['success']) {
            wp_send_json_success($status_result['status']);
        } else {
            wp_send_json_error($status_result['error']);
        }
    }

    public function admin_options()
    {
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        // SECURITY: Generate nonces securely for admin scripts  
        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixSicoobAdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_sicoob_settings_nonce'),
                'test_integration' => wp_create_nonce('pixforwoo_test_sicoob_pix_charge'),
                'register_webhook' => wp_create_nonce('pixforwoo_register_sicoob_webhook'),
                'ajax_url' => admin_url('admin-ajax.php'),
                'webhook_status' => $this->get_webhook_registration_status()
            )
        );

        wc_get_template(
            'pixForWoocommercePaymentAdminFields.php', // nome do template
            array(
                'form_fields'  => $this->form_fields,
                'method_title' => $this->get_method_title(),
                'gateway'      => $this, // opcional, para acessar métodos do gateway
                'install_nonce' => wp_create_nonce('install-plugin_invoice-payment-for-woocommerce'),
                'plugin_slug' => 'invoice-payment-for-woocommerce',
                'invoice_plugin_installed' => $invoice_plugin_installed
            ),
            '', // subpasta, se necessário
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    /**
     * WEBHOOK: Get webhook registration status from saved settings
     * @return array
     */
    private function get_webhook_registration_status()
    {
        $webhook_status = get_option('lkn_sicoob_webhook_status', []);
        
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
        
        return esc_attr__('Register Webhook with SICOOB Bank', 'payment-gateway-pix-for-woocommerce');
    }

    /**
     * WEBHOOK: Get button attributes based on registration status
     * @return array
     */
    private function get_webhook_button_attributes()
    {
        $status = $this->get_webhook_registration_status();
        $attributes = [];
        
        if ($status['registered']) {
            $attributes['disabled'] = 'disabled';
            $attributes['class'] = 'button button-secondary';
            $attributes['title'] = esc_attr__('Webhook is already registered. Unregister first to register again.', 'payment-gateway-pix-for-woocommerce');
        } else {
            $attributes['class'] = 'button button-primary';
        }
        
        return $attributes;
    }

    public function validateCpfCnpj($cpfCnpj)
    {
        // Remove caracteres especiais, preserva letras para CNPJ alfanumérico
        $cpfCnpj = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($cpfCnpj));

        // Verifica se é CPF
        if (strlen($cpfCnpj) === 11) {
            // CPF é sempre numérico — se tiver letras, inválido
            if (!ctype_digit($cpfCnpj)) {
                return false;
            }
            // Verifica se todos os dígitos são iguais
            if (preg_match('/(\d)\1{10}/', $cpfCnpj)) {
                return false;
            }

            // Calcula o primeiro dígito verificador
            $sum = 0;
            for ($i = 0; $i < 9; $i++) {
                $sum += intval($cpfCnpj[$i]) * (10 - $i);
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $sum += intval($cpfCnpj[$i]) * (11 - $i);
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Verifica se os dígitos verificadores estão corretos
            if ($cpfCnpj[9] == $digit1 && $cpfCnpj[10] == $digit2) {
                return true;
            } else {
                return false;
            }
        }
        // Verifica se é CNPJ (numérico ou alfanumérico)
        elseif (strlen($cpfCnpj) === 14) {
            // CNPJ numérico: verifica repetição de todos os dígitos iguais
            $is_alphanumeric = !ctype_digit($cpfCnpj);
            if (!$is_alphanumeric && preg_match('/(\d)\1{13}/', $cpfCnpj)) {
                return false;
            }

            // Dígitos verificadores do CNPJ alfanumérico sempre são numéricos
            if (!ctype_digit($cpfCnpj[12]) || !ctype_digit($cpfCnpj[13])) {
                return false;
            }

            // Calcula o primeiro dígito verificador
            $sum = 0;
            $weights = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 12; $i++) {
                $val = ord($cpfCnpj[$i]) - 48;
                $sum += $val * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            $weights = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 13; $i++) {
                $val = ord($cpfCnpj[$i]) - 48;
                $sum += $val * $weights[$i];
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Verifica se os dígitos verificadores estão corretos
            if ($cpfCnpj[12] == $digit1 && $cpfCnpj[13] == $digit2) {
                return true;
            } else {
                return false;
            }
        }

        return false;
    }

    public function validateCpfCnpjType($cpfCnpj)
    {
        // Preserva letras para CNPJ alfanumérico
        $cpfCnpj = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($cpfCnpj));

        if (strlen($cpfCnpj) === 11) {
            $isValid = $this->validateCpfCnpj($cpfCnpj);
            return [
                'valid' => $isValid,
                'type'  => $isValid ? 'cpf' : null,
                'value' => $cpfCnpj
            ];
        } elseif (strlen($cpfCnpj) === 14) {
            $isValid = $this->validateCpfCnpj($cpfCnpj);
            return [
                'valid' => $isValid,
                'type'  => $isValid ? 'cnpj' : null,
                'value' => $cpfCnpj
            ];
        }
        return [
            'valid' => false,
            'type'  => null,
            'value' => $cpfCnpj
        ];
    }

    public function add_error($message)
    {
        global $woocommerce;

        $title = '<strong>' . esc_html($this->title) . ':</strong> ';

        if (function_exists('wc_add_notice')) {
            $message = wp_kses($message, array());
            throw new Exception(wp_kses_post("{$title} {$message}"));
        } else {
            $woocommerce->add_error($title . $message);
        }
    }

    public function process_admin_options()
    {
        if (wp_doing_ajax()) {
            return;
        }
        parent::process_admin_options();
    }

    private function mask_sensitive_data($data)
    {
        // Mascara CPF/CNPJ
        if (isset($data['devedor'])) {
            if (isset($data['devedor']['cpf'])) {
                $cpf = $data['devedor']['cpf'];
                $data['devedor']['cpf'] = substr($cpf, 0, 3) . str_repeat('*', strlen($cpf) - 3);
            }
            if (isset($data['devedor']['cnpj'])) {
                $cnpj = $data['devedor']['cnpj'];
                $data['devedor']['cnpj'] = substr($cnpj, 0, 3) . str_repeat('*', strlen($cnpj) - 3);
            }
        }
        // Mascara chave Pix
        if (isset($data['chave'])) {
            $chave = $data['chave'];
            $data['chave'] = substr($chave, 0, 5) . str_repeat('*', strlen($chave) - 5);
        }
        return $data;
    }

    /**
     * Process refund via Sicoob PIX Devolution API (BACEN standard).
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

        $result = LknPaymentPixForWoocommerceSicoobEndpoint::process_refund($order, $amount, $reason);

        if (! $result['success']) {
            if ($this->debug === 'yes' && isset($this->log)) {
                $this->log->log('error', $this->id, array(
                    'message' => 'Refund failed',
                    'order_id' => $order_id,
                    'amount' => $amount,
                    'error' => $result['message']
                ));
            }

            return new \WP_Error('refund_error', $result['message']);
        }

        $order->add_order_note(
            sprintf(
                '[%1$s] %2$s - %3$s: R$ %4$s - %5$s: %6$s',
                $this->id,
                __('PIX refund processed via Sicoob', 'payment-gateway-pix-for-woocommerce'),
                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                number_format($amount, 2, ',', '.'),
                __('Devolution ID', 'payment-gateway-pix-for-woocommerce'),
                $result['devolution_id']
            )
        );

        return true;
    }
}