<?php
/**
 * Classe principal do gateway PIX Bradesco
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
 * Gateway PIX Bradesco para WooCommerce
 *
 * Implementa pagamento PIX através da API do Bradesco
 */
class LknPaymentPixForWoocommercePixBradesco extends WC_Payment_Gateway
{
    /**
     * Ambiente de integração (sandbox ou production)
     */
    public $environment;

    /**
     * Chave PIX do Bradesco 
     */
    public $pix_key;

    /**
     * Client ID da aplicação Bradesco
     */
    public $client_id;

    /**
     * Client Secret da aplicação Bradesco
     */
    public $client_secret;

    /**
     * Certificado PFX (base64)
     */
    public $certificate_pfx;

    /**
     * Senha do certificado PFX
     */
    public $certificate_password;

    /**
     * Tempo de expiração em minutos
     */
    public $expiry_minutes;

    /**
     * Gerar novo PIX após expiração
     */
    public $generate_new_pix_after_expiration;

    /**
     * Mostrar botão PIX
     */
    public $show_pix_button;

    /**
     * Habilitar debug
     */
    public $debug;

    /**
     * Logger instance
     */
    public $logger;

    /**
     * URL do webhook para receber notificações
     */
    public $webhook_url;

    /**
     * Construtor da classe
     */
    public function __construct()
    {
        $this->id = 'lkn_pix_bradesco';
        $this->icon = '';
        $this->has_fields = true;
        $this->method_title = __('PIX Bradesco', 'payment-pix-for-woocommerce');
        $this->method_description = __('Pagamento via PIX através da API do Bradesco', 'payment-pix-for-woocommerce');

        // Habilita refunds
        $this->supports = array(
            'products'
        );

        // Carrega configurações
        $this->init_form_fields();
        $this->init_settings();

        // Definir propriedades
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled = $this->get_option('enabled');
        $this->environment = $this->get_option('environment', 'sandbox');
        $this->pix_key = $this->get_option('pix_key');
        $this->client_id = $this->get_option('client_id');
        $this->client_secret = $this->get_option('client_secret');
        $this->certificate_pfx = $this->get_option('certificate_pfx');
        $this->certificate_password = $this->get_option('certificate_password');
        $this->expiry_minutes = $this->get_option('expiry_minutes', 30);
        $this->generate_new_pix_after_expiration = $this->get_option('generate_new_pix_after_expiration', 'no');
        $this->show_pix_button = $this->get_option('show_pix_button', 'yes');
        $this->debug = 'yes' === $this->get_option('debug', 'no');
        
        // Definir URL do webhook dinamicamente
        $this->webhook_url = get_rest_url(null, 'pixforwoo/bradesco_pix_webhook');

        // Inicializar logger
        if ($this->debug) {
            $this->logger = wc_get_logger();
        }

        // Hooks
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('wp_enqueue_scripts', array($this, 'payment_scripts'));
        add_action('woocommerce_thankyou_' . $this->id, array($this, 'thankyou_page'));

        // AJAX hooks para admin
        add_action('wp_ajax_pixforwoo_test_bradesco_integration', array($this, 'test_integration_callback'));
        add_action('wp_ajax_pixforwoo_register_bradesco_webhook', array($this, 'register_webhook_callback'));
    }

    /**
     * Configurações dos campos do gateway no admin
     */
    public function init_form_fields()
    {
        $this->form_fields = array(
            'title_general' => array(
                'title' => __('Configurações Gerais', 'payment-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'enabled' => array(
                'title' => __('Habilitar/Desabilitar', 'payment-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Habilitar PIX Bradesco', 'payment-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => __('Ativar Gateway PIX Bradesco', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Habilite ou desabilite o PIX Bradesco na sua loja.', 'payment-pix-for-woocommerce'),
            ),
            'title' => array(
                'title' => __('Título', 'payment-pix-for-woocommerce'),
                'type' => 'text',
                'description' => __('Título que o usuário vê durante o checkout.', 'payment-pix-for-woocommerce'),
                'default' => __('PIX Bradesco', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Título do Checkout', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Nome exibido para o cliente durante o checkout.', 'payment-pix-for-woocommerce'),
            ),
            'description' => array(
                'title' => __('Descrição', 'payment-pix-for-woocommerce'),
                'type' => 'textarea',
                'description' => __('Descrição que o usuário vê durante o checkout.', 'payment-pix-for-woocommerce'),
                'default' => __('Pague com PIX através do Bradesco de forma rápida e segura.', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Descrição do Checkout', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Texto explicativo mostrado ao cliente.', 'payment-pix-for-woocommerce'),
            ),
            'environment' => array(
                'title' => __('Ambiente', 'payment-pix-for-woocommerce'),
                'type' => 'select',
                'description' => __('Selecione o ambiente para as transações.', 'payment-pix-for-woocommerce'),
                'default' => 'sandbox',
                'desc_tip' => true,
                'options' => array(
                    'sandbox' => __('Sandbox (Teste)', 'payment-pix-for-woocommerce'),
                    'production' => __('Produção', 'payment-pix-for-woocommerce'),
                ),
                'block_title' => __('Ambiente de Operação', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Escolha entre sandbox para testes ou produção para vendas reais.', 'payment-pix-for-woocommerce'),
            ),
            'title_credentials' => array(
                'title' => __('Credenciais da API', 'payment-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'pix_key' => array(
                'title' => __('Chave PIX', 'payment-pix-for-woocommerce'),
                'type' => 'text',
                'description' => __('Sua chave PIX cadastrada no Bradesco (CPF, CNPJ, email ou telefone).', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Chave PIX', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Chave PIX registrada no Bradesco para recebimentos.', 'payment-pix-for-woocommerce'),
            ),
            'client_id' => array(
                'title' => __('Client ID', 'payment-pix-for-woocommerce'),
                'type' => 'text',
                'description' => __('Client ID fornecido pelo Bradesco para autenticação OAuth2.', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Identificador OAuth2', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('ID da aplicação registrada no Developer Portal.', 'payment-pix-for-woocommerce'),
            ),
            'client_secret' => array(
                'title' => __('Client Secret', 'payment-pix-for-woocommerce'),
                'type' => 'password',
                'description' => __('Client Secret fornecido pelo Bradesco para autenticação OAuth2.', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Chave Secreta OAuth2', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Secret da aplicação para geração do token.', 'payment-pix-for-woocommerce'),
            ),
            'title_certificates' => array(
                'title' => __('Certificado Digital', 'payment-pix-for-woocommerce'),
                'type'  => 'title',
                'description' => __('Bradesco utiliza certificado PFX para mTLS. Faça upload do arquivo .pfx fornecido pelo banco.', 'payment-pix-for-woocommerce'),
            ),
            'certificate_pfx' => array(
                'title' => __('Certificado PFX', 'payment-pix-for-woocommerce'),
                'type' => 'file',
                'description' => __('Upload do arquivo .pfx fornecido pelo Bradesco contendo certificado e chave privada.', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Certificado mTLS', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Arquivo .pfx para autenticação segura na API.', 'payment-pix-for-woocommerce'),
            ),
            'certificate_password' => array(
                'title' => __('Senha do Certificado', 'payment-pix-for-woocommerce'),
                'type' => 'password',
                'description' => __('Senha para desbloquear o certificado PFX.', 'payment-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => __('Senha do PFX', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Senha definida durante a geração do certificado.', 'payment-pix-for-woocommerce'),
            ),
            'title_settings' => array(
                'title' => __('Configurações do PIX', 'payment-pix-for-woocommerce'),
                'type' => 'title',
                'description' => __('Configure o comportamento do PIX Bradesco na sua loja.', 'payment-pix-for-woocommerce'),
            ),
            'expiry_minutes' => array(
                'title' => __('Expiração (minutos)', 'payment-pix-for-woocommerce'),
                'type' => 'number',
                'description' => __('Tempo em minutos para expiração do PIX. Bradesco permite de 1 a 1440 minutos (24h).', 'payment-pix-for-woocommerce'),
                'default' => 30,
                'desc_tip' => true,
                'custom_attributes' => array(
                    'min' => 1,
                    'max' => 1440, // 24 horas
                ),
                'block_title' => __('Tempo de Expiração', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Tempo limite para pagamento (1-1440 min).', 'payment-pix-for-woocommerce'),
            ),
            'generate_new_pix_after_expiration' => array(
                'title' => __('Novo PIX após expiração', 'payment-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Gerar novo PIX automaticamente após expiração', 'payment-pix-for-woocommerce'),
                'description' => __('Cria automaticamente uma nova cobrança quando a anterior expirar.', 'payment-pix-for-woocommerce'),
                'default' => 'no',
                'desc_tip' => true,
                'block_title' => __('Renovação Automática', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Gerar novo QR Code após vencimento.', 'payment-pix-for-woocommerce'),
            ),
            'show_pix_button' => array(
                'title' => __('Botão PIX no checkout', 'payment-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Exibir botão PIX estilizado no checkout', 'payment-pix-for-woocommerce'),
                'description' => __('Mostra um botão visual com logo PIX no método de pagamento.', 'payment-pix-for-woocommerce'),
                'default' => 'yes',
                'desc_tip' => true,
                'block_title' => __('Interface do Checkout', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Melhorar experiência visual do PIX.', 'payment-pix-for-woocommerce'),
            ),
            'title_webhook' => array(
                'title' => __('Webhook PIX Bradesco', 'payment-pix-for-woocommerce'),
                'type' => 'title',
                'description' => __('Sistema de webhooks oficial do Bradesco PIX conforme documentação oficial para receber notificações automáticas de pagamentos.', 'payment-pix-for-woocommerce'),
            ),
            'webhook_url' => array(
                'title' => __('URL do Webhook', 'payment-pix-for-woocommerce'),
                'type' => 'text',
                'description' => __('URL onde o Bradesco enviará as notificações de pagamento conforme documentação oficial.', 'payment-pix-for-woocommerce'),
                'default' => get_rest_url(null, 'pixforwoo/bradesco_pix_webhook'),
                'custom_attributes' => array('readonly' => 'readonly'),
                'desc_tip' => true,
                'block_title' => __('Endpoint de Notificações', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('URL para receber callbacks automáticos.', 'payment-pix-for-woocommerce'),
            ),
            'register_webhook' => array(
                'title' => __('Registrar Webhook', 'payment-pix-for-woocommerce'),
                'type' => 'button',
                'description' => __('Clique para registrar o webhook via PUT na API Bradesco conforme documentação oficial. <span id="bradesco_webhook_result"></span>', 'payment-pix-for-woocommerce'),
                'desc_tip' => false,
                'block_title' => __('Registrar Webhook', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Registrar webhook na API oficial.', 'payment-pix-for-woocommerce'),
                'custom_attributes' => array(
                    'id' => 'register_bradesco_webhook',
                    'class' => 'button-secondary'
                ),
            ),
            'title_debug' => array(
                'title' => __('Debug & Monitoramento', 'payment-pix-for-woocommerce'),
                'type' => 'title',
                'description' => __('Ferramentas para debug da integração com a API Bradesco PIX.', 'payment-pix-for-woocommerce'),
            ),
            'debug' => array(
                'title' => __('Log Detalhado', 'payment-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Habilitar logs detalhados da API', 'payment-pix-for-woocommerce'),
                'default' => 'no',
                'description' => sprintf(__('Registra todas as comunicações com a API Bradesco em %s. Use apenas para debug.', 'payment-pix-for-woocommerce'), '<code>WooCommerce > Status > Logs</code>'),
                'desc_tip' => true,
                'block_title' => __('Logs da API', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Monitorar requisições e respostas da API.', 'payment-pix-for-woocommerce'),
            ),
            'test_integration' => array(
                'title' => __('Testar Credenciais', 'payment-pix-for-woocommerce'),
                'type' => 'button',
                'description' => __('Teste a conexão e autenticação com a API Bradesco PIX usando as credenciais configuradas. <span id="bradesco_test_result"></span>', 'payment-pix-for-woocommerce'),
                'block_title' => __('Validar Configuração', 'payment-pix-for-woocommerce'),
                'block_sub_title' => __('Verificar credenciais e certificados.', 'payment-pix-for-woocommerce'),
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
            'pixBradescoAdminNonces',
            array(
                'test_integration' => wp_create_nonce('pixforwoo_test_bradesco_integration'),
                'register_webhook' => wp_create_nonce('pixforwoo_register_bradesco_webhook'),
                'ajax_url' => admin_url('admin-ajax.php')
            )
        );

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
        $saved = parent::process_admin_options();

        // Processar upload de certificado PFX
        if (!empty($_FILES)) {
            $this->handle_certificate_upload('certificate_pfx');
        }

        return $saved;
    }

    /**
     * Manipula upload de certificado PFX
     */
    private function handle_certificate_upload($field_name)
    {
        $option_key = $this->get_option_key() . '_' . $field_name;
        
        if (isset($_FILES[$this->plugin_id . $this->id . '_' . $field_name]) && 
            !empty($_FILES[$this->plugin_id . $this->id . '_' . $field_name]['tmp_name'])) {
            
            $file = $_FILES[$this->plugin_id . $this->id . '_' . $field_name];
            
            // Validar tipo de arquivo PFX
            $allowed_types = array('pfx', 'p12');
            $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            
            if (!in_array(strtolower($file_extension), $allowed_types)) {
                WC_Admin_Settings::add_error(__('Tipo de arquivo não permitido. Use apenas .pfx ou .p12', 'payment-pix-for-woocommerce'));
                return;
            }
            
            // Ler e codificar o conteúdo
            $content = file_get_contents($file['tmp_name']);
            if ($content === false) {
                WC_Admin_Settings::add_error(__('Erro ao ler o arquivo de certificado PFX.', 'payment-pix-for-woocommerce'));
                return;
            }
            
            // Salvar como base64
            $this->settings[$field_name] = base64_encode($content);
            update_option($option_key, base64_encode($content));
            
            WC_Admin_Settings::add_message(__('Certificado PFX enviado com sucesso.', 'payment-pix-for-woocommerce'));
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
            'lkn-pix-bradesco',
            plugin_dir_url(dirname(__FILE__)) . 'Public/js/LknPaymentPixForWoocommercePixBradesco.js',
            array('jquery'),
            LKNPAYMENTPIXFORWOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_script(
            'lkn-pix-bradesco-shortcode',
            plugin_dir_url(dirname(__FILE__)) . 'Public/js/LknPaymentPixForWoocommercePixBradescoShortcode.js',
            array('jquery'),
            LKNPAYMENTPIXFORWOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_style(
            'lkn-pix-bradesco',
            plugin_dir_url(dirname(__FILE__)) . 'Public/css/LknPaymentPixForWoocommercePixBradesco.css',
            array(),
            LKNPAYMENTPIXFORWOOCOMMERCE_VERSION,
            'all'
        );

        wp_localize_script('lkn-pix-bradesco', 'lknPixBradesco', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'check_payment_nonce' => wp_create_nonce('check_pix_bradesco_payment'),
            'gateway_id' => $this->id,
        ));
    }

    /**
     * Campos do checkout
     */
    public function payment_fields()
    {
        if ($this->description) {
            echo wpautop(wptexturize($this->description));
        }

        // Incluir template de campos
        $template_path = dirname(__FILE__) . '/templates/pixForWoocommercePaymentFieldsPixBradesco.php';
        if (file_exists($template_path)) {
            include $template_path;
        }
    }

    /**
     * Processa o pagamento
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        // Validar CPF/CNPJ
        $cpf_cnpj = sanitize_text_field($_POST['bradesco_cpf_cnpj'] ?? '');
        if (empty($cpf_cnpj)) {
            wc_add_notice(__('CPF ou CNPJ é obrigatório.', 'payment-pix-for-woocommerce'), 'error');
            return array('result' => 'fail');
        }

        if (!$this->validate_cpf_cnpj($cpf_cnpj)) {
            wc_add_notice(__('CPF ou CNPJ inválido.', 'payment-pix-for-woocommerce'), 'error');
            return array('result' => 'fail');
        }

        // Salvar CPF/CNPJ no pedido
        $order->update_meta_data('_bradesco_cpf_cnpj', $cpf_cnpj);

        // Criar cobrança PIX
        $result = $this->create_pix_charge($order);

        if ($result['success']) {
            // Salvar dados do PIX
            $order->update_meta_data('_pix_txid', $result['txid']);
            $order->update_meta_data('_pix_qr_code', $result['qr_code']);
            $order->update_meta_data('_pix_emv', $result['emv']);
            $order->update_meta_data('_pix_expires_at', $result['expires_at']);
            $order->update_meta_data('_pix_gateway', 'bradesco');
            
            $order->update_status('pending', __('Aguardando pagamento PIX Bradesco.', 'payment-pix-for-woocommerce'));
            $order->save();

            // Agendar cron de verificação
            $this->schedule_status_check($order_id);

            return array(
                'result' => 'success',
                'redirect' => $this->get_return_url($order)
            );
        } else {
            wc_add_notice($result['message'], 'error');
            return array('result' => 'fail');
        }
    }

    /**
     * Cria cobrança PIX via API Bradesco
     */
    private function create_pix_charge($order)
    {
        try {
            $endpoint = new LknPaymentPixForWoocommercePixBradescoEndpoint();
            return $endpoint->create_pix_charge($order, $this->get_gateway_settings());
        } catch (Exception $e) {
            $this->log('Erro ao criar cobrança PIX: ' . $e->getMessage());
            return array(
                'success' => false,
                'message' => __('Erro ao gerar PIX. Tente novamente.', 'payment-pix-for-woocommerce')
            );
        }
    }

    /**
     * Obtém configurações do gateway
     */
    private function get_gateway_settings()
    {
        return array(
            'environment' => $this->environment,
            'pix_key' => $this->pix_key,
            'client_id' => $this->client_id,
            'client_secret' => $this->client_secret,
            'certificate_pfx' => $this->certificate_pfx,
            'certificate_password' => $this->certificate_password,
            'expiry_minutes' => $this->expiry_minutes,
            'debug' => $this->debug,
        );
    }

    /**
     * Agenda verificação de status como backup (webhook é o método principal)
     */
    private function schedule_status_check($order_id)
    {
        // Webhook é o método principal conforme documentação oficial
        // Apenas agendar backup em caso de falha do webhook (intervalo baixo para segurança)
        if (!wp_next_scheduled('check_pix_bradesco_status', array($order_id))) {
            wp_schedule_event(time() + 300, 'every_five_minutes', 'check_pix_bradesco_status', array($order_id));
        }
    }

    /**
     * Página de agradecimento
     */
    public function thankyou_page($order_id)
    {
        $order = wc_get_order($order_id);
        $txid = $order->get_meta('_pix_txid');
        $qr_code = $order->get_meta('_pix_qr_code');
        $emv = $order->get_meta('_pix_emv');

        if ($txid && $qr_code && $emv) {
            // Incluir template do QR Code
            $template_path = dirname(__FILE__) . '/templates/pixForWoocommercePaymentQRCodePixBradesco.php';
            if (file_exists($template_path)) {
                include $template_path;
            }
        }
    }

    /**
     * Mostrar PIX nas páginas do pedido
     */
    public function showPix($order_id)
    {
        $order = wc_get_order($order_id);

        if ($order->get_payment_method() !== 'lkn_pix_bradesco') {
            return;
        }

        // Se o pagamento já foi processado e está configurado para ocultar
        if (($order->get_status() === 'processing' || $order->get_status() === 'completed') && 
            $this->get_option('hide_paid_pix') === 'yes') {
            return;
        }

        $txid = $order->get_meta('_pix_txid');
        $qr_code = $order->get_meta('_pix_qr_code');
        $emv = $order->get_meta('_pix_emv');
        $expires_at = $order->get_meta('_pix_expires_at');

        // Se possui dados PIX, mostrar
        if ($txid && $qr_code && $emv) {
            // Verificar se deve gerar novo PIX após expiração
            if ($this->generate_new_pix_after_expiration === 'yes' &&
                in_array($order->get_status(), ['cancelled', 'failed']) &&
                $expires_at && time() > strtotime($expires_at)) {
                
                // Gerar novo PIX
                $this->generate_new_pix_for_order($order);
                
                // Recarregar dados atualizados
                $txid = $order->get_meta('_pix_txid');
                $qr_code = $order->get_meta('_pix_qr_code');
                $emv = $order->get_meta('_pix_emv');
            }

            // Carregar template
            wc_get_template(
                'pixForWoocommercePaymentQRCodePixBradesco.php',
                array(
                    'order' => $order,
                    'txid' => $txid,
                    'qr_code' => $qr_code,
                    'emv' => $emv,
                    'expires_at' => $expires_at,
                    'gateway' => $this
                ),
                '',
                dirname(__FILE__) . '/templates/'
            );
        }
    }

    /**
     * Gerar novo PIX após expiração
     */
    private function generate_new_pix_for_order($order)
    {
        try {
            // Mudar status para pendente
            $order->update_status('pending', __('Gerando novo PIX após expiração.', 'payment-pix-for-woocommerce'));

            // Criar nova cobrança
            $result = $this->create_pix_charge($order);

            if ($result['success']) {
                // Salvar novos dados
                $order->update_meta_data('_pix_txid', $result['txid']);
                $order->update_meta_data('_pix_qr_code', $result['qr_code']);
                $order->update_meta_data('_pix_emv', $result['emv']);
                $order->update_meta_data('_pix_expires_at', $result['expires_at']);
                $order->save();

                // Agendar nova verificação
                $this->schedule_status_check($order->get_id());

                $order->add_order_note(__('[bradesco] Novo PIX gerado após expiração.', 'payment-pix-for-woocommerce'));
            } else {
                $order->add_order_note(__('[bradesco] Erro ao gerar novo PIX: ', 'payment-pix-for-woocommerce') . $result['message']);
            }
        } catch (Exception $e) {
            $order->add_order_note(__('[bradesco] Erro ao gerar novo PIX: ', 'payment-pix-for-woocommerce') . $e->getMessage());
            $this->log('Erro ao gerar novo PIX: ' . $e->getMessage());
        }
    }

    /**
     * Valida CPF/CNPJ
     */
    private function validate_cpf_cnpj($value)
    {
        $value = preg_replace('/[^0-9]/', '', $value);

        if (strlen($value) == 11) {
            return $this->validate_cpf($value);
        } elseif (strlen($value) == 14) {
            return $this->validate_cnpj($value);
        }

        return false;
    }

    /**
     * Valida CPF
     */
    private function validate_cpf($cpf)
    {
        if (strlen($cpf) != 11 || preg_match('/(\d)\1{10}/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            for ($d = 0, $c = 0; $c < $t; $c++) {
                $d += $cpf[$c] * (($t + 1) - $c);
            }
            $d = ((10 * $d) % 11) % 10;
            if ($cpf[$c] != $d) {
                return false;
            }
        }

        return true;
    }

    /**
     * Valida CNPJ
     */
    private function validate_cnpj($cnpj)
    {
        if (strlen($cnpj) != 14) {
            return false;
        }

        for ($i = 0, $j = 5, $soma = 0; $i < 12; $i++) {
            $soma += $cnpj[$i] * $j;
            $j = ($j == 2) ? 9 : $j - 1;
        }

        $resto = $soma % 11;

        if ($cnpj[12] != ($resto < 2 ? 0 : 11 - $resto)) {
            return false;
        }

        for ($i = 0, $j = 6, $soma = 0; $i < 13; $i++) {
            $soma += $cnpj[$i] * $j;
            $j = ($j == 2) ? 9 : $j - 1;
        }

        $resto = $soma % 11;

        return $cnpj[13] == ($resto < 2 ? 0 : 11 - $resto);
    }

    /**
     * Callback AJAX para teste de integração
     */
    public function test_integration_callback()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Você não tem permissão para esta ação.', 'payment-pix-for-woocommerce'));
        }

        if (!wp_verify_nonce($_POST['pixforwoo_nonce'], 'pixforwoo_test_bradesco_integration')) {
            wp_die(__('Nonce inválido.', 'payment-pix-for-woocommerce'));
        }

        try {
            $endpoint = new LknPaymentPixForWoocommercePixBradescoEndpoint();
            $result = $endpoint->test_integration($this->get_gateway_settings());

            wp_send_json_success($result);
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        }
    }

    /**
     * Callback AJAX para registrar webhook
     */
    public function register_webhook_callback()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Você não tem permissão para esta ação.', 'payment-pix-for-woocommerce'));
        }

        if (!wp_verify_nonce($_POST['pixforwoo_nonce'], 'pixforwoo_register_bradesco_webhook')) {
            wp_die(__('Nonce inválido.', 'payment-pix-for-woocommerce'));
        }

        try {
            $endpoint = new LknPaymentPixForWoocommercePixBradescoEndpoint();
            $result = $endpoint->register_webhook(
                $this->get_gateway_settings(),
                $this->webhook_url
            );

            wp_send_json_success($result);
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        }
    }

    /**
     * Log de debug
     */
    public function log($message)
    {
        if ($this->debug && $this->logger) {
            $this->logger->debug($message, array('source' => 'pix-bradesco'));
        }
    }
}