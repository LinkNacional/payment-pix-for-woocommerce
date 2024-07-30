<?php
namespace Lkn\PaymentPixForWoocommerce\Includes;

use WC_Order;
use WP_Error;
use WP_REST_Response;

class LknPaymentPixForWoocommercePixPagHiperEndpoint  {
    public function registerVerifyPixEndPoint() {
        register_rest_route('pixPagHiper', '/verifyPix', array(
            'methods' => 'POST',
            'callback' => array($this, 'verifyPix'),
            'permission_callback' => '__return_true',
        ));
    }
    
    public function verifyPix($request) {
        $data = array(
            'token' => get_option('woocommerce_lkn_pix_for_woocommerce_paghiper_settings')['api_token'],
            'apiKey' => $_POST['apiKey'],
            'transaction_id' => $_POST['transaction_id'],
            'notification_id' => $_POST['notification_id'],
        );
        
        $url = "https://pix.paghiper.com/invoice/notification";

        $response = wp_remote_post( $url, array(
            'method' => 'POST',
            'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
            'body' => json_encode($data)
            )
        );
        
        
        if ( is_wp_error( $response ) ) {
            $error_message = $response->get_error_message();
            return new WP_Error($error_message, array('status' => 404));
        } else {
            $bodyResponse = json_decode(wp_remote_retrieve_body( $response ))->status_request;
            if($bodyResponse->status == 'paid' || $bodyResponse->status == 'completed'){
                $order = new WC_Order( $bodyResponse->order_id );
                $order->update_status( 'processing' );
                $order->save();
            }else{
                return new WP_Error($bodyResponse->response_message, array('status' => 404));
            }
        }
    }
}
?>