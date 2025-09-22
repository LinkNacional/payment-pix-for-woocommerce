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

  function togglePlaceOrderButton() {
    var $pixButton = $('#pix-shortcode-generate-button');
    var $placeOrderButton = $('#place_order');

    if ($pixButton.length && $placeOrderButton.length) {
      $placeOrderButton.css('display', 'none');
    } else if ($placeOrderButton.length) {
      $placeOrderButton.css('display', '');
    }
  }

  function togglePixButtonByPaymentBox() {
    var $pixButton = $('#place_order');
    // Busca exatamente uma div com ambas as classes
    var $paymentBox = $('div.payment_box.payment_method_lkn_pix_for_woocommerce_c6');

    if ($pixButton.length && $paymentBox.length) {
      if ($paymentBox.css('display') === 'none') {
        $pixButton.show();
      } else {
        $pixButton.hide();
      }
    }
  }

  // Observer para detectar quando o input ou botão aparece
  var observer = new MutationObserver(function () {
    attachCpfCnpjEvents();
    togglePlaceOrderButton();
    togglePixButtonByPaymentBox();
  });

  observer.observe(document.body, { childList: true, subtree: true });

  $(document).ready(function () {
    attachCpfCnpjEvents();
    togglePlaceOrderButton();
    togglePixButtonByPaymentBox();

    // Observa mudanças na exibição do payment box
    setInterval(togglePixButtonByPaymentBox, 500);
  });

  $(document).on('click', '#pix-shortcode-generate-button', function () {
    var $placeOrderButton = $('#place_order');
    if ($placeOrderButton.length) {
      $placeOrderButton.trigger('click');
    }
  });
})(jQuery);