<?php
/**
 * Smoke de i18n: prova que o .mo compilado renderiza em pt_BR.
 *
 * Carrega o .mo pelo caminho direto e verifica as strings novas da 1.14.3,
 * que e o que foi traduzido nesta rodada.
 *
 * @package LknPaymentPixForWoocommerce
 */

class Test_I18n_Smoke extends WP_UnitTestCase
{
    private const DOMAIN = 'payment-gateway-pix-for-woocommerce';

    private function mo_path()
    {
        return dirname(__DIR__, 2) . '/languages/' . self::DOMAIN . '-pt_BR.mo';
    }

    public function test_mo_file_exists_and_compiled()
    {
        $this->assertFileExists($this->mo_path(), 'O .mo pt_BR precisa existir');
    }

    public function test_new_certificate_strings_render_in_pt_br()
    {
        $this->assertTrue(
            load_textdomain(self::DOMAIN, $this->mo_path()),
            'Falha ao carregar o .mo'
        );

        $this->assertSame(
            'Não foi possível ler o arquivo de certificado enviado.',
            __('Could not read the uploaded certificate file.', self::DOMAIN)
        );
        $this->assertSame(
            'O arquivo enviado não é um certificado X.509 válido no formato PEM.',
            __('The uploaded file is not a valid X.509 certificate in PEM format.', self::DOMAIN)
        );
        $this->assertSame(
            'O arquivo enviado não é uma chave privada PEM válida.',
            __('The uploaded file is not a valid PEM private key.', self::DOMAIN)
        );

        unload_textdomain(self::DOMAIN);
    }

    public function test_plugin_description_renders_in_pt_br()
    {
        $this->assertTrue(load_textdomain(self::DOMAIN, $this->mo_path()));

        $this->assertSame(
            'Este método de pagamento oferece aos seus clientes a conveniência de '
            . 'realizar pagamentos rápidos e seguros usando o PIX, o sistema de pagamento '
            . 'instantâneo do Brasil.',
            __(
                "This payment method offers your customers the convenience of making quick "
                . "and secure payments using PIX, Brazil's instant payment system.",
                self::DOMAIN
            )
        );

        unload_textdomain(self::DOMAIN);
    }

    /**
     * Prova que a traducao antiga do mesmo texto nao vazou para a string nova
     * (o que aconteceria se o msgmerge tivesse deixado fuzzy).
     */
    public function test_no_fuzzy_fallback_leaked()
    {
        $this->assertTrue(load_textdomain(self::DOMAIN, $this->mo_path()));

        $this->assertNotSame(
            'Falha ao enviar o arquivo de certificado.',
            __('Could not read the uploaded certificate file.', self::DOMAIN),
            'A traducao nao pode ser a antiga (fuzzy nao limpo)'
        );

        unload_textdomain(self::DOMAIN);
    }
}
