<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WP_REST_Response;

class LknPaymentPixForWoocommercePixCieloEndpoint 
{
    public function register_verify_pix_endpoint()
    {
        register_rest_route(
            'pixforwoo',
            '/verify_cielo_pix_status',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'verify_cielo_pix_status'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Verifica o status do pagamento PIX Cielo
     */
    public function verify_cielo_pix_status($request) 
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('cielo_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 60, 60, 600)) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Too many requests'), 429);
        }

        $order_id = sanitize_text_field($request->get_param('orderId'));
        
        if (empty($order_id)) {
            return new WP_REST_Response([
                'status' => 'error', 
                'message' => 'Order ID is required'
            ], 400);
        }

        $order = wc_get_order($order_id);
        
        if (!$order) {
            return new WP_REST_Response([
                'status' => 'error', 
                'message' => 'Order not found'
            ], 404);
        }

        // Verifica se é realmente um pedido PIX Cielo
        if ($order->get_payment_method() !== 'lkn_cielo_pix_for_woocommerce') {
            return new WP_REST_Response([
                'status' => 'error',
                'message' => 'Invalid payment method'
            ], 400);
        }
        // Obtém o payment ID da Cielo
        $payment_id = $order->get_meta('_pix_wc_cielo_qrcode_payment_id');
        
        if (empty($payment_id)) {
            return new WP_REST_Response([
                'status' => 'error',
                'message' => 'Payment ID not found'
            ], 400);
        }

        try {
            // Usa a classe de request da Cielo para verificar o status
            $cielo_request = new LknPaymentPixForWoocommercePixCieloRequest();
            $response = $cielo_request->payment_request($payment_id);

            if (is_wp_error($response)) {
                return new WP_REST_Response([
                    'status' => 'error',
                    'message' => 'Failed to check payment status'
                ], 500);
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if (!is_array($data) || !isset($data['Payment'])) {
                return new WP_REST_Response([
                    'status' => 'pendente',
                    'message' => 'Payment pending'
                ]);
            }

            $payment_status = (int) $data['Payment']['Status'];
            
            // Status da Cielo: 0=NotFinished, 1=Authorized, 2=PaymentConfirmed, 3=Denied, 10=Voided, 11=Refunded, 12=Pending, 13=Aborted, 20=Scheduled
            switch ($payment_status) {
                case 1: // Authorized
                case 2: // PaymentConfirmed
                    // Atualiza o pedido se ainda estiver pendente
                    if ($order->get_status() === 'pending') {
                        $new_status = $cielo_request->pixCompleteStatus();
                        $order->update_status($new_status);
                        $order->add_order_note('[lkn_cielo_pix_for_woocommerce] ' . __('PIX payment confirmed via API verification.', 'payment-gateway-pix-for-woocommerce'));
                    }
                    
                    return new WP_REST_Response([
                        'status' => 'concluida',
                        'message' => 'Payment confirmed'
                    ]);
                    
                case 3:  // Denied
                case 10: // Voided
                case 11: // Refunded
                case 13: // Aborted
                    return new WP_REST_Response([
                        'status' => 'error',
                        'message' => 'Payment failed or cancelled'
                    ]);
                    
                case 0:  // NotFinished
                case 12: // Pending
                case 20: // Scheduled
                default:
                    return new WP_REST_Response([
                        'status' => 'pendente',
                        'message' => 'Payment still pending'
                    ]);
            }

        } catch (Exception $e) {
            return new WP_REST_Response([
                'status' => 'error',
                'message' => 'Error checking payment status: ' . $e->getMessage()
            ], 500);
        }
    }
}