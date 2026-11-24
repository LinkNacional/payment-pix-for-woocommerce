<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixC6 extends WC_Payment_Gateway
{
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = 'lkn_pix_for_woocommerce_c6';
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title = $this->get_option('title', 'Pix C6');
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Pix C6', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enable automatic payment confirmation through a C6 account', 'payment-gateway-pix-for-woocommerce');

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

        if ($order->get_payment_method() == 'lkn_pix_for_woocommerce_c6') {
            if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->get_option('hidde_paid_pix_statuses', array()))) {
                return;
            }

            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);

            $created_timestamp = $order->get_meta('_c6_pix_created');
            $created_date_order = !empty($created_timestamp) ? date_i18n('d/m/Y H:i:s', intval($created_timestamp)) : '';

            $expiration_timestamp = $order->get_meta('_c6_pix_expiration');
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
                    ? 'https://baas-api-sandbox.c6bank.info'
                    : 'https://baas-api.c6bank.info';

                $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';
                $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
                $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
                // SECURITY: Certificados armazenados como dados codificados no banco de dados
                $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
                $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
                
                $crt_path = !empty($crt_content) ? $this->create_temp_certificate_file($crt_content, 'crt') : '';
                $key_path = !empty($key_content) ? $this->create_temp_certificate_file($key_content, 'key') : '';

                // Auth token
                $auth_result = LknPaymentPixForWoocommercePixC6Endpoint::get_c6_auth_token(
                    $client_id,
                    $client_secret,
                    $base_url
                );
                if (!empty($auth_result['error'])) {
                    $order->add_order_note('[' . $this->id . '] ' . __('Error generating new Pix: ', 'payment-gateway-pix-for-woocommerce') . $auth_result['error']);
                    $order->save();
                    return;
                }
                $access_token = $auth_result['access_token'];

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
                $pix_result = LknPaymentPixForWoocommercePixC6Endpoint::create_pix_charge(
                    $access_token,
                    $crt_path,
                    $key_path,
                    $base_url,
                    $pix_key,
                    $order,
                    $extra_data
                );

                if (!empty($pix_result['error'])) {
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
                $order->update_meta_data('_c6_pix_created', time() + $offset);
                $order->update_meta_data('_c6_pix_expiration', time() + $offset + $extra_data['expiration']);
                $order->save();

                // Inicia o cron de verificação de status do PIX C6
                LknPaymentPixForWoocommercePixC6Endpoint::schedule_c6_pix_check($orderWCID);

                // Atualiza datas para template
                $created_date_order = date_i18n('d/m/Y H:i:s', time() + $offset);
                $expirationPixDate = date_i18n('d/m/Y H:i:s', time() + $offset + $extra_data['expiration']);
            }

            wc_get_template(
                'pixForWoocommercePaymentQRCodePixC6.php',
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
                'default'     => __('Pay with Pix C6', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => esc_attr__('Description', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'description' => esc_attr__('Enter the description that will be shown to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => esc_attr__('Pay for your purchase with Pix using C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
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
                'block_sub_title' => esc_attr__('Your registered Pix key at C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Pix key registered at C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'client_id' => array(
                'title' => esc_attr__('C6 Client ID', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your C6 Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client ID', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by C6 Bank for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your C6 Bank Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'client_secret' => array(
                'title' => esc_attr__('C6 Client Secret', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your C6 Client Secret.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client Secret', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by C6 Bank for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your C6 Bank Client Secret.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_key'
            ),
            'certificate_crt_path' => array(
                'title' => esc_attr__('Certificates', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your .crt and .key certificates files.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Certificate .crt', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Required for secure Pix transactions.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Upload the .crt certificate file for secure Pix transactions.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'certificate_key_path' => array(
                'title' => esc_attr__('Certificate .key File', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your .key certificate file.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Certificate .key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Required for secure Pix transactions.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Upload the .key certificate file for secure Pix transactions.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'certificate_crt_path'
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
            'payment_confirmed' => array(
                'title' => esc_attr__('Payment confirmed', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'auto_refresh_on_payment' => array(
                'title' => esc_attr__('Refresh page', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('When payment is confirmed, automatically refresh the page.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => esc_attr__('Refresh page', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Configure options for when payment is confirmed.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('When payment is confirmed, the checkout page will refresh to update with the payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'auto_refresh_delay' => array(
                'title' => esc_attr__('Refresh delay (seconds)', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'number',
                'description' => esc_attr__('Number of seconds to wait before refreshing the page after payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 0,
                'custom_attributes' => array(
                    'min' => 0,
                    'readonly' => 'readonly',
                ),
                'block_title' => esc_attr__('Refresh delay (seconds)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Set how many seconds before page refresh.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the number of seconds to wait before the page refreshes. 0 means immediate refresh.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'auto_refresh_on_payment',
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
                'description' => esc_attr__('Set up your webhook to automatically update WooCommerce order statuses when Pix payments are confirmed by C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_url' => array(
                'title' => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'text',
                'description' => esc_attr__('C6 Bank will send instant payment notifications to this endpoint. You do not need to edit this manually.', 'payment-gateway-pix-for-woocommerce'),
                'default' => LknPaymentPixForWoocommercePixC6Endpoint::get_webhook_url(),
                'custom_attributes' => array(
                    'readonly' => 'readonly'
                ),
                'block_title' => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('URL for C6 Bank notifications is used for payment confirmation', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('This URL receives automatic payment confirmations from C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'register_webhook' => array(
                'title' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'button',
                'label' => $this->get_webhook_button_label(),
                'description' => esc_attr__('Important: Please save your API credentials before registering. Click to automatically link this webhook with C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Sync webhook with C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Registers the URL above with the C6 API to enable automatic order updates.', 'payment-gateway-pix-for-woocommerce'),
                'custom_attributes' => $this->get_webhook_button_attributes(),
                'join' => 'webhook_url'
            ),
        );
    }

    public function payment_fields()
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixC6.php',
            array(
                'generate_pix_button' => $generate_pix_button,
                'description' => $this->get_option('description'),
            ),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    final public function get_logger()
    {
        if (class_exists('WC_Logger')) {
            return new WC_Logger();
        } else {
            global $woocommerce;
            return $woocommerce->logger();
        }
    }

    public function process_payment($orderId)
    {
        $order = wc_get_order($orderId);

        try {
            // Get settings
            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);

            // Get environment
            $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
            $base_url = ($environment === 'sandbox')
                ? 'https://baas-api-sandbox.c6bank.info'
                : 'https://baas-api.c6bank.info';

            // Get Pix Key, Client ID and Client Secret
            $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';
            $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
            $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';

            // SECURITY: Get certificate data from encoded storage in database
            $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
            $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
            
            $crt_path = !empty($crt_content) ? $this->create_temp_certificate_file($crt_content, 'crt') : '';
            $key_path = !empty($key_content) ? $this->create_temp_certificate_file($key_content, 'key') : '';

            // Validations
            if (empty($pix_key)) {
                throw new Exception('Pix Key not configured.');
            }
            if (empty($client_id) || empty($client_secret)) {
                throw new Exception('Client ID or Client Secret not configured.');
            }
            if (empty($crt_content)) {
                throw new Exception('Certificate .crt not configured or invalid.');
            }
            if (empty($key_content)) {
                throw new Exception('Certificate .key not configured or invalid.');
            }

            // Validate CPF/CNPJ
            $cpfCnpj = isset($_POST['pix_for_woocommerce_cpf_cnpj']) ? sanitize_text_field(wp_unslash($_POST['pix_for_woocommerce_cpf_cnpj'])) : '';
            $cpfCnpjData = $this->validateCpfCnpjType($cpfCnpj);

            if (!$cpfCnpjData['valid']) {
                throw new Exception(__('Please enter a valid CPF or CNPJ.', 'payment-gateway-pix-for-woocommerce'));
            }

            $order->update_meta_data('_cpf_cnpj_type', $cpfCnpjData['type']);
            $order->update_meta_data('_cpf_cnpj_value', $cpfCnpjData['value']);

            // Prepare extra data for Pix charge
            $extra_data = [
                'cpf_cnpj_type' => $cpfCnpjData['type'],
                'cpf_cnpj_value' => $cpfCnpjData['value'],
                'expiration'      => isset($settings['pix_expiration_minutes'])
                    ? intval($settings['pix_expiration_minutes']) * 60
                    : 1440 * 60
            ];

            // 1. Get Auth Token using static method
            $auth_result = LknPaymentPixForWoocommercePixC6Endpoint::get_c6_auth_token(
                $client_id,
                $client_secret,
                $base_url
            );

            if (!empty($auth_result['error'])) {
                throw new Exception($auth_result['error']);
            }

            $access_token = $auth_result['access_token'];

            // 2. Create Pix using static method, passing extra data
            $pix_result = LknPaymentPixForWoocommercePixC6Endpoint::create_pix_charge(
                $access_token,
                $crt_path,
                $key_path,
                $base_url,
                $pix_key,
                $order,
                $extra_data // <-- agora envia o array de dados extras
            );

            $debug_mode = isset($settings['debug']) ? $settings['debug'] : 'no';

            if ($debug_mode === 'yes' && !empty($this->log)) {
                $masked_pix_result = $this->mask_sensitive_data($pix_result);
                $this->log->log('info', $this->id, $masked_pix_result);
            }

            if (!empty($pix_result['error'])) {
                throw new Exception($pix_result['error']);
            }

            $pixCopiaECola = $pix_result['pixCopiaECola'];
            $pixTxID = $pix_result['txid'];

            // Generate QR Code URL using public API
            $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCopiaECola);

            // Save to order
            $order->update_meta_data('_pix_qrcode_emv', $pixCopiaECola);
            $order->update_meta_data('_pix_qrcode_image_url', $qrCodeUrl);
            $order->update_meta_data('_generate_pix_after_expiration', isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no');
            $order->update_meta_data('_pix_txid', $pixTxID);
            $order->save();

            // Força o status do pedido como pendente
            $order->update_status('pending', __('Awaiting PIX payment', 'payment-gateway-pix-for-woocommerce'));

            // Adiciona nota informando que o PIX foi criado com sucesso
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

            // Inicia o cron de verificação de status do PIX C6
            LknPaymentPixForWoocommercePixC6Endpoint::schedule_c6_pix_check($orderId);

            return [
                'result'   => 'success',
                'redirect' => $this->get_return_url($order)
            ];
        } catch (Exception $e) {
            $this->add_error($e->getMessage());
            return [
                'result'   => 'fail',
                'redirect' => ''
            ];
        }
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

    private function charToCpfCnpjValue($char)
    {
        // CNPJ alfanumérico (Receita Federal): valor = ord(char) - 48
        // '0'-'9' → 0-9, 'A'-'Z' → 17-42
        return ord(strtoupper($char)) - 48;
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
                $sum += $this->charToCpfCnpjValue($cpfCnpj[$i]) * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            $weights = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 13; $i++) {
                $sum += $this->charToCpfCnpjValue($cpfCnpj[$i]) * $weights[$i];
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

    public function checkoutScripts(): void
    {
        if (is_admin() || (!is_checkout() && !is_order_received_page())) {
            return;
        }

        wp_enqueue_script(
            'lkn-pix-for-woocommerce-c6-shortcode',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixC6Shortcode.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );
        wp_enqueue_script(
            'lkn-pix-for-woocommerce-c6-external-fields',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceC6ExternalFields.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );
        wp_enqueue_style('lknPaymentPixForWoocommercePixC6CssFields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');

        wp_enqueue_style(
            'payment-pix-for-woo-pix-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixC6.css',
            array(),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            'all'
        );

        wp_enqueue_script(
            'payment-pix-for-woo-pix-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixC6.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        $api_url = get_rest_url(null, 'pixforwoo/verify_c6_pix_status');

        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $generate_after_exp = isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no';

        if ($generate_after_exp === 'yes') {
            $expiredPaymentMsg = __('Pix expired, please refresh the page to update the payment order.', 'payment-gateway-pix-for-woocommerce');
        } else {
            $expiredPaymentMsg = __('Pix expired, please generate a new order.', 'payment-gateway-pix-for-woocommerce');
        }

        wp_localize_script(
            'payment-pix-for-woo-pix-template',
            'phpVarsPix',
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
                'apiUrl'            => $api_url,
                'autoRefresh'       => $this->get_option('auto_refresh_on_payment') === 'yes',
                'autoRefreshDelay'  => intval($this->get_option('auto_refresh_delay', 0)),
            )
        );
    }

    public function admin_options()
    {
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        // SECURITY: Generate nonces securely for admin scripts  
        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixC6AdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_c6_settings_nonce'),
                'test_integration' => wp_create_nonce('pixforwoo_test_c6_pix_charge'),
                'register_webhook' => wp_create_nonce('pixforwoo_register_c6_webhook'),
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

    public function lkn_pix_for_woocommerce_c6_save_settings()
    {
        // SECURITY: Verify user capabilities before processing
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_c6_settings_nonce');

        // SECURITY: Validate file uploads first
        $this->validate_certificate_uploads();

        // The $_POST['settings'] value is sanitized right after decoding below.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $settings = isset($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : [];

        // Rejeita payload ausente/vazio ANTES de sanitizar.
        // Sem esta checagem o foreach nao roda, o guard nao pega array
        // vazio e o update_option grava a option inteira apenas com os
        // certificados, apagando credenciais e demais campos.
        if (!is_array($settings) || empty($settings)) {
            wp_send_json_error(['message' => __('Invalid settings data', 'payment-gateway-pix-for-woocommerce')], 400);
        }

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

        $has_crt = !empty(sanitize_text_field(wp_unslash($_FILES['certificate_crt_path']['name'] ?? '')));
        $has_key = !empty(sanitize_text_field(wp_unslash($_FILES['certificate_key_path']['name'] ?? '')));

        // Process .crt file upload and convert to encoded format
        if ($has_crt) {
            $crt_filename = isset($_FILES['certificate_crt_path']['name']) ? sanitize_file_name(wp_unslash($_FILES['certificate_crt_path']['name'])) : '';
            $tmp_file = isset($_FILES['certificate_crt_path']['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES['certificate_crt_path']['tmp_name'])) : '';
            
            if (is_uploaded_file($tmp_file)) {
                $file_content = file_get_contents($tmp_file);
                if ($file_content !== false) {
                    $settings['certificate_crt_content'] = base64_encode($file_content);
                    $settings['certificate_crt_filename'] = $crt_filename;
                } else {
                    wp_send_json_error(['message' => __('Failed to read .crt certificate file.', 'payment-gateway-pix-for-woocommerce')]);
                }
            } else {
                wp_send_json_error(['message' => __('Failed to upload .crt certificate file.', 'payment-gateway-pix-for-woocommerce')]);
            }
        }

        // Process .key file upload and convert to encoded format
        if ($has_key) {
            $key_filename = isset($_FILES['certificate_key_path']['name']) ? sanitize_file_name(wp_unslash($_FILES['certificate_key_path']['name'])) : '';
            $tmp_file = isset($_FILES['certificate_key_path']['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES['certificate_key_path']['tmp_name'])) : '';
            
            if (is_uploaded_file($tmp_file)) {
                $file_content = file_get_contents($tmp_file);
                if ($file_content !== false) {
                    $settings['certificate_key_content'] = base64_encode($file_content);
                    $settings['certificate_key_filename'] = $key_filename;
                } else {
                    wp_send_json_error(['message' => __('Failed to read .key certificate file.', 'payment-gateway-pix-for-woocommerce')]);
                }
            } else {
                wp_send_json_error(['message' => __('Failed to upload .key certificate file.', 'payment-gateway-pix-for-woocommerce')]);
            }
        }

        // Preserve existing certificates if no new ones uploaded
        $old_settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);

        if (!$has_crt && isset($old_settings['certificate_crt_content'])) {
            $settings['certificate_crt_content'] = $old_settings['certificate_crt_content'];
            $settings['certificate_crt_filename'] = $old_settings['certificate_crt_filename'] ?? '';
        }
        if (!$has_key && isset($old_settings['certificate_key_content'])) {
            $settings['certificate_key_content'] = $old_settings['certificate_key_content'];
            $settings['certificate_key_filename'] = $old_settings['certificate_key_filename'] ?? '';
        }

        $existing_settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        if (!is_array($existing_settings)) {
            $existing_settings = [];
        }
        // Merge: campos ausentes no payload (certificados legados, opcoes
        // novas) nao podem ser zerados pelo save.
        update_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', array_merge($existing_settings, $settings));

        wp_send_json_success(['message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')]);
    }

    /**
     * SECURITY: Create temporary certificate file from encoded data
     * Creates secure temporary files for API usage
     */
    private function create_temp_certificate_file($encoded_content, $type) 
    {
        $decoded_content = base64_decode($encoded_content);
        if ($decoded_content === false) {
            return '';
        }

        // Create temporary file with secure permissions
        $temp_file = wp_tempnam('c6_cert_' . $type . '_');
        if (!$temp_file) {
            return '';
        }

        // Write content to temp file
        if (file_put_contents($temp_file, $decoded_content) === false) {
            wp_delete_file($temp_file);
            return '';
        }

        // Set secure permissions using WP_Filesystem
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }
        if ($wp_filesystem) {
            $wp_filesystem->chmod($temp_file, 0600);
        }

        // Register for cleanup on shutdown
        register_shutdown_function(function() use ($temp_file) {
            if (file_exists($temp_file)) {
                wp_delete_file($temp_file);
            }
        });

        return $temp_file;
    }

    public function pixforwoo_test_c6_pix_charge()
    {
        // SECURITY: Verify user capabilities for test integration
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        $nonce = isset($_POST['pixforwoo_nonce']) ? sanitize_text_field(wp_unslash($_POST['pixforwoo_nonce'])) : '';
        if (
            empty($nonce) ||
            !wp_verify_nonce($nonce, 'pixforwoo_test_c6_pix_charge')
        ) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Invalid nonce. Please reload the page and try again.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        // Sanitiza os parâmetros recebidos
        $client_id    = isset($_POST['client_id']) ? sanitize_text_field(wp_unslash($_POST['client_id'])) : '';
        $client_secret = isset($_POST['client_secret']) ? sanitize_text_field(wp_unslash($_POST['client_secret'])) : '';
        $pix_key      = isset($_POST['pix_key']) ? sanitize_text_field(wp_unslash($_POST['pix_key'])) : '';
        $environment  = isset($_POST['environment']) ? sanitize_text_field(wp_unslash($_POST['environment'])) : 'sandbox';

        // Validação básica
        if (empty($client_id) || empty($client_secret) || empty($pix_key)) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Missing required parameters: client_id, client_secret or pix_key.', 'payment-gateway-pix-for-woocommerce')
            ]);
        }

        // Chama a função stub
        $result = LknPaymentPixForWoocommercePixC6Endpoint::generate_c6_pix_qrcode_stub(
            $client_id,
            $client_secret,
            $pix_key,
            $environment
        );

        // Retorna a resposta
        if ($result['status'] === 'success') {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * WEBHOOK: Register webhook with C6 Bank API via AJAX
     */
    public function pixforwoo_register_c6_webhook()
    {
        // SECURITY: Verify user capabilities for webhook registration
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        $nonce = isset($_POST['pixforwoo_nonce']) ? sanitize_text_field(wp_unslash($_POST['pixforwoo_nonce'])) : '';
        if (
            empty($nonce) ||
            !wp_verify_nonce($nonce, 'pixforwoo_register_c6_webhook')
        ) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Invalid nonce. Please reload the page and try again.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        // Get current settings
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);

        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';

        // SECURITY: Get certificates from encoded storage in database
        $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
        $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
        
        // Validate required fields
        if (empty($client_id) || empty($client_secret) || empty($pix_key)) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Missing required credentials. Please save your Client ID, Client Secret, and Pix Key first.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        if (empty($crt_content) || empty($key_content)) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Missing certificates. Please upload your .crt and .key certificate files first.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        // Create temporary certificate files
        $crt_path = $this->create_temp_certificate_file($crt_content, 'crt');
        $key_path = $this->create_temp_certificate_file($key_content, 'key');

        if (empty($crt_path) || empty($key_path)) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Failed to create temporary certificate files.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        // Environment setup
        $base_url = ($environment === 'sandbox')
            ? 'https://baas-api-sandbox.c6bank.info'
            : 'https://baas-api.c6bank.info';

        // Get auth token
        $auth_result = LknPaymentPixForWoocommercePixC6Endpoint::get_c6_auth_token(
            $client_id,
            $client_secret,
            $base_url
        );

        if (!empty($auth_result['error'])) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Authentication failed: ', 'payment-gateway-pix-for-woocommerce') . $auth_result['error']
            ]);
            wp_die();
        }

        $access_token = $auth_result['access_token'];
        $webhook_url = LknPaymentPixForWoocommercePixC6Endpoint::get_webhook_url();

        // Register webhook
        $webhook_result = LknPaymentPixForWoocommercePixC6Endpoint::register_c6_webhook(
            $access_token,
            $crt_path,
            $key_path,
            $base_url,
            $pix_key,
            $webhook_url
        );

        if ($webhook_result['success']) {
            // Save webhook registration status in separate option
            update_option('lkn_c6_webhook_status', [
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
                'message' => $webhook_result['error']
            ]);
        }

        wp_die();
    }

    /**
     * WEBPACK: AJAX endpoint to get current webhook registration status
     */
    public function pixforwoo_get_c6_webhook_status()
    {
        // SECURITY: Verify user capabilities before processing
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_c6_settings_nonce');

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
        $webhook_status = get_option('lkn_c6_webhook_status', []);
        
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
        
        return esc_attr__('Register Webhook with C6 Bank', 'payment-gateway-pix-for-woocommerce');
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

    /**
     * SECURITY: Validate certificate file uploads
     * Prevents upload of malicious files by validating the file content
     */
    private function validate_certificate_uploads() 
    {
        // Validate .crt file if uploaded
        $crt_filename = sanitize_text_field(wp_unslash($_FILES['certificate_crt_path']['name'] ?? ''));
        if (!empty($crt_filename)) {
            // Create sanitized file data array
            $crt_file_data = [
                'size' => intval($_FILES['certificate_crt_path']['size'] ?? 0),
                'name' => sanitize_text_field(wp_unslash($_FILES['certificate_crt_path']['name'] ?? '')),
                'tmp_name' => sanitize_text_field(wp_unslash($_FILES['certificate_crt_path']['tmp_name'] ?? ''))
            ];
            $this->validate_single_certificate_file(
                $crt_file_data,
                'crt'
            );
        }

        // Validate .key file if uploaded  
        $key_filename = sanitize_text_field(wp_unslash($_FILES['certificate_key_path']['name'] ?? ''));
        if (!empty($key_filename)) {
            // Create sanitized file data array
            $key_file_data = [
                'size' => intval($_FILES['certificate_key_path']['size'] ?? 0),
                'name' => sanitize_text_field(wp_unslash($_FILES['certificate_key_path']['name'] ?? '')),
                'tmp_name' => sanitize_text_field(wp_unslash($_FILES['certificate_key_path']['tmp_name'] ?? ''))
            ];
            $this->validate_single_certificate_file(
                $key_file_data,
                'key'
            );
        }
    }

    /**
     * SECURITY: Validate a single certificate file
     */
    private function validate_single_certificate_file($file, $expected_type)
    {
        $error = $this->certificate_upload_error($file, $expected_type);
        if ($error !== '') {
            wp_send_json_error(['message' => $error], 400);
        }
    }

    /**
     * SECURITY: Validate a certificate upload and return the error message.
     *
     * Returns an empty string when the file is acceptable. The rules are kept
     * apart from the AJAX response so they can be covered by tests.
     */
    private function certificate_upload_error($file, $expected_type)
    {
        $max_size = 2 * 1024 * 1024; // 2MB in bytes
        if (!empty($file['size']) && $file['size'] > $max_size) {
            return __('Certificate file is too large. Maximum size is 2MB.', 'payment-gateway-pix-for-woocommerce');
        }

        // Reject filenames that try to escape the upload directory
        $filename = isset($file['name']) ? $file['name'] : '';
        if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            return __('Invalid filename.', 'payment-gateway-pix-for-woocommerce');
        }

        $file_content = isset($file['tmp_name']) ? @file_get_contents($file['tmp_name']) : false;
        if ($file_content === false || trim($file_content) === '') {
            return __('Could not read the uploaded certificate file.', 'payment-gateway-pix-for-woocommerce');
        }

        // Additional security: reject embedded PHP code
        if (preg_match('/<\?php|<\?=/i', $file_content)) {
            return __('Invalid certificate file content detected.', 'payment-gateway-pix-for-woocommerce');
        }

        // SECURITY: identify the file by its content, not by its extension.
        // Banks deliver the certificate and key without any extension in the name.
        $openssl_available = function_exists('openssl_x509_read') && function_exists('openssl_pkey_get_private');
        $is_certificate = in_array($expected_type, ['crt', 'cert'], true);

        if ($is_certificate) {
            if ($openssl_available) {
                $valid = @openssl_x509_read($file_content) !== false;
            } else {
                $valid = stripos($file_content, '-----BEGIN CERTIFICATE-----') !== false;
            }
            if (!$valid) {
                return __('The uploaded file is not a valid X.509 certificate in PEM format.', 'payment-gateway-pix-for-woocommerce');
            }
        } else {
            if ($openssl_available) {
                $valid = @openssl_pkey_get_private($file_content) !== false;
            } else {
                $valid = stripos($file_content, 'PRIVATE KEY-----') !== false;
            }
            if (!$valid) {
                return __('The uploaded file is not a valid PEM private key.', 'payment-gateway-pix-for-woocommerce');
            }
        }

        return '';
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
                    if (strpos($note_data['comment_content'], 'PIX C6' . ' — ') === false) {
                        // Adicionar prefixo com nome do gateway
                        $note_data['comment_content'] = 'PIX C6' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }
        return $note_data;
    }

    /**
     * Process refund via C6 PIX Devolution API (BACEN standard).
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

        $result = LknPaymentPixForWoocommercePixC6Endpoint::process_refund($order, $amount, $reason);

        if (! $result['success']) {
            if ($this->debug === 'yes' && $this->log) {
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
                __('PIX refund processed via C6', 'payment-gateway-pix-for-woocommerce'),
                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                number_format($amount, 2, ',', '.'),
                __('Devolution ID', 'payment-gateway-pix-for-woocommerce'),
                $result['devolution_id']
            )
        );

        return true;
    }
}
