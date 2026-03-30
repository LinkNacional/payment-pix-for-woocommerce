/**
 * JavaScript admin PIX Bradesco
 * Extensão do arquivo de testes de integração admin existente
 * 
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Admin/js
 * @author     Link Nacional <contato@linknacional.com>
 */

(function($) {
    'use strict';

    /**
     * Inicializar quando DOM estiver pronto
     */
    $(document).ready(function() {
        initBradescoAdminFunctions();
    });

    /**
     * Inicializar funcionalidades admin do Bradesco
     */
    function initBradescoAdminFunctions() {
        setupBradescoTestIntegration();
        setupBradescoWebhookRegistration();
        setupBradescoSettingsValidation();
        setupBradescoCertificateUpload();
    }

    /**
     * Configurar teste de integração Bradesco
     */
    function setupBradescoTestIntegration() {
        const testButton = $('#test_integration');
        const resultContainer = $('#bradesco_test_result');

        if (testButton.length) {
            testButton.on('click', function(e) {
                e.preventDefault();
                performBradescoIntegrationTest(testButton, resultContainer);
            });
        }
    }

    /**
     * Executar teste de integração
     */
    function performBradescoIntegrationTest(button, resultContainer) {
        // Validar campos obrigatórios antes do teste
        const requiredFields = [
            'woocommerce_lkn_pix_bradesco_client_id',
            'woocommerce_lkn_pix_bradesco_client_secret',
            'woocommerce_lkn_pix_bradesco_pix_key'
        ];

        const missingFields = requiredFields.filter(fieldId => {
            const field = $('#' + fieldId);
            return !field.val() || field.val().trim() === '';
        });

        if (missingFields.length > 0) {
            showTestResult(resultContainer, {
                success: false,
                message: 'Por favor, preencha todos os campos obrigatórios antes de testar a integração.',
                type: 'error'
            });
            return;
        }

        // SECURITY: Use pre-generated secure nonce
        var nonce = null;
        if (typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.test_integration) {
            nonce = pixBradescoAdminNonces.test_integration;
        }
        
        if (!nonce) {
            showTestResult(resultContainer, {
                success: false,
                message: 'Erro de segurança: nonce não encontrado.',
                type: 'error'
            });
            return;
        }

        // Mostrar loading
        button.prop('disabled', true);
        button.html('<span class="spinner is-active"></span> Testando...');
        resultContainer.removeClass('success error info').addClass('testing');

        // Fazer requisição AJAX
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'pixforwoo_test_bradesco_integration',
                pixforwoo_nonce: nonce,
                // Enviar configurações atuais
                environment: $('#woocommerce_lkn_pix_bradesco_environment').val(),
                client_id: $('#woocommerce_lkn_pix_bradesco_client_id').val(),
                client_secret: $('#woocommerce_lkn_pix_bradesco_client_secret').val(),
                pix_key: $('#woocommerce_lkn_pix_bradesco_pix_key').val(),
                certificate_pfx: $('#woocommerce_lkn_pix_bradesco_certificate_pfx').data('content') || '',
                certificate_password: $('#woocommerce_lkn_pix_bradesco_certificate_password').val()
            },
            success: function(response) {
                if (response.success) {
                    showTestResult(resultContainer, {
                        success: true,
                        message: response.data.message,
                        details: response.data.details,
                        type: 'success'
                    });
                } else {
                    showTestResult(resultContainer, {
                        success: false,
                        message: response.data.message || 'Erro na comunicação com o servidor',
                        type: 'error'
                    });
                }
            },
            error: function(xhr, status, error) {
                console.error('Erro AJAX:', error);
                showTestResult(resultContainer, {
                    success: false,
                    message: 'Erro de comunicação: ' + error,
                    type: 'error'
                });
            },
            complete: function() {
                // Restaurar botão
                button.prop('disabled', false);
                button.html('Testar Integração');
                resultContainer.removeClass('testing');
            }
        });
    }

    /**
     * Configurar registro de webhook
     */
    function setupBradescoWebhookRegistration() {
        const registerButton = $('#register_bradesco_webhook');
        const resultContainer = $('#bradesco_webhook_result');
        const statusIndicator = $('#bradesco_webhook_status');

        if (registerButton.length) {
            registerButton.on('click', function(e) {
                e.preventDefault();
                registerBradescoWebhook(registerButton, resultContainer, statusIndicator);
            });
        }
    }

    /**
     * Registrar webhook no Bradesco
     */
    function registerBradescoWebhook(button, resultContainer, statusIndicator) {
        // Validar configurações antes de registrar webhook
        const requiredFields = [
            'woocommerce_lkn_pix_bradesco_client_id',
            'woocommerce_lkn_pix_bradesco_client_secret',
            'woocommerce_lkn_pix_bradesco_pix_key'
        ];

        const missingFields = requiredFields.filter(fieldId => {
            const field = $('#' + fieldId);
            return !field.val() || field.val().trim() === '';
        });

        if (missingFields.length > 0) {
            showWebhookResult(resultContainer, {
                success: false,
                message: 'Configure todas as credenciais antes de registrar o webhook.',
                type: 'error'
            });
            return;
        }

        // SECURITY: Use pre-generated secure nonce
        var nonce = null;
        if (typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.register_webhook) {
            nonce = pixBradescoAdminNonces.register_webhook;
        }
        
        if (!nonce) {
            showWebhookResult(resultContainer, {
                success: false,
                message: 'Erro de segurança: nonce não encontrado.',
                type: 'error'
            });
            return;
        }

        // Mostrar loading
        button.prop('disabled', true);
        button.html('<span class="spinner is-active"></span> Registrando...');
        resultContainer.removeClass('success error info').addClass('registering');

        // Fazer requisição AJAX
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'pixforwoo_register_bradesco_webhook',
                pixforwoo_nonce: nonce,
                environment: $('#woocommerce_lkn_pix_bradesco_environment').val(),
                client_id: $('#woocommerce_lkn_pix_bradesco_client_id').val(),
                client_secret: $('#woocommerce_lkn_pix_bradesco_client_secret').val(),
                pix_key: $('#woocommerce_lkn_pix_bradesco_pix_key').val(),
                certificate_pfx: $('#woocommerce_lkn_pix_bradesco_certificate_pfx').data('content') || '',
                certificate_password: $('#woocommerce_lkn_pix_bradesco_certificate_password').val()
            },
            success: function(response) {
                if (response.success) {
                    showWebhookResult(resultContainer, {
                        success: true,
                        message: response.data.message,
                        type: 'success'
                    });
                    
                    // Atualizar status indicator
                    updateWebhookStatus(statusIndicator, true);
                } else {
                    showWebhookResult(resultContainer, {
                        success: false,
                        message: response.data.message || 'Erro ao registrar webhook',
                        type: 'error'
                    });
                }
            },
            error: function(xhr, status, error) {
                console.error('Erro AJAX webhook:', error);
                showWebhookResult(resultContainer, {
                    success: false,
                    message: 'Erro de comunicação: ' + error,
                    type: 'error'
                });
            },
            complete: function() {
                // Restaurar botão
                button.prop('disabled', false);
                button.html('Registrar Webhook');
                resultContainer.removeClass('registering');
            }
        });
    }

    /**
     * Mostrar resultado do teste
     */
    function showTestResult(container, result) {
        if (!container || !container.length) return;

        let html = '';
        let className = result.success ? 'success' : 'error';

        html += '<div class="test-result-content">';
        html += '<span class="result-icon">' + (result.success ? '✅' : '❌') + '</span>';
        html += '<span class="result-message">' + escapeHtml(result.message) + '</span>';
        html += '</div>';

        // Adicionar detalhes se disponíveis
        if (result.details && typeof result.details === 'object') {
            html += '<div class="test-result-details">';
            for (const [key, value] of Object.entries(result.details)) {
                html += '<div class="detail-item">';
                html += '<strong>' + escapeHtml(key) + ':</strong> ';
                html += '<span>' + escapeHtml(value) + '</span>';
                html += '</div>';
            }
            html += '</div>';
        }

        container
            .removeClass('success error info testing')
            .addClass(className)
            .html(html)
            .slideDown();

        // Auto-hide após 10 segundos para resultados de sucesso
        if (result.success) {
            setTimeout(() => {
                container.slideUp();
            }, 10000);
        }
    }

    /**
     * Mostrar resultado do webhook
     */
    function showWebhookResult(container, result) {
        if (!container || !container.length) return;

        const html = '<span class="webhook-result-icon">' + 
                    (result.success ? '✅' : '❌') + 
                    '</span>' + 
                    '<span class="webhook-result-message">' + 
                    escapeHtml(result.message) + 
                    '</span>';

        const className = result.success ? 'success' : 'error';

        container
            .removeClass('success error info registering')
            .addClass(className)
            .html(html)
            .fadeIn();

        // Auto-hide após 8 segundos
        setTimeout(() => {
            container.fadeOut();
        }, 8000);
    }

    /**
     * Atualizar status do webhook
     */
    function updateWebhookStatus(indicator, isRegistered) {
        if (!indicator || !indicator.length) return;

        const statusText = isRegistered ? 'Registrado' : 'Não Registrado';
        const statusClass = isRegistered ? 'registered' : 'not-registered';

        indicator.find('.status-indicator')
                .removeClass('registered not-registered')
                .addClass(statusClass);

        indicator.find('.status-text').text(statusText);

        // Adicionar efeito de destaque
        indicator.addClass('updated');
        setTimeout(() => {
            indicator.removeClass('updated');
        }, 2000);
    }

    /**
     * Validação de configurações em tempo real
     */
    function setupBradescoSettingsValidation() {
        // Validar chave PIX
        $('#woocommerce_lkn_pix_bradesco_pix_key').on('blur', function() {
            validateBradescoPixKey($(this));
        });

        // Validar Client ID
        $('#woocommerce_lkn_pix_bradesco_client_id').on('blur', function() {
            validateBradescoClientId($(this));
        });

        // Validar expiração
        $('#woocommerce_lkn_pix_bradesco_expiry_minutes').on('change', function() {
            validateBradescoExpiryMinutes($(this));
        });
    }

    /**
     * Validar chave PIX Bradesco
     */
    function validateBradescoPixKey(field) {
        const value = field.val().trim();
        const feedbackContainer = field.siblings('.field-validation');

        // Remover feedback anterior
        feedbackContainer.remove();

        if (value === '') {
            return; // Campo vazio é válido (será validado como obrigatório)
        }

        let isValid = false;
        let message = '';

        // Validar formato da chave PIX
        if (isValidEmail(value)) {
            isValid = true;
            message = '✅ Email válido como chave PIX';
        } else if (isValidCPF(value.replace(/[^\d]/g, ''))) {
            isValid = true;
            message = '✅ CPF válido como chave PIX';
        } else if (isValidCNPJ(value.replace(/[^\d]/g, ''))) {
            isValid = true;
            message = '✅ CNPJ válido como chave PIX';
        } else if (isValidPhone(value.replace(/[^\d]/g, ''))) {
            isValid = true;
            message = '✅ Telefone válido como chave PIX';
        } else if (isValidRandomKey(value)) {
            isValid = true;
            message = '✅ Chave aleatória válida';
        } else {
            isValid = false;
            message = '❌ Formato de chave PIX inválido';
        }

        // Adicionar feedback visual
        const feedback = $('<div class="field-validation ' + (isValid ? 'valid' : 'invalid') + '">' + message + '</div>');
        field.after(feedback);
    }

    /**
     * Validar Client ID
     */
    function validateBradescoClientId(field) {
        const value = field.val().trim();
        
        if (value && value.length < 10) {
            const feedback = $('<div class="field-validation invalid">❌ Client ID deve ter pelo menos 10 caracteres</div>');
            field.siblings('.field-validation').remove();
            field.after(feedback);
        } else if (value) {
            const feedback = $('<div class="field-validation valid">✅ Client ID válido</div>');
            field.siblings('.field-validation').remove();
            field.after(feedback);
        }
    }

    /**
     * Validar minutos de expiração
     */
    function validateBradescoExpiryMinutes(field) {
        const value = parseInt(field.val());
        
        field.siblings('.field-validation').remove();
        
        if (value < 1) {
            field.val(1);
            const feedback = $('<div class="field-validation warning">⚠️ Valor mínimo: 1 minuto</div>');
            field.after(feedback);
        } else if (value > 1440) {
            field.val(1440);
            const feedback = $('<div class="field-validation warning">⚠️ Valor máximo: 1440 minutos (24h)</div>');
            field.after(feedback);
        }
    }

    /**
     * Configurar upload de certificados
     */
    function setupBradescoCertificateUpload() {
        // File upload para certificados
        $('input[type="file"][id*="bradesco_certificate"]').on('change', function() {
            handleCertificateUpload($(this));
        });
    }

    /**
     * Manipular upload de certificado
     */
    function handleCertificateUpload(fileInput) {
        const file = fileInput[0].files[0];
        
        if (!file) return;

        const allowedExtensions = ['crt', 'pem', 'key'];
        const fileExtension = file.name.split('.').pop().toLowerCase();

        if (!allowedExtensions.includes(fileExtension)) {
            alert('Tipo de arquivo não permitido. Use apenas .crt, .pem ou .key');
            fileInput.val('');
            return;
        }

        // Mostrar feedback de upload
        const feedback = $('<div class="upload-feedback">📁 Arquivo selecionado: ' + file.name + '</div>');
        fileInput.siblings('.upload-feedback').remove();
        fileInput.after(feedback);

        // Ler arquivo para validação básica
        const reader = new FileReader();
        reader.onload = function(e) {
            const content = e.target.result;
            
            // Validação básica do conteúdo
            if (fileExtension === 'crt' || fileExtension === 'pem') {
                if (!content.includes('BEGIN CERTIFICATE') && !content.includes('BEGIN PUBLIC KEY')) {
                    feedback.removeClass('success').addClass('warning')
                           .html('⚠️ Arquivo pode não ser um certificado válido');
                }
            } else if (fileExtension === 'key') {
                if (!content.includes('BEGIN PRIVATE KEY') && !content.includes('BEGIN RSA PRIVATE KEY')) {
                    feedback.removeClass('success').addClass('warning')
                           .html('⚠️ Arquivo pode não ser uma chave privada válida');
                }
            }
            
            // Armazenar conteúdo para uso posterior
            fileInput.data('content', btoa(content));
        };
        
        reader.readAsText(file);
    }

    /**
     * Funções auxiliares de validação
     */
    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }

    function isValidCPF(cpf) {
        if (cpf.length !== 11) return false;
        if (/^(\d)\1{10}$/.test(cpf)) return false;
        
        let sum = 0;
        for (let i = 0; i < 9; i++) {
            sum += parseInt(cpf[i]) * (10 - i);
        }
        let digit1 = (sum * 10) % 11;
        if (digit1 === 10) digit1 = 0;
        
        sum = 0;
        for (let i = 0; i < 10; i++) {
            sum += parseInt(cpf[i]) * (11 - i);
        }
        let digit2 = (sum * 10) % 11;
        if (digit2 === 10) digit2 = 0;
        
        return digit1 === parseInt(cpf[9]) && digit2 === parseInt(cpf[10]);
    }

    function isValidCNPJ(cnpj) {
        if (cnpj.length !== 14) return false;
        if (/^(\d)\1{13}$/.test(cnpj)) return false;
        
        // Primeiro dígito verificador
        let sum = 0;
        const weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        for (let i = 0; i < 12; i++) {
            sum += parseInt(cnpj[i]) * weights1[i];
        }
        let digit1 = sum % 11 < 2 ? 0 : 11 - (sum % 11);
        
        // Segundo dígito verificador
        sum = 0;
        const weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        for (let i = 0; i < 13; i++) {
            sum += parseInt(cnpj[i]) * weights2[i];
        }
        let digit2 = sum % 11 < 2 ? 0 : 11 - (sum % 11);
        
        return digit1 === parseInt(cnpj[12]) && digit2 === parseInt(cnpj[13]);
    }

    function isValidPhone(phone) {
        // Validar telefone brasileiro (10 ou 11 dígitos)
        return phone.length >= 10 && phone.length <= 11;
    }

    function isValidRandomKey(key) {
        // Chave aleatória PIX (UUID format)
        const re = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
        return re.test(key);
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

})(jQuery);