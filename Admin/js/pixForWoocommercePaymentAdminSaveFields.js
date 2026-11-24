jQuery(document).on('click', '.admin-gateway-submit-wrapper button', function (e) {
    // Intercepta o submit imediatamente: sem isto o form é enviado e a página recarrega
    e.preventDefault();

    // O formulário do gateway não tem id="mainform"; usa o form mais próximo do botão
    var form = jQuery(this).closest('form')[0] || document.querySelector('form#mainform');
    if (!form) {
        return;
    }

    // Primeiro verifica validação HTML5
    if (form.checkValidity && !form.checkValidity()) {
        var firstInvalidField = form.querySelector(':invalid');
        document.documentElement.style.scrollBehavior = 'smooth';
        if (firstInvalidField) {
            toggleBlockVisibility(firstInvalidField);
            firstInvalidField.scrollIntoView({ block: 'center' });

            setTimeout(function () {
                firstInvalidField.reportValidity();
                document.documentElement.style.scrollBehavior = 'auto';
            }, 300);
        }
        return;
    }

    var settings = {};
    var formData = new FormData();

    // Detecta automaticamente qual gateway está sendo usado
    var gatewayId = '';
    var actionSuffix = '';

    // Verifica se é C6, Cielo, Rede, SICOOB, Bradesco, PagHiper ou Pix base baseado nos campos existentes
    if (jQuery('[name^="woocommerce_lkn_pix_for_woocommerce_c6_"]').length > 0) {
        gatewayId = 'lkn_pix_for_woocommerce_c6';
        actionSuffix = 'c6';
    } else if (jQuery('[name^="woocommerce_lkn_cielo_pix_for_woocommerce_"]').length > 0) {
        gatewayId = 'lkn_cielo_pix_for_woocommerce';
        actionSuffix = 'cielo_pix';
    } else if (jQuery('[name^="woocommerce_lkn_rede_pix_for_woocommerce_"]').length > 0) {
        gatewayId = 'lkn_rede_pix_for_woocommerce';
        actionSuffix = 'rede_pix';
    } else if (jQuery('[name^="woocommerce_lkn_pix_for_woocommerce_sicoob_"]').length > 0) {
        gatewayId = 'lkn_pix_for_woocommerce_sicoob';
        actionSuffix = 'sicoob';
    } else if (jQuery('[name^="woocommerce_lkn_pix_bradesco_"]').length > 0) {
        gatewayId = 'lkn_pix_bradesco';
        actionSuffix = 'bradesco';
    } else if (jQuery('[name^="woocommerce_lkn_pix_bb_"]').length > 0) {
        gatewayId = 'lkn_pix_bb';
        actionSuffix = 'bb';
    } else if (jQuery('[name^="woocommerce_lkn_asaas_pix_for_woocommerce_"]').length > 0) {
        gatewayId = 'lkn_asaas_pix_for_woocommerce';
        actionSuffix = 'asaas';
    } else if (jQuery('[name^="woocommerce_lkn_getnet_pix_for_woocommerce_"]').length > 0) {
        gatewayId = 'lkn_getnet_pix_for_woocommerce';
        actionSuffix = 'getnet';
    } else if (jQuery('[name^="woocommerce_lkn_pix_for_woocommerce_paghiper_"]').length > 0) {
        gatewayId = 'lkn_pix_for_woocommerce_paghiper';
        actionSuffix = 'paghiper';
    } else if (jQuery('[name^="woocommerce_lkn_pix_for_woocommerce_"]').length > 0) {
        // Pix base — precisa vir por último pois o prefixo é genérico
        gatewayId = 'lkn_pix_for_woocommerce';
        actionSuffix = 'pix';
    }

    if (!gatewayId) {
        return;
    }

    // Pega todos os campos do formulário
    jQuery('form [name^="woocommerce_' + gatewayId + '_"]').each(function () {
        var name = jQuery(this).attr('name').replace('woocommerce_' + gatewayId + '_', '');
        // Strip [] suffix used by multiselect fields
        name = name.replace(/\[\]$/, '');
        var type = jQuery(this).attr('type');
        var isMultiple = jQuery(this).prop('multiple');
        if (type === 'checkbox') {
            settings[name] = jQuery(this).is(':checked') ? 'yes' : 'no';
        } else if (type === 'radio') {
            if (jQuery(this).is(':checked')) {
                settings[name] = jQuery(this).val();
            }
        } else if (isMultiple) {
            // <select multiple> — .val() returns an array
            settings[name] = jQuery(this).val() || [];
        } else if (type === 'file') {
            // Adiciona o arquivo ao FormData
            if (this.files && this.files.length > 0) {
                formData.append(name, this.files[0]);
                settings[name] = this.files[0].name;
                var fileName = this.files[0].name;
                var $wrapper = jQuery(this).closest('.admin-gateway-field-input-wrapper');
                var $fileCurrent = $wrapper.find('.admin-gateway-file-current');

                if ($fileCurrent.length) {
                    $fileCurrent.find('strong').text(fileName);
                } else {
                    // Cria o elemento do zero se não existir
                    var $newFileCurrent = jQuery(
                        '<div class="admin-gateway-file-current">' +
                        '<span>' + (pixAdminFieldsL10n.lastFileUploaded || 'Last file uploaded: ') + ' <strong>' + fileName + '</strong></span>' +
                        '</div>'
                    );
                    // Insere logo após o campo file
                    jQuery(this).after($newFileCurrent);
                }
            }
        } else {
            settings[name] = jQuery(this).val();
        }
    });

    // Adiciona settings ao FormData como JSON
    formData.append('settings', JSON.stringify(settings));

    // SECURITY: Use pre-generated secure nonce based on gateway type
    var nonce = null;
    if (actionSuffix === 'c6' && typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.save_settings) {
        nonce = pixC6AdminNonces.save_settings;
    } else if (actionSuffix === 'rede_pix' && typeof pixRedeAdminNonces !== 'undefined' && pixRedeAdminNonces.save_settings) {
        nonce = pixRedeAdminNonces.save_settings;
    } else if (actionSuffix === 'cielo_pix' && typeof pixCieloAdminNonces !== 'undefined' && pixCieloAdminNonces.save_settings) {
        nonce = pixCieloAdminNonces.save_settings;
    } else if (actionSuffix === 'sicoob' && typeof pixSicoobAdminNonces !== 'undefined' && pixSicoobAdminNonces.save_settings) {
        nonce = pixSicoobAdminNonces.save_settings;
    } else if (actionSuffix === 'bradesco' && typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.save_settings) {
        nonce = pixBradescoAdminNonces.save_settings;
    } else if (actionSuffix === 'bb' && typeof pixBBAdminNonces !== 'undefined' && pixBBAdminNonces.save_settings) {
        nonce = pixBBAdminNonces.save_settings;
    } else if (actionSuffix === 'asaas' && typeof pixAsaasAdminNonces !== 'undefined' && pixAsaasAdminNonces.save_settings) {
        nonce = pixAsaasAdminNonces.save_settings;
    } else if (actionSuffix === 'getnet' && typeof pixGetnetAdminNonces !== 'undefined' && pixGetnetAdminNonces.save_settings) {
        nonce = pixGetnetAdminNonces.save_settings;
    } else if (actionSuffix === 'paghiper' && typeof pixPagHiperAdminNonces !== 'undefined' && pixPagHiperAdminNonces.save_settings) {
        nonce = pixPagHiperAdminNonces.save_settings;
    } else if (actionSuffix === 'pix' && typeof pixPixAdminNonces !== 'undefined' && pixPixAdminNonces.save_settings) {
        nonce = pixPixAdminNonces.save_settings;
    }
    
    if (!nonce) {
        alert(pixAdminFieldsL10n.nonceNotFound || 'Security error: nonce not found!');
        return;
    }

    formData.append('_ajax_nonce', nonce);
    formData.append('action', 'lkn_pix_for_woocommerce_' + actionSuffix + '_save_settings');

    // Salva os dados e arquivos usando o nonce seguro
    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false
    })
    .success(function(response) {
        // WordPress retornou success: true
        if (response.success) {
            alert(response.data.message || (pixAdminFieldsL10n.settingsSaved || 'Settings saved successfully!'));
            
            // WEBHOOK: Refresh webhook status indicator after save (C6, SICOOB and Bradesco)
            if ((actionSuffix === 'c6' || actionSuffix === 'sicoob' || actionSuffix === 'bradesco' || actionSuffix === 'bb' || actionSuffix === 'asaas') && typeof updateWebhookStatusFromServer === 'function') {
                updateWebhookStatusFromServer();
            }
        } else {
            alert((pixAdminFieldsL10n.errorPrefix || 'Error: ') + (response.data.message || (pixAdminFieldsL10n.errorSaving || 'An error occurred while saving settings.')));
        }
    })
    .error(function(xhr) {
        const response = xhr.responseJSON;
        const message = response?.data?.message || (pixAdminFieldsL10n.unexpectedError || 'An unexpected error occurred.');
        
        console.error('Erro AJAX:', xhr.status, message);
        alert('Erro: ' + message);
    });
});

// Bloqueia submit via Enter
jQuery('form').on('keydown', function (e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        return false;
    }
});


jQuery('form').on('change input', function () {
    window.onbeforeunload = null;
    window.removeEventListener('beforeunload', function () { });
    jQuery(window).off('beforeunload');
});

jQuery(document).ready(function ($) {
    $('#pix_expiration_minutes').on('input', function () {
        var val = $(this).val();

        // Se for letra, retorna para 1440
        if (isNaN(val) || /[a-zA-Z]/.test(val)) {
            $(this).val(1440);
            return;
        }

        // Se for menor que 1 ou vazio, retorna para 1
        if (parseInt(val) < 1 || val === '') {
            $(this).val(1);
        }
    });
});

function toggleBlockVisibility(input) {
    // Encontra o bloco que contém o campo vazio
    var $fieldBlock = jQuery(input).closest('.admin-gateway-block');
    var blockId = $fieldBlock.attr('id');

    // Se o bloco não estiver ativo, ativa ele
    if (!$fieldBlock.hasClass('active')) {
        // Remove active de todos os blocos e links
        jQuery('.admin-gateway-block').removeClass('active');
        jQuery('.admin-gateway-title-link').removeClass('active');

        // Ativa o bloco correto
        $fieldBlock.addClass('active');

        // Ativa o link correspondente
        jQuery('.admin-gateway-title-link[data-target="' + blockId + '"]').addClass('active');
    }
}