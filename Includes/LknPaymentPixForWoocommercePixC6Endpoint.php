<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use WC_Order;
use WP_Error;
use WC_Logger;
use WP_REST_Response;

class LknPaymentPixForWoocommercePixC6Endpoint
{
    public function registerVerifyPixEndPoint()
    {
        register_rest_route(
            'pixforwoo',
            '/verify_c6_pix_status',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'verify_c6_pix_status'),
                'permission_callback' => '__return_true', // ajuste conforme sua necessidade
            )
        );

        // WEBHOOK: Registra endpoint para receber notificações do C6
        register_rest_route(
            'pixforwoo',
            '/c6_pix_webhook',
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'handle_c6_pix_webhook'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Inicia o cron job para verificação do C6 PIX
     */
    public static function schedule_c6_pix_check($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        // Armazena quando o cron foi iniciado
        $order->update_meta_data('_c6_pix_cron_started', time());
        $order->save();

        // Agenda a primeira verificação em 1 minuto
        if (!wp_next_scheduled('lkn_check_c6_pix_payment_hook', array($order_id))) {
            wp_schedule_event(time() + 60, 'lkn_one_minute', 'lkn_check_c6_pix_payment_hook', array($order_id));
        }

        return true;
    }

    /**
     * Para o cron job do C6 PIX
     */
    public static function unschedule_c6_pix_check($order_id)
    {
        wp_unschedule_event(wp_next_scheduled('lkn_check_c6_pix_payment_hook', array($order_id)), 'lkn_check_c6_pix_payment_hook', array($order_id));
        
        $order = wc_get_order($order_id);
        if ($order) {
            $order->delete_meta_data('_c6_pix_cron_started');
            $order->save();
        }
    }

    /**
     * Callback do cron - verifica status do PIX
     */
    public static function check_c6_pix_payment_status($order_id)
    {
        $order = wc_get_order($order_id);

        if (!$order) {
            self::unschedule_c6_pix_check($order_id);
            return;
        }

        // Se o pedido não está mais pendente, para o cron
        if ($order->get_status() !== 'pending') {
            self::unschedule_c6_pix_check($order_id);
            return;
        }

        // STEP 1: Verificar se PIX expirou
        if (self::is_pix_expired($order)) {
            self::expire_order($order, 'PIX expiration time reached');
            self::unschedule_c6_pix_check($order_id);
            return;
        }

        // STEP 2: Verificar na API C6 (sem parar cron em caso de erro)
        $api_result = self::query_c6_pix_api($order_id);
        
        if ($api_result === 'concluida') {
            // PIX foi pago - parar cron
            self::unschedule_c6_pix_check($order_id);
        }
        // Se erro na API ou status "pending", continuar cron (próxima verificação)
    }

    /**
     * SOLID: Single Responsibility - verifica APENAS se PIX expirou
     */
    private static function is_pix_expired($order)
    {
        $expiration_timestamp = $order->get_meta('_c6_pix_expiration');
        
        if (empty($expiration_timestamp)) {
            // Fallback: usar tempo de início do cron
            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
            $expiration_minutes = isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) : 1440; // 24h
            $expiration_seconds = $expiration_minutes * 60;
            
            $cron_started = $order->get_meta('_c6_pix_cron_started');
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
     * SOLID: Single Responsibility - expira APENAS o pedido
     */
    private static function expire_order($order, $reason = 'PIX expired')
    {
        $current_status = $order->get_status();
        if ($current_status !== 'pending') {
            return; // Pedido já processado
        }

        $order->update_status('cancelled');
        $order->add_order_note(
            '[lkn_pix_for_woocommerce_c6] ' . sprintf(
                __('Order automatically cancelled: %s', 'payment-gateway-pix-for-woocommerce'),
                $reason
            )
        );
        $order->save();

        // Log para debug
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log('info', 'Order expired automatically', 'lkn_pix_for_woocommerce_c6', array(
                'order_id' => $order->get_id(),
                'reason' => $reason,
                'previous_status' => $current_status
            ));
        }
    }

    /**
     * SOLID: Single Responsibility - consulta APENAS a API C6
     * Retorna: 'concluida', 'pending', ou null (erro - não para cron)
     */
    private static function query_c6_pix_api($order_id)
    {
        try {
            $result = self::verify_c6_pix_status_internal($order_id);
            
            if (isset($result['status'])) {
                return $result['status'];
            }
            
            // Se tem erro, logar mas NÃO parar cron
            if (isset($result['error'])) {
                if (class_exists('WC_Logger')) {
                    $logger = new WC_Logger();
                    $logger->log('warning', 'C6 API error (cron continues)', 'lkn_pix_for_woocommerce_c6', array(
                        'order_id' => $order_id,
                        'error' => $result['error']
                    ));
                }
            }
            
        } catch (Exception $e) {
            // Exception - logar mas NÃO parar cron 
            if (class_exists('WC_Logger')) {
                $logger = new WC_Logger();
                $logger->log('warning', 'C6 API exception (cron continues)', 'lkn_pix_for_woocommerce_c6', array(
                    'order_id' => $order_id,
                    'exception' => $e->getMessage()
                ));
            }
        }
        
        return null; // Erro - continuar cron
    }

    private function check_cert_file($filepath) {
        return file_exists($filepath) && is_readable($filepath);
    }

    public static function get_c6_auth_token($client_id, $client_secret, $base_url) {
        // SECURITY: Get certificates from encoded storage in database
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
        $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
        
        if (empty($crt_content) || empty($key_content)) {
            return array('error' => __('Certificates not configured in database.', 'payment-gateway-pix-for-woocommerce'));
        }
        
        $crt_path = self::create_temp_certificate_file($crt_content, 'crt');
        $key_path = self::create_temp_certificate_file($key_content, 'key');
        
        if (empty($crt_path) || empty($key_path)) {
            return array('error' => __('Failed to create temporary certificate files.', 'payment-gateway-pix-for-woocommerce'));
        }

        $auth_basic = base64_encode($client_id . ':' . $client_secret);
        $auth_url = $base_url . '/v1/auth/';
        $parsed_url = wp_parse_url($base_url);
        $base_url_host = !empty($parsed_url['host']) ? $parsed_url['host'] : '';

        // Hook para adicionar certificados ao cURL
        add_action('http_api_curl', function (&$handle, $r) use ($crt_path, $key_path) {
            if (is_readable($crt_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLCERT, $crt_path);
            }
            if (is_readable($key_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLKEY, $key_path);
            }
            // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
            // This is necessary for secure authentication with the C6 Bank Pix API.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
            curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        }, 10, 2);

        $response = wp_remote_post($auth_url, [
            'headers' => [
                'Authorization' => 'Basic ' . $auth_basic,
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Host'          => $base_url_host
            ],
            'body'    => 'grant_type=client_credentials',
            'timeout' => 20,
        ]);

        // Remove o hook para não afetar outras requisições
        remove_all_actions('http_api_curl');

        if (is_wp_error($response)) {
            return array('error' => __('Authentication error: ', 'payment-gateway-pix-for-woocommerce') . $response->get_error_message());
        }

        $auth_data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($auth_data['access_token'])) {
            return array('error' => __('No token received from C6 API.', 'payment-gateway-pix-for-woocommerce'));
        }

        return array(
            'access_token' => $auth_data['access_token'],
            'expires_in'   => !empty($auth_data['expires_in']) ? intval($auth_data['expires_in']) : 480
        );
    }

    public static function verify_c6_pix_status($request)
    {
        $orderId = $request->get_param('orderId');

        if (!$orderId) {
            return new WP_REST_Response(array('error' => 'Missing orderId'), 400);
        }

        $order = wc_get_order($orderId);
        if (!$order) {
            return new WP_REST_Response(array('error' => 'Order not found'), 404);
        }

        // STEP 1: Verificar se PIX expirou ANTES da requisição à API
        if (self::is_pix_expired($order)) {
            self::expire_order($order, 'PIX expiration detected on status check');
            return new WP_REST_Response(array('status' => 'expired'), 200);
        }

        // STEP 2: Consultar API apenas se não expirou
        $result = self::verify_c6_pix_status_internal($orderId);

        if (isset($result['error'])) {
            return new WP_REST_Response(array('error' => $result['error']), isset($result['code']) ? $result['code'] : 500);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * SOLID: Single Responsibility - FAZ APENAS a requisição à API C6
     * NÃO verifica expiração (responsabilidade separada)
     * Usada pelo REST API e pelo cron
     */
    public static function verify_c6_pix_status_internal($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return array('error' => 'Order not found', 'code' => 404);
        }

        // PREPARAR dados para requisição
        // PREPARAR dados para requisição
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://baas-api-sandbox.c6bank.info'
            : 'https://baas-api.c6bank.info';

        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        
        // SECURITY: Get certificates from encoded storage in database
        $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
        $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
        
        $crt_path = !empty($crt_content) ? self::create_temp_certificate_file($crt_content, 'crt') : '';
        $key_path = !empty($key_content) ? self::create_temp_certificate_file($key_content, 'key') : '';

        // VALIDAR credenciais
        if (empty($client_id) || empty($client_secret)) {
            self::log_api_error('C6 credentials missing', array('order_id' => $order_id));
            return array('error' => 'Client ID or Client Secret not configured.', 'code' => 500);
        }
        if (empty($crt_content) || empty($key_content)) {
            self::log_api_error('C6 certificates missing', array('order_id' => $order_id));
            return array('error' => 'Certificate not configured.', 'code' => 500);
        }

        $pixTxID = $order->get_meta('_pix_txid');
        if (empty($pixTxID)) {
            return array('status' => 'pending');
        }

        // OBTER token de autenticação 
        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;
        $access_token = $order->get_meta('_c6_auth_token');
        $token_expiration = $order->get_meta('_c6_auth_expiration');

        if (empty($access_token) || empty($token_expiration) || ($now > $token_expiration)) {
            $auth_result = self::get_c6_auth_token($client_id, $client_secret, $base_url);

            if (!empty($auth_result['error'])) {
                self::log_api_error('C6 auth failed in status check', array(
                    'order_id' => $order_id,
                    'error' => $auth_result['error']
                ));
                return array('error' => $auth_result['error'], 'code' => 500);
            }

            $access_token = $auth_result['access_token'];
            $expires_in = $auth_result['expires_in'];

            $order->update_meta_data('_c6_auth_token', $access_token);
            $order->update_meta_data('_c6_auth_expiration', $now + $expires_in);
            $order->save();
        }

        // FAZER requisição à API C6
        return self::make_c6_api_request($access_token, $crt_path, $key_path, $base_url, $pixTxID, $order_id);
    }

    /**
     * SOLID: Single Responsibility - FAZ APENAS a requisição HTTP à API C6
     */
    private static function make_c6_api_request($access_token, $crt_path, $key_path, $base_url, $pixTxID, $order_id)
    {
        $pix_status_url = $base_url . '/v2/pix/cob/' . urlencode($pixTxID);

        // Hook para adicionar certificados ao cURL
        add_action('http_api_curl', function (&$handle, $r) use ($crt_path, $key_path) {
            if (is_readable($crt_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLCERT, $crt_path);
            }
            if (is_readable($key_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLKEY, $key_path);
            }
            // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
            // This is necessary for secure authentication with the C6 Bank Pix API.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
            curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        }, 10, 2);

        $response = wp_remote_get($pix_status_url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
                'Host'          => wp_parse_url($base_url)['host']
            ],
            'timeout' => 20,
        ]);

        // Remove hook
        remove_all_actions('http_api_curl');

        // PROCESSAR resposta
        if (is_wp_error($response)) {
            self::log_api_error('C6 API error in status check', array(
                'order_id' => $order_id,
                'error' => $response->get_error_message(),
                'txid' => $pixTxID
            ));
            return array('error' => 'Pix status error: ' . $response->get_error_message(), 'code' => 500);
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            self::log_api_error('C6 API non-200 response', array(
                'order_id' => $order_id,
                'response_code' => $response_code,
                'response_body' => wp_remote_retrieve_body($response),
                'txid' => $pixTxID
            ));
        }

        $pix_data = json_decode(wp_remote_retrieve_body($response), true);
        $status = !empty($pix_data['status']) ? strtolower($pix_data['status']) : 'pending';

        // PROCESSAR pagamento aprovado 
        if ($status === 'concluida') {
            self::complete_payment($order_id, $pixTxID);
        }

        return array('status' => $status);
    }

    /**
     * SOLID: Single Responsibility - completa APENAS o pagamento
     */
    private static function complete_payment($order_id, $pixTxID)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $current_status = $order->get_status();
        
        if ($current_status === 'pending') {
            $order->update_status('processing');
            $order->add_order_note(
                '[lkn_pix_for_woocommerce_c6] ' . sprintf(
                    // translators: %s is the payment value formatted by wc_price().
                    __('Payment completed via PIX (C6 Bank). Value: %s', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($order->get_total())
                )
            );
            $order->save();
            
            // Log completion
            self::log_api_info('PIX payment completed via status check', array(
                'order_id' => $order_id,
                'txid' => $pixTxID,
                'previous_status' => $current_status
            ));
        }
    }

    /**
     * SOLID: Helper para logging de erros da API
     */
    private static function log_api_error($message, $context = array())
    {
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log('error', $message, 'lkn_pix_for_woocommerce_c6', $context);
        }
    }

    /**
     * SOLID: Helper para logging de info da API  
     */
    private static function log_api_info($message, $context = array())
    {
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log('info', $message, 'lkn_pix_for_woocommerce_c6', $context);
        }
    }

    public static function create_pix_charge($access_token, $crt_path, $key_path, $base_url, $pix_key, $order, $extra_data = [])
    {
        $parsed_url = wp_parse_url($base_url);
        $pix_url = $base_url . '/v2/pix/cob';
        $pix_header = [
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type'  => 'application/json',
            'Host'          => !empty($parsed_url['host']) ? $parsed_url['host'] : ''
        ];

        // Casas decimais do WooCommerce
        $decimals = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2;

        // Expiration
        $expiration = isset($extra_data['expiration']) 
            ? intval($extra_data['expiration']) 
            : 1440 * 60;

        // Devedor
        $devedor = [];
        if (!empty($extra_data['cpf_cnpj_type']) && !empty($extra_data['cpf_cnpj_value'])) {
            if ($extra_data['cpf_cnpj_type'] === 'cpf') {
                $devedor['cpf'] = $extra_data['cpf_cnpj_value'];
                $devedor['nome'] = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
            } elseif ($extra_data['cpf_cnpj_type'] === 'cnpj') {
                $devedor['cnpj'] = $extra_data['cpf_cnpj_value'];
                $company = $order->get_billing_company();
                if (!empty($company)) {
                    $devedor['nome'] = $company;
                } else {
                    $devedor['nome'] = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
                }
            }
        }

        $pix_body = [
            "calendario" => ["expiracao" => $expiration],
            "devedor"    => $devedor,
            "valor"      => [
                "original" => number_format($order->get_total(), $decimals, '.', ''),
                "modalidadeAlteracao" => 1
            ],
            "chave" => $pix_key,
            "solicitacaoPagador" => "C6 PIX",
        ];

        // Hook para adicionar certificados ao cURL
        add_action('http_api_curl', function (&$handle, $r) use ($crt_path, $key_path) {
            if (is_readable($crt_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLCERT, $crt_path);
            }
            if (is_readable($key_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLKEY, $key_path);
            }
            // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
            // This is necessary for secure authentication with the C6 Bank Pix API.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
            curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        }, 10, 2);

        $response = wp_remote_post($pix_url, [
            'headers' => $pix_header,
            'body'    => wp_json_encode($pix_body),
            'timeout' => 20,
        ]);

        // Remove o hook para não afetar outras requisições
        remove_all_actions('http_api_curl');

        if (is_wp_error($response)) {
            return ['error' => 'Error creating Pix: ' . $response->get_error_message()];
        }

        $pix_data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($pix_data['pixCopiaECola'])) {
            return ['error' => 'Pix not generated correctly. Try again.'];
        }

        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $local_time = time() + $offset;

        $expiration_timestamp = $local_time + $expiration;
        $order->update_meta_data('_c6_pix_expiration', $expiration_timestamp);
        $order->update_meta_data('_c6_pix_created', $local_time);
        $order->save();

        return $pix_data;
    }

    public static function generate_c6_pix_qrcode_stub($client_id, $client_secret, $pix_key, $environment = 'sandbox')
    {
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        
        // SECURITY: Get certificates from encoded storage in database
        $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
        $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
        
        $crt_path = !empty($crt_content) ? self::create_temp_certificate_file($crt_content, 'crt') : '';
        $key_path = !empty($key_content) ? self::create_temp_certificate_file($key_content, 'key') : '';
        
        $amount     = 10;
        $cpf_cnpj_type = 'cpf';
        $cpf_cnpj_value = '83845155060';
        $expiration = 1440 * 60;

        // Define a URL conforme o ambiente
        $base_url = ($environment === 'production')
            ? 'https://baas-api.c6bank.info'
            : 'https://baas-api-sandbox.c6bank.info';

        // Autenticação
        $auth_result = self::get_c6_auth_token($client_id, $client_secret, $base_url);
        if (!empty($auth_result['error'])) {
            return [
                'status' => 'error',
                'message' => 'Invalid credentials, please check the filled data or save the settings and try again.'
            ];
        }
        $access_token = $auth_result['access_token'];

        // Corpo da requisição
        $devedor = [
            'cpf' => $cpf_cnpj_value,
            'nome' => 'Test User'
        ];

        $pix_body = [
            "calendario" => ["expiracao" => $expiration],
            "devedor" => $devedor,
            "valor"      => [
                "original" => number_format($amount, 2, '.', ''),
                "modalidadeAlteracao" => 1
            ],
            "chave" => $pix_key,
            "solicitacaoPagador" => "C6 PIX Test",
        ];

        $parsed_url = wp_parse_url($base_url);
        $pix_url = $base_url . '/v2/pix/cob';
        $pix_header = [
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type'  => 'application/json',
            'Host'          => !empty($parsed_url['host']) ? $parsed_url['host'] : ''
        ];

        // Hook para adicionar certificados ao cURL
        add_action('http_api_curl', function (&$handle, $r) use ($crt_path, $key_path) {
            if (is_readable($crt_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLCERT, $crt_path);
            }
            if (is_readable($key_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLKEY, $key_path);
            }
            // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
            // This is necessary for secure authentication with the C6 Bank Pix API.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
            curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        }, 10, 2);

        $response = wp_remote_post($pix_url, [
            'headers' => $pix_header,
            'body'    => wp_json_encode($pix_body),
            'timeout' => 20,
        ]);

        // Remove o hook para não afetar outras requisições
        remove_all_actions('http_api_curl');

        if (is_wp_error($response)) {
            return [
                'status' => 'error',
                'message' => 'Invalid credentials, please check the filled data or save the settings and try again.'
            ];
        }

        $pix_data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($pix_data['pixCopiaECola'])) {
            return [
                'status' => 'error',
                'message' => 'Invalid credentials, please check the filled data or save the settings and try again.'
            ];
        }

        $pixCopiaECola = $pix_data['pixCopiaECola'];
        $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCopiaECola);

        return [
            'status' => 'success',
            'message' => 'PIX successfully created.',
            'qrcode_url' => $qrCodeUrl
        ];
    }

    /**
     * SECURITY: Create temporary certificate file from encoded data (static method)
     * Creates secure temporary files for API usage
     */
    private static function create_temp_certificate_file($encoded_content, $type) 
    {
        $decoded_content = base64_decode($encoded_content);
        if ($decoded_content === false) {
            return '';
        }

        // Create temporary file with secure permissions
        $temp_file = wp_tempnam('c6_cert_' . $type . '_');
        if (!$temp_file) {
            return '';
        }

        // Write content to temp file
        if (file_put_contents($temp_file, $decoded_content) === false) {
            wp_delete_file($temp_file);
            return '';
        }

        // Set secure permissions using WP_Filesystem
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }
        if ($wp_filesystem) {
            $wp_filesystem->chmod($temp_file, 0600);
        }

        // Register for cleanup on shutdown
        register_shutdown_function(function() use ($temp_file) {
            if (file_exists($temp_file)) {
                wp_delete_file($temp_file);
            }
        });

        return $temp_file;
    }

    /**
     * WEBHOOK: Handle incoming C6 Pix webhook notifications
     */
    public function handle_c6_pix_webhook($request)
    {
        // Log webhook for debugging
        $this->log_webhook_received($request);

        // Validate and extract webhook data
        $validation_result = $this->validate_webhook_payload($request);
        if ($validation_result instanceof WP_REST_Response) {
            return $validation_result;
        }

        $end_to_end_id = $validation_result['end_to_end_id'];
        $pix_status = $validation_result['pix_status'];

        // Query C6 API to get txid
        $transaction_data = $this->query_pix_transaction($end_to_end_id);
        if ($transaction_data instanceof WP_REST_Response) {
            return $transaction_data;
        }

        // Find WooCommerce order
        $order = $this->find_order_by_txid($transaction_data['txid']);
        if ($order instanceof WP_REST_Response) {
            return $order;
        }

        // Process payment confirmation
        return $this->process_payment_confirmation($order, $end_to_end_id, $transaction_data);
    }

    /**
     * Log webhook received for debugging
     */
    private function log_webhook_received($request)
    {
        if (!class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        $payload = $request->get_json_params();
        $body_raw = $request->get_body();
        
        $logger->log('info', 'C6 Webhook received - DETAILED', 'lkn_pix_for_woocommerce_c6');
        $logger->log('info', 'Raw Body: ' . wp_json_encode($body_raw), 'lkn_pix_for_woocommerce_c6');
        $logger->log('info', 'JSON Payload: ' . wp_json_encode($payload), 'lkn_pix_for_woocommerce_c6');
        $logger->log('info', 'Headers: ' . wp_json_encode($request->get_headers()), 'lkn_pix_for_woocommerce_c6');
        $logger->log('info', 'Method: ' . $request->get_method(), 'lkn_pix_for_woocommerce_c6');
        $logger->log('info', 'Content-Type: ' . $request->get_content_type(), 'lkn_pix_for_woocommerce_c6');
    }

    /**
     * Validate webhook payload and extract required data
     */
    private function validate_webhook_payload($request)
    {
        $payload = $request->get_json_params();
        
        // Log detalhado para debug
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log('info', 'Validating webhook payload', 'lkn_pix_for_woocommerce_c6');
            $logger->log('info', 'Payload is_null: ' . (is_null($payload) ? 'true' : 'false'), 'lkn_pix_for_woocommerce_c6');
            $logger->log('info', 'Payload empty: ' . (empty($payload) ? 'true' : 'false'), 'lkn_pix_for_woocommerce_c6');
            
            if (is_array($payload)) {
                $logger->log('info', 'Payload keys: ' . wp_json_encode(array_keys($payload)), 'lkn_pix_for_woocommerce_c6');
                $logger->log('info', 'Has status: ' . (isset($payload['status']) ? 'true' : 'false'), 'lkn_pix_for_woocommerce_c6');
                $logger->log('info', 'Has service: ' . (isset($payload['service']) ? 'true' : 'false'), 'lkn_pix_for_woocommerce_c6');
                $logger->log('info', 'Has information: ' . (isset($payload['information']) ? 'true' : 'false'), 'lkn_pix_for_woocommerce_c6');
            } else {
                $logger->log('info', 'Payload is not array, type: ' . gettype($payload), 'lkn_pix_for_woocommerce_c6');
            }
        }

        // Basic structure validation
        if (empty($payload) || !isset($payload['status']) || !isset($payload['service']) || !isset($payload['information'])) {
            $this->log_error('Invalid C6 webhook payload - missing required fields', array(
                'payload_dump' => wp_json_encode($payload),
                'payload_type' => gettype($payload),
                'is_empty' => empty($payload),
                'has_status' => isset($payload['status']),
                'has_service' => isset($payload['service']),
                'has_information' => isset($payload['information'])
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Invalid webhook payload - missing required fields'
            ), 400);
        }

        // Service validation
        $service = sanitize_text_field($payload['service']);
        if (strtoupper($service) !== 'PIX') {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Webhook is not for PIX service'
            ), 400);
        }

        // Status validation
        $pix_status = sanitize_text_field($payload['status']);
        $pix_status_lower = strtolower($pix_status);
        if (!in_array($pix_status_lower, array('paid', 'concluida'))) {
            return new WP_REST_Response(array(
                'status' => 'success',
                'message' => 'Status not paid or concluida, ignoring webhook'
            ), 200);
        }

        // Information field validation
        $information_raw = $payload['information'];
        $information = json_decode($information_raw, true);
        
        if (json_last_error() !== JSON_ERROR_NONE || empty($information['pix']) || !is_array($information['pix'])) {
            $this->log_error('Invalid information field in C6 webhook', array(
                'information_raw' => $information_raw,
                'json_error' => json_last_error_msg()
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Invalid information field in webhook payload'
            ), 400);
        }

        // Extract endToEndId
        $pix_data = $information['pix'][0];
        $end_to_end_id = isset($pix_data['endToEndId']) ? sanitize_text_field($pix_data['endToEndId']) : '';
        
        if (empty($end_to_end_id)) {
            $this->log_error('endToEndId missing in webhook information', array('pix_data' => $pix_data));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'endToEndId missing in webhook payload'
            ), 400);
        }

        return array(
            'end_to_end_id' => $end_to_end_id,
            'pix_status' => $pix_status
        );
    }

    /**
     * Query C6 API to get transaction data by endToEndId
     */
    private function query_pix_transaction($end_to_end_id)
    {
        // Get C6 API configuration
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://baas-api-sandbox.c6bank.info'
            : 'https://baas-api.c6bank.info';

        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        $crt_content = !empty($settings['certificate_crt_content']) ? $settings['certificate_crt_content'] : '';
        $key_content = !empty($settings['certificate_key_content']) ? $settings['certificate_key_content'] : '';
        
        if (empty($client_id) || empty($client_secret) || empty($crt_content) || empty($key_content)) {
            $this->log_error('C6 credentials not configured for webhook processing');
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'C6 credentials not configured'
            ), 500);
        }

        // Create certificate files
        $crt_path = self::create_temp_certificate_file($crt_content, 'crt');
        $key_path = self::create_temp_certificate_file($key_content, 'key');
        
        if (empty($crt_path) || empty($key_path)) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Failed to create certificate files'
            ), 500);
        }

        // Get auth token
        $auth_result = self::get_c6_auth_token($client_id, $client_secret, $base_url);
        if (!empty($auth_result['error'])) {
            $this->log_error('Failed to get C6 auth token for webhook', array('error' => $auth_result['error']));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Authentication failed'
            ), 500);
        }

        // Query API
        $pix_query_url = $base_url . '/v2/pix/pix/' . urlencode($end_to_end_id);
        
        add_action('http_api_curl', function (&$handle, $r) use ($crt_path, $key_path) {
            if (is_readable($crt_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLCERT, $crt_path);
            }
            if (is_readable($key_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLKEY, $key_path);
            }
            // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
            // This is necessary for secure authentication with the C6 Bank Pix API.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
            curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        }, 10, 2);

        $response = wp_remote_get($pix_query_url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $auth_result['access_token'],
                'Content-Type'  => 'application/json',
                'Host'          => wp_parse_url($base_url)['host']
            ],
            'timeout' => 20,
        ]);

        remove_all_actions('http_api_curl');

        if (is_wp_error($response)) {
            $this->log_error('Failed to query C6 API for endToEndId', array(
                'end_to_end_id' => $end_to_end_id,
                'error' => $response->get_error_message()
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Failed to query C6 API'
            ), 500);
        }

        $pix_query_data = json_decode(wp_remote_retrieve_body($response), true);
        
        if (empty($pix_query_data['txid'])) {
            $this->log_error('txid not found in C6 API response', array(
                'end_to_end_id' => $end_to_end_id,
                'api_response' => $pix_query_data
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'txid not found in C6 API response'
            ), 404);
        }

        return array(
            'txid' => sanitize_text_field($pix_query_data['txid']),
            'valor' => isset($pix_query_data['valor']) ? sanitize_text_field($pix_query_data['valor']) : '',
            'horario' => isset($pix_query_data['horario']) ? sanitize_text_field($pix_query_data['horario']) : ''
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
            $this->log_error('Order not found for C6 webhook', array(
                'txid' => $txid
            ), 'warning');
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Order not found for txid: ' . $txid
            ), 404);
        }

        // Filter by payment method using native WooCommerce method
        foreach ($orders as $order) {
            if ($order->get_payment_method() === 'lkn_pix_for_woocommerce_c6') {
                return $order;
            }
        }

        // If no matching payment method found, log available payment methods
        $available_methods = array();
        foreach ($orders as $order) {
            $available_methods[] = $order->get_payment_method();
        }
        
        $this->log_error('Order found with txid but wrong payment method', array(
            'txid' => $txid,
            'available_payment_methods' => $available_methods,
            'expected_payment_method' => 'lkn_pix_for_woocommerce_c6'
        ), 'warning');

        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'Order found but payment method mismatch for txid: ' . $txid
        ), 404);
    }

    /**
     * Process payment confirmation for the order
     */
    private function process_payment_confirmation($order, $end_to_end_id, $transaction_data)
    {
        // Store webhook data in order meta
        $order->update_meta_data('_c6_webhook_received', time());
        $order->update_meta_data('_c6_webhook_end_to_end_id', $end_to_end_id);
        $order->update_meta_data('_c6_webhook_valor_api', $transaction_data['valor']);
        $order->update_meta_data('_c6_webhook_horario_api', $transaction_data['horario']);

        if ($order->get_status() === 'pending') {
            // Store transaction ID for refunds
            if (!empty($end_to_end_id)) {
                $order->set_transaction_id($end_to_end_id);
            }

            $order->update_status('processing');
            $order->add_order_note(
                '[lkn_pix_for_woocommerce_c6] ' . sprintf(
                    // translators: %1$s is the payment value formatted by wc_price(), %2$s is the endToEndId, %3$s is the received value, %4$s is the txid.
                    __('Payment completed via PIX C6 Webhook. Order Value: %1$s. EndToEndId: %2$s. Received Value: %3$s. TxID: %4$s', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($order->get_total()),
                    $end_to_end_id,
                    !empty($transaction_data['valor']) ? wc_price($transaction_data['valor']) : 'N/A',
                    $transaction_data['txid']
                )
            );
            $order->save();

            // Stop cron job
            self::unschedule_c6_pix_check($order->get_id());

            $this->log_info('C6 PIX payment completed via webhook', array(
                'order_id' => $order->get_id(),
                'txid' => $transaction_data['txid'],
                'end_to_end_id' => $end_to_end_id,
                'valor_api' => $transaction_data['valor']
            ));
        } else {
            $this->log_info('Order already processed, ignoring webhook', array(
                'order_id' => $order->get_id(),
                'order_status' => $order->get_status(),
                'txid' => $transaction_data['txid']
            ));
        }

        return new WP_REST_Response(array(
            'status' => 'success',
            'message' => 'Payment processed successfully'
        ), 200);
    }

    /**
     * Log error message
     */
    private function log_error($message, $context = array(), $level = 'error')
    {
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log($level, $message, 'lkn_pix_for_woocommerce_c6');
            
            // Log context separately for better visibility
            if (!empty($context)) {
                $logger->log($level, 'Context: ' . wp_json_encode($context), 'lkn_pix_for_woocommerce_c6');
            }
        }
    }

    /**
     * Log info message
     */
    private function log_info($message, $context = array())
    {
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log('info', $message, 'lkn_pix_for_woocommerce_c6');
            
            // Log context separately for better visibility
            if (!empty($context)) {
                $logger->log('info', 'Context: ' . wp_json_encode($context), 'lkn_pix_for_woocommerce_c6');
            }
        }
    }

    /**
     * WEBHOOK: Register webhook URL with C6 Bank API
     * 
     * @param string $access_token C6 API access token
     * @param string $crt_path Path to certificate file
     * @param string $key_path Path to private key file
     * @param string $base_url C6 API base URL
     * @param string $pix_key Pix key used for webhook registration
     * @param string $webhook_url Webhook URL to register
     * @return array Result array with success/error status
     */
    public static function register_c6_webhook($access_token, $crt_path, $key_path, $base_url, $pix_key, $webhook_url)
    {
        $webhook_endpoint = $base_url . '/v2/pix/webhook/' . urlencode($pix_key);
        $parsed_url = wp_parse_url($base_url);
        
        $webhook_data = array(
            'webhookUrl' => $webhook_url
        );

        // Hook para adicionar certificados ao cURL
        add_action('http_api_curl', function (&$handle, $r) use ($crt_path, $key_path) {
            if (is_readable($crt_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLCERT, $crt_path);
            }
            if (is_readable($key_path)) {
                // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
                // This is necessary for secure authentication with the C6 Bank Pix API.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
                curl_setopt($handle, CURLOPT_SSLKEY, $key_path);
            }
            // We use cURL here because WordPress HTTP API does not support SSL certificates (CURLOPT_SSLCERT/CURLOPT_SSLKEY).
            // This is necessary for secure authentication with the C6 Bank Pix API.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for mTLS integration with C6 Bank Pix API.
            curl_setopt($handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        }, 10, 2);

        $response = wp_remote_request($webhook_endpoint, [
            'method'  => 'PUT',
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
                'Host'          => !empty($parsed_url['host']) ? $parsed_url['host'] : ''
            ],
            'body'    => wp_json_encode($webhook_data),
            'timeout' => 30,
        ]);

        // Remove o hook para não afetar outras requisições
        remove_all_actions('http_api_curl');

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => __('Webhook registration error: ', 'payment-gateway-pix-for-woocommerce') . $response->get_error_message()
            );
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        if ($response_code === 200 || $response_code === 201) {
            return array(
                'success' => true,
                'message' => __('Webhook registered successfully with C6 Bank.', 'payment-gateway-pix-for-woocommerce'),
                'response' => $response_body
            );
        } else {
            return array(
                'success' => false,
                'error' => sprintf(
                    // translators: %1$d is the HTTP response code, %2$s is the response body.
                    __('Failed to register webhook (HTTP %1$d): %2$s', 'payment-gateway-pix-for-woocommerce'),
                    $response_code,
                    $response_body
                )
            );
        }
    }

    /**
     * WEBHOOK: Get current webhook URL that should be registered with C6
     * 
     * @return string The webhook URL
     */
    public static function get_webhook_url()
    {
        return get_rest_url(null, 'pixforwoo/c6_pix_webhook');
    }
}