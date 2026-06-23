/**
 * JavaScript para máscaras PIX SICOOB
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
        initPixSicoobShortcode();
    });

    /**
     * Inicializa funcionalidades do shortcode PIX SICOOB
     */
    function initPixSicoobShortcode() {
        setupAdvancedMasks();
        setupFieldValidation();
        setupFormSubmission();
        setupAccessibilityFeatures();
        attachPixButtonEvents();
    }

    /**
     * Configurar máscaras avançadas
     */
    function setupAdvancedMasks() {
        // Máscara inteligente para CPF/CNPJ
        $(document).on('input', '.lkn-cpf-cnpj-mask', function(e) {
            applySmartCpfCnpjMask($(this), e);
        });
        $(document).on('blur', '.lkn-cpf-cnpj-mask', function(e) {
            applySmartCpfCnpjMask($(this), e);
        });

        // Máscara para outros campos se necessário
        $('.lkn-phone-mask').each(function() {
            applyPhoneMask($(this));
        });
    }

    /**
     * Aplica máscara inteligente CPF/CNPJ
     */
    function applySmartCpfCnpjMask(field, event) {
        let value = field.val();
        let cleanValue = value.replace(/[^\d]/g, '');
        let cursorPosition = field[0].selectionStart;
        let oldLength = value.length;
        
        // Determinar se é backspace
        const isBackspace = event.type === 'keyup' && event.keyCode === 8;
        
        if (isBackspace && cursorPosition <= oldLength) {
            // Permitir remoção de caracteres
            cleanValue = cleanValue.substring(0, cleanValue.length);
        }

        let maskedValue = '';
        
        if (cleanValue.length <= 11) {
            // Aplicar máscara de CPF: 000.000.000-00
            maskedValue = cleanValue;
            if (cleanValue.length > 3) {
                maskedValue = cleanValue.substring(0, 3) + '.' + cleanValue.substring(3);
            }
            if (cleanValue.length > 6) {
                maskedValue = maskedValue.substring(0, 7) + '.' + maskedValue.substring(7);
            }
            if (cleanValue.length > 9) {
                maskedValue = maskedValue.substring(0, 11) + '-' + maskedValue.substring(11);
            }
        } else {
            // Aplicar máscara de CNPJ: 00.000.000/0000-00
            cleanValue = cleanValue.substring(0, 14); // Limitar a 14 dígitos
            maskedValue = cleanValue;
            if (cleanValue.length > 2) {
                maskedValue = cleanValue.substring(0, 2) + '.' + cleanValue.substring(2);
            }
            if (cleanValue.length > 5) {
                maskedValue = maskedValue.substring(0, 6) + '.' + maskedValue.substring(6);
            }
            if (cleanValue.length > 8) {
                maskedValue = maskedValue.substring(0, 10) + '/' + maskedValue.substring(10);
            }
            if (cleanValue.length > 12) {
                maskedValue = maskedValue.substring(0, 15) + '-' + maskedValue.substring(15);
            }
        }

        // Calcular nova posição do cursor
        let newCursorPosition = cursorPosition;
        if (maskedValue.length > oldLength) {
            newCursorPosition++;
        } else if (maskedValue.length < oldLength) {
            newCursorPosition--;
        }

        field.val(maskedValue);
        
        // Restaurar posição do cursor
        if (field[0].setSelectionRange) {
            field[0].setSelectionRange(newCursorPosition, newCursorPosition);
        }

        // Validar em tempo real
        validateCpfCnpjField(field, cleanValue);
    }

    /**
     * Validar campo CPF/CNPJ
     */
    function validateCpfCnpjField(field, cleanValue) {
        let isValid = false;
        let fieldType = '';

        if (cleanValue.length === 11) {
            isValid = isValidCpf(cleanValue);
            fieldType = 'CPF';
        } else if (cleanValue.length === 14) {
            isValid = isValidCnpj(cleanValue);
            fieldType = 'CNPJ';
        } else if (cleanValue.length === 0) {
            // Campo vazio
            field.removeClass('valid invalid partial');
            return;
        } else {
            // Preenchimento parcial
            field.removeClass('valid invalid').addClass('partial');
            return;
        }

        // Atualizar classes CSS
        if (isValid) {
            field.removeClass('invalid partial').addClass('valid');
            field.data('field-type', fieldType);
        } else {
            field.removeClass('valid partial').addClass('invalid');
        }
    }

    /**
     * Validação avançada de CPF
     */
    function isValidCpf(cpf) {
        if (cpf.length !== 11) return false;
        
        // Eliminar números repetidos
        if (/^(\d)\1+$/.test(cpf)) return false;
        
        // Validar primeiro dígito
        let sum = 0;
        for (let i = 0; i < 9; i++) {
            sum += parseInt(cpf[i]) * (10 - i);
        }
        let firstDigit = 11 - (sum % 11);
        if (firstDigit > 9) firstDigit = 0;
        
        if (parseInt(cpf[9]) !== firstDigit) return false;
        
        // Validar segundo dígito
        sum = 0;
        for (let i = 0; i < 10; i++) {
            sum += parseInt(cpf[i]) * (11 - i);
        }
        let secondDigit = 11 - (sum % 11);
        if (secondDigit > 9) secondDigit = 0;
        
        return parseInt(cpf[10]) === secondDigit;
    }

    /**
     * Validação avançada de CNPJ
     */
    function isValidCnpj(cnpj) {
        if (cnpj.length !== 14) return false;
        
        // Eliminar números repetidos (só CNPJ numérico)
        if (/^\d+$/.test(cnpj) && /^(\d)\1+$/.test(cnpj)) return false;
        
        // Dígitos verificadores sempre numéricos
        if (!/^\d$/.test(cnpj[12]) || !/^\d$/.test(cnpj[13])) return false;
        
        // Valor alfanumérico: ord(char) - 48
        const charVal = i => cnpj.charCodeAt(i) - 48;
        
        // Validar primeiro dígito
        const weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        let sum = 0;
        for (let i = 0; i < 12; i++) {
            sum += charVal(i) * weights1[i];
        }
        let firstDigit = sum % 11;
        firstDigit = firstDigit < 2 ? 0 : 11 - firstDigit;
        
        if (parseInt(cnpj[12]) !== firstDigit) return false;
        
        // Validar segundo dígito
        const weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        sum = 0;
        for (let i = 0; i < 13; i++) {
            sum += charVal(i) * weights2[i];
        }
        let secondDigit = sum % 11;
        secondDigit = secondDigit < 2 ? 0 : 11 - secondDigit;
        
        return parseInt(cnpj[13]) === secondDigit;
    }

    /**
     * Aplicar máscara de telefone
     */
    function applyPhoneMask(field) {
        field.on('input', function() {
            let value = $(this).val().replace(/[^\d]/g, '');
            
            if (value.length <= 10) {
                // Telefone fixo: (00) 0000-0000
                value = value.replace(/(\d{2})(\d)/, '($1) $2');
                value = value.replace(/(\d{4})(\d)/, '$1-$2');
            } else {
                // Celular: (00) 00000-0000
                value = value.replace(/(\d{2})(\d)/, '($1) $2');
                value = value.replace(/(\d{5})(\d)/, '$1-$2');
            }
            
            $(this).val(value);
        });
    }

    /**
     * Configurar validação de campos
     */
    function setupFieldValidation() {
        // Validação ao sair do campo
        $(document).on('blur', '.lkn-cpf-cnpj-mask', function() {
            const field = $(this);
            const value = field.val().replace(/[^\d]/g, '');
            
            if (value.length > 0) {
                const isValid = (value.length === 11 && isValidCpf(value)) || 
                               (value.length === 14 && isValidCnpj(value));
                
                if (!isValid) {
                    showFieldError(field);
                } else {
                    hideFieldError(field);
                }
            }
        });

        // Validação ao focar no campo
        $(document).on('focus', '.lkn-cpf-cnpj-mask', function() {
            hideFieldError($(this));
        });
    }

    /**
     * Mostrar erro do campo
     */
    function showFieldError(field) {
        const value = field.val().replace(/[^\d]/g, '');
        let errorMessage = '';
        
        if (value.length === 11) {
            errorMessage = 'CPF inválido. Verifique os números digitados.';
        } else if (value.length === 14) {
            errorMessage = 'CNPJ inválido. Verifique os números digitados.';
        } else if (value.length > 0) {
            errorMessage = 'CPF deve ter 11 dígitos ou CNPJ deve ter 14 dígitos.';
        }
        
        let errorElement = field.siblings('.field-error');
        if (errorElement.length === 0) {
            errorElement = $('<div class="field-error"></div>');
            field.after(errorElement);
        }
        
        errorElement.text(errorMessage).show();
        field.addClass('invalid');
    }

    /**
     * Ocultar erro do campo
     */
    function hideFieldError(field) {
        field.siblings('.field-error').hide();
        field.removeClass('invalid');
    }

    /**
     * Configurar submissão do formulário
     */
    function setupFormSubmission() {
        // Validação no clique do botão "Finalizar pedido"
        $(document).on('click', '#place_order', function(e) {
            const $form = $(this).closest('form');
            const pixSicoobFields = $form.find('.lkn-cpf-cnpj-mask');
            let hasErrors = false;

            pixSicoobFields.each(function() {
                const field = $(this);
                const value = field.val().replace(/[^\d]/g, '');

                if (value.length > 0) {
                    const isValid = (value.length === 11 && isValidCpf(value)) ||
                                    (value.length === 14 && isValidCnpj(value));

                    if (!isValid) {
                        showFieldError(field);
                        hasErrors = true;
                    }
                }
            });

            if (hasErrors) {
                e.preventDefault();
                scrollToFirstError();
                return false;
            }
        });

        // Validação no evento WooCommerce antes do AJAX
        $('form.checkout').on('checkout_place_order', function() {
            const pixSicoobFields = $(this).find('.lkn-cpf-cnpj-mask');
            let hasErrors = false;

            pixSicoobFields.each(function() {
                const field = $(this);
                const value = field.val().replace(/[^\d]/g, '');

                if (value.length > 0) {
                    const isValid = (value.length === 11 && isValidCpf(value)) ||
                                    (value.length === 14 && isValidCnpj(value));

                    if (!isValid) {
                        showFieldError(field);
                        hasErrors = true;
                    }
                }
            });

            if (hasErrors) {
                scrollToFirstError();
                return false; // Impede o envio AJAX
            }
            return true;
        });
    }

    /**
     * Rolar para o primeiro erro
     */
    function scrollToFirstError() {
        const firstError = $('.field-error:visible').first();
        if (firstError.length) {
            $('html, body').animate({
                scrollTop: firstError.offset().top - 100
            }, 300);
        }
    }

    /**
     * Configurar recursos de acessibilidade
     */
    function setupAccessibilityFeatures() {
        // Adicionar aria-labels dinâmicos
        $(document).on('input', '.lkn-cpf-cnpj-mask', function() {
            const field = $(this);
            const value = field.val().replace(/[^\d]/g, '');
            
            if (value.length <= 11) {
                field.attr('aria-label', 'Campo CPF - ' + value.length + ' de 11 dígitos preenchidos');
            } else {
                field.attr('aria-label', 'Campo CNPJ - ' + value.length + ' de 14 dígitos preenchidos');
            }
        });

        // Anunciar mudanças importantes para leitores de tela
        $(document).on('change', '.lkn-cpf-cnpj-mask', function() {
            const field = $(this);
            const value = field.val().replace(/[^\d]/g, '');
            
            if (value.length === 11 && isValidCpf(value)) {
                announceToScreenReader('CPF válido inserido');
            } else if (value.length === 14 && isValidCnpj(value)) {
                announceToScreenReader('CNPJ válido inserido');
            }
        });
    }

    /**
     * Anunciar mensagem para leitores de tela
     */
    function announceToScreenReader(message) {
        let announcement = $('#screen-reader-announcement');
        if (announcement.length === 0) {
            announcement = $('<div id="screen-reader-announcement" class="sr-only" aria-live="polite" aria-atomic="true"></div>');
            $('body').append(announcement);
        }
        
        announcement.text(message);
        
        // Limpar após um tempo
        setTimeout(() => {
            announcement.text('');
        }, 1000);
    }

    /**
     * Configurar eventos do botão PIX
     */
    function attachPixButtonEvents() {
        var $button = $('#pix-shortcode-sicoob-generate-button');

        if (!$button.length) return;

        if (!$button.hasClass('pix-button-events-attached')) {
            $button.addClass('pix-button-events-attached');

            $button.on('click', function (e) {
                e.preventDefault();
                $('form.checkout').submit();
            });
        }
    }

    /**
     * Adicionar estilos CSS para feedback
     */
    function addFeedbackStyles() {
        if ($('#pix-sicoob-feedback-styles').length === 0) {
            const styles = `
                <style id="pix-sicoob-feedback-styles">
                    .field-feedback {
                        font-size: 12px;
                        margin-top: 5px;
                        padding: 5px 8px;
                        border-radius: 3px;
                        display: none;
                    }
                    
                    .field-feedback.info {
                        background: #e7f3ff;
                        color: #0066cc;
                        border-left: 3px solid #0066cc;
                    }
                    
                    .field-feedback.success {
                        background: #e8f5e8;
                        color: #28a745;
                        border-left: 3px solid #28a745;
                    }
                    
                    .field-feedback.error {
                        background: #ffe6e6;
                        color: #dc3545;
                        border-left: 3px solid #dc3545;
                    }
                    
                    .field-error {
                        color: #dc3545;
                        font-size: 12px;
                        margin-top: 5px;
                        display: none;
                    }
                    
                    .lkn-cpf-cnpj-mask.valid {
                        border-color: #28a745;
                        background-color: #f8fff8;
                    }
                    
                    .lkn-cpf-cnpj-mask.invalid {
                        border-color: #dc3545;
                        background-color: #fff8f8;
                    }
                    
                    .lkn-cpf-cnpj-mask.partial {
                        border-color: #ffc107;
                        background-color: #fffbf0;
                    }
                    
                    .sr-only {
                        position: absolute !important;
                        width: 1px !important;
                        height: 1px !important;
                        padding: 0 !important;
                        margin: -1px !important;
                        overflow: hidden !important;
                        clip: rect(0, 0, 0, 0) !important;
                        white-space: nowrap !important;
                        border: 0 !important;
                    }
                </style>
            `;
            $('head').append(styles);
        }
    }

    // Inicializar estilos
    addFeedbackStyles();

    /**
     * Re-inicializar eventos quando checkout for atualizado
     */
    $(document.body).on('updated_checkout', function () {
        initPixSicoobShortcode();
    });

})(jQuery);