(function ($) {
    'use strict';

    $(window).on('load', function () {
        let paymentTimer = null;
        let firstRequest = true;
        let time = 60;
        let attempt = 5;
        let activeButton = true;

        const apiUrl = typeof phpVarsPixBradesco !== 'undefined' ? phpVarsPixBradesco.apiUrl : '';

        // Função principal de verificação do Pix BRADESCO
        async function checkPaymentStatus() {
            try {
                if (attempt !== 0) {
                    attempt -= 1;
                }
                $('.pixforwoo-qrcode-bradesco-check-text').text((phpVarsPixBradesco?.nextVerify || 'Next verification in (Number of attempts:') + ' ' + attempt + '):');
                const pixOrderId = $('#pixforwoo-qrcode-bradesco-donation-id').val();
                
                if (!pixOrderId || !apiUrl) {
                    return false;
                }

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

                // BRADESCO PIX - Status conforme documentação oficial: ATIVA, CONCLUIDA, REMOVIDA_PELO_USUARIO_RECEBEDOR, REMOVIDA_PELO_PSP
                // Backend converted já para lowercase: 'ativa', 'concluida', 'removida_pelo_usuario_recebedor', 'removida_pelo_psp'
                if (response.status === 'concluida') {
                    const checkPayment = $('.pixforwoo-qrcode-bradesco-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-bradesco-timer');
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
                    schedule.text(phpVarsPixBradesco?.successPayment || 'Payment successful!').css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-bradesco-img');

                    $('.pixforwoo-qrcode-bradesco-copy-container').remove();
                    $('.pixforwoo-qrcode-bradesco-img').remove();
                    return true;
                }

                // BRADESCO PIX - Status de cancelamento/remoção conforme documentação
                if (response.status === 'removida_pelo_usuario_recebedor' || response.status === 'removida_pelo_psp') {
                    const checkPayment = $('.pixforwoo-qrcode-bradesco-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-bradesco-timer');
                    const donationId = $('#pixforwoo-qrcode-bradesco-expiration-date').val();

                    checkPayment.text((phpVarsPixBradesco?.cancelledPaymentDate || 'Cancelled on:') + ' ' + donationId);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPixBradesco?.cancelledPayment || 'PIX cancelled').css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-bradesco-img');

                    $('.pixforwoo-qrcode-bradesco-copy-container').remove();
                    $('.pixforwoo-qrcode-bradesco-img').remove();
                    return true;
                }

                // BRADESCO PIX - Status expirado (tratamento via cron backend, mas pode chegar via API)
                if (response.status === 'expired' || response.status === 'cancelled') {
                    const checkPayment = $('.pixforwoo-qrcode-bradesco-payment-check-btn');
                    const schedule = $('#pixforwoo-qrcode-bradesco-timer');
                    const donationId = $('#pixforwoo-qrcode-bradesco-expiration-date').val();

                    checkPayment.text((phpVarsPixBradesco?.expiredPaymentDate || 'Expired on:') + ' ' + donationId);
                    checkPayment.prop('disabled', true).css({ 'background-color': '#D9D9D9', cursor: 'not-allowed' }).removeClass('back_hover_button');
                    clearInterval(paymentTimer);
                    schedule.text(phpVarsPixBradesco?.expiredPayment || 'PIX expired').css('font-size', '20px');
                    const clonedSchedule = schedule.clone();
                    clonedSchedule.insertAfter('.pixforwoo-qrcode-bradesco-img');

                    $('.pixforwoo-qrcode-bradesco-copy-container').remove();
                    $('.pixforwoo-qrcode-bradesco-img').remove();
                    return true;
                }

                // BRADESCO PIX - Status ativa (aguardando pagamento) - não faz nada, continua verificando
                if (response.status === 'ativa') {
                    // PIX ainda ativo, aguardando pagamento - continuar verificações
                    return false;
                }

                return false;
            } catch (error) {
                console.error('BRADESCO PIX Error:', error);
                return false;
            }
        }

        // Função para tentar encontrar o bloco até 7 vezes, uma vez a cada 1 segundo
        function tryFindBlock(attempts, intervalMs, callback) {
            let count = 0;
            let interval = setInterval(function () {
                const block = document.getElementById('pixforwoo-bradesco-block');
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
                // Configurar eventos para o bloco BRADESCO encontrado
                setupBradescoPixEvents();
            }
        });

        function setupBradescoPixEvents() {
            // TIMER VISUAL: Inicia temporizador de 60s para 0s (igual ao SICOOB)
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

                    const schedule = $('#pixforwoo-qrcode-bradesco-timer');
                    schedule.text(time + 's');

                    if (time === 0) {
                        if (activeButton) {
                            const checkPayment = $('.pixforwoo-qrcode-bradesco-payment-check-btn');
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

                                        checkPayment.text(phpVarsPixBradesco?.pixButton || 'I have already paid the PIX');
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
                            const schedule = $('#pixforwoo-qrcode-bradesco-timer');
                            schedule.text('');
                        }
                    }
                }, 1000);
            }, 1000);

            // Event listener para botão de copiar PIX
            $('body').on('click', '.pixforwoo-qrcode-bradesco-copy-btn', function (e) {
                e.preventDefault();
                
                const pixCode = $('.pixforwoo-qrcode-bradesco-copy-input').val();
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
                (phpVarsPixBradesco?.copiedSuccess || 'Copied!') : 
                (phpVarsPixBradesco?.copyError || 'Copy error');
            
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

        // Rate limiting para requisições BRADESCO (1 por segundo)
        let lastRequestTime = 0;
        const originalAjax = $.ajax;
        
        $.ajax = function(options) {
            // Aplicar rate limiting apenas para endpoints BRADESCO
            if (options.url && options.url.includes('verify_bradesco_pix_status')) {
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

    // Tratamento de erros globais para BRADESCO
    $(document).ajaxError(function(event, xhr, settings, thrownError) {
        if (settings.url && settings.url.includes('bradesco')) {
            console.warn('BRADESCO API Error:', {
                url: settings.url,
                status: xhr.status,
                error: thrownError,
                responseText: xhr.responseText
            });
            
            // Mostrar mensagem amigável para o usuário se necessário
            if (xhr.status === 429) {
                $('.pixforwoo-qrcode-bradesco-check-text').text('Request limit reached. Please wait...');
            }
        }
    });

})(jQuery);