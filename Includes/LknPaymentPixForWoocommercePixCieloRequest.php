<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use WC_Logger;

final class LknPaymentPixForWoocommercePixCieloRequest
{
    private $urls = array('https://apisandbox.cieloecommerce.cielo.com.br', 'https://api.cieloecommerce.cielo.com.br/');
    private $queryUrl = array('https://apiquerysandbox.cieloecommerce.cielo.com.br/', 'https://apiquery.cieloecommerce.cielo.com.br/');
    private $log;
    private const WC_STATUS_PENDING = 'pending';

    public function __construct()
    {
        if (class_exists('WC_Logger')) {
            $this->log = new WC_Logger();
        }
    }

    public function pix_request($name, $amount, $billingCpfCpnj, $instance, $order)
    {
        $postUrl = get_option('woocommerce_lkn_wc_cielo_pix_settings')['env'] != 'sandbox' ? $this->urls[1] : $this->urls[0];
        $options = get_option('woocommerce_lkn_wc_cielo_pix_settings');
        // Format the amount to not have decimal separator
        $amount = (int) number_format($amount, 2, '', '');

        $body = array(
            'MerchantOrderId' => wp_unique_id('lkn_free_cielo_'),
            'Customer' => array(
                'Name' => $name,
                'Identity' => $this->maskSensitiveData($billingCpfCpnj['Identity']),
                'IdentityType' => $billingCpfCpnj['IdentityType'],
            ),
            'Payment' => array(
                'Type' => 'Pix',
                'Amount' => $amount
            )
        );

        $header = array(
            'Content-Type' => 'application/json',
            'MerchantId' => $options['merchant_id'],
            'MerchantKey' => $options['merchant_key']
        );

        $response = wp_remote_post($postUrl . '/1/sales/', array(
            'body' => wp_json_encode($body),
            'headers' => $header,
            'timeout' => 120,
        ));

        if (is_wp_error($response)) {
            return array(
                'sucess' => false,
                'response' => null
            );
        }

        $response = json_decode($response['body'], true);

        if (isset($response['Payment']['ReturnCode']) && $response['Payment']['ReturnCode'] === '422') {
            return array(
                'sucess' => false,
                'response' => 'Error on merchantResponse integration.'
            );
        }

        if (
            $response == null ||
            (is_array($response) && isset($response[0]) && isset($response[0]['Code']) &&
            ($response[0]['Code'] == '129' || $response[0]['Code'] == '132' || $response[0]['Code'] == '101'))
        ) {
            return array(
                'sucess' => false,
                'response' => 'Invalid credential(s).'
            );
        }
        if ($instance->get_option('debug') === 'yes') {
            $LknWcCieloHelper = new LknWcCieloHelper();

            $orderLogsArray = array(
                'url' => $postUrl . '1/sales',
                'headers' => array(
                    'Content-Type' => $header['Content-Type'],
                    'MerchantId' => $LknWcCieloHelper->censorString($header['MerchantId'], 10),
                    'MerchantKey' => $LknWcCieloHelper->censorString($header['MerchantKey'], 10)
                ),
                'body' => $body,
                'response' => json_decode(json_encode($response), true)
            );

            unset($orderLogsArray['response']['Payment']['Links']);

            $orderLogs = json_encode($orderLogsArray);
            $order->update_meta_data('lknWcCieloOrderLogs', $orderLogs);
        }

        // Mascarar campos sensíveis na resposta antes de fazer o log completo
        $response['Customer']['Identity'] = $this->maskSensitiveData($response['Customer']['Identity']);

        // Da mesma forma, mascarar os campos sensíveis do header
        $header['MerchantId'] = $this->maskSensitiveData($header['MerchantId']);
        $header['MerchantKey'] = $this->maskSensitiveData($header['MerchantKey']);

        // Registrar o log completo com os dados mascarados
        if ('yes' == $instance->debug) {
            $this->log->log('info', 'pixRequest', array(
                'request' => array(
                    'url' => $postUrl . '/1/sales/',
                    'current_time' => current_time('mysql'),
                    'body' => $body,
                    'header' => $header,
                ),
                'response' => $response
            ));
        }

        return array(
            'sucess' => true,
            'response' => array(
                'qrcodeImage' => $response['Payment']['QrCodeBase64Image'],
                'qrcodeString' => $response['Payment']['QrCodeString'],
                'status' => $response['Payment']['Status'],
                'paymentId' => $response['Payment']['PaymentId']
            )
        );
    }

    private function maskSensitiveData($string)
    {
        $length = strlen($string);

        if ($length <= 12) {
            return $string;
        } // Retorna sem alterações se o texto for muito curto

        // Calcula quantos caracteres manter no início e no final
        $startLength = intdiv($length - 8, 2);
        $endLength = $length - $startLength - 8;

        $start = substr($string, 0, $startLength);
        $end = substr($string, -$endLength);

        return $start . str_repeat('*', 8) . $end;
    }
}