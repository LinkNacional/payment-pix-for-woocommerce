window.jQuery(function ($) {
    const lknPaymentPixForWoocommerceC6Input = document.querySelector('#lknPaymentPixForWoocommerceC6Input');
    if (lknPaymentPixForWoocommerceC6Input) {
        lknPaymentPixForWoocommerceC6Input.addEventListener('focus', function () {
            var inputValue = lknPaymentPixForWoocommerceC6Input.value;
            var maskedValue = applyMask(inputValue);
            lknPaymentPixForWoocommerceC6Input.value = maskedValue;
        });

        lknPaymentPixForWoocommerceC6Input.addEventListener('blur', function () {
            var inputValue = lknPaymentPixForWoocommerceC6Input.value;
            var maskedValue = applyMask(inputValue);
            lknPaymentPixForWoocommerceC6Input.value = maskedValue;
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

    const lknPaymentPixForWoocommercePixCodeButton = document.querySelector('#lknPaymentPixForWoocommercePixCodeButton');
    if (lknPaymentPixForWoocommercePixCodeButton) {
        let originalButtonText = lknPaymentPixForWoocommercePixCodeButton.textContent;
        lknPaymentPixForWoocommercePixCodeButton.addEventListener('click', function (e) {
            e.preventDefault();

            const linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput');
            linkInput.select();
            navigator.clipboard.writeText(linkInput.value);

            if (lknPaymentPixForWoocommercePixCodeButton.textContent === originalButtonText) {
                lknPaymentPixForWoocommercePixCodeButton.textContent = phpVariables.copiedText;
                setTimeout(function () {
                    lknPaymentPixForWoocommercePixCodeButton.textContent = originalButtonText;
                }, 1000);
            }
        });
    }
});