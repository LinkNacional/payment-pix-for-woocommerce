<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use Exception;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixCieloRequest;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixCielo extends WC_Payment_Gateway
{

    public static $request;
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = 'lkn_cielo_pix_for_woocommerce';
        $this->title = 'Cielo Pix';
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Cielo Pix', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enables and configures payments with  Cielo Pix', 'payment-gateway-pix-for-woocommerce');

        self::$request = new LknPaymentPixForWoocommercePixCieloRequest();

        // Define os campos de configuração do método de pagamento
        $this->init_form_fields();
        $this->init_settings();

        // Define as configurações do método de pagamento
        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('wp_ajax_lkn_pix_for_woocommerce_cielo_pix_save_settings', array($this, 'lkn_cielo_pix_save_settings'));
    }

    public function admin_options()
    {
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        // SECURITY: Generate nonces securely for admin scripts  
        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixCieloAdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_cielo_pix_settings_nonce'),
                'ajax_url' => admin_url('admin-ajax.php')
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
        // Carregar JavaScript para as configurações administrativas
        wp_enqueue_script(
            'lkn-cielo-admin-settings',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Admin/js/PaymentPixForWoocommerceAdminCielo.js',
            array('jquery'),
            '1.0.0',
            true
        );

        wp_localize_script('lkn-cielo-admin-settings', 'cieloPixData', array(
            'gateway_id' => $this->id
        ));

        // Chamar o método pai para mostrar as opções
    }

    public function init_form_fields()
    {
        $this->form_fields = array(
            'general' => array(
                'title' => esc_attr__('General', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'title',
            ),
            'enabled' => array(
                'title'   => esc_attr__('Enable/Disable', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Ative esta opção para permitir que os clientes paguem com Pix.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Ativar pagamento com Cielo Pix', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Ative ou desative o Pix na sua loja. Para mais opções, use o <a target="_blank" href="https://br.wordpress.org/plugins/lkn-wc-gateway-cielo/">Plugin Cielo</a>', 'payment-gateway-pix-for-woocommerce'),
                'type'        =>   'checkbox',
                'label'       => __('Permite pagamento com Pix', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Ative ou desative o pagamento via Pix na sua loja.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => 'no',
                'desc_tip'    => __('Select this option to enable Pix payment method.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title' => array(
                'title'       => __('Title', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Este campo controla o título que o usuário vê durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Título no Checkout', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Exibido aos clientes durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'text',
                'default'     => __('Pix Cielo', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Defina o título para o pagamento com Pix no checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => __('Descrição', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Insira a descrição que será exibida ao usuário durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Descrição no Checkout', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Exibido aos clientes durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'default'     => __('Pague sua compra com Pix usando a Cielo.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Descrição exibida aos clientes durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'env' => array(
                'title'       => __('Ambiente', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Selecione o ambiente para a integração do Pix.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Ambiente', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Selecione entre o ambiente de teste ou de produção.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    'production' => __('Production', 'payment-gateway-pix-for-woocommerce'),
                    'sandbox'    => __('Development', 'payment-gateway-pix-for-woocommerce'),
                ),
                'default'     => 'production',
                'input_description' => esc_attr__('Selecione o ambiente para as requisições da API do Pix.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'merchant_id' => array(
                'title'       => __('Credenciais', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Insira suas credenciais.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Merchant Id', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Insira seu Merchant ID da Cielo API 3.0.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'password',
                'input_description' => esc_attr__('Credencial da cielo.', 'payment-gateway-pix-for-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required',
                ),
            ),
            'merchant_key' => array(
                'title'       => __('Credenciais', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Insira suas credenciais.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Merchant Key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Insira sua Merchant Key da Cielo API 3.0.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'password',
                'input_description' => esc_attr__('Credencial da cielo.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'merchant_id',
                'custom_attributes' => array(
                    'required' => 'required',
                ),
            ),
            'payment_complete_status' => array(
                'title'       => esc_attr__('Status do Pagamento Concluído', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Escolha o status que será atribuído automaticamente após a confirmação do pagamento.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Status do Pagamento Concluído', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Define automaticamente o status do pedido após pagamento.', 'payment-gateway-pix-for-woocommerce'),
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
                'input_description' => esc_attr__('Define o status que o WooCommerce deve atribuir ao pedido após um pagamento bem-sucedido usando este gateway.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'show_button' => array(
                'title' => esc_attr__('Ativar botão do Pix no checkout', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Ative esta opção para exibir o botão de pagamento com Pix na página de checkout para os clientes.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Botão Gerar PIX', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Exibir botão de pagamento com Pix para os clientes.', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'default' => 'no',
                'label' => __('Exibir botão de pagamento com Pix durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Exibe o botão "Finalizar e Gerar PIX" no checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'developer' => array(
                'title' => esc_attr__('Developer', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'title',
            ),
            'debug' => array(
                'title'       => __('Depuração', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Ative esta opção para registrar eventos de pagamento Pix para solução de problemas.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Modo de Depuração', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Ativar logs de depuração para solução de problemas.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'checkbox',
                /* translators: %1$s: debug logs text, %2$s: logs URL, %3$s: view logs text */
                'label'       => sprintf(
                    '%1$s. <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
                    __('Habilitar registros de depuração', 'payment-gateway-pix-for-woocommerce'),
                    admin_url('admin.php?page=wc-status&tab=logs'),
                    __('Ver logs', 'payment-gateway-pix-for-woocommerce')
                ),
                'default'     => 'no',
                'input_description' => esc_attr__('Ativa o registro de logs para ajudar na solução de problemas.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'show_order_logs' => array(
                'title'       => __('Exibir Logs do Pedido', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Ative para ajudar no monitoramento e na resolução de problemas com transações.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Ativar Logs do pedido', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Exibe registros de log associados ao pedido para análise.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Ativar a visualização de logs de transação na página do pedido.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => 'no',
                'input_description' => esc_attr__('Permite que o administrador visualize os logs de transação diretamente na página do pedido.', 'payment-gateway-pix-for-woocommerce'),

            ),
            'clear_order_records' => array(
                'title'       => __('Limpar Logs do Pedido', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Use com cautela, pois esta ação é irreversível.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Limpar Logs do Pedido', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Ao clicar, vai limpar todos os logs de pedidos Cielo Pix', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'button',
                'id'          => 'validateLicense',
                'label' => __('Limpar Logs do Pedido', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Limpa todos os logs armazenados nas páginas de pedido para liberar espaço ou redefinir dados.', 'payment-gateway-pix-for-woocommerce'),
            )
        );
    }

    public function payment_fields()
    {
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', []);
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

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

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixCielo.php',
            array(
                'generate_pix_button' => $generate_pix_button,
                'use_external_cpf_field' => $use_external_cpf_field,
                'external_cpf_source' => $external_cpf_source,
                'description' => $this->get_option('description'),
            ),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );

        // Enqueue external fields handler if needed
        if ($use_external_cpf_field) {
            wp_enqueue_script(
                'lkn-pix-for-woocommerce-cielo-external-fields',
                PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceCieloExternalFields.js',
                array('jquery'),
                PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
                true
            );
            
            // Pass configuration to JavaScript
            wp_localize_script(
                'lkn-pix-for-woocommerce-cielo-external-fields',
                'pixCieloExternalFieldsConfig',
                array(
                    'use_external_cpf_field' => $use_external_cpf_field,
                    'external_cpf_source' => $external_cpf_source,
                )
            );
        }

        wp_enqueue_style('lknPaymentPixForWoocommercePixCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');

        wp_enqueue_script('lknPaymentPixForWoocommercePixJs', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixCieloShortcode.js', array(), '1.0.0', false);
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

            // Priority chain logic for CPF/CNPJ fields
            $billing_document = '';
            
            if (!empty($_POST['pix_cielo_for_woo_billing_cpf_cnpj'])) {
                // 1ª prioridade: Campo personalizado do PIX Cielo
                $billing_document = sanitize_text_field(wp_unslash($_POST['pix_cielo_for_woo_billing_cpf_cnpj']));
            } elseif (!empty($_POST['billing_cpf'])) {
                // 2ª prioridade: Campo universal billing_cpf
                $billing_document = sanitize_text_field(wp_unslash($_POST['billing_cpf']));
            } elseif (!empty($_POST['billing_cnpj'])) {
                // 3ª prioridade: Campo billing_cnpj (fallback)
                $billing_document = sanitize_text_field(wp_unslash($_POST['billing_cnpj']));
            }

            $billing_document_clean = preg_replace('/[^0-9]/', '', $billing_document);

            $billingCpfCpnj = array(
                'Identity' => $billing_document_clean,
                'IdentityType' => strlen($billing_document_clean) === 11 ? 'CPF' : 'CNPJ'
            );

            if ('' === $billingCpfCpnj['Identity'] || ! $this->validateCpfCnpj($billingCpfCpnj['Identity'])) {
                throw new Exception(__('Please enter a valid CPF or CNPJ.', 'payment-gateway-pix-for-woocommerce'));
            }
            $amount = number_format((float) $order->get_total(), 2, '.', '');

            if (! $amount) {
                throw new Exception('Não foi possivel recuperar o valor da compra!', 1);
            }

            $response = self::$request->pix_request($fullName, $amount, $billingCpfCpnj, $this, $order);

            if (isset($response['success']) && $response['success'] === false) {
                throw new Exception(json_encode($response['response']), 1);
            }
            if (! is_array($response) && ! is_object($response)) {
                throw new Exception(json_encode($response), 1);
            }
            if (! $response['response']) {
                throw new Exception('Erro na Requisição. Tente novamente!', 1);
            }
            if (! wp_next_scheduled('lkn_schedule_check_cielo_pix_payment_hook', array($response["response"]["paymentId"], $order_id))) {
                wp_schedule_event(time(), "every_minute", 'lkn_schedule_check_cielo_pix_payment_hook', array($response["response"]["paymentId"], $order_id));
            }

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
            $this->log->log('error', 'PIX Payment failed ', array('source' => 'payment-gateway-pix-for-woocommerce'));
            $this->add_notice_once(__('PIX Payment Failed', 'payment-gateway-pix-for-woocommerce'), 'error');
            throw new Exception(esc_attr(__('PIX Payment Failed', 'payment-gateway-pix-for-woocommerce')));
        }
    }

    public static function showPix($order_id): void
    {
        $order = wc_get_order($order_id);
        $paymentMethod = $order->get_payment_method();

        if ('lkn_cielo_pix_for_woocommerce' === $paymentMethod && $order->get_total() > 0) {
            $paymentId = $order->get_meta('_pix_wc_cielo_qrcode_payment_id');
            $bas64Image = $order->get_meta('_pix_wc_cielo_qrcode_image');
            $pixString = $order->get_meta('_pix_wc_cielo_qrcode_string');
            
            // Usar o template atualizado da Cielo
            wc_get_template('pixForWoocommercePaymentQRCodePixCielo.php', array(
                'paymentId' => $paymentId,
                'pixString' => $pixString,
                'base64Image' => $bas64Image,
                'currencyTxt' => wc_price($order->get_total()),
                'donationId' => $order->get_id(),
                'dueDateMsg' => '' // Pode adicionar data se necessário
            ), 'woocommerce/pix/', plugin_dir_path(__FILE__) . 'templates/');

            // Usar o CSS específico da Cielo
            wp_enqueue_style('lkn-pix-for-woocommerce-cielo-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixCielo.css', array(), '1.0.0', 'all');

            // Usar o JavaScript específico da Cielo
            wp_enqueue_script('lkn-pix-for-woocommerce-cielo-script', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixCielo.js', array('jquery'), '1.0.0', false);
            
            // Criar URL da API para verificação
            $api_url = get_rest_url(null, 'pixforwoo/verify_cielo_pix_status');
            
            wp_localize_script('lkn-pix-for-woocommerce-cielo-script', 'phpVarsPixCielo', array(
                'nextVerify'        => __('Next verification in (Number of attempts:', 'payment-gateway-pix-for-woocommerce'),
                'successPayment'    => __('Payment confirmed!', 'payment-gateway-pix-for-woocommerce'),
                'pixButton'         => __('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce'),
                'copy'              => __('COPY', 'payment-gateway-pix-for-woocommerce'),
                'copied'            => __('COPIED!', 'payment-gateway-pix-for-woocommerce'),
                'shareTitle'        => __('Share PIX code', 'payment-gateway-pix-for-woocommerce'),
                'shareError'        => __('Your browser does not support sharing.', 'payment-gateway-pix-for-woocommerce'),
                'expiredPayment'    => __('PIX expired, please generate a new order.', 'payment-gateway-pix-for-woocommerce'),
                'expiredPaymentDate' => __('Pix expired at:', 'payment-gateway-pix-for-woocommerce'),
                'apiUrl'            => $api_url,
                'copiedText'        => __('Copied!', 'payment-gateway-pix-for-woocommerce'),
                'currentTheme'      => wp_get_theme()->get('Name') ?? ''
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

    public function lkn_cielo_pix_save_settings()
    {
        check_ajax_referer('lkn_pix_for_woocommerce_cielo_pix_settings_nonce');

        // The $_POST['settings'] value is sanitized right after decoding below.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $settings = isset($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : [];

        foreach ($settings as $key => $value) {
            if (is_string($value)) {
                $settings[$key] = sanitize_text_field($value);
            }
        }

        if (!is_array($settings)) {
            wp_send_json_error(['message' => __('Invalid settings data', 'payment-gateway-pix-for-woocommerce')]);
        }

        update_option('woocommerce_lkn_cielo_pix_for_woocommerce_settings', $settings);
        wp_send_json_success(['message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')]);
    }

    public function process_admin_options()
    {
        if (wp_doing_ajax()) {
            return;
        }
        parent::process_admin_options();
    }

    private function add_notice_once($message, $type): void
    {
        if (! wc_has_notice($message, $type)) {
            wc_add_notice($message, $type);
        }
    }

    public function add_error($message): void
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
}
