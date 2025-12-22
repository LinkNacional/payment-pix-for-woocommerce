document.addEventListener('DOMContentLoaded', function() {
    const clearLogsButton = document.querySelector('#woocommerce_lkn_cielo_pix_for_woocommerce_clear_order_records');
    
    if (clearLogsButton) {
        clearLogsButton.value = 'Clear Logs';

        clearLogsButton.addEventListener('click', function(e) {
            e.preventDefault();
            fetch('/wp-json/paymentPixCielo/clearOrderLogs', {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json'
                }
            })
            .then(response => {
                if (response.ok) {
                    location.reload();
                } else {
                    throw new Error('Erro na requisição');
                }
            })
            .catch(error => {
                console.error('Erro:', error);
            });
        });
    }
});