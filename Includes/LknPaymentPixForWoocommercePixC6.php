<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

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
        $this->title = 'Pix C6';
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Pix C6', 'gateway-de-pagamento-pix-para-woocommerce');
        $this->method_description = esc_attr__('Enable automatic payment confirmation through a C6 account', 'gateway-de-pagamento-pix-para-woocommerce');

        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');
    }

    public function showPix($orderWCID)
    {
        $order = wc_get_order($orderWCID);

        if ($order->get_payment_method() == 'lkn_pix_for_woocommerce_c6') {
            error_log($order->get_status());
            if ((($order->get_status() == 'processing' || $order->get_status() == 'completed') && $this->get_option('hidde_paid_pix') === 'yes')) {
                return;
            }
            wc_get_template(
                'pixForWoocommercePaymentQRCodePixC6.php',
                array(
                    'pixCodeBase64'    => $order->get_meta('_pix_qrcode_base64'),
                    'pixCodeImageUrl'  => $order->get_meta('_pix_qrcode_image_url'),
                    'pixCodeEmv'       => $order->get_meta('_pix_qrcode_emv'),
                    'currencyTxt'      => wc_price($order->get_total()),
                    'dueDateMsg'       => date_i18n('d/m/Y H:i'),
                    'donationId'       => $order->get_id()
                ),
                'woocommerce/payment/',
                plugin_dir_path(__FILE__) . 'templates/'
            );
        }
    }

    public function init_form_fields()
    {
        $this->form_fields = array(
            'title_general' => array(
                'title' => esc_attr__('General settings', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'title',
            ),
            'enabled' => array(
                'title'   => esc_attr__('Enable/Disable', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enables payment with Pix', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => esc_attr__('Enable this option to allow customers to pay using Pix.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default' => 'no',
                'block_title' => esc_attr__('Enable Pix Payment', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Activate or deactivate Pix for your store.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Enable or disable Pix payment for your store.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'title' => array(
                'title'       => esc_attr__('Title', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'text',
                'description' => __('This field controls the title which the user sees during checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default'     => __('Pay with Pix C6', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Title', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Displayed to customers during checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'description' => array(
                'title'       => esc_attr__('Description', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'textarea',
                'description' => esc_attr__('Enter the description that will be shown to the user during checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default'     => esc_attr__('Pay for your purchase with Pix using C6 Bank.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Description', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Shown to customers during checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Description shown to customers during checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'pix_key' => array(
                'title' => esc_attr__('Credentials', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'text',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your credentials.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Pix Key', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Your registered Pix key at C6 Bank.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Your Pix key registered at C6 Bank.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'client_id' => array(
                'title' => esc_attr__('C6 Client ID', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your C6 Client ID.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client ID', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by C6 Bank for API access.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Your C6 Bank Client ID.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'join' => 'pix_key'
            ),
            'client_secret' => array(
                'title' => esc_attr__('C6 Client Secret', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your C6 Client Secret.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client Secret', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by C6 Bank for API access.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Your C6 Bank Client Secret.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'join' => 'pix_key'
            ),
            'certificate_crt_path' => array(
                'title' => esc_attr__('Certificates', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your .crt and .key certificates files.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Certificate .crt', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Required for secure Pix transactions.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Upload the .crt certificate file for secure Pix transactions.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'certificate_key_path' => array(
                'title' => esc_attr__('Certificate .key File', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your .key certificate file.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Certificate .key', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Required for secure Pix transactions.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Upload the .key certificate file for secure Pix transactions.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'join' => 'certificate_crt_path'
            ),
            'additional_resources' => array(
                'title' => esc_attr__('Additional Resources', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'title',
            ),
            'pix_expiration_minutes' => array(
                'title'       => esc_attr__('Expiration option', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'number',
                'description' => esc_attr__('Set the expiration option.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default'     => 30,
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'min'  => '1',
                    'step' => '1',
                ),
                'block_title' => esc_attr__('Pix Expiration Time (minutes)', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Set how long Pix payment is valid.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Expiration time for Pix payment in minutes.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'generate_pix_after_expiration' => array(
                'title' => esc_attr__('Generate Pix After Expiration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable to generate a new Pix payment when the order status changes from cancelled or failed back to pending.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => esc_attr__('Enable this option to automatically generate a new Pix payment if the order returns to pending after being cancelled or failed.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => 'no',
                'block_title' => esc_attr__('Generate Pix After Expiration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Automatically generate Pix for returned orders.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Generate a new Pix payment if the order returns to pending.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'join' => 'pix_expiration_minutes',
            ),
            'generate_pix_button' => array(
                'title' => esc_attr__('Enable Pix Button on Checkout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Show Pix payment button during checkout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => esc_attr__('Enable this option to display the Pix payment button on the checkout page for customers.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => 'yes',
                'block_title' => esc_attr__('Pix Button on Checkout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Show Pix payment button for customers.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Show Pix payment button on the checkout page.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'hidde_paid_pix' => array(
                'title' => esc_attr__('Hide Pix after payment', 'gateway-de-pagamento-pix-para-woocommerce'),
                'label' => esc_attr__('Hide Pix QRCode for logged in customers with processing or completed order', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'desc_tip'    => true,
                'description' => esc_attr__('Enable this option to hide the Pix QR Code in my customer account that is processing or completed.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default' =>  'no',
                'block_title' => esc_attr__('Hide Pix QRCode', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Hide Pix QRCode for completed or processing orders.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Hide Pix QRCode for customers with completed or processing orders.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'developer' => array(
                'title' => esc_attr__('Developer', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'title',
            ),
            'debug' => array(
                'title' => esc_attr__('Debug', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable debug logs.', 'gateway-de-pagamento-pix-para-woocommerce') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">'. __('See logs', 'gateway-de-pagamento-pix-para-woocommerce') .'</a>'),
                'description' => esc_attr__('Enable this option to log Pix payment events for troubleshooting.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default' =>  'no',
                'block_title' => esc_attr__('Debug Mode', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Enable debug logs for troubleshooting.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Enable debug logs for troubleshooting.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'test_integration' => array(
                'title' => esc_attr__('Test Integration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'button',
                'label' => esc_attr__('Test Integration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => esc_attr__('Click to test the integration after saving your settings.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'block_title' => esc_attr__('Test Integration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Test your Pix integration after saving.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Test your Pix integration after saving.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
        );
    }

    public function payment_fields()
    {
        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixC6.php',
            array(),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
        wp_enqueue_style('lknPaymentPixForWoocommercePixC6Css', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixC6.css', array(), '1.0.0', 'all');
        wp_enqueue_style('lknPaymentPixForWoocommercePixC6CssFields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');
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
        $valid = true;

        try {
            // Caminhos dos certificados
            $crt_path = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . 'Includes/certs/cert.crt';
            error_log($crt_path);
            $key_path = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . 'Includes/certs/cert.key';

            // 1. Autenticação para obter o token
            $auth_url = 'https://baas-api-sandbox.c6bank.info/v1/auth/';
            $auth_header = [
                'Authorization: Basic YzA5OTJlMjAtYjAyMy00MzY1LWIwNmYtZWE3ZTc2ZjU1MDcxOjRuS2RkSnhZbWdROUtSaVVQOEQzR0pZSENsREkxRlU1',
                'Content-Type: application/x-www-form-urlencoded',
                'Host: baas-api-sandbox.c6bank.info'
            ];

            $ch = curl_init($auth_url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $auth_header);
            curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
            curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
            // Body como x-www-form-urlencoded
            curl_setopt($ch, CURLOPT_POSTFIELDS, 'grant_type=client_credentials');
            $auth_response = curl_exec($ch);
            // error_log(json_encode($auth_response));
            $auth_error = curl_error($ch);
            curl_close($ch);

            if ($auth_error || !$auth_response) {
                throw new Exception('Erro na autenticação: ' . $auth_error);
            }

            $auth_data = json_decode($auth_response, true);
            if (empty($auth_data['access_token'])) {
                throw new Exception('Token não recebido da API C6.');
            }
            $access_token = $auth_data['access_token'];

            // 2. Criar Pix usando o token
            $pix_url = 'https://baas-api-sandbox.c6bank.info/v2/pix/cob';
            $pix_header = [
                'Authorization: Bearer ' . $access_token,
                'Content-Type: application/json',
                'Host: baas-api-sandbox.c6bank.info'
            ];

            $pix_body = [
                "calendario" => ["expiracao" => 3600],
                "devedor" => [
                    "cnpj" => "12345678000195",
                    "nome" => "Empresa de Serviços SA"
                ],
                "valor" => [
                    "original" => "37.00",
                    "modalidadeAlteracao" => 1
                ],
                "chave" => "976b154c-3ba5-45c9-95fd-ff082c5d302f",
                "solicitacaoPagador" => "Serviço realizado.",
                "infoAdicionais" => [
                    [
                        "nome" => "Campo 1",
                        "valor" => "Informação Adicional1 do PSP-Recebedor"
                    ],
                    [
                        "nome" => "Campo 2",
                        "valor" => "Informação Adicional2 do PSP-Recebedor"
                    ]
                ]
            ];

            $ch = curl_init($pix_url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $pix_header);
            curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
            curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($pix_body));
            $pix_response = curl_exec($ch);
            error_log(json_encode($pix_response));
            $pix_error = curl_error($ch);
            curl_close($ch);

            if ($pix_error || !$pix_response) {
                throw new Exception('Erro ao criar Pix: ' . $pix_error);
            }

            $pix_data = json_decode($pix_response, true);
            error_log(json_encode($pix_data));
            if (empty($pix_data['pixCopiaECola'])) {
                throw new Exception('Pix não gerado corretamente.');
            }

            $pixCopiaECola = $pix_data['pixCopiaECola'];
            $pixTxID = $pix_data['txid'];

            // Gera a URL do QR Code usando a API pública
            $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCopiaECola);

            // Salva no pedido
            $order->update_meta_data('_pix_qrcode_emv', $pixCopiaECola);
            $order->update_meta_data('_pix_qrcode_image_url', $qrCodeUrl);
            $order->update_meta_data('_pix_txid', $pixTxID);
            $order->save();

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

    public function validateCpfCnpj($cpfCnpj)
    {
        $cpfCnpj = preg_replace('/[^0-9]/', '', $cpfCnpj);

        if (strlen($cpfCnpj) === 11) {
            if (preg_match('/(\d)\1{10}/', $cpfCnpj)) {
                return false;
            }
            $sum = 0;
            for ($i = 0; $i < 9; $i++) {
                $sum += intval($cpfCnpj[$i]) * (10 - $i);
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $sum += intval($cpfCnpj[$i]) * (11 - $i);
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            if ($cpfCnpj[9] == $digit1 && $cpfCnpj[10] == $digit2) {
                return true;
            } else {
                return false;
            }
        } elseif (strlen($cpfCnpj) === 14) {
            if (preg_match('/(\d)\1{13}/', $cpfCnpj)) {
                return false;
            }
            $sum = 0;
            $weights = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 12; $i++) {
                $sum += intval($cpfCnpj[$i]) * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            $sum = 0;
            $weights = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 13; $i++) {
                $sum += intval($cpfCnpj[$i]) * $weights[$i];
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            if ($cpfCnpj[12] == $digit1 && $cpfCnpj[13] == $digit2) {
                return true;
            } else {
                return false;
            }
        }

        return false;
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

        wp_localize_script(
            'payment-pix-for-woo-pix-template',
            'phpVarsPix',
            array(
                'nextVerify'   => __('Next verification in (Number of attempts:', 'gateway-de-pagamento-pix-para-woocommerce'),
                'successPayment' => __('Payment confirmed!', 'gateway-de-pagamento-pix-para-woocommerce'),
                'pixButton'    => __('I have already paid the PIX', 'gateway-de-pagamento-pix-para-woocommerce'),
                'copy'         => __('COPY', 'gateway-de-pagamento-pix-para-woocommerce'),
                'copied'       => __('COPIED!', 'gateway-de-pagamento-pix-para-woocommerce'),
                'shareTitle'   => __('Share PIX code', 'gateway-de-pagamento-pix-para-woocommerce'),
                'shareError'   => __('Your browser does not support sharing.', 'gateway-de-pagamento-pix-para-woocommerce'),
            )
        );
    }

    public function admin_options() {
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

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
        check_ajax_referer('lkn_pix_for_woocommerce_c6_settings_nonce');

        // Recebe os dados do POST
        $settings = isset($_POST['settings']) ? json_decode(stripslashes($_POST['settings']), true) : [];

        // Valide/sanitize os dados conforme necessário
        if (!is_array($settings)) {
            wp_send_json_error(['message' => 'Invalid settings data']);
        }

        // Diretório de destino dos certificados
        $certs_dir = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . 'Includes/files/certs/';
        if (!is_dir($certs_dir)) {
            mkdir($certs_dir, 0755, true);
        }

        // Processa o upload do arquivo .crt
        if (!empty($_FILES['certificate_crt_path']['name'])) {
            $crt_filename = basename($_FILES['certificate_crt_path']['name']);
            $crt_target = $certs_dir . $crt_filename;
            if (move_uploaded_file($_FILES['certificate_crt_path']['tmp_name'], $crt_target)) {
                // Salva o caminho relativo no settings
                $settings['certificate_crt_path'] = 'Includes/files/certs/' . $crt_filename;
            } else {
                wp_send_json_error(['message' => 'Failed to upload .crt certificate file.']);
            }
        }

        // Processa o upload do arquivo .key
        if (!empty($_FILES['certificate_key_path']['name'])) {
            $key_filename = basename($_FILES['certificate_key_path']['name']);
            $key_target = $certs_dir . $key_filename;
            if (move_uploaded_file($_FILES['certificate_key_path']['tmp_name'], $key_target)) {
                // Salva o caminho relativo no settings
                $settings['certificate_key_path'] = 'Includes/files/certs/' . $key_filename;
            } else {
                wp_send_json_error(['message' => 'Failed to upload .key certificate file.']);
            }
        }

        // Salva no banco de dados
        update_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', $settings);

        wp_send_json_success(['message' => 'Settings saved successfully!']);
    }
}