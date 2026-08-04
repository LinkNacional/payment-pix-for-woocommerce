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
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title = 'Cielo Pix';
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Cielo Pix', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enables and configures payments with  Cielo Pix', 'payment-gateway-pix-for-woocommerce');

        // Enable refunds
        $this->supports = array(
            'products',
            'refunds'
        );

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

        // Hook para substituir ID do gateway pelo título nas notas
        add_filter('woocommerce_new_order_note_data', array($this, 'add_gateway_name_to_notes'), 10, 2);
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
        $old_settings = get_option('woocommerce_' . $this->id . '_settings', array());
        $old_hidde = isset($old_settings['hidde_paid_pix']) ? $old_settings['hidde_paid_pix'] : 'yes';

        $this->form_fields = array(
            'general' => array(
                'title' => esc_attr__('General', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'title',
            ),
            'enabled' => array(
                'title'   => esc_attr__('Enable/Disable', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Enable this option to allow customers to pay with Pix.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Enable Cielo Pix payment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Enable or disable Pix in your store. For more options, use the <a target="_blank" href="https://br.wordpress.org/plugins/lkn-wc-gateway-cielo/">Cielo Plugin</a>', 'payment-gateway-pix-for-woocommerce'),
                'type'        =>   'checkbox',
                'label'       => __('Allows payment with Pix', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable or disable Pix payment in your store.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => 'no',
                'desc_tip'    => __('Select this option to enable Pix payment method.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title' => array(
                'title'       => __('Title', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('This field controls the title the user sees during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'text',
                'default'     => __('Pix Cielo', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment at checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => __('Description', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Enter the description that will be displayed to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Checkout Description', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'default'     => __('Pay for your purchase with Pix using Cielo.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Description displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'env' => array(
                'title'       => __('Environment', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Select the environment for Pix integration.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Environment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Choose between test or production environment.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    'production' => __('Production', 'payment-gateway-pix-for-woocommerce'),
                    'sandbox'    => __('Development', 'payment-gateway-pix-for-woocommerce'),
                ),
                'default'     => 'production',
                'input_description' => esc_attr__('Select the environment for Pix API requests.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'merchant_id' => array(
                'title'       => __('Credentials', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Enter your credentials.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Merchant Id', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Enter your Cielo API 3.0 Merchant ID.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'password',
                'input_description' => esc_attr__('Cielo credential.', 'payment-gateway-pix-for-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required',
                ),
            ),
            'merchant_key' => array(
                'title'       => __('Credentials', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Enter your credentials.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Merchant Key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Enter your Cielo API 3.0 Merchant Key.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'password',
                'input_description' => esc_attr__('Cielo credential.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'merchant_id',
                'custom_attributes' => array(
                    'required' => 'required',
                ),
            ),
            'payment_complete_status' => array(
                'title'       => esc_attr__('Completed Payment Status', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Choose the status that will be automatically assigned after payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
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
                'input_description' => esc_attr__('Defines the status that WooCommerce should assign to the order after a successful payment using this gateway.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'show_button' => array(
                'title' => esc_attr__('Enable Pix button at checkout', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to display the Pix payment button on the checkout page for customers.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Generate PIX Button', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Display Pix payment button for customers.', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'default' => 'no',
                'label' => __('Display Pix payment button during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Displays the "Finish and Generate PIX" button at checkout.', 'payment-gateway-pix-for-woocommerce'),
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
                'title'       => __('Debug', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to log Pix payment events for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Debug Mode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'checkbox',
                /* translators: %1$s: debug logs text, %2$s: logs URL, %3$s: view logs text */
                'label'       => sprintf(
                    '%1$s. <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
                    __('Enable debug logging', 'payment-gateway-pix-for-woocommerce'),
                    admin_url('admin.php?page=wc-status&tab=logs'),
                    __('Ver logs', 'payment-gateway-pix-for-woocommerce')
                ),
                'default'     => 'no',
                'input_description' => esc_attr__('Enables log recording to help with troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'show_order_logs' => array(
                'title'       => __('Show Order Logs', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable to help monitor and troubleshoot transactions.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Enable Order Logs', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Displays log records associated with the order for analysis.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'checkbox',
                'label'       => __('Enable viewing transaction logs on the order page.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => 'no',
                'input_description' => esc_attr__('Allows the administrator to view transaction logs directly on the order page.', 'payment-gateway-pix-for-woocommerce'),

            ),
            'clear_order_records' => array(
                'title'       => __('Clear Order Logs', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Use with caution, as this action is irreversible.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Clear Order Logs', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Clicking will clear all Cielo Pix order logs', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'button',
                'id'          => 'validateLicense',
                'label' => __('Clear Order Logs', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Clears all logs stored on order pages to free up space or reset data.', 'payment-gateway-pix-for-woocommerce'),
            )
        );
    }

    public function payment_fields()
    {
        $settings = get_option('woocommerce_lkn_cielo_pix_for_woocommerce_settings', []);
        $show_button = isset($settings['show_button']) ? $settings['show_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixCielo.php',
            array(
                'show_button' => $show_button,
                'description' => $this->get_option('description'),
            ),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    public function checkoutScripts(): void
    {
        if (is_admin() || (!is_checkout() && !is_order_received_page())) {
            return;
        }

        wp_enqueue_script(
            'lkn-pix-for-woocommerce-cielo-external-fields',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceCieloExternalFields.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_style('lknPaymentPixForWoocommercePixCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');

        wp_enqueue_style('lkn-pix-for-woocommerce-cielo-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixCielo.css', array(), '1.0.0', 'all');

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

            $order->update_status('pending', __('Awaiting PIX payment', 'payment-gateway-pix-for-woocommerce'));
            $order->add_order_note(
                sprintf(
                    '[%s] %s - %s: %s - %s: %s',
                    $this->id,
                    __('PIX created successfully', 'payment-gateway-pix-for-woocommerce'),
                    __('PaymentId', 'payment-gateway-pix-for-woocommerce'),
                    $response['response']['paymentId'],
                    __('Amount', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($order->get_total())
                )
            );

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
            // Check if Pix should be hidden for selected order statuses
            $settings = get_option('woocommerce_lkn_cielo_pix_for_woocommerce_settings', array());
            $hidde_paid_pix = isset($settings['hidde_paid_pix_statuses']) ? $settings['hidde_paid_pix_statuses'] : array();
            if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $hidde_paid_pix)) {
                return;
            }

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
            $weights = array(5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
            for ($i = 0; $i < 12; $i++) {
                $val = ord($cpfCnpj[$i]) - 48;
                $sum += $val * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            $weights = array(6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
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

    public function lkn_cielo_pix_save_settings()
    {
        check_ajax_referer('lkn_pix_for_woocommerce_cielo_pix_settings_nonce');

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
                    
                    if (strpos($note_data['comment_content'], 'PIX Cielo' . ' — ') === false) {
                        $note_data['comment_content'] = 'PIX Cielo' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }
        return $note_data;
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

    /**
     * Process refund via Cielo void API.
     *
     * Calls PUT /1/sales/{PaymentId}/void to cancel the PIX transaction.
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

        $paymentId = $order->get_meta('_pix_wc_cielo_qrcode_payment_id');
        if (empty($paymentId)) {
            return new \WP_Error('missing_payment_id', __('No Cielo PaymentId found for this order. The payment may not have been processed via Cielo.', 'payment-gateway-pix-for-woocommerce'));
        }

        $result = LknPaymentPixForWoocommercePixCieloRequest::void_payment($paymentId, $amount);

        if (! $result['success']) {
            if ($this->debug === 'yes' && $this->log) {
                $this->log->log('error', 'pix-cielo-for-woocommerce', array(
                    'message' => 'Refund failed',
                    'order_id' => $order_id,
                    'paymentId' => $paymentId,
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
                __('PIX refund processed via Cielo', 'payment-gateway-pix-for-woocommerce'),
                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                number_format($amount, 2, ',', '.'),
                __('PaymentId', 'payment-gateway-pix-for-woocommerce'),
                $paymentId
            )
        );

        if ($this->debug === 'yes' && isset($this->log)) {
            $this->log->log('info', 'pix-cielo-for-woocommerce', array(
                'message' => 'Refund processed',
                'order_id' => $order_id,
                'paymentId' => $paymentId,
                'amount' => $amount
            ));
        }

        return true;
    }
}
