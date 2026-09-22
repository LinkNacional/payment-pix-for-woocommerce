<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

if (! defined('ABSPATH')) {
    exit;
}

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

/**
 * Asaas Pix payment gateway.
 *
 * Modeled on the C6 gateway: manual/automatic confirmation of Pix payments
 * through the Asaas API, with QR code generation, webhook and cron polling.
 */
class LknPaymentPixForWoocommercePixAsaas extends WC_Payment_Gateway
{
    /**
     * @var WC_Logger|null
     */
    public $log;

    /**
     * @var string
     */
    public $debug;

    public function __construct()
    {
        $this->id                 = 'lkn_asaas_pix_for_woocommerce';
        $this->icon               = apply_filters('payment_pix_for_woocommerce_icon_url', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/wordpress_assets/_icon.svg', $this->id);
        $this->title              = $this->get_option('title', 'Pix Asaas');
        $this->has_fields         = true;
        $this->method_title       = esc_attr__('Pay with Pix Asaas', 'payment-gateway-pix-for-woocommerce');
        $this->method_description = esc_attr__('Enable automatic payment confirmation through an Asaas account.', 'payment-gateway-pix-for-woocommerce');

        $this->supports = array(
            'products',
            'refunds',
        );

        $this->init_form_fields();
        $this->init_settings();

        $this->log   = $this->get_logger();
        $this->debug = $this->get_option('debug');

        // Replace the gateway id with the title in the order notes.
        add_filter('woocommerce_new_order_note_data', array($this, 'add_gateway_name_to_notes'), 10, 2);
    }

    /**
     * Make sure a stable webhook auth token exists (Asaas requires 32-255 chars).
     *
     * @return void
     */
    private function ensure_webhook_token()
    {
        $token = $this->get_option('webhook_auth_token');
        if (empty($token)) {
            $token = wp_generate_password(48, false, false);
            $this->update_option('webhook_auth_token', $token);
        }
    }

    /**
     * Display the Pix block before the order table when configured.
     *
     * @param int $order_id WooCommerce order id.
     * @return void
     */
    public function showPixBefore($order_id)
    {
        if ('before' === $this->get_option('pix_display_position', 'before')) {
            $this->displayPix($order_id);
        }
    }

    /**
     * Display the Pix block after the order table when configured.
     *
     * @param int $order_id WooCommerce order id.
     * @return void
     */
    public function showPixAfter($order_id)
    {
        if ('after' === $this->get_option('pix_display_position', 'before')) {
            $this->displayPix($order_id);
        }
    }

    /**
     * Render the Pix QR code block on the order details page.
     *
     * @param int $order_id WooCommerce order id.
     * @return void
     */
    private function displayPix($order_id)
    {
        $order = wc_get_order($order_id);

        if (! $order || 'lkn_asaas_pix_for_woocommerce' !== $order->get_payment_method()) {
            return;
        }

        $settings      = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
        $created_stamp = $order->get_meta('_asaas_pix_created');
        $created_date  = ! empty($created_stamp) ? date_i18n('d/m/Y H:i:s', intval($created_stamp)) : '';

        $expiration_stamp = $order->get_meta('_asaas_pix_expiration');
        $expiration_date  = ! empty($expiration_stamp) ? date_i18n('d/m/Y H:i:s', intval($expiration_stamp)) : '';

        $generate_after_exp = isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no';
        $now                = time();

        if (
            'yes' === $generate_after_exp &&
            in_array($order->get_status(), array('cancelled', 'failed'), true) &&
            ! empty($expiration_stamp) &&
            $now > intval($expiration_stamp)
        ) {
            $order->update_status('pending', __('Awaiting payment - PIX regenerated after expiration.', 'payment-gateway-pix-for-woocommerce'));
            $order->add_order_note('[' . $this->id . '] ' . __('Order returned to pending payment and new Pix generated after expiration.', 'payment-gateway-pix-for-woocommerce'));

            $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
            $base_url    = LknPaymentPixForWoocommercePixAsaasEndpoint::get_base_url($environment);
            $api_key     = LknPaymentPixForWoocommercePixAsaasEndpoint::get_api_key($settings);

            $extra_data = array(
                'cpf_cnpj_type'  => $order->get_meta('_cpf_cnpj_type'),
                'cpf_cnpj_value' => $order->get_meta('_cpf_cnpj_value'),
                'expiration'     => isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) * 60 : 1440 * 60,
            );

            $pix_result = LknPaymentPixForWoocommercePixAsaasEndpoint::create_pix_charge($base_url, $api_key, $order, $extra_data);

            if (! empty($pix_result['error'])) {
                $order->add_order_note('[' . $this->id . '] ' . __('Error generating new Pix: ', 'payment-gateway-pix-for-woocommerce') . $pix_result['error']);
                $order->save();
                return;
            }

            LknPaymentPixForWoocommercePixAsaasEndpoint::schedule_asaas_pix_check($order_id);

            $created_date    = date_i18n('d/m/Y H:i:s', time());
            $expiration_date = date_i18n('d/m/Y H:i:s', intval($order->get_meta('_asaas_pix_expiration')));
        }

        // Do not display the QR code for the configured hidden statuses. This
        // runs after the regeneration block so that feature still works.
        if (LknPaymentPixForWoocommerceHelper::shouldHidePix($order, $this->get_option('hidde_paid_pix_statuses', array()))) {
            return;
        }

        wc_get_template(
            'pixForWoocommercePaymentQRCodePixAsaas.php',
            array(
                'pixCodeBase64'     => $order->get_meta('_pix_qrcode_base64'),
                'pixCodeImageUrl'   => $order->get_meta('_pix_qrcode_image_url'),
                'pixCodeEmv'        => $order->get_meta('_pix_qrcode_emv'),
                'currencyTxt'       => wc_price($order->get_total()),
                'dueDateMsg'        => $created_date,
                'expirationPixDate' => $expiration_date,
                'donationId'        => $order->get_id(),
            ),
            'woocommerce/payment/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    /**
     * Define the admin form fields.
     *
     * @return void
     */
    public function init_form_fields()
    {
        $this->form_fields = array(
            'title_general' => array(
                'title' => esc_attr__('General settings', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'enabled' => array(
                'title'             => esc_attr__('Enable/Disable', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'checkbox',
                'label'             => __('Enables payment with Pix', 'payment-gateway-pix-for-woocommerce'),
                'description'       => esc_attr__('Enable this option to allow customers to pay using Pix.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 'no',
                'block_title'       => esc_attr__('Enable Pix Payment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Activate or deactivate Pix for your store.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable or disable Pix payment for your store.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'title' => array(
                'title'             => esc_attr__('Title', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'text',
                'description'       => __('This field controls the title which the user sees during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => __('Pay with Pix Asaas', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'block_title'       => esc_attr__('Checkout Title', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Displayed to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the title for Pix payment on checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'description' => array(
                'title'             => esc_attr__('Description', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'textarea',
                'description'       => esc_attr__('Enter the description that will be shown to the user during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => esc_attr__('Pay for your purchase with Pix using Asaas.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'block_title'       => esc_attr__('Checkout Description', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Description shown to customers during checkout.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'environment' => array(
                'title'             => esc_attr__('Environment', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'select',
                'description'       => esc_attr__('Select the environment for Pix integration.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'default'           => 'production',
                'options'           => array(
                    'sandbox'    => esc_attr__('Sandbox', 'payment-gateway-pix-for-woocommerce'),
                    'production' => esc_attr__('Production', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title'       => esc_attr__('Environment', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Choose between test or production environment.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Select the environment for Pix API requests.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'api_key' => array(
                'title'             => esc_attr__('Asaas API Key', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'password',
                'custom_attributes' => array(
                    'required' => 'required',
                ),
                'description'       => esc_attr__('Enter your Asaas API Key.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'default'           => '',
                'block_title'       => esc_attr__('API Key', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Provided by Asaas for API access.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Your Asaas API Key (found in Asaas > Integrations > API Key).', 'payment-gateway-pix-for-woocommerce'),
            ),
            'additional_resources' => array(
                'title' => esc_attr__('Additional Resources', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'pix_expiration_minutes' => array(
                'title'             => esc_attr__('Expiration option', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'number',
                'description'       => esc_attr__('Set the expiration time for Pix payment.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 1440,
                'desc_tip'          => true,
                'custom_attributes' => array(
                    'min' => 1,
                ),
                'block_title'       => esc_attr__('Pix Expiration Time (minutes)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Set how long Pix payment is valid.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Expiration time for Pix payment in minutes. For example, 1440 minutes is equivalent to 1 day (24 hours).', 'payment-gateway-pix-for-woocommerce'),
            ),
            'generate_pix_after_expiration' => array(
                'title'             => esc_attr__('Generate Pix After Expiration', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'checkbox',
                'label'             => esc_attr__('Enable to generate a new Pix payment when the order status changes from cancelled or failed back to pending.', 'payment-gateway-pix-for-woocommerce'),
                'description'       => esc_attr__('Enable this option to automatically generate a new Pix payment if the order returns to pending after being cancelled or failed.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'default'           => 'no',
                'block_title'       => esc_attr__('Generate Pix After Expiration', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Automatically generate Pix for returned orders.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Generate a new Pix payment if the order returns to pending.', 'payment-gateway-pix-for-woocommerce'),
                'join'              => 'pix_expiration_minutes',
            ),
            'generate_pix_button' => array(
                'title'             => esc_attr__('Enable Pix Button on Checkout', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'checkbox',
                'label'             => esc_attr__('Show Pix payment button during checkout', 'payment-gateway-pix-for-woocommerce'),
                'description'       => esc_attr__('Enable this option to display the Pix payment button on the checkout page for customers.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'default'           => 'yes',
                'block_title'       => esc_attr__('Pix Button on Checkout', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Show Pix payment button for customers.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Show Pix payment button on the checkout page.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'hidde_paid_pix_statuses' => array(
                'title'             => esc_attr__('Hide Pix by order status', 'payment-gateway-pix-for-woocommerce'),
                'label'             => esc_attr__('Select which order statuses hide the Pix QRCode', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'multiselect',
                'class'             => 'wc-enhanced-select',
                'options'           => wc_get_order_statuses(),
                'desc_tip'          => true,
                'description'       => esc_attr__('Select the order statuses where the Pix QR Code should be hidden on the My Account page.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => array('wc-processing', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft'),
                'block_title'       => esc_attr__('Hide Pix QRCode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Hide Pix QRCode for selected order statuses.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Hide Pix QRCode for customers with selected order statuses.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'pix_display_position' => array(
                'title'             => esc_attr__('PIX Display Position', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'select',
                'description'       => esc_attr__('Choose where to display the PIX QR Code on order details page.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'default'           => 'before',
                'options'           => array(
                    'before' => esc_attr__('Before Order Table', 'payment-gateway-pix-for-woocommerce'),
                    'after'  => esc_attr__('After Order Table', 'payment-gateway-pix-for-woocommerce'),
                ),
                'block_title'       => esc_attr__('PIX Position', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Control where PIX appears on order page.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Select position for PIX display on customer order details.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'payment_confirmed' => array(
                'title' => esc_attr__('Payment confirmed', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'auto_refresh_on_payment' => array(
                'title'             => esc_attr__('Refresh page', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'checkbox',
                'label'             => esc_attr__('Enable', 'payment-gateway-pix-for-woocommerce'),
                'description'       => esc_attr__('When payment is confirmed, automatically refresh the page.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 'no',
                'block_title'       => esc_attr__('Refresh page', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Configure options for when payment is confirmed.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('When payment is confirmed, the checkout page will refresh to update with the payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'auto_refresh_delay' => array(
                'title'             => esc_attr__('Refresh delay (seconds)', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'number',
                'description'       => esc_attr__('Number of seconds to wait before refreshing the page after payment confirmation.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 0,
                'custom_attributes' => array(
                    'min'      => 0,
                    'readonly' => 'readonly',
                ),
                'block_title'       => esc_attr__('Refresh delay (seconds)', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Set how many seconds before page refresh.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Set the number of seconds to wait before the page refreshes. 0 means immediate refresh.', 'payment-gateway-pix-for-woocommerce'),
                'join'              => 'auto_refresh_on_payment',
            ),
            'developer' => array(
                'title' => esc_attr__('Developer', 'payment-gateway-pix-for-woocommerce'),
                'type'  => 'title',
            ),
            'debug' => array(
                'title'             => esc_attr__('Debug', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'checkbox',
                'label'             => esc_attr__('Enable debug logs.', 'payment-gateway-pix-for-woocommerce') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">' . __('See logs', 'payment-gateway-pix-for-woocommerce') . '</a>'),
                'description'       => esc_attr__('Enable this option to log Pix payment events for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => 'no',
                'block_title'       => esc_attr__('Debug Mode', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Enable debug logs for troubleshooting.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'test_integration' => array(
                'title'             => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'button',
                'label'             => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'description'       => esc_attr__('Click to test the integration after saving your settings.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'block_title'       => esc_attr__('Test Integration', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Test your Pix integration after saving.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Test your Pix integration after saving.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_settings' => array(
                'title'       => esc_attr__('Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'        => 'title',
                'description' => esc_attr__('Set up your webhook to automatically update WooCommerce order statuses when Pix payments are confirmed by Asaas.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_url' => array(
                'title'             => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'text',
                'description'       => esc_attr__('Asaas will send instant payment notifications to this endpoint. You do not need to edit this manually.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => LknPaymentPixForWoocommercePixAsaasEndpoint::get_webhook_url(),
                'custom_attributes' => array(
                    'readonly' => 'readonly',
                ),
                'block_title'       => esc_attr__('Webhook URL', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('URL where Asaas sends payment notifications.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('This URL receives automatic payment confirmations from Asaas.', 'payment-gateway-pix-for-woocommerce'),
            ),
            'webhook_auth_token' => array(
                'title'             => esc_attr__('Webhook Token', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'text',
                'description'       => esc_attr__('Token sent by Asaas in the asaas-access-token header to validate the webhook. Generated automatically.', 'payment-gateway-pix-for-woocommerce'),
                'default'           => '',
                'custom_attributes' => array(
                    'readonly' => 'readonly',
                ),
                'block_title'       => esc_attr__('Webhook Token', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Used to validate incoming Asaas notifications.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Generated automatically. Used to validate the origin of the notifications.', 'payment-gateway-pix-for-woocommerce'),
                'join'              => 'webhook_url',
            ),
            'register_webhook' => array(
                'title'             => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'type'              => 'button',
                'label'             => $this->get_webhook_button_label(),
                'description'       => esc_attr__('Important: Please save your API Key before registering. Click to automatically link this webhook with Asaas.', 'payment-gateway-pix-for-woocommerce'),
                'desc_tip'          => true,
                'block_title'       => esc_attr__('Register Webhook', 'payment-gateway-pix-for-woocommerce'),
                'block_sub_title'   => esc_attr__('Sync webhook with Asaas.', 'payment-gateway-pix-for-woocommerce'),
                'input_description' => esc_attr__('Registers the URL above with the Asaas API to enable automatic order updates.', 'payment-gateway-pix-for-woocommerce'),
                'custom_attributes' => $this->get_webhook_button_attributes(),
                'join'              => 'webhook_url',
            ),
        );
    }

    /**
     * Render the checkout payment fields.
     *
     * @return void
     */
    public function payment_fields()
    {
        $settings            = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
        $generate_pix_button = isset($settings['generate_pix_button']) ? $settings['generate_pix_button'] : 'no';

        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixAsaas.php',
            array(
                'generate_pix_button' => $generate_pix_button,
                'description'         => $this->get_option('description'),
            ),
            'woocommerce/pix/',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    /**
     * Get the WooCommerce logger.
     *
     * @return WC_Logger
     */
    final public function get_logger()
    {
        if (class_exists('WC_Logger')) {
            return new WC_Logger();
        }

        global $woocommerce;
        return $woocommerce->logger();
    }

    /**
     * Process the payment and generate the Pix charge.
     *
     * @param int $order_id WooCommerce order id.
     * @return array
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        try {
            if (! $order) {
                throw new Exception(__('Order not found.', 'payment-gateway-pix-for-woocommerce'));
            }

            $settings    = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
            $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
            $base_url    = LknPaymentPixForWoocommercePixAsaasEndpoint::get_base_url($environment);
            $api_key     = LknPaymentPixForWoocommercePixAsaasEndpoint::get_api_key($settings);

            if (empty($api_key)) {
                throw new Exception(__('Asaas API Key not configured.', 'payment-gateway-pix-for-woocommerce'));
            }

            $cpf_cnpj     = isset($_POST['pix_for_woocommerce_cpf_cnpj']) ? sanitize_text_field(wp_unslash($_POST['pix_for_woocommerce_cpf_cnpj'])) : '';
            $cpf_cnpj_data = $this->validateCpfCnpjType($cpf_cnpj);

            if (! $cpf_cnpj_data['valid']) {
                throw new Exception(__('Please enter a valid CPF or CNPJ.', 'payment-gateway-pix-for-woocommerce'));
            }

            $order->update_meta_data('_cpf_cnpj_type', $cpf_cnpj_data['type']);
            $order->update_meta_data('_cpf_cnpj_value', $cpf_cnpj_data['value']);

            $extra_data = array(
                'cpf_cnpj_type'  => $cpf_cnpj_data['type'],
                'cpf_cnpj_value' => $cpf_cnpj_data['value'],
                'expiration'     => isset($settings['pix_expiration_minutes']) ? intval($settings['pix_expiration_minutes']) * 60 : 1440 * 60,
            );

            $pix_result = LknPaymentPixForWoocommercePixAsaasEndpoint::create_pix_charge($base_url, $api_key, $order, $extra_data);

            if (! empty($pix_result['error'])) {
                throw new Exception($pix_result['error']);
            }

            $order->update_meta_data('_generate_pix_after_expiration', isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no');
            $order->save();

            $order->update_status('pending', __('Awaiting PIX payment', 'payment-gateway-pix-for-woocommerce'));

            $order->add_order_note(
                sprintf(
                    /* translators: %1$s: gateway ID, %2$s: success message, %3$s: label, %4$s: payment ID, %5$s: label, %6$s: formatted price */
                    '[%s] %s - %s: %s - %s: %s',
                    $this->id,
                    __('PIX created successfully', 'payment-gateway-pix-for-woocommerce'),
                    __('Payment ID', 'payment-gateway-pix-for-woocommerce'),
                    $pix_result['id'],
                    __('Amount', 'payment-gateway-pix-for-woocommerce'),
                    wc_price($order->get_total())
                )
            );

            LknPaymentPixForWoocommercePixAsaasEndpoint::schedule_asaas_pix_check($order_id);

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order),
            );
        } catch (Exception $e) {
            $this->add_error($e->getMessage());
            return array(
                'result'   => 'fail',
                'redirect' => '',
            );
        }
    }

    /**
     * Map a numeric character to its CPF/CNPJ value (supports alphanumeric CNPJ).
     *
     * @param string $char Character.
     * @return int
     */
    private function charToCpfCnpjValue($char)
    {
        return ord(strtoupper($char)) - 48;
    }

    /**
     * Validate a CPF or CNPJ (numeric or alphanumeric).
     *
     * @param string $cpf_cnpj Document.
     * @return bool
     */
    public function validateCpfCnpj($cpf_cnpj)
    {
        $cpf_cnpj = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($cpf_cnpj));

        if (11 === strlen($cpf_cnpj)) {
            if (! ctype_digit($cpf_cnpj)) {
                return false;
            }
            if (preg_match('/(\d)\1{10}/', $cpf_cnpj)) {
                return false;
            }

            $sum = 0;
            for ($i = 0; $i < 9; $i++) {
                $sum += intval($cpf_cnpj[$i]) * (10 - $i);
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $sum += intval($cpf_cnpj[$i]) * (11 - $i);
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            return ($cpf_cnpj[9] == $digit1 && $cpf_cnpj[10] == $digit2);
        }

        if (14 === strlen($cpf_cnpj)) {
            $is_alphanumeric = ! ctype_digit($cpf_cnpj);
            if (! $is_alphanumeric && preg_match('/(\d)\1{13}/', $cpf_cnpj)) {
                return false;
            }

            if (! ctype_digit($cpf_cnpj[12]) || ! ctype_digit($cpf_cnpj[13])) {
                return false;
            }

            $sum     = 0;
            $weights = array(5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
            for ($i = 0; $i < 12; $i++) {
                $sum += $this->charToCpfCnpjValue($cpf_cnpj[$i]) * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            $sum     = 0;
            $weights = array(6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
            for ($i = 0; $i < 13; $i++) {
                $sum += $this->charToCpfCnpjValue($cpf_cnpj[$i]) * $weights[$i];
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            return ($cpf_cnpj[12] == $digit1 && $cpf_cnpj[13] == $digit2);
        }

        return false;
    }

    /**
     * Validate a CPF/CNPJ and return its type.
     *
     * @param string $cpf_cnpj Document.
     * @return array{valid: bool, type: string|null, value: string}
     */
    public function validateCpfCnpjType($cpf_cnpj)
    {
        $cpf_cnpj = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($cpf_cnpj));

        if (11 === strlen($cpf_cnpj)) {
            $valid = $this->validateCpfCnpj($cpf_cnpj);
            return array('valid' => $valid, 'type' => $valid ? 'cpf' : null, 'value' => $cpf_cnpj);
        }

        if (14 === strlen($cpf_cnpj)) {
            $valid = $this->validateCpfCnpj($cpf_cnpj);
            return array('valid' => $valid, 'type' => $valid ? 'cnpj' : null, 'value' => $cpf_cnpj);
        }

        return array('valid' => false, 'type' => null, 'value' => $cpf_cnpj);
    }

    /**
     * Add an error notice during checkout.
     *
     * @param string $message Error message.
     * @return void
     * @throws Exception
     */
    public function add_error($message)
    {
        global $woocommerce;

        $title = '<strong>' . esc_html($this->title) . ':</strong> ';

        if (function_exists('wc_add_notice')) {
            $message = wp_kses($message, array());
            throw new Exception(wp_kses_post("{$title} {$message}"));
        }

        $woocommerce->add_error($title . $message);
    }

    /**
     * Enqueue the checkout and order-received assets.
     *
     * @return void
     */
    public function checkoutScripts(): void
    {
        if (is_admin() || (! is_checkout() && ! is_order_received_page())) {
            return;
        }

        wp_enqueue_script(
            'lkn-pix-for-woocommerce-asaas-shortcode',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixAsaasShortcode.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_script(
            'lkn-pix-for-woocommerce-asaas-external-fields',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceAsaasExternalFields.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        wp_enqueue_style(
            'lknPaymentPixForWoocommercePixAsaasCssFields',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePaymentFields.css',
            array(),
            '1.0.0',
            'all'
        );

        wp_enqueue_style(
            'payment-pix-for-woo-pix-asaas-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixAsaas.css',
            array(),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            'all'
        );

        wp_enqueue_script(
            'payment-pix-for-woo-pix-asaas-template',
            PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixAsaas.js',
            array('jquery'),
            PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            true
        );

        $api_url = get_rest_url(null, 'pixforwoo/verify_asaas_pix_status');

        $settings           = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
        $generate_after_exp = isset($settings['generate_pix_after_expiration']) ? $settings['generate_pix_after_expiration'] : 'no';

        if ('yes' === $generate_after_exp) {
            $expired_message = __('Pix expired, please refresh the page to update the payment order.', 'payment-gateway-pix-for-woocommerce');
        } else {
            $expired_message = __('Pix expired, please generate a new order.', 'payment-gateway-pix-for-woocommerce');
        }

        wp_localize_script(
            'payment-pix-for-woo-pix-asaas-template',
            'phpVarsPixAsaas',
            array(
                'nextVerify'         => __('Next verification in (Number of attempts:', 'payment-gateway-pix-for-woocommerce'),
                'successPayment'     => __('Payment confirmed!', 'payment-gateway-pix-for-woocommerce'),
                'pixButton'          => __('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce'),
                'copy'               => __('COPY', 'payment-gateway-pix-for-woocommerce'),
                'copied'             => __('COPIED!', 'payment-gateway-pix-for-woocommerce'),
                'shareTitle'         => __('Share PIX code', 'payment-gateway-pix-for-woocommerce'),
                'shareError'         => __('Your browser does not support sharing.', 'payment-gateway-pix-for-woocommerce'),
                'expiredPayment'     => $expired_message,
                'expiredPaymentDate' => __('Pix expired at:', 'payment-gateway-pix-for-woocommerce'),
                'apiUrl'             => $api_url,
                'autoRefresh'        => 'yes' === $this->get_option('auto_refresh_on_payment'),
                'autoRefreshDelay'   => intval($this->get_option('auto_refresh_delay', 0)),
            )
        );
    }

    /**
     * Render the gateway admin options page.
     *
     * @return void
     */
    public function admin_options()
    {
        $this->ensure_webhook_token();

        $plugin_path             = 'invoice-payment-for-woocommerce/wc-invoice-payment.php';
        $invoice_plugin_installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin_path);

        wp_localize_script(
            'payment-pix-for-woo-admin-gateway-save-fields',
            'pixAsaasAdminNonces',
            array(
                'save_settings'    => wp_create_nonce('lkn_pix_for_woocommerce_asaas_settings_nonce'),
                'test_integration' => wp_create_nonce('pixforwoo_test_asaas_pix_charge'),
                'register_webhook' => wp_create_nonce('pixforwoo_register_asaas_webhook'),
                'ajax_url'         => admin_url('admin-ajax.php'),
                'webhook_status'   => $this->get_webhook_registration_status(),
            )
        );

        wc_get_template(
            'pixForWoocommercePaymentAdminFields.php',
            array(
                'form_fields'              => $this->form_fields,
                'method_title'             => $this->get_method_title(),
                'gateway'                  => $this,
                'install_nonce'            => wp_create_nonce('install-plugin_invoice-payment-for-woocommerce'),
                'plugin_slug'              => 'invoice-payment-for-woocommerce',
                'invoice_plugin_installed' => $invoice_plugin_installed,
            ),
            '',
            plugin_dir_path(__FILE__) . 'templates/'
        );
    }

    /**
     * AJAX handler: persist the gateway settings.
     *
     * @return void
     */
    public function lkn_pix_for_woocommerce_asaas_save_settings()
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')), 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_asaas_settings_nonce');

        // The settings payload is JSON-encoded and sanitized right below.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $settings = isset($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : array();

        if (! is_array($settings)) {
            wp_send_json_error(array('message' => __('Invalid settings data', 'payment-gateway-pix-for-woocommerce')));
        }

        $old_settings = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());

        $sanitized = array();
        foreach ($settings as $key => $value) {
            $key = sanitize_text_field($key);
            if (is_string($value)) {
                $sanitized[$key] = sanitize_text_field($value);
            } elseif (is_array($value)) {
                $sanitized[$key] = map_deep($value, 'sanitize_text_field');
            }
        }

        if (isset($sanitized['pix_expiration_minutes'])) {
            $sanitized['pix_expiration_minutes'] = max(1, intval($sanitized['pix_expiration_minutes']));
        }

        // Preserve a stable webhook token if the field came empty.
        if (empty($sanitized['webhook_auth_token']) && ! empty($old_settings['webhook_auth_token'])) {
            $sanitized['webhook_auth_token'] = $old_settings['webhook_auth_token'];
        } elseif (empty($sanitized['webhook_auth_token'])) {
            $sanitized['webhook_auth_token'] = wp_generate_password(48, false, false);
        }

        update_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', $sanitized);

        wp_send_json_success(array('message' => __('Settings saved successfully!', 'payment-gateway-pix-for-woocommerce')));
    }

    /**
     * AJAX handler: run a sandbox Pix charge to test the credentials.
     *
     * @return void
     */
    public function pixforwoo_test_asaas_pix_charge()
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_send_json_error(array(
                'status'  => 'error',
                'message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce'),
            ));
        }

        $nonce = isset($_POST['pixforwoo_nonce']) ? sanitize_text_field(wp_unslash($_POST['pixforwoo_nonce'])) : '';
        if (empty($nonce) || ! wp_verify_nonce($nonce, 'pixforwoo_test_asaas_pix_charge')) {
            wp_send_json_error(array(
                'status'  => 'error',
                'message' => __('Invalid nonce. Please reload the page and try again.', 'payment-gateway-pix-for-woocommerce'),
            ));
        }

        $api_key     = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
        $environment = isset($_POST['environment']) ? sanitize_text_field(wp_unslash($_POST['environment'])) : 'sandbox';

        if (empty($api_key)) {
            wp_send_json_error(array(
                'status'  => 'error',
                'message' => __('Missing required parameter: API Key.', 'payment-gateway-pix-for-woocommerce'),
            ));
        }

        $base_url = LknPaymentPixForWoocommercePixAsaasEndpoint::get_base_url($environment);

        // Create a throwaway customer + charge to validate the credentials.
        $customer = array(
            'name'        => 'WooCommerce Pix Test',
            'cpfCnpj'     => '24971563792',
            'email'       => get_option('admin_email'),
        );

        $created_customer = $this->asaas_test_request('POST', $base_url, $api_key, '/customers', $customer);
        if (empty($created_customer['id'])) {
            wp_send_json_error(array('status' => 'error', 'message' => $created_customer['error']));
        }

        $due_date = wp_date('Y-m-d', time() + DAY_IN_SECONDS, wp_timezone());
        $payment  = $this->asaas_test_request('POST', $base_url, $api_key, '/payments', array(
            'customer'    => $created_customer['id'],
            'billingType' => 'PIX',
            'value'       => 10.00,
            'dueDate'     => $due_date,
            'description' => 'WooCommerce Pix Test',
        ));

        if (empty($payment['id'])) {
            wp_send_json_error(array('status' => 'error', 'message' => $payment['error']));
        }

        $qr = $this->asaas_test_request('GET', $base_url, $api_key, '/payments/' . $payment['id'] . '/pixQrCode');
        if (empty($qr['payload'])) {
            wp_send_json_error(array('status' => 'error', 'message' => $qr['error']));
        }

        wp_send_json_success(array(
            'status'       => 'success',
            'message'      => __('PIX successfully created!', 'payment-gateway-pix-for-woocommerce'),
            'qrcode_url'   => 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($qr['payload']),
            'payload'      => $qr['payload'],
        ));
    }

    /**
     * Small API helper used only by the "Test Integration" button.
     *
     * @param string $method   HTTP method.
     * @param string $base_url API base URL.
     * @param string $api_key  Asaas API key.
     * @param string $path     Endpoint path.
     * @param array  $body     Request body.
     * @return array
     */
    private function asaas_test_request($method, $base_url, $api_key, $path, $body = array())
    {
        $args = array(
            'method'  => $method,
            'timeout' => 30,
            'headers' => array(
                'access_token' => $api_key,
                'Content-Type' => 'application/json',
                'User-Agent'   => 'PaymentPixForWooCommerce-' . PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION,
            ),
        );

        if (0 < count($body)) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request(rtrim($base_url, '/') . $path, $args);

        if (is_wp_error($response)) {
            return array('error' => $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $data = is_array($data) ? $data : array();

        if ($code < 200 || $code >= 300) {
            $error = ! empty($data['errors'][0]['description']) ? $data['errors'][0]['description'] : __('Invalid credentials or request.', 'payment-gateway-pix-for-woocommerce');
            return array('error' => $error);
        }

        return $data;
    }

    /**
     * AJAX handler: register the webhook with Asaas.
     *
     * @return void
     */
    public function pixforwoo_register_asaas_webhook()
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_send_json_error(array(
                'status'  => 'error',
                'message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce'),
            ));
        }

        $nonce = isset($_POST['pixforwoo_nonce']) ? sanitize_text_field(wp_unslash($_POST['pixforwoo_nonce'])) : '';
        if (empty($nonce) || ! wp_verify_nonce($nonce, 'pixforwoo_register_asaas_webhook')) {
            wp_send_json_error(array(
                'status'  => 'error',
                'message' => __('Invalid nonce. Please reload the page and try again.', 'payment-gateway-pix-for-woocommerce'),
            ));
        }

        $settings    = get_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', array());
        $environment = isset($settings['environment']) ? $settings['environment'] : 'production';
        $base_url    = LknPaymentPixForWoocommercePixAsaasEndpoint::get_base_url($environment);
        $api_key     = LknPaymentPixForWoocommercePixAsaasEndpoint::get_api_key($settings);

        if (empty($api_key)) {
            wp_send_json_error(array(
                'status'  => 'error',
                'message' => __('Please save your Asaas API Key first.', 'payment-gateway-pix-for-woocommerce'),
            ));
        }

        $auth_token = ! empty($settings['webhook_auth_token']) ? $settings['webhook_auth_token'] : '';
        if (empty($auth_token)) {
            $auth_token                        = wp_generate_password(48, false, false);
            $settings['webhook_auth_token']    = $auth_token;
            update_option('woocommerce_lkn_asaas_pix_for_woocommerce_settings', $settings);
        }

        $webhook_url = LknPaymentPixForWoocommercePixAsaasEndpoint::get_webhook_url();
        $email       = get_option('admin_email');

        $result = LknPaymentPixForWoocommercePixAsaasEndpoint::register_asaas_webhook($base_url, $api_key, $webhook_url, $auth_token, $email);

        if (! $result['success']) {
            wp_send_json_error(array('status' => 'error', 'message' => $result['message']));
        }

        update_option('lkn_asaas_webhook_status', array(
            'registered'    => 'yes',
            'webhook_url'   => $webhook_url,
            'registered_at' => gmdate('Y-m-d H:i:s'),
        ));

        wp_send_json_success(array(
            'status'      => 'success',
            'message'     => $result['message'],
            'webhook_url' => $webhook_url,
        ));
    }

    /**
     * AJAX handler: return the current webhook registration status.
     *
     * @return void
     */
    public function pixforwoo_get_asaas_webhook_status()
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Insufficient permissions.', 'payment-gateway-pix-for-woocommerce')), 403);
        }

        check_ajax_referer('lkn_pix_for_woocommerce_asaas_settings_nonce');

        wp_send_json_success(array(
            'webhook_status' => $this->get_webhook_registration_status(),
        ));
    }

    /**
     * Get the webhook registration status.
     *
     * @return array
     */
    private function get_webhook_registration_status()
    {
        $status = get_option('lkn_asaas_webhook_status', array());

        if (! empty($status['registered']) && 'yes' === $status['registered']) {
            return array(
                'registered'    => true,
                'registered_at' => isset($status['registered_at']) ? $status['registered_at'] : '',
                'webhook_url'   => isset($status['webhook_url']) ? $status['webhook_url'] : '',
            );
        }

        return array('registered' => false, 'registered_at' => '', 'webhook_url' => '');
    }

    /**
     * Get the register-webhook button label.
     *
     * @return string
     */
    private function get_webhook_button_label()
    {
        $status = $this->get_webhook_registration_status();

        if ($status['registered']) {
            return esc_attr__('Webhook Already Registered', 'payment-gateway-pix-for-woocommerce');
        }

        return esc_attr__('Register Webhook with Asaas', 'payment-gateway-pix-for-woocommerce');
    }

    /**
     * Get the register-webhook button attributes.
     *
     * @return array
     */
    private function get_webhook_button_attributes()
    {
        $status     = $this->get_webhook_registration_status();
        $attributes = array();

        if ($status['registered']) {
            $attributes['disabled'] = 'disabled';
            $attributes['class']    = 'button button-secondary';
            $attributes['title']    = esc_attr__('Webhook is already registered. Unregister first to register again.', 'payment-gateway-pix-for-woocommerce');
        } else {
            $attributes['class'] = 'button button-primary';
        }

        return $attributes;
    }

    /**
     * Replace the gateway id with the title in the order notes.
     *
     * @param array $note_data Note data.
     * @param array $args      Extra args.
     * @return array
     */
    public function add_gateway_name_to_notes($note_data, $args)
    {
        if (isset($args['order_id'])) {
            $order = wc_get_order($args['order_id']);

            if ($order && $order->get_payment_method() === $this->id && isset($note_data['comment_content'])) {
                $pattern = '/\[' . preg_quote($this->id, '/') . '\]\s*/';
                if (preg_match($pattern, $note_data['comment_content'])) {
                    $note_data['comment_content'] = preg_replace($pattern, '', $note_data['comment_content']);

                    if (strpos($note_data['comment_content'], 'PIX Asaas' . ' — ') === false) {
                        $note_data['comment_content'] = 'PIX Asaas' . ' — ' . $note_data['comment_content'];
                    }
                }
            }
        }

        return $note_data;
    }

    /**
     * Process a refund through the Asaas API.
     *
     * @param int    $order_id Order id.
     * @param float  $amount   Refund amount.
     * @param string $reason   Refund reason.
     * @return bool|\WP_Error
     */
    public function process_refund($order_id, $amount = null, $reason = '')
    {
        $order = wc_get_order($order_id);

        if (! $order) {
            return new \WP_Error('invalid_order', __('Order not found.', 'payment-gateway-pix-for-woocommerce'));
        }

        if ($amount <= 0) {
            return new \WP_Error('invalid_amount', __('Refund amount must be greater than zero.', 'payment-gateway-pix-for-woocommerce'));
        }

        $result = LknPaymentPixForWoocommercePixAsaasEndpoint::process_refund($order, $amount, $reason);

        if (! $result['success']) {
            if ('yes' === $this->debug && $this->log) {
                $this->log->log('error', $this->id, array(
                    'message'  => 'Refund failed',
                    'order_id' => $order_id,
                    'amount'   => $amount,
                    'error'    => $result['message'],
                ));
            }

            return new \WP_Error('refund_error', $result['message']);
        }

        $order->add_order_note(
            sprintf(
                '[%1$s] %2$s - %3$s: R$ %4$s%5$s',
                $this->id,
                __('PIX refund processed via Asaas', 'payment-gateway-pix-for-woocommerce'),
                __('Amount', 'payment-gateway-pix-for-woocommerce'),
                number_format($amount, 2, ',', '.'),
                ! empty($result['refund_id']) ? ' - ' . __('Refund ID', 'payment-gateway-pix-for-woocommerce') . ': ' . $result['refund_id'] : ''
            )
        );

        return true;
    }
}
