<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use Exception;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixCieloRequest;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixCielo extends WC_Payment_Gateway{
    
    public static $request;
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = 'lkn_cielo_pix_for_woocommerce';
        $this->title = 'Cielo Pix';
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Cielo Pix', 'gateway-de-pagamento-pix-para-woocommerce');
        $this->method_description = esc_attr__('Enables and configures payments with  Cielo Pix', 'gateway-de-pagamento-pix-para-woocommerce');

        self::$request = new LknPaymentPixForWoocommercePixCieloRequest();

        // Define os campos de configuração do método de pagamento
        $this->init_form_fields();
        $this->init_settings();

        // Define as configurações do método de pagamento
        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
    }

    public function init_form_fields()
    {
        $this->form_fields = array(
            'general' => array(
                'title' => esc_attr__('General', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'title',
            ),
            'enabled' => array(
                'title'       => __('Enable/Disable', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Enable Pix Payments', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default'     => 'no',
                'description' => __('Enable this option to allow Pix payments at checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Select this option to enable Pix payment method.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Enable this option to allow Pix payments at checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'title' => array(
                'title'       => __('Title', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'text',
                'default'     => __('Pix', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => __('This controls the title which the user sees during checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Displayed name for this payment method at checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required',
                    'data-title-description' => __('Displayed name for this payment method at checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'description' => array(
                'title'       => __('Description', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'textarea',
                'default'     => __('After the purchase is completed, the PIX will be generated and made available for payment!', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => __('Payment method description that the customer will see on your checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Additional info shown next to the payment method.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required',
                    'data-title-description' => __('Additional info shown next to the payment method.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'env' => array(
                'title'       => __('Environment', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    'production' => __('Production', 'gateway-de-pagamento-pix-para-woocommerce'),
                    'sandbox'    => __('Development', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
                'default'     => 'production',
                'desc_tip'    => __('Choose "Production" for live payments or "Development" for sandbox testing.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Select the Cielo API 3.0 environment.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'merchant_id' => array(
                'title'       => __('Merchant Id', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'password',
                'description' => __('Cielo credentials.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Enter your Merchant ID from Cielo API 3.0.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required',
                    'data-title-description' => __('Enter your Merchant ID from Cielo API 3.0.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'merchant_key' => array(
                'title'       => __('Merchant Key', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'password',
                'description' => __('Cielo credentials.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Enter your Merchant Key from Cielo API 3.0.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required',
                    'data-title-description' => __('Enter your Merchant Key from Cielo API 3.0.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'payment_complete_status' => array(
                'title'       => esc_attr__('Payment Complete Status', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    'processing' => _x('Processing', 'Order status', 'woocommerce'),
                    'on-hold'    => _x('On hold', 'Order status', 'woocommerce'),
                    'completed'  => _x('Completed', 'Order status', 'woocommerce'),
                ),
                'default'     => 'processing',
                'description' => esc_attr__('Opção para definir automaticamente o status do pedido após confirmação do pagamento por este gateway.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => esc_attr__('Escolha o status que será atribuído automaticamente após a confirmação do pagamento.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Define automaticamente o status do pedido após pagamento.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'pix_layout' => array(
                'title'       => __('PIX Layout', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'select',
                'default'     => 'standard',
                'options'     => array(
                    'standard' => __('Standard', 'gateway-de-pagamento-pix-para-woocommerce'),
                    'new'      => __('New', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
                'description' => __('Selecione o layout do PIX que o cliente verá no checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Escolha entre o layout padrão ou o novo layout para o PIX.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Layout do PIX mostrado para o cliente no checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'layout_location' => array(
                'title'       => __('Layout Location', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'select',
                'default'     => 'bottom',
                'options'     => array(
                    'top'    => __('Top', 'gateway-de-pagamento-pix-para-woocommerce'),
                    'bottom' => __('Bottom', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
                'description' => __('Selecione a posição onde o layout PIX será exibido na página de checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Defina se o layout PIX aparece no topo ou rodapé do checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Posição do layout PIX na página de checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
            'show_button' => array(
                'title' => esc_attr__('Botão Gerar PIX', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'checkbox',
                'desc_tip' => esc_attr__('Exibe o botão "Finalizar e Gerar PIX" no checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'description' => esc_attr__('Exibe o botão "Finalizar e Gerar PIX" no checkout.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default' => 'no',
                'custom_attributes' => array(
                    'data-title-description' => __('Exibe um botão adicional para gerar o PIX', 'gateway-de-pagamento-pix-para-woocommerce'),
                    'disabled' => 'disabled',
                ),

            ),
            'developer' => array(
                'title' => esc_attr__('Developer', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type' => 'title',
            ),
            'debug' => array(
                'title'       => __('Debug', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'checkbox',
                'label'       => sprintf(
                    '%1$s. <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
                    __('Enable log capture for payments', 'gateway-de-pagamento-pix-para-woocommerce'),
                    admin_url('admin.php?page=wc-status&tab=logs'),
                    __('View logs', 'gateway-de-pagamento-pix-para-woocommerce')
                ),
                'default'     => 'no',
                'description' => __('Enable capturing logs for payments made via Cielo.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Save changes to enable detailed logging for debugging.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Enables log recording to help with analysis and troubleshooting.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            ),
        );

        if ($this->get_option('debug') == 'yes') {
            $this->form_fields['show_order_logs'] = array(
                'title'       => __('Show Order Logs', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Enable viewing transaction logs within the order page.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'default'     => 'no',
                'description' => __('Allows the administrator to view transaction logs directly on the order page.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Enable to help monitor and troubleshoot transaction issues.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Displays log entries associated with the order for analysis.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            );

            $this->form_fields['clear_order_records'] = array(
                'title'       => __('Clear Order Logs', 'gateway-de-pagamento-pix-para-woocommerce'),
                'type'        => 'button',
                'id'          => 'validateLicense',
                'class'       => 'woocommerce-save-button components-button is-primary',
                'description' => __('Clears all logs stored on order pages to free up space or reset data.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'desc_tip'    => __('Use with caution, as this action is irreversible.', 'gateway-de-pagamento-pix-para-woocommerce'),
                'custom_attributes' => array(
                    'data-title-description' => __('Button to permanently remove all logs related to orders.', 'gateway-de-pagamento-pix-para-woocommerce'),
                ),
            );
        }
    }

    public function payment_fields()
    {
        /*wc_get_template(
            '/pixForWoocommercePaymentFields.php',
            array(),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );*/
        $template_path = plugin_dir_path(__FILE__) . 'templates/pixForWoocommercePaymentFieldsPixCielo.php';
    
    if (file_exists($template_path)) {
        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixCielo.php',
            array(),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    } else {
        // Fallback: mostra descrição simples se template não existir
        if ($this->description) {
            echo '<p>' . wp_kses_post($this->description) . '</p>';
        }
        echo '<div id="lkn-cielo-pix-payment-fields">
                <p>' . __('PIX payment will be generated after order confirmation.', 'gateway-de-pagamento-pix-para-woocommerce') . '</p>
              </div>';
    }
        wp_enqueue_style('lknPaymentPixForWoocommercePixCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');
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

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        $first_name = $order->get_billing_first_name();
        $last_name = $order->get_billing_last_name();
        $paymentComplete = true;
        try {
            $firstName = sanitize_text_field($first_name);
            $lastName = sanitize_text_field($last_name);
            $currency = (string) $order->get_currency();

            $fullName = $firstName . ' ' . $lastName;
            if (empty($fullName)) {
                throw new Exception('Nome não informado');
            }
            if (isset($_POST['billing_cpf']) && '' === $_POST['billing_cpf']) {
                $_POST['billing_cpf'] = isset($_POST['billing_cnpj']) ? sanitize_text_field(wp_unslash($_POST['billing_cnpj'])) : '';
            }

            $billingCpfCpnj = array(
                'Identity' => isset($_POST['billing_cpf']) ? sanitize_text_field(wp_unslash($_POST['billing_cpf'])) : '',
                'IdentityType' => isset($_POST['billing_cpf']) && strlen(sanitize_text_field(wp_unslash($_POST['billing_cpf']))) === 14 ? 'CPF' : 'CNPJ'
            );
            if ('' === $billingCpfCpnj['Identity'] || ! $this->validateCpfCnpj($billingCpfCpnj['Identity'])) {
                throw new Exception(__('Please enter a valid CPF or CNPJ.', 'gateway-de-pagamento-pix-para-woocommerce'));
            }
            $amount = number_format((float) $order->get_total(), 2, '.', '');

            if (! $amount) {
                throw new Exception('Não foi possivel recuperar o valor da compra!', 1);
            }

            $response = self::$request->pix_request($fullName, $amount, $billingCpfCpnj, $this, $order);

            if (isset($response['sucess']) && $response['sucess'] === false) {
                throw new Exception(json_encode($response['response']), 1);
            }
            if (! is_array($response) && ! is_object($response)) {
                throw new Exception(json_encode($response), 1);
            }
            if (! $response['response']) {
                throw new Exception('Erro na Requisição. Tente novamente!', 1);
            }
            error_log('passou pelos if');
            /*if (! wp_next_scheduled('lkn_schedule_check_free_pix_payment_hook', array($response["response"]["paymentId"], $order_id))) {
                wp_schedule_event(time(), "every_minute", 'lkn_schedule_check_free_pix_payment_hook', array($response["response"]["paymentId"], $order_id));
            }*/

            $order->update_meta_data('_pix_wc_cielo_qrcode_image', $response['response']['qrcodeImage']);
            $order->update_meta_data('_pix_wc_cielo_qrcode_string', $response['response']['qrcodeString']);
            $order->update_meta_data('_pix_wc_cielo_qrcode_payment_id', $response['response']['paymentId']);

            $order->save();

        } catch (\Throwable $th) {
            //throw $th;
            $paymentComplete = false;
            $this->add_error($th->getMessage());
        }

         if ($paymentComplete) {

            return array(
                'result' => 'success',
                'redirect' => $this->get_return_url($order)
            );
        } else {
            $this->log->log('error', 'PIX Payment failed: ' . var_export($response, true), array('source' => 'woocommerce-cielo-pix'));
            $this->add_notice_once(__('PIX Payment Failed', 'lkn-wc-gateway-cielo-pro'), 'error');
            throw new Exception(esc_attr(__('PIX Payment Failed', 'lkn-wc-gateway-cielo-pro')));
        }
    }

    public static function showPix($order_id): void
    {
        $order = wc_get_order($order_id);
        $paymentMethod = $order->get_payment_method();

        if ('lkn_cielo_pix_for_woocommerce' === $paymentMethod && $order->get_total() > 0) {
            $paymentId = $order->get_meta('pix_wc_cielo_qrcode_payment_id');
            $bas64Image = $order->get_meta('_pix_wc_cielo_qrcode_image');
            $pixString = $order->get_meta('_pix_wc_cielo_qrcode_string');
            wc_get_template('pixForWoocommercePaymentQRCodePixCielo.php', array(
                'paymentId' => $paymentId,
                'pixString' => $pixString,
                'base64Image' => $bas64Image
            ),'woocommerce/pix/',plugin_dir_path(__FILE__) . 'templates/');

           wp_enqueue_style('lkn-pix-for-woocommerce-cielo-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixCielo.css', array(), '1.0.0', 'all');

            wp_enqueue_script('lkn-pix-for-woocommerce-cielo-script', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixCielo.js', array(), '1.0.0', false);
            wp_localize_script('lkn-pix-for-woocommerce-cielo-script', 'phpVariables', array(
                'copiedText' => __('Copied!', 'lkn-wc-gateway-cielo'),
                'currentTheme' => wp_get_theme()->get('Name') ?? ''
            ));
        }
    }

    public function validateCpfCnpj($cpfCnpj)
    {
        // Remove caracteres especiais
        $cpfCnpj = preg_replace('/[^0-9]/', '', $cpfCnpj);

        // Verifica se é CPF
        if (strlen($cpfCnpj) === 11) {
            // Verifica se todos os dígitos são iguais
            if (preg_match('/(\d)\1{10}/', $cpfCnpj)) {
                return false;
            }

            // Calcula o primeiro dígito verificador
            $sum = 0;
            for ($i = 0; $i < 9; $i++) {
                $sum += (int) ($cpfCnpj[$i]) * (10 - $i);
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $sum += (int) ($cpfCnpj[$i]) * (11 - $i);
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Verifica se os dígitos verificadores estão corretos
            if ($cpfCnpj[9] == $digit1 && $cpfCnpj[10] == $digit2) {
                return true;
            } else {
                return false;
            }
        }
        // Verifica se é CNPJ
        elseif (strlen($cpfCnpj) === 14) {
            // Verifica se todos os dígitos são iguais
            if (preg_match('/(\d)\1{13}/', $cpfCnpj)) {
                return false;
            }

            // Calcula o primeiro dígito verificador
            $sum = 0;
            $weights = array(5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
            for ($i = 0; $i < 12; $i++) {
                $sum += (int) ($cpfCnpj[$i]) * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            $weights = array(6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
            for ($i = 0; $i < 13; $i++) {
                $sum += (int) ($cpfCnpj[$i]) * $weights[$i];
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

    public function process_admin_options()
    {
        parent::process_admin_options();
    }
    
}