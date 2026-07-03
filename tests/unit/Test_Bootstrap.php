<?php
/**
 * Bootstrap Test — Validação de Ambiente
 *
 * Testa se o ambiente PHPUnit + WordPress sobe corretamente
 * e se o plugin está ativo.
 *
 * @package LknPaymentPixForWoocommerce
 */

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePix;

/**
 * @coversNothing — teste de sanidade do ambiente.
 */
class Test_Bootstrap extends WP_UnitTestCase
{
    /**
     * Verifica se o plugin principal foi carregado após o bootstrap.
     * Usamos class_exists() ao invés de is_plugin_active() porque o
     * wp-phpunit pode não resolver symlinks de plugin corretamente.
     */
    public function test_plugin_is_active(): void
    {
        $this->assertTrue(
            class_exists(\Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommerce::class),
            'Classe principal LknPaymentPixForWoocommerce deveria existir após o bootstrap.'
        );
    }

    /**
     * Verifica se a constante de versão foi definida.
     */
    public function test_plugin_version_constant_is_defined(): void
    {
        $this->assertTrue(
            defined('PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION'),
            'PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION deveria estar definida.'
        );
    }

    /**
     * Verifica se os gateways de pagamento estão registrados no WooCommerce.
     */
    public function test_payment_gateways_are_registered(): void
    {
        $gateways = WC()->payment_gateways()->payment_gateways();

        $this->assertArrayHasKey(
            'lkn_pix_for_woocommerce',
            $gateways,
            'Gateway Pix Key (lkn_pix_for_woocommerce) deveria estar registrado.'
        );
    }

    /**
     * Verifica se a classe do gateway Pix Key é instanciável.
     */
    public function test_pix_gateway_class_is_instantiable(): void
    {
        $gateway = new LknPaymentPixForWoocommercePix();

        $this->assertInstanceOf(
            LknPaymentPixForWoocommercePix::class,
            $gateway,
            'LknPaymentPixForWoocommercePix deveria ser instanciável.'
        );

        $this->assertSame(
            'lkn_pix_for_woocommerce',
            $gateway->id,
            'ID do gateway deveria ser lkn_pix_for_woocommerce.'
        );
    }
}
