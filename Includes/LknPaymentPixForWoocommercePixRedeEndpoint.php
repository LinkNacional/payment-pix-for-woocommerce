<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WP_REST_Response;

class LknPaymentPixForWoocommercePixRedeEndpoint 
{
    public function register_verify_pix_endpoint()
    {
        register_rest_route(
            'pixforwoo',
            '/verify_rede_pix_status',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'verify_rede_pix_status'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Verifica o status do pagamento PIX Rede
     */
    public function verify_rede_pix_status($request) 
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('rede_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 60, 60, 600)) {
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

        // Verifica se é realmente um pedido PIX Rede
        if ($order->get_payment_method() !== 'lkn_rede_pix_for_woocommerce') {
            return new WP_REST_Response([
                'status' => 'error',
                'message' => 'Invalid payment method'
            ], 400);
        }

        // Consulta o status na Rede
        $payment_id = $order->get_meta('_lkn_rede_pix_integration_transaction_tid');
        
        if (empty($payment_id)) {
            return new WP_REST_Response([
                'status' => 'pending',
                'message' => 'Payment ID not found'
            ]);
        }

        try {
            // Usa a classe de request existente para verificar o status
            $request_class = new LknPaymentPixForWoocommercePixRedeRequest();
            $response = $request_class->payment_request($payment_id);
            
            if (!$response || !isset($response['authorization'])) {
                return new WP_REST_Response([
                    'status' => 'pending',
                    'message' => 'Unable to verify payment status'
                ]);
            }

            $payment_status = $response['authorization']['status'] ?? '';
            
            switch ($payment_status) {
                case 'Approved':
                    // Atualiza o status do pedido se ainda estiver pendente
                    if ($order->get_status() === 'pending') {
                        $order->update_status('processing');
                        $order->add_order_note('[lkn_rede_pix_for_woocommerce] ' . __('PIX payment confirmed via API verification.', 'payment-gateway-pix-for-woocommerce'));
                    }
                    
                    return new WP_REST_Response([
                        'status' => 'concluida',
                        'message' => 'Payment approved'
                    ]);

                case 'Denied':
                case 'Cancelled':
                    return new WP_REST_Response([
                        'status' => 'denied',
                        'message' => 'Payment denied or cancelled'
                    ]);

                default:
                    return new WP_REST_Response([
                        'status' => 'pending',
                        'message' => 'Payment still pending'
                    ]);
            }

        } catch (\Exception $e) {
            return new WP_REST_Response([
                'status' => 'error',
                'message' => 'Error checking payment status: ' . $e->getMessage()
            ], 500);
        }
    }
}