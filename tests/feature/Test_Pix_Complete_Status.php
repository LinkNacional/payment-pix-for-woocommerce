<?php
/**
 * Regressao: status final do Pix no Rede lia a opcao do Cielo.
 *
 * `LknPaymentPixForWoocommercePixRedeRequest::pixCompleteStatus()` buscava
 * `woocommerce_lkn_cielo_pix_for_woocommerce_settings`. Resultado: mudar o
 * status de conclusao do Cielo mudava o comportamento do Rede, e configurar
 * o Rede nao tinha efeito nenhum.
 *
 * @package LknPaymentPixForWoocommerce
 */

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixRedeRequest;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixCieloRequest;

class Test_Pix_Complete_Status extends WP_UnitTestCase
{
    private const REDE_OPTION  = 'woocommerce_lkn_rede_pix_for_woocommerce_settings';
    private const CIELO_OPTION = 'woocommerce_lkn_cielo_pix_for_woocommerce_settings';

    public function tear_down()
    {
        delete_option(self::REDE_OPTION);
        delete_option(self::CIELO_OPTION);
        parent::tear_down();
    }

    public function test_rede_returns_processing_by_default()
    {
        $this->assertSame('processing', (new LknPaymentPixForWoocommercePixRedeRequest())->pixCompleteStatus());
    }

    public function test_rede_uses_its_own_option()
    {
        update_option(self::REDE_OPTION, array('payment_complete_status' => 'completed'));

        $this->assertSame(
            'completed',
            (new LknPaymentPixForWoocommercePixRedeRequest())->pixCompleteStatus(),
            'O Rede deveria ler a propria configuracao'
        );
    }

    /**
     * O bug: valor configurado no Cielo vazava para o Rede.
     */
    public function test_rede_ignores_cielo_option()
    {
        update_option(self::CIELO_OPTION, array('payment_complete_status' => 'on-hold'));

        $this->assertSame(
            'processing',
            (new LknPaymentPixForWoocommercePixRedeRequest())->pixCompleteStatus(),
            'Configurar o Cielo nao pode alterar o status final do Rede'
        );
    }

    public function test_rede_prefers_own_option_over_cielo()
    {
        update_option(self::REDE_OPTION, array('payment_complete_status' => 'completed'));
        update_option(self::CIELO_OPTION, array('payment_complete_status' => 'on-hold'));

        $this->assertSame('completed', (new LknPaymentPixForWoocommercePixRedeRequest())->pixCompleteStatus());
    }

    public function test_rede_falls_back_when_status_is_empty()
    {
        update_option(self::REDE_OPTION, array('payment_complete_status' => ''));

        $this->assertSame('processing', (new LknPaymentPixForWoocommercePixRedeRequest())->pixCompleteStatus());
    }

    public function test_rede_survives_non_array_option()
    {
        update_option(self::REDE_OPTION, 'lixo');

        $this->assertSame('processing', (new LknPaymentPixForWoocommercePixRedeRequest())->pixCompleteStatus());
    }

    // ── o Cielo continua lendo o Cielo ────────────────────────────

    public function test_cielo_uses_its_own_option()
    {
        update_option(self::CIELO_OPTION, array('payment_complete_status' => 'on-hold'));

        $this->assertSame('on-hold', (new LknPaymentPixForWoocommercePixCieloRequest())->pixCompleteStatus());
    }

    public function test_cielo_ignores_rede_option()
    {
        update_option(self::REDE_OPTION, array('payment_complete_status' => 'completed'));

        $this->assertSame(
            'processing',
            (new LknPaymentPixForWoocommercePixCieloRequest())->pixCompleteStatus(),
            'Configurar o Rede nao pode alterar o status final do Cielo'
        );
    }
}
