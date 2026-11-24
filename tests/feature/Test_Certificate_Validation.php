<?php
/**
 * Feature: validação de certificados por conteúdo (C6, Bradesco, BB).
 *
 * Cobre o defeito em que o upload era recusado apenas por o arquivo
 * não ter extensão — os bancos enviam o par .crt/.key sem extensão.
 *
 * @package LknPaymentPixForWoocommerce
 */

use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixC6;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixBB;
use Lkn\PaymentPixForWoocommerce\Includes\LknPaymentPixForWoocommercePixBradesco;

class Test_Certificate_Validation extends WP_UnitTestCase
{
    private $tmp_files = array();

    public function tear_down()
    {
        foreach ($this->tmp_files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        $this->tmp_files = array();
        parent::tear_down();
    }

    /**
     * Cria um arquivo temporário com o conteúdo informado.
     */
    private function make_file($content, $name)
    {
        $path = wp_tempnam('lkn_test_cert_');
        file_put_contents($path, $content);
        $this->tmp_files[] = $path;

        return array(
            'size'     => filesize($path),
            'name'     => $name,
            'tmp_name' => $path,
        );
    }

    private function valid_cert_pem()
    {
        $key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
        $csr = openssl_csr_new(array('commonName' => 'teste.local'), $key, array('digest_alg' => 'sha256'));
        $cert = openssl_csr_sign($csr, null, $key, 365, array('digest_alg' => 'sha256'));
        openssl_x509_export($cert, $out);

        return $out;
    }

    private function valid_key_pem()
    {
        $key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
        openssl_pkey_export($key, $out);

        return $out;
    }

    private function invoke_validation($gateway_class, $file, $expected_type)
    {
        $method = new ReflectionMethod($gateway_class, 'certificate_upload_error');
        $gateway = new $gateway_class();

        // Retorna true quando o arquivo é aceito (mensagem de erro vazia)
        return $method->invoke($gateway, $file, $expected_type) === '';
    }

    public function gateway_provider()
    {
        return array(
            'c6'       => array(LknPaymentPixForWoocommercePixC6::class, 'crt', 'key'),
            'bradesco' => array(LknPaymentPixForWoocommercePixBradesco::class, 'cert', 'key'),
            'bb'       => array(LknPaymentPixForWoocommercePixBB::class, 'cert', 'key'),
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_accepts_certificate_without_extension($class, $cert_type)
    {
        $file = $this->make_file($this->valid_cert_pem(), 'crt_-_Davi_de_Souza');

        $this->assertTrue(
            $this->invoke_validation($class, $file, $cert_type),
            'Certificado PEM sem extensão deveria ser aceito'
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_accepts_private_key_without_extension($class, $cert_type, $key_type)
    {
        $file = $this->make_file($this->valid_key_pem(), 'key_-_Davi_de_Souza');

        $this->assertTrue(
            $this->invoke_validation($class, $file, $key_type),
            'Chave privada PEM sem extensão deveria ser aceita'
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_rejects_plain_text_as_certificate($class, $cert_type)
    {
        $file = $this->make_file('isto nao e um certificado', 'fake.crt');

        $this->assertFalse(
            $this->invoke_validation($class, $file, $cert_type),
            'Texto comum não pode passar como certificado'
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_rejects_plain_text_as_private_key($class, $cert_type, $key_type)
    {
        $file = $this->make_file('isto nao e uma chave', 'fake.key');

        $this->assertFalse(
            $this->invoke_validation($class, $file, $key_type),
            'Texto comum não pode passar como chave privada'
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_rejects_php_code_disguised_as_certificate($class, $cert_type)
    {
        $file = $this->make_file('<?php echo "hack"; ?>', 'malicioso.crt');

        $this->assertFalse(
            $this->invoke_validation($class, $file, $cert_type),
            'Arquivo com código PHP deve ser recusado'
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_rejects_empty_file($class, $cert_type)
    {
        $file = $this->make_file('', 'vazio.crt');

        $this->assertFalse(
            $this->invoke_validation($class, $file, $cert_type),
            'Arquivo vazio deve ser recusado'
        );
    }

    /**
     * @dataProvider gateway_provider
     */
    public function test_rejects_path_traversal_filename($class, $cert_type)
    {
        $file = $this->make_file($this->valid_cert_pem(), '../../etc/passwd');

        $this->assertFalse(
            $this->invoke_validation($class, $file, $cert_type),
            'Nome com path traversal deve ser recusado'
        );
    }

    /**
     * Extensão continua aceita quando o conteúdo é válido.
     *
     * @dataProvider gateway_provider
     */
    public function test_accepts_valid_pem_with_extension($class, $cert_type)
    {
        $file = $this->make_file($this->valid_cert_pem(), 'certificado.pem');

        $this->assertTrue(
            $this->invoke_validation($class, $file, $cert_type),
            'PEM válido com extensão .pem deve ser aceito'
        );
    }
}
