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
    }

    public function verifyPix($request)
    {
        $logger = new WC_Logger();
        $data = array(
            'token' => get_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings')['api_token'],
            'apiKey' => isset($_POST['apiKey']) ? sanitize_text_field(wp_unslash($_POST['apiKey'])) : '',
            'transaction_id' => isset($_POST['transaction_id']) ? sanitize_text_field(wp_unslash($_POST['transaction_id'])) : '',
            'notification_id' => isset($_POST['notification_id']) ? sanitize_text_field(wp_unslash($_POST['notification_id'])) : '',
        );

        $url = "https://pix.paghiper.com/invoice/notification";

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
            $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                'error_message' => $error_message,
            ));
            return new WP_Error($error_message, array('status' => 404));
        } else {
            $bodyResponse = json_decode(wp_remote_retrieve_body($response))->status_request;
            if ($bodyResponse->status == 'paid' || $bodyResponse->status == 'completed') {
                $order = new WC_Order($bodyResponse->order_id);
                $order->update_status('processing');
                $order->save();
                $logger->log('info', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                    'id' => $bodyResponse->order_id,
                    'status' => $bodyResponse->status,
                ));
            } else {
                $logger->log('error', 'plugin-payment-pix-for-woocommerce-endpoint', array(
                    'error_message' => ($bodyResponse->response_message),
                ));
                return new WP_Error($bodyResponse->response_message, array('status' => 404));
            }
        }
    }
}
