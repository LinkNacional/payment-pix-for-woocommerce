/**
 * JavaScript principal PIX Bradesco
 * 
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Public/js
 * @author     Link Nacional <contato@linknacional.com>
 */

(function($) {
    'use strict';

    /**
     * Inicialização quando DOM estiver pronto
     */
    $(document).ready(function() {
        initPixBradesco();
    });

    /**
     * Inicializa funcionalidades do PIX Bradesco
     */
    function initPixBradesco() {
        setupCheckoutValidation();
        setupFieldMasks();
        setupPixButton();
        setupPaymentStatusChecker();
    }

    /**
     * Configurar validação no checkout
     */
    function setupCheckoutValidation() {
        const form = $('form.checkout');
        
        if (form.length) {
            form.on('checkout_place_order_lkn_pix_bradesco', function() {
                return validatePixBradescoFields();
            });
        }

        // Validação em tempo real
        $(document).on('change blur', '#bradesco_cpf_cnpj', function() {
            validateCpfCnpj($(this));
        });
    }

    /**
     * Valida campos do PIX Bradesco
     */
    function validatePixBradescoFields() {
        const cpfCnpjField = $('#bradesco_cpf_cnpj');
        let isValid = true;

        // Limpar erros anteriores
        $('.lkn-pix-form .error-message').remove();
        cpfCnpjField.removeClass('invalid valid');

        if (cpfCnpjField.length && !cpfCnpjField.val().trim()) {
            showFieldError(cpfCnpjField, 'CPF ou CNPJ é obrigatório');
            isValid = false;
        } else if (cpfCnpjField.length && !validateCpfCnpj(cpfCnpjField)) {
            showFieldError(cpfCnpjField, 'CPF ou CNPJ inválido');
            isValid = false;
        }

        return isValid;
    }

    /**
     * Valida CPF/CNPJ
     */
    function validateCpfCnpj(field) {
        const value = field.val().replace(/[^\d]/g, '');
        let isValid = false;

        if (value.length === 11) {
            isValid = isValidCpf(value);
        } else if (value.length === 14) {
            isValid = isValidCnpj(value);
        }

        if (isValid) {
            field.addClass('valid').removeClass('invalid');
        } else if (value.length > 0) {
            field.addClass('invalid').removeClass('valid');
        } else {
            field.removeClass('valid invalid');
        }

        return isValid;
    }

    /**
     * Valida CPF
     */
    function isValidCpf(cpf) {
        if (cpf.length !== 11 || /^(\d)\1+$/.test(cpf)) {
            return false;
        }

        let sum = 0;
        let remainder;

        for (let i = 1; i <= 9; i++) {
            sum += parseInt(cpf.substring(i - 1, i)) * (11 - i);
        }

        remainder = (sum * 10) % 11;

        if (remainder === 10 || remainder === 11) {
            remainder = 0;
        }

        if (remainder !== parseInt(cpf.substring(9, 10))) {
            return false;
        }

        sum = 0;
        for (let i = 1; i <= 10; i++) {
            sum += parseInt(cpf.substring(i - 1, i)) * (12 - i);
        }

        remainder = (sum * 10) % 11;

        if (remainder === 10 || remainder === 11) {
            remainder = 0;
        }

        if (remainder !== parseInt(cpf.substring(10, 11))) {
            return false;
        }

        return true;
    }

    /**
     * Valida CNPJ
     */
    function isValidCnpj(cnpj) {
        if (cnpj.length !== 14) {
            return false;
        }

        // Elimina CNPJs inválidos conhecidos
        if (/^(\d)\1+$/.test(cnpj)) {
            return false;
        }

        let length = cnpj.length - 2;
        let numbers = cnpj.substring(0, length);
        let digits = cnpj.substring(length);
        let sum = 0;
        let pos = length - 7;

        for (let i = length; i >= 1; i--) {
            sum += numbers.charAt(length - i) * pos--;
            if (pos < 2) {
                pos = 9;
            }
        }

        let result = sum % 11 < 2 ? 0 : 11 - sum % 11;
        if (result != digits.charAt(0)) {
            return false;
        }

        length = length + 1;
        numbers = cnpj.substring(0, length);
        sum = 0;
        pos = length - 7;

        for (let i = length; i >= 1; i--) {
            sum += numbers.charAt(length - i) * pos--;
            if (pos < 2) {
                pos = 9;
            }
        }

        result = sum % 11 < 2 ? 0 : 11 - sum % 11;
        if (result != digits.charAt(1)) {
            return false;
        }

        return true;
    }

    /**
     * Mostra erro de campo
     */
    function showFieldError(field, message) {
        const errorElement = $('<span class="error-message">' + message + '</span>');
        field.after(errorElement);
        field.addClass('invalid');
    }

    /**
     * Configurar máscaras dos campos
     */
    function setupFieldMasks() {
        $(document).on('input', '.lkn-cpf-cnpj-mask', function() {
            applyCpfCnpjMask($(this));
        });
    }

    /**
     * Aplica máscara CPF/CNPJ
     */
    function applyCpfCnpjMask(field) {
        let value = field.val().replace(/[^\d]/g, '');
        
        if (value.length <= 11) {
            // Máscara CPF: 000.000.000-00
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
        } else {
            // Máscara CNPJ: 00.000.000/0000-00
            value = value.replace(/(\d{2})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d)/, '$1.$2');
            value = value.replace(/(\d{3})(\d)/, '$1/$2');
            value = value.replace(/(\d{4})(\d{1,2})$/, '$1-$2');
        }
        
        field.val(value);
    }

    /**
     * Configurar botão PIX
     */
    function setupPixButton() {
        $(document).on('click', '#bradesco-pix-button', function(e) {
            e.preventDefault();
            
            if (validatePixBradescoFields()) {
                highlightPixOption();
                scrollToCheckoutButton();
            }
        });
    }

    /**
     * Destaca opção PIX Bradesco
     */
    function highlightPixOption() {
        $('input[name="payment_method"][value="lkn_pix_bradesco"]').prop('checked', true);
        $('body').trigger('update_checkout');
        
        // Adicionar efeito visual
        const pixContainer = $('.lkn-pix-form');
        pixContainer.addClass('highlighted');
        
        setTimeout(() => {
            pixContainer.removeClass('highlighted');
        }, 2000);
    }

    /**
     * Rola até o botão de finalizar compra
     */
    function scrollToCheckoutButton() {
        const checkoutButton = $('#place_order');
        if (checkoutButton.length) {
            $('html, body').animate({
                scrollTop: checkoutButton.offset().top - 100
            }, 500);
        }
    }

    /**
     * Configurar verificação de status do pagamento
     */
    function setupPaymentStatusChecker() {
        if (typeof lknPixBradesco !== 'undefined' && lknPixBradesco.check_payment_nonce) {
            startPaymentStatusCheck();
        }
    }

    /**
     * Iniciar verificação de status
     */
    function startPaymentStatusCheck() {
        // Verificar apenas se estiver na página de agradecimento com QR Code
        if ($('#lkn-pix-bradesco-container').length) {
            setInterval(checkPaymentStatus, 10000); // Verificar a cada 10 segundos
        }
    }

    /**
     * Verificar status do pagamento via AJAX
     */
    function checkPaymentStatus() {
        const orderId = getOrderIdFromUrl();
        if (!orderId) return;

        $.ajax({
            url: lknPixBradesco.ajax_url,
            type: 'POST',
            data: {
                action: 'check_pix_bradesco_status',
                order_id: orderId,
                nonce: lknPixBradesco.check_payment_nonce
            },
            success: function(response) {
                if (response.success && response.data.status === 'paid') {
                    showPaymentSuccess();
                }
            },
            error: function() {
                console.error('Erro ao verificar status do pagamento');
            }
        });
    }

    /**
     * Obtém ID do pedido da URL
     */
    function getOrderIdFromUrl() {
        const urlParams = new URLSearchParams(window.location.search);
        return urlParams.get('order') || urlParams.get('order_id');
    }

    /**
     * Mostra sucesso do pagamento
     */
    function showPaymentSuccess() {
        const container = $('#lkn-pix-bradesco-container');
        const overlay = container.find('.lkn-pix-qr-overlay');
        const status = container.find('#pix-status');

        if (overlay.length) {
            overlay.fadeIn();
        }

        if (status.length) {
            status.html('<span class="status-icon">✅</span><span class="status-text">Pagamento confirmado!</span>');
            status.addClass('success');
        }

        // Recarregar página após alguns segundos
        setTimeout(() => {
            window.location.reload();
        }, 3000);
    }

    /**
     * Adicionar estilos CSS dinâmicos
     */
    function addDynamicStyles() {
        const styles = `
            <style>
                .lkn-pix-form.highlighted {
                    animation: pixHighlight 2s ease-in-out;
                }
                
                @keyframes pixHighlight {
                    0%, 100% { background-color: #f8f9fa; }
                    50% { background-color: #fff3cd; }
                }
                
                .lkn-pix-status.success {
                    background: rgba(40, 167, 69, 0.2);
                    color: #28a745;
                }
                
                .lkn-pix-form input.loading {
                    background-image: url('data:image/gif;base64,R0lGODlhEAAQAPIAAP///wAAAMLCwkJCQgAAAGJiYoKCgpKSkiH/C05FVFNDQVBFMi4wAwEAAAAh/hpDcmVhdGVkIHdpdGggYWpheGxvYWQuaW5mbwAh+QQJCgAAACwAAAAAEAAQAAADMwi63P4wyklrE2MIOggZnAdOmGYJRbExwroUmcG2LmDEwnHQLVsYOd2mBzkYDAdKa+dIAAAh+QQJCgAAACwAAAAAEAAQAAADNAi63P5OjCEgG4QMu7DmikRxQlFUYDEZIGBMRVsaqHwctXXf7WEYB4Ag1xjihkMZsiUkKhIAIfkECQoAAAAsAAAAABAAEAAAAzYIujIjK8pByJDMlFYvBoVjHA70GU7xSUJhmKtwHPAKzLO9HMaoKwJZ7Rf8AYPDDzKpZBqfvwQAIfkECQoAAAAsAAAAABAAEAAAAzMIumIlK8oyhpHsnFZfhYumCYUhDAQxRIdhHBGqRoKw0R8DYlJd8z0fMDgsGo/IpHI5TAAAIfkECQoAAAAsAAAAABAAEAAAAzIIunInK0rnZBTwGPNMgQwmdsNgXGJUlIWEuR5oWUIpz8pAEAMe6TwfwyYsGo/IpFKSAAAh+QQJCgAAACwAAAAAEAAQAAADMwi6IMKQORfjdOe82p4wGccc4CEuQradylesojEMBgsUc2G7sDX3lQGBMLAJibufbSlKAAAh+QQJCgAAACwAAAAAEAAQAAADMgi63P7wjRLEmvnrJmZfW1BCrQvuB2owHHiANgSmq87Wx+eEKmzYKXKrRjM0a2lI1lAAACH5BAkKAAAALAAAAAAQABAAAAMyCLrcvvCdUYDEYJ1YW8sYBEYV1HI0p5WKjQw4qUaE3WmS5OyGRcumuwF8IZyQcWUhJjAAACH5BAkKAAAALAAAAAAQABAAAAMyCLrcvvCdUYDEYJ1YW8sYBEYV1HI0p5WKjQw4qUaE3WmS5OyGRcumuwF8IZyQcWUhJjAAOw==');
                    background-repeat: no-repeat;
                    background-position: right 10px center;
                }
            </style>
        `;
        
        $('head').append(styles);
    }

    // Adicionar estilos ao carregar
    addDynamicStyles();

})(jQuery);