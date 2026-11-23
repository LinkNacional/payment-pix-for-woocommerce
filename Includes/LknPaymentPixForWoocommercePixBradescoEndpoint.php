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
     * URLs da API do Bradesco (corretas conforme documentação oficial)
     */
    private const SANDBOX_BASE_URL = 'https://openapisandbox.prebanco.com.br/';
    private const PRODUCTION_BASE_URL = 'https://qrpix.bradesco.com.br/';
    
    // URLs específicas para OAuth2
    private const SANDBOX_TOKEN_URL = 'https://openapisandbox.prebanco.com.br/auth/server/oauth/token';
    private const PRODUCTION_TOKEN_URL = 'https://qrpix.bradesco.com.br/auth/server/oauth/token';
    
    /**
     * Cache de token (validade 1 hora conforme documentação)
     */
    private static $token_cache = array();
    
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
        add_action('rest_api_init', array($this, 'registerVerifyPixEndPoint'));
    }

    /**
     * Registra rotas REST conforme documentação oficial
     */
    public function registerVerifyPixEndPoint()
    {
        register_rest_route('pixforwoo', '/bradesco_pix_webhook', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_webhook'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('pixforwoo', '/verify_bradesco_pix_status', array(
            'methods' => 'GET',
            'callback' => array($this, 'verify_pix_status'),
            'permission_callback' => '__return_true',
        ));
    }

    /**
     * WEBHOOK: Handle incoming Bradesco PIX webhook notifications
     * SECURITY: Validates payload, sanitizes input, and uses conditional logging
     */
    public function handle_webhook(\WP_REST_Request $request)
    {
        // SECURITY: public route that triggers an outbound bank API call.
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('bradesco_webhook_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 40, 60, 600)) {
            return new \WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Too many requests'
            ), 429);
        }

        // SECURITY: Log webhook only if debug is enabled
        $this->log_webhook_received($request);

        // SECURITY: Validate and extract webhook data with proper sanitization
        $validation_result = $this->validate_webhook_payload($request);
        if ($validation_result instanceof \WP_REST_Response) {
            return $validation_result;
        }

        // SECURITY: Extract sanitized data from validation result
        $pix_notifications = $validation_result['pix_notifications'];
        
        $processed_count = 0;
        
        // Process each PIX notification from Bradesco webhook
        foreach ($pix_notifications as $index => $pix_data) {
            $result = $this->process_single_pix_notification($pix_data, $index + 1);
            if ($result === true) {
                $processed_count++;
            }
        }

        if ($processed_count > 0) {
            $this->log_debug_conditional(sprintf('[Bradesco PIX] Successfully processed %d PIX notifications', $processed_count));
            return rest_ensure_response(array(
                'status' => 'success', 
                'message' => sprintf('Processed %d PIX notifications', $processed_count)
            ));
        } else {
            $this->log_debug_conditional('[Bradesco PIX] No notifications were processed successfully');
            return new \WP_REST_Response(array(
                'status' => 'error',
                'message' => 'No notifications processed successfully'
            ), 400);
        }
    }

    /**
     * SECURITY: Log webhook received for debugging (only if debug enabled)
     */
    private function log_webhook_received($request)
    {
        // Check if debug is enabled
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', []);
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';
        
        if (!$is_debug_enabled) {
            return;
        }

        $body_raw = $request->get_body();
        $this->log_debug_conditional(sprintf(
            '[Bradesco PIX Webhook] Received - Method: %s, Route: %s, Content-Type: %s, Body: %s',
            $request->get_method(),
            $request->get_route(),
            $request->get_header('content-type') ?? 'N/A',
            $body_raw
        ));
    }

    /**
     * SECURITY: Validate webhook payload and extract required data
     * Bradesco sends webhook in format: {"pix": [{"endToEndId": "...", "txid": "...", "valor": "...", "horario": "...", "pagador": {...}}]}
     */
    private function validate_webhook_payload($request)
    {
        $payload = $request->get_json_params();
        
        // SECURITY: Validate Bradesco official webhook format: {"pix":[...]}
        if (empty($payload) || !isset($payload['pix']) || !is_array($payload['pix']) || empty($payload['pix'])) {
            $this->log_debug_conditional('[Bradesco PIX] Invalid webhook payload - missing pix array');
            return new \WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Invalid webhook payload - missing pix array. Expected format: {"pix": [...]}'
            ), 400);
        }

        $pix_notifications = $payload['pix'];
        $this->log_debug_conditional(sprintf('[Bradesco PIX] Processing %d PIX notifications', count($pix_notifications)));
        
        return array(
            'pix_notifications' => $pix_notifications
        );
    }

    /**
     * SECURITY: Process single PIX notification with proper validation and sanitization
     */
    private function process_single_pix_notification($pix_data, $notification_number)
    {
        $this->log_debug_conditional(sprintf('[Bradesco PIX] Processing notification %d: %s', $notification_number, wp_json_encode($pix_data)));
        
        // SECURITY: Validate required fields per Bradesco documentation
        if (!isset($pix_data['txid'])) {
            $this->log_debug_conditional(sprintf('[Bradesco PIX] Missing txid in notification %d', $notification_number));
            return false;
        }
        
        // SECURITY: Sanitize all input data from webhook
        $txid = sanitize_text_field($pix_data['txid']);
        $endToEndId = isset($pix_data['endToEndId']) ? sanitize_text_field($pix_data['endToEndId']) : '';
        $valor = isset($pix_data['valor']) ? sanitize_text_field($pix_data['valor']) : '';
        $horario = isset($pix_data['horario']) ? sanitize_text_field($pix_data['horario']) : '';
        
        $this->log_debug_conditional(sprintf('[Bradesco PIX] Processing TXID: %s, EndToEndId: %s, Valor: %s', $txid, $endToEndId, $valor));
        
        // Find WooCommerce order by txid
        $orders = wc_get_orders(array(
            'meta_query' => array(
                array(
                    'key' => '_pix_txid',
                    'value' => $txid,
                    'compare' => '='
                )
            ),
            'limit' => 1,
        ));
        
        if (empty($orders)) {
            $this->log_debug_conditional(sprintf('[Bradesco PIX] No order found for TXID: %s', $txid));
            return false;
        }
        
        $order = $orders[0];
        $order_id = $order->get_id();
        $current_status = $order->get_status();
        
        $this->log_debug_conditional(sprintf('[Bradesco PIX] Order found - ID: %d, Status: %s', $order_id, $current_status));
        
        // SECURITY: Only process pending orders to avoid double processing
        if ($current_status !== 'pending') {
            $this->log_debug_conditional(sprintf('[Bradesco PIX] Order %d is not pending (status: %s), skipping', $order_id, $current_status));
            return false;
        }

        // SECURITY: this REST route is public, so the notification body is only a hint.
        // Ask Bradesco whether the charge is actually paid before touching the order.
        $verification = self::verify_bradesco_pix_status_internal($order_id, 'webhook');

        if (isset($verification['error'])) {
            $this->log_debug_conditional(sprintf(
                '[Bradesco PIX] Webhook could not be verified with the Bradesco API for order %d: %s',
                $order_id,
                $verification['error']
            ));
            return false;
        }

        $verified_status = isset($verification['status']) ? $verification['status'] : '';

        // Only CONCLUIDA means the money actually settled. Everything else is ignored.
        if ($verified_status !== 'concluida') {
            $this->log_debug_conditional(sprintf(
                '[Bradesco PIX] Webhook ignored for order %d - API status: %s',
                $order_id,
                $verified_status
            ));
            return false;
        }

        // Audit trail: which payload/ip triggered this, and what the bank said.
        $remote_ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';

        $order->update_meta_data('_bradesco_webhook_received', current_time('mysql'));
        $order->update_meta_data('_bradesco_webhook_endtoendid', $endToEndId);
        $order->update_meta_data('_bradesco_webhook_remote_ip', $remote_ip);
        $order->save();

        return true;
    }

    /**
     * SECURITY: Conditional debug logging - only logs if debug is enabled
     */
    private function log_debug_conditional($message)
    {
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', []);
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';
        
        if ($is_debug_enabled) {
            // Debug logging when enabled
        }
    }

    /**
     * Agenda verificação de status PIX (IGUAL ao padrão C6)
     */
    public static function schedule_bradesco_pix_check($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        // Armazena quando o cron foi iniciado (timestamp)
        $order->update_meta_data('_bradesco_pix_cron_started', time());
        $order->save();

        // Agenda a primeira verificação em 1 minuto
        if (!wp_next_scheduled('lkn_check_bradesco_pix_payment_hook', array($order_id))) {
            wp_schedule_event(time() + 60, 'lkn_one_minute', 'lkn_check_bradesco_pix_payment_hook', array($order_id));
        }

        return true;
    }

    /**
     * Para o cron job do Bradesco PIX (IGUAL ao padrão C6)
     */
    public static function unschedule_bradesco_pix_check($order_id)
    {
        // Usar wp_clear_scheduled_hook para garantir que todos os crons sejam limpos
        wp_clear_scheduled_hook('lkn_check_bradesco_pix_payment_hook', array($order_id));
        
        $order = wc_get_order($order_id);
        if ($order) {
            $order->delete_meta_data('_bradesco_pix_cron_started');
            $order->save();
        }
    }

    /**
     * Método de debug para listar todos os crons ativos do Bradesco PIX
     */
    public static function debug_active_bradesco_crons()
    {
        $crons = _get_cron_array();
        $active_bradesco_crons = [];
        
        foreach ($crons as $timestamp => $cron_jobs) {
            foreach ($cron_jobs as $hook => $jobs) {
                if ($hook === 'lkn_check_bradesco_pix_payment_hook') {
                    foreach ($jobs as $job) {
                        $args = $job['args'];
                        $order_id = isset($args[0]) ? $args[0] : 'unknown';
                        
                        // Verificar status do pedido
                        $order = wc_get_order($order_id);
                        $order_status = $order ? $order->get_status() : 'not_found';
                        
                        // Verificar se PIX expirou
                        $is_expired = $order ? self::is_pix_expired($order) : 'unknown';
                        
                        $active_bradesco_crons[] = [
                            'timestamp' => $timestamp,
                            'next_run' => gmdate('Y-m-d H:i:s', $timestamp),
                            'order_id' => $order_id,
                            'order_status' => $order_status,
                            'is_expired' => $is_expired,
                            'should_remove' => ($order_status !== 'pending' || $is_expired === true)
                        ];
                    }
                }
            }
        }
        
        return $active_bradesco_crons;
    }

    /**
     * Limpar crons órfãos/zombie do Bradesco (método utilitário)
     * Chama este método quando necessário para limpar crons antigos
     */
    public static function cleanup_orphan_bradesco_crons()
    {
        global $wpdb;
        
        // Primeiro: debugar crons ativos
        $active_crons = self::debug_active_bradesco_crons();
        
        // Buscar todos os pedidos com cron ativo mas que não são mais 'pending'
        $orphan_orders = $wpdb->get_results(
            "SELECT p.ID, p.post_status 
             FROM {$wpdb->posts} p 
             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id 
             WHERE p.post_type = 'shop_order' 
               AND pm.meta_key = '_bradesco_pix_cron_started'
               AND p.post_status != 'wc-pending'",
            ARRAY_A
        );
        
        $cleaned_count = 0;
        foreach ($orphan_orders as $order_data) {
            $order_id = $order_data['ID'];
            
            // Limpar cron órfão
            self::unschedule_bradesco_pix_check($order_id);
            $cleaned_count++;
        }
        
        // Limpar crons baseados na lista ativa
        foreach ($active_crons as $cron_info) {
            if ($cron_info['should_remove']) {
                self::unschedule_bradesco_pix_check($cron_info['order_id']);
                $cleaned_count++;
            }
        }
        
        if ($cleaned_count > 0) {
            // Limpou crons órfãos
        }
        
        return $cleaned_count;
    }

    /**
     * Callback do cron - verifica status do PIX (IGUAL ao padrão C6) 
     */
    public static function check_bradesco_pix_payment_status($order_id)
    {
        $order = wc_get_order($order_id);

        if (!$order) {
            self::unschedule_bradesco_pix_check($order_id);
            return;
        }

        // Se o pedido não está mais pendente, para o cron
        if ($order->get_status() !== 'pending') {
            self::unschedule_bradesco_pix_check($order_id);
            return;
        }

        // STEP 1: Verificar se PIX expirou
        if (self::is_pix_expired($order)) {
            self::expire_order($order, 'PIX expiration time reached');
            self::unschedule_bradesco_pix_check($order_id);
            return;
        }

        // STEP 2: Verificar na API Bradesco (sem parar cron em caso de erro)
        $api_result = self::query_bradesco_pix_api($order_id);
        
        if ($api_result === 'concluida') {
            // PIX foi pago - parar cron
            self::unschedule_bradesco_pix_check($order_id);
        }
        // Se erro na API ou status "pending", continuar cron (próxima verificação)
    }

    /**
     * SOLID: Single Responsibility - verifica APENAS se PIX expirou (IGUAL ao padrão C6)
     */
    private static function is_pix_expired($order)
    {
        // Primeiro: tentar usar timestamp de expiração salvo no Bradesco
        $expiration_timestamp = $order->get_meta('_bradesco_pix_expiration');
        
        if (!empty($expiration_timestamp)) {
            $now = time();
            return $now > intval($expiration_timestamp);
        }

        // Fallback: tentar campo legado
        $legacy_expiration = $order->get_meta('_pix_expires_at');
        if (!empty($legacy_expiration)) {
            $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
            $now = time() + $offset;
            return $now > intval($legacy_expiration);
        }

        // Fallback final: usar tempo de início do cron
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', []);
        $expiration_minutes = isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) : 60; // 1h default
        $expiration_seconds = $expiration_minutes * 60;
        
        $cron_started = $order->get_meta('_bradesco_pix_cron_started');
        if ($cron_started && (time() - intval($cron_started)) > $expiration_seconds) {
            return true;
        }
        
        return false;
    }

    /**
     * SOLID: Single Responsibility - expira APENAS o pedido (IGUAL ao padrão C6)
     */
    private static function expire_order($order, $reason = 'PIX expired')
    {
        $current_status = $order->get_status();
        if ($current_status !== 'pending') {
            return; // Pedido já processado
        }

        $order->update_status('cancelled', __('Bradesco PIX expired.', 'payment-gateway-pix-for-woocommerce'));
        $order->add_order_note(
            '[lkn_pix_for_woocommerce_bradesco] ' . sprintf(
                // translators: %s is the reason for automatic cancellation
                __('Order automatically cancelled: %s', 'payment-gateway-pix-for-woocommerce'),
                $reason
            )
        );
        $order->save();
    }

    /**
     * SOLID: Single Responsibility - consulta APENAS a API Bradesco (seguindo padrão C6)
     * Retorna: 'concluida', 'pending', ou null (erro - não para cron)
     */
    private static function query_bradesco_pix_api($order_id)
    {
        try {
            $result = self::verify_bradesco_pix_status_internal($order_id, 'cron');
            
            if (isset($result['status'])) {
                return $result['status'];
            }
            
            // Se tem erro, continuar cron silenciosamente
            if (isset($result['error'])) {
                // Log apenas em modo debug extremo se necessário
            }
            
        } catch (Exception $e) {
            // Exception - continuar cron silenciosamente
        }
        
        return null; // Erro - continuar cron
    }

    /**
     * SOLID: Single Responsibility - FAZ APENAS a requisição à API Bradesco (seguindo padrão C6)
     * NÃO verifica expiração (responsabilidade separada)
     * Usada pelo REST API e pelo cron
     */
    public static function verify_bradesco_pix_status_internal($order_id, $source = 'layout')
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return array('error' => 'Order not found', 'code' => 404);
        }

        // PREPARAR dados para requisição
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        
        // SECURITY: Get certificates from encoded storage in database
        $cert_content = !empty($settings['certificate_cert_content']) ? $settings['certificate_cert_content'] : '';
        $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';

        // VALIDAR credenciais
        if (empty($client_id) || empty($client_secret)) {
            return array('error' => 'Client ID or Client Secret not configured.', 'code' => 500);
        }
        if (empty($cert_content) || empty($key_content)) {
            return array('error' => 'Certificate not configured.', 'code' => 500);
        }

        $pixTxID = $order->get_meta('_pix_txid');
        if (empty($pixTxID)) {
            return array('status' => 'pending');
        }

        // OBTER token de autenticação
        $access_token = $order->get_meta('_bradesco_auth_token');
        $token_expiration = $order->get_meta('_bradesco_auth_expiration');
        $now = time();

        if (empty($access_token) || empty($token_expiration) || ($now > $token_expiration)) {
            // Criar instância temporária para obter token
            $endpoint = new self();
            $endpoint->settings = $settings;
            $auth_result = $endpoint->get_access_token();

            if (!$auth_result['success']) {
                return array('error' => $auth_result['message'], 'code' => 500);
            }

            $access_token = $auth_result['access_token'];
            $expires_in = 3600; // 1 hora

            $order->update_meta_data('_bradesco_auth_token', $access_token);
            $order->update_meta_data('_bradesco_auth_expiration', $now + $expires_in);
            $order->save();
        }

        // FAZER requisição à API Bradesco
        return self::make_bradesco_api_request($access_token, $cert_content, $key_content, $environment, $pixTxID, $order_id, $source);
    }

    /**
     * SOLID: Single Responsibility - FAZ APENAS a requisição HTTP à API Bradesco (seguindo padrão C6)
     */
    private static function make_bradesco_api_request($access_token, $cert_content, $key_content, $environment, $pixTxID, $order_id, $source = 'layout')
    {
        // URL conforme documentação PIX
        $base_url = ($environment === 'production') 
            ? self::PRODUCTION_BASE_URL 
            : self::SANDBOX_BASE_URL;
            
        $pix_status_url = $base_url . 'v2/cob/' . $pixTxID;

        // Preparar certificados temporários
        $cert_file = null;
        $key_file = null;
        
        if ($cert_content && $key_content) {
            $cert_decoded = base64_decode($cert_content);
            $key_decoded = base64_decode($key_content);
            
            if ($cert_decoded && $key_decoded) {
                $cert_file = tempnam(sys_get_temp_dir(), 'bradesco_status_cert_') . '.pem';
                $key_file = tempnam(sys_get_temp_dir(), 'bradesco_status_key_') . '.key';
                
                file_put_contents($cert_file, $cert_decoded);
                file_put_contents($key_file, $key_decoded);
                
                // Use WP_Filesystem for secure file permissions
                global $wp_filesystem;
                if (empty($wp_filesystem)) {
                    require_once(ABSPATH . '/wp-admin/includes/file.php');
                    WP_Filesystem();
                }
                $wp_filesystem->chmod($cert_file, 0600);
                $wp_filesystem->chmod($key_file, 0600);
            }
        }

        // Hook para adicionar certificados ao cURL (padrão C6)
        if ($cert_file && $key_file) {
            add_action('http_api_curl', function (&$handle, $r) use ($cert_file, $key_file) {
                if (is_readable($cert_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLCERT, $cert_file);
                }
                if (is_readable($key_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLKEY, $key_file);
                }
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the Bradesco Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
            }, 10, 2);
        }

        $response = wp_remote_get($pix_status_url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
                'Accept' => 'application/json'
            ],
            'timeout' => 20,
        ]);

        // Remove hook
        if ($cert_file && $key_file) {
            remove_all_actions('http_api_curl');
        }
        
        // Cleanup temporary files
        if ($cert_file && file_exists($cert_file)) {
            wp_delete_file($cert_file);
        }
        if ($key_file && file_exists($key_file)) {
            wp_delete_file($key_file);
        }

        // PROCESSAR resposta
        if (is_wp_error($response)) {
            return array('error' => 'Pix status error: ' . $response->get_error_message(), 'code' => 500);
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code !== 200) {
            return array('error' => 'API returned HTTP ' . $response_code, 'code' => $response_code);
        }

        $pix_data = json_decode($response_body, true);
        
        // BRADESCO PIX - Status conforme documentação oficial: ATIVA, CONCLUIDA, REMOVIDA_PELO_USUARIO_RECEBEDOR, REMOVIDA_PELO_PSP
        $status_original = !empty($pix_data['status']) ? $pix_data['status'] : 'UNKNOWN';
        $status = strtolower($status_original); // Normalizar para lowercase

        // PROCESSAR pagamento aprovado - APENAS 'CONCLUIDA' representa pagamento efetivado
        if ($status === 'concluida') {
            // SECURITY: the value reported by Bradesco must cover the order total.
            $order_for_check = wc_get_order($order_id);
            if ($order_for_check) {
                $paid = isset($pix_data['pix'][0]['valor']) ? $pix_data['pix'][0]['valor'] : (isset($pix_data['valor']['original']) ? $pix_data['valor']['original'] : null);
                $amount_check = LknPaymentPixForWoocommerceHelper::checkPaidAmount($order_for_check, $paid);
                if (!$amount_check['ok']) {
                    $order_for_check->update_meta_data('_bradesco_amount_mismatch', 1);
                    $order_for_check->add_order_note(sprintf(
                        '[lkn_pix_for_woocommerce_bradesco] ' . __('Payment NOT confirmed: bank reported %1$s but the order total is %2$s.', 'payment-gateway-pix-for-woocommerce'),
                        wc_price($amount_check['received']),
                        wc_price($amount_check['expected'])
                    ));
                    $order_for_check->save();
                    return array('status' => 'concluida', 'amount_mismatch' => true);
                }
            }
            self::complete_payment($order_id, $pixTxID, $source);
            return array('status' => 'concluida');
        }
        
        // Log para outros status importantes
        switch ($status) {
            case 'removida_pelo_usuario_recebedor':
            case 'removida_pelo_psp':
                // PIX foi cancelado/removido
                break;
        }

        return array('status' => $status);
    }

    /**
     * SOLID: Single Responsibility - completa APENAS o pagamento (seguindo padrão C6)
     */
    private static function complete_payment($order_id, $pixTxID, $source = 'layout')
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $current_status = $order->get_status();
        
        if ($current_status === 'pending') {
            // Define a mensagem baseada na origem da confirmação (igual ao C6)
            $messages = array(
                // translators: %1$s is the order value, %2$s is the PIX transaction ID (TxID)
                'cron'    => __('Payment completed via PIX Bradesco Cron. TxID: %2$s. Order Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
                // translators: %1$s is the order value, %2$s is the PIX transaction ID (TxID)
                'layout'  => __('Payment completed via PIX Bradesco Layout. TxID: %2$s. Order Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
                // translators: %1$s is the order value, %2$s is the PIX transaction ID (TxID)
                'webhook' => __('Payment completed via PIX Bradesco Webhook (verified with Bradesco). TxID: %2$s. Order Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
            );
            
            $message_template = isset($messages[$source]) ? $messages[$source] : $messages['layout'];
            
            $order->payment_complete();
            $order->update_status('processing');
            $order->add_order_note(
                '[lkn_pix_for_woocommerce_bradesco] ' . sprintf(
                    $message_template,
                    wc_price($order->get_total()),
                    $pixTxID
                )
            );
            $order->save();
        }
    }

    /**
     * Verifica status do PIX via consulta direta (DEPRECATED - usar check_bradesco_pix_payment_status)
     */
    public function check_pix_status($order_id)
    {
        // Redirecionar para novo método estático
        return self::check_bradesco_pix_payment_status($order_id);
    }
    
    /**
     * Cancela verificação de status (DEPRECATED - usar unschedule_bradesco_pix_check)
     */
    private function cancel_status_check($order_id)
    {
        return self::unschedule_bradesco_pix_check($order_id);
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

        // URL correta conforme documentação PIX (sem /pix/ no path)
        $pix_url = ($this->settings['environment'] === 'production') 
            ? self::PRODUCTION_BASE_URL . 'v2/cob/' . $txid
            : self::SANDBOX_BASE_URL . 'v2/cob/' . $txid;
            
        $response = $this->make_curl_request_with_mtls(
            'GET',
            $pix_url,
            null,
            array(
                'Authorization: Bearer ' . $token_result['access_token'],
                'Content-Type: application/json',
                'Accept: application/json'
            )
        );

        if (!$response['success']) {
            return $response;
        }

        return array(
            'success' => true,
            'status' => $response['data']['status'] ?? 'UNKNOWN',
            'full_response' => $response['data']
        );
    }

    /**
     * Obtém token de acesso OAuth2 com cache (1 hora de validade)
     */
    private function get_access_token()
    {
        // Verificar cache de token (1 hora)
        $cache_key = md5($this->settings['client_id'] . $this->settings['client_secret']);
        if (isset(self::$token_cache[$cache_key]) && 
            self::$token_cache[$cache_key]['expires'] > time()) {
            return array(
                'success' => true,
                'access_token' => self::$token_cache[$cache_key]['token']
            );
        }
        
        // Usar padrão C6 PIX - wp_remote_post com http_api_curl hook
        $token_url = ($this->settings['environment'] === 'production') 
            ? self::PRODUCTION_TOKEN_URL 
            : self::SANDBOX_TOKEN_URL;
            
        $basic_auth = base64_encode($this->settings['client_id'] . ':' . $this->settings['client_secret']);
        $parsed_url = wp_parse_url($token_url);
        $base_url_host = !empty($parsed_url['host']) ? $parsed_url['host'] : '';
        
        // Preparar certificados temporários para mTLS
        $cert_file = null;
        $key_file = null;
        
        if (!empty($this->settings['certificate_cert_content']) && !empty($this->settings['certificate_key_content'])) {
            $cert_content = base64_decode($this->settings['certificate_cert_content']);
            $key_content = base64_decode($this->settings['certificate_key_content']);
            
            if ($cert_content && $key_content) {
                $cert_file = tempnam(sys_get_temp_dir(), 'bradesco_cert_') . '.pem';
                $key_file = tempnam(sys_get_temp_dir(), 'bradesco_key_') . '.key';
                
                file_put_contents($cert_file, $cert_content);
                file_put_contents($key_file, $key_content);
                self::set_secure_permission($cert_file);
                self::set_secure_permission($key_file);
            }
        }
        
        // Hook para adicionar certificados ao cURL (padrão C6 PIX)
        if ($cert_file && $key_file) {
            add_action('http_api_curl', function (&$handle, $r) use ($cert_file, $key_file) {
                if (is_readable($cert_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLCERT, $cert_file);
                }
                if (is_readable($key_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLKEY, $key_file);
                }
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the Bradesco Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
            }, 10, 2);
        }
        
        // wp_remote_post com apenas grant_type no body (padrão C6)
        $response = wp_remote_post($token_url, [
            'headers' => [
                'Authorization' => 'Basic ' . $basic_auth,
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Host'          => $base_url_host
            ],
            'body'    => 'grant_type=client_credentials',
            'timeout' => 30,
        ]);
        
        // Remove o hook para não afetar outras requisições
        if ($cert_file && $key_file) {
            remove_all_actions('http_api_curl');
        }
        
        // Cleanup temporary files
        if ($cert_file && file_exists($cert_file)) {
            wp_delete_file($cert_file);
        }
        if ($key_file && file_exists($key_file)) {
            wp_delete_file($key_file);
        }
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => 'Connection error: ' . $response->get_error_message()
            );
        }
        
        $response_body = wp_remote_retrieve_body($response);
        $status_code = wp_remote_retrieve_response_code($response);
        
        $data = json_decode($response_body, true);

        if ($status_code < 200 || $status_code >= 300) {
            $error_message = isset($data['error_description']) 
                ? $data['error_description'] 
                : (isset($data['message']) ? $data['message'] : 'Unknown error');
                
            return array(
                'success' => false,
                'message' => $error_message
            );
        }
        
        if (!isset($data['access_token'])) {
            return array(
                'success' => false,
                'message' => 'No access token received'
            );
        }
        
        // Cache do token por 1 hora (3600 segundos)
        $access_token = $data['access_token'];
        self::$token_cache[$cache_key] = array(
            'token' => $access_token,
            'expires' => time() + 3600 // 1 hora
        );
        
        return array(
            'success' => true,
            'access_token' => $access_token
        );
    }

    /**
     * Faz requisição com mTLS usando WordPress HTTP API (padrão C6 seguindo diretrizes Bradesco)
     */
    private function make_curl_request_with_mtls($method, $url, $data = null, $headers = array(), $is_form_data = false)
    {
        // Criar certificados temporários para mTLS
        $cert_file = false;
        $key_file = false;
        
        if (!empty($this->settings['certificate_cert_content'])) {
            $cert_file = $this->create_temp_certificate($this->settings['certificate_cert_content'], '.pem');
        }
        
        if (!empty($this->settings['certificate_key_content'])) {
            $key_file = $this->create_temp_certificate($this->settings['certificate_key_content'], '.key');
        }

        // Converter headers array para formato wp_remote_request
        $wp_headers = array();
        foreach ($headers as $header) {
            $parts = explode(':', $header, 2);
            if (count($parts) === 2) {
                $wp_headers[trim($parts[0])] = trim($parts[1]);
            }
        }

        // Hook para adicionar certificados ao cURL (padrão C6 PIX)
        if ($cert_file && $key_file && file_exists($cert_file) && file_exists($key_file)) {
            add_action('http_api_curl', function (&$handle, $r) use ($cert_file, $key_file) {
                if (is_readable($cert_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLCERT, $cert_file);
                }
                if (is_readable($key_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLKEY, $key_file);
                }
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the Bradesco Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
            }, 10, 2);
        }

        $args = array(
            'method' => $method,
            'headers' => $wp_headers,
            'timeout' => 30,
            'user-agent' => 'WordPress/PIX-Gateway-Bradesco/1.0',
            'sslverify' => true,
        );

        if ($data) {
            if ($is_form_data) {
                $args['body'] = http_build_query($data);
            } else {
                $args['body'] = json_encode($data);
            }
        }

        $response = wp_remote_request($url, $args);

        // Remove hook para não afetar outras requisições
        if ($cert_file && $key_file) {
            remove_all_actions('http_api_curl');
        }
        
        // Limpar certificados temporários
        if ($cert_file && file_exists($cert_file)) {
            wp_delete_file($cert_file);
        }
        if ($key_file && file_exists($key_file)) {
            wp_delete_file($key_file);
        }

        // Processar resposta WordPress
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => __('Connection error with Bradesco API: ', 'payment-gateway-pix-for-woocommerce') . $response->get_error_message()
            );
        }
        
        $http_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $data_response = json_decode($response_body, true);

        if ($http_code >= 200 && $http_code < 300) {
            return array(
                'success' => true,
                'data' => $data_response,
                'method_used' => $method,
                'http_code' => $http_code
            );
        } else {
            // Tratamento especial para resposta vazia
            if (empty($response_body)) {
                return array(
                    'success' => false,
                    'message' => 'Empty response from Bradesco API (HTTP ' . $http_code . ')'
                );
            }
            
            $error_message = isset($data_response['error_description']) 
                ? $data_response['error_description'] 
                : (isset($data_response['message']) ? $data_response['message'] : 'HTTP ' . $http_code . ' error');
            
            return array(
                'success' => false,
                'message' => $error_message,
                'http_code' => $http_code,
                'response_body' => $response_body
            );
        }
    }

    /**
     * Faz requisição para API do Bradesco com autenticação OAuth2 simples
     */
    private function make_api_request($method, $endpoint, $data = null, $headers = array(), $is_form_data = false)
    {
        $base_url = ($this->settings['environment'] === 'production') 
            ? self::PRODUCTION_BASE_URL 
            : self::SANDBOX_BASE_URL;

        $url = $base_url . $endpoint;

        $args = array(
            'method' => $method,
            'headers' => $headers,
            'timeout' => 60, // Increased timeout for better connectivity
            'sslverify' => false, // Temporarily disable SSL verification for testing
            'user-agent' => 'WordPress/PIX-Gateway-Bradesco/1.0',
        );

        if ($data) {
            if ($is_form_data) {
                $args['body'] = http_build_query($data);
                if (!isset($args['headers']['Content-Type'])) {
                    $args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
                }
            } else {
                $args['body'] = json_encode($data);
                if (!isset($args['headers']['Content-Type'])) {
                    $args['headers']['Content-Type'] = 'application/json';
                }
            }
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => __('Connection error with Bradesco API.', 'payment-gateway-pix-for-woocommerce')
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        $data = json_decode($body, true);

        if ($status_code >= 200 && $status_code < 300) {
            return array(
                'success' => true,
                'data' => $data
            );
        } else {
            $error_message = isset($data['error_description']) 
                ? $data['error_description'] 
                : (isset($data['message']) ? $data['message'] : 'Unknown error');
            
            return array(
                'success' => false,
                'message' => $error_message
            );
        }
    }

    /**
     * Criar cobrança PIX no Bradesco (OAuth2 simples)
     */
    public static function create_pix_charge($client_id, $client_secret, $base_url, $pix_key, $order, $extra_data)
    {        
        // Usar URLs corretas conforme documentação oficial
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
        $environment = isset($settings['environment']) ? $settings['environment'] : 'sandbox';
        $token_url = ($environment === 'production') 
            ? self::PRODUCTION_TOKEN_URL 
            : self::SANDBOX_TOKEN_URL;
        
        $api_base_url = ($environment === 'production') 
            ? self::PRODUCTION_BASE_URL 
            : self::SANDBOX_BASE_URL;

        // Obter token OAuth2 com mTLS (igual ao teste funcional)
        $basic_auth = base64_encode($client_id . ':' . $client_secret);
        $parsed_url = wp_parse_url($token_url);
        $base_url_host = !empty($parsed_url['host']) ? $parsed_url['host'] : '';
        
        // Preparar certificados temporários para mTLS (igual ao teste funcional)
        $cert_file = null;
        $key_file = null;
        
        if (!empty($settings['certificate_cert_content']) && !empty($settings['certificate_key_content'])) {
            $cert_content = base64_decode($settings['certificate_cert_content']);
            $key_content = base64_decode($settings['certificate_key_content']);
            
            if ($cert_content && $key_content) {
                $cert_file = tempnam(sys_get_temp_dir(), 'bradesco_create_cert_') . '.pem';
                $key_file = tempnam(sys_get_temp_dir(), 'bradesco_create_key_') . '.key';
                
                file_put_contents($cert_file, $cert_content);
                file_put_contents($key_file, $key_content);
                self::set_secure_permission($cert_file);
                self::set_secure_permission($key_file);
            }
        }
        
        // Hook para adicionar certificados ao cURL (padrão mTLS funcional)
        if ($cert_file && $key_file) {
            add_action('http_api_curl', function (&$handle, $r) use ($cert_file, $key_file) {
                if (is_readable($cert_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLCERT, $cert_file);
                }
                if (is_readable($key_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLKEY, $key_file);
                }
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the Bradesco Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
            }, 10, 2);
        }
        
        $token_args = array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Authorization' => 'Basic ' . $basic_auth,
                'Host' => $base_url_host
            ),
            'body' => 'grant_type=client_credentials', // Apenas grant_type (padrão C6)
            'timeout' => 30,
            'sslverify' => true,
            'user-agent' => 'WordPress/PIX-Gateway-Bradesco/1.0',
        );

        $token_response = wp_remote_post($token_url, $token_args);
        
        // Remove o hook para não afetar outras requisições
        if ($cert_file && $key_file) {
            remove_all_actions('http_api_curl');
        }
        
        // Cleanup temporary files
        if ($cert_file && file_exists($cert_file)) {
            wp_delete_file($cert_file);
        }
        if ($key_file && file_exists($key_file)) {
            wp_delete_file($key_file);
        }

        // Log resultado da primeira tentativa
        if (is_wp_error($token_response)) {
            return array('error' => 'Connection error during token request');
        }

        $token_status = wp_remote_retrieve_response_code($token_response);
        $token_body = wp_remote_retrieve_body($token_response);
        
        $token_data = json_decode($token_body, true);

        if ($token_status < 200 || $token_status >= 300) {
            $error_msg = isset($token_data['error_description']) ? $token_data['error_description'] : 'Token request failed';
            return array('error' => $error_msg);
        }

        if (!isset($token_data['access_token'])) {
            return array('error' => 'No access token received');
        }

        $access_token = $token_data['access_token'];

        // Gerar dados da cobrança (usando formato plano como esperado pela API)
        $txid = 'BRA' . $order->get_id() . time() . substr(md5(uniqid()), 0, 6);
        $expiry_unix = time() + ($extra_data['expiration'] ?? 3600); // 1h default para Bradesco
        
        // Usar valores do sandbox se estiver em ambiente de teste
        if ($environment === 'sandbox') {
            // JSON COMPLETO conforme validação da API (incluindo campos obrigatórios)
            $charge_data = array(
                'calendario' => array(
                    'expiracao' => 3600 // Valor padrão do default.json
                ),
                'valor' => array(
                    'original' => '1.00', // Valor padrão do default.json
                    'modalidadeAlteracao' => 0 // Campo obrigatório conforme validação API
                ),
                'chave' => 'b3bdd4e4-7cdc-41c1-bd70-7842d987d79', // SEM 'f' final (correção da validação)
                'solicitacaoPagador' => 'Teste Bradesco PIX - Pedido #' . $order->get_id() // Campo obrigatório
            );
        } else {
            // Produção - usar dados reais do pedido (estrutura completa)
            $charge_data = array(
                'calendario' => array(
                    'expiracao' => ($extra_data['expiration'] ?? 3600)
                ),
                'devedor' => array(
                    'cpf' => preg_replace('/[^0-9]/', '', $extra_data['cpf_cnpj_value']),
                    'nome' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name()
                ),
                'valor' => array(
                    'original' => number_format($order->get_total(), 2, '.', ''),
                    'modalidadeAlteracao' => 0
                ),
                'chave' => $pix_key,
                'solicitacaoPagador' => 'Pedido #' . $order->get_id()
            );
        }
        
        // WordPress HTTP API com certificados mTLS
        $charge_url = $api_base_url . 'v2/cob';
        
        // Preparar certificados temporários para mTLS na criação da cobrança
        $cert_file = null;
        $key_file = null;
        
        if (!empty($settings['certificate_cert_content']) && !empty($settings['certificate_key_content'])) {
            $cert_content = base64_decode($settings['certificate_cert_content']);
            $key_content = base64_decode($settings['certificate_key_content']);
            
            if ($cert_content && $key_content) {
                $cert_file = tempnam(sys_get_temp_dir(), 'bradesco_charge_cert_') . '.pem';
                $key_file = tempnam(sys_get_temp_dir(), 'bradesco_charge_key_') . '.key';
                
                file_put_contents($cert_file, $cert_content);
                file_put_contents($key_file, $key_content);
                self::set_secure_permission($cert_file);
                self::set_secure_permission($key_file);
            }
        }
        
        // Hook para adicionar certificados ao cURL (padrão C6 PIX)
        if ($cert_file && $key_file) {
            add_action('http_api_curl', function (&$handle, $r) use ($cert_file, $key_file) {
                if (is_readable($cert_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLCERT, $cert_file);
                }
                if (is_readable($key_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLKEY, $key_file);
                }
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the Bradesco Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
            }, 10, 2);
        }
        
        // Usar wp_remote_post (padrão C6) em vez de cURL direto
        $charge_response = wp_remote_post($charge_url, array(
            'method' => 'POST',
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($charge_data),
            'timeout' => 60,
            'user-agent' => 'WordPress/PIX-Gateway-Bradesco/1.0',
            'sslverify' => true,
        ));
        
        // Remove o hook para não afetar outras requisições
        if ($cert_file && $key_file) {
            remove_all_actions('http_api_curl');
        }
        
        // Limpar certificados temporários
        if ($cert_file && file_exists($cert_file)) {
            wp_delete_file($cert_file);
        }
        if ($key_file && file_exists($key_file)) {
            wp_delete_file($key_file);
        }
        
        if (is_wp_error($charge_response)) {
            return array('error' => 'Connection error during charge creation: ' . $charge_response->get_error_message());
        }
        
        $charge_status = wp_remote_retrieve_response_code($charge_response);
        $charge_body = wp_remote_retrieve_body($charge_response);
        
        $charge_result = json_decode($charge_body, true);

        if ($charge_status < 200 || $charge_status >= 300) {
            $error_msg = isset($charge_result['message']) ? $charge_result['message'] : 'Charge creation failed';
            return array('error' => $error_msg);
        }
        
        return array(
            'pixCopiaECola' => $charge_result['pixCopiaECola'] ?? '',
            'txid' => $charge_result['txid'] ?? $txid, // Usar TXID da resposta (pode ser modificado pela API)
            'qrcode' => $charge_result['qrcode'] ?? '',
            'location' => $charge_result['location'] ?? '',
            'status' => $charge_result['status'] ?? 'ATIVA'
        );
    }

    /**
     * Testar conectividade da API Bradesco
     */
    public static function test_api_connectivity($client_id, $client_secret, $base_url)
    {
        // Usar URLs corretas conforme documentação oficial
        $environment = 'sandbox'; // Padrão sandbox para testes
        $token_url = ($environment === 'production') 
            ? self::PRODUCTION_TOKEN_URL 
            : self::SANDBOX_TOKEN_URL;

        // Teste de autenticação OAuth2 seguindo padrão C6 PIX (mTLS + wp_remote_post)
        $basic_auth = base64_encode($client_id . ':' . $client_secret);
        $parsed_url = wp_parse_url($token_url);
        $base_url_host = !empty($parsed_url['host']) ? $parsed_url['host'] : '';
        
        // Carregar certificados das configurações (se existirem)
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
        $cert_file = null;
        $key_file = null;
        
        if (!empty($settings['certificate_cert_content']) && !empty($settings['certificate_key_content'])) {
            // Criar arquivos temporários para certificados
            $cert_content = base64_decode($settings['certificate_cert_content']);
            $key_content = base64_decode($settings['certificate_key_content']);
            
            if ($cert_content && $key_content) {
                $cert_file = tempnam(sys_get_temp_dir(), 'bradesco_cert_') . '.pem';
                $key_file = tempnam(sys_get_temp_dir(), 'bradesco_key_') . '.key';
                
                file_put_contents($cert_file, $cert_content);
                file_put_contents($key_file, $key_content);
                self::set_secure_permission($cert_file);
                self::set_secure_permission($key_file);
            }
        }
        
        // Hook para adicionar certificados ao cURL (padrão C6 PIX)
        if ($cert_file && $key_file) {
            add_action('http_api_curl', function (&$handle, $r) use ($cert_file, $key_file) {
                if (is_readable($cert_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLCERT, $cert_file);
                }
                if (is_readable($key_file)) {
                    // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                    // This is necessary for secure authentication with the Bradesco Bank Pix API.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                    curl_setopt($handle, CURLOPT_SSLKEY, $key_file);
                }
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the Bradesco Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with Bradesco Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
            }, 10, 2);
        }
        
        // Usar wp_remote_post (padrão C6 PIX) com apenas grant_type no body
        $response = wp_remote_post($token_url, [
            'headers' => [
                'Authorization' => 'Basic ' . $basic_auth,
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Host'          => $base_url_host
            ],
            'body'    => 'grant_type=client_credentials',
            'timeout' => 30,
        ]);
        
        // Remove o hook para não afetar outras requisições
        if ($cert_file && $key_file) {
            remove_all_actions('http_api_curl');
        }
        
        // Cleanup temporary files
        if ($cert_file && file_exists($cert_file)) {
            wp_delete_file($cert_file);
        }
        if ($key_file && file_exists($key_file)) {
            wp_delete_file($key_file);
        }
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'data' => array(
                    'status' => 'error',
                    'message' => "❌ Connection error with Bradesco API\n\n🔐 Error: " . $response->get_error_message() . "\n📜 Check server connectivity"
                ),
                'environment' => $environment,
                'details' => array('error' => $response->get_error_message())
            );
        }
        
        $response_body = wp_remote_retrieve_body($response);
        $status_code = wp_remote_retrieve_response_code($response);
        
        $data = json_decode($response_body, true);

        if ($status_code < 200 || $status_code >= 300) {
            $error_message = isset($data['error_description']) 
                ? $data['error_description'] 
                : (isset($data['message']) ? $data['message'] : 'Unknown error');
                
            return array(
                'success' => false,
                'data' => array(
                    'status' => 'error',
                    'message' => "❌ OAuth2 authentication failed\n\n🔐 Error: " . $error_message . "\n📜 Check Client ID and Secret"
                ),
                'environment' => $environment,
                'details' => array('error' => $error_message)
            );
        }

        if (!isset($data['access_token'])) {
            return array(
                'success' => false,
                'data' => array(
                    'status' => 'error',
                    'message' => "❌ No access token received\n\n🔐 Server did not return token\n📜 Check API credentials"
                ),
                'environment' => $environment,
                'details' => array('error' => 'No access token in response')
            );
        }
        
        // Se certificados estão configurados, testar criação de cobrança também
        if (!empty($settings['certificate_cert_content']) && !empty($settings['certificate_key_content'])) {
            
            // Criar instância temporária para teste de cobrança
            $endpoint = new self();
            $endpoint->settings = $settings;
            
            $charge_test = $endpoint->test_pix_charge_creation($data['access_token']);
            
            if ($charge_test['success']) {
                // Estrutura correta esperada pelo JavaScript 
                return array(
                    'success' => true,
                    'data' => array(
                        'status' => 'success',
                        'message' => "✅ Bradesco PIX integration test complete!\n\n🔐 OAuth2 authentication working\n🌐 Environment: " . ucfirst($environment) . "\n🔑 Access token received\n💰 PIX test charge created\n💳 Test amount: R$ " . ($charge_test['amount'] ?? '1.00') . "\n🆔 TXID: " . ($charge_test['txid'] ?? 'N/A') . "\n\n📱 QR Code generated successfully!\nScan the QR Code below to test payment:",
                        'qrcode_url' => $charge_test['qr_code'] ?? '',
                        'pix_code' => $charge_test['pix_code'] ?? '',
                        'txid' => $charge_test['txid'] ?? '',
                        'test_amount' => 'R$ ' . ($charge_test['amount'] ?? '1.00'),
                        'environment' => $environment
                    )
                );
            }
        }
        
        // Resposta de sucesso sem QR Code
        return array(
            'success' => true,
            'data' => array(
                'status' => 'success',
                'message' => "✅ Bradesco integration test successful!\n\n🔐 OAuth2 authentication working\n🌐 Environment: " . ucfirst($environment) . "\n🔑 Access token received\nℹ️ PIX charge creation requires minimal payload (default.json)", 
                'environment' => $environment
            )
        );
    }
    
    /**
     * Testar conectividade com certificados mTLS
     */
    public function test_api_connectivity_with_certificates($settings)
    {
        $this->settings = $settings;
        
        if (empty($settings['certificate_cert_content'])) {
            return array(
                'success' => false,
                'data' => array(
                    'status' => 'error',
                    'message' => "❌ Certificate not configured\n\n📋 Missing certificate file\n📜 Upload .pem certificate first"
                )
            );
        }
        
        if (empty($settings['certificate_key_content'])) {
            return array(
                'success' => false,
                'data' => array(
                    'status' => 'error',
                    'message' => "❌ Private key not configured\n\n🔑 Missing private key file\n📜 Upload .key private key first"
                )
            );
        }
        
        // Tentar obter token com mTLS
        $token_result = $this->get_access_token();
        
        if ($token_result['success']) {
            
            // Fazer teste completo com criação de cobrança PIX
            $charge_test_result = $this->test_pix_charge_creation($token_result['access_token']);
            
            if ($charge_test_result['success']) {
                // Estrutura correta esperada pelo JavaScript
                return array(
                    'success' => true,
                    'data' => array(
                        'status' => 'success',
                        'message' => "✅ Bradesco PIX integration test complete!\n\n🔐 mTLS authentication working\n📜 Certificates configured correctly\n🌐 Environment: " . ucfirst($settings['environment']) . "\n🔑 Access token received\n💰 PIX charge created successfully\n💳 Test amount: R$ " . ($charge_test_result['amount'] ?? '1.00') . "\n🆔 TXID: " . ($charge_test_result['txid'] ?? 'N/A') . "\n\n📱 QR Code generated successfully!\nScan the QR Code below to test payment:",
                        'qrcode_url' => $charge_test_result['qr_code'] ?? '',
                        'pix_code' => $charge_test_result['pix_code'] ?? '',
                        'txid' => $charge_test_result['txid'] ?? '',
                        'test_amount' => 'R$ ' . ($charge_test_result['amount'] ?? '1.00'),
                        'environment' => $settings['environment']
                    )
                );
            } else {
                // Estrutura de erro correta para o JavaScript
                return array(
                    'success' => false,
                    'data' => array(
                        'status' => 'error',
                        'message' => "⚠️ Authentication OK, but charge creation failed\n\n✅ mTLS authentication working\n✅ Certificates configured correctly\n❌ Charge creation error: " . $charge_test_result['message']
                    )
                );
            }
        } else {
            return array(
                'success' => false,
                'data' => array(
                    'status' => 'error', 
                    'message' => "❌ mTLS authentication failed\n\n🔐 Error: " . $token_result['message'] . "\n📜 Check certificate configuration"
                )
            );
        }
    }

    /**
     * Testar criação de cobrança PIX completa
     */
    private function test_pix_charge_creation($access_token)
    {
        // JSON MÍNIMO para sandbox (apenas campos obrigatórios do default.json)
        $test_txid = 'TEST' . time() . substr(md5(uniqid()), 0, 8);
        $test_amount = '1.00'; // Valor padrão do default.json
        
        // Estrutura COMPLETA com campos obrigatórios conforme validação API
        $charge_data = array(
            'calendario' => array(
                'expiracao' => 3600 // Valor padrão do default.json
            ),
            'valor' => array(
                'original' => $test_amount, // Usar valor do teste
                'modalidadeAlteracao' => 0 // Campo obrigatório conforme validação API
            ),
            'chave' => 'b3bdd4e4-7cdc-41c1-bd70-7842d987d79', // SEM 'f' final (correção)
            'solicitacaoPagador' => 'Teste Bradesco PIX - TXID: ' . $test_txid // Campo obrigatório
        );

        // URL conforme documentação oficial (SEM TXID na URL)
        $charge_url = ($this->settings['environment'] === 'production') 
            ? self::PRODUCTION_BASE_URL . 'v2/cob'
            : self::SANDBOX_BASE_URL . 'v2/cob';

        $response = $this->make_curl_request_with_mtls(
            'POST', // Método POST conforme documentação
            $charge_url,
            $charge_data,
            array(
                'Authorization: Bearer ' . $access_token,
                'Content-Type: application/json'
            )
        );

        if (!$response['success']) {
            return array(
                'success' => false,
                'message' => $response['message']
            );
        }

        $charge_result = $response['data'];

        // Verificar se recebeu o pixCopiaECola
        if (!empty($charge_result['pixCopiaECola'])) {
            // Gerar QR Code
            $qr_code_url = $this->generate_qr_code_url($charge_result['pixCopiaECola']);
            
            return array(
                'success' => true,
                'txid' => $charge_result['txid'], // Usar TXID da resposta
                'pix_code' => $charge_result['pixCopiaECola'],
                'qr_code' => $qr_code_url,
                'amount' => $test_amount, // Usar valor do teste
                'status' => $charge_result['status'] ?? 'ATIVA',
                'message' => 'Test PIX charge created successfully'
            );
        } else {
            return array(
                'success' => true, // Pode ter sido criada mesmo sem o pixCopiaECola
                'txid' => $charge_result['txid'] ?? $test_txid,
                'message' => 'PIX charge created (sandbox environment)', 
                'sandbox_response' => $charge_result,
                'amount' => $test_amount
            );
        }
    }

    /**
     * Gerar URL do QR Code
     */
    private function generate_qr_code_url($pix_code)
    {
        $qr_service_url = 'https://api.qrserver.com/v1/create-qr-code/';
        
        $qr_params = array(
            'size' => '200x200',
            'data' => urlencode($pix_code),
            'format' => 'png',
            'bgcolor' => 'ffffff',
            'color' => '000000'
        );

        return $qr_service_url . '?' . http_build_query($qr_params);
    }

    /**
     * WEBHOOK: Register webhook with Bradesco Bank API
     * 
     * @return array Result with success/error status and message
     */
    public static function register_webhook()
    {
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
        
        // Validate required settings
        $required_fields = ['client_id', 'client_secret', 'pix_key'];
        foreach ($required_fields as $field) {
            if (empty($settings[$field])) {
                return array(
                    'success' => false,
                    'error' => sprintf(
                        // translators: %s is the name of the missing field
                        __('Missing required field: %s. Please configure all Bradesco settings first.', 'payment-gateway-pix-for-woocommerce'),
                        $field
                    )
                );
            }
        }
        
        // Validate certificates are present
        if (empty($settings['certificate_cert_content']) || empty($settings['certificate_key_content'])) {
            return array(
                'success' => false,
                'error' => __('Certificate files (.pem/.key) are required for Bradesco mTLS authentication. Please upload your certificates first.', 'payment-gateway-pix-for-woocommerce')
            );
        }
        
        $environment = $settings['environment'] ?? 'production';
        $base_url = ($environment === 'production') 
            ? self::PRODUCTION_BASE_URL 
            : self::SANDBOX_BASE_URL;
        
        $webhook_url = get_rest_url(null, 'pixforwoo/bradesco_pix_webhook');
        $pix_key = $settings['pix_key'];
        
        $is_debug = isset($settings['debug']) && $settings['debug'] === 'yes';
        // Create temporary instance to use existing methods
        $endpoint = new self();
        $endpoint->settings = $settings;
        
        // Get OAuth2 access token with mTLS
        $token_result = $endpoint->get_access_token();
        
        if (!$token_result['success']) {
            return array(
                'success' => false,
                'error' => __('Authentication failed: ', 'payment-gateway-pix-for-woocommerce') . $token_result['message']
            );
        }
        
        $access_token = $token_result['access_token'];
        
        // Prepare webhook data (Bradesco official format)
        $webhook_data = array(
            'webhookUrl' => $webhook_url
        );
        
        // Webhook endpoint following Bradesco official documentation: /v2/webhook/{chave_pix}
        $webhook_endpoint = $base_url . 'v2/webhook/' . urlencode($pix_key);
        
        // Make webhook registration request with mTLS
        // Use PUT as per official Bradesco documentation
        $response = $endpoint->make_curl_request_with_mtls(
            'PUT', // Official Bradesco method per documentation
            $webhook_endpoint,
            $webhook_data,
            array(
                'Authorization: Bearer ' . $access_token,
                'Content-Type: application/json',
                'Accept: application/json'
            )
        );
        
        // If PUT fails, try POST as fallback (some environments may differ)
        if (!$response['success'] && isset($response['http_code']) && $response['http_code'] == 405) {
            
            $response = $endpoint->make_curl_request_with_mtls(
                'POST',
                $webhook_endpoint,
                $webhook_data,
                array(
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json',
                    'Accept: application/json'
                )
            );
        }
        
        if (!$response['success']) {
            if ($is_debug) {
                // Webhook registration failed - handle silently
            }
            
            // Provide specific error message for 405 errors based on official docs
            $error_message = $response['message'];
            if (isset($response['http_code']) && $response['http_code'] == 405) {
                $error_message = __('Bradesco webhook registration failed. In production, you must register your SSL certificate with Bradesco at governancaapis@bradesco.com.br before webhook registration will work. In sandbox, check your credentials.', 'payment-gateway-pix-for-woocommerce');
            }
            
            return array(
                'success' => false,
                'error' => __('Webhook registration failed: ', 'payment-gateway-pix-for-woocommerce') . $error_message
            );
        }
        
        // Check response data
        $response_data = $response['data'] ?? array();
        
        // Determine which method was successful for logging  
        $successful_method = 'PUT'; // Default to official method
        if (isset($response['method_used'])) {
            $successful_method = $response['method_used'];
        }
        
        $success_message = __('✅ Webhook registered successfully with Bradesco Bank following official documentation!', 'payment-gateway-pix-for-woocommerce');
        
        // Add method info to success message if in debug mode
        if ($is_debug) {
            // translators: %s is the API method used for webhook registration
            $success_message .= ' ' . sprintf(__('(Method: %s as per Bradesco docs)', 'payment-gateway-pix-for-woocommerce'), $successful_method);
        }
        
        return array(
            'success' => true,
            'message' => $success_message,
            'webhook_url' => $webhook_url,
            'environment' => $environment,
            'pix_key' => $pix_key,
            'method_used' => $successful_method,
            'response_data' => $response_data
        );
    }

    /**
     * WEBHOOK: Check webhook status with Bradesco Bank API
     * 
     * @return array Result with success/error status and message
     */
    public static function get_webhook_status()
    {
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
        
        // Check local status first
        $webhook_status = get_option('lkn_bradesco_webhook_status', []);
        
        if (!empty($webhook_status['registered']) && $webhook_status['registered'] === 'yes') {
            // Local status indicates registered - verify with API if credentials are available
            if (!empty($settings['client_id']) && !empty($settings['client_secret']) && !empty($settings['pix_key'])) {
                
                $environment = $settings['environment'] ?? 'production';
                $base_url = ($environment === 'production') 
                    ? self::PRODUCTION_BASE_URL 
                    : self::SANDBOX_BASE_URL;
                
                $pix_key = $settings['pix_key'];
                $is_debug = isset($settings['debug']) && $settings['debug'] === 'yes';
                
                try {
                    // Create temporary instance to use existing methods
                    $endpoint = new self();
                    $endpoint->settings = $settings;
                    
                    // Get OAuth2 access token with mTLS
                    $token_result = $endpoint->get_access_token();
                    
                    if ($token_result['success']) {
                        $access_token = $token_result['access_token'];
                        
                        // Webhook status endpoint following PIX standard: /v2/pix/webhook/{chave}
                        $webhook_endpoint = $base_url . 'v2/pix/webhook/' . urlencode($pix_key);
                        
                        // Make GET request to check webhook status (try GET first, then POST)
                        $response = $endpoint->make_curl_request_with_mtls(
                            'GET',
                            $webhook_endpoint,
                            null,
                            array(
                                'Authorization: Bearer ' . $access_token,
                                'Accept: application/json'
                            )
                        );
                        
                        // If GET fails with 405, Bradesco might use POST for status check too
                        if (!$response['success'] && isset($response['http_code']) && $response['http_code'] == 405) {
                            
                            $response = $endpoint->make_curl_request_with_mtls(
                                'POST',
                                $webhook_endpoint,
                                null,
                                array(
                                    'Authorization: Bearer ' . $access_token,
                                    'Content-Type: application/json',
                                    'Accept: application/json'
                                )
                            );
                        }
                        
                        if ($response['success']) {
                            $response_data = $response['data'] ?? array();
                            $registered_webhook_url = $response_data['webhookUrl'] ?? '';
                            
                            if (!empty($registered_webhook_url)) {
                                return array(
                                    'success' => true,
                                    'status' => 'registered',
                                    'message' => sprintf(
                                        // translators: %1$s is the registration timestamp, %2$s is the registered webhook URL
                                        __('✅ Webhook active on Bradesco Bank (Registered: %1$s)\n📡 URL: %2$s', 'payment-gateway-pix-for-woocommerce'),
                                        $webhook_status['registered_at'] ?? __('unknown date', 'payment-gateway-pix-for-woocommerce'),
                                        $registered_webhook_url
                                    ),
                                    'webhook_url' => $registered_webhook_url,
                                    'registered_at' => $webhook_status['registered_at'] ?? '',
                                    'api_verified' => true
                                );
                            } else {
                                // API says no webhook is registered - update local status
                                delete_option('lkn_bradesco_webhook_status');
                                
                                return array(
                                    'success' => true,
                                    'status' => 'not_registered',
                                    'message' => __('⚠️ Webhook not found on Bradesco Bank. Local status updated.', 'payment-gateway-pix-for-woocommerce'),
                                    'webhook_url' => get_rest_url(null, 'pixforwoo/bradesco_pix_webhook'),
                                    'api_verified' => true
                                );
                            }
                        } else {
                            // API error - return local status with warning
                            return array(
                                'success' => true,
                                'status' => 'registered',
                                'message' => sprintf(
                                    // translators: %s is the registration timestamp
                                    __('✅ Webhook registered locally on %s\n⚠️ Unable to verify with Bradesco API at this time', 'payment-gateway-pix-for-woocommerce'),
                                    $webhook_status['registered_at'] ?? __('unknown date', 'payment-gateway-pix-for-woocommerce')
                                ),
                                'webhook_url' => $webhook_status['webhook_url'] ?? '',
                                'registered_at' => $webhook_status['registered_at'] ?? '',
                                'api_verified' => false
                            );
                        }
                    } else {
                        // Authentication failed - return local status
                        return array(
                            'success' => true,
                            'status' => 'registered',
                            'message' => sprintf(
                                // translators: %s is the registration timestamp
                                __('✅ Webhook registered locally on %s\n⚠️ Authentication failed for API verification', 'payment-gateway-pix-for-woocommerce'),
                                $webhook_status['registered_at'] ?? __('unknown date', 'payment-gateway-pix-for-woocommerce')
                            ),
                            'webhook_url' => $webhook_status['webhook_url'] ?? '',
                            'registered_at' => $webhook_status['registered_at'] ?? '',
                            'api_verified' => false
                        );
                    }
                } catch (Exception $e) {
                    // Exception during API check - return local status
                    return array(
                        'success' => true,
                        'status' => 'registered',
                        'message' => sprintf(
                            // translators: %s is the registration timestamp
                            __('✅ Webhook registered locally on %s\n⚠️ API verification unavailable', 'payment-gateway-pix-for-woocommerce'),
                            $webhook_status['registered_at'] ?? __('unknown date', 'payment-gateway-pix-for-woocommerce')
                        ),
                        'webhook_url' => $webhook_status['webhook_url'] ?? '',
                        'registered_at' => $webhook_status['registered_at'] ?? '',
                        'api_verified' => false
                    );
                }
            } else {
                // Local status shows registered but credentials not available for API check
                return array(
                    'success' => true,
                    'status' => 'registered',
                    'message' => sprintf(
                        // translators: %s is the registration timestamp
                        __('✅ Webhook registered locally on %s\n⚠️ Configure credentials to verify with Bradesco API', 'payment-gateway-pix-for-woocommerce'),
                        $webhook_status['registered_at'] ?? __('unknown date', 'payment-gateway-pix-for-woocommerce')
                    ),
                    'webhook_url' => $webhook_status['webhook_url'] ?? '',
                    'registered_at' => $webhook_status['registered_at'] ?? '',
                    'api_verified' => false
                );
            }
        }
        
        // No local registration found
        return array(
            'success' => true,
            'status' => 'not_registered',
            'message' => __('⚠️ Webhook not registered yet. Please register your webhook first.', 'payment-gateway-pix-for-woocommerce'),
            'webhook_url' => get_rest_url(null, 'pixforwoo/bradesco_pix_webhook'),
            'api_verified' => false
        );
    }

    /**
     * Verificar status do PIX (endpoint REST)
     */
    public function verify_pix_status(\WP_REST_Request $request)
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('bradesco_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 60, 60, 600)) {
            return new \WP_REST_Response(array('status' => 'error', 'message' => 'Too many requests'), 429);
        }

        $orderId = $request->get_param('orderId');
        
        if (!$orderId) {
            return rest_ensure_response(array(
                'status' => 'error',
                'message' => 'Order ID is required'
            ));
        }
        
        $order = wc_get_order($orderId);
        if (!$order) {
            return rest_ensure_response(array(
                'status' => 'error',
                'message' => 'Order not found'
            ));
        }

        // Verificar se é pedido PIX Bradesco
        if ($order->get_payment_method() !== 'lkn_pix_bradesco') {
            return rest_ensure_response(array(
                'status' => 'error',
                'message' => 'Invalid payment method'
            ));
        }

        // Obter TXID do pedido
        $txid = $order->get_meta('_pix_txid');
        if (!$txid) {
            return rest_ensure_response(array(
                'status' => $order->get_status(),
                'message' => 'PIX not configured'
            ));
        }

        // Consultar status na API do Bradesco
        try {
            $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
            
            if (empty($settings['client_id']) || empty($settings['client_secret'])) {
                return rest_ensure_response(array(
                    'status' => $order->get_status(),
                    'message' => 'Payment gateway not configured'
                ));
            }

            $status_result = $this->get_pix_status($txid, $settings);
            
            if ($status_result['success']) {
                $api_status = $status_result['status'];
                
                // Se pagamento foi confirmado via API, atualizar pedido
                if ($api_status === 'CONCLUIDA' || $api_status === 'PAID') {
                    if ($order->get_status() === 'pending') {
                        $order->payment_complete();
                        $order->update_status('processing', __('PIX payment confirmed via Bradesco API query.', 'payment-gateway-pix-for-woocommerce'));
                        $order->add_order_note(
                            sprintf(
                                // translators: %1$s is the payment gateway name, %2$s is the PIX transaction ID
                                __('[%1$s] PIX payment confirmed via API query. TXID: %2$s', 'payment-gateway-pix-for-woocommerce'),
                                'bradesco',
                                $txid
                            )
                        );
                    }
                    
                    return rest_ensure_response(array(
                        'status' => 'completed',
                        'message' => __('PIX payment confirmed', 'payment-gateway-pix-for-woocommerce')
                    ));
                }

                // Retornar status da API
                return rest_ensure_response(array(
                    'status' => strtolower($api_status),
                    'message' => __('PIX status updated', 'payment-gateway-pix-for-woocommerce')
                ));
                
            } else {
                // Erro na consulta API - retornar status local
                return rest_ensure_response(array(
                    'status' => $order->get_status(),
                    'message' => __('PIX status check unavailable', 'payment-gateway-pix-for-woocommerce')
                ));
            }
            
        } catch (Exception $e) {
            
            return rest_ensure_response(array(
                'status' => $order->get_status(),
                'message' => __('PIX status check error', 'payment-gateway-pix-for-woocommerce')
            ));
        }
    }

    /**
     * URL do webhook
     */
    public static function get_webhook_url()
    {
        return get_rest_url(null, 'pixforwoo/bradesco_pix_webhook');
    }

    /**
     * Log de debug
     */
    private static function log($message)
    {
        // Production logging disabled
        
        $settings = get_option('woocommerce_lkn_pix_bradesco_settings', array());
        
        if (isset($settings['debug']) && $settings['debug'] === 'yes') {
            $logger = wc_get_logger();
            $logger->info('[Bradesco PIX] ' . $message, array('source' => 'lkn_pix_bradesco'));
        }
    }

    /**
     * Verifica se URL é do Bradesco
     */
    private function is_bradesco_url($url)
    {
        return (strpos($url, 'api.bradesco.com.br') !== false);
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
        self::set_secure_permission($temp_file);
        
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
     * Set secure file permissions using WP_Filesystem
     */
    private static function set_secure_permission($file_path)
    {
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once(ABSPATH . '/wp-admin/includes/file.php');
            WP_Filesystem();
        }
        $wp_filesystem->chmod($file_path, 0600);
    }

    /**
     * Process PIX refund/devolution via Bradesco API (BACEN standard).
     *
     * Calls PUT /v2/pix/pix/{e2eid}/devolucao/{id} to return funds to the payer.
     *
     * @param WC_Order $order  WooCommerce order object.
     * @param float    $amount Refund amount.
     * @param string   $reason Reason for refund (informative).
     * @return array   Result with success/error status and devolution metadata.
     */
    public static function process_refund($order, $amount, $reason = '')
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_bradesco_settings', array());
        $endpoint = new self();
        $endpoint->settings = $settings;

        // Retrieve endToEndId stored by webhook when payment was confirmed
        $end_to_end_id = $order->get_meta('_bradesco_endtoendid');
        if (empty($end_to_end_id)) {
            $logger = wc_get_logger();
            $logger->warning('[Bradesco PIX] Refund aborted — no endToEndId for order #' . $order->get_id(), array('source' => 'plugin-payment-pix-for-woocommerce'));

            return array(
                'success' => false,
                'message' => __('No endToEndId found for this order. The payment may not have been confirmed via Bradesco webhook yet. A manual refund may be required.', 'payment-gateway-pix-for-woocommerce')
            );
        }

        // Get OAuth2 access token with mTLS
        $token_result = $endpoint->get_access_token();
        if (! $token_result['success']) {
            return array(
                'success' => false,
                'message' => __('Failed to authenticate with Bradesco API: ', 'payment-gateway-pix-for-woocommerce') . $token_result['message']
            );
        }

        $access_token = $token_result['access_token'];
        $environment = $settings['environment'] ?? 'production';
        $base_url = ($environment === 'production')
            ? self::PRODUCTION_BASE_URL
            : self::SANDBOX_BASE_URL;

        // Generate unique devolution ID per BACEN specification (max 35 chars, alphanumeric)
        $devolution_id = 'DEV' . $order->get_id() . dechex(time()) . substr(bin2hex(random_bytes(2)), 0, 4);

        // Build devolution endpoint URL
        $devolution_url = $base_url . 'v2/pix/pix/' . rawurlencode($end_to_end_id) . '/devolucao/' . rawurlencode($devolution_id);

        // Devolution payload per BACEN specification
        $devolution_data = array(
            'valor' => number_format($amount, 2, '.', '')
        );

        // Make PUT request with mTLS
        $response = $endpoint->make_curl_request_with_mtls(
            'PUT',
            $devolution_url,
            $devolution_data,
            array(
                'Authorization: Bearer ' . $access_token,
                'Content-Type: application/json'
            )
        );

        if (! $response['success']) {
            $logger = wc_get_logger();
            $logger->error('[Bradesco PIX] Refund API call failed | Order #' . $order->get_id() . ' | e2eid: ' . $end_to_end_id . ' | Amount: ' . $amount . ' | Error: ' . $response['message'], array('source' => 'plugin-payment-pix-for-woocommerce'));

            return array(
                'success' => false,
                'message' => $response['message']
            );
        }

        // Store devolution metadata
        $order->update_meta_data('_bradesco_refund_devolution_id', $devolution_id);
        $order->update_meta_data('_bradesco_refund_amount', $amount);
        $order->update_meta_data('_bradesco_refund_date', current_time('mysql'));
        $order->save();

        $logger = wc_get_logger();
        $logger->info('[Bradesco PIX] Refund API call succeeded | Order #' . $order->get_id() . ' | Devolution ID: ' . $devolution_id . ' | Amount: ' . $amount, array('source' => 'plugin-payment-pix-for-woocommerce'));

        return array(
            'success' => true,
            'devolution_id' => $devolution_id
        );
    }
}