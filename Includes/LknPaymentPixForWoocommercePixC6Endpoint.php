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

    public function verify_c6_pix_status($request)
    {
        $orderId = $request->get_param('orderId');
        if (!$orderId) {
            return new WP_REST_Response(array('error' => 'Missing orderId'), 400);
        }

        $order = wc_get_order($orderId);
        if (!$order) {
            return new WP_REST_Response(array('error' => 'Order not found'), 404);
        }

        $pixTxID = $order->get_meta('_pix_txid');
        if (empty($pixTxID)) {
            return new WP_REST_Response(array('status' => 'processing'), 200);
        }

        // Verifica se já existe token válido
        $access_token = $order->get_meta('_c6_auth_token');
        $token_expiration = $order->get_meta('_c6_auth_expiration');
        $now = time();

        $crt_path = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . 'Includes/certs/cert.crt';
        $key_path = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . 'Includes/certs/cert.key';

        if (!$this->check_cert_file($crt_path)) {
            return new WP_REST_Response(array('error' => 'Certificate file not found or not readable: ' . $crt_path), 500);
        }
        if (!$this->check_cert_file($key_path)) {
            return new WP_REST_Response(array('error' => 'Certificate file not found or not readable: ' . $key_path), 500);
        }

        if (empty($access_token) || empty($token_expiration) || ($now > $token_expiration)) {
            // Gera novo token

            $auth_url = 'https://baas-api-sandbox.c6bank.info/v1/auth/';
            $auth_header = [
                'Authorization: Basic YzA5OTJlMjAtYjAyMy00MzY1LWIwNmYtZWE3ZTc2ZjU1MDcxOjRuS2RkSnhZbWdROUtSaVVQOEQzR0pZSENsREkxRlU1',
                'Content-Type: application/x-www-form-urlencoded',
                'Host: baas-api-sandbox.c6bank.info'
            ];

            $ch = curl_init($auth_url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $auth_header);
            curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
            curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
            curl_setopt($ch, CURLOPT_POSTFIELDS, 'grant_type=client_credentials');
            $auth_response = curl_exec($ch);
            $auth_error = curl_error($ch);
            curl_close($ch);

            if ($auth_error || !$auth_response) {
                return new WP_REST_Response(array('error' => 'Auth error: ' . $auth_error), 500);
            }

            $auth_data = json_decode($auth_response, true);
            if (empty($auth_data['access_token'])) {
                return new WP_REST_Response(array('error' => 'No token received'), 500);
            }
            $access_token = $auth_data['access_token'];
            $expires_in = !empty($auth_data['expires_in']) ? intval($auth_data['expires_in']) : 480; // fallback 8min

            // Salva token e expiração no pedido
            $order->update_meta_data('_c6_auth_token', $access_token);
            $order->update_meta_data('_c6_auth_expiration', $now + $expires_in);
            $order->save();
        }

        // Consulta status do Pix pelo txid
        $pix_status_url = 'https://baas-api-sandbox.c6bank.info/v2/pix/cob/' . urlencode($pixTxID);
        $pix_header = [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json',
            'Host: baas-api-sandbox.c6bank.info'
        ];

        $ch = curl_init($pix_status_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $pix_header);
        curl_setopt($ch, CURLOPT_SSLCERT, $crt_path);
        curl_setopt($ch, CURLOPT_SSLKEY, $key_path);
        $pix_response = curl_exec($ch);
        $pix_error = curl_error($ch);
        curl_close($ch);

        if ($pix_error || !$pix_response) {
            return new WP_REST_Response(array('error' => 'Pix status error: ' . $pix_error), 500);
        }

        $pix_data = json_decode($pix_response, true);

        // Retorna status do Pix (ou 'processing' se não existir)
        $status = !empty($pix_data['status']) ? strtolower($pix_data['status']) : 'processing';

        $status = 'concluida';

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
}