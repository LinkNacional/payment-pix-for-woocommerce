<?php
/**
 * Feature: rate limit de entrada (LknPaymentPixForWoocommerceHelper).
 *
 * Cobre o helper que protege as rotas REST publicas: janela deslizante por
 * bucket, ban temporario, nao renovacao do ban pelo proprio atacante e o
 * alerta por e-mail (que nunca pode derrubar o bloqueio).
 *
 * @package LknPaymentPixForWoocommerce
 */

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerceHelper;

class Test_Rate_Limit_Helper extends WP_UnitTestCase
{
    private $sent = array();
    private $logs = array();

    public function set_up()
    {
        parent::set_up();
        $this->flush_rate_limit_state();
        $this->sent = array();
        $this->logs = array();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['REQUEST_URI'] = '/wp-json/pixforwoo/verify_c6_pix_status';
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    public function tear_down()
    {
        $this->flush_rate_limit_state();
        // Nao dar unset: o WP le REQUEST_URI no shutdown do cron.
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        parent::tear_down();
    }

    // ── helpers ────────────────────────────────────────────────────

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

    private function hits_key($bucket)
    {
        return 'lkn_pix_rl_' . md5($bucket);
    }

    private function ban_key($bucket)
    {
        return 'lkn_pix_ban_' . md5($bucket);
    }

    private function seed_hits($bucket, $count, $age = 0)
    {
        $now = time();
        $hits = array();
        for ($i = 0; $i < $count; $i++) {
            $hits[] = $now - $age;
        }
        set_transient($this->hits_key($bucket), $hits, 60);
    }

    private function capture_mail()
    {
        add_filter('pre_wp_mail', function ($return, $atts) {
            $this->sent[] = $atts;
            return true; // short-circuit: nao tenta enviar de verdade
        }, 10, 2);
    }

    private function capture_logs()
    {
        add_filter('woocommerce_logger_log_message', function ($message, $level, $context) {
            $this->logs[] = array('message' => $message, 'level' => $level, 'context' => $context);
            return $message;
        }, 10, 3);
    }

    // ── janela deslizante ──────────────────────────────────────────

    public function test_allows_requests_below_limit()
    {
        $this->assertFalse(LknPaymentPixForWoocommerceHelper::isRateLimited('c6_status_ip_203.0.113.10', 40, 60, 600));
        $this->assertFalse(LknPaymentPixForWoocommerceHelper::isRateLimited('c6_status_ip_203.0.113.10', 40, 60, 600));
        $this->assertFalse(LknPaymentPixForWoocommerceHelper::isRateLimited('c6_status_ip_203.0.113.10', 40, 60, 600));
    }

    public function test_rejects_at_limit()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40);
        $this->capture_mail();

        $this->assertTrue(
            LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600),
            'A 41a requisicao deveria ser rejeitada'
        );
    }

    public function test_rejects_above_limit()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 100);
        $this->capture_mail();

        $this->assertTrue(LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600));
    }

    /**
     * O contador nao pode ser de minuto cheio: hits antigos fora da janela
     * precisam sair, senao 40 req em 2s na virada viram 80 no mesmo minuto.
     */
    public function test_drops_hits_outside_window()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40, 61);

        $this->assertFalse(
            LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600),
            'Hits com 61s deveriam ter saido da janela de 60s'
        );
    }

    public function test_window_boundary_keeps_recent_hits()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40, 30); // 40 hits recentes
        $this->capture_mail();

        $this->assertTrue(LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600));
    }

    public function test_limits_are_per_bucket()
    {
        $this->seed_hits('c6_status_ip_203.0.113.10', 40);
        $this->capture_mail();

        // Outro bucket nao herda o estouro do primeiro.
        $this->assertFalse(
            LknPaymentPixForWoocommerceHelper::isRateLimited('cielo_status_ip_203.0.113.10', 40, 60, 600)
        );
        $this->assertTrue(
            LknPaymentPixForWoocommerceHelper::isRateLimited('c6_status_ip_203.0.113.10', 40, 60, 600)
        );
    }

    public function test_limits_are_per_ip()
    {
        $this->seed_hits('c6_status_ip_203.0.113.10', 40);
        $this->capture_mail();

        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $this->assertFalse(
            LknPaymentPixForWoocommerceHelper::isRateLimited('c6_status_ip_198.51.100.7', 40, 60, 600),
            'Outro IP nao deveria ser afetado pelo ban do primeiro'
        );
    }

    // ── ban ────────────────────────────────────────────────────────

    public function test_ban_is_recorded_when_limit_is_hit()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40);
        $this->capture_mail();

        LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600);

        $this->assertNotFalse(
            get_transient($this->ban_key($bucket)),
            'O ban do bucket deveria estar gravado'
        );
    }

    /**
     * Enquanto banido a requisicao e rejeitada sem ser contada, senao o
     * atacante renovaria o proprio ban so continuando a martelar.
     */
    public function test_ban_rejects_without_counting()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        set_transient($this->ban_key($bucket), time(), 600);
        $this->capture_mail();

        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue(LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600));
        }

        $this->assertFalse(get_transient($this->hits_key($bucket)), 'Nenhum hit deveria ser gravado durante o ban');
        $this->assertCount(0, $this->sent, 'Nao deveria alertar de novo durante o mesmo ban');
    }

    public function test_ban_expires_and_requests_pass_again()
    {
        $bucket = 'c6_status_ip_203.0.113.10';
        // Transient expirado: o WP o trata como inexistente.
        set_transient($this->ban_key($bucket), time(), -1);
        $this->capture_mail();

        $this->assertFalse(
            LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600),
            'Depois do ban expirar a requisicao deveria voltar a passar'
        );
    }

    // ── alerta por e-mail ──────────────────────────────────────────

    public function test_sends_one_alert_email_per_ban_window()
    {
        $this->capture_mail();

        $this->seed_hits('c6_status_ip_203.0.113.10', 40);
        LknPaymentPixForWoocommerceHelper::isRateLimited('c6_status_ip_203.0.113.10', 40, 60, 600);

        // Segundo bucket estourando na mesma janela nao pode virar mail bomb.
        $this->seed_hits('cielo_status_ip_203.0.113.10', 40);
        LknPaymentPixForWoocommerceHelper::isRateLimited('cielo_status_ip_203.0.113.10', 40, 60, 600);

        $this->assertCount(1, $this->sent, 'Somente um e-mail por janela de ban');
    }

    public function test_alert_email_contains_route_ip_and_limit()
    {
        $this->capture_mail();

        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40);
        LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600);

        $this->assertCount(1, $this->sent);
        $mail = $this->sent[0];
        $body = $mail['message'];

        $this->assertStringContainsString($bucket, $body);
        $this->assertStringContainsString('203.0.113.10', $body);
        $this->assertStringContainsString('40', $body);
        $this->assertStringContainsString('/wp-json/pixforwoo/verify_c6_pix_status', $body);
        $this->assertStringContainsString('GET', $body);
        $this->assertStringContainsString('request limit exceeded', strtolower($mail['subject']));
    }

    /**
     * Hosts compartilhados costumam ter wp_mail quebrado. Desligar o e-mail
     * nao pode desligar o bloqueio.
     */
    public function test_option_no_disables_email_but_keeps_ban()
    {
        update_option('lkn_pix_rl_alert_email', 'no');
        $this->capture_mail();
        $this->capture_logs();

        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40);

        $this->assertTrue(LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600));
        $this->assertCount(0, $this->sent, 'Nenhum e-mail deveria sair');
        $this->assertNotFalse(get_transient($this->ban_key($bucket)), 'O ban continua valendo');

        $messages = wp_list_pluck($this->logs, 'message');
        $this->assertNotEmpty($messages, 'Deveria registrar fallback no log');
        $this->assertStringContainsString('rate limit exceeded', $messages[0]);
    }

    public function test_filter_can_disable_email_but_keeps_ban()
    {
        add_filter('lkn_pix_rate_limit_alert_enabled', '__return_false');
        $this->capture_mail();
        $this->capture_logs();

        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40);

        $this->assertTrue(LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600));
        $this->assertCount(0, $this->sent);
        $this->assertNotFalse(get_transient($this->ban_key($bucket)));
        $this->assertNotEmpty($this->logs);
    }

    public function test_alert_goes_to_site_admin_email()
    {
        $this->capture_mail();

        $bucket = 'c6_status_ip_203.0.113.10';
        $this->seed_hits($bucket, 40);
        LknPaymentPixForWoocommerceHelper::isRateLimited($bucket, 40, 60, 600);

        $this->assertCount(1, $this->sent);
        $this->assertContains(get_option('admin_email'), (array) $this->sent[0]['to']);
    }

    // ── bucket de IP ───────────────────────────────────────────────

    public function test_request_ip_is_empty_for_invalid_address()
    {
        $_SERVER['REMOTE_ADDR'] = 'not-an-ip';
        $this->assertSame('', LknPaymentPixForWoocommerceHelper::getRequestIp());
    }

    public function test_request_ip_accepts_valid_address()
    {
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $this->assertSame('198.51.100.7', LknPaymentPixForWoocommerceHelper::getRequestIp());
    }

    public function test_request_ip_is_empty_when_missing()
    {
        unset($_SERVER['REMOTE_ADDR']);
        $this->assertSame('', LknPaymentPixForWoocommerceHelper::getRequestIp());
    }

    // ── valor pago × total do pedido ──────────────────────────────

    public function order_with_total($total)
    {
        $order = wc_create_order();
        $order->set_total($total);
        $order->save();
        return $order;
    }

    public function test_paid_amount_accepts_exact_total()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(100.00), 100.00);
        $this->assertTrue($result['ok']);
        $this->assertSame(100.0, $result['received']);
        $this->assertSame(100.0, $result['expected']);
    }

    public function test_paid_amount_tolerates_one_cent()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(100.00), 99.99);
        $this->assertTrue($result['ok'], 'Diferenca de 1 centavo deve ser tolerada');
    }

    public function test_paid_amount_rejects_underpayment()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(100.00), 99.98);
        $this->assertFalse($result['ok']);
        $this->assertSame(99.98, $result['received']);
    }

    public function test_paid_amount_accepts_overpayment()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(100.00), 150.00);
        $this->assertTrue($result['ok'], 'Pagamento a maior nao pode travar o pedido');
    }

    public function test_paid_amount_normalizes_localized_string()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(1234.56), 'R$ 1.234,56');
        $this->assertTrue($result['ok']);
        $this->assertSame(1234.56, $result['received']);
    }

    public function test_paid_amount_normalizes_plain_string()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(50.00), '50.00');
        $this->assertTrue($result['ok']);
        $this->assertSame(50.0, $result['received']);
    }

    /**
     * Sem valor utilizavel do banco o helper nao pode bloquear: quem decide
     * e o gateway, que registra o valor em meta.
     */
    public function test_paid_amount_without_usable_value_does_not_block()
    {
        $result = LknPaymentPixForWoocommerceHelper::checkPaidAmount($this->order_with_total(100.00), '');
        $this->assertTrue($result['ok']);
        $this->assertSame('', $result['received']);
        $this->assertSame(100.0, $result['expected']);
    }
}
