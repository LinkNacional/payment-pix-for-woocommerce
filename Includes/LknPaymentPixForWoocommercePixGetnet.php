<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

/**
 * Getnet (Getnet/Santander) Pix payment gateway.
 *
 * Built from the C6 gateway flow (three-class pattern: gateway, blocks,
 * endpoint). Differences, all forced by the Getnet API:
 * - Credentials are Client ID / Client Secret only (no mTLS certificates).
 * - Pix charges are created through Getnet's QR code API.
 * - Payment confirmation arrives via the Getnet notification callback, whose
 *   URL must be configured in the Getnet dashboard (no registration API).
 * - The Getnet Pix refund endpoint is not (yet) implemented here.
 */
class LknPaymentPixForWoocommercePixGetnet extends WC_Payment_Gateway
{
    public $configs;
    public $log;
    public $debug;

    public function __construct()
    {
        $this->id = LknPaymentPixForWoocommercePixGetnetEndpoint::GATEWAY_ID;
        $this->icon = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title = $this->get_option('title', 'Pix Getnet');
        $this->has_fields = true;
        $this->method_title       = esc_attr__('Pay with Pix Getnet', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enable automatic payment confirmation through a Getnet account', 'payment-gateway-pix-for-woocommerce');

        $this->supports = array(
            'products',
        );

        $this->init_form_fields();
        $this->init_settings();

        $this->log = $this->get_logger();
        $this->debug = $this->get_option('debug');

        // Replace the gateway id with its title inside order notes.
        add_filter('woocommerce_new_order_note_data', array($this, 'add_gateway_name_to_notes'), 10, 2);
    }

    public function showPixBefore($orderWCID)
    {
        if ($this->get_option('pix_display_position', 'before') === 'before') {
            $this->displayPix($orderWCID);
        }
    }

    public function showPixAfter($orderWCID)
    {
        if ($this->get_option('pix_display_position', 'before') === 'after') {
            $this->displayPix($orderWCID);
        }
    }

    private function displayPix($orderWCID)
    {
        $order = wc_get_order($orderWCID);

        if (!$order || $order->get_payment_method() !== $this->id) {
            return;
        }

        if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->get_option('hidde_paid_pix_statuses', array()))) {
            return;
        }

        $settings = LknPaymentPixForWoocommercePixGetnetEndpoint::get_settings();

        $created_timestamp = $order->get_meta('_getnet_pix_created');
        $created_date_order = !empty($created_timestamp) ? date_i18n('d/m/Y H:i:s', intval($created_timestamp)) : '';

        $expiration_timestamp = $order->get_meta('_getnet_pix_expiration');
        $expirationPixDate = !empty($expiration_timestamp) ? date_i18n('d/m/Y H:i:s', intval($expiration_timestamp)) : '';

        $generate_after_exp = isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no';
        $offset = get_option('gmt_offset') * HOUR_IN_SECONDS;
        $now = time() + $offset;

        // Regenerate a Pix when the order was cancelled/failed and the previous
        // charge expired, if the merchant opted in.
        if (
            $generate_after_exp === 'yes' &&
            ($order->get_status() === 'cancelled' || $order->get_status() === 'failed') &&
            !empty($expiration_timestamp) &&
            $now > intval($expiration_timestamp)
        ) {
            $order->update_status('pending', __('Awaiting payment - PIX regenerated after expiration.', 'payment-gateway-pix-for-woocommerce'));
            $order->add_order_note('[' . $this->id . '] ' . __('Order returned to pending payment and new Pix generated after expiration.', 'payment-gateway-pix-for-woocommerce'));

            $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
            $flavor = LknPaymentPixForWoocommercePixGetnetEndpoint::get_api_flavor($settings);
            $base_url = LknPaymentPixForWoocommercePixGetnetEndpoint::get_base_url($environment, $flavor);

            $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
            $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';

            $auth_result = LknPaymentPixForWoocommercePixGetnetEndpoint::get_getnet_auth_token($client_id, $client_secret, $base_url, $flavor);
            if (!empty($auth_result['error'])) {
                $order->add_order_note('[' . $this->id . '] ' . __('Error generating new Pix: ', 'payment-gateway-pix-for-woocommerce') . $auth_result['error']);
                $order->save();
                return;
            }

            $extra_data = array(
                'expiration' => isset($settings['pix_expiration_minutes'])
                    ? intval($settings['pix_expiration_minutes']) * 60
                    : 1440 * 60,
                'flavor'    => $flavor,
                'seller_id' => isset($settings['seller_id']) ? $settings['seller_id'] : '',
            );

            $pix_result = LknPaymentPixForWoocommercePixGetnetEndpoint::create_pix_charge(
                $auth_result['authorization'],
                $base_url,
                $order,
                $extra_data
            );

            if (!empty($pix_result['error'])) {
                $order->add_order_note('[' . $this->id . '] ' . __('Error generating new Pix: ', 'payment-gateway-pix-for-woocommerce') . $pix_result['error']);
                $order->save();
                return;
            }

            LknPaymentPixForWoocommercePixGetnetEndpoint::schedule_getnet_pix_check($orderWCID);

            $created_date_order = date_i18n('d/m/Y H:i:s', time() + $offset);
            $expirationPixDate = date_i18n('d/m/Y H:i:s', time() + $offset + $extra_data['expiration']);
        }

        wc_get_template(
            'pixForWoocommercePaymentQRCodePixGetnet.php',
            array(
                'pixCodeBase64'     => $order->get_meta('_pix_qrcode_base64'),
                'pixCodeImageUrl'   => $order->get_meta('_pix_qrcode_image_url'),
                'pixCodeEmv'        => $order->get_meta('_pix_qrcode_emv'),
                'currencyTxt'       => wc_price($order->get_total()),
                'dueDateMsg'        => $created_date_order,
                'expirationPixDate' => $expirationPixDate,
                'donationId'        => $order->get_id(),
            ),
            'woocommerce/payment/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    public function init_form_fields()
    {
        $old_settings = get_option('woocommerce_' . $this->id . '_settings', array());
        $old_hidde = isset($old_settings['hidde_paid_pix']) ? $old_settings['hidde_paid_pix'] : 'yes';

        $webhook_url = LknPaymentPixForWoocommercePixGetnetEndpoint::get_webhook_url();

        $this->form_fields = array(
            'title_general' => array(
                'title' => esc_attr__('General settings', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'enabled' => array(
                'title' => esc_attr__('Enable/Disable', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'checkbox',
                'label' => __('Enables payment with Pix', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to allow customers to pay using Pix.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => esc_attr__('Enable Pix Payment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Activate or deactivate Pix for your store.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable or disable Pix payment for your store.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title' => array(
                'title'       => esc_attr__('Title', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'text',
                'description' => __('This field controls the title which the user sees during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => __('Pay with Pix Getnet', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'       => esc_attr__('Description', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'textarea',
                'description' => esc_attr__('Enter the description that will be shown to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'     => esc_attr__('Pay for your purchase with Pix using Getnet.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'    => true,
                'block_title' => esc_attr__('Checkout Description', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Description shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'environment' => array(
                'title' => esc_attr__('Environment', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'select',
                'description' => esc_attr__('Select the environment for Pix integration.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'production',
                'options' => array(
                    'sandbox'    => esc_attr__('Sandbox', 'payment-gateway-pix-for-woocommerce'),
                    'production' => esc_attr__('Production', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title' => esc_attr__('Environment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Choose between test or production environment.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Select the environment for Pix API requests.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'api_flavor' => array(
                'title' => esc_attr__('Getnet API', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'select',
                'description' => esc_attr__('Choose the Getnet API that matches where your credentials were issued.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'legacy',
                'options' => array(
                    'legacy' => esc_attr__('Classic API (legacy credentials)', 'payment-gateway-pix-for-woocommerce'),
                    'global' => esc_attr__('Global API (new developer portal)', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title' => esc_attr__('Getnet API', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Choose the API version for your credentials.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => __('Classic API (legacy): credentials from <a href="https://developers.getnet.com.br" target="_blank" rel="noopener">developers.getnet.com.br</a>. Global API (new): credentials from <a href="https://docs.globalgetnet.com" target="_blank" rel="noopener">docs.globalgetnet.com</a>.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'client_id' => array(
                'title' => esc_attr__('Getnet Client ID', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your Getnet Client ID.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client ID', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by Getnet for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Getnet Client ID.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'client_secret' => array(
                'title' => esc_attr__('Getnet Client Secret', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__('Enter your Getnet Client Secret.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Client Secret', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Provided by Getnet for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Getnet Client Secret.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'client_id'
            ),
            'seller_id' => array(
                'title' => esc_attr__('Getnet Seller ID', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'text',
                'description' => esc_attr__('Required only for the Global API. It is your merchant identifier, sent as the x-seller-id header on payment requests.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => '',
                'block_title' => esc_attr__('Seller ID', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Merchant identifier for the Global API.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Getnet Seller ID (required for the Global API).', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'client_secret'
            ),
            'additional_resources' => array(
                'title' => esc_attr__('Additional Resources', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'pix_expiration_minutes' => array(
                'title'             => esc_attr__('Expiration option', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'number',
                'description'       => esc_attr__('Set the expiration time for Pix payment.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 1440, // 24 hours in minutes
                'desc_tip'          => true,
                'custom_attributes' => array(
                    'min' => 1
                ),
                'block_title'       => esc_attr__('Pix Expiration Time (minutes)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Set how long Pix payment is valid.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Expiration time for Pix payment in minutes. For example, 1440 minutes is equivalent to 1 day (24 hours). Adjust this value according to your business needs.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'generate_pix_after_expiration' => array(
                'title' => esc_attr__('Generate Pix After Expiration', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable to generate a new Pix payment when the order status changes from cancelled or failed back to pending.', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to automatically generate a new Pix payment if the order returns to pending after being cancelled or failed.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'no',
                'block_title' => esc_attr__('Generate Pix After Expiration', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Automatically generate Pix for returned orders.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Generate a new Pix payment if the order returns to pending.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'pix_expiration_minutes',
            ),
            'generate_pix_button' => array(
                'title' => esc_attr__('Enable Pix Button on Checkout', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Show Pix payment button during checkout', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Enable this option to display the Pix payment button on the checkout page for customers.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'yes',
                'block_title' => esc_attr__('Pix Button on Checkout', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Show Pix payment button for customers.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Show Pix payment button on the checkout page.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'hidde_paid_pix_statuses' => array(
                'title' => esc_attr__('Hide Pix by order status', 'payment-gateway-pix-for-woocommerce'),
                'label' => esc_attr__('Select which order statuses hide the Pix QRCode', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'multiselect',
                'class' => 'wc-enhanced-select',
                'options' => wc_get_order_statuses(),
                'desc_tip'    => true,
                'description' => esc_attr__('Select the order statuses where the Pix QR Code should be hidden on the My Account page.', 'payment-gateway-pix-for-woocommerce'),
                'default' => ('yes' === $old_hidde)
                    ? array('wc-processing', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft')
                    : array(),
                'block_title' => esc_attr__('Hide Pix QRCode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Hide Pix QRCode for selected order statuses.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Hide Pix QRCode for customers with selected order statuses.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'pix_display_position' => array(
                'title' => esc_attr__('PIX Display Position', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'select',
                'description' => esc_attr__('Choose where to display the PIX QR Code on order details page.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'default' => 'before',
                'options' => array(
                    'before' => esc_attr__('Before Order Table', 'payment-gateway-pix-for-woocommerce'),
                    'after' => esc_attr__('After Order Table', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title' => esc_attr__('PIX Position', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Control where PIX appears on order page.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Select position for PIX display on customer order details.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'payment_confirmed' => array(
                'title' => esc_attr__('Payment confirmed', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'auto_refresh_on_payment' => array(
                'title' => esc_attr__('Refresh page', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('When payment is confirmed, automatically refresh the page.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 'no',
                'block_title' => esc_attr__('Refresh page', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Configure options for when payment is confirmed.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('When payment is confirmed, the checkout page will refresh to update with the payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'auto_refresh_delay' => array(
                'title' => esc_attr__('Refresh delay (seconds)', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'number',
                'description' => esc_attr__('Number of seconds to wait before refreshing the page after payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
                'default' => 0,
                'custom_attributes' => array(
                    'min' => 0,
                    'readonly' => 'readonly',
                ),
                'block_title' => esc_attr__('Refresh delay (seconds)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Set how many seconds before page refresh.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the number of seconds to wait before the page refreshes. 0 means immediate refresh.', 'payment-gateway-pix-for-woocommerce'),
                'join' => 'auto_refresh_on_payment',
            ),
            'developer' => array(
                'title' => esc_attr__('Developer', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'debug' => array(
                'title' => esc_attr__('Debug', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enable debug logs.', 'payment-gateway-pix-for-woocommerce') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">' . __('See logs', 'payment-gateway-pix-for-woocommerce') . '</a>'),
                'description' => esc_attr__('Enable this option to log Pix payment events for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'default' =>  'no',
                'block_title' => esc_attr__('Debug Mode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'test_integration' => array(
                'title' => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'button',
                'label' => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'description' => esc_attr__('Click to test the integration after saving your settings.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip' => true,
                'block_title' => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('Test your Pix integration after saving.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Test your Pix integration after saving.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_settings' => array(
                'title' => esc_attr__('Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'notification_url' => array(
                'title' => esc_attr__('Notification URL', 'payment-gateway-pix-for-woocommerce'),
                'type' => 'text',
                'description' => esc_attr__('Copy this URL and configure it as the notification URL in your Getnet dashboard. Getnet will send payment confirmations to this endpoint and WooCommerce will update the order status automatically.', 'payment-gateway-pix-for-woocommerce'),
                'default' => $webhook_url,
                'custom_attributes' => array(
                    'readonly' => 'readonly'
                ),
                'block_title' => esc_attr__('Notification URL', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title' => esc_attr__('URL that receives Getnet payment notifications.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('This URL receives automatic payment confirmations from Getnet. Configure it manually in the Getnet dashboard.', 'payment-gateway-pix-for-woocommerce'),
            ),
        );
    }

    public function payment_fields()
    {
        $settings = LknPaymentPixForWoocommercePixGetnetEndpoint::get_settings();
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixGetnet.php',
            array(
                'generate_pix_button' => $generate_pix_button,
                'description' => $this->get_option('description'),
            ),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    final public function get_logger()
    {
        if (class_exists('WC_Logger')) {
            return new WC_Logger();
        } else {
            global $woocommerce;
            return $woocommerce->logger();
        }
    }

    public function process_payment($orderId)
    {
        $order = wc_get_order($orderId);

        try {
            $settings = LknPaymentPixForWoocommercePixGetnetEndpoint::get_settings();

            $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
            $flavor = LknPaymentPixForWoocommercePixGetnetEndpoint::get_api_flavor($settings);
            $base_url = LknPaymentPixForWoocommercePixGetnetEndpoint::get_base_url($environment, $flavor);

            $client_id = isset($settings['client_id']) ? $settings['client_id'] : '';
            $client_secret = isset($settings['client_secret']) ? $settings['client_secret'] : '';

            if (empty($client_id) || empty($client_secret)) {
                throw new Exception(__('Client ID or Client Secret not configured.', 'payment-gateway-pix-for-woocommerce'));
            }

            $extra_data = array(
                'expiration' => isset($settings['pix_expiration_minutes'])
                    ? intval($settings['pix_expiration_minutes']) * 60
                    : 1440 * 60,
                'flavor'    => $flavor,
                'seller_id' => isset($settings['seller_id']) ? $settings['seller_id'] : '',
                // Reuse the stored key on retries to avoid duplicate charges.
                'idempotency_key' => (string) $order->get_meta('_getnet_idempotency_key'),
            );

            // 1. Get auth token.
            $auth_result = LknPaymentPixForWoocommercePixGetnetEndpoint::get_getnet_auth_token($client_id, $client_secret, $base_url, $flavor);
            if (!empty($auth_result['error'])) {
                throw new Exception($auth_result['error']);
            }

            // 2. Create the Pix charge.
            $pix_result = LknPaymentPixForWoocommercePixGetnetEndpoint::create_pix_charge(
                $auth_result['authorization'],
                $base_url,
                $order,
                $extra_data
            );

            if (!empty($pix_result['error'])) {
                throw new Exception($pix_result['error']);
            }

            $order->update_meta_data('_generate_pix_after_expiration', isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no');
            $order->save();

            $order->update_status('pending', __('Awaiting PIX payment', 'payment-gateway-pix-for-woocommerce'));

            $order->add_order_note(
                sprintf(
                    /* translators: %1$s: gateway ID, %2$s: success message, %3$s: payment id label, %4$s: payment id, %5$s: amount label, %6$s: formatted price */
                    '[%s] %s - %s: %s - %s: %s',
                    $this->id,
                    __('PIX created successfully', 'payment-gateway-pix-for-woocommerce'),
                    __('Payment ID', 'payment-gateway-pix-for-woocommerce'),
                    $pix_result['payment_id'],
                    __('Amount', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($order->get_total())
                )
            );

            LknPaymentPixForWoocommercePixGetnetEndpoint::schedule_getnet_pix_check($orderId);

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order)
            );
        } catch (Exception $e) {
            $this->add_error($e->getMessage());
            return array(
                'result'   => 'fail',
                'redirect' => ''
            );
        }
    }

    public function add_error($message)
    {
        global $woocommerce;

        $title = '<strong>' . esc_html($this->title) . ':</strong> ';

        if (function_exists('wc_add_notice')) {
            $message = wp_kses($message, array());
            throw new Exception(wp_kses_post("{$title} {$message}"));
        } else {
            $woocommerce->add_error($title . $message);
        }
    }

    public function checkoutScripts(): void
    {
        if (is_admin() || (!is_checkout() && !is_order_received_page())) {
            return;
        }

        wp_enqueue_script(
            'lkn-pix-for-woocommerce-getnet-shortcode',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixGetnetShortcode.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );
        wp_enqueue_style('lknPaymentPixForWoocommercePixGetnetCssFields', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css', array(), '1.0.0', 'all');

        wp_enqueue_style(
            'payment-pix-for-woo-getnet-pix-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixGetnet.css',
            array(),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            'all'
        );

        wp_enqueue_script(
            'payment-pix-for-woo-getnet-pix-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixGetnet.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        $api_url = get_rest_url(null, 'pixforwoo/verify_getnet_pix_status');

        $settings = LknPaymentPixForWoocommercePixGetnetEndpoint::get_settings();
        $generate_after_exp = isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no';

        if ($generate_after_exp === 'yes') {
            $expiredPaymentMsg = __('Pix expired, please refresh the page to update the payment order.', 'payment-gateway-pix-for-woocommerce');
        } else {
            $expiredPaymentMsg = __('Pix expired, please generate a new order.', 'payment-gateway-pix-for-woocommerce');
        }

        wp_localize_script(
            'payment-pix-for-woo-getnet-pix-template',
            'phpVarsPixGetnet',
            array(
                'nextVerify'        => __('Next verification in (Number of attempts:', 'payment-gateway-pix-for-woocommerce'),
                'successPayment'    => __('Payment confirmed!', 'payment-gateway-pix-for-woocommerce'),
                'pixButton'         => __('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce'),
                'copy'              => __('COPY', 'payment-gateway-pix-for-woocommerce'),
                'copied'            => __('COPIED!', 'payment-gateway-pix-for-woocommerce'),
                'shareTitle'        => __('Share PIX code', 'payment-gateway-pix-for-woocommerce'),
                'shareError'        => __('Your browser does not support sharing.', 'payment-gateway-pix-for-woocommerce'),
                'expiredPayment'    => $expiredPaymentMsg,
                'expiredPaymentDate' => __('Pix expired at:', 'payment-gateway-pix-for-woocommerce'),
                'apiUrl'            => $api_url,
                'autoRefresh'       => $this->get_option('auto_refresh_on_payment') === 'yes',
                'autoRefreshDelay'  => intval($this->get_option('auto_refresh_delay', 0)),
            )
        );
    }

    public function admin_options()
    {
        $plugin_path = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixGetnetAdminNonces',
            array(
                'save_settings' => wp_create_nonce('lkn_pix_for_woocommerce_getnet_settings_nonce'),
                'test_integration' => wp_create_nonce('pixforwoo_test_getnet_pix_charge'),
                'ajax_url' => admin_url('admin-ajax.php'),
            )
        );

        wc_get_template(
            'pixForWoocommercePaymentAdminFields.php',
            array(
                'form_fields'  => $this->form_fields,
                'method_title' => $this->get_method_title(),
                'gateway'      => $this,
                'install_nonce' => wp_create_nonce('install-plugin_invoice-payment-for-woocommerce'),
                'plugin_slug' => 'invoice-payment-for-woocommerce',
                'invoice_plugin_installed' => $invoice_plugin_installed
            ),
            '',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    public function lkn_pix_for_woocommerce_getnet_save_settings()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')], 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_getnet_settings_nonce');

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized right below.
        $settings = isset($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : [];

        if (!is_array($settings)) {
            wp_send_json_error(['message' => __('Invalid settings data', 'payment-gateway-pix-for-woocommerce')]);
        }

        foreach ($settings as $key => $value) {
            if (is_string($value)) {
                $settings[$key] = sanitize_text_field($value);
            } elseif (is_array($value)) {
                $settings[$key] = map_deep($value, 'sanitize_text_field');
            }
        }

        if (isset($settings['pix_expiration_minutes'])) {
            $settings['pix_expiration_minutes'] = max(1, intval($settings['pix_expiration_minutes']));
        }

        update_option(LknPaymentPixForWoocommercePixGetnetEndpoint::SETTINGS_OPTION, $settings);

        wp_send_json_success(['message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')]);
    }

    public function pixforwoo_test_getnet_pix_charge()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        $nonce = isset($_POST['pixforwoo_nonce']) ? sanitize_text_field(wp_unslash($_POST['pixforwoo_nonce'])) : '';
        if (
            empty($nonce) ||
            !wp_verify_nonce($nonce, 'pixforwoo_test_getnet_pix_charge')
        ) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Invalid nonce. Please reload the page and try again.', 'payment-gateway-pix-for-woocommerce')
            ]);
            wp_die();
        }

        $client_id = isset($_POST['client_id']) ? sanitize_text_field(wp_unslash($_POST['client_id'])) : '';
        $client_secret = isset($_POST['client_secret']) ? sanitize_text_field(wp_unslash($_POST['client_secret'])) : '';
        $environment = isset($_POST['environment']) ? sanitize_text_field(wp_unslash($_POST['environment'])) : 'sandbox';
        $seller_id = isset($_POST['seller_id']) ? sanitize_text_field(wp_unslash($_POST['seller_id'])) : '';
        $api_flavor = isset($_POST['api_flavor']) ? sanitize_text_field(wp_unslash($_POST['api_flavor'])) : 'legacy';

        if (empty($client_id) || empty($client_secret)) {
            wp_send_json_error([
                'status' => 'error',
                'message' => __('Missing required parameters: client_id or client_secret.', 'payment-gateway-pix-for-woocommerce')
            ]);
        }

        $result = LknPaymentPixForWoocommercePixGetnetEndpoint::generate_getnet_pix_qrcode_stub(
            $client_id,
            $client_secret,
            $environment,
            $api_flavor,
            $seller_id
        );

        if ($result['status'] === 'success') {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Replace the raw gateway id with the gateway name in order notes.
     *
     * @param array $note_data
     * @param array $args
     * @return array
     */
    public function add_gateway_name_to_notes($note_data, $args)
    {
        if (isset($args['order_id'])) {
            $order = wc_get_order($args['order_id']);

            if ($order && $order->get_payment_method() === $this->id) {
                $pattern = '/\[' . preg_quote($this->id, '/') . '\]\s*/';
                if (preg_match($pattern, $note_data['comment_content'])) {
                    $note_data['comment_content'] = preg_replace($pattern, '', $note_data['comment_content']);

                    if (strpos($note_data['comment_content'], 'PIX Getnet' . ' — ') === false) {
                        $note_data['comment_content'] = 'PIX Getnet' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }
        return $note_data;
    }
}
