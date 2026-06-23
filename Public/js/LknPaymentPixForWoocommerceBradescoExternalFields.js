(function($) {
    'use strict';

    const externalSelectors = '#billing_cpf, #billing_cnpj, #billing_document';

    function init() {
        const externalField = document.querySelector(externalSelectors);
        const container = document.querySelector('.lknPaymentPixForWoocommerceBradescoInputContainer');

        if (!externalField) {
            const hiddenInput = document.getElementById('external_pix_bradesco_cpf_cnpj');
            if (hiddenInput) {
                hiddenInput.remove();
            }
            const notice = document.getElementById('pix-bradesco-external-notice');
            if (notice) notice.remove();
            return;
        }

        const visibleField = document.getElementById('lknPaymentPixForWoocommerceBradescoInput');
        const label = container ? container.querySelector('label') : null;
        const helpText = document.getElementById('bradesco-cpf-cnpj-help');
        const hiddenField = document.getElementById('external_pix_bradesco_cpf_cnpj');

        if (visibleField) {
            visibleField.style.setProperty('display', 'none', 'important');
            visibleField.removeAttribute('required');
        }
        if (label) {
            label.style.setProperty('display', 'none', 'important');
        }
        if (helpText) {
            helpText.style.setProperty('display', 'none', 'important');
        }

        if (!document.getElementById('pix-bradesco-external-notice')) {
            const notice = document.createElement('p');
            notice.id = 'pix-bradesco-external-notice';
            notice.className = 'external-cpf-notice';
            notice.style.cssText = 'padding: 8px 0; font-size: 0.9em; color: #666; font-style: italic; text-align: center;';
            notice.textContent = 'O CPF/CNPJ será obtido do formulário acima.';
            if (container) {
                container.insertBefore(notice, container.firstChild);
            }
        }

        function getExternalValue() {
            const cpfField = document.querySelector('#billing_cpf');
            const cnpjField = document.querySelector('#billing_cnpj');
            const docField = document.querySelector('#billing_document');

            if (cpfField && cpfField.value) return cpfField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
            if (cnpjField && cnpjField.value) return cnpjField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
            if (docField && docField.value) return docField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
            return '';
        }

        function updateHiddenField() {
            if (hiddenField) {
                hiddenField.value = getExternalValue();
            }
        }

        $(document).off('change keyup blur', externalSelectors, updateHiddenField);
        $(document).on('change keyup blur', externalSelectors, updateHiddenField);
        updateHiddenField();
    }

    $(document).ready(init);
    $(document.body).on('updated_checkout payment_method_selected', init);

    $('form.checkout').on('checkout_place_order_lkn_pix_for_woocommerce_bradesco', function() {
        const hiddenField = document.getElementById('external_pix_bradesco_cpf_cnpj');
        if (hiddenField) {
            const cpfField = document.querySelector('#billing_cpf');
            const cnpjField = document.querySelector('#billing_cnpj');
            const docField = document.querySelector('#billing_document');

            if (cpfField && cpfField.value) hiddenField.value = cpfField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
            else if (cnpjField && cnpjField.value) hiddenField.value = cnpjField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
            else if (docField && docField.value) hiddenField.value = docField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        }
        return true;
    });

})(jQuery);
