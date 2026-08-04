<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixPagHiper extends WC_Payment_Gateway
{
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = 'lkn_pix_for_woocommerce_paghiper';
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title = 'Pix PagHiper';
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with the Pix PagHiper', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enable automatic payment confirmation through a PagHiper account', 'payment-gateway-pix-for-woocommerce');

        // Enable refunds
        $this->supports = array(
            'products',
            'refunds'
        );

        // Define os campos de configuração do método de pagamento
        $this->init_form_fields();
        $this->init_settings();

        // Define as configurações do método de pagamento
        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');

        // Hook para substituir ID do gateway pelo título nas notas
        add_filter('woocommerce_new_order_note_data', array($this, 'add_gateway_name_to_notes'), 10, 2);
    }

    public function showPix($orderWCID)
    {
        $order = wc_get_order($orderWCID);

        if ($order->get_payment_method() == 'lkn_pix_for_woocommerce_paghiper') {
            if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->get_option('hidde_paid_pix_statuses', array()))) {
                return;
            }
            
            // Verificar se o PIX expirou
            $expirationTimestamp = $order->get_meta('_pix_expiration_timestamp');
            $isExpired = $expirationTimestamp && time() > $expirationTimestamp;
            
            wc_get_template(
                '/pixForWoocommercePaymentQRCodePixPagHiper.php',
                array(
                    'pix_code_base64' => $order->get_meta('_pix_qrcode_base64'),
                    'pix_code_image_url' => $order->get_meta('_pix_qrcode_image_url'),
                    'pix_code_emv' => $order->get_meta('_pix_qrcode_emv'),
                    'currency_txt' => wc_price($order->get_total()),
                    'due_date_msg' => $order->get_meta('_pix_expiration_date') ? 
                        // translators: %s is the formatted expiration date and time
                        sprintf(__('Valid until: %s', 'payment-gateway-pix-for-woocommerce'), 
                                date_i18n(get_option('date_format') . ' ' . get_option('time_format'), 
                                         strtotime($order->get_meta('_pix_expiration_date')))) : '',
                    'donation_id' => $order->get_id(),
                    'expiration_pix_date' => $order->get_meta('_pix_expiration_date'),
                    'pix_is_expired' => $isExpired
                ),
                'woocommerce/payment/',
                plugin_dir_path(__FILE__) . 'templates/'
            );

            wp_enqueue_script('lkn-woo-payment-pix-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixPagHiper.js', array(), '1.0.0', 'all');
            wp_localize_script('lkn-woo-payment-pix-js', 'phpVariables', array(
                'copiedText' => __('Copied!', 'payment-gateway-pix-for-woocommerce'),
                'apiUrl' => home_url('/wp-json/pixPagHiper/checkStatus'),
                'nextVerify' => __('Next verification in (Number of attempts:', 'payment-gateway-pix-for-woocommerce'),
                'successPayment' => __('Payment successful!', 'payment-gateway-pix-for-woocommerce'),
                'expiredPayment' => __('Payment expired', 'payment-gateway-pix-for-woocommerce'),
                'expiredPaymentDate' => __('Expired on:', 'payment-gateway-pix-for-woocommerce'),
                'pixButton' => __('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce')
            ));

            wp_enqueue_script('lkn-woo-payment-pix-share-modal-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixShareModal.js', array(), '1.0.0', 'all');
            wp_localize_script('lkn-woo-payment-pix-share-modal-js', 'currentTheme', wp_get_theme()->get('Name'));

            wp_enqueue_style('lkn-woo-payment-pix-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixPagHiper.css', array(), '1.0.0', 'all');
            wp_enqueue_style('lkn-woo-payment-pix-style-fields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');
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
            'enabled'       => array(
                'title'   => esc_attr__('Enable/Disable', 'payment-gateway-pix-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enables payment with Pix', 'payment-gateway-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => esc_attr__('Enable Pix Payment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Activate or deactivate Pix for your store.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable or disable Pix payment for your store.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title'         => array(
                'title'       => esc_attr__('Title', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'text',
                'description' => __('This field controls the title which the user sees during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => __('Pay with the Pix PagHiper', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => esc_attr__('Description', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'description' => esc_attr__('Enter the description that will be shown to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => esc_attr__('Pay for your purchase with pix using PagHiper.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Description', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Description shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'generate_pix_button' => array(
                'title'   => esc_attr__('Generate Pix button', 'payment-gateway-pix-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enable the "Complete and Generate PIX" button for faster checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => __('Generate PIX Button', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Display Pix payment button for customers.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Shows "Complete and Generate PIX" button on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title_credentials' => array(
                'title' => esc_attr__('Credentials', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'api_key' => array(
                'title' => esc_attr__('PagHiper API Key', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your PagHiper API key.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
            ),
            'api_token' => array(
                'title' => esc_attr__('PagHiper API Token', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your PagHiper API token.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
            ),
            'title_developer' => array(
                'title' => esc_attr__('Developer', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'pix_key_type' => array(
                'title'       => esc_attr__('Pix validity in days', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'number',
                'description' => esc_attr__('Enter the validity of the pix in days. By default, the validity lasts until the end of the day.', 'payment-gateway-pix-for-woocommerce'),
                'default'        => 0,
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'min'  => '0',
                    'step' => '1',
                ),
            ),
            'pix_min_value' => array(
                'title'       => esc_attr__('Minimum value to generate Pix', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'number',
                'description' => esc_attr__('Enter the minimum purchase value to generate the pix', 'payment-gateway-pix-for-woocommerce'),
                'default'        => 3,
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'min'  => '3',
                    'max'  => '3',
                    'step' => '1',
                    'readonly' => 'readonly',
                ),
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
            ),
            'title_debug' => array(
                'title' => esc_attr__('Debug', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'debug' => array(
                'title' => esc_attr__('Debug', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable debug logs.', 'payment-gateway-pix-for-woocommerce') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">'. __('See logs', 'payment-gateway-pix-for-woocommerce') .'</a>'),
                'default' =>  'no',
            )

        );
    }

    public function payment_fields()
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings', []);
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixPagHiper.php',
            array(
                'description' => $this->get_option('description'),
                'generate_pix_button' => $generate_pix_button,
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

        $valid = true;

        if ($valid) {

            try {

                $cpf = isset($_POST['pix_for_woocommerce_cpf']) ? sanitize_text_field(wp_unslash($_POST['pix_for_woocommerce_cpf'])) : '';

                if ($cpf === '' || !$this->validateCpfCnpj($cpf)) {
                    throw new Exception(__('Please enter a valid CPF or CNPJ.', 'payment-gateway-pix-for-woocommerce'));
                }
                if ($this->get_option('api_key') == '') {
                    throw new Exception(__('API key is not configured. Please set the api key in the plugin settings.', 'payment-gateway-pix-for-woocommerce'));
                }
                
                // Calcular data de expiração
                $daysToExpire = (int) $this->get_option('pix_key_type');
                if ($daysToExpire > 0) {
                    $expirationDate = new \DateTime();
                    $expirationDate->add(new \DateInterval('P' . $daysToExpire . 'D'));
                } else {
                    // Padrão: até o final do dia atual
                    $expirationDate = new \DateTime();
                    $expirationDate->setTime(23, 59, 59);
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
                    "notification_url" => home_url('/wp-json/pixPagHiper/verifyPix'),
                    'partners_id' => '14P9ZE4C',
                    "items" => array()
                );

                // Adicione os itens da ordem ao array de itens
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

                $url = "https://pix.paghiper.com/invoice/create/";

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
                    $bodyResponse = json_decode(wp_remote_retrieve_body($response))->pix_create_request;
                    if ($this->get_option('debug') === 'yes') {
                        $this->log->log('info', $this->id, array(
                            'response' => array(
                                'image_url' => $bodyResponse->pix_code->qrcode_image_url,
                                'qrcode_base64' => $bodyResponse->pix_code->qrcode_base64,
                                'emv' => $bodyResponse->pix_code->emv,
                                'transaction_id' => $bodyResponse->transaction_id,
                                'result' => $bodyResponse->result,
                                'response_message' => $bodyResponse->response_message
                            ),
                            'request' => array(
                                'url' => $url,
                                'data' => $data
                            ),
                        ));
                    }
                    if ($bodyResponse->result == 'success') {
                        $order->update_meta_data('_pix_qrcode_image_url', $bodyResponse->pix_code->qrcode_image_url);
                        $order->update_meta_data('_pix_qrcode_base64', $bodyResponse->pix_code->qrcode_base64);
                        $order->update_meta_data('_pix_qrcode_emv', $bodyResponse->pix_code->emv);
                        $order->update_meta_data('_pix_transaction_id', $bodyResponse->transaction_id);
                        
                        // Salvar data de expiração
                        $order->update_meta_data('_pix_expiration_date', $expirationDate->format('Y-m-d H:i:s'));
                        $order->update_meta_data('_pix_expiration_timestamp', $expirationDate->getTimestamp());
                        
                        $order->update_status('pending', __('Awaiting PIX payment', 'payment-gateway-pix-for-woocommerce'));
                        $order->add_order_note(
                            sprintf(
                                '[%s] %s - %s: %s - %s: %s',
                                $this->id,
                                __('PIX created successfully', 'payment-gateway-pix-for-woocommerce'),
                                __('Transaction ID', 'payment-gateway-pix-for-woocommerce'),
                                $bodyResponse->transaction_id,
                                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                                wc_price($order->get_total())
                            )
                        );
                        
                        $order->save();
                    } else {
                        throw new Exception($bodyResponse->response_message);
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

    /**
     * Process refund via PagHiper cancel API.
     *
     * Calls POST /invoice/cancel/ to cancel/refund the PIX transaction.
     *
     * @param int    $order_id Order ID.
     * @param float  $amount   Refund amount (ignored — PagHiper cancels the full transaction).
     * @param string $reason   Refund reason.
     * @return bool|\WP_Error True on success, WP_Error on failure.
     */
    public function process_refund($order_id, $amount = null, $reason = '')
    {
        $order = wc_get_order($order_id);

        if (! $order) {
            return new \WP_Error('invalid_order', __('Order not found.', 'payment-gateway-pix-for-woocommerce'));
        }

        $transaction_id = $order->get_meta('_pix_transaction_id');
        if (empty($transaction_id)) {
            return new \WP_Error('missing_transaction_id', __('No PagHiper transaction ID found for this order.', 'payment-gateway-pix-for-woocommerce'));
        }

        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings');
        $api_key = isset($settings['api_key']) ? $settings['api_key'] : '';
        $api_token = isset($settings['api_token']) ? $settings['api_token'] : '';

        if (empty($api_key) || empty($api_token)) {
            return new \WP_Error('missing_credentials', __('PagHiper API credentials not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        $data = array(
            'token' => $api_token,
            'apiKey' => $api_key,
            'transaction_id' => $transaction_id,
            'status' => 'cancelled'
        );

        $response = wp_remote_post(
            'https://pix.paghiper.com/invoice/cancel/',
            array(
                'method' => 'POST',
                'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                'body' => wp_json_encode($data),
                'timeout' => 30,
            )
        );

        if (is_wp_error($response)) {
            if ($this->debug === 'yes' && isset($this->log)) {
                $this->log->log('error', $this->id, array(
                    'message' => 'Refund request failed',
                    'order_id' => $order_id,
                    'transaction_id' => $transaction_id,
                    'error' => $response->get_error_message()
                ));
            }

            return new \WP_Error('refund_error', $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $bodyResponse = json_decode($body);

        if ($this->debug === 'yes' && isset($this->log)) {
            $this->log->log('info', $this->id, array(
                'message' => 'Refund response',
                'order_id' => $order_id,
                'transaction_id' => $transaction_id,
                'response' => $body
            ));
        }

        // PagHiper cancel response: { "cancellation_request": { "result": "success", ... } }
        $cancel_result = isset($bodyResponse->cancellation_request) ? $bodyResponse->cancellation_request : null;

        if (! $cancel_result || ! isset($cancel_result->result) || $cancel_result->result !== 'success') {
            $error_msg = isset($cancel_result->response_message) ? $cancel_result->response_message : __('Unknown PagHiper error.', 'payment-gateway-pix-for-woocommerce');

            return new \WP_Error('refund_error', $error_msg);
        }

        $order->add_order_note(
            sprintf(
                '[%1$s] %2$s - %3$s: R$ %4$s - %5$s: %6$s',
                $this->id,
                __('PIX refund processed via PagHiper', 'payment-gateway-pix-for-woocommerce'),
                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                number_format($amount, 2, ',', '.'),
                __('Transaction ID', 'payment-gateway-pix-for-woocommerce'),
                $transaction_id
            )
        );

        return true;
    }

    /**
     * Substitui o ID do gateway pelo título nas notas dos pedidos
     */
    public function add_gateway_name_to_notes($note_data, $args)
    {
        if (isset($args['order_id'])) {
            $order = wc_get_order($args['order_id']);

            if ($order && $order->get_payment_method() === $this->id) {
                $pattern = '/\[' . preg_quote($this->id, '/') . '\]\s*/';
                if (preg_match($pattern, $note_data['comment_content'])) {
                    $note_data['comment_content'] = preg_replace($pattern, '', $note_data['comment_content']);
                    
                    if (strpos($note_data['comment_content'], 'PIX PagHiper' . ' — ') === false) {
                        $note_data['comment_content'] = 'PIX PagHiper' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }
        return $note_data;
    }

    public function admin_options()
    {
        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixPagHiperAdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_paghiper_settings_nonce'),
                'ajax_url' => admin_url('admin-ajax.php'),
            )
        );

        wc_get_template(
            'pixForWoocommercePaymentAdminFields.php',
            array(
                'form_fields'  => $this->form_fields,
                'method_title' => $this->get_method_title(),
                'gateway'      => $this,
            ),
            '',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    public function lkn_pix_for_woocommerce_paghiper_save_settings()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_paghiper_settings_nonce');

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

        update_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings', $settings);
        wp_send_json_success(['message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')]);
    }

    public function process_admin_options()
    {
        if (wp_doing_ajax()) {
            return;
        }
        parent::process_admin_options();
    }

    public function checkoutScripts(): void
    {
        if (is_admin() || (!is_checkout() && !is_order_received_page())) {
            return;
        }

        wp_enqueue_script(
            'lkn-pix-for-woocommerce-paghiper-external-fields',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePagHiperExternalFields.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );
        wp_enqueue_style('lknPaymentPixForWoocommercePixPagHiperCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixPagHiper.css', array(), '1.0.0', 'all');
        wp_enqueue_style('lknPaymentPixForWoocommercePixPagHiperCssFields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');

        wp_enqueue_script('LknPaymentPixForWoocommerceFixInfiniteLoading-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceFixInfiniteLoading.js', array(), '1.0.0', true);
        wp_enqueue_script('LknPaymentPixForWoocommercePixPagHiper-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixPagHiper.js', array(), '1.0.0', true);
        wp_localize_script('LknPaymentPixForWoocommercePixPagHiper', 'phpVariables', array(
            'copiedText' => __('Copied!', 'payment-gateway-pix-for-woocommerce'),
        ));
    }
}
