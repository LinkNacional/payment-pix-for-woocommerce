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
            if ((($order->get_status() == 'processing' || $order->get_status() == 'completed') && $this->get_option('hidde_paid_pix') === 'yes')) {
                return;
            }
            wc_get_template(
                '/pixForWoocommercePaymentQRCodePixC6.php',
                array(
                    'pixCodeBase64' => $order->get_meta('_pix_qrcode_base64'),
                    'pixCodeImageUrl' => $order->get_meta('_pix_qrcode_image_url'),
                    'pixCodeEmv' => $order->get_meta('_pix_qrcode_emv')
                ),
                'woocommerce/payment/',
                plugin_dir_path(__FILE__) . 'templates/'
            );

            wp_enqueue_script('lkn-woo-payment-pix-c6-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixC6.js', array(), '1.0.0', 'all');
            wp_localize_script('lkn-woo-payment-pix-c6-js', 'phpVariables', array(
                'copiedText' => __('Copied!', 'gateway-de-pagamento-pix-para-woocommerce'),
            ));

            wp_enqueue_script('lkn-woo-payment-pix-share-modal-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixShareModal.js', array(), '1.0.0', 'all');
            wp_localize_script('lkn-woo-payment-pix-share-modal-js', 'currentTheme', wp_get_theme()->get('Name'));

            wp_enqueue_style('lkn-woo-payment-pix-c6-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixC6.css', array(), '1.0.0', 'all');
            wp_enqueue_style('lkn-woo-payment-pix-style-fields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');
        }
    }

    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => esc_attr__('Enable/Disable', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enables payment with Pix', 'gateway-de-pagamento-pix-para-woocommerce'),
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
            'title_general' => array(
                'title' => esc_attr__('General settings', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'title',
                // Não precisa de block_title ou block_sub_title aqui!
            ),
            'pix_key' => array(
                'title' => esc_attr__('C6 Pix Key', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'text',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your C6 Pix Key.', 'gateway-de-pagamento-pix-para-woocommerce'),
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
            ),
            'certificate_crt_path' => array(
                'title' => esc_attr__('Certificate .crt File', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'file',
                'description' => esc_attr__('Upload your .crt certificate file.', 'gateway-de-pagamento-pix-para-woocommerce'),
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
            'additional_resources' => array(
                'title' => esc_attr__('Additional Resources', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'title',
                // Não precisa de block_title ou block_sub_title aqui!
            ),
            'pix_expiration_minutes' => array(
                'title'       => esc_attr__('Pix Expiration Time (minutes)', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'number',
                'description' => esc_attr__('Set the expiration time for the Pix payment in minutes.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default'     => 30,
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'min'  => '1',
                    'step' => '1',
                ),
                'block_title' => esc_attr__('Expiration Time', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Set how long Pix payment is valid.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Expiration time for Pix payment in minutes.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'generate_pix_after_expiration' => array(
                'title' => esc_attr__('Generate Pix After Expiration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable to generate a new Pix payment when the order status changes from cancelled or failed back to pending.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => 'no',
                'block_title' => esc_attr__('Generate Pix After Expiration', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Automatically generate Pix for returned orders.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Generate a new Pix payment if the order returns to pending.', 'gateway-de-pagamento-pix-para-woocommerce'),
            ),
            'generate_pix_button' => array(
                'title' => esc_attr__('Enable Pix Button on Checkout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Show Pix payment button during checkout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip' => true,
                'default' => 'yes',
                'block_title' => esc_attr__('Pix Button on Checkout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Show Pix payment button for customers.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Show Pix payment button on the checkout page.', 'gateway-de-pagamento-pix-para-woocommerce'),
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
            'developer' => array(
                'title' => esc_attr__('Developer', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'  => 'title',
                // Não precisa de block_title ou block_sub_title aqui!
            ),
            'debug' => array(
                'title' => esc_attr__('Debug', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable debug logs.', 'gateway-de-pagamento-pix-para-woocommerce') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">'. __('See logs', 'gateway-de-pagamento-pix-para-woocommerce') .'</a>'),
                'default' =>  'no',
                'block_title' => esc_attr__('Debug Mode', 'gateway-de-pagamento-pix-para-woocommerce'),
                'block_sub_title' => esc_attr__('Enable debug logs for troubleshooting.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'input_description' => esc_attr__('Enable debug logs for troubleshooting.', 'gateway-de-pagamento-pix-para-woocommerce'),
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

        if ($valid) {
            try {
                $cpf = sanitize_text_field($_POST['pix_for_woocommerce_cpf']);

                if ($cpf === '' || !$this->validateCpfCnpj($cpf)) {
                    throw new Exception(__('Please enter a valid CPF or CNPJ.', 'gateway-de-pagamento-pix-para-woocommerce'));
                }
                if ($this->get_option('api_key') == '') {
                    throw new Exception(__('API key is not configured. Please set the api key in the plugin settings.', 'gateway-de-pagamento-pix-para-woocommerce'));
                }
                $email = sanitize_email($order->get_billing_email());
                $tel = sanitize_text_field($order->get_billing_phone());

                $data = array(
                    "apiKey" => $this->get_option('api_key'),
                    "order_id" => $order->get_id(),
                    "payer_email" => $email,
                    "payer_name" => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                    "payer_cpf_cnpj" => $cpf,
                    "days_due_date" => $this->get_option('pix_key_type'),
                    "notification_url" => home_url('/wp-json/pixC6/verifyPix'),
                    "items" => array()
                );

                foreach ($order->get_items() as $item) {
                    $product = $item->get_product();
                    $data['items'][] = array(
                        "item_id" => $product->get_id(),
                        "description" => $product->get_name(),
                        "quantity" => $item->get_quantity(),
                        "price_cents" => $product->get_price() * 100
                    );
                }

                $data['items'][] = array(
                    "item_id" => 'shipping',
                    "description" => 'Shipping',
                    "quantity" => 1,
                    "price_cents" => $order->get_shipping_total() * 100
                );

                // Troque a URL abaixo para o endpoint da API Pix do C6
                $url = "https://api.c6bank.com/pix/create/";

                $response = wp_remote_post(
                    $url,
                    array(
                        'method' => 'POST',
                        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                        'body' => wp_json_encode($data)
                    )
                );

                if (is_wp_error($response)) {
                    $error_message = $response->get_error_message();
                    throw new Exception($error_message);
                } else {
                    $bodyResponse = json_decode(wp_remote_retrieve_body($response));
                    if ($this->get_option('debug') === 'yes') {
                        $this->log->log('info', $this->id, array(
                            'response' => $bodyResponse,
                            'request' => array(
                                'url' => $url,
                                'data' => $data
                            ),
                        ));
                    }
                    // Adapte conforme o retorno da API do C6
                    if (isset($bodyResponse->result) && $bodyResponse->result == 'success') {
                        $order->update_meta_data('_pix_qrcode_image_url', $bodyResponse->pix_code->qrcode_image_url);
                        $order->update_meta_data('_pix_qrcode_base64', $bodyResponse->pix_code->qrcode_base64);
                        $order->update_meta_data('_pix_qrcode_emv', $bodyResponse->pix_code->emv);
                        $order->update_meta_data('_pix_transaction_id', $bodyResponse->transaction_id);
                        $order->save();
                    } else {
                        throw new Exception($bodyResponse->response_message ?? 'Erro ao gerar Pix.');
                    }
                }
            } catch (Exception $e) {
                $this->add_error($e->getMessage());
                $valid = false;
            }
        }

        if ($valid) {
            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order)
            );
        } else {
            return array(
                'result'   => 'fail',
                'redirect' => ''
            );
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
        wp_enqueue_script('LknPaymentPixForWoocommerceFixInfiniteLoading-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceFixInfiniteLoading.js', array(), '1.0.0', true);
        wp_enqueue_script('LknPaymentPixForWoocommercePixC6-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixC6.js', array(), '1.0.0', true);
        wp_localize_script('LknPaymentPixForWoocommercePixC6-js', 'phpVariables', array(
            'copiedText' => __('Copied!', 'gateway-de-pagamento-pix-para-woocommerce'),
        ));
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
}