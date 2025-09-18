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
        register_rest_route('pixC6', '/verifyPix', array(
            'methods' => 'POST',
            'callback' => array($this, 'verifyPix'),
            'permission_callback' => '__return_true',
        ));
    }

    public function verifyPix($request)
    {
        $logger = new WC_Logger();
        $data = array(
            'token' => get_option('woocommerce_lkn_pix_for_woocommerce_c6_settings')['api_token'],
            'apiKey' => sanitize_text_field($_POST['apiKey']),
            'transaction_id' => sanitize_text_field($_POST['transaction_id']),
            'notification_id' => sanitize_text_field($_POST['notification_id']),
        );

        // Troque para o endpoint correto da C6
        $url = "https://api.c6bank.com/pix/notification";

        $response = wp_remote_post(
            $url,
            array(
                'method' => 'POST',
                'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                'body' => wp_json_encode($data)
            )
        );

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-c6-endpoint', array(
                'error_message' => $error_message,
            ));
            return new WP_Error($error_message, array('status' => 404));
        } else {
            $bodyResponse = json_decode(wp_remote_retrieve_body($response))->status_request;
            if ($bodyResponse->status == 'paid' || $bodyResponse->status == 'completed') {
                $order = new WC_Order($bodyResponse->order_id);
                $order->update_status('processing');
                $order->save();
                $logger->log('info', 'plugin-payment-pix-for-woocommerce-c6-endpoint', array(
                    'id' => $bodyResponse->order_id,
                    'status' => $bodyResponse->status,
                ));
            } else {
                $logger->log('error', 'plugin-payment-pix-for-woocommerce-c6-endpoint', array(
                    'error_message' => ($bodyResponse->response_message),
                ));
                return new WP_Error($bodyResponse->response_message, array('status' => 404));
            }
        }
    }
}