<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WP_REST_Response;

class LknPaymentPixForWoocommercePixCieloEndpoint
{
    public function registerRoutes(): void
    {
        register_rest_route('paymentPixCielo', '/clearOrderLogs', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'clearOrderLogs'),
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
        ));
    }

    public function clearOrderLogs($request)
    {
        $args = array(
            'limit' => -1, // Sem limite, pega todas as ordens
            'meta_key' => 'lknPaymentPixCieloOrderLogs', // Meta key específica
            'meta_compare' => 'EXISTS', // Verifica se a meta key existe
        );

        $orders = wc_get_orders($args);

        foreach ($orders as $order) {
            $order->delete_meta_data('lknPaymentPixCieloOrderLogs');
            $order->save();
        }

        return new WP_REST_Response($orders, 200);
    }
}
