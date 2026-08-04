jQuery(document).ready(function ($) {
    $('.admin-gateway-title-link').on('click', function (e) {
        e.preventDefault();
        var target = $(this).data('target');
        $('.admin-gateway-title-link').removeClass('active');
        $(this).addClass('active');
        $('.admin-gateway-block').removeClass('active');
        $('#' + target).addClass('active');
    });
    // Exibe o primeiro bloco por padrão
    $('.admin-gateway-title-link.active').trigger('click');

    // Toggle readonly on auto_refresh_delay when auto_refresh_on_payment checkbox changes
    var $checkbox = $('#auto_refresh_on_payment');
    var $delayInput = $('#auto_refresh_delay');

    if ($checkbox.length && $delayInput.length) {
        function toggleRefreshDelay() {
            if ($checkbox.is(':checked')) {
                $delayInput.removeAttr('readonly');
                $delayInput.removeClass('admin-gateway-readonly-disabled');
            } else {
                $delayInput.attr('readonly', 'readonly');
                $delayInput.addClass('admin-gateway-readonly-disabled');
                $delayInput.val('0');
            }
        }

        $checkbox.on('change', toggleRefreshDelay);
        toggleRefreshDelay();
    }

    // Toggle BB certificate fields based on environment (sandbox doesn't support mTLS)
    var $bbEnv = $('#environment');
    var $bbCertBlock = $('[data-field="certificate_cert"]');

    if ($bbEnv.length && $bbCertBlock.length) {
        function toggleBBCertFields() {
            if ($bbEnv.val() === 'sandbox') {
                $bbCertBlock.hide();
            } else {
                $bbCertBlock.show();
            }
        }

        $bbEnv.on('change', toggleBBCertFields);
        toggleBBCertFields();
    }
});