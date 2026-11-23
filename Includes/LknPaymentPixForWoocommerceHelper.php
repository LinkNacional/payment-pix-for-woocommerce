<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WC_Order;

class LknPaymentPixForWoocommerceHelper
{

    public function showOrderLogs(): void
    {
        $id = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
        if (empty($id)) {
            $id = isset($_GET['post']) ? sanitize_text_field(wp_unslash($_GET['post'])) : '';
        }
        if (! empty($id)) {
            $order_id = $id;
            $order = wc_get_order($order_id);

            if ($order && $order instanceof WC_Order) {
                $orderLogs = $order->get_meta('lknPaymentPixGatewayOrderLogs');
                $payment_method_id = $order->get_payment_method();
                $options = get_option('woocommerce_' . $payment_method_id . '_settings');
                if ($orderLogs && 'yes' === $options['show_order_logs'] && $this->isValidGatewayId($payment_method_id)) {
                    //carregar css
                    wp_enqueue_style('lkn-pix-for-woocommerce-order-logs', plugin_dir_url(dirname(__FILE__)) . 'Public/css/lkn-admin-order-logs.css', array(), PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION, 'all');

                    $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') && wc_get_container()->get('Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')->custom_orders_table_usage_is_enabled()
                        ? wc_get_page_screen_id('shop-order')
                        : 'shop_order';

                    add_meta_box(
                        'showOrderLogs',
                        'Logs das transações',
                        array($this, 'showLogsContent'),
                        $screen,
                        'advanced',
                    );
                }
            }
        }
    }

    // Metabox content
    public function showLogsContent($object): void
    {
        // Obter o objeto WC_Order
        $order = is_a($object, 'WP_Post') ? wc_get_order($object->ID) : $object;
        $orderLogs = $order->get_meta('lknPaymentPixGatewayOrderLogs');

        // Decodificar o JSON armazenado
        $decodedLogs = json_decode($orderLogs, true);

        if ($decodedLogs && is_array($decodedLogs)) {
            // Preparar cada seção para exibição com formatação
            $url = $decodedLogs['url'] ?? 'N/A';
            $headers = isset($decodedLogs['headers']) ? json_encode($decodedLogs['headers'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : 'N/A';
            $body = isset($decodedLogs['body']) ? json_encode($decodedLogs['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : 'N/A';
            $response = isset($decodedLogs['response']) ? json_encode($decodedLogs['response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : 'N/A';

            // Exibir as seções formatadas
?>
            <div id="lknPaymentPixGatewayOrderLogs">
                <div>
                    <h3>URL:</h3>
                    <pre class="wc-pre"><?php echo esc_html($url); ?></pre>
                </div>

                <h3>Headers:</h3>
                <pre class="wc-pre"><?php echo esc_html($headers); ?></pre>

                <h3>Body:</h3>
                <pre class="wc-pre"><?php echo esc_html($body); ?></pre>

                <h3>Response:</h3>
                <pre class="wc-pre"><?php echo esc_html($response); ?></pre>
            </div>
<?php
        }
    }

    public function censorString($string, $censorLength)
    {
        $length = strlen($string);

        if ($censorLength >= $length) {
            // Se o número de caracteres a censurar for maior ou igual ao comprimento total, censura tudo
            return str_repeat('*', $length);
        }

        $startLength = floor(($length - $censorLength) / 2); // Dividir o restante igualmente entre início e fim
        $endLength = $length - $startLength - $censorLength; // O que sobra para o final

        $start = substr($string, 0, $startLength);
        $end = substr($string, -$endLength);

        $censored = str_repeat('*', $censorLength);
        return $start . $censored . $end;
    }

    /**
     * Check if Pix QR Code should be hidden for a given order based on the gateway option.
     *
     * Supports backward compatibility with old 'yes'/'no' string values,
     * and the new array-based multiselect of order statuses.
     *
     * @param \WC_Order $order       The WooCommerce order object.
     * @param mixed     $optionValue The gateway option value (string 'yes'/'no' or array of wc-prefixed statuses).
     * @return bool True if the QR code should be hidden.
     */
    public static function shouldHidePix($order, $optionValue): bool
    {
        // Backward compatibility: old checkbox format
        if ('yes' === $optionValue) {
            return in_array($order->get_status(), array('processing', 'completed'), true);
        }

        if ('no' === $optionValue || empty($optionValue)) {
            return false;
        }

        // New multiselect format: optionValue is an array of 'wc-' prefixed statuses
        if (is_array($optionValue)) {
            return in_array('wc-' . $order->get_status(), $optionValue, true);
        }

        return false;
    }

    public function isValidGatewayId($gateway_id): bool
    {
        if (is_array(PAYMENT_PIX_FOR_WOOCOMMERCE_GATEWAY_IDS)) {
            $valid_gateway_ids = PAYMENT_PIX_FOR_WOOCOMMERCE_GATEWAY_IDS;
        } else {
            // Se for string JSON, decodificar diretamente
            $valid_gateway_ids = json_decode(PAYMENT_PIX_FOR_WOOCOMMERCE_GATEWAY_IDS, true);
        }
        return in_array($gateway_id, $valid_gateway_ids, true);
    }

    /**
     * Sliding-window rate limiter backed by transients, with a temporary ban.
     *
     * Used on public REST routes that trigger outbound bank API calls, so a
     * caller cannot hammer the endpoint and amplify load against the bank.
     *
     * When the limit is reached the bucket is banned for $ban_for seconds and
     * the site administrators get one alert email. While banned the request is
     * rejected without being counted, so the attacker cannot reset the window
     * by continuing to call the route.
     *
     * @param string $bucket  Unique bucket key (e.g. "c6_status_ip_1.2.3.4").
     * @param int    $limit   Max hits allowed inside the window.
     * @param int    $window  Window size in seconds.
     * @param int    $ban_for How long the bucket stays blocked, in seconds.
     * @return bool True when the caller should be rejected.
     */
    public static function isRateLimited($bucket, $limit = 40, $window = 60, $ban_for = 600): bool
    {
        $key = 'lkn_pix_rl_' . md5((string) $bucket);
        $ban_key = 'lkn_pix_ban_' . md5((string) $bucket);
        $now = time();

        // Active ban: reject without counting.
        if (false !== get_transient($ban_key)) {
            return true;
        }

        $hits = get_transient($key);
        $hits = is_array($hits) ? $hits : array();

        // Drop hits that fell out of the window.
        $hits = array_values(array_filter($hits, function ($timestamp) use ($now, $window) {
            return ($now - (int) $timestamp) < $window;
        }));

        if (count($hits) >= $limit) {
            set_transient($ban_key, $now, (int) $ban_for);
            delete_transient($key);
            self::notifyRateLimitExceeded($bucket, $limit, $ban_for);
            return true;
        }

        $hits[] = $now;
        set_transient($key, $hits, $window);

        return false;
    }

    /**
     * Email the site administrators that a public route is being hammered.
     *
     * At most one email per ban window, so a flood across many buckets cannot
     * turn into a mail bomb.
     *
     * @param string $bucket  Bucket that hit the limit.
     * @param int    $limit   Configured limit.
     * @param int    $ban_for Ban duration in seconds.
     */
    private static function notifyRateLimitExceeded($bucket, $limit, $ban_for): void
    {
        $alert_key = 'lkn_pix_rl_alert';
        if (false !== get_transient($alert_key)) {
            return;
        }
        set_transient($alert_key, 1, max(600, (int) $ban_for));

        if (!self::isAlertEmailEnabled()) {
            self::logAlertFallback($bucket, $limit, $ban_for);
            return;
        }

        $emails = self::getAdminEmails();
        if (empty($emails)) {
            self::logAlertFallback($bucket, $limit, $ban_for);
            return;
        }

        $ip = self::getRequestIp();
        $route = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))
            : '';
        $method = isset($_SERVER['REQUEST_METHOD'])
            ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))
            : '';

        $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $minutes = (int) round(((int) $ban_for) / 60);

        /* translators: %s: site name */
        $subject = sprintf(__('[%s] Possible attack: request limit exceeded', 'payment-gateway-pix-for-woocommerce'), $site_name);

        $lines = array(
            __('The request limit for a public route of the Pix for WooCommerce plugin was exceeded.', 'payment-gateway-pix-for-woocommerce'),
            '',
            /* translators: %s: route bucket */
            sprintf(__('Route: %s', 'payment-gateway-pix-for-woocommerce'), $bucket),
            /* translators: %s: HTTP method */
            sprintf(__('Method: %s', 'payment-gateway-pix-for-woocommerce'), $method),
            /* translators: %s: request URI */
            sprintf(__('URL: %s', 'payment-gateway-pix-for-woocommerce'), $route),
            /* translators: %s: client IP */
            sprintf(__('Source IP: %s', 'payment-gateway-pix-for-woocommerce'), '' !== $ip ? $ip : __('unknown', 'payment-gateway-pix-for-woocommerce')),
            /* translators: %d: requests allowed per minute */
            sprintf(__('Limit: %d requests per minute', 'payment-gateway-pix-for-woocommerce'), (int) $limit),
            /* translators: %d: ban duration in minutes */
            sprintf(__('Block applied: %d minutes', 'payment-gateway-pix-for-woocommerce'), $minutes),
            '',
            __('No payment is confirmed by this route without validating it with the bank. If this volume is legitimate, review the limit.', 'payment-gateway-pix-for-woocommerce'),
        );

        try {
            $sent = wp_mail($emails, $subject, implode("\n", $lines));
        } catch (\Throwable $e) {
            $sent = false;
        }

        // Mail is often broken on shared hosting; never let the alert path
        // throw into the request that is already being rejected.
        if (!$sent) {
            self::logAlertFallback($bucket, $limit, $ban_for);
        }
    }

    /**
     * Whether the abuse alert email may be attempted.
     *
     * WordPress cannot be assumed to have a working mailer: many hosts block
     * sendmail and the site has no SMTP plugin. Two ways out, both opt-in:
     *
     * - filter `lkn_pix_rate_limit_alert_enabled` returning false;
     * - option `lkn_pix_rl_alert_email` set to `no`.
     *
     * The ban itself never depends on this, only the notification does.
     */
    private static function isAlertEmailEnabled(): bool
    {
        if (!function_exists('wp_mail')) {
            return false;
        }

        if ('no' === get_option('lkn_pix_rl_alert_email', 'yes')) {
            return false;
        }

        return (bool) apply_filters('lkn_pix_rate_limit_alert_enabled', true);
    }

    /**
     * Record the alert when email cannot be used, so the block is still auditable.
     *
     * @param string $bucket  Bucket that hit the limit.
     * @param int    $limit   Configured limit.
     * @param int    $ban_for Ban duration in seconds.
     */
    private static function logAlertFallback($bucket, $limit, $ban_for): void
    {
        $message = sprintf(
            '[lkn_pix_for_woocommerce] rate limit exceeded on %s (limit %d/%ds, ban %ds, ip %s). Alert email skipped.',
            $bucket,
            (int) $limit,
            60,
            (int) $ban_for,
            '' !== self::getRequestIp() ? self::getRequestIp() : 'unknown'
        );

        if (function_exists('wc_get_logger')) {
            $logger = wc_get_logger();
            $logger->warning($message, array('source' => 'lkn-pix-rate-limit'));
            return;
        }

        error_log($message);
    }

    /**
     * Administrators that should receive the abuse alerts.
     *
     * @return array<int, string>
     */
    private static function getAdminEmails(): array
    {
        $emails = array();

        $admin_email = get_option('admin_email');
        if (is_string($admin_email) && is_email($admin_email)) {
            $emails[] = $admin_email;
        }

        $users = get_users(array(
            'role' => 'administrator',
            'fields' => 'user_email',
            'number' => 20,
        ));

        foreach ((array) $users as $email) {
            if (is_string($email) && is_email($email)) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }

    /**
     * Best-effort client IP, used only as a rate-limit bucket.
     *
     * @return string Empty string when no valid IP is available.
     */
    public static function getRequestIp(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    /**
     * Compare the amount the bank reports as paid against the order total.
     *
     * The webhook body is never trusted for this; callers must pass the value
     * returned by the bank API query. Overpayment is accepted, underpayment is
     * rejected so the order stays pending for manual review.
     *
     * @param \WC_Order  $order    WooCommerce order.
     * @param mixed      $received Amount reported by the bank (string or float).
     * @return array{ok: bool, received: float|string, expected: float}
     */
    public static function checkPaidAmount($order, $received): array
    {
        $expected = (float) $order->get_total();

        $received_numeric = null;
        if (is_numeric($received)) {
            $received_numeric = (float) $received;
        } elseif (is_string($received)) {
            // Accept localized "1.234,56" as well as "1234.56".
            $normalized = str_replace(array(' ', 'R$'), '', $received);
            if (strpos($normalized, ',') !== false) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            }
            if (is_numeric($normalized)) {
                $received_numeric = (float) $normalized;
            }
        }

        if (null === $received_numeric) {
            // No usable amount from the bank: do not block, but let the caller record it.
            return array('ok' => true, 'received' => '', 'expected' => $expected);
        }

        // One cent of tolerance for rounding differences.
        $ok = $received_numeric >= ($expected - 0.01);

        return array('ok' => $ok, 'received' => $received_numeric, 'expected' => $expected);
    }
}
