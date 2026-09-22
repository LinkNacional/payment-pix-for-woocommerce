(function ($) {
  'use strict';

  function attachPixButtonEvents() {
    var $button = $('#pix-shortcode-getnet-generate-button');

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
    attachPixButtonEvents();
  }

  // Bind on document ready so the button works on the first checkout render,
  // and again on `updated_checkout` for AJAX refreshes. WooCommerce only fires
  // `updated_checkout` on refresh, not on the initial page load, so relying on
  // it alone would leave the "generate Pix" button without a click handler.
  $(document).ready(init);
  $(document.body).on('updated_checkout', init);
})(jQuery);
