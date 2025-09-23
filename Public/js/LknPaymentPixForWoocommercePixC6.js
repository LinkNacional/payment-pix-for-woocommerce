(function ($) {
    'use strict';

    $(window).on('load', function () {
        let pixC6BlockFound = false;
        let paymentTimer = null;
        let firstRequest = true;
        let time = 15;
        let attempt = 5;
        let activeButton = true;

        // Ajuste para sua API de verificação
        const apiUrl = wpApiSettings.root + 'pixforwoo/verify_c6_pix_status';

        // Função principal de verificação do Pix
        async function checkPaymentStatus() {
            try {
                if (attempt !== 0) {
                    attempt -= 1;
                }
                $('.pixforwoo-qrcode-check-text').text(phpVarsPix.nextVerify + ' ' + attempt + '):');
                const pixOrderId = $('#pixforwoo-qrcode-donation-id').val();
                const response = await $.ajax({
                    url: apiUrl,
                    type: 'GET',
                    headers: {
                        Accept: 'application/json'
                    },
                    data: {
                        orderId: pixOrderId
                    }
                });

                // Lógica para status concluída
                if (response.status === 'concluida') {
                    const checkPayment = $('.pixforwoo-qrcode-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-timer');
                    const now = new Date();
                    const formattedDate = now.getFullYear() + '/' +
                        String(now.getMonth() + 1).padStart(2, '0') + '/' +
                        String(now.getDate()).padStart(2, '0') + ' ' +
                        String(now.getHours()).padStart(2, '0') + ':' +
                        String(now.getMinutes()).padStart(2, '0') + ':' +
                        String(now.getSeconds()).padStart(2, '0');

                    checkPayment.text(formattedDate);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPix.successPayment).css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-img');

                    $('.pixforwoo-qrcode-copy-container').remove();
                    $('.pixforwoo-qrcode-img').remove();
                    return true;
                }

                // Lógica para status expirado
                if (response.status === 'expired') {
                    const checkPayment = $('.pixforwoo-qrcode-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-timer');
                    // Pega o valor do input hidden
                    const donationId = $('#pixforwoo-qrcode-expiration-date').val();

                    checkPayment.text(phpVarsPix.expiredPaymentDate + ' ' + donationId);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPix.expiredPayment).css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-img');

                    $('.pixforwoo-qrcode-copy-container').remove();
                    $('.pixforwoo-qrcode-img').remove();
                    return true;
                }

                return false;
            } catch (error) {
                console.error('Error:', error);
                return false;
            }
        }

        // Observer para detectar o componente Pix C6 Block
        const observer = new MutationObserver(function () {
            const block = document.getElementById('pixforwoo-c6-block');
            if (block) {
                if (!pixC6BlockFound) {
                    console.log('Pix C6 Block found!');
                    pixC6BlockFound = true;

                    observer.disconnect();

                    // Inicia o timer de pagamento apenas quando o bloco é encontrado
                    firstRequest = true;
                    time = 15;
                    attempt = 5;
                    activeButton = true;

                    setTimeout(function () {
                        paymentTimer = setInterval(function () {
                            console.log('chameiiii')
                            if (firstRequest) {
                                firstRequest = false;
                                time = 15;
                                activeButton = true;
                            }

                            time -= 1;

                            const schedule = $('#pixforwoo-qrcode-timer');
                            schedule.text(time + 's');

                            if (time === 0) {
                                if (activeButton) {
                                    const checkPayment = $('.pixforwoo-qrcode-payment-check-btn');
                                    checkPayment.prop('disabled', false).css({ 'background-color': '#3A3A3A', cursor: 'pointer' }).addClass('back_hover_button');
                                    activeButton = false;

                                    checkPayment.on('click', async function () {
                                        const now = new Date();
                                        const formattedDate = now.getFullYear() + '/' +
                                            String(now.getMonth() + 1).padStart(2, '0') + '/' +
                                            String(now.getDate()).padStart(2, '0') + ' ' +
                                            String(now.getHours()).padStart(2, '0') + ':' +
                                            String(now.getMinutes()).padStart(2, '0') + ':' +
                                            String(now.getSeconds()).padStart(2, '0');

                                        checkPayment.text(formattedDate);
                                        checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                                        const result = await checkPaymentStatus();
                                        if (attempt !== 0) {
                                            time = 10;
                                        } else {
                                            time = 0;
                                            clearInterval(paymentTimer);
                                            if (result === false) {
                                                schedule.text('');
                                            }
                                        }
                                        if (result === false) {
                                            setTimeout(function () {
                                                checkPayment.prop('disabled', false)
                                                    .css({
                                                        'background-color': '#3A3A3A',
                                                        cursor: 'pointer'
                                                    }).addClass('back_hover_button');

                                                checkPayment.text(phpVarsPix.pixButton);
                                            }, 7000);
                                        }
                                    });
                                }
                                checkPaymentStatus();
                                if (attempt !== 0) {
                                    time = 30;
                                } else {
                                    time = 0;
                                    clearInterval(paymentTimer);
                                    schedule.text('');
                                }
                            }
                        }, 1000);
                    }, 4000)

                    // Botão copiar
                    const copyBtn = $('.pixforwoo-qrcode-copy-btn');
                    copyBtn.on('click', function () {
                        const pixInput = $('.pixforwoo-qrcode-copy-input');
                        navigator.clipboard.writeText(pixInput.val());
                        copyBtn.text(phpVarsPix.copied);
                        copyBtn.prop('disabled', true).css({ 'background-color': '#28a428', cursor: 'not-allowed' });

                        setTimeout(function () {
                            copyBtn.prop('disabled', false)
                                .css({
                                    'background-color': '#3A3A3A',
                                    cursor: 'pointer'
                                });
                            copyBtn.text(phpVarsPix.copy);
                        }, 3000);
                    });

                    // Compartilhar
                    const shareBtn = $('.pixforwoo-qrcode-share-btn');
                    shareBtn.on('click', function () {
                        const pixInput = $('.pixforwoo-qrcode-copy-input');
                        if (navigator.share) {
                            navigator.share({
                                title: phpVarsPix.shareTitle,
                                text: pixInput.val()
                            });
                        } else {
                            alert(phpVarsPix.shareError);
                        }
                    });
                }
            } else {
                // Se o bloco não existe, para tudo
                pixC6BlockFound = false;
                if (paymentTimer) {
                    clearInterval(paymentTimer);
                    paymentTimer = null;
                }
            }
        });

        // Observa mudanças no body
        observer.observe(document.body, { childList: true, subtree: true });
    });

})(jQuery);