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

        // Verifica se já passou o tempo limite configurado
        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $expiration_minutes = isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) : 1440; // Default 24h
        $expiration_seconds = $expiration_minutes * 60;
        
        $cron_started = $order->get_meta('_c6_pix_cron_started');
        if ($cron_started && (time() - intval($cron_started)) > $expiration_seconds) {
            self::unschedule_c6_pix_check($order_id);
            return;
        }

        // Se o pedido não está mais pendente ou aguardando, para o cron
        if (!in_array($order->get_status(), array('pending', 'on-hold'))) {
            self::unschedule_c6_pix_check($order_id);
            return;
        }

        // Verifica o status usando a mesma lógica do REST API
        $result = self::verify_c6_pix_status_internal($order_id);

        // Se o status for concluída, para o cron
        if (isset($result['status']) && $result['status'] === 'concluida') {
            self::unschedule_c6_pix_check($order_id);
        }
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

        $result = self::verify_c6_pix_status_internal($orderId);

        if (isset($result['error'])) {
            return new WP_REST_Response(array('error' => $result['error']), isset($result['code']) ? $result['code'] : 500);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Função interna para verificar status do PIX (usada pelo REST API e pelo cron)
     */
    public static function verify_c6_pix_status_internal($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return array('error' => 'Order not found', 'code' => 404);
        }

        $expiration_timestamp = $order->get_meta('_c6_pix_expiration');
        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;
        if ( !empty($expiration_timestamp) && $now > intval($expiration_timestamp) ) {
            // Only update status if order is pending or on-hold
            $current_status = $order->get_status();
            if (in_array($current_status, array('pending', 'on-hold'))) {
                $order->update_status('failed');
                $order->add_order_note('[lkn_pix_for_woocommerce_c6] ' . __('Order automatically cancelled due to PIX expiration.', 'payment-gateway-pix-for-woocommerce'));
                $order->save();
            }
            return array('status' => 'expired');
        }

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

        if (empty($client_id) || empty($client_secret)) {
            return array('error' => 'Client ID or Client Secret not configured.', 'code' => 500);
        }
        if (empty($crt_content)) {
            return array('error' => 'Certificate .crt not configured.', 'code' => 500);
        }
        if (empty($key_content)) {
            return array('error' => 'Certificate .key not configured.', 'code' => 500);
        }

        $pixTxID = $order->get_meta('_pix_txid');
        if (empty($pixTxID)) {
            return array('status' => 'pending');
        }

        // Token logic (8 min)
        $access_token = $order->get_meta('_c6_auth_token');
        $token_expiration = $order->get_meta('_c6_auth_expiration');
        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;

        if (empty($access_token) || empty($token_expiration) || ($now > $token_expiration)) {
            $auth_result = self::get_c6_auth_token($client_id, $client_secret, $base_url);

            if (!empty($auth_result['error'])) {
                return array('error' => $auth_result['error'], 'code' => 500);
            }

            $access_token = $auth_result['access_token'];
            $expires_in = $auth_result['expires_in'];

            $order->update_meta_data('_c6_auth_token', $access_token);
            $order->update_meta_data('_c6_auth_expiration', $now + $expires_in);
            $order->save();
        }

        // Check Pix status by txid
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

        // Remove o hook para não afetar outras requisições
        remove_all_actions('http_api_curl');

        if (is_wp_error($response)) {
            return array('error' => 'Pix status error: ' . $response->get_error_message(), 'code' => 500);
        }

        $pix_data = json_decode(wp_remote_retrieve_body($response), true);
        $status = !empty($pix_data['status']) ? strtolower($pix_data['status']) : 'pending';

        if ($status === 'concluida') {
            $current_status = $order->get_status();
            
            if (in_array($current_status, array('pending', 'on-hold'))) {
                $order->update_status('processing');
                $order->add_order_note(
                    '[lkn_pix_for_woocommerce_c6] ' . sprintf(
                        // translators: %s is the payment value formatted by wc_price().
                        __('Payment completed via PIX (C6 Bank). Value: %s', 'payment-gateway-pix-for-woocommerce'),
                        wc_price($order->get_total())
                    )
                );
                $order->save();
            }
        }

        return array('status' => $status);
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
        // SECURITY: Log webhook payload for debugging
        $payload = $request->get_json_params();
        $headers = $request->get_headers();

        // Log the webhook for debugging
        if (class_exists('WC_Logger')) {
            $logger = new WC_Logger();
            $logger->log('info', 'lkn_pix_for_woocommerce_c6', array(
                'message' => 'C6 Webhook received',
                'payload' => $payload,
                'headers' => $headers,
                'timestamp' => gmdate('Y-m-d H:i:s')
            ));
        }

        // Validate webhook payload
        if (empty($payload) || !isset($payload['txid'])) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Invalid webhook payload'
            ), 400);
        }

        $txid = sanitize_text_field($payload['txid']);
        $pix_status = isset($payload['status']) ? sanitize_text_field($payload['status']) : '';

        // Find order by txid
        $orders = wc_get_orders(array(
            'meta_key' => '_pix_txid',
            'meta_value' => $txid,
            'meta_compare' => '=',
            'limit' => 1,
            'status' => array('pending', 'on-hold')
        ));

        if (empty($orders)) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Order not found for txid: ' . $txid
            ), 404);
        }

        $order = $orders[0];

        // Process webhook based on status
        if (strtolower($pix_status) === 'concluida') {
            // Payment completed
            if (in_array($order->get_status(), array('pending', 'on-hold'))) {
                $order->update_status('processing');
                $order->add_order_note(
                    '[lkn_pix_for_woocommerce_c6] ' . sprintf(
                        // translators: %1$s is the payment value formatted by wc_price(), %2$s is the transaction ID.
                        __('Payment completed via PIX C6 Webhook. Value: %1$s. TxID: %2$s', 'payment-gateway-pix-for-woocommerce'),
                        wc_price($order->get_total()),
                        $txid
                    )
                );
                $order->save();

                // Stop cron job
                self::unschedule_c6_pix_check($order->get_id());
            }

            return new WP_REST_Response(array(
                'status' => 'success',
                'message' => 'Payment processed successfully'
            ), 200);
        }

        // Other statuses (expired, cancelled, etc.)
        $order->add_order_note(
            '[lkn_pix_for_woocommerce_c6] ' . sprintf(
                // translators: %1$s is the PIX status, %2$s is the transaction ID.
                __('PIX C6 Webhook: Status updated to %1$s. TxID: %2$s', 'payment-gateway-pix-for-woocommerce'),
                $pix_status,
                $txid
            )
        );
        $order->save();

        return new WP_REST_Response(array(
            'status' => 'success',
            'message' => 'Webhook processed'
        ), 200);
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