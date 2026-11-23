<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WP_REST_Response;

class LknPaymentPixForWoocommercePixEndpoint
{
    /**
     * Gateway IDs whose order logs may be cleared.
     *
     * Anything outside this list is rejected: an empty or unknown gateway_id
     * used to be forwarded to wc_get_orders, where the filter is ignored and
     * the meta is wiped for every gateway at once.
     */
    private const ALLOWED_GATEWAYS = array(
        'lkn_pix_for_woocommerce',
        'lkn_pix_for_woocommerce_paghiper',
        'lkn_pix_for_woocommerce_c6',
        'lkn_pix_for_woocommerce_sicoob',
        'lkn_cielo_pix_for_woocommerce',
        'lkn_rede_pix_for_woocommerce',
        'lkn_pix_bradesco',
        'lkn_pix_bb',
        'lkn_asaas_pix_for_woocommerce',
        'lkn_getnet_pix_for_woocommerce',
    );

    /**
     * Orders handled per query batch while clearing logs.
     */
    private const BATCH_SIZE = 200;

    public function registerRoutes(): void
    {
        register_rest_route('paymentPix', '/clearOrderLogs', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'clearOrderLogs'),
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
        ));
    }

    public function clearOrderLogs($request)
    {
        $body = $request->get_json_params();
        $gateway_id = isset($body['gateway_id']) ? sanitize_text_field($body['gateway_id']) : '';

        if (!in_array($gateway_id, self::ALLOWED_GATEWAYS, true)) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => __('Invalid or missing gateway_id.', 'payment-gateway-pix-for-woocommerce'),
            ), 400);
        }

        $cleared = 0;
        $batches = 0;

        // The matched set shrinks as the meta is deleted, so always read the
        // first batch instead of paginating: paging would skip orders.
        do {
            $order_ids = wc_get_orders(array(
                'limit' => self::BATCH_SIZE,
                'meta_key' => 'lknPaymentPixGatewayOrderLogs',
                'meta_compare' => 'EXISTS',
                'payment_method' => $gateway_id,
                'return' => 'ids',
            ));

            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) {
                    continue;
                }

                $order->delete_meta_data('lknPaymentPixGatewayOrderLogs');
                $order->save();
                $cleared++;
            }

            $batches++;
            $remaining = count($order_ids);
        } while ($remaining > 0 && $batches < 500);

        return new WP_REST_Response(array(
            'status' => 'success',
            'gateway_id' => $gateway_id,
            'cleared' => $cleared,
        ), 200);
    }
}
