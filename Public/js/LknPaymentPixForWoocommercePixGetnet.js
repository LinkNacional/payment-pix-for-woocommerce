(function ($) {
    'use strict';

    $(window).on('load', function () {
        let paymentTimer = null;
        let firstRequest = true;
        let time = 60;
        let attempt = 5;
        let activeButton = true;

        const apiUrl = phpVarsPixGetnet.apiUrl;

        // Main Pix status polling routine.
        async function checkPaymentStatus() {
            try {
                if (attempt !== 0) {
                    attempt -= 1;
                }
                $('.pixforwoo-qrcode-check-text').text(phpVarsPixGetnet.nextVerify + ' ' + attempt + '):');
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

                // Payment confirmed.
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
                    schedule.text(phpVarsPixGetnet.successPayment).css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-img');

                    $('.pixforwoo-qrcode-copy-container').remove();
                    $('.pixforwoo-qrcode-img').remove();

                    // Auto-refresh page if enabled.
                    if (phpVarsPixGetnet.autoRefresh) {
                        const delay = (phpVarsPixGetnet.autoRefreshDelay || 0) * 1000;
                        setTimeout(function () {
                            window.location.reload();
                        }, delay);
                    }

                    return true;
                }

                // Pix expired.
                if (response.status === 'expired') {
                    const checkPayment = $('.pixforwoo-qrcode-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-timer');
                    const donationId = $('#pixforwoo-qrcode-expiration-date').val();

                    checkPayment.text(phpVarsPixGetnet.expiredPaymentDate + ' ' + donationId);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPixGetnet.expiredPayment).css('font-size', '20px');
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

        // Try to find the block up to `attempts` times, one every `intervalMs`.
        function tryFindBlock(attempts, intervalMs, callback) {
            let count = 0;
            let interval = setInterval(function () {
                const block = document.getElementById('pixforwoo-getnet-block');
                if (block) {
                    clearInterval(interval);
                    callback(block);
                } else {
                    count++;
                    if (count >= attempts) {
                        clearInterval(interval);
                        callback(null);
                    }
                }
            }, intervalMs);
        }

        tryFindBlock(8, 1000, function (block) {
            if (block) {
                firstRequest = true;
                time = 60;
                attempt = 5;
                activeButton = true;

                setTimeout(function () {
                    paymentTimer = setInterval(function () {
                        if (firstRequest) {
                            firstRequest = false;
                            time = 60;
                            activeButton = true;
                        }

                        if (time > 0) {
                            time -= 1;
                        }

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
                                        time = 30;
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

                                            checkPayment.text(phpVarsPixGetnet.pixButton);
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
                }, 1000);

                // Copy button.
                const copyBtn = $('.pixforwoo-qrcode-copy-btn');
                copyBtn.on('click', function () {
                    const pixInput = $('.pixforwoo-qrcode-copy-input');
                    navigator.clipboard.writeText(pixInput.val());
                    copyBtn.text(phpVarsPixGetnet.copied);
                    copyBtn.prop('disabled', true).css({ 'background-color': '#28a428', cursor: 'not-allowed' });

                    setTimeout(function () {
                        copyBtn.prop('disabled', false)
                            .css({
                                'background-color': '#3A3A3A',
                                cursor: 'pointer'
                            });
                        copyBtn.text(phpVarsPixGetnet.copy);
                    }, 3000);
                });

                // Share.
                const shareBtn = $('.pixforwoo-qrcode-share-btn');
                shareBtn.on('click', function () {
                    const pixInput = $('.pixforwoo-qrcode-copy-input');
                    if (navigator.share) {
                        navigator.share({
                            title: phpVarsPixGetnet.shareTitle,
                            text: pixInput.val()
                        });
                    } else {
                        alert(phpVarsPixGetnet.shareError);
                    }
                });
            }
        });
    });

})(jQuery);
