<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if (! defined('ABSPATH')) {
    exit;
}

use WC_Order;
use WC_Logger;
use WP_REST_Response;

/**
 * Asaas Pix REST endpoints, API client and payment confirmation logic.
 *
 * Mirrors the C6 gateway model: a REST status endpoint for the front-end
 * timer, a REST webhook endpoint for Asaas notifications, a WP-Cron poller
 * used as fallback and the API helpers to create Pix charges.
 */
class LknPaymentPixForWoocommercePixAsaasEndpoint
{
    /**
     * Register the REST routes used by the gateway.
     */
    public function registerVerifyPixEndPoint()
    {
        register_rest_route(
            'pixforwoo',
            '/verify_asaas_pix_status',
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'verify_asaas_pix_status'),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            'pixforwoo',
            '/asaas_pix_webhook',
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'handle_asaas_pix_webhook'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Get the Asaas gateway settings.
     *
     * @return array
     */
    public static function get_settings()
    {
        return get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
    }

    /**
     * Resolve the Asaas base URL for the given environment.
     *
     * @param string $environment 'sandbox' or 'production'.
     * @return string
     */
    public static function get_base_url($environment)
    {
        return ('sandbox' === $environment)
            ? 'https://api-sandbox.asaas.com/v3'
            : 'https://api.asaas.com/v3';
    }

    /**
     * Get the configured API key.
     *
     * @param array|null $settings Optional settings array.
     * @return string
     */
    public static function get_api_key($settings = null)
    {
        if (null === $settings) {
            $settings = self::get_settings();
        }

        return isset($settings['api_key']) ? trim((string) $settings['api_key']) : '';
    }

    /**
     * Perform a request against the Asaas API.
     *
     * @param string     $method   HTTP method.
     * @param string     $base_url API base URL.
     * @param string     $api_key  Asaas API key.
     * @param string     $path     Endpoint path starting with a slash.
     * @param array|null $body     Optional JSON body.
     * @return array{success: bool, code: int, data: array, error: string}
     */
    private static function request($method, $base_url, $api_key, $path, $body = null)
    {
        $url = rtrim($base_url, '/') . $path;

        $args = array(
            'method'  => $method,
            'timeout' => 30,
            'headers' => array(
                'access_token' => $api_key,
                'Content-Type' => 'application/json',
                'User-Agent'   => 'PaymentPixForWooCommerce/' . (defined('PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION') ? PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION : '1.0.0'),
            ),
        );

        if (null !== $body) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return array('success' => false, 'code' => 0, 'data' => array(), 'error' => $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = wp_remote_retrieve_body($response);
        $data = json_decode($raw, true);
        $data = is_array($data) ? $data : array();

        if ($code >= 200 && $code < 300) {
            return array('success' => true, 'code' => $code, 'data' => $data, 'error' => '');
        }

        $error = '';
        if (! empty($data['errors'][0]['description'])) {
            $error = (string) $data['errors'][0]['description'];
        } elseif (! empty($data['errors'][0]['code'])) {
            $error = (string) $data['errors'][0]['code'];
        }

        return array('success' => false, 'code' => $code, 'data' => $data, 'error' => $error);
    }

    /**
     * Find an existing Asaas customer by CPF/CNPJ or create a new one.
     *
     * @param string   $base_url API base URL.
     * @param string   $api_key  Asaas API key.
     * @param WC_Order $order    WooCommerce order.
     * @param string   $cpf_cnpj Customer document (digits/letters only).
     * @return array{id?: string, error?: string}
     */
    public static function find_or_create_customer($base_url, $api_key, $order, $cpf_cnpj)
    {
        $query = http_build_query(array('cpfCnpj' => $cpf_cnpj, 'limit' => 1));
        $found = self::request('GET', $base_url, $api_key, '/customers?' . $query);

        if ($found['success'] && ! empty($found['data']['data'][0]['id'])) {
            return array('id' => (string) $found['data']['data'][0]['id']);
        }

        $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        if ('' === $name) {
            $name = 'Cliente #' . $order->get_id();
        }

        $body = array(
            'name'              => $name,
            'cpfCnpj'           => $cpf_cnpj,
            'externalReference' => (string) $order->get_id(),
        );

        $email = $order->get_billing_email();
        if (! empty($email)) {
            $body['email'] = $email;
        }

        $phone = preg_replace('/\D/', '', (string) $order->get_billing_phone());
        if (! empty($phone)) {
            $body['phone']       = $phone;
            $body['mobilePhone'] = $phone;
        }

        $postal_code = preg_replace('/\D/', '', (string) $order->get_billing_postcode());
        if (! empty($postal_code)) {
            $body['postalCode'] = $postal_code;
        }

        $address = $order->get_billing_address_1();
        if (! empty($address)) {
            $body['address'] = $address;
        }

        $number = $order->get_meta('_billing_number');
        if (empty($number)) {
            $number = $order->get_meta('billing_number');
        }
        if (! empty($number)) {
            $body['addressNumber'] = (string) $number;
        }

        $neighborhood = $order->get_meta('_billing_neighborhood');
        if (empty($neighborhood)) {
            $neighborhood = $order->get_meta('billing_neighborhood');
        }
        if (! empty($neighborhood)) {
            $body['province'] = (string) $neighborhood;
        }

        $created = self::request('POST', $base_url, $api_key, '/customers', $body);

        if (! $created['success'] || empty($created['data']['id'])) {
            return array(
                'error' => __('Could not create the customer on Asaas.', 'payment-gateway-pix-for-woocommerce')
                    . ('' !== $created['error'] ? ' ' . $created['error'] : ''),
            );
        }

        return array('id' => (string) $created['data']['id']);
    }

    /**
     * Retrieve the Pix QR code for a payment.
     *
     * @param string $base_url   API base URL.
     * @param string $api_key    Asaas API key.
     * @param string $payment_id Asaas payment id.
     * @return array{success: bool, code: int, data: array, error: string}
     */
    public static function get_pix_qr_code($base_url, $api_key, $payment_id)
    {
        return self::request('GET', $base_url, $api_key, '/payments/' . rawurlencode($payment_id) . '/pixQrCode');
    }

    /**
     * Retrieve a payment object.
     *
     * @param string $base_url   API base URL.
     * @param string $api_key    Asaas API key.
     * @param string $payment_id Asaas payment id.
     * @return array{success: bool, code: int, data: array, error: string}
     */
    public static function get_payment($base_url, $api_key, $payment_id)
    {
        return self::request('GET', $base_url, $api_key, '/payments/' . rawurlencode($payment_id));
    }

    /**
     * Create a Pix charge, fetch its QR code and persist the metadata.
     *
     * @param string   $base_url   API base URL.
     * @param string   $api_key    Asaas API key.
     * @param WC_Order $order      WooCommerce order.
     * @param array    $extra_data cpf_cnpj_type, cpf_cnpj_value and expiration (seconds).
     * @return array{error?: string, id?: string, payload?: string, encodedImage?: string, expirationDate?: string}
     */
    public static function create_pix_charge($base_url, $api_key, $order, $extra_data = array())
    {
        $cpf_cnpj_type  = isset($extra_data['cpf_cnpj_type']) ? $extra_data['cpf_cnpj_type'] : '';
        $cpf_cnpj_value = isset($extra_data['cpf_cnpj_value']) ? $extra_data['cpf_cnpj_value'] : '';
        $expiration     = isset($extra_data['expiration']) ? intval($extra_data['expiration']) : (1440 * 60);

        if (empty($cpf_cnpj_value)) {
            return array('error' => __('A valid CPF or CNPJ is required to generate the Pix.', 'payment-gateway-pix-for-woocommerce'));
        }

        $customer = self::find_or_create_customer($base_url, $api_key, $order, $cpf_cnpj_value);
        if (! empty($customer['error'])) {
            return array('error' => $customer['error']);
        }

        $decimals    = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2;

        // Asaas requires a due date (date only). Derive it from the configured
        // expiration window so the charge stays payable for that period.
        $due_ts   = time() + max($expiration, MINUTE_IN_SECONDS);
        $due_date = wp_date('Y-m-d', $due_ts, wp_timezone());

        $payment_body = array(
            'customer'          => $customer['id'],
            'billingType'       => 'PIX',
            'value'             => round((float) $order->get_total(), $decimals),
            'dueDate'           => $due_date,
            /* translators: %d: WooCommerce order id. */
            'description'       => sprintf(__('Order #%d', 'payment-gateway-pix-for-woocommerce'), $order->get_id()),
            'externalReference' => (string) $order->get_id(),
        );

        $created = self::request('POST', $base_url, $api_key, '/payments', $payment_body);
        if (! $created['success'] || empty($created['data']['id'])) {
            return array(
                'error' => __('Could not create the Pix charge on Asaas.', 'payment-gateway-pix-for-woocommerce')
                    . ('' !== $created['error'] ? ' ' . $created['error'] : ''),
            );
        }

        $payment_id = (string) $created['data']['id'];

        $qr = self::get_pix_qr_code($base_url, $api_key, $payment_id);
        if (! $qr['success'] || empty($qr['data']['payload'])) {
            return array(
                'error' => __('The Pix QR code could not be generated on Asaas.', 'payment-gateway-pix-for-woocommerce')
                    . ('' !== $qr['error'] ? ' ' . $qr['error'] : ''),
            );
        }

        $payload   = (string) $qr['data']['payload'];
        $encoded   = ! empty($qr['data']['encodedImage']) ? (string) $qr['data']['encodedImage'] : '';
        $qr_url    = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($payload);
        $expires_at = time() + $expiration;

        $order->update_meta_data('_asaas_customer_id', $customer['id']);
        $order->update_meta_data('_asaas_payment_id', $payment_id);
        $order->update_meta_data('_pix_txid', $payment_id);
        $order->update_meta_data('_pix_qrcode_emv', $payload);
        $order->update_meta_data('_pix_qrcode_base64', $encoded);
        $order->update_meta_data('_pix_qrcode_image_url', $qr_url);
        $order->update_meta_data('_asaas_pix_created', time());
        $order->update_meta_data('_asaas_pix_expiration', $expires_at);
        $order->save();

        return array(
            'id'             => $payment_id,
            'payload'        => $payload,
            'encodedImage'   => $encoded,
            'expirationDate' => isset($qr['data']['expirationDate']) ? (string) $qr['data']['expirationDate'] : '',
        );
    }

    /**
     * Schedule the Pix status polling for an order.
     *
     * @param int $order_id WooCommerce order id.
     * @return bool
     */
    public static function schedule_asaas_pix_check($order_id)
    {
        $order = wc_get_order($order_id);
        if (! $order) {
            return false;
        }

        $order->update_meta_data('_asaas_pix_cron_started', time());
        $order->save();

        if (! wp_next_scheduled('lkn_check_asaas_pix_payment_hook', array($order_id))) {
            wp_schedule_event(time() + 60, 'lkn_one_minute', 'lkn_check_asaas_pix_payment_hook', array($order_id));
        }

        return true;
    }

    /**
     * Stop the Pix status polling for an order.
     *
     * @param int $order_id WooCommerce order id.
     * @return void
     */
    public static function unschedule_asaas_pix_check($order_id)
    {
        $timestamp = wp_next_scheduled('lkn_check_asaas_pix_payment_hook', array($order_id));
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'lkn_check_asaas_pix_payment_hook', array($order_id));
        }

        $order = wc_get_order($order_id);
        if ($order) {
            $order->delete_meta_data('_asaas_pix_cron_started');
            $order->save();
        }
    }

    /**
     * Cron callback: check whether the Pix was paid or expired.
     *
     * @param int $order_id WooCommerce order id.
     * @return void
     */
    public static function check_asaas_pix_payment_status($order_id)
    {
        $order = wc_get_order($order_id);

        if (! $order) {
            self::unschedule_asaas_pix_check($order_id);
            return;
        }

        if ('pending' !== $order->get_status()) {
            self::unschedule_asaas_pix_check($order_id);
            return;
        }

        if (self::is_pix_expired($order)) {
            self::expire_order($order, __('Pix expiration time reached.', 'payment-gateway-pix-for-woocommerce'));
            self::unschedule_asaas_pix_check($order_id);
            return;
        }

        $status = self::query_asaas_pix_api($order_id);
        if ('concluida' === $status) {
            self::unschedule_asaas_pix_check($order_id);
        }
    }

    /**
     * Check whether the Pix expiration timestamp has been reached.
     *
     * @param WC_Order $order WooCommerce order.
     * @return bool
     */
    private static function is_pix_expired($order)
    {
        $expiration_timestamp = $order->get_meta('_asaas_pix_expiration');

        if (empty($expiration_timestamp)) {
            $settings           = self::get_settings();
            $expiration_minutes = isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) : 1440;
            $expiration_seconds = $expiration_minutes * 60;

            $cron_started = $order->get_meta('_asaas_pix_cron_started');
            if ($cron_started && (time() - intval($cron_started)) > $expiration_seconds) {
                return true;
            }

            return false;
        }

        return time() > intval($expiration_timestamp);
    }

    /**
     * Cancel an unpaid order whose Pix expired.
     *
     * @param WC_Order $order  WooCommerce order.
     * @param string   $reason Human readable reason.
     * @return void
     */
    private static function expire_order($order, $reason = '')
    {
        if ('pending' !== $order->get_status()) {
            return;
        }

        $order->update_status('cancelled');
        $order->add_order_note(
            '[lkn_asaas_pix_for_woocommerce] ' . sprintf(
                /* translators: %s: reason for cancellation. */
                __('Order automatically cancelled: %s', 'payment-gateway-pix-for-woocommerce'),
                $reason
            )
        );
        $order->save();
    }

    /**
     * Query the Asaas API for the payment status.
     *
     * @param int $order_id WooCommerce order id.
     * @return string 'concluida', 'expired', 'pending' or null on error.
     */
    private static function query_asaas_pix_api($order_id)
    {
        $order = wc_get_order($order_id);
        if (! $order) {
            return null;
        }

        $payment_id = self::get_order_payment_id($order);
        if (empty($payment_id)) {
            return 'pending';
        }

        $settings    = self::get_settings();
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url    = self::get_base_url($environment);
        $api_key     = self::get_api_key($settings);

        if (empty($api_key)) {
            return null;
        }

        $result = self::get_payment($base_url, $api_key, $payment_id);
        if (! $result['success']) {
            return null;
        }

        return self::map_asaas_status($result['data'], $order_id, $payment_id, 'cron');
    }

    /**
     * Map an Asaas payment payload to the plugin status vocabulary.
     *
     * @param array  $payment    Asaas payment payload.
     * @param int    $order_id   WooCommerce order id.
     * @param string $payment_id Asaas payment id.
     * @param string $source     Confirmation source (cron|layout|webhook).
     * @return string
     */
    private static function map_asaas_status($payment, $order_id, $payment_id, $source)
    {
        $status  = isset($payment['status']) ? strtoupper((string) $payment['status']) : 'PENDING';
        $paid    = array('CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH');

        if (in_array($status, $paid, true)) {
            self::complete_payment($order_id, $payment_id, $source, $payment);
            return 'concluida';
        }

        if ('OVERDUE' === $status) {
            return 'expired';
        }

        return 'pending';
    }

    /**
     * REST callback: return the Pix status for the front-end timer.
     *
     * @param WP_REST_Request $request Incoming request.
     * @return WP_REST_Response
     */
    public function verify_asaas_pix_status($request)
    {
        if (LknPaymentPixForWoocommerceHelper::isRateLimited('asaas_status_ip_' . LknPaymentPixForWoocommerceHelper::getRequestIp(), 40, 60, 600)) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Too many requests'), 429);
        }

        $order_id = absint($request->get_param('orderId'));

        if (! $order_id) {
            return new WP_REST_Response(array('error' => 'Missing orderId'), 400);
        }

        $order = wc_get_order($order_id);
        if (! $order) {
            return new WP_REST_Response(array('error' => 'Order not found'), 404);
        }

        if (self::is_pix_expired($order)) {
            self::expire_order($order, __('Pix expiration detected on status check.', 'payment-gateway-pix-for-woocommerce'));
            return new WP_REST_Response(array('status' => 'expired'), 200);
        }

        $status = self::verify_asaas_pix_status_internal($order_id, 'layout');

        if (null === $status) {
            return new WP_REST_Response(array('error' => 'Could not reach Asaas API'), 500);
        }

        return new WP_REST_Response(array('status' => $status), 200);
    }

    /**
     * Query the Asaas API for the given order and complete it when paid.
     *
     * @param int    $order_id WooCommerce order id.
     * @param string $source   Confirmation source.
     * @return string 'concluida', 'expired', 'pending' or null on error.
     */
    public static function verify_asaas_pix_status_internal($order_id, $source = 'layout')
    {
        $order = wc_get_order($order_id);
        if (! $order) {
            return null;
        }

        $payment_id = self::get_order_payment_id($order);
        if (empty($payment_id)) {
            return 'pending';
        }

        $settings    = self::get_settings();
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url    = self::get_base_url($environment);
        $api_key     = self::get_api_key($settings);

        if (empty($api_key)) {
            self::log_debug_error('Asaas API key not configured.');
            return null;
        }

        $result = self::get_payment($base_url, $api_key, $payment_id);
        if (! $result['success']) {
            self::log_debug_error('Failed to query Asaas payment', array(
                'order_id'   => $order_id,
                'payment_id' => $payment_id,
                'error'      => $result['error'],
            ));
            return null;
        }

        return self::map_asaas_status($result['data'], $order_id, $payment_id, $source);
    }

    /**
     * Resolve the Asaas payment id stored on the order.
     *
     * @param WC_Order $order WooCommerce order.
     * @return string
     */
    private static function get_order_payment_id($order)
    {
        $payment_id = $order->get_meta('_asaas_payment_id');
        if (empty($payment_id)) {
            $payment_id = $order->get_meta('_pix_txid');
        }

        return (string) $payment_id;
    }

    /**
     * Mark the order as paid and register the transaction id.
     *
     * @param int    $order_id   WooCommerce order id.
     * @param string $payment_id Asaas payment id.
     * @param string $source     Confirmation source (cron|layout|webhook).
     * @param array  $payment    Asaas payment payload.
     * @return void
     */
    private static function complete_payment($order_id, $payment_id, $source = 'layout', $payment = array())
    {
        $order = wc_get_order($order_id);
        if (! $order) {
            return;
        }

        if ('pending' !== $order->get_status()) {
            return;
        }

        $value_from_api = false;
        $received_amount = $order->get_total();

        if (isset($payment['value']) && is_numeric($payment['value'])) {
            $received_amount = (float) $payment['value'];
            $value_from_api   = true;
        }

        // SECURITY: the value reported by Asaas must cover the order total.
        if ($value_from_api) {
            $amount_check = LknPaymentPixForWoocommerceHelper::checkPaidAmount($order, $received_amount);
            if (!$amount_check['ok']) {
                $order->update_meta_data('_asaas_amount_mismatch', 1);
                $order->add_order_note(sprintf(
                    '[lkn_pix_for_woocommerce_asaas] ' . __('Payment NOT confirmed: bank reported %1$s but the order total is %2$s.', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($amount_check['received']),
                    wc_price($amount_check['expected'])
                ));
                $order->save();
                return;
            }
        }

        $order->update_meta_data('_asaas_pix_valor_api', $received_amount);
        $order->set_transaction_id($payment_id);

        $messages = array(
            'cron'    => __('Payment completed via Asaas Pix cron. Payment ID: %2$s. Received value: %1$s', 'payment-gateway-pix-for-woocommerce'),
            'layout'  => __('Payment completed via Asaas Pix status check. Payment ID: %2$s. Received value: %1$s', 'payment-gateway-pix-for-woocommerce'),
            'webhook' => __('Payment completed via Asaas Pix webhook. Payment ID: %2$s. Received value: %1$s', 'payment-gateway-pix-for-woocommerce'),
        );
        $message_template = isset($messages[$source]) ? $messages[$source] : $messages['layout'];

        $order->update_status('processing');
        $order->add_order_note(
            '[lkn_asaas_pix_for_woocommerce] ' . sprintf(
                $message_template,
                wc_price($received_amount) . ($value_from_api ? ' (Asaas)' : ' (Check Bank)'),
                $payment_id
            )
        );
        $order->save();

        self::unschedule_asaas_pix_check($order_id);
    }

    /**
     * REST callback: handle an incoming Asaas webhook.
     *
     * @param WP_REST_Request $request Incoming request.
     * @return WP_REST_Response
     */
    public function handle_asaas_pix_webhook($request)
    {
        self::log_debug('Asaas webhook received', array('body' => $request->get_body()));

        $settings   = self::get_settings();
        $auth_token = isset($settings['webhook_auth_token']) ? (string) $settings['webhook_auth_token'] : '';

        // Fail closed: without a configured token we cannot trust the request.
        $received = (string) $request->get_header('asaas-access-token');
        if ('' === $auth_token || ! hash_equals($auth_token, $received)) {
            self::log_debug_error('Invalid Asaas webhook token.');
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Invalid webhook token'), 401);
        }

        $payload = $request->get_json_params();
        if (empty($payload['event']) || empty($payload['payment']['id'])) {
            self::log_debug_error('Invalid Asaas webhook payload', array('payload' => $payload));
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Invalid webhook payload'), 400);
        }

        $event      = sanitize_text_field($payload['event']);
        $payment    = $payload['payment'];
        $payment_id = sanitize_text_field((string) $payment['id']);
        $status     = isset($payment['status']) ? sanitize_text_field((string) $payment['status']) : '';
        $external   = isset($payment['externalReference']) ? sanitize_text_field((string) $payment['externalReference']) : '';

        $order = self::find_order($payment_id, $external);
        if (! $order) {
            self::log_debug_error('Order not found for Asaas webhook', array(
                'payment_id' => $payment_id,
                'external'   => $external,
            ));
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Order not found'), 404);
        }

        $order->update_meta_data('_asaas_webhook_received', time());
        $order->update_meta_data('_asaas_webhook_event', $event);
        $order->save();

        $paid_events   = array('PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED');
        $paid_statuses = array('CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH');

        if (in_array($event, $paid_events, true) || in_array(strtoupper($status), $paid_statuses, true)) {
            self::complete_payment($order->get_id(), $payment_id, 'webhook', $payment);
        }

        return new WP_REST_Response(array('status' => 'success'), 200);
    }

    /**
     * Locate the WooCommerce order for a webhook notification.
     *
     * @param string $payment_id Asaas payment id.
     * @param string $external   Asaas external reference (order id).
     * @return WC_Order|false
     */
    private static function find_order($payment_id, $external)
    {
        $orders = wc_get_orders(array(
            'meta_key'   => '_asaas_payment_id',
            'meta_value' => $payment_id,
            'limit'      => 1,
        ));

        foreach ($orders as $order) {
            if ('lkn_asaas_pix_for_woocommerce' === $order->get_payment_method()) {
                return $order;
            }
        }

        if (! empty($external) && is_numeric($external)) {
            $order = wc_get_order((int) $external);
            if ($order && 'lkn_asaas_pix_for_woocommerce' === $order->get_payment_method()) {
                return $order;
            }
        }

        return false;
    }

    /**
     * Register (create or update) the Asaas webhook for this store.
     *
     * @param string $base_url    API base URL.
     * @param string $api_key     Asaas API key.
     * @param string $webhook_url Public webhook URL.
     * @param string $auth_token  Token Asaas echoes back in the asaas-access-token header.
     * @param string $email       Contact e-mail used by Asaas for failures.
     * @return array{success: bool, message: string}
     */
    public static function register_asaas_webhook($base_url, $api_key, $webhook_url, $auth_token, $email)
    {
        $events = array('PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED', 'PAYMENT_OVERDUE', 'PAYMENT_REFUNDED');

        $body = array(
            'name'        => 'WooCommerce Pix for WooCommerce',
            'url'         => $webhook_url,
            'email'       => $email,
            'enabled'     => true,
            'interrupted' => false,
            'apiVersion'  => 3,
            'authToken'   => $auth_token,
            'sendType'    => 'SEQUENTIALLY',
            'events'      => $events,
        );

        // Reuse an existing webhook pointing at the same URL to avoid duplicates.
        $existing = self::request('GET', $base_url, $api_key, '/webhooks?limit=100');
        $webhook_id = '';
        if ($existing['success'] && ! empty($existing['data']['data']) && is_array($existing['data']['data'])) {
            foreach ($existing['data']['data'] as $item) {
                if (isset($item['url']) && $item['url'] === $webhook_url && ! empty($item['id'])) {
                    $webhook_id = (string) $item['id'];
                    break;
                }
            }
        }

        if ('' !== $webhook_id) {
            $response = self::request('PUT', $base_url, $api_key, '/webhooks/' . rawurlencode($webhook_id), $body);
        } else {
            $response = self::request('POST', $base_url, $api_key, '/webhooks', $body);
        }

        if (! $response['success']) {
            return array(
                'success' => false,
                'message' => __('Failed to register the webhook with Asaas.', 'payment-gateway-pix-for-woocommerce')
                    . ('' !== $response['error'] ? ' ' . $response['error'] : ''),
            );
        }

        return array(
            'success' => true,
            'message' => __('Webhook registered successfully with Asaas.', 'payment-gateway-pix-for-woocommerce'),
        );
    }

    /**
     * Get the webhook URL that should be registered with Asaas.
     *
     * @return string
     */
    public static function get_webhook_url()
    {
        return get_rest_url(null, 'pixforwoo/asaas_pix_webhook');
    }

    /**
     * Refund a Pix payment through Asaas.
     *
     * @param WC_Order $order  WooCommerce order.
     * @param float    $amount Refund amount.
     * @param string   $reason Refund reason.
     * @return array{success: bool, message?: string, refund_id?: string}
     */
    public static function process_refund($order, $amount, $reason = '')
    {
        $payment_id = self::get_order_payment_id($order);

        if (empty($payment_id)) {
            return array(
                'success' => false,
                'message' => __('No Asaas payment id found for this order.', 'payment-gateway-pix-for-woocommerce'),
            );
        }

        $settings    = self::get_settings();
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url    = self::get_base_url($environment);
        $api_key     = self::get_api_key($settings);

        if (empty($api_key)) {
            return array(
                'success' => false,
                'message' => __('Asaas API key is not configured.', 'payment-gateway-pix-for-woocommerce'),
            );
        }

        $decimals = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2;
        $body     = array(
            'value'       => round((float) $amount, $decimals),
            'description' => '' !== $reason ? $reason : __('Refund requested from WooCommerce.', 'payment-gateway-pix-for-woocommerce'),
        );

        $response = self::request('POST', $base_url, $api_key, '/payments/' . rawurlencode($payment_id) . '/refund', $body);

        if (! $response['success']) {
            self::log_debug_error('Asaas refund failed', array(
                'order_id'   => $order->get_id(),
                'payment_id' => $payment_id,
                'error'      => $response['error'],
            ));

            return array(
                'success' => false,
                'message' => '' !== $response['error']
                    ? $response['error']
                    : __('The refund could not be processed by Asaas.', 'payment-gateway-pix-for-woocommerce'),
            );
        }

        $refund_id = '';
        if (! empty($response['data']['refunds'][0]['id'])) {
            $refund_id = (string) $response['data']['refunds'][0]['id'];
        }

        $order->update_meta_data('_asaas_refund_id', $refund_id);
        $order->update_meta_data('_asaas_refund_amount', $amount);
        $order->update_meta_data('_asaas_refund_date', gmdate('Y-m-d H:i:s'));
        $order->save();

        return array(
            'success'   => true,
            'refund_id' => $refund_id,
        );
    }

    /**
     * Log a debug message when debug mode is enabled.
     *
     * @param string $message Message.
     * @param array  $context Extra context.
     * @return void
     */
    private static function log_debug($message, $context = array())
    {
        $settings = self::get_settings();
        if (! isset($settings['debug']) || 'yes' !== $settings['debug'] || ! class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        $logger->log('info', 'lkn_asaas_pix_for_woocommerce', array(
            'message' => $message,
            'context' => $context,
        ));
    }

    /**
     * Log a debug error when debug mode is enabled.
     *
     * @param string $message Message.
     * @param array  $context Extra context.
     * @return void
     */
    private static function log_debug_error($message, $context = array())
    {
        $settings = self::get_settings();
        if (! isset($settings['debug']) || 'yes' !== $settings['debug'] || ! class_exists('WC_Logger')) {
            return;
        }

        $logger = new WC_Logger();
        $logger->log('error', 'lkn_asaas_pix_for_woocommerce', array(
            'message' => $message,
            'context' => $context,
        ));
    }
}
