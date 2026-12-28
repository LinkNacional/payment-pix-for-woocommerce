<?php
/**
 * Regressao: webhook publico do BB aceitava devolucao forjada.
 *
 * A rota `bb_pix_webhook` e publica. O caminho de pagamento reconsulta o BB,
 * mas o de devolucao aplicava `refunded` direto do payload. Quem tem o txid
 * do copia-e-cola conseguia marcar o pedido como reembolsado sem o banco ter
 * devolvido nada.
 *
 * @package LknPaymentPixForWoocommerce
 */

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixBBEndpoint;

class Test_BB_Devolution_Webhook extends WP_UnitTestCase
{
    private const IP = '203.0.113.55';
    private const OPTION = 'woocommerce_lkn_pix_bb_settings';
    private const TXID = 'BRA1TXID0001';

    private $http_calls = array();
    private $api_body = null;

    public function set_up()
    {
        parent::set_up();

        // O webhook procura o pedido por meta_query no CPT store; o WC avisa
        // "doing it wrong" em toda chamada. Ruido do ambiente, nao do cenario.
        $this->setExpectedIncorrectUsage('WC_Order_Data_Store_CPT::query');

        $this->flush_rate_limit_state();
        $_SERVER['REMOTE_ADDR'] = self::IP;
        $_SERVER['REQUEST_URI'] = '/wp-json/pixforwoo/bb_pix_webhook';
        $_SERVER['REQUEST_METHOD'] = 'POST';

        update_option(self::OPTION, array(
            'environment' => 'sandbox',
            'client_id' => 'client',
            'client_secret' => 'secret',
            'app_key' => 'app-key',
        ));

        $this->http_calls = array();
        $this->api_body = array(
            'endToEndId' => 'E0000000020261228000000000000001',
            'txid' => self::TXID,
            'valor' => '100.00',
            'devolucoes' => array(),
        );

        add_filter('pre_http_request', array($this, 'mock_http'), 10, 3);
    }

    public function tear_down()
    {
        remove_filter('pre_http_request', array($this, 'mock_http'), 10);
        delete_option(self::OPTION);
        $this->flush_rate_limit_state();
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        parent::tear_down();
    }

    /**
     * Intercepta qualquer chamada de saida: o BB responde com $this->api_body.
     */
    public function mock_http($pre, $args, $url)
    {
        $this->http_calls[] = $url;

        return array(
            'headers' => array('content-type' => 'application/json'),
            'body' => wp_json_encode($this->api_body),
            'response' => array('code' => 200, 'message' => 'OK'),
            'cookies' => array(),
            'filename' => null,
        );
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

    private function make_paid_order($status = 'processing')
    {
        $order = wc_create_order();
        $order->set_total(100.00);
        $order->set_payment_method('lkn_pix_bb');
        $order->set_status($status);
        $order->update_meta_data('_pix_txid', self::TXID);
        $order->update_meta_data('_bb_auth_token', 'token');
        $order->update_meta_data('_bb_auth_expiration', time() + 3600);
        $order->save();

        return $order;
    }

    private function post_webhook($devolution)
    {
        $payload = array(
            'pix' => array(
                array(
                    'txid' => self::TXID,
                    'endToEndId' => 'E0000000020261228000000000000001',
                    'devolucao' => $devolution,
                ),
            ),
        );

        $request = new WP_REST_Request('POST', '/wp-json/pixforwoo/bb_pix_webhook');
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode($payload));

        return (new LknPaymentPixForWoocommercePixBBEndpoint())->handle_webhook($request);
    }

    private function forged_devolution()
    {
        return array(
            'id' => 'DEVFORGED1',
            'valor' => '9999.00',
            'status' => 'DEVOLVIDO',
        );
    }

    public function test_forged_devolution_without_bank_confirmation_is_ignored()
    {
        $order = $this->make_paid_order();

        // Banco nao tem nenhuma devolucao para esse pix.
        $this->post_webhook($this->forged_devolution());

        $order = wc_get_order($order->get_id());
        $this->assertSame('processing', $order->get_status(), 'Payload de devolucao nao pode mudar o status sem o banco confirmar');
        $this->assertSame('', $order->get_meta('_bb_refund_devolution_id'), 'Meta de reembolso nao pode vir do payload');
        $this->assertNotEmpty($this->http_calls, 'O webhook deve reconsultar o BB para devolucao');
    }

    public function test_devolution_confirmed_by_bank_marks_order_refunded()
    {
        $order = $this->make_paid_order();

        $this->api_body['devolucoes'] = array(
            array(
                'id' => 'DEVREAL1',
                'valor' => '50.00',
                'status' => 'DEVOLVIDO',
            ),
        );

        $this->post_webhook(array(
            'id' => 'DEVREAL1',
            'valor' => '50.00',
            'status' => 'DEVOLVIDO',
        ));

        $order = wc_get_order($order->get_id());
        $this->assertSame('refunded', $order->get_status());
        $this->assertSame('DEVREAL1', $order->get_meta('_bb_refund_devolution_id'));
    }

    public function test_devolution_above_order_total_is_ignored()
    {
        $order = $this->make_paid_order();

        $this->api_body['devolucoes'] = array(
            array(
                'id' => 'DEVFORGED1',
                'valor' => '9999.00',
                'status' => 'DEVOLVIDO',
            ),
        );

        $this->post_webhook($this->forged_devolution());

        $order = wc_get_order($order->get_id());
        $this->assertSame('processing', $order->get_status(), 'Devolucao maior que o total do pedido deve ser ignorada');
    }

    public function test_devolution_for_other_txid_is_ignored()
    {
        $order = $this->make_paid_order();

        $this->api_body['txid'] = 'BRA1OUTROTXID';
        $this->api_body['devolucoes'] = array(
            array(
                'id' => 'DEVFORGED1',
                'valor' => '10.00',
                'status' => 'DEVOLVIDO',
            ),
        );

        $this->post_webhook($this->forged_devolution());

        $order = wc_get_order($order->get_id());
        $this->assertSame('processing', $order->get_status(), 'Resposta do banco de outro txid nao pode reembolsar este pedido');
    }

    public function test_devolution_still_requires_paid_order()
    {
        $order = $this->make_paid_order('pending');

        $this->api_body['devolucoes'] = array(
            array(
                'id' => 'DEVREAL1',
                'valor' => '50.00',
                'status' => 'DEVOLVIDO',
            ),
        );

        $this->post_webhook(array(
            'id' => 'DEVREAL1',
            'valor' => '50.00',
            'status' => 'DEVOLVIDO',
        ));

        $order = wc_get_order($order->get_id());
        $this->assertSame('pending', $order->get_status());
    }
}
