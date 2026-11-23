<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WC_Order;
use WP_Error;
use WC_Logger;
use WP_REST_Response;

class LknPaymentPixForWoocommercePixPagHiperEndpoint
{
    public function registerVerifyPixEndPoint()
    {
        register_rest_route('pixPagHiper', '/verifyPix', array(
            'methods' => 'POST',
            'callback' => array($this, 'verifyPix'),
            'permission_callback' => '__return_true',
        ));
        
        register_rest_route('pixPagHiper', '/checkStatus', array(
            'methods' => 'GET',
            'callback' => array($this, 'checkPaymentStatus'),
            'permission_callback' => '__return_true',
        ));
    }

    public function verifyPix($request)
    {
        // SECURITY: public route that triggers an outbound PagHiper API call.
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('paghiper_webhook_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 40, 60, 600)) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Too many requests'
            ), 429);
        }

        $logger = new WC_Logger();

        // SECURITY: this REST route is public. Everything in the request is untrusted input.
        $transaction_id = $request->get_param('transaction_id');
        $transaction_id = !empty($transaction_id)
            ? sanitize_text_field(wp_unslash($transaction_id))
            : '';
        $api_key = $request->get_param('apiKey');
        $api_key = !empty($api_key) ? sanitize_text_field(wp_unslash($api_key)) : '';
        $notification_id = $request->get_param('notification_id');
        $notification_id = !empty($notification_id) ? sanitize_text_field(wp_unslash($notification_id)) : '';

        if ('' === $transaction_id || '' === $api_key) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Missing transaction_id or apiKey'
            ), 400);
        }

        $settings = get_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings', array());
        $api_token = isset($settings['api_token']) ? $settings['api_token'] : '';

        if ('' === $api_token) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'PagHiper credentials not configured'
            ), 500);
        }

        // Reject notifications for a transaction that does not belong to a PagHiper order here.
        $orders = wc_get_orders(array(
            'meta_key' => '_pix_transaction_id',
            'meta_value' => $transaction_id,
            'meta_compare' => '=',
            'limit' => 1,
        ));

        if (empty($orders)) {
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'message' => 'PagHiper webhook rejected: unknown transaction_id',
                'transaction_id' => $transaction_id,
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Unknown transaction'
            ), 404);
        }

        $order = $orders[0];

        if ('lkn_pix_for_woocommerce_paghiper' !== $order->get_payment_method()) {
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'message' => 'PagHiper webhook rejected: payment method mismatch',
                'order_id' => $order->get_id(),
                'payment_method' => $order->get_payment_method(),
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Payment method mismatch'
            ), 403);
        }

        $data = array(
            'token' => $api_token,
            'apiKey' => $api_key,
            'transaction_id' => $transaction_id,
            'notification_id' => $notification_id,
        );

        $url = 'https://pix.paghiper.com/invoice/notification';

        $response = wp_remote_post(
            $url,
            array(
                'method' => 'POST',
                'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                'body' => wp_json_encode($data),
                'timeout' => 20,
            )
        );

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'error_message' => $error_message,
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Could not reach PagHiper'
            ), 502);
        }

        $body = json_decode(wp_remote_retrieve_body($response));

        if (empty($body) || empty($body->status_request)) {
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'message' => 'PagHiper returned an unreadable response',
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Unreadable PagHiper response'
            ), 502);
        }

        $status_request = $body->status_request;

        // Never trust anything but PagHiper's own verdict, and only when it points at this order.
        $paid = isset($status_request->status)
            && in_array($status_request->status, array('paid', 'completed'), true);

        if (!$paid) {
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'message' => 'PagHiper reported a non-paid status',
                'status' => isset($status_request->status) ? $status_request->status : 'unknown',
            ));
            return new WP_REST_Response(array(
                'status' => 'accepted',
                'message' => 'Notification received; payment not confirmed by PagHiper'
            ), 200);
        }

        if (!isset($status_request->order_id) || (string) $status_request->order_id !== (string) $order->get_id()) {
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'message' => 'PagHiper response points to a different order',
                'expected_order_id' => $order->get_id(),
                'response_order_id' => isset($status_request->order_id) ? $status_request->order_id : null,
            ));
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Order mismatch'
            ), 403);
        }

        // Reject replays: only a still-pending order may be completed.
        if ('pending' !== $order->get_status()) {
            return new WP_REST_Response(array(
                'status' => 'success',
                'message' => 'Already processed'
            ), 200);
        }

        $remote_ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';

        $order->update_meta_data('_paghiper_webhook_received', time());
        $order->update_meta_data('_paghiper_webhook_remote_ip', $remote_ip);
        $order->update_status('processing');
        $order->add_order_note(
            '[lkn_pix_for_woocommerce_paghiper] '
            . __('PIX payment confirmed via PagHiper webhook (verified with PagHiper).', 'payment-gateway-pix-for-woocommerce')
        );
        $order->save();

        $logger->log('info', 'plugin-payment-pix-for-woocommerce-endpoint', array(
            'id' => $order->get_id(),
            'status' => $status_request->status,
        ));

        return new WP_REST_Response(array(
            'status' => 'success',
            'message' => 'Payment verified and completed'
        ), 200);
    }

    public function checkPaymentStatus($request)
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('paghiper_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 60, 60, 600)) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Too many requests'), 429);
        }

        $orderId = isset($_GET['orderId']) ? sanitize_text_field(wp_unslash($_GET['orderId'])) : '';
        
        if (empty($orderId)) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Order ID is required'), 400);
        }

        $order = wc_get_order($orderId);
        if (!$order) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Order not found'), 404);
        }

        // Verificar se o PIX expirou
        $expirationTimestamp = $order->get_meta('_pix_expiration_timestamp');
        if ($expirationTimestamp && time() > $expirationTimestamp) {
            return new WP_REST_Response(array('status' => 'expired'), 200);
        }

        // Verificar status atual do pedido - se já foi processado, não precisa verificar na API
        if ($order->get_status() === 'processing' || $order->get_status() === 'completed') {
            return new WP_REST_Response(array('status' => 'completed'), 200);
        }

        // Só fazer requisição para o PagHiper se o pedido estiver pendente
        if ($order->get_status() === 'pending') {
            $transactionId = $order->get_meta('_pix_transaction_id');
            if (empty($transactionId)) {
                return new WP_REST_Response(array('status' => 'pending'), 200);
            }

            $settings = get_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings');
            $data = array(
                'token' => $settings['api_token'],
                'apiKey' => $settings['api_key'],
                'transaction_id' => $transactionId
            );

            $url = "https://pix.paghiper.com/invoice/status/";
            $response = wp_remote_post(
                $url,
                array(
                    'method' => 'POST',
                    'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                    'body' => wp_json_encode($data),
                    'timeout' => 15
                )
            );

            if (is_wp_error($response)) {
                // Em caso de erro na API, retorna status pendente para não interromper o fluxo
                return new WP_REST_Response(array('status' => 'pending'), 200);
            }

            $bodyResponse = json_decode(wp_remote_retrieve_body($response));
            
            // Log para debug
            $logger = new WC_Logger();
            $logger->log('info', 'paghiper-status-check', array(
                'order_id' => $orderId,
                'transaction_id' => $transactionId,
                'response' => $bodyResponse
            ));

            if (isset($bodyResponse->status_request)) {
                $status = $bodyResponse->status_request->status;
                
                if ($status === 'paid' || $status === 'completed') {
                    // Atualizar status do pedido
                    $order->update_status('processing', __('Payment confirmed via PagHiper API', 'payment-gateway-pix-for-woocommerce'));
                    $order->add_order_note('[lkn_pix_for_woocommerce_paghiper] ' . __('PIX payment confirmed via PagHiper API query.', 'payment-gateway-pix-for-woocommerce'));
                    $order->save();
                    return new WP_REST_Response(array('status' => 'completed'), 200);
                } elseif ($status === 'canceled' || $status === 'expired') {
                    return new WP_REST_Response(array('status' => 'expired'), 200);
                }
            }
        }

        return new WP_REST_Response(array('status' => 'pending'), 200);
    }
}
