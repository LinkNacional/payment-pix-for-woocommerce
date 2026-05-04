(function ($) {
    'use strict';

    $(window).on('load', function () {
        let paymentTimer = null;
        let firstRequest = true;
        let time = 60;
        let attempt = 5;
        let activeButton = true;

        const apiUrl = phpVarsPixSicoob.apiUrl;

        // Função principal de verificação do Pix SICOOB
        async function checkPaymentStatus() {
            try {
                if (attempt !== 0) {
                    attempt -= 1;
                }
                $('.pixforwoo-qrcode-sicoob-check-text').text(phpVarsPixSicoob.nextVerify + ' ' + attempt + '):');
                const pixOrderId = $('#pixforwoo-qrcode-sicoob-donation-id').val();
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

                // Lógica para status concluída (SICOOB usa 'FINALIZADO_SUCESSO')
                if (response.estado === 'FINALIZADO_SUCESSO') {
                    const checkPayment = $('.pixforwoo-qrcode-sicoob-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-sicoob-timer');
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
                    schedule.text(phpVarsPixSicoob.successPayment).css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-sicoob-img');

                    $('.pixforwoo-qrcode-sicoob-copy-container').remove();
                    $('.pixforwoo-qrcode-sicoob-img').remove();
                    return true;
                }

                // Lógica para status rejeitado (SICOOB usa 'FINALIZADO_REJEICAO')
                if (response.estado === 'FINALIZADO_REJEICAO') {
                    const checkPayment = $('.pixforwoo-qrcode-sicoob-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-sicoob-timer');
                    const donationId = $('#pixforwoo-qrcode-sicoob-expiration-date').val();

                    checkPayment.text(phpVarsPixSicoob.rejectedPaymentDate + ' ' + donationId);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPixSicoob.rejectedPayment).css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-img');

                    $('.pixforwoo-qrcode-copy-container').remove();
                    $('.pixforwoo-qrcode-img').remove();
                    return true;
                }

                // Lógica para status expirado
                if (response.status === 'expired') {
                    const checkPayment = $('.pixforwoo-qrcode-sicoob-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-sicoob-timer');
                    const donationId = $('#pixforwoo-qrcode-sicoob-expiration-date').val();

                    checkPayment.text(phpVarsPixSicoob.expiredPaymentDate + ' ' + donationId);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPixSicoob.expiredPayment).css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-sicoob-img');

                    $('.pixforwoo-qrcode-sicoob-copy-container').remove();
                    $('.pixforwoo-qrcode-sicoob-img').remove();
                    return true;
                }

                return false;
            } catch (error) {
                console.error('SICOOB PIX Error:', error);
                return false;
            }
        }

        // Função para tentar encontrar o bloco até 7 vezes, uma vez a cada 1 segundo
        function tryFindBlock(attempts, intervalMs, callback) {
            let count = 0;
            let interval = setInterval(function () {
                const block = document.getElementById('pixforwoo-sicoob-block');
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

        // Chama a função de busca 8 vezes, uma a cada 1 segundo
        tryFindBlock(8, 1000, function (block) {
            if (block) {
                // Configurar eventos para o bloco SICOOB encontrado
                setupSicoobPixEvents();
            }
        });

        function setupSicoobPixEvents() {
            // TIMER VISUAL: Inicia temporizador de 60s para 0s (igual ao C6)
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

                    const schedule = $('#pixforwoo-qrcode-sicoob-timer');
                    schedule.text(time + 's');

                    if (time === 0) {
                        if (activeButton) {
                            const checkPayment = $('.pixforwoo-qrcode-sicoob-payment-check-btn');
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

                                        checkPayment.text(phpVarsPixSicoob.pixButton);
                                    }, 7000);
                                }
                            });
                        }
                        // Verificação automática quando timer chega a 0
                        checkPaymentStatus();
                        if (attempt !== 0) {
                            time = 30;
                        } else {
                            time = 0;
                            clearInterval(paymentTimer);
                            const schedule = $('#pixforwoo-qrcode-sicoob-timer');
                            schedule.text('');
                        }
                    }
                }, 1000);
            }, 1000);

            // Event listener para botão de copiar PIX
            $('body').on('click', '.pixforwoo-qrcode-sicoob-copy-btn', function (e) {
                e.preventDefault();
                
                const pixCode = $('.pixforwoo-qrcode-sicoob-copy-input').val();
                if (pixCode) {
                    // Tentar usar a API moderna do clipboard
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(pixCode).then(() => {
                            showCopyFeedback($(this), true);
                        }).catch(() => {
                            // Fallback para método legado
                            fallbackCopyToClipboard(pixCode, $(this));
                        });
                    } else {
                        // Fallback para método legado
                        fallbackCopyToClipboard(pixCode, $(this));
                    }
                }
            });
        }

        // Função para mostrar feedback da cópia
        function showCopyFeedback(button, success) {
            const originalText = button.text();
            const feedbackText = success ? 
                (phpVarsPixSicoob.copiedSuccess || 'Copiado!') : 
                (phpVarsPixSicoob.copyError || 'Erro ao copiar');
            
            button.text(feedbackText);
            button.css('background-color', success ? '#28a745' : '#dc3545');
            
            setTimeout(() => {
                button.text(originalText);
                button.css('background-color', '');
            }, 2000);
        }

        // Método fallback para copiar texto
        function fallbackCopyToClipboard(text, button) {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            textArea.style.top = '-999999px';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            
            try {
                const successful = document.execCommand('copy');
                showCopyFeedback(button, successful);
            } catch (err) {
                console.error('Fallback copy failed:', err);
                showCopyFeedback(button, false);
            } finally {
                document.body.removeChild(textArea);
            }
        }

        // Rate limiting para requisições SICOOB (1 por segundo)
        let lastRequestTime = 0;
        const originalAjax = $.ajax;
        
        $.ajax = function(options) {
            // Aplicar rate limiting apenas para endpoints SICOOB
            if (options.url && options.url.includes('verify_sicoob_pix_status')) {
                const now = Date.now();
                const timeSinceLastRequest = now - lastRequestTime;
                
                if (timeSinceLastRequest < 1000) {
                    // Atrasar a requisição para respeitar o rate limit
                    return new Promise((resolve, reject) => {
                        setTimeout(() => {
                            lastRequestTime = Date.now();
                            originalAjax(options).then(resolve).catch(reject);
                        }, 1000 - timeSinceLastRequest);
                    });
                }
                
                lastRequestTime = now;
            }
            
            return originalAjax(options);
        };
    });

    // Tratamento de erros globais para SICOOB
    $(document).ajaxError(function(event, xhr, settings, thrownError) {
        if (settings.url && settings.url.includes('sicoob')) {
            console.warn('SICOOB API Error:', {
                url: settings.url,
                status: xhr.status,
                error: thrownError,
                responseText: xhr.responseText
            });
            
            // Mostrar mensagem amigável para o usuário se necessário
            if (xhr.status === 429) {
                $('.pixforwoo-qrcode-check-text').text('Limite de requisições atingido. Aguarde...');
            }
        }
    });

})(jQuery);