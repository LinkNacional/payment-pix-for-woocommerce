<?php

namespace Lkn\PaymentPixForWoocommerce\Includes;

use DateTime;
use DateTimeZone;

final class LknPaymentPixForWoocommercePixRedeRequest
{
    public static function getPixRede($total, $pixInstance, $reference, $order)
    {
        // Determinar o ID do gateway baseado na instância
        $gateway_id = isset($pixInstance->id) ? $pixInstance->id : 'lkn_rede_pix_for_woocommerce';

        // Obter token OAuth2 usando o sistema de cache específico do gateway
        $access_token = LknPaymentPixForWoocommercePixRedeHelper::get_rede_oauth_token_pix($gateway_id);
        if ($access_token === null) {
            return false;
        }

        // Agora usar o token para a requisição de PIX
        $pv = sanitize_text_field($pixInstance->get_option('pv'));
        $total = str_replace(".", "", $total);
        $token = sanitize_text_field($pixInstance->get_option('token'));
        $auth = base64_encode($pv . ':' . $token);
        $environment = $pixInstance->get_option('env');
        $date = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $date->modify('+' . 2 . ' hours');
        $dateTimeExpiration = $date->format('Y-m-d\TH:i:s');
        $order->update_meta_data('_lkn_rede_pix_integration_time_expiration', $dateTimeExpiration);

        // Usar a nova URL da API v2 com o Bearer token
        if ('production' === $environment) {
            $apiUrl = 'https://api.userede.com.br/erede/v2/transactions';
        } else {
            $apiUrl = 'https://sandbox-erede.useredecloud.com.br/v2/transactions';
        }

        $body = array(
            'kind' => 'pix',
            'reference' => $reference,
            'amount' => $total,
            'qrCode' => array(
                'dateTimeExpiration' => $dateTimeExpiration
            )
        );

        $response = wp_remote_post($apiUrl, array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $access_token
            ),
            'body' => wp_json_encode($body),
        ));

        $response_body = wp_remote_retrieve_body($response);
        $response_body = json_decode($response_body, true);

        if ($pixInstance->get_option('debug') == 'yes') {
            $orderLogsArray = array(
                'oauth_token_cached' => true,
                'url' => $apiUrl,
                'body' => $body,
                'response' => $response_body
            );

            $orderLogs = json_encode($orderLogsArray);
            $order->update_meta_data('lknWcRedeOrderLogs', $orderLogs);
        }

        return $response_body;
    }
}
