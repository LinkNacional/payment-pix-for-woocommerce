<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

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
    }

    private function check_cert_file($filepath) {
        return file_exists($filepath) && is_readable($filepath);
    }

    public static function get_c6_auth_token($crt_path, $key_path, $client_id, $client_secret, $base_url) {
        $auth_basic = base64_encode($client_id . ':' . $client_secret);
        $auth_url = $base_url . '/v1/auth/';
        $auth_header = [
            'Authorization: Basic ' . $auth_basic,
            'Content-Type: application/x-www-form-urlencoded',
            'Host: ' . parse_url($base_url, PHP_URL_HOST)
        ];

        $ch = curl_init($auth_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $auth_header);
        curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
        curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
        curl_setopt($ch, CURLOPT_POSTFIELDS, 'grant_type=client_credentials');
        $auth_response = curl_exec($ch);
        error_log(json_encode($auth_response));
        $auth_error = curl_error($ch);
        curl_close($ch);

        if ($auth_error || !$auth_response) {
            return array('error' => __('Authentication error: ', 'gateway-de-pagamento-pix-para-woocommerce') . $auth_error);
        }

        $auth_data = json_decode($auth_response, true);
        if (empty($auth_data['access_token'])) {
            return array('error' => __('No token received from C6 API.', 'gateway-de-pagamento-pix-para-woocommerce'));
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

        $expiration_timestamp = $order->get_meta('_c6_pix_expiration');
        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;
        if ( !empty($expiration_timestamp) && $now > intval($expiration_timestamp) ) {
            // TODO remove
            $generate_after_exp = $order->get_meta('_generate_pix_after_expiration');
            $order->update_status('cancelled');
            $order->add_order_note(__('Order automatically cancelled due to PIX expiration.', 'gateway-de-pagamento-pix-para-woocommerce'));
            $order->save();
            return new WP_REST_Response(array('status' => 'expired'), 200);
        }

        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings', []);
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = ($environment === 'sandbox')
            ? 'https://baas-api-sandbox.c6bank.info'
            : 'https://baas-api.c6bank.info';

        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        $crt_path = !empty($settings['certificate_crt_path']) ? PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . $settings['certificate_crt_path'] : '';
        $key_path = !empty($settings['certificate_key_path']) ? PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . $settings['certificate_key_path'] : '';

        if (empty($client_id) || empty($client_secret)) {
            return new WP_REST_Response(array('error' => 'Client ID or Client Secret not configured.'), 500);
        }
        if (empty($crt_path) || !file_exists($crt_path)) {
            return new WP_REST_Response(array('error' => 'Certificate .crt file not found: ' . $crt_path), 500);
        }
        if (empty($key_path) || !file_exists($key_path)) {
            return new WP_REST_Response(array('error' => 'Certificate .key file not found: ' . $key_path), 500);
        }

        $pixTxID = $order->get_meta('_pix_txid');
        error_log('ID: ' . $pixTxID);
        if (empty($pixTxID)) {
            return new WP_REST_Response(array('status' => 'pending'), 200);
        }

        // Token logic (8 min)
        $access_token = $order->get_meta('_c6_auth_token');
        $token_expiration = $order->get_meta('_c6_auth_expiration');
        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;

        if (empty($access_token) || empty($token_expiration) || ($now > $token_expiration)) {
            error_log('nova requisição');
            $auth_result = self::get_c6_auth_token($crt_path, $key_path, $client_id, $client_secret, $base_url);

            if (!empty($auth_result['error'])) {
                return new WP_REST_Response(array('error' => $auth_result['error']), 500);
            }

            $access_token = $auth_result['access_token'];
            $expires_in = $auth_result['expires_in'];

            $order->update_meta_data('_c6_auth_token', $access_token);
            $order->update_meta_data('_c6_auth_expiration', $now + $expires_in);
            $order->save();
        }

        // Check Pix status by txid
        $pix_status_url = $base_url . '/v2/pix/cob/' . urlencode($pixTxID);
        $pix_header = [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json',
            'Host: ' . parse_url($base_url, PHP_URL_HOST)
        ];

        $ch = curl_init($pix_status_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $pix_header);
        curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
        curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
        $pix_response = curl_exec($ch);
        error_log(json_encode($pix_response));
        $pix_error = curl_error($ch);
        curl_close($ch);

        if ($pix_error || !$pix_response) {
            return new WP_REST_Response(array('error' => 'Pix status error: ' . $pix_error), 500);
        }

        $pix_data = json_decode($pix_response, true);
        $status = !empty($pix_data['status']) ? strtolower($pix_data['status']) : 'pending';

        if ($status === 'concluida') {
            $order->update_status('processing');
            $order->add_order_note(
                sprintf(
                    __('Payment completed via PIX (C6 Bank). Value: %s', 'gateway-de-pagamento-pix-para-woocommerce'),
                    wc_price($order->get_total())
                )
            );
            $order->save();
        }

        return new WP_REST_Response(array('status' => $status), 200);
    }

    public static function create_pix_charge($access_token, $crt_path, $key_path, $base_url, $pix_key, $order, $extra_data = [])
    {
        $pix_url = $base_url . '/v2/pix/cob';
        $pix_header = [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json',
            'Host' => parse_url($base_url, PHP_URL_HOST)
        ];

        error_log(wc_get_price_decimals());

        // Casas decimais do WooCommerce
        $decimals = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2;

        // Expiration
        $expiration = isset($extra_data['expiration']) ? intval($extra_data['expiration']) : 1800;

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

        error_log($expiration);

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

        $ch = curl_init($pix_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $pix_header);
        curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
        curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($pix_body));
        $pix_response = curl_exec($ch);
        error_log(json_encode($pix_response));
        $pix_error = curl_error($ch);
        curl_close($ch);

        if ($pix_error || !$pix_response) {
            return ['error' => 'Error creating Pix: ' . $pix_error];
        }

        $pix_data = json_decode($pix_response, true);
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
        $crt_path = !empty($settings['certificate_crt_path']) ? PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . $settings['certificate_crt_path'] : '';
        $key_path = !empty($settings['certificate_key_path']) ? PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . $settings['certificate_key_path'] : '';
        $amount     = 10;
        $cpf_cnpj_type = 'cpf';
        $cpf_cnpj_value = '83845155060';
        $expiration = 1800;

        // Define a URL conforme o ambiente
        $base_url = ($environment === 'production')
            ? 'https://baas-api.c6bank.info'
            : 'https://baas-api-sandbox.c6bank.info';

        // Autenticação
        $auth_result = self::get_c6_auth_token($crt_path, $key_path, $client_id, $client_secret, $base_url);
        error_log(json_encode($auth_result));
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

        $pix_url = $base_url . '/v2/pix/cob';
        $pix_header = [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json',
            'Host' => parse_url($base_url, PHP_URL_HOST)
        ];

        $ch = curl_init($pix_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $pix_header);
        curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
        curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($pix_body));
        $pix_response = curl_exec($ch);

        error_log(json_encode($pix_response));
        $pix_error = curl_error($ch);
        curl_close($ch);

        if ($pix_error || !$pix_response) {
            return [
                'status' => 'error',
                'message' => 'Invalid credentials, please check the filled data or save the settings and try again.'
            ];
        }

        $pix_data = json_decode($pix_response, true);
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
}