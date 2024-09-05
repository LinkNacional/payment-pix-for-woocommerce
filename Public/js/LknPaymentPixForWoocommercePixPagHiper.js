window.jQuery(function ($) {
    lknPaymentPixForWoocommercePagHiperInput = document.querySelector('#lknPaymentPixForWoocommercePagHiperInput')
    if (lknPaymentPixForWoocommercePagHiperInput) {
        lknPaymentPixForWoocommercePagHiperInput.addEventListener('focus', function () {
            var inputValue = lknPaymentPixForWoocommercePagHiperInput.value;
            var maskedValue = applyMask(inputValue);
            lknPaymentPixForWoocommercePagHiperInput.value = maskedValue;
        });

        lknPaymentPixForWoocommercePagHiperInput.addEventListener('blur', function () {
            var inputValue = lknPaymentPixForWoocommercePagHiperInput.value;
            var maskedValue = applyMask(inputValue);
            lknPaymentPixForWoocommercePagHiperInput.value = maskedValue;
        });

        function applyMask(value) {
            if (value.length === 11) {
                return value.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
            } else if (value.length === 14) {
                return value.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
            } else {
                return value;
            }
        }
    }

    lknPaymentPixForWoocommercePixCodeButton = document.querySelector('#lknPaymentPixForWoocommercePixCodeButton')
    if (lknPaymentPixForWoocommercePixCodeButton) {
        // Armazena o texto original do botão
        let originalButtonText = lknPaymentPixForWoocommercePixCodeButton.textContent;
        lknPaymentPixForWoocommercePixCodeButton.addEventListener('click', function (e) {
            e.preventDefault();

            const linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
            linkInput.select()
            navigator.clipboard.writeText(linkInput.value)

            // Verifica se o texto do botão é o texto original antes de executar o código
            if (lknPaymentPixForWoocommercePixCodeButton.textContent === originalButtonText) {
                lknPaymentPixForWoocommercePixCodeButton.textContent = phpVariables.copiedText;
                setTimeout(function() {
                    lknPaymentPixForWoocommercePixCodeButton.textContent = originalButtonText;
                }, 1000);
            }
        });
    }
})