<?php
/**
 * Endpoints e integrações PIX Bradesco
 *
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Includes
 * @author     Link Nacional <contato@linknacional.com>
 */

namespace Lkn\PaymentPixForWoocommerce\Includes;

defined('ABSPATH') || exit;

use WC_Order;
use WPDB;
use Exception;

/**
 * Classe de endpoints e integrações com API do Bradesco
 */
class LknPaymentPixForWoocommercePixBradescoEndpoint
{
    /**
     * URLs da API do Bradesco
     */
    private const SANDBOX_BASE_URL = 'https://proxy.api.prebanco.com.br/v1/';
    private const PRODUCTION_BASE_URL = 'https://proxy.api.banco.com.br/v1/';
    
    /**
     * Logger para debug
     */
    private $logger;

    /**
     * Configurações do gateway
     */
    private $settings;

    /**
     * Construtor
     */
    public function __construct()
    {
        $this->logger = wc_get_logger();
        $this->init_hooks();
    }

    /**
     * Inicializa hooks e endpoints
     */
    private function init_hooks()
    {
        // Registrar endpoint REST para webhook oficial
        add_action('rest_api_init', array($this, 'register_rest_routes'));

        // Hook para cron de backup
        add_action('check_pix_bradesco_status', array($this, 'check_pix_status'));

        // Hook para configuração de certificados SSL
        add_action('http_api_curl', array($this, 'setup_curl_certificates'), 10, 3);

        // Hook para limpeza de certificados temporários
        add_action('cleanup_temp_certificates', array($this, 'cleanup_temp_certificates'));
    }

    /**
     * Registra rotas REST conforme documentação oficial
     */
    public function register_rest_routes()
    {
        register_rest_route('pixforwoo', '/bradesco_pix_webhook', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_webhook'),
            'permission_callback' => '__return_true',
        ));
    }

    /**
     * Manipula webhook do Bradesco conforme documentação oficial
     */
    public function handle_webhook(WP_REST_Request $request)
    {
        $data = $request->get_json_params();

        $this->log('Webhook recebido do Bradesco: ' . json_encode($data));

        // Processar dados conforme documentação oficial do Bradesco
        if ($this->process_webhook_data($data)) {
            return rest_ensure_response(array('status' => 'success'));
        } else {
            return new WP_Error('processing_failed', 'Erro ao processar webhook', array('status' => 400));
        }
    }

    /**
     * Processa dados do webhook conforme documentação oficial
     */
    private function process_webhook_data($data)
    {
        // Implementar processamento conforme estrutura oficial da documentação
        // Buscar pedido e confirmar pagamento
        if (isset($data['txid'])) {
            $orders = wc_get_orders(array(
                'meta_query' => array(
                    array(
                        'key' => '_pix_txid',
                        'value' => $data['txid'],
                        'compare' => '='
                    )
                ),
                'limit' => 1,
            ));

            if (!empty($orders)) {
                $order = $orders[0];
                if ($order->get_status() === 'pending') {
                    $order->payment_complete();
                    $order->update_status('processing', __('Pagamento PIX confirmado via webhook Bradesco.', 'payment-pix-for-woocommerce'));
                    $this->cancel_status_check($order->get_id());
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Verifica status do PIX via consulta direta (backup do webhook)
     */
    public function check_pix_status($order_id)
    {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            $this->cancel_status_check($order_id);
            return;
        }

        // Apenas verificar pedidos pendentes
        if ($order->get_status() !== 'pending') {
            $this->cancel_status_check($order_id);
            return;
        }

        $txid = $order->get_meta('_pix_txid');
        if (!$txid) {
            $this->cancel_status_check($order_id);
            return;
        }

        // Verificar se expirou
        $expires_at = $order->get_meta('_pix_expires_at');
        if ($expires_at && time() > strtotime($expires_at)) {
            $order->update_status('cancelled', __('PIX Bradesco expirado.', 'payment-pix-for-woocommerce'));
            $order->add_order_note(__('[bradesco] PIX expirado por timeout.', 'payment-pix-for-woocommerce'));
            $this->cancel_status_check($order_id);
            return;
        }

        // Consultar status na API
        try {
            $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
            
            $status_result = $this->get_pix_status($txid, $settings);
            
            if ($status_result['success']) {
                if ($status_result['status'] === 'PAID' || $status_result['status'] === 'CONCLUIDA') {
                    $order->payment_complete();
                    $order->update_status('processing', __('Pagamento PIX confirmado via consulta API Bradesco.', 'payment-pix-for-woocommerce'));
                    $order->add_order_note(
                        sprintf(
                            __('[%s] Pagamento PIX confirmado via consulta API. TXID: %s', 'payment-pix-for-woocommerce'),
                            'bradesco',
                            $txid
                        )
                    );
                    $this->cancel_status_check($order_id);
                }
            }
        } catch (Exception $e) {
            $this->log('Erro ao verificar status PIX: ' . $e->getMessage());
        }
    }

    /**
     * Cria cobrança PIX
     */
    public function create_pix_charge($order, $settings)
    {
        $this->settings = $settings;

        // Obter token de acesso
        $token_result = $this->get_access_token();
        if (!$token_result['success']) {
            return $token_result;
        }

        $access_token = $token_result['access_token'];

        // Preparar dados da cobrança
        $cpf_cnpj = $order->get_meta('_bradesco_cpf_cnpj');
        $customer_type = (strlen(preg_replace('/[^0-9]/', '', $cpf_cnpj)) == 11) ? 'NATURAL_PERSON' : 'LEGAL_PERSON';

        $expires_at = time() + ($settings['expiry_minutes'] * 60);
        $txid = $this->generate_txid($order);

        $charge_data = array(
            'calendario' => array(
                'expiracao' => $settings['expiry_minutes'] * 60 // em segundos
            ),
            'devedor' => array(
                'cpf' => $customer_type === 'NATURAL_PERSON' ? preg_replace('/[^0-9]/', '', $cpf_cnpj) : null,
                'cnpj' => $customer_type === 'LEGAL_PERSON' ? preg_replace('/[^0-9]/', '', $cpf_cnpj) : null,
                'nome' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
            ),
            'valor' => array(
                'original' => number_format($order->get_total(), 2, '.', '')
            ),
            'chave' => $settings['pix_key'],
            'solicitacaoPagador' => 'Pedido #' . $order->get_order_number(),
        );

        // Fazer requisição
        $response = $this->make_api_request(
            'PUT',
            'pix-dict-api/v2/cob/' . $txid,
            $charge_data,
            array(
                'Authorization: Bearer ' . $access_token
            )
        );

        if (!$response['success']) {
            return $response;
        }

        $charge = $response['data'];

        // Gerar QR Code
        $qr_code_result = $this->generate_qr_code($charge['pixCopiaECola']);
        if (!$qr_code_result['success']) {
            return $qr_code_result;
        }

        return array(
            'success' => true,
            'txid' => $txid,
            'qr_code' => $qr_code_result['qr_code'],
            'emv' => $charge['pixCopiaECola'],
            'expires_at' => date('Y-m-d H:i:s', $expires_at)
        );
    }

    /**
     * Obtém status do PIX
     */
    public function get_pix_status($txid, $settings)
    {
        $this->settings = $settings;

        $token_result = $this->get_access_token();
        if (!$token_result['success']) {
            return $token_result;
        }

        $response = $this->make_api_request(
            'GET',
            'pix-dict-api/v2/cob/' . $txid,
            null,
            array(
                'Authorization: Bearer ' . $token_result['access_token']
            )
        );

        if (!$response['success']) {
            return $response;
        }

        return array(
            'success' => true,
            'status' => $response['data']['status'] ?? 'UNKNOWN'
        );
    }

    /**
     * Obtém token de acesso OAuth2
     */
    private function get_access_token()
    {
        $auth_data = array(
            'grant_type' => 'client_credentials',
            'client_id' => $this->settings['client_id'],
            'client_secret' => $this->settings['client_secret'],
            'scope' => 'pix.read pix.write'
        );

        $response = $this->make_api_request(
            'POST',
            'auth/server/v1.1/token',
            $auth_data,
            array(
                'Content-Type: application/x-www-form-urlencoded'
            ),
            true // form data
        );

        if (!$response['success']) {
            return $response;
        }

        return array(
            'success' => true,
            'access_token' => $response['data']['access_token']
        );
    }

    /**
     * Faz requisição para API do Bradesco
     */
    private function make_api_request($method, $endpoint, $data = null, $headers = array(), $form_data = false)
    {
        $base_url = ($this->settings['environment'] === 'production') 
            ? self::PRODUCTION_BASE_URL 
            : self::SANDBOX_BASE_URL;

        $url = $base_url . $endpoint;

        $args = array(
            'method' => $method,
            'headers' => $headers,
            'timeout' => 30,
            'sslverify' => true,
        );

        if ($data) {
            if ($form_data) {
                $args['body'] = http_build_query($data);
            } else {
                $args['body'] = json_encode($data);
                $args['headers']['Content-Type'] = 'application/json';
            }
        }

        $this->log("Fazendo requisição {$method} para: {$url}");
        if ($data && !$form_data) {
            $this->log("Body: " . json_encode($data));
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            $this->log('Erro na requisição: ' . $response->get_error_message());
            return array(
                'success' => false,
                'message' => __('Erro de comunicação com o Bradesco.', 'payment-pix-for-woocommerce')
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        $this->log("Resposta [{$status_code}]: " . $body);

        if ($status_code >= 200 && $status_code < 300) {
            return array(
                'success' => true,
                'data' => $data
            );
        } else {
            $error_message = isset($data['error_description']) 
                ? $data['error_description'] 
                : (isset($data['message']) ? $data['message'] : 'Erro desconhecido');

            return array(
                'success' => false,
                'message' => $error_message
            );
        }
    }

    /**
     * Configura certificados PFX para cURL
     */
    public function setup_curl_certificates($handle, $args, $url)
    {
        // Apenas para URLs do Bradesco
        if (!$this->is_bradesco_url($url)) {
            return;
        }

        if (!isset($this->settings['certificate_pfx']) || !isset($this->settings['certificate_password'])) {
            return;
        }

        // Criar arquivo temporário do certificado PFX
        $pfx_file = $this->create_temp_certificate($this->settings['certificate_pfx'], '.pfx');

        if ($pfx_file) {
            // Configurar cURL para usar certificado PFX
            curl_setopt($handle, CURLOPT_SSLCERT, $pfx_file);
            curl_setopt($handle, CURLOPT_SSLCERTTYPE, 'P12');
            curl_setopt($handle, CURLOPT_SSLCERTPASSWD, $this->settings['certificate_password']);
            curl_setopt($handle, CURLOPT_SSLVERIFY, true);
            curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, true);

            // Agendar limpeza do arquivo temporário
            wp_schedule_single_event(time() + 300, 'cleanup_temp_certificates', array($pfx_file));

            $this->log('Certificado PFX configurado para requisição Bradesco');
        } else {
            $this->log('Erro ao criar arquivo temporário do certificado PFX');
        }
    }

    /**
     * Verifica se URL é do Bradesco
     */
    private function is_bradesco_url($url)
    {
        return (strpos($url, 'api.prebanco.com.br') !== false || 
                strpos($url, 'api.banco.com.br') !== false);
    }

    /**
     * Cria arquivo temporário de certificado
     */
    private function create_temp_certificate($base64_content, $extension)
    {
        $content = base64_decode($base64_content);
        if (!$content) {
            return false;
        }

        $temp_file = tempnam(sys_get_temp_dir(), 'bradesco_cert_' . uniqid()) . $extension;
        
        if (file_put_contents($temp_file, $content) === false) {
            return false;
        }

        // Definir permissões seguras
        chmod($temp_file, 0600);

        return $temp_file;
    }

    /**
     * Gera TXID único
     */
    private function generate_txid($order)
    {
        return 'BRA' . $order->get_id() . time() . substr(md5(uniqid()), 0, 6);
    }

    /**
     * Gera QR Code
     */
    private function generate_qr_code($emv_code)
    {
        $qr_service_url = 'https://api.qrserver.com/v1/create-qr-code/';
        
        $args = array(
            'size' => '200x200',
            'data' => urlencode($emv_code),
            'format' => 'png'
        );

        $qr_url = $qr_service_url . '?' . http_build_query($args);

        return array(
            'success' => true,
            'qr_code' => $qr_url
        );
    }

    /**
     * Registra webhook no Bradesco via PUT /webhook/{chave}
     */
    public function register_webhook($settings, $webhook_url)
    {
        $this->settings = $settings;

        $token_result = $this->get_access_token();
        if (!$token_result['success']) {
            return $token_result;
        }

        // Validar chave PIX
        if (empty($settings['pix_key'])) {
            return array(
                'success' => false,
                'message' => __('Chave PIX não configurada.', 'payment-pix-for-woocommerce')
            );
        }

        // Dados conforme documentação Bradesco
        $webhook_data = array(
            'webhookUrl' => $webhook_url
        );

        // PUT /webhook/{chave} conforme documentação oficial
        $response = $this->make_api_request(
            'PUT',
            'webhook/' . urlencode($settings['pix_key']),
            $webhook_data,
            array(
                'Authorization: Bearer ' . $token_result['access_token'],
                'Content-Type: application/json'
            )
        );

        if ($response['success']) {
            $this->log('Webhook registrado com sucesso na chave: ' . $settings['pix_key']);
            return array(
                'success' => true,
                'message' => __('Webhook registrado com sucesso no Bradesco PIX.', 'payment-pix-for-woocommerce'),
                'details' => array(
                    'webhookUrl' => $webhook_url,
                    'chave' => $settings['pix_key'],
                    'method' => 'PUT /webhook/{chave}'
                )
            );
        } else {
            $this->log('Erro ao registrar webhook: ' . json_encode($response));
            return array(
                'success' => false,
                'message' => __('Erro ao registrar webhook: ', 'payment-pix-for-woocommerce') . $response['message']
            );
        }
    }

    /**
     * Testa integração com API Bradesco
     */
    public function test_integration($settings)
    {
        $this->settings = $settings;

        // Testar autenticação OAuth2
        $token_result = $this->get_access_token();
        if (!$token_result['success']) {
            return array(
                'success' => false,
                'message' => __('❌ Falha na autenticação OAuth2: ', 'payment-pix-for-woocommerce') . $token_result['message']
            );
        }

        $details = array(
            'authentication' => __('✅ Autenticação OAuth2 funcionando', 'payment-pix-for-woocommerce'),
            'environment' => sprintf(__('🌐 Ambiente: %s', 'payment-pix-for-woocommerce'), ucfirst($settings['environment'])),
        );

        // Testar consulta de webhook se há chave PIX
        if (!empty($settings['pix_key'])) {
            $webhook_result = $this->make_api_request(
                'GET',
                'webhook/' . urlencode($settings['pix_key']),
                null,
                array(
                    'Authorization: Bearer ' . $token_result['access_token']
                )
            );

            if ($webhook_result['success']) {
                $webhook_data = $webhook_result['data'];
                $webhook_url = isset($webhook_data['webhookUrl']) ? $webhook_data['webhookUrl'] : 'Não configurado';
                $details['webhook'] = sprintf(__('🔗 Webhook: %s', 'payment-pix-for-woocommerce'), $webhook_url);
            } else {
                $details['webhook'] = __('⚠️  Webhook: Não configurado ou erro na consulta', 'payment-pix-for-woocommerce');
            }

            $details['pix_key'] = sprintf(__('🔑 Chave PIX: %s', 'payment-pix-for-woocommerce'), $settings['pix_key']);
        } else {
            $details['webhook'] = __('⚠️  Chave PIX não configurada', 'payment-pix-for-woocommerce');
        }

        // Testar certificados se configurados
        if (!empty($settings['certificate_pfx']) && !empty($settings['certificate_password'])) {
            $details['certificates'] = __('✅ Certificados PFX carregados', 'payment-pix-for-woocommerce');
        } else {
            $details['certificates'] = __('⚠️  Certificados PFX não configurados', 'payment-pix-for-woocommerce');
        }

        return array(
            'success' => true,
            'message' => __('✅ Integração Bradesco PIX funcionando!', 'payment-pix-for-woocommerce'),
            'details' => $details
        );
    }

    /**
     * Cancela verificação de status
     */
    private function cancel_status_check($order_id)
    {
        $timestamp = wp_next_scheduled('check_pix_bradesco_status', array($order_id));
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'check_pix_bradesco_status', array($order_id));
        }
    }

    /**
     * Limpa certificados temporários
     */
    public function cleanup_temp_certificates($cert_files)
    {
        if (!is_array($cert_files)) {
            $cert_files = array($cert_files);
        }

        foreach ($cert_files as $file) {
            if ($file && file_exists($file)) {
                unlink($file);
                $this->log('Arquivo temporário de certificado removido: ' . basename($file));
            }
        }
    }

    /**
     * Log de debug
     */
    private function log($message)
    {
        if (isset($this->settings['debug']) && $this->settings['debug']) {
            $this->logger->debug($message, array('source' => 'pix-bradesco'));
        }
    }
}

// Agendar limpeza de certificados temporários
add_action('cleanup_temp_certificates', function($cert_file, $key_file) {
    if (file_exists($cert_file)) {
        unlink($cert_file);
    }
    if (file_exists($key_file)) {
        unlink($key_file);
    }
}, 10, 2);