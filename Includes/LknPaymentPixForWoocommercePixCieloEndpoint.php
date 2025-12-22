<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WP_REST_Response;

class LknPaymentPixForWoocommercePixCieloEndpoint
{
    public function registerRoutes() : void
    {
        register_rest_route('paymentPixCielo', '/clearOrderLogs', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'clearOrderLogs'),
            'permission_callback' => '__return_true',
        ));
    }

    public function clearOrderLogs($request)
    {
        error_log('Iniciando a limpeza dos logs de pedidos Cielo Pix');
        $args = array(
            'limit' => -1, // Sem limite, pega todas as ordens
            'meta_key' => 'lknPaymentPixCieloOrderLogs', // Meta key específica
            'meta_compare' => 'EXISTS', // Verifica se a meta key existe
        );

        $orders = wc_get_orders($args);

        foreach ($orders as $order) {
            error_log('Limpando logs do pedido ID: ' . $order->get_id());
            $order->delete_meta_data('lknPaymentPixCieloOrderLogs');
            $order->save();
        }

        return new WP_REST_Response($orders, 200);
    }
}