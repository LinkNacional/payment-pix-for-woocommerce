jQuery(document).ready(function($) {
    const clearLogsButton = $('#woocommerce_lkn_cielo_pix_for_woocommerce_clear_order_records');
    clearLogsButton?.val('Clear Logs');

    clearLogsButton?.on('click', function(e) {
        jQuery.ajax({
          type: 'DELETE',
          url: wpApiSettings.root + 'paymentPixCielo/clearOrderLogs',
          contentType: 'application/json',
          success: function (status) {
            location.reload()
          },
          error: function (error) {
            console.error(error)
          }
        })
    })
});