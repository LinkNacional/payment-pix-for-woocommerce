<?php
/**
 * Feature: throttle aplicado nas rotas REST publicas.
 *
 * Cada rota publica que dispara chamada de saida ao banco precisa rejeitar
 * com 429 antes de qualquer trabalho. Se alguem remover o guard, este teste
 * quebra.
 *
 * @package LknPaymentPixForWoocommerce
 */

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerceHelper;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixC6Endpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixCieloEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixRedeEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixGetnetEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixAsaasEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixBBEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixBradescoEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerceSicoobEndpoint;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixPagHiperEndpoint;

class Test_Rate_Limit_Routes extends WP_UnitTestCase
{
    private const IP = '203.0.113.77';

    public function set_up()
    {
        parent::set_up();
        $this->flush_rate_limit_state();
        $_SERVER['REMOTE_ADDR'] = self::IP;
        $_SERVER['REQUEST_URI'] = '/wp-json/pixforwoo/route';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        // Alerta nao pode disparar e-mail real durante os testes.
        add_filter('lkn_pix_rate_limit_alert_enabled', '__return_false');
    }

    public function tear_down()
    {
        $this->flush_rate_limit_state();
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        parent::tear_down();
    }

    private function flush_rate_limit_state()
    {
        global $wpdb;

        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_lkn_pix_rl_%'
                OR option_name LIKE '_transient_timeout_lkn_pix_rl_%'
                OR option_name LIKE '_transient_lkn_pix_ban_%'
                OR option_name LIKE '_transient_timeout_lkn_pix_ban_%'"
        );
    }

    private function ban($bucket)
    {
        set_transient('lkn_pix_ban_' . md5($bucket), time(), 600);
    }

    /**
     * Todas as rotas publicas: [descricao, classe, metodo, bucket, args].
     */
    public function route_provider()
    {
        return array(
            'c6 webhook'        => array(LknPaymentPixForWoocommercePixC6Endpoint::class, 'handle_c6_pix_webhook', 'c6_webhook_ip_'),
            'c6 status'         => array(LknPaymentPixForWoocommercePixC6Endpoint::class, 'verify_c6_pix_status', 'c6_status_ip_'),
            'cielo status'      => array(LknPaymentPixForWoocommercePixCieloEndpoint::class, 'verify_cielo_pix_status', 'cielo_status_ip_'),
            'rede status'       => array(LknPaymentPixForWoocommercePixRedeEndpoint::class, 'verify_rede_pix_status', 'rede_status_ip_'),
            'getnet webhook'    => array(LknPaymentPixForWoocommercePixGetnetEndpoint::class, 'handle_getnet_pix_webhook', 'getnet_webhook_ip_'),
            'getnet status'     => array(LknPaymentPixForWoocommercePixGetnetEndpoint::class, 'verify_getnet_pix_status', 'getnet_status_ip_'),
            'asaas status'      => array(LknPaymentPixForWoocommercePixAsaasEndpoint::class, 'verify_asaas_pix_status', 'asaas_status_ip_'),
            'bb webhook'        => array(LknPaymentPixForWoocommercePixBBEndpoint::class, 'handle_webhook', 'bb_webhook_ip_'),
            'bb status'         => array(LknPaymentPixForWoocommercePixBBEndpoint::class, 'verify_pix_status', 'bb_status_ip_'),
            'bradesco webhook'  => array(LknPaymentPixForWoocommercePixBradescoEndpoint::class, 'handle_webhook', 'bradesco_webhook_ip_'),
            'bradesco status'   => array(LknPaymentPixForWoocommercePixBradescoEndpoint::class, 'verify_pix_status', 'bradesco_status_ip_'),
            'sicoob webhook'    => array(LknPaymentPixForWoocommerceSicoobEndpoint::class, 'handle_sicoob_pix_webhook', 'sicoob_webhook_ip_'),
            'sicoob status'     => array(LknPaymentPixForWoocommerceSicoobEndpoint::class, 'verify_sicoob_pix_status', 'sicoob_status_ip_'),
            'paghiper webhook'  => array(LknPaymentPixForWoocommercePixPagHiperEndpoint::class, 'verifyPix', 'paghiper_webhook_ip_'),
            'paghiper status'   => array(LknPaymentPixForWoocommercePixPagHiperEndpoint::class, 'checkPaymentStatus', 'paghiper_status_ip_'),
        );
    }

    /**
     * @dataProvider route_provider
     */
    public function test_route_rejects_with_429_when_bucket_is_banned($class, $method, $prefix)
    {
        $this->ban($prefix . self::IP);

        $request = new WP_REST_Request('GET', '/wp-json/pixforwoo/route');
        $response = (new $class())->$method($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertSame(429, $response->get_status(), "A rota {$method} deveria recusar com 429");

        $data = $response->get_data();
        $this->assertSame('error', $data['status']);
        $this->assertSame('Too many requests', $data['message']);
    }

    /**
     * O 429 tem que acontecer antes de olhar o pedido: sem orderId valido a
     * resposta continua sendo 429, nao 400/404. Isso prova que o guard e a
     * primeira coisa executada.
     *
     * @dataProvider route_provider
     */
    public function test_throttle_runs_before_validation($class, $method, $prefix)
    {
        $this->ban($prefix . self::IP);

        $request = new WP_REST_Request('GET', '/wp-json/pixforwoo/route');
        $request->set_param('orderId', 999999);

        $response = (new $class())->$method($request);

        $this->assertSame(429, $response->get_status());
    }

    /**
     * Requisicao sem ban e sem pedido cai na validacao normal, provando que o
     * guard nao esta bloqueando tudo.
     *
     * @dataProvider route_provider
     */
    public function test_route_passes_without_ban($class, $method, $prefix)
    {
        $request = new WP_REST_Request('GET', '/wp-json/pixforwoo/route');

        // Webhooks POST com corpo vazio podem chamar o banco; basta garantir
        // que nao devolvem 429 no primeiro acesso.
        $response = (new $class())->$method($request);

        if ($response instanceof WP_REST_Response) {
            $this->assertNotSame(429, $response->get_status(), "A rota {$method} nao deveria bloquear no primeiro hit");
            return;
        }

        // Alguns metodos devolvem array/rest_ensure_response direto.
        $this->assertNotNull($response);
    }

    /**
     * Prova de ponta a ponta: estourar o limite pela propria rota (sem ban
     * pre-gravado) devolve 429 na requisicao seguinte.
     */
    public function test_repeated_calls_trigger_ban_on_real_route()
    {
        $bucket = 'c6_status_ip_' . self::IP;

        for ($i = 0; $i < 40; $i++) {
            LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600);
        }

        $request = new WP_REST_Request('GET', '/wp-json/pixforwoo/route');
        $response = (new LknPaymentPixForWoocommercePixC6Endpoint())->verify_c6_pix_status($request);

        $this->assertSame(429, $response->get_status());
        $this->assertNotFalse(get_transient('lkn_pix_ban_' . md5($bucket)));
    }
}
