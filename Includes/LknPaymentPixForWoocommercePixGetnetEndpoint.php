<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use WC_Logger;
use WC_Order;
use WP_Error;
use WP_REST_Response;

/**
 * Getnet (Getnet/Santander) Pix endpoint layer.
 *
 * Responsibility: talk to the Getnet API, expose the REST routes used by the
 * front-end status poller and by the Getnet payment notification callback, and
 * keep the WooCommerce order in sync (status, transaction id, notes).
 *
 * Differences from the C6 gateway (kept as close to that flow as possible):
 * - Getnet uses OAuth2 client_credentials over plain HTTPS (Basic auth), no
 *   mTLS client certificates.
 * - Getnet has no documented "query Pix status" endpoint, so the front-end
 *   poller reflects the WooCommerce order status (which the notification
 *   callback updates). The Getnet notification URL is configured manually in
 *   the Getnet seller dashboard - there is no webhook registration API.
 */
class LknPaymentPixForWoocommercePixGetnetEndpoint
{
    /** Getnet gateway id. */
    public const GATEWAY_ID = 'lkn_getnet_pix_for_woocommerce';

    /** Option that stores the gateway settings array. */
    public const SETTINGS_OPTION = 'woocommerce_lkn_getnet_pix_for_woocommerce_settings';

    /** WC logger source. */
    public const LOG_SOURCE = 'lkn_getnet_pix_for_woocommerce';

    /** Legacy Getnet Brasil API ("Plataforma Digital"). */
    public const FLAVOR_LEGACY = 'legacy';

    /** New Getnet Global API (credentials prefixed with "sbx_"). */
    public const FLAVOR_GLOBAL = 'global';

    /**
     * Register the REST routes used by this gateway.
     */
    public function registerVerifyPixEndPoint()
    {
        register_rest_route(
            'pixforwoo',
            '/verify_getnet_pix_status',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'verify_getnet_pix_status'),
                'permission_callback' => '__return_true',
            )
        );

        // Getnet sends the payment notification as a GET request with query
        // params (order_id, status, payment_type, payment_id...).
        register_rest_route(
            'pixforwoo',
            '/getnet_pix_webhook',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'handle_getnet_pix_webhook'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Read the gateway settings array.
     *
     * @return array
     */
    public static function get_settings(): array
    {
        $settings = get_option(self::SETTINGS_OPTION, array());

        return is_array($settings) ? $settings : array();
    }

    /**
     * Read the API flavor selected by the merchant.
     *
     * - "legacy": classic Getnet Brasil API (api-homologacao/api.getnet.com.br).
     * - "global": new Getnet Global API (api-sbx/api.globalgetnet.com), whose
     *   sandbox credentials are prefixed with "sbx_".
     *
     * @param array|null $settings
     * @return string
     */
    public static function get_api_flavor($settings = null): string
    {
        if ($settings === null) {
            $settings = self::get_settings();
        }

        $flavor = isset($settings['api_flavor']) ? $settings['api_flavor'] : self::FLAVOR_LEGACY;

        return ($flavor === self::FLAVOR_GLOBAL) ? self::FLAVOR_GLOBAL : self::FLAVOR_LEGACY;
    }

    /**
     * Whether the Global API flavor is active.
     *
     * @param array|null $settings
     * @return bool
     */
    public static function is_global_flavor($settings = null): bool
    {
        return self::get_api_flavor($settings) === self::FLAVOR_GLOBAL;
    }

    /**
     * Getnet base URL for the given environment + API flavor.
     *
     * @param string $environment
     * @param string $flavor
     * @return string
     */
    public static function get_base_url($environment = 'production', $flavor = self::FLAVOR_LEGACY): string
    {
        if ($flavor === self::FLAVOR_GLOBAL) {
            return ($environment === 'sandbox')
                ? 'https://api-sbx.globalgetnet.com'
                : 'https://api.globalgetnet.com';
        }

        return ($environment === 'sandbox')
            ? 'https://api-homologacao.getnet.com.br'
            : 'https://api.getnet.com.br';
    }

    /**
     * Generate an OAuth2 access token via client_credentials.
     *
     * Getnet uses HTTP Basic auth (client_id:client_secret) and no mTLS, so this
     * is a plain wp_remote_post - unlike C6 there are no certificates involved.
     *
     * @param string $client_id
     * @param string $client_secret
     * @param string $base_url
     * @return array{authorization?: string, expires_in?: int, error?: string}
     */
    public static function get_getnet_auth_token($client_id, $client_secret, $base_url, $flavor = self::FLAVOR_LEGACY)
    {
        if (empty($client_id) || empty($client_secret)) {
            return array('error' => __('Client ID or Client Secret not configured.', 'payment-gateway-pix-for-woocommerce'));
        }

        $auth_basic = base64_encode($client_id . ':' . $client_secret);

        if ($flavor === self::FLAVOR_GLOBAL) {
            // Global API: POST /authentication/oauth2/access_token with only
            // grant_type=client_credentials (no scope).
            $auth_url = rtrim($base_url, '/') . '/authentication/oauth2/access_token';
            $body = 'grant_type=client_credentials';
        } else {
            // Legacy API: POST /auth/oauth/v2/token with scope=oob.
            $auth_url = rtrim($base_url, '/') . '/auth/oauth/v2/token';
            $body = 'scope=oob&grant_type=client_credentials';
        }

        $response = wp_remote_post($auth_url, array(
            'headers' => array(
                'Authorization' => 'Basic ' . $auth_basic,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ),
            'body'    => $body,
            'timeout' => 20,
        ));

        if (is_wp_error($response)) {
            return array(
                // translators: followed by the specific API authentication error message
                'error' => __('Authentication error: ', 'payment-gateway-pix-for-woocommerce') . $response->get_error_message()
            );
        }

        $auth_data = json_decode(wp_remote_retrieve_body($response), true);

        if (empty($auth_data['access_token'])) {
            $detail = '';
            if (isset($auth_data['error_description'])) {
                $detail = ' (' . sanitize_text_field($auth_data['error_description']) . ')';
            } elseif (isset($auth_data['details'][0]['description_detail'])) {
                $detail = ' (' . sanitize_text_field($auth_data['details'][0]['description_detail']) . ')';
            }

            return array('error' => __('No token received from Getnet API.', 'payment-gateway-pix-for-woocommerce') . $detail);
        }

        $token_type = !empty($auth_data['token_type']) ? $auth_data['token_type'] : 'Bearer';

        return array(
            'authorization' => $token_type . ' ' . $auth_data['access_token'],
            'expires_in'    => !empty($auth_data['expires_in']) ? intval($auth_data['expires_in']) : 3600,
        );
    }

    /**
     * Create a Pix "cobrança" (QR code) on Getnet and persist it on the order.
     *
     * Supports both API flavors:
     * - legacy: POST {base}/v1/payments/qrcode/pix  (header x-qrcode-expiration-time)
     * - global: POST {base}/dpm/payments-gwproxy/v2/payments/qrcode/pix
     *           (header x-seller-id; body needs customer_id + idempotency_key)
     * Both return the "copia e cola" string in additional_data.qr_code.
     *
     * @param string   $authorization  Full authorization header value ("Bearer xxx").
     * @param string   $base_url       Getnet base URL.
     * @param WC_Order $order          WooCommerce order.
     * @param array    $extra_data     ['expiration' => int seconds, 'flavor' => string, 'seller_id' => string].
     * @return array
     */
    public static function create_pix_charge($authorization, $base_url, $order, $extra_data = array())
    {
        $expiration = isset($extra_data['expiration']) ? intval($extra_data['expiration']) : 1440 * 60;
        $flavor = isset($extra_data['flavor']) ? $extra_data['flavor'] : self::FLAVOR_LEGACY;
        $seller_id = isset($extra_data['seller_id']) ? $extra_data['seller_id'] : '';

        // Getnet expects the amount in cents (integer).
        $amount_cents = (int) number_format((float) $order->get_total(), 2, '', '');

        // Keep the WC order id as a prefix so the notification callback can map
        // the Getnet `order_id` back to a WooCommerce order.
        $getnet_order_id = $order->get_id() . '_' . uniqid();

        if ($flavor === self::FLAVOR_GLOBAL) {
            $pix_url = rtrim($base_url, '/') . '/dpm/payments-gwproxy/v2/payments/qrcode/pix';

            // Reuse a previously stored idempotency key when available so a
            // retried checkout returns the same charge instead of creating a
            // duplicate one.
            $idempotency_key = !empty($extra_data['idempotency_key'])
                ? $extra_data['idempotency_key']
                : wp_generate_uuid4();

            $pix_body = array(
                'amount'          => $amount_cents,
                'currency'        => 'BRL',
                // customer_id is a required buyer identifier (max 36 chars).
                'customer_id'     => self::get_customer_id($order),
                'order_id'        => $getnet_order_id,
                'idempotency_key' => $idempotency_key,
            );

            $headers = array(
                'Content-Type'  => 'application/json; charset=utf-8',
                'Authorization' => $authorization,
                'x-seller-id'   => $seller_id,
            );
        } else {
            $pix_url = rtrim($base_url, '/') . '/v1/payments/qrcode/pix';

            $pix_body = array(
                'amount'   => $amount_cents,
                'currency' => 'BRL',
                'order_id' => $getnet_order_id,
            );

            $headers = array(
                'Content-Type'             => 'application/json; charset=utf-8',
                'Authorization'            => $authorization,
                'x-qrcode-expiration-time' => $expiration,
            );
        }

        $response = wp_remote_post($pix_url, array(
            'headers' => $headers,
            'body'    => wp_json_encode($pix_body),
            'timeout' => 30,
        ));

        if (is_wp_error($response)) {
            return array('error' => __('Error creating Pix: ', 'payment-gateway-pix-for-woocommerce') . $response->get_error_message());
        }

        $pix_data = json_decode(wp_remote_retrieve_body($response), true);

        if (empty($pix_data['additional_data']['qr_code'])) {
            $detail = '';
            if (isset($pix_data['details'][0]['description_detail'])) {
                $detail = ' (' . sanitize_text_field($pix_data['details'][0]['description_detail']) . ')';
            } elseif (isset($pix_data['message'])) {
                $detail = ' (' . sanitize_text_field($pix_data['message']) . ')';
            }

            return array('error' => __('Pix not generated correctly. Try again.', 'payment-gateway-pix-for-woocommerce') . $detail);
        }

        $pix_copia_e_cola = $pix_data['additional_data']['qr_code'];
        $payment_id = !empty($pix_data['payment_id']) ? sanitize_text_field($pix_data['payment_id']) : '';

        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $local_time = time() + $offset;

        // Persist Pix data on the order (same meta keys used by the C6 gateway
        // so the shared QR template and JS keep working, plus Getnet-specific
        // keys prefixed with _getnet_).
        $order->update_meta_data('_pix_qrcode_emv', $pix_copia_e_cola);
        $order->update_meta_data('_pix_qrcode_image_url', 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pix_copia_e_cola));
        $order->update_meta_data('_pix_txid', $payment_id);
        $order->update_meta_data('_getnet_order_id', $getnet_order_id);
        if ($flavor === self::FLAVOR_GLOBAL && !empty($idempotency_key)) {
            $order->update_meta_data('_getnet_idempotency_key', $idempotency_key);
        }
        $order->update_meta_data('_getnet_pix_created', $local_time);
        $order->update_meta_data('_getnet_pix_expiration', $local_time + $expiration);
        $order->save();

        return array(
            'pixCopiaECola' => $pix_copia_e_cola,
            'payment_id'    => $payment_id,
            'status'        => isset($pix_data['status']) ? sanitize_text_field($pix_data['status']) : '',
        );
    }

    /**
     * Build a buyer identifier (customer_id) for the Global API Pix request.
     *
     * @param WC_Order $order
     * @return string max 36 chars
     */
    private static function get_customer_id($order): string
    {
        $customer_id = (string) $order->get_customer_id();

        if ($customer_id === '' || $customer_id === '0') {
            $customer_id = 'order_' . $order->get_id();
        }

        return substr(preg_replace('/[^A-Za-z0-9_.-]/', '', $customer_id), 0, 36);
    }

    /**
     * Schedule the recurring status check for an order.
     *
     * @param int $order_id
     * @return bool
     */
    public static function schedule_getnet_pix_check($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }

        $order->update_meta_data('_getnet_pix_cron_started', time());
        $order->save();

        if (!wp_next_scheduled('lkn_check_getnet_pix_payment_hook', array($order_id))) {
            wp_schedule_event(time() + 60, 'lkn_one_minute', 'lkn_check_getnet_pix_payment_hook', array($order_id));
        }

        return true;
    }

    /**
     * Stop the recurring status check for an order.
     *
     * @param int $order_id
     */
    public static function unschedule_getnet_pix_check($order_id)
    {
        $next = wp_next_scheduled('lkn_check_getnet_pix_payment_hook', array($order_id));
        if ($next) {
            wp_unschedule_event($next, 'lkn_check_getnet_pix_payment_hook', array($order_id));
        }

        $order = wc_get_order($order_id);
        if ($order) {
            $order->delete_meta_data('_getnet_pix_cron_started');
            $order->save();
        }
    }

    /**
     * Cron callback.
     *
     * Getnet has no documented Pix status-query endpoint, so payment
     * confirmation is driven by the notification callback. The cron only keeps
     * pending orders tidy by cancelling them once the Pix expires.
     *
     * @param int $order_id
     */
    public static function check_getnet_pix_payment_status($order_id)
    {
        $order = wc_get_order($order_id);

        if (!$order) {
            self::unschedule_getnet_pix_check($order_id);
            return;
        }

        if ($order->get_status() !== 'pending') {
            self::unschedule_getnet_pix_check($order_id);
            return;
        }

        // Global API exposes a Pix status-query endpoint, so the cron can
        // confirm the payment directly instead of relying only on the callback.
        if (self::is_global_flavor()) {
            if (self::query_global_pix_status($order) === 'completed') {
                self::unschedule_getnet_pix_check($order_id);
                return;
            }
        }

        if (self::is_pix_expired($order)) {
            self::expire_order($order, __('Getnet PIX expiration time reached', 'payment-gateway-pix-for-woocommerce'));
            self::unschedule_getnet_pix_check($order_id);
        }
    }

    /**
     * Query the Global API Pix status endpoint and complete the order when paid.
     *
     * @param WC_Order $order
     * @return string|null Lowercased API status, 'completed' when paid, or null on failure.
     */
    private static function query_global_pix_status($order): ?string
    {
        $payment_id = $order->get_meta('_pix_txid');
        if (empty($payment_id)) {
            return null;
        }

        $settings = self::get_settings();
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url = self::get_base_url($environment, self::FLAVOR_GLOBAL);

        $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
        $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';
        $seller_id = isset($settings['seller_id']) ? $settings['seller_id'] : '';

        $auth_result = self::get_getnet_auth_token($client_id, $client_secret, $base_url, self::FLAVOR_GLOBAL);
        if (!empty($auth_result['error'])) {
            return null;
        }

        $url = rtrim($base_url, '/') . '/dpm/hub-payment-info/v1/payments/info/' . rawurlencode($payment_id);

        $response = wp_remote_get($url, array(
            'headers' => array(
                'Authorization' => $auth_result['authorization'],
                'x-seller-id'   => $seller_id,
            ),
            'timeout' => 20,
        ));

        if (is_wp_error($response)) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        $status = !empty($data['status']) ? strtoupper(sanitize_text_field($data['status'])) : '';

        if (in_array($status, array('APPROVED', 'PAID', 'CONFIRMED', 'CAPTURED'), true)) {
            self::complete_payment($order, $payment_id, '', 'api');
            return 'completed';
        }

        return strtolower($status);
    }

    /**
     * Whether the Pix charge for the order has expired.
     *
     * @param WC_Order $order
     * @return bool
     */
    private static function is_pix_expired($order): bool
    {
        $expiration_timestamp = $order->get_meta('_getnet_pix_expiration');

        if (empty($expiration_timestamp)) {
            $settings = self::get_settings();
            $expiration_minutes = isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) : 1440;
            $expiration_seconds = $expiration_minutes * 60;

            $cron_started = $order->get_meta('_getnet_pix_cron_started');
            if ($cron_started && (time() - intval($cron_started)) > $expiration_seconds) {
                return true;
            }
            return false;
        }

        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;

        return $now > intval($expiration_timestamp);
    }

    /**
     * Cancel a pending order whose Pix expired.
     *
     * @param WC_Order $order
     * @param string   $reason
     */
    private static function expire_order($order, $reason = 'PIX expired')
    {
        if ($order->get_status() !== 'pending') {
            return;
        }

        $order->update_status('cancelled');
        $order->add_order_note(
            '[' . self::GATEWAY_ID . '] ' . sprintf(
                // translators: %s is the reason for order cancellation
                __('Order automatically cancelled: %s', 'payment-gateway-pix-for-woocommerce'),
                $reason
            )
        );
        $order->save();
    }

    /**
     * REST callback: front-end status poller.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function verify_getnet_pix_status($request)
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('getnet_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 60, 60, 600)) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Too many requests'), 429);
        }

        $order_id = $request->get_param('orderId');

        if (!$order_id) {
            return new WP_REST_Response(array('error' => 'Missing orderId'), 400);
        }

        $order = wc_get_order($order_id);
        if (!$order || $order->get_payment_method() !== self::GATEWAY_ID) {
            return new WP_REST_Response(array('error' => 'Order not found'), 404);
        }

        // Global API: refresh the status from Getnet (may complete the order).
        if (self::is_global_flavor() && $order->get_status() === 'pending') {
            self::query_global_pix_status($order);
        }

        if (self::is_pix_expired($order) && $order->get_status() === 'pending') {
            self::expire_order($order, __('Getnet PIX expiration detected on status check', 'payment-gateway-pix-for-woocommerce'));
            return new WP_REST_Response(array('status' => 'expired'), 200);
        }

        return new WP_REST_Response(array('status' => self::get_order_payment_status($order)), 200);
    }

    /**
     * Map the WooCommerce order status to the poller vocabulary.
     *
     * @param WC_Order $order
     * @return string 'concluida' | 'expired' | 'pending'
     */
    private static function get_order_payment_status($order): string
    {
        $status = $order->get_status();

        if (in_array($status, array('processing', 'completed'), true)) {
            return 'concluida';
        }

        if ($status === 'cancelled') {
            return 'expired';
        }

        return 'pending';
    }

    /**
     * REST callback: Getnet payment notification.
     *
     * Getnet calls the notification URL with a GET request carrying query
     * params: order_id, status, payment_type, payment_id, amount...
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function handle_getnet_pix_webhook($request)
    {
        // SECURITY: public route that triggers an outbound bank API call.
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('getnet_webhook_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 40, 60, 600)) {
            return new WP_REST_Response(array(
                'status' => 'error',
                'message' => 'Too many requests'
            ), 429);
        }

        $params = $request->get_params();

        $this->log_webhook_received($params);

        $order_id_param = isset($params['order_id']) ? sanitize_text_field(wp_unslash($params['order_id'])) : '';
        $status = isset($params['status']) ? strtoupper(sanitize_text_field(wp_unslash($params['status']))) : '';
        $payment_type = isset($params['payment_type']) ? strtolower(sanitize_text_field(wp_unslash($params['payment_type']))) : '';

        $payment_id = '';
        if (!empty($params['payment_id'])) {
            $payment_id = sanitize_text_field(wp_unslash($params['payment_id']));
        } elseif (!empty($params['id'])) {
            $payment_id = sanitize_text_field(wp_unslash($params['id']));
        }

        $amount = isset($params['amount']) ? sanitize_text_field(wp_unslash($params['amount'])) : '';

        // Only act on Pix notifications.
        if ($payment_type !== '' && $payment_type !== 'pix') {
            return new WP_REST_Response(array('status' => 'ignored', 'message' => 'Not a Pix notification'), 200);
        }

        if (empty($order_id_param) && empty($payment_id)) {
            $this->log_debug_error('Invalid Getnet webhook payload - missing order_id and payment_id', $params);
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Missing order_id or payment_id'), 400);
        }

        $order = self::find_order_from_webhook($order_id_param, $payment_id);
        if (!$order) {
            $this->log_debug_error('Order not found for Getnet webhook', array(
                'order_id'   => $order_id_param,
                'payment_id' => $payment_id,
            ));
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Order not found'), 404);
        }

        // SECURITY: this REST route is public, so never trust the notification's
        // claimed status on its own. Authenticate it before touching the order.
        if (self::is_global_flavor()) {
            // The Global API exposes a Pix status-query endpoint: re-verify with
            // Getnet and only complete the order when the API confirms payment.
            $verified = self::query_global_pix_status($order);

            $order->update_meta_data('_getnet_webhook_received', time());
            $order->update_meta_data('_getnet_webhook_status', $status);
            $order->save();

            if ($verified === 'completed') {
                return new WP_REST_Response(array('status' => 'success', 'message' => 'Payment verified and completed'), 200);
            }

            return new WP_REST_Response(array('status' => 'accepted', 'message' => 'Notification received; payment not confirmed by API'), 200);
        }

        // Legacy API has no Pix status-query endpoint, so require the payment id
        // to match the one stored when the charge was created. Without it anyone
        // could confirm arbitrary orders by guessing the (sequential) order id.
        $stored_txid = (string) $order->get_meta('_pix_txid');
        if ($stored_txid === '' || $payment_id === '' || !hash_equals($stored_txid, $payment_id)) {
            $this->log_debug_error('Rejected Getnet webhook: payment id does not match order', array(
                'order_id'            => $order_id_param,
                'provided_payment_id' => $payment_id,
            ));
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Payment id mismatch'), 403);
        }

        $order->update_meta_data('_getnet_webhook_received', time());
        $order->update_meta_data('_getnet_webhook_status', $status);
        $order->save();

        $paid_statuses = array('APPROVED', 'PAID', 'CONFIRMED', 'CAPTURED');
        $failed_statuses = array('DENIED', 'ERROR');
        $cancelled_statuses = array('CANCELED', 'CANCELLED');

        if (in_array($status, $paid_statuses, true)) {
            self::complete_payment($order, $payment_id, $amount, 'webhook');
        } elseif (in_array($status, $failed_statuses, true)) {
            if ($order->get_status() === 'pending') {
                $order->update_status('failed', '[' . self::GATEWAY_ID . '] ' . __('Getnet payment was denied or returned an error.', 'payment-gateway-pix-for-woocommerce'));
                $order->save();
            }
        } elseif (in_array($status, $cancelled_statuses, true)) {
            if ($order->get_status() === 'pending') {
                $order->update_status('cancelled', '[' . self::GATEWAY_ID . '] ' . __('Getnet payment was cancelled.', 'payment-gateway-pix-for-woocommerce'));
                $order->save();
            }
        }

        return new WP_REST_Response(array(
            'status'  => 'success',
            'message' => 'Notification processed',
        ), 200);
    }

    /**
     * Locate the WooCommerce order referred by a Getnet notification.
     *
     * @param string $order_id_param Raw Getnet order_id (usually "<wc_id>_<suffix>").
     * @param string $payment_id
     * @return WC_Order|false
     */
    private static function find_order_from_webhook($order_id_param, $payment_id)
    {
        if (!empty($order_id_param)) {
            $wc_order_id = explode('_', $order_id_param)[0];
            if (ctype_digit($wc_order_id)) {
                $order = wc_get_order((int) $wc_order_id);
                if ($order && $order->get_payment_method() === self::GATEWAY_ID) {
                    return $order;
                }
            }
        }

        if (!empty($payment_id)) {
            return self::find_order_by_payment_id($payment_id);
        }

        return false;
    }

    /**
     * Find a pending order by the stored Getnet payment id.
     *
     * @param string $payment_id
     * @return WC_Order|false
     */
    private static function find_order_by_payment_id($payment_id)
    {
        $orders = wc_get_orders(array(
            'meta_key'   => '_pix_txid',
            'meta_value' => $payment_id,
            'meta_compare' => '=',
            'limit'      => 1,
            'status'     => array('pending'),
        ));

        foreach ($orders as $order) {
            if ($order->get_payment_method() === self::GATEWAY_ID) {
                return $order;
            }
        }

        return false;
    }

    /**
     * Mark the order as paid.
     *
     * @param WC_Order $order
     * @param string   $payment_id
     * @param string   $amount
     * @param string   $source
     */
    private static function complete_payment($order, $payment_id, $amount = '', $source = 'webhook')
    {
        if ($order->get_status() !== 'pending') {
            return;
        }

        // Getnet notifications may report the amount in cents. We never trust it
        // for the paid value, so we keep it only for debugging and always use
        // the order total for the confirmation note.
        if (!empty($amount)) {
            $order->update_meta_data('_getnet_webhook_amount_api', $amount);
        }

        $received_amount = (float) $order->get_total();

        $order->update_meta_data('_getnet_pix_valor_api', $received_amount);

        if (!empty($payment_id)) {
            $order->set_transaction_id($payment_id);
        }

        $order->update_status('processing');
        $order->add_order_note(
            '[' . self::GATEWAY_ID . '] ' . sprintf(
                // translators: %1$s is the received value, %2$s is the Getnet payment id
                __('Payment completed via Pix Getnet. Payment ID: %2$s. Received Value: %1$s', 'payment-gateway-pix-for-woocommerce'),
                wc_price($received_amount) . ' (Check Bank)',
                $payment_id
            )
        );
        $order->save();

        self::unschedule_getnet_pix_check($order->get_id());
    }

    /**
     * Test integration helper: create a R$ 10,00 Pix QR code on Getnet.
     *
     * @param string $client_id
     * @param string $client_secret
     * @param string $environment
     * @return array
     */
    public static function generate_getnet_pix_qrcode_stub($client_id, $client_secret, $environment = 'sandbox', $flavor = self::FLAVOR_LEGACY, $seller_id = '')
    {
        $base_url = self::get_base_url($environment, $flavor);

        $auth_result = self::get_getnet_auth_token($client_id, $client_secret, $base_url, $flavor);
        if (!empty($auth_result['error'])) {
            return array(
                'status'  => 'error',
                'message' => __('Invalid credentials, please check the filled data or save the settings and try again.', 'payment-gateway-pix-for-woocommerce') . ' ' . $auth_result['error'],
            );
        }

        if ($flavor === self::FLAVOR_GLOBAL) {
            $pix_url = rtrim($base_url, '/') . '/dpm/payments-gwproxy/v2/payments/qrcode/pix';
            $pix_body = array(
                'amount'          => 1000, // R$ 10,00 in cents
                'currency'        => 'BRL',
                'customer_id'     => 'test_customer',
                'order_id'        => 'test_' . uniqid(),
                'idempotency_key' => wp_generate_uuid4(),
            );
            $headers = array(
                'Content-Type'  => 'application/json; charset=utf-8',
                'Authorization' => $auth_result['authorization'],
                'x-seller-id'   => $seller_id,
            );
        } else {
            $pix_url = rtrim($base_url, '/') . '/v1/payments/qrcode/pix';
            $pix_body = array(
                'amount'   => 1000, // R$ 10,00 in cents
                'currency' => 'BRL',
                'order_id' => 'test_' . uniqid(),
            );
            $headers = array(
                'Content-Type'             => 'application/json; charset=utf-8',
                'Authorization'            => $auth_result['authorization'],
                'x-qrcode-expiration-time' => 1800,
            );
        }

        $response = wp_remote_post($pix_url, array(
            'headers' => $headers,
            'body'    => wp_json_encode($pix_body),
            'timeout' => 30,
        ));

        if (is_wp_error($response)) {
            return array(
                'status'  => 'error',
                'message' => __('Invalid credentials, please check the filled data or save the settings and try again.', 'payment-gateway-pix-for-woocommerce'),
            );
        }

        $pix_data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($pix_data['additional_data']['qr_code'])) {
            $detail = '';
            if (isset($pix_data['details'][0]['description_detail'])) {
                $detail = ' (' . sanitize_text_field($pix_data['details'][0]['description_detail']) . ')';
            } elseif (isset($pix_data['message'])) {
                $detail = ' (' . sanitize_text_field($pix_data['message']) . ')';
            }

            return array(
                'status'  => 'error',
                'message' => __('Invalid credentials, please check the filled data or save the settings and try again.', 'payment-gateway-pix-for-woocommerce') . $detail,
            );
        }

        $qr_code_url = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pix_data['additional_data']['qr_code']);

        return array(
            'status'     => 'success',
            'message'    => __('PIX successfully created.', 'payment-gateway-pix-for-woocommerce'),
            'qrcode_url' => $qr_code_url,
        );
    }

    /**
     * Notification URL that must be configured in the Getnet dashboard.
     *
     * @return string
     */
    public static function get_webhook_url()
    {
        return get_rest_url(null, 'pixforwoo/getnet_pix_webhook');
    }

    /**
     * Log the raw notification when debug is enabled.
     *
     * @param array $params
     */
    private function log_webhook_received($params)
    {
        $settings = self::get_settings();
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';

        if (!$is_debug_enabled || !class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        $logger->log('info', self::LOG_SOURCE, array(
            'Getnet notification received' => $params,
        ));
    }

    /**
     * Debug error log (only when enabled).
     *
     * @param string $message
     * @param array  $context
     */
    private function log_debug_error($message, $context = array())
    {
        $settings = self::get_settings();
        $is_debug_enabled = isset($settings['debug']) && $settings['debug'] === 'yes';

        if (!$is_debug_enabled || !class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        $logger->log('error', self::LOG_SOURCE, array(
            $message => $context,
        ));
    }
}
