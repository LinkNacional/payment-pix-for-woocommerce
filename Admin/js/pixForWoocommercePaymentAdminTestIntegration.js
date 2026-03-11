jQuery(document).ready(function ($) {
    $('#test_integration').on('click', function (e) {
        e.preventDefault();

        // Pega os campos necessários
        var client_id = $('#client_id').val();
        var client_secret = $('#client_secret').val();
        var pix_key = $('#pix_key').val();
        var environment = $('#environment').val() || 'sandbox';

        // Cria ou seleciona a div de resultado
        var $resultDiv = $('#pix-test-integration-result');
        if (!$resultDiv.length) {
            $resultDiv = $('<div id="pix-test-integration-result"></div>');
            $('#test_integration').after($resultDiv);
        }
        $resultDiv.html('<span>Testing integration...</span>');

        // SECURITY: Use pre-generated secure nonce instead of AJAX call
        var nonce = null;
        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.test_integration) {
            nonce = pixC6AdminNonces.test_integration;
        }
        
        if (!nonce) {
            $resultDiv.html('<span class="pix-test-integration-error">Security error: nonce not found.</span>');
            return;
        }

        // Faz a requisição AJAX principal com o nonce seguro
        $.post(ajaxurl, {
            action: 'pixforwoo_test_c6_pix_charge',
            client_id: client_id,
            client_secret: client_secret,
            pix_key: pix_key,
            environment: environment,
            pixforwoo_nonce: nonce
        }, function (response) {
            $resultDiv.empty();
            if (response.success && response.data.status === 'success') {
                var img = $('<img />', {
                        src: response.data.qrcode_url,
                        alt: 'Pix QRCode',
                        class: 'pix-test-integration-qrcode'
                    });
                    $resultDiv.append('<span>PIX successfully created!</span><br/>');
                    $resultDiv.append(img);
                } else {
                    var errorMsg = response.data && response.data.message ? response.data.message : 'Unknown error.';
                    $resultDiv.append('<span class="pix-test-integration-error">' + errorMsg + '</span>');
                }
            }).fail(function () {
                $resultDiv.html('<span class="pix-test-integration-error">AJAX request failed.</span>');
            });
    });
});