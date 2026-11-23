<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use WC_Order;
use WP_Error;
use WC_Logger;
use WP_REST_Response;

class LknPaymentPixForWoocommerceSicoobEndpoint
{
    public function registerVerifyPixEndPoint()
    {
        register_rest_route(
            'pixforwoo',
            '/verify_sicoob_pix_status',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'verify_sicoob_pix_status'),
                'permission_callback' => '__return_true',
            )
        );

        // WEBHOOK: Registra endpoint para receber notificações do SICOOB
        register_rest_route(
            'pixforwoo',
            '/sicoob_pix_webhook',
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'handle_sicoob_pix_webhook'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Inicia o cron job para verificação do SICOOB PIX
     */
    public static function schedule_sicoob_pix_check($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        // Armazena quando o cron foi iniciado
        $order->update_meta_data('_sicoob_pix_cron_started', time());
        $order->save();

        // Agenda a primeira verificação em 1 minuto
        if (!wp_next_scheduled('lkn_check_sicoob_pix_payment_hook', array($order_id))) {
            wp_schedule_event(time() + 60, 'lkn_one_minute', 'lkn_check_sicoob_pix_payment_hook', array($order_id));
        }

        return true;
    }

    /**
     * Para o cron job do SICOOB PIX
     */
    public static function unschedule_sicoob_pix_check($order_id)
    {
        wp_unschedule_event(wp_next_scheduled('lkn_check_sicoob_pix_payment_hook', array($order_id)), 'lkn_check_sicoob_pix_payment_hook', array($order_id));
        
        $order = wc_get_order($order_id);
        if ($order) {
            $order->delete_meta_data('_sicoob_pix_cron_started');
            $order->save();
        }
    }

    /**
     * Callback do cron - verifica status do PIX
     */
    public static function check_sicoob_pix_payment_status($order_id)
    {
        $order = wc_get_order($order_id);

        if (!$order) {
            self::unschedule_sicoob_pix_check($order_id);
            return;
        }

        // Se o pedido não está mais pendente, para o cron
        if ($order->get_status() !== 'pending') {
            self::unschedule_sicoob_pix_check($order_id);
            return;
        }

        // STEP 1: Verificar se PIX expirou
        if (self::is_pix_expired($order)) {
            self::expire_order($order, 'PIX expiration time reached');
            self::unschedule_sicoob_pix_check($order_id);
            return;
        }

        // STEP 2: Verificar na API SICOOB (sem parar cron em caso de erro)
        $api_result = self::query_sicoob_pix_api($order_id);
        
        if ($api_result === 'FINALIZADO_SUCESSO') {
            // PIX foi pago - confirmar pagamento e parar cron
            $txid = $order->get_meta('_pix_txid');
            self::complete_payment($order_id, $txid, 'cron');
            self::unschedule_sicoob_pix_check($order_id);
        }
        // Se erro na API ou status "pending", continuar cron (próxima verificação)
    }

    /**
     * Verifica se PIX expirou
     */
    private static function is_pix_expired($order)
    {
        $expiration_timestamp = $order->get_meta('_sicoob_pix_expiration');
        
        if (empty($expiration_timestamp)) {
            // Fallback: usar tempo de início do cron
            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
            $expiration_minutes = isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) : 1440; // 24h
            $expiration_seconds = $expiration_minutes * 60;
            
            $cron_started = $order->get_meta('_sicoob_pix_cron_started');
            if ($cron_started && (time() - intval($cron_started)) > $expiration_seconds) {
                return true;
            }
            return false;
        }

        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;
        
        return $now > intval($expiration_timestamp);
    }

    /**
     * Expira o pedido
     */
    private static function expire_order($order, $reason = 'PIX expired')
    {
        $current_status = $order->get_status();
        if ($current_status !== 'pending') {
            return; // Pedido já processado
        }

        $order->update_status('cancelled');
        $order->add_order_note(
            '[lkn_pix_for_woocommerce_sicoob] ' . sprintf(
                // translators: %s is the reason for order cancellation
                __('Order automatically cancelled: %s', 'payment-gateway-pix-for-woocommerce'),
                $reason
            )
        );
        $order->save();
    }

    /**
     * Consulta a API SICOOB
     * Retorna: 'FINALIZADO_SUCESSO', 'FINALIZADO_REJEICAO', ou null (erro)
     */
    private static function query_sicoob_pix_api($order_id)
    {
        try {
            $result = self::verify_sicoob_pix_status_internal($order_id, 'cron');
            
            if (isset($result['estado'])) {
                return $result['estado'];
            }
            
            // Se tem erro, continuar cron silenciosamente
            if (isset($result['error'])) {
                // Sem log - cron silencioso
            }
            
        } catch (Exception $e) {
            // Exception - continuar cron silenciosamente
        }
        
        return null; // Erro - continuar cron
    }

    /**
     * Log SICOOB API calls centralized (only if debug enabled)
     */
    private static function log_sicoob_api_call($method, $url, $headers, $request_body, $response, $function_name)
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';
        
        if (!$is_debug_enabled || !class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        
        // Mask sensitive data in headers
        $masked_headers = $headers;
        if (isset($masked_headers['Authorization'])) {
            $masked_headers['Authorization'] = 'Bearer ***MASKED***';
        }
        if (isset($masked_headers['client_id'])) {
            $masked_headers['client_id'] = '***MASKED***';
        }
        
        // Get response details
        $response_code = is_wp_error($response) ? 'WP_Error' : wp_remote_retrieve_response_code($response);
        $response_body = is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response);
        
        // Create log entry
        $log_data = array(
            'function' => $function_name,
            'request' => array(
                'method' => $method,
                'url' => $url,
                'headers' => $masked_headers,
                'body' => $request_body
            ),
            'response' => array(
                'code' => $response_code,
                'body' => $response_body
            )
        );
        
        $logger->log('info', 'lkn_pix_for_woocommerce_sicoob_api', $log_data);
    }

    /**
     * Cria cobrança PIX via API SICOOB
     */
    public static function create_pix_charge($access_token, $base_url, $pix_key, $order, $extra_data = [])
    {
        if (empty($access_token) || empty($pix_key)) {
            return array('error' => __('Missing SICOOB credentials.', 'payment-gateway-pix-for-woocommerce'));
        }

        // Buscar client_id das configurações
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';

        // Prepara dados da cobrança
        $order_total = $order->get_total();
        
        // CPF/CNPJ do pagador
        $cpf_cnpj_value = !empty($extra_data['cpf_cnpj_value']) ? $extra_data['cpf_cnpj_value'] : '';
        $cpf_cnpj_clean = preg_replace('/[^\d]/', '', $cpf_cnpj_value);
        
        $payer_data = [];
        if (!empty($cpf_cnpj_clean)) {
            if (strlen($cpf_cnpj_clean) == 11) {
                $payer_data['cpf'] = $cpf_cnpj_clean;
            } elseif (strlen($cpf_cnpj_clean) == 14) {
                $payer_data['cnpj'] = $cpf_cnpj_clean;
            }
        }

        // Dados da cobrança SICOOB
        // Gerar TXID único para a cobrança (obrigatório) 
        $txid = 'SIC' . time() . sprintf('%03d', wp_rand(1, 999));
        if (strlen($txid) > 35) {
            $txid = substr($txid, 0, 35);
        }

        $charge_data = array(
            'txid' => $txid, // TXID vai no body, não na URL
            'valor' => array(
                'original' => number_format($order_total, 2, '.', '')
            ),
            'chave' => $pix_key
        );

        // Campo solicitacaoPagador (opcional mas recomendado)
        $charge_data['solicitacaoPagador'] = sprintf(
            // translators: %s is the WooCommerce order number
            __('Payment for order #%s', 'payment-gateway-pix-for-woocommerce'),
            $order->get_order_number()
        );

        // Adiciona dados do pagador se disponível  
        if (!empty($payer_data)) {
            $charge_data['devedor'] = $payer_data;
            $charge_data['devedor']['nome'] = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
        }

        // Expiration (se especificado) - formato correto SICOOB
        if (!empty($extra_data['expiration'])) {
            $charge_data['calendario'] = array(
                'expiracao' => intval($extra_data['expiration']) // em segundos
            );
        }

        // Info adicionais (opcional - remover se causar problemas)
        /* $charge_data['infoAdicionais'] = array(
            array(
                'nome' => 'Pedido', 
                'valor' => $order->get_order_number()
            )
        ); */

        // Rate limiting: Somente em produção
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'sandbox';
        
        if ($environment === 'production') {
            self::apply_rate_limit();
        }

        $headers = array(
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        if (!empty($client_id)) {
            $headers['client_id'] = $client_id;
        }

        $response = wp_remote_post($base_url . '/cob', array(
            'headers' => $headers,
            'body' => json_encode($charge_data),
            'timeout' => 30,
        ));

        // Log API call
        self::log_sicoob_api_call('POST', $base_url . '/cob', $headers, json_encode($charge_data), $response, 'create_pix_charge');

        if (is_wp_error($response)) {
            // translators: This message will be followed by the specific API error message
            return array('error' => __('SICOOB API connection error: ', 'payment-gateway-pix-for-woocommerce') . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($response_code !== 200 && $response_code !== 201) {
            // Capturar mensagens de erro SICOOB específicas
            $error_msg = '';
            if (!empty($data['moreInformation'])) {
                $error_msg = $data['moreInformation'];
            } elseif (!empty($data['httpMessage'])) {
                $error_msg = $data['httpMessage'];  
            } elseif (!empty($data['detail'])) {
                $error_msg = $data['detail'];
            } elseif (!empty($data['message'])) {
                $error_msg = $data['message'];
            } elseif (!empty($data['mensagem'])) {
                $error_msg = $data['mensagem'];
            } elseif (!empty($data['error'])) {
                $error_msg = is_array($data['error']) ? json_encode($data['error']) : $data['error'];
            } elseif (!empty($data['errors'])) {
                $error_msg = is_array($data['errors']) ? json_encode($data['errors']) : $data['errors'];
            } else {
                $error_msg = __('Unknown error creating PIX charge', 'payment-gateway-pix-for-woocommerce') . ' (HTTP ' . $response_code . ')';
            }

            
            return array('error' => $error_msg);
        }

        // Validar resposta SICOOB
        if (empty($data['brcode']) && empty($data['pixCopiaECola']) && empty($data['qrcode'])) {
            return array('error' => __('Invalid response from SICOOB API: missing QR code', 'payment-gateway-pix-for-woocommerce'));
        }

        // SICOOB retorna o código PIX no campo 'brcode'
        $pixCopiaECola = '';
        if (!empty($data['brcode'])) {
            $pixCopiaECola = $data['brcode'];
        } elseif (!empty($data['pixCopiaECola'])) {
            $pixCopiaECola = $data['pixCopiaECola'];
        } elseif (!empty($data['qrcode'])) {
            $pixCopiaECola = $data['qrcode'];
        }

        $response_txid = !empty($data['txid']) ? $data['txid'] : $txid;

        return array(
            'pixCopiaECola' => $pixCopiaECola,
            'txid' => $response_txid,
            'location' => !empty($data['location']) ? $data['location'] : (!empty($data['loc']['location']) ? $data['loc']['location'] : ''),
            'qrcode' => $pixCopiaECola,
            // Dados padronizados (usar os enviados, não os aleatórios da resposta)
            'valor_padronizado' => number_format($order_total, 2, '.', ''),
            'devedor_padronizado' => !empty($payer_data) ? $payer_data : null,
            'nome_padronizado' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
        );
    }

    /**
     * Aplica rate limiting de 1 requisição por segundo
     */
    private static function apply_rate_limit()
    {
        static $last_request_time = 0;
        
        $current_time = microtime(true);
        $time_since_last = $current_time - $last_request_time;
        
        if ($time_since_last < 1.0) {
            $sleep_time = 1.0 - $time_since_last;
            usleep($sleep_time * 1000000); // microseconds
        }
        
        $last_request_time = microtime(true);
    }

    /**
     * Verifica status do PIX via API SICOOB
     */
    public function verify_sicoob_pix_status($request)
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('sicoob_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 40, 60, 600)) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Too many requests'), 429);
        }

        $orderId = $request->get_param('orderId');

        if (!$orderId) {
            return new WP_REST_Response(array('error' => 'Missing orderId'), 400);
        }

        $order = wc_get_order($orderId);
        if (!$order) {
            return new WP_REST_Response(array('error' => 'Order not found'), 404);
        }

        // Verificar se PIX expirou ANTES da requisição à API
        if (self::is_pix_expired($order)) {
            self::expire_order($order, 'PIX expiration detected on status check');
            return new WP_REST_Response(array('status' => 'expired'), 200);
        }

        // Consultar API apenas se não expirou
        $result = self::verify_sicoob_pix_status_internal($orderId, 'layout');

        if (isset($result['error'])) {
            return new WP_REST_Response(array('error' => $result['error']), isset($result['code']) ? $result['code'] : 500);
        }

        // SECURITY: Return only essential non-sensitive data to frontend
        $safe_response = array();
        if (isset($result['estado'])) {
            $safe_response['estado'] = $result['estado'];
        }

        return new WP_REST_Response($safe_response, 200);
    }

    /**
     * Requisição à API SICOOB para verificar status
     */
    public static function verify_sicoob_pix_status_internal($order_id, $source = 'layout')
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return array('error' => 'Order not found', 'code' => 404);
        }

        // Preparar dados para requisição
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
            : 'https://api.sicoob.com.br/pix/api/v2';

        $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $txid = $order->get_meta('_pix_txid');

        if (empty($access_token)) {
            return array('error' => 'Access token not configured', 'code' => 500);
        }

        if (empty($txid)) {
            return array('error' => 'Transaction ID not found', 'code' => 404);
        }

        // Rate limiting
        self::apply_rate_limit();

        $headers = array(
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        if (!empty($client_id)) {
            $headers['client_id'] = $client_id;
        }

        $response = wp_remote_get($base_url . '/cob/' . $txid, array(
            'headers' => $headers,
            'timeout' => 30,
        ));

        // Log API call
        self::log_sicoob_api_call('GET', $base_url . '/cob/' . $txid, $headers, null, $response, 'verify_sicoob_pix_status_internal');

        if (is_wp_error($response)) {
            return array('error' => 'API connection error: ' . $response->get_error_message(), 'code' => 500);
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($response_code !== 200) {
            $error_msg = !empty($data['detail']) ? $data['detail'] : 'API error';
            return array('error' => $error_msg, 'code' => $response_code);
        }

        $status = !empty($data['status']) ? $data['status'] : 'ATIVA';
        
        // Se tem PIX associado, verificar se foi pago
        if (!empty($data['pix']) && is_array($data['pix'])) {
            foreach ($data['pix'] as $pix) {
                if (!empty($pix['endToEndId']) && !empty($pix['valor'])) {
                    // Save endToEndId for future refunds
                    if (!empty($pix['endToEndId'])) {
                        $order->update_meta_data('_sicoob_endtoendid', sanitize_text_field($pix['endToEndId']));
                        $order->save();
                    }
                    // PIX foi pago
                    if ($source !== 'cron') {
                        // SECURITY: the value reported by Sicoob must cover the order total.
                        $amount_check = LknPaymentPixForWoocommerceHelper::checkPaidAmount($order, isset($pix['valor']) ? $pix['valor'] : null);
                        if (!$amount_check['ok']) {
                            $order->update_meta_data('_sicoob_amount_mismatch', 1);
                            $order->add_order_note(sprintf(
                                '[lkn_pix_for_woocommerce_sicoob] ' . __('Payment NOT confirmed: bank reported %1$s but the order total is %2$s.', 'payment-gateway-pix-for-woocommerce'),
                                wc_price($amount_check['received']),
                                wc_price($amount_check['expected'])
                            ));
                            $order->save();
                            return array('estado' => $status, 'amount_mismatch' => true);
                        }

                        $txid = $order->get_meta('_pix_txid');
                        self::complete_payment($order->get_id(), $txid, $source);
                    }
                    return array('estado' => 'FINALIZADO_SUCESSO', 'pix' => $pix);
                }
            }
        }

        return array('estado' => $status);
    }

    /**
     * Log debug message (only if debug enabled)
     */
    private function log_debug($message, $context = array())
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';
        
        if (!$is_debug_enabled || !class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        if (!empty($context)) {
            $logger->log('info', 'lkn_pix_for_woocommerce_sicoob', array(
                $message => $context
            ));
        } else {
            $logger->log('info', 'lkn_pix_for_woocommerce_sicoob', array(
                'message' => $message
            ));
        }
    }

    /**
     * Log debug error message (only if debug enabled)
     */
    private function log_debug_error($message, $context = array())
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';
        
        if (!$is_debug_enabled || !class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        if (!empty($context)) {
            $logger->log('error', 'lkn_pix_for_woocommerce_sicoob', array(
                $message => $context
            ));
        } else {
            $logger->log('error', 'lkn_pix_for_woocommerce_sicoob', array(
                'error' => $message
            ));
        }
    }

    /**
     * SOLID: Single Responsibility - completa APENAS o pagamento
     */
    private static function complete_payment($order_id, $pixTxID, $source = 'layout')
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $current_status = $order->get_status();
        
        if ($current_status === 'pending') {
            // Define a mensagem baseada na origem da confirmação
            $messages = array(
                // translators: %1$s is the formatted payment value, %2$s is the transaction ID
                'cron'    => __('Payment completed via PIX SICOOB Cron. TxID: %2$s. Order Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
                // translators: %1$s is the formatted payment value, %2$s is the transaction ID
                'layout'  => __('Payment completed via PIX SICOOB Layout. TxID: %2$s. Order Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
                // translators: %1$s is the formatted payment value, %2$s is the transaction ID
                'webhook' => __('Payment completed via PIX SICOOB Webhook. TxID: %2$s. Order Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
            );
            
            $message_template = isset($messages[$source]) ? $messages[$source] : $messages['layout'];
            
            $order->update_status('processing');
            $order->add_order_note(
                '[lkn_pix_for_woocommerce_sicoob] ' . sprintf(
                    // translators: %1$s is the payment value formatted by wc_price(), %2$s is the transaction ID.
                    $message_template,
                    wc_price($order->get_total()),
                    $pixTxID
                )
            );
            $order->save();
        }
    }

    /**
     * Processa confirmação de pagamento (legacy wrapper)
     */
    private static function process_payment_confirmation($order, $pix_data)
    {
        if ($order->get_status() !== 'pending') {
            return; // Já processado
        }

        $txid = $order->get_meta('_pix_txid');
        self::complete_payment($order->get_id(), $txid, 'webhook');
    }

    /**
     * WEBHOOK: Handle incoming SICOOB Pix webhook notifications
     */
    public function handle_sicoob_pix_webhook($request)
    {
        // SECURITY: public route that triggers an outbound bank API call.
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('sicoob_webhook_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 30, 60, 600)) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Too many requests'
            ), 429);
        }

        // Log webhook for debugging
        $this->log_webhook_received($request);

        // Validate and extract webhook data
        $validation_result = $this->validate_webhook_payload($request);
        if ($validation_result instanceof WP_REST_Response) {
            return $validation_result;
        }

        // Extract data from webhook
        $txid = $validation_result['txid'];
        $estado = $validation_result['estado'];
        $transaction_data = array(
            'txid' => $txid,
            'estado' => $estado,
            'valor' => $validation_result['valor']
        );

        // Find WooCommerce order by txid
        $order = $this->find_order_by_txid($txid);
        if ($order instanceof WP_REST_Response) {
            return $order;
        }

        // Process payment confirmation or rejection
        return $this->process_sicoob_payment_webhook($order, $transaction_data);
    }

    /**
     * Log webhook received for debugging (only if debug enabled)
     */
    private function log_webhook_received($request)
    {
        // Check if debug is enabled
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';
        
        if (!$is_debug_enabled || !class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        $body_raw = $request->get_body();
        
        $logger->log('info', 'lkn_pix_for_woocommerce_sicoob', array(
            'SICOOB Webhook received' => array(
                'Body' => $body_raw
            )
        ));
    }

    /**
     * Validate webhook payload and extract required data
     */
    private function validate_webhook_payload($request)
    {
        $payload = $request->get_json_params();
        
        if (empty($payload)) {
            $this->log_debug_error('Invalid SICOOB webhook payload - empty', array(
                'raw_body' => $request->get_body()
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Invalid webhook payload - empty'
            ), 400);
        }

        // Extract required fields
        $txid = isset($payload['id']) ? sanitize_text_field($payload['id']) : '';
        $estado = isset($payload['estado']) ? sanitize_text_field($payload['estado']) : '';
        $valor = isset($payload['valor']) ? sanitize_text_field($payload['valor']) : '';
        
        if (empty($txid) || empty($estado)) {
            $this->log_debug_error('Missing required SICOOB webhook data', array(
                'payload' => $payload,
                'has_txid' => !empty($txid),
                'has_estado' => !empty($estado)
            ));
            return new WP_REST_Response(array(
                'status' => 'error', 
                'message' => 'Missing txid or estado in webhook data'
            ), 400);
        }

        $this->log_debug('SICOOB Webhook validation successful');

        return array(
            'txid' => $txid,
            'estado' => $estado,
            'valor' => $valor
        );
    }

    /**
     * Find WooCommerce order by txid
     */
    private function find_order_by_txid($txid)
    {
        $orders = wc_get_orders(array(
            'meta_key' => '_pix_txid',
            'meta_value' => $txid,
            'meta_compare' => '=',
            'limit' => 1,
            'status' => array('pending')
        ));

        if (empty($orders)) {
            $this->log_debug_error('Order not found for SICOOB webhook', array(
                'txid' => $txid
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Order not found for txid: ' . $txid
            ), 404);
        }

        // Filter by payment method using native WooCommerce method
        foreach ($orders as $order) {
            if ($order->get_payment_method() === 'lkn_pix_for_woocommerce_sicoob') {
                return $order;
            }
        }

        // If no matching payment method found, log available payment methods
        $available_methods = array();
        foreach ($orders as $order) {
            $available_methods[] = $order->get_payment_method();
        }
        
        $this->log_debug_error('Order found with txid but wrong payment method', array(
            'txid' => $txid,
            'available_payment_methods' => $available_methods,
            'expected_payment_method' => 'lkn_pix_for_woocommerce_sicoob'
        ));

        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'Order found but payment method mismatch for txid: ' . $txid
        ), 404);
    }

    /**
     * Process payment confirmation or rejection for the order
     */
    private function process_sicoob_payment_webhook($order, $transaction_data)
    {
        // SECURITY: this REST route is public, so the notification body is only a hint.
        // Ask Sicoob whether the charge is actually settled before touching the order.
        // When the PIX is found, verify_sicoob_pix_status_internal() itself completes the
        // payment (source !== 'cron'), so we must not complete it again here.
        $verification = self::verify_sicoob_pix_status_internal($order->get_id(), 'webhook');

        if (isset($verification['error'])) {
            // Fail closed: return 5xx so the bank retries the notification.
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Payment could not be verified with Sicoob'
            ), 502);
        }

        $verified_estado = isset($verification['estado']) ? $verification['estado'] : '';

        // Audit trail: what the caller claimed vs what the bank actually returned.
        $remote_ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';

        $order->update_meta_data('_sicoob_webhook_received', time());
        $order->update_meta_data('_sicoob_webhook_estado', $verified_estado);
        $order->update_meta_data('_sicoob_webhook_claimed_estado', $transaction_data['estado']);
        $order->update_meta_data('_sicoob_webhook_valor', $transaction_data['valor']);
        $order->update_meta_data('_sicoob_webhook_remote_ip', $remote_ip);
        $order->save();

        if ('FINALIZADO_SUCESSO' === $verified_estado) {
            // Payment was completed by the verification call above.
            self::unschedule_sicoob_pix_check($order->get_id());

            return new WP_REST_Response(array(
                'status' => 'success',
                'message' => 'Payment verified and completed'
            ), 200);
        }

        if ('FINALIZADO_REJEICAO' === $verified_estado) {
            if ($order->get_status() === 'pending') {
                $order->update_status('cancelled');
                $order->add_order_note(
                    '[lkn_pix_for_woocommerce_sicoob] ' . sprintf(
                        // translators: %s is the PIX transaction ID
                        __('PIX payment rejected via webhook. TxID: %s', 'payment-gateway-pix-for-woocommerce'),
                        $transaction_data['txid']
                    )
                );
                $order->save();

                self::unschedule_sicoob_pix_check($order->get_id());
            }

            return new WP_REST_Response(array(
                'status' => 'success',
                'message' => 'Payment rejection processed'
            ), 200);
        }

        return new WP_REST_Response(array(
            'status' => 'accepted',
            'message' => 'Notification received; payment not confirmed by Sicoob'
        ), 200);
    }

    /**
     * Retorna URL do webhook
     */
    public static function get_webhook_url()
    {
        return rest_url('pixforwoo/sicoob_pix_webhook');
    }

    /**
     * Registra webhook no SICOOB
     */
    public static function register_webhook()
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
            : 'https://api.sicoob.com.br/pix/api/v2';

        $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';

        if (empty($access_token)) {
            return array('success' => false, 'error' => __('Access token not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        if (empty($pix_key)) {
            return array('success' => false, 'error' => __('PIX key not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        $webhook_url = self::get_webhook_url();
        
        $webhook_data = array(
            'webhookUrl' => $webhook_url
        );

        // Rate limiting
        self::apply_rate_limit();

        $headers = array(
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        if (!empty($client_id)) {
            $headers['client_id'] = $client_id;
        }

        // URL correta com chave PIX: /webhook/{chave}
        $webhook_endpoint = $base_url . '/webhook/' . urlencode($pix_key);

        $response = wp_remote_request($webhook_endpoint, array(
            'method' => 'PUT',
            'headers' => $headers,
            'body' => json_encode($webhook_data),
            'timeout' => 30,
        ));

        // Log API call
        self::log_sicoob_api_call('PUT', $webhook_endpoint, $headers, json_encode($webhook_data), $response, 'register_webhook');

        if (is_wp_error($response)) {
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code >= 200 && $response_code < 300) {
            return array('success' => true);
        } else {
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            $error_msg = !empty($data['detail']) ? $data['detail'] : 'Unknown error';
            return array('success' => false, 'error' => $error_msg);
        }
    }

    /**
     * Verifica status do webhook no SICOOB
     */
    public static function get_webhook_status()
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
            : 'https://api.sicoob.com.br/pix/api/v2';

        $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $pix_key = isset($settings['pix_key']) ? $settings['pix_key'] : '';

        if (empty($access_token) || empty($pix_key)) {
            return array('success' => false, 'error' => __('Credentials not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        // Rate limiting
        self::apply_rate_limit();

        $headers = array(
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        if (!empty($client_id)) {
            $headers['client_id'] = $client_id;
        }

        $response = wp_remote_get($base_url . '/webhook/' . urlencode($pix_key), array(
            'headers' => $headers,
            'timeout' => 30,
        ));

        // Log API call
        self::log_sicoob_api_call('GET', $base_url . '/webhook/' . urlencode($pix_key), $headers, null, $response, 'get_webhook_status');

        if (is_wp_error($response)) {
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($response_code === 200) {
            return array(
                'success' => true,
                'status' => array(
                    'webhookUrl' => !empty($data['webhookUrl']) ? $data['webhookUrl'] : '',
                    'criacao' => !empty($data['criacao']) ? $data['criacao'] : '',
                    'tiposDeWebhook' => !empty($data['tiposDeWebhook']) ? $data['tiposDeWebhook'] : array()
                )
            );
        } else {
            $error_msg = !empty($data['detail']) ? $data['detail'] : 'Webhook not found or error';
            return array('success' => false, 'error' => $error_msg);
        }
    }

    /**
     * Testa conectividade com API SICOOB
     */
    public static function test_api_connectivity($access_token, $base_url, $client_id = '')
    {
        if (empty($access_token)) {
            return array('success' => false, 'error' => __('Access token required.', 'payment-gateway-pix-for-woocommerce'));
        }

        // Rate limiting
        self::apply_rate_limit();

        $headers = array(
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
        
        // Adicionar client_id se fornecido
        if (!empty($client_id)) {
            $headers['client_id'] = $client_id;
        }

        // Teste usando GET /cob com parâmetros obrigatórios (últimas 24h)
        $fim = gmdate('c'); // Data atual em formato ISO 8601
        $inicio = gmdate('c', strtotime('-1 day')); // 24h atrás
        
        $query_params = array(
            'inicio' => $inicio,
            'fim' => $fim,
            'paginacao.paginaAtual' => 0,
            'paginacao.itensPorPagina' => 1
        );
        
        $url = $base_url . '/cob?' . http_build_query($query_params);
        
        $response = wp_remote_get($url, array(
            'headers' => $headers,
            'timeout' => 30,
        ));

        // Log API call
        self::log_sicoob_api_call('GET', $url, $headers, null, $response, 'test_api_connectivity');

        if (is_wp_error($response)) {
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code >= 200 && $response_code < 400) {
            return array('success' => true);
        } else {
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            $error_msg = !empty($data['detail']) ? $data['detail'] : 'API connectivity test failed';
            return array('success' => false, 'error' => $error_msg);
        }
    }

    /**
     * Process PIX refund/devolution via Sicoob API (BACEN standard).
     *
     * First queries the Sicoob API to retrieve the endToEndId if not already stored,
     * then calls PUT /pix/{e2eid}/devolucao/{id}.
     *
     * @param WC_Order $order  WooCommerce order object.
     * @param float    $amount Refund amount.
     * @param string   $reason Reason for refund.
     * @return array   Result with success/error status and devolution metadata.
     */
    public static function process_refund($order, $amount, $reason = '')
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_sicoob_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://sandbox.sicoob.com.br/sicoob/sandbox/pix/api/v2'
            : 'https://api.sicoob.com.br/pix/api/v2';

        $access_token = isset($settings['access_token']) ? $settings['access_token'] : '';
        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';

        if (empty($access_token)) {
            return array(
                'success' => false,
                'message' => __('Sicoob access token not configured.', 'payment-gateway-pix-for-woocommerce')
            );
        }

        // Try to get endToEndId from order meta (saved during status check)
        $end_to_end_id = $order->get_meta('_sicoob_endtoendid');

        // If not already stored, query the API to get it
        if (empty($end_to_end_id)) {
            $txid = $order->get_meta('_pix_txid');
            if (empty($txid)) {
                return array(
                    'success' => false,
                    'message' => __('No PIX transaction ID found for this order.', 'payment-gateway-pix-for-woocommerce')
                );
            }

            // Query Sicoob API to retrieve the PIX transaction and extract endToEndId
            $query_url = $base_url . '/cob/' . rawurlencode($txid);
            $response = wp_remote_get($query_url, array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $access_token,
                    'Accept' => 'application/json'
                ),
                'timeout' => 30,
            ));

            if (is_wp_error($response)) {
                return array(
                    'success' => false,
                    'message' => $response->get_error_message()
                );
            }

            $response_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if ($response_code !== 200) {
                $error_msg = !empty($data['detail']) ? $data['detail'] : 'API query failed (HTTP ' . $response_code . ')';
                return array(
                    'success' => false,
                    'message' => $error_msg
                );
            }

            // Extract endToEndId from pix array
            if (!empty($data['pix']) && is_array($data['pix'])) {
                foreach ($data['pix'] as $pix) {
                    if (!empty($pix['endToEndId'])) {
                        $end_to_end_id = sanitize_text_field($pix['endToEndId']);
                        // Save for future use
                        $order->update_meta_data('_sicoob_endtoendid', $end_to_end_id);
                        $order->save();
                        break;
                    }
                }
            }

            if (empty($end_to_end_id)) {
                return array(
                    'success' => false,
                    'message' => __('Could not retrieve endToEndId from Sicoob. The PIX payment may not have been completed yet.', 'payment-gateway-pix-for-woocommerce')
                );
            }
        }

        // Generate unique devolution ID
        $devolution_id = 'DEV' . $order->get_id() . dechex(time()) . substr(bin2hex(random_bytes(2)), 0, 4);

        // Build devolution endpoint URL (BACEN PIX standard)
        $devolution_url = $base_url . '/pix/' . rawurlencode($end_to_end_id) . '/devolucao/' . rawurlencode($devolution_id);

        // Devolution payload
        $devolution_data = array(
            'valor' => number_format($amount, 2, '.', '')
        );

        $response = wp_remote_request($devolution_url, array(
            'method' => 'PUT',
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ),
            'body' => wp_json_encode($devolution_data),
            'timeout' => 30,
        ));

        if (is_wp_error($response)) {
            $logger = wc_get_logger();
            $logger->error('[Sicoob PIX] Refund API call failed | Order #' . $order->get_id() . ' | Error: ' . $response->get_error_message(), array('source' => 'plugin-payment-pix-for-woocommerce'));

            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        if ($response_code < 200 || $response_code >= 300) {
            $logger = wc_get_logger();
            $logger->error('[Sicoob PIX] Refund API call failed | Order #' . $order->get_id() . ' | HTTP: ' . $response_code . ' | Body: ' . substr($response_body, 0, 500), array('source' => 'plugin-payment-pix-for-woocommerce'));

            return array(
                'success' => false,
                'message' => 'Sicoob API returned HTTP ' . $response_code
            );
        }

        // Store devolution metadata
        $order->update_meta_data('_sicoob_refund_devolution_id', $devolution_id);
        $order->update_meta_data('_sicoob_refund_amount', $amount);
        $order->update_meta_data('_sicoob_refund_date', current_time('mysql'));
        $order->save();

        $logger = wc_get_logger();
        $logger->info('[Sicoob PIX] Refund API call succeeded | Order #' . $order->get_id() . ' | Devolution ID: ' . $devolution_id . ' | Amount: ' . $amount, array('source' => 'plugin-payment-pix-for-woocommerce'));

        return array(
            'success' => true,
            'devolution_id' => $devolution_id
        );
    }
}