(function ($) {
  'use strict';

  function attachCpfCnpjEvents() {
    var $input = $('#lknPaymentPixForWoocommerceC6Input');

    if (!$input.length) return;

    if (!$input.hasClass('cpf-cnpj-events-attached')) {
      $input.addClass('cpf-cnpj-events-attached');

      $input.on('input', function () {
        var value = $input.val().replace(/\D/g, '');
        $input.val(value);
      });

      $input.on('blur', function () {
        var value = $input.val();
        var maskedValue = '';

        if (value.length === 11) {
          maskedValue = value.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
        } else if (value.length === 14) {
          maskedValue = value.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
        } else {
          maskedValue = value;
        }

        $input.val(maskedValue);
      });
    }
  }

  function attachPixButtonEvents() {
    var $button = $('#pix-shortcode-c6-generate-button');

    if (!$button.length) return;

    if (!$button.hasClass('pix-button-events-attached')) {
      $button.addClass('pix-button-events-attached');

      $button.on('click', function (e) {
        e.preventDefault();
        $('form.checkout').submit();
      });
    }
  }

  function init() {
    attachCpfCnpjEvents();
    attachPixButtonEvents();
  }

  // Bind on document ready so the button works on the first checkout render,
  // and again on `updated_checkout` for AJAX refreshes. WooCommerce only fires
  // `updated_checkout` on refresh, not on the initial page load, so relying on
  // it alone would leave the "generate Pix" button without a click handler.
  $(document).ready(init);
  $(document.body).on('updated_checkout', init);
})(jQuery);