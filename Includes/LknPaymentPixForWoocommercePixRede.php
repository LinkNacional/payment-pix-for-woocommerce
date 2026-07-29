<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use Exception;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixRedeRequest;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixRede extends WC_Payment_Gateway
{
    public static $request;
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = 'lkn_rede_pix_for_woocommerce';
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title = 'Rede Pix';
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Rede Pix', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enables and configures payments with  Rede Pix', 'payment-gateway-pix-for-woocommerce');

        self::$request = new LknPaymentPixForWoocommercePixRedeRequest();

        // Define os campos de configuração do método de pagamento
        $this->init_form_fields();
        $this->init_settings();

        // Define as configurações do método de pagamento
        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('wp_ajax_lkn_pix_for_woocommerce_rede_pix_save_settings', array($this, 'lkn_rede_pix_save_settings'));
    }

    public function admin_options()
    {
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        // SECURITY: Generate nonces securely for admin scripts  
        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixRedeAdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_rede_pix_settings_nonce'),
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
            'lkn-rede-admin-settings',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Admin/js/PaymentPixForWoocommerceAdminRede.js',
            array('jquery'),
            '1.0.0',
            true
        );

        wp_localize_script('lkn-rede-admin-settings', 'redePixData', array(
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
                'description' => __('Ative esta opção para permitir que os clientes paguem com Pix.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Ativar pagamento com Rede Pix', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Ative ou desative o Pix na sua loja. Para mais opções, use o <a target="_blank" href="https://br.wordpress.org/plugins/woo-rede/">Plugin Rede</a>', 'payment-gateway-pix-for-woocommerce'),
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
                'default'     => __('Pix Rede', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Defina o título para o pagamento com Pix no checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => __('Descrição', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Insira a descrição que será exibida ao usuário durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Descrição no Checkout', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Exibido aos clientes durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'default'     => __('Pague sua compra com Pix usando a Rede.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Descrição exibida aos clientes durante o checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'env' => array(
                'title'       => __('Ambiente', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Selecione o ambiente para a integração do Pix.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Ambiente', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Selecione entre o ambiente de teste ou de produção.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    'test' => esc_attr__('Tests', 'payment-gateway-pix-for-woocommerce'),
                    'production' => esc_attr__('Production', 'payment-gateway-pix-for-woocommerce'),
                ),
                'default'     => 'production',
                'input_description' => esc_attr__('Selecione o ambiente para as requisições da API do Pix.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'pv' => array(
                'title'       => __('Credenciais', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Insira suas credenciais.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Pv', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Insira seu Pv da Rede API.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'password',
                'input_description' => esc_attr__('Credencial da rede.', 'payment-gateway-pix-for-woocommerce'),
                'custom_attributes' => array(
                    'required' => 'required'
                ),
            ),
            'token' => array(
                'title'       => __('Credenciais', 'payment-gateway-pix-for-woocommerce'),
                'description' => __('Insira suas credenciais.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Token', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Insira seu Token da Rede API.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'password',
                'input_description' => esc_attr__('Credencial da rede.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pv',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
            ),
            'payment_complete_status' => array(
                'title'       => esc_attr__('Status do Pagamento Concluído', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Escolha o status que será atribuído automaticamente após a confirmação do pagamento.', 'payment-gateway-pix-for-woocommerce'),
                'block_title'       => __('Status do Pagamento Concluído', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => __('Define automaticamente o status do pedido após pagamento.', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'select',
                'options'     => array(
                    'processing' => _x('Processing', 'Order status', 'woocommerce'),
                    'on-hold'    => _x('On hold', 'Order status', 'woocommerce'),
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
                'block_sub_title' => __('Ao clicar, vai limpar todos os logs de pedidos Rede Pix', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'button',
                'id'          => 'validateLicense',
                'label' => __('Limpar Logs do Pedido', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Limpa todos os logs armazenados nas páginas de pedido para liberar espaço ou redefinir dados.', 'payment-gateway-pix-for-woocommerce'),
            )
        );
    }

    public function process_payment($orderId)
    {
        $order = wc_get_order($orderId);

        $valid = true;

        try {
            $pixInfos = array(
                'generated' => $order->get_meta('_wc_rede_pix_integration_transaction_pix_generated'),
                'amount' => $order->get_meta('_wc_rede_pix_integration_transaction_amount'),
            );
            $total = str_replace(".", "", $order->get_total());
            if (empty($pixInfos['generated']) || $total != $pixInfos['amount']) {
                $reference = $orderId;
                if ($total != $pixInfos['amount'] && !empty($pixInfos['amount'])) {
                    $reference = uniqid();
                }

                $reference = $reference . '-' . time();

                $pix = LknPaymentPixForWoocommercePixRedeRequest::getPixRede($order->get_total(), $this, $reference, $order);
                if ("25" == $pix['returnCode'] || "89" == $pix['returnCode']) {
                    throw new Exception(__('PV or Token is invalid!', 'payment-gateway-pix-for-woocommerce'));
                }
                if ("00" != $pix['returnCode']) {
                    if ('yes' == $this->debug) {
                        $this->log->log('info', $this->id, array(
                            'order' => array(
                                'requestResponse' => $pix,
                            ),
                        ));
                    }
                    throw new Exception(__('An error occurred while processing the payment.', 'payment-gateway-pix-for-woocommerce'));
                }

                $pixReference = $pix['reference'];
                $pixTid = $pix['tid'];
                $pixAmount = $pix['amount'];
                $pixQrCodeData = $pix['qrCodeResponse']['qrCodeData'];
                $pixQrCodeImage = $pix['qrCodeResponse']['qrCodeImage'];

                if (! wp_next_scheduled('lkn_schedule_check_rede_pix_payment_hook', array($pixTid, $orderId))) {
                    wp_schedule_event(time(), "every_minute", 'lkn_schedule_check_rede_pix_payment_hook', array($pixTid, $orderId));
                }

                $order->update_meta_data('_lkn_rede_pix_integration_transaction_reference', $pixReference);
                $order->update_meta_data('_lkn_rede_pix_integration_transaction_tid', $pixTid);
                $order->update_meta_data('_lkn_rede_pix_integration_transaction_amount', $pixAmount);
                $order->update_meta_data('_lkn_rede_pix_integration_transaction_pix_code', $pixQrCodeData);
                $order->update_meta_data('_lkn_rede_pix_integration_transaction_pix_generated', true);
                $order->update_meta_data('_lkn_rede_pix_integration_transaction_pix_qrcode_base64', $pixQrCodeImage);
                if ('yes' == $this->debug) {
                    $this->log->log('info', $this->id, array(
                        'order' => array(
                            'pixReference' => $pixReference,
                            'pixTid' => $pixTid,
                            'pixAmount' => $pixAmount,
                            'pixQrCodeData' => $pixQrCodeData,
                            'pixQrCodeImage' => $pixQrCodeImage,
                        ),
                    ));
                }
                $order->save();
            }
        } catch (Exception $e) {
            $this->add_error($e->getMessage());
            $valid = false;
        }

        if ($valid) {
            return array(
                'result' => 'success',
                'redirect' => $this->get_return_url($order),
            );
        } else {
            return array(
                'result' => 'fail',
                'redirect' => '',
            );
        }
    }

    public static function showPix($order_id): void
    {
        $order = wc_get_order($order_id);
        $paymentMethod = $order->get_payment_method();

        if ('lkn_rede_pix_for_woocommerce' === $paymentMethod && $order->get_total() > 0) {
            // Check if Pix should be hidden for selected order statuses
            $settings = get_option('woocommerce_lkn_rede_pix_for_woocommerce_settings', array());
            $hidde_paid_pix = isset($settings['hidde_paid_pix_statuses']) ? $settings['hidde_paid_pix_statuses'] : array();
            if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $hidde_paid_pix)) {
                return;
            }

            $paymentId = $order->get_meta('_lkn_rede_pix_integration_transaction_tid');
            $bas64Image = $order->get_meta('_lkn_rede_pix_integration_transaction_pix_qrcode_base64');
            $pixString = $order->get_meta('_lkn_rede_pix_integration_transaction_pix_code');
            
            // Usar o template correto da Rede
            wc_get_template('pixForWoocommercePaymentQRCodePixRede.php', array(
                'paymentId' => $paymentId,
                'pixString' => $pixString,
                'base64Image' => $bas64Image,
                'currencyTxt' => wc_price($order->get_total()),
                'donationId' => $order->get_id(),
                'dueDateMsg' => '' // Pode adicionar data de criação se necessário
            ), 'woocommerce/pix/', plugin_dir_path(__FILE__) . 'templates/');

            // Usar CSS específico da Rede
            wp_enqueue_style('lkn-pix-for-woocommerce-rede-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixRede.css', array(), '1.0.0', 'all');

            // Usar o JavaScript específico da Rede
            wp_enqueue_script('lkn-pix-for-woocommerce-rede-script', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixRede.js', array('jquery'), '1.0.0', false);
            
            // Criar URL da API para verificação
            $api_url = get_rest_url(null, 'pixforwoo/verify_rede_pix_status');
            
            wp_localize_script('lkn-pix-for-woocommerce-rede-script', 'phpVarsPixRede', array(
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

    public function payment_fields()
    {
        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixRede.php',
            array(
                'description' => $this->get_option('description'),
                'show_button' => $this->get_option('show_button'),
            ),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
        wp_enqueue_style('lknPaymentPixForWoocommerceRedePixCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixRedePaymentFields.css', array(), '1.0.0', 'all');
        wp_enqueue_style('lkn-pix-for-woocommerce-rede-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixRede.css', array(), '1.0.0', 'all');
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

    public function lkn_rede_pix_save_settings()
    {
        check_ajax_referer('lkn_pix_for_woocommerce_rede_pix_settings_nonce');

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

        update_option('woocommerce_lkn_rede_pix_for_woocommerce_settings', $settings);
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
