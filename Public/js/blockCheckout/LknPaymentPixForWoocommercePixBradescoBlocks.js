/**
 * JavaScript para Blocks PIX Bradesco
 * 
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Public/js/blockCheckout
 * @author     Link Nacional <contato@linknacional.com>
 */

const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
const { createElement } = window.wp.element;
const { __ } = window.wp.i18n;
const { decodeEntities } = window.wp.htmlEntities;

/**
 * Componente do campo CPF/CNPJ
 */
const CpfCnpjField = ({ value, onChange, hasError, errorMessage }) => {
    const handleInputChange = (event) => {
        const inputValue = event.target.value;
        const maskedValue = applyCpfCnpjMask(inputValue);
        onChange(maskedValue);
    };

    return createElement('div', {
        className: 'lkn-pix-bradesco-field'
    }, [
        createElement('label', {
            key: 'label',
            htmlFor: 'bradesco_cpf_cnpj_block',
            className: 'lkn-field-label'
        }, [
            __('CPF ou CNPJ', 'payment-pix-for-woocommerce'),
            createElement('span', {
                className: 'required',
                key: 'required'
            }, ' *')
        ]),
        createElement('input', {
            key: 'input',
            type: 'text',
            id: 'bradesco_cpf_cnpj_block',
            name: 'bradesco_cpf_cnpj',
            value: value || '',
            onChange: handleInputChange,
            placeholder: __('Digite seu CPF ou CNPJ', 'payment-pix-for-woocommerce'),
            className: `lkn-cpf-cnpj-input ${hasError ? 'error' : ''} ${isValidCpfCnpjValue(value) ? 'valid' : ''}`,
            maxLength: 18,
            required: true,
            'aria-describedby': hasError ? 'bradesco-cpf-cnpj-error' : null
        }),
        hasError && createElement('div', {
            key: 'error',
            id: 'bradesco-cpf-cnpj-error',
            className: 'lkn-field-error',
            role: 'alert'
        }, errorMessage),
        createElement('div', {
            key: 'description',
            className: 'lkn-field-description'
        }, __('Necessário para identificação no PIX Bradesco', 'payment-pix-for-woocommerce'))
    ]);
};

/**
 * Componente principal do PIX Bradesco
 */
const PixBradescoComponent = ({ billing, eventRegistration, emitResponse }) => {
    const { onPaymentSetup, onCheckoutValidation } = eventRegistration;
    const { responseTypes, noticeContexts } = emitResponse;

    const [cpfCnpj, setCpfCnpj] = React.useState('');
    const [fieldError, setFieldError] = React.useState('');

    // Validar em tempo real
    React.useEffect(() => {
        if (cpfCnpj && !isValidCpfCnpjValue(cpfCnpj)) {
            setFieldError(__('CPF ou CNPJ inválido', 'payment-pix-for-woocommerce'));
        } else {
            setFieldError('');
        }
    }, [cpfCnpj]);

    // Configurar validação no checkout
    React.useEffect(() => {
        const unsubscribeValidation = onCheckoutValidation(() => {
            if (!cpfCnpj) {
                return {
                    type: responseTypes.ERROR,
                    message: __('CPF ou CNPJ é obrigatório para PIX Bradesco', 'payment-pix-for-woocommerce'),
                    messageContext: noticeContexts.PAYMENTS
                };
            }

            if (!isValidCpfCnpjValue(cpfCnpj)) {
                return {
                    type: responseTypes.ERROR,
                    message: __('Por favor, insira um CPF ou CNPJ válido', 'payment-pix-for-woocommerce'),
                    messageContext: noticeContexts.PAYMENTS
                };
            }

            return {
                type: responseTypes.SUCCESS
            };
        });

        const unsubscribePaymentSetup = onPaymentSetup(() => {
            return {
                type: responseTypes.SUCCESS,
                meta: {
                    paymentMethodData: {
                        bradesco_cpf_cnpj: cpfCnpj
                    }
                }
            };
        });

        return () => {
            unsubscribeValidation();
            unsubscribePaymentSetup();
        };
    }, [cpfCnpj, onCheckoutValidation, onPaymentSetup, responseTypes, noticeContexts]);

    return createElement('div', {
        className: 'lkn-pix-bradesco-block-container'
    }, [
        createElement('div', {
            key: 'description',
            className: 'lkn-payment-description'
        }, lknPixBradescoBlocks.description || __('Pague com PIX através do Bradesco de forma rápida e segura.', 'payment-pix-for-woocommerce')),
        
        createElement(CpfCnpjField, {
            key: 'cpf-cnpj',
            value: cpfCnpj,
            onChange: setCpfCnpj,
            hasError: !!fieldError,
            errorMessage: fieldError
        }),

        createElement('div', {
            key: 'info',
            className: 'lkn-pix-info-block'
        }, [
            createElement('div', {
                key: 'features',
                className: 'lkn-pix-features'
            }, [
                createElement('span', {
                    key: 'instant',
                    className: 'lkn-pix-feature'
                }, [
                    createElement('span', { key: 'icon', className: 'feature-icon' }, '⚡'),
                    __('Instantâneo', 'payment-pix-for-woocommerce')
                ]),
                createElement('span', {
                    key: 'secure',
                    className: 'lkn-pix-feature'
                }, [
                    createElement('span', { key: 'icon', className: 'feature-icon' }, '🔒'),
                    __('Seguro', 'payment-pix-for-woocommerce')
                ]),
                createElement('span', {
                    key: 'available',
                    className: 'lkn-pix-feature'
                }, [
                    createElement('span', { key: 'icon', className: 'feature-icon' }, '🏦'),
                    __('24h/7dias', 'payment-pix-for-woocommerce')
                ])
            ])
        ])
    ]);
};

/**
 * Aplicar máscara CPF/CNPJ
 */
function applyCpfCnpjMask(value) {
    const cleanValue = value.replace(/[^\d]/g, '');
    
    if (cleanValue.length <= 11) {
        // Máscara CPF: 000.000.000-00
        return cleanValue
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    } else {
        // Máscara CNPJ: 00.000.000/0000-00
        return cleanValue
            .substring(0, 14)
            .replace(/(\d{2})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d)/, '$1/$2')
            .replace(/(\d{4})(\d{1,2})$/, '$1-$2');
    }
}

/**
 * Validar CPF/CNPJ
 */
function isValidCpfCnpjValue(value) {
    if (!value) return false;
    
    const cleanValue = value.replace(/[^\d]/g, '');
    
    if (cleanValue.length === 11) {
        return isValidCpf(cleanValue);
    } else if (cleanValue.length === 14) {
        return isValidCnpj(cleanValue);
    }
    
    return false;
}

/**
 * Validar CPF
 */
function isValidCpf(cpf) {
    if (cpf.length !== 11 || /^(\d)\1+$/.test(cpf)) {
        return false;
    }

    let sum = 0;
    for (let i = 0; i < 9; i++) {
        sum += parseInt(cpf[i]) * (10 - i);
    }
    let digit1 = 11 - (sum % 11);
    if (digit1 > 9) digit1 = 0;

    if (parseInt(cpf[9]) !== digit1) return false;

    sum = 0;
    for (let i = 0; i < 10; i++) {
        sum += parseInt(cpf[i]) * (11 - i);
    }
    let digit2 = 11 - (sum % 11);
    if (digit2 > 9) digit2 = 0;

    return parseInt(cpf[10]) === digit2;
}

/**
 * Validar CNPJ
 */
function isValidCnpj(cnpj) {
    if (cnpj.length !== 14 || /^(\d)\1+$/.test(cnpj)) {
        return false;
    }

    const weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    let sum = 0;
    for (let i = 0; i < 12; i++) {
        sum += parseInt(cnpj[i]) * weights1[i];
    }
    let digit1 = sum % 11;
    digit1 = digit1 < 2 ? 0 : 11 - digit1;

    if (parseInt(cnpj[12]) !== digit1) return false;

    const weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    sum = 0;
    for (let i = 0; i < 13; i++) {
        sum += parseInt(cnpj[i]) * weights2[i];
    }
    let digit2 = sum % 11;
    digit2 = digit2 < 2 ? 0 : 11 - digit2;

    return parseInt(cnpj[13]) === digit2;
}

/**
 * Configuração do método de pagamento
 */
const pixBradescoPaymentMethod = {
    name: 'lkn_pix_bradesco',
    label: createElement('span', {
        className: 'lkn-payment-method-label'
    }, [
        lknPixBradescoBlocks.title || __('PIX Bradesco', 'payment-pix-for-woocommerce'),
        createElement('img', {
            key: 'icon',
            src: lknPixBradescoBlocks.icon || '',
            alt: 'PIX',
            className: 'lkn-payment-icon',
            style: { marginLeft: '8px', height: '20px' }
        })
    ]),
    content: createElement(PixBradescoComponent),
    edit: createElement(PixBradescoComponent),
    canMakePayment: () => true,
    ariaLabel: __('PIX Bradesco', 'payment-pix-for-woocommerce'),
    supports: {
        features: lknPixBradescoBlocks.supports || ['products']
    }
};

// Registrar método de pagamento
registerPaymentMethod(pixBradescoPaymentMethod);

// Adicionar estilos CSS para os Blocks
document.addEventListener('DOMContentLoaded', function() {
    addBlockStyles();
});

function addBlockStyles() {
    if (document.getElementById('lkn-pix-bradesco-block-styles')) {
        return;
    }

    const styles = document.createElement('style');
    styles.id = 'lkn-pix-bradesco-block-styles';
    styles.textContent = `
        .lkn-pix-bradesco-block-container {
            max-width: 100%;
            margin: 16px 0;
        }

        .lkn-payment-description {
            margin-bottom: 16px;
            color: #666;
            font-size: 14px;
            line-height: 1.5;
        }

        .lkn-pix-bradesco-field {
            margin-bottom: 16px;
        }

        .lkn-field-label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }

        .lkn-field-label .required {
            color: #e74c3c;
        }

        .lkn-cpf-cnpj-input {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            box-sizing: border-box;
        }

        .lkn-cpf-cnpj-input:focus {
            outline: none;
            border-color: #fd7e14;
            box-shadow: 0 0 0 3px rgba(253, 126, 20, 0.1);
        }

        .lkn-cpf-cnpj-input.valid {
            border-color: #27ae60;
            background-color: #f8fff8;
        }

        .lkn-cpf-cnpj-input.error {
            border-color: #e74c3c;
            background-color: #fff5f5;
        }

        .lkn-field-error {
            margin-top: 6px;
            color: #e74c3c;
            font-size: 13px;
            font-weight: 500;
        }

        .lkn-field-description {
            margin-top: 6px;
            color: #666;
            font-size: 12px;
            font-style: italic;
        }

        .lkn-pix-info-block {
            margin-top: 16px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            border-left: 4px solid #fd7e14;
        }

        .lkn-pix-features {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
        }

        .lkn-pix-feature {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: #555;
            font-weight: 500;
        }

        .lkn-pix-feature .feature-icon {
            font-size: 16px;
        }

        .lkn-payment-method-label {
            display: flex;
            align-items: center;
            font-weight: 600;
        }

        .lkn-payment-icon {
            max-height: 20px;
            width: auto;
        }

        /* Responsivo */
        @media (max-width: 768px) {
            .lkn-pix-features {
                flex-direction: column;
                gap: 8px;
            }
            
            .lkn-cpf-cnpj-input {
                font-size: 16px; /* Previne zoom no iOS */
            }
        }

        /* Estados de focus para acessibilidade */
        .lkn-cpf-cnpj-input:focus-visible {
            outline: 2px solid #fd7e14;
            outline-offset: 2px;
        }

        /* Animações suaves */
        .lkn-pix-bradesco-field {
            transition: all 0.3s ease;
        }

        .lkn-field-error {
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            .lkn-payment-description,
            .lkn-field-description,
            .lkn-pix-feature {
                color: #ccc;
            }
            
            .lkn-field-label {
                color: #fff;
            }
            
            .lkn-cpf-cnpj-input {
                background: #333;
                border-color: #555;
                color: #fff;
            }
            
            .lkn-cpf-cnpj-input:focus {
                border-color: #fd7e14;
            }
            
            .lkn-pix-info-block {
                background: #2a2a2a;
            }
        }
    `;
    
    document.head.appendChild(styles);
}

// Função para debug (apenas em desenvolvimento)
if (typeof window !== 'undefined' && window.location.hostname === 'localhost') {
    window.lknPixBradescoBlockDebug = {
        applyCpfCnpjMask,
        isValidCpfCnpjValue,
        isValidCpf,
        isValidCnpj
    };
}