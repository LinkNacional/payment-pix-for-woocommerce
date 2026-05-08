(function($) {
    'use strict';
    
    // Check if external CPF configuration exists
    if (typeof pixBradescoExternalFieldsConfig === 'undefined' || !pixBradescoExternalFieldsConfig.use_external_cpf_field) {
        return;
    }
    
    // Configuration for external CPF sources
    const externalCpfSource = pixBradescoExternalFieldsConfig.external_cpf_source;
    
    // Function to get CPF/CNPJ from external plugins
    function getExternalCpfValue() {
        let cpfValue = '';
        
        if (externalCpfSource === 'brazilian_fields') {
            // Try both CPF and CNPJ fields from Brazilian Fields plugin
            const cpfField = document.querySelector('#billing_cpf');
            const cnpjField = document.querySelector('#billing_cnpj');
            
            if (cpfField && cpfField.value) {
                cpfValue = cpfField.value.replace(/\D/g, '');
            } else if (cnpjField && cnpjField.value) {
                cpfValue = cnpjField.value.replace(/\D/g, '');
            }
        } else if (externalCpfSource === 'woo_better') {
            // Get value from Woo Better Calculator plugin
            const documentField = document.querySelector('#billing_document');
            
            if (documentField && documentField.value) {
                cpfValue = documentField.value.replace(/\D/g, '');
            }
        }
        
        return cpfValue;
    }
    
    // Function to update hidden field with external CPF value
    function updateExternalCpfField() {
        const externalCpfValue = getExternalCpfValue();
        const hiddenField = document.getElementById('external_pix_bradesco_cpf_cnpj');
        
        if (hiddenField) {
            hiddenField.value = externalCpfValue;
        }
    }
    
    // Monitor external fields for changes
    $(document).ready(function() {
        // Set up watchers for external fields based on source
        if (externalCpfSource === 'brazilian_fields') {
            // Watch both CPF and CNPJ fields
            $(document).on('change keyup blur', '#billing_cpf, #billing_cnpj', updateExternalCpfField);
        } else if (externalCpfSource === 'woo_better') {
            // Watch document field
            $(document).on('change keyup blur', '#billing_document', updateExternalCpfField);
        }
        
        // Initial update
        updateExternalCpfField();
    });
    
    // Update before form submission
    $('form.checkout').on('checkout_place_order_lkn_pix_for_woocommerce_bradesco', function() {
        updateExternalCpfField();
        return true;
    });
    
})(jQuery);
