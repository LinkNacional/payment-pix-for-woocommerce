jQuery(document).ready(function ($) {
    
    // WEBHOOK: Initialize webhook status indicator system
    initializeWebhookStatusSystem();

    // Test Integration functionality
    $('#test_integration').on('click', function (e) {
        e.preventDefault();

        // Pega os campos necessários
        var client_id = $('#client_id').val();
        var client_secret = $('#client_secret').val();
        var pix_key = $('#pix_key').val();
        var api_key = $('#api_key').val();
        var seller_id = $('#seller_id').val();
        var api_flavor = $('#api_flavor').val();
        var environment = $('#environment').val() || 'sandbox';

        // Cria ou seleciona a div de resultado
        var $resultDiv = $('#pix-test-integration-result');
        if (!$resultDiv.length) {
            $resultDiv = $('<div id="pix-test-integration-result"></div>');
            $('#test_integration').after($resultDiv);
        }
        $resultDiv.html('<span>' + (pixTestIntegrationL10n.testingIntegration || 'Testing integration...') + '</span>');

        // SECURITY: Use pre-generated secure nonce based on gateway type
        var nonce = null;
        var action = null;
        var gatewayType = '';

        // Detect gateway type based on available nonce objects
        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.test_integration) {
            nonce = pixC6AdminNonces.test_integration;
            action = 'pixforwoo_test_c6_pix_charge';
            gatewayType = 'c6';
        } else if (typeof pixSicoobAdminNonces !== 'undefined' && pixSicoobAdminNonces.test_integration) {
            nonce = pixSicoobAdminNonces.test_integration;
            action = 'pixforwoo_test_sicoob_pix_charge';
            gatewayType = 'sicoob';
        } else if (typeof pixCieloAdminNonces !== 'undefined' && pixCieloAdminNonces.test_integration) {
            nonce = pixCieloAdminNonces.test_integration;
            action = 'pixforwoo_test_cielo_pix_charge';
            gatewayType = 'cielo';
        } else if (typeof pixRedeAdminNonces !== 'undefined' && pixRedeAdminNonces.test_integration) {
            nonce = pixRedeAdminNonces.test_integration;
            action = 'pixforwoo_test_rede_pix_charge';
            gatewayType = 'rede';
        } else if (typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.test_integration) {
            nonce = pixBradescoAdminNonces.test_integration;
            action = 'pixforwoo_test_bradesco_pix_charge';
            gatewayType = 'bradesco';
        } else if (typeof pixBBAdminNonces !== 'undefined' && pixBBAdminNonces.test_integration) {
            nonce = pixBBAdminNonces.test_integration;
            action = 'pixforwoo_test_bb_pix_charge';
            gatewayType = 'bb';
        } else if (typeof pixAsaasAdminNonces !== 'undefined' && pixAsaasAdminNonces.test_integration) {
            nonce = pixAsaasAdminNonces.test_integration;
            action = 'pixforwoo_test_asaas_pix_charge';
            gatewayType = 'asaas';
        } else if (typeof pixGetnetAdminNonces !== 'undefined' && pixGetnetAdminNonces.test_integration) {
            nonce = pixGetnetAdminNonces.test_integration;
            action = 'pixforwoo_test_getnet_pix_charge';
            gatewayType = 'getnet';
        }
        
        if (!nonce || !action) {
            $resultDiv.html('<span class="pix-test-integration-error">' + (pixTestIntegrationL10n.securityError || 'Security error: nonce not found.') + '</span>');
            return;
        }

        // Prepare request data based on gateway type
        var requestData = {
            action: action,
            pix_key: pix_key,
            environment: environment,
            pixforwoo_nonce: nonce
        };

        // Add gateway-specific fields
        if (gatewayType === 'asaas') {
            requestData.api_key = api_key;
        } else if (gatewayType === 'getnet') {
            requestData.client_id = client_id;
            requestData.client_secret = client_secret;
            requestData.seller_id = seller_id;
            requestData.api_flavor = api_flavor;
        } else if (gatewayType === 'c6') {
            requestData.client_id = client_id;
            requestData.client_secret = client_secret;
        } else if (gatewayType === 'sicoob') {
            requestData.client_id = client_id;
            // SICOOB uses access_token instead of client_secret
            requestData.access_token = $('#access_token').val();
        } else if (gatewayType === 'bradesco') {
            requestData.client_id = client_id;
            requestData.client_secret = client_secret;
        } else if (gatewayType === 'bb') {
            requestData.client_id = client_id;
            requestData.client_secret = client_secret;
        }

        // Faz a requisição AJAX principal com o nonce seguro
        $.post(ajaxurl, requestData, function (response) {
            $resultDiv.empty();
            if (response.success && response.data.status === 'success') {
                var img = $('<img />', {
                        src: response.data.qrcode_url,
                        alt: 'Pix QRCode',
                        class: 'pix-test-integration-qrcode'
                    });
                    
                    $resultDiv.append('<span>' + (pixTestIntegrationL10n.pixSuccessfullyCreated || 'PIX successfully created!') + '</span><br/>');
                    $resultDiv.append('<br/>');
                    $resultDiv.append(img);
                } else {
                    var errorMsg = response.data && response.data.message ? response.data.message : (pixTestIntegrationL10n.unknownError || 'Unknown error.');
                    $resultDiv.append('<span class="pix-test-integration-error">' + errorMsg + '</span>');
                }
            }).fail(function () {
                $resultDiv.html('<span class="pix-test-integration-error">' + (pixTestIntegrationL10n.ajaxRequestFailed || 'AJAX request failed.') + '</span>');
            });
    });

    // WEBHOOK: Register webhook functionality
    $('#register_webhook').on('click', function (e) {
        e.preventDefault();

        // Store button state for restoration after delay
        var $button = $(this);
        var originalText = $button.text();
        var originalClass = $button.hasClass('button-primary') ? 'button-primary' : 'button-secondary';
        
        // Immediately disable button and show processing state
        $button
            .prop('disabled', true)
            .text(pixTestIntegrationL10n.processing || 'Processing...')
            .removeClass('button-primary button-secondary')
            .addClass('button-secondary');

        // Execute webhook registration immediately
        executeWebhookRegistration();
        
        // Set 4-second delay before re-enabling button
        setTimeout(function() {
            // Restore button to active state after delay (always re-enable)
            $button
                .prop('disabled', false)
                .text(originalText)
                .removeClass('button-primary button-secondary')
                .addClass(originalClass);
        }, 4000);
        
        function executeWebhookRegistration() {
            // Update indicator to loading state
            updateWebhookStatusIndicator('loading');

            // Cria ou seleciona a div de resultado
            var $resultDiv = $('#pix-webhook-register-result');
            if (!$resultDiv.length) {
                $resultDiv = $('<div id="pix-webhook-register-result"></div>');
                $('#register_webhook').after($resultDiv);
            }
            $resultDiv.html('<span>' + (pixTestIntegrationL10n.registeringWebhook || 'Registering webhook...') + '</span>');

            // SECURITY: Use pre-generated secure nonce based on gateway type
            var nonce = null;
            var action = null;

            // Detect gateway type based on available nonce objects
            if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.register_webhook) {
                nonce = pixC6AdminNonces.register_webhook;
                action = 'pixforwoo_register_c6_webhook';
            } else if (typeof pixSicoobAdminNonces !== 'undefined' && pixSicoobAdminNonces.register_webhook) {
                nonce = pixSicoobAdminNonces.register_webhook;
                action = 'pixforwoo_register_sicoob_webhook';
            } else if (typeof pixCieloAdminNonces !== 'undefined' && pixCieloAdminNonces.register_webhook) {
                nonce = pixCieloAdminNonces.register_webhook;
                action = 'pixforwoo_register_cielo_webhook';
            } else if (typeof pixRedeAdminNonces !== 'undefined' && pixRedeAdminNonces.register_webhook) {
                nonce = pixRedeAdminNonces.register_webhook;
                action = 'pixforwoo_register_rede_webhook';
            } else if (typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.register_webhook) {
                nonce = pixBradescoAdminNonces.register_webhook;
                action = 'pixforwoo_register_bradesco_webhook';
            } else if (typeof pixBBAdminNonces !== 'undefined' && pixBBAdminNonces.register_webhook) {
                nonce = pixBBAdminNonces.register_webhook;
                action = 'pixforwoo_register_bb_webhook';
            } else if (typeof pixAsaasAdminNonces !== 'undefined' && pixAsaasAdminNonces.register_webhook) {
                nonce = pixAsaasAdminNonces.register_webhook;
                action = 'pixforwoo_register_asaas_webhook';
            }
            
            if (!nonce || !action) {
                $resultDiv.html('<span class="pix-webhook-register-error">Security error: nonce not found.</span>');
                updateWebhookStatusIndicator('inactive');
                return;
            }

            // Make AJAX request to register webhook
            $.post(ajaxurl, {
                action: action,
                pixforwoo_nonce: nonce
            }, function (response) {
                $resultDiv.empty();
                if (response.success && response.data.status === 'success') {
                    $resultDiv.append('<span class="pix-webhook-register-success">' + response.data.message + '</span>');
                    // Update indicator to active state
                    updateWebhookStatusIndicator('active');
                    // Don't disable button permanently - let the 4s timer handle it
                } else {
                    var errorMsg = response.data && response.data.message 
                        ? response.data.message 
                        : (pixTestIntegrationL10n.webhookError || 'Unknown error occurred while registering webhook.');
                    $resultDiv.append('<span class="pix-webhook-register-error">' + errorMsg + '</span>');
                    // Update indicator to inactive state
                    updateWebhookStatusIndicator('inactive');
                }
            }).fail(function (xhr, textStatus, errorThrown) {
                $resultDiv.html('<span class="pix-webhook-register-error">' + (pixTestIntegrationL10n.ajaxRequestFailed || 'AJAX request failed.') + ' ' + textStatus + '</span>');
                updateWebhookStatusIndicator('inactive');
            });
        }
    });

    /**
     * WEBHOOK: Update webhook status from server data (called externally after save)
     */
    function updateWebhookStatusFromServer() {
        // Make AJAX call to get updated webhook status
        var nonce = null;
        var action = null;
        var bankName = '';

        // Detect gateway type based on available nonce objects
        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.save_settings) {
            nonce = pixC6AdminNonces.save_settings;
            action = 'pixforwoo_get_c6_webhook_status';
            bankName = 'C6 Bank';
        } else if (typeof pixSicoobAdminNonces !== 'undefined' && pixSicoobAdminNonces.save_settings) {
            nonce = pixSicoobAdminNonces.save_settings;
            action = 'pixforwoo_get_sicoob_webhook_status';
            bankName = 'SICOOB Bank';
        } else if (typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.save_settings) {
            nonce = pixBradescoAdminNonces.save_settings;
            action = 'pixforwoo_get_bradesco_webhook_status';
            bankName = 'Bradesco Bank';
        } else if (typeof pixBBAdminNonces !== 'undefined' && pixBBAdminNonces.save_settings) {
            nonce = pixBBAdminNonces.save_settings;
            action = 'pixforwoo_get_bb_webhook_status';
            bankName = 'Banco do Brasil';
        } else if (typeof pixCieloAdminNonces !== 'undefined' && pixCieloAdminNonces.save_settings) {
            nonce = pixCieloAdminNonces.save_settings;
            action = 'pixforwoo_get_cielo_webhook_status';
            bankName = 'Cielo';
        } else if (typeof pixRedeAdminNonces !== 'undefined' && pixRedeAdminNonces.save_settings) {
            nonce = pixRedeAdminNonces.save_settings;
            action = 'pixforwoo_get_rede_webhook_status';
            bankName = 'Rede';
        } else if (typeof pixAsaasAdminNonces !== 'undefined' && pixAsaasAdminNonces.save_settings) {
            nonce = pixAsaasAdminNonces.save_settings;
            action = 'pixforwoo_get_asaas_webhook_status';
            bankName = 'Asaas';
        }
        
        if (!nonce || !action) {
            return;
        }

        $.post(ajaxurl, {
            action: action,
            _ajax_nonce: nonce
        }, function (response) {
            if (response.success && response.data.webhook_status) {
                var webhookStatus = response.data.webhook_status;
                
                if (webhookStatus.registered === true) {
                    updateWebhookStatusIndicator('active');
                    // Keep button active regardless of registration status
                    updateWebhookButton('unregistered', bankName);
                } else {
                    updateWebhookStatusIndicator('inactive');
                    updateWebhookButton('unregistered', bankName);
                }
            }
        }).fail(function() {
            // If AJAX fails, keep current status
        });
    }

    /**
     * WEBHOOK: Update webhook button state based on registration status
     * @param {string} status - 'registered' or 'unregistered'
     * @param {string} bankName - Name of the bank/provider
     */
    function updateWebhookButton(status, bankName) {
        var $button = $('#register_webhook');
        
        if (!$button.length) return;
        
        bankName = bankName || 'Bank';
        
        // Always keep button enabled and maintain original functionality
        // regardless of registration status
        $button
            .prop('disabled', false)
            .removeClass('button-secondary')
            .addClass('button-primary')
            .text((pixTestIntegrationL10n.registerWebhookWith || 'Register Webhook with ') + bankName)
            .removeAttr('title');
    }
    
    // Make function available globally for external calls
    window.updateWebhookStatusFromServer = updateWebhookStatusFromServer;

    /**
     * WEBHOOK: Initialize the complete webhook status system
     */
    function initializeWebhookStatusSystem() {
        // Create and insert the indicator
        createWebhookStatusIndicator();
        // Initialize status based on current settings
        initializeWebhookStatus();
    }

    /**
     * WEBHOOK: Create and insert webhook status indicator
     */
    function createWebhookStatusIndicator() {
        var $webhookUrlField = $('#webhook_url');
        
        if ($webhookUrlField.length && $('#webhook-status-indicator').length === 0) {
            // Wrap the input in a container if not already wrapped
            if (!$webhookUrlField.parent().hasClass('admin-gateway-field-with-indicator')) {
                var $wrapper = $('<div></div>').css({
                    'position': 'relative',
                    'display': 'flex',
                    'align-items': 'center',
                    'width': '100%'
                });
                $webhookUrlField.wrap($wrapper);
            }
            
            // Create indicator elements with complete inline styles
            var $indicator = $('<div></div>')
                .attr('id', 'webhook-status-indicator')
                .css({
                    'position': 'absolute',
                    'right': '12px',
                    'top': '50%',
                    'transform': 'translateY(-50%)',
                    'display': 'flex',
                    'align-items': 'center',
                    'gap': '6px',
                    'background': 'rgba(255, 255, 255, 0.98)',
                    'padding': '4px 10px',
                    'border-radius': '20px',
                    'font-size': '11px',
                    'font-weight': 'bold',
                    'box-shadow': '0 2px 8px rgba(0, 0, 0, 0.15)',
                    'z-index': '100',
                    'border': '2px solid rgba(0, 0, 0, 0.1)',
                    'min-height': '20px',
                    'min-width': '30px'
                });
            
            var $dot = $('<span></span>')
                .attr('id', 'webhook-status-dot')
                .css({
                    'width': '10px',
                    'height': '10px',
                    'border-radius': '50%',
                    'display': 'inline-block',
                    'background-color': '#ccc',
                    'transition': 'all 0.3s ease',
                    'flex-shrink': '0',
                    'border': '1px solid rgba(0, 0, 0, 0.1)'
                });
            
            var $text = $('<span></span>')
                .attr('id', 'webhook-status-text')
                .text('?')
                .css({
                    'font-size': '11px',
                    'font-weight': 'bold',
                    'color': '#333',
                    'transition': 'color 0.3s ease',
                    'line-height': '1',
                    'flex-shrink': '0'
                });
            
            // Append elements
            $indicator.append($dot).append($text);
            
            // Insert indicator after the input field
            $webhookUrlField.after($indicator);
            
            // Force layout recalculation
            $indicator[0].offsetHeight;
        }
    }

    /**
     * WEBHOOK: Initialize webhook status based on current settings
     */
    function initializeWebhookStatus() {
        // Check if webhook status is available from PHP based on gateway type
        var webhookStatus = null;
        var bankName = '';

        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.webhook_status) {
            webhookStatus = pixC6AdminNonces.webhook_status;
            bankName = 'C6 Bank';
        } else if (typeof pixSicoobAdminNonces !== 'undefined' && pixSicoobAdminNonces.webhook_status) {
            webhookStatus = pixSicoobAdminNonces.webhook_status;
            bankName = 'SICOOB Bank';
        } else if (typeof pixBradescoAdminNonces !== 'undefined' && pixBradescoAdminNonces.webhook_status) {
            webhookStatus = pixBradescoAdminNonces.webhook_status;
            bankName = 'Bradesco Bank';
        } else if (typeof pixBBAdminNonces !== 'undefined' && pixBBAdminNonces.webhook_status) {
            webhookStatus = pixBBAdminNonces.webhook_status;
            bankName = 'Banco do Brasil';
        } else if (typeof pixCieloAdminNonces !== 'undefined' && pixCieloAdminNonces.webhook_status) {
            webhookStatus = pixCieloAdminNonces.webhook_status;
            bankName = 'Cielo';
        } else if (typeof pixRedeAdminNonces !== 'undefined' && pixRedeAdminNonces.webhook_status) {
            webhookStatus = pixRedeAdminNonces.webhook_status;
            bankName = 'Rede';
        } else if (typeof pixAsaasAdminNonces !== 'undefined' && pixAsaasAdminNonces.webhook_status) {
            webhookStatus = pixAsaasAdminNonces.webhook_status;
            bankName = 'Asaas';
        }

        if (webhookStatus) {
            if (webhookStatus.registered === true) {
                updateWebhookStatusIndicator('active');
                // Keep button active regardless of registration status
                updateWebhookButton('unregistered', bankName);
            } else {
                updateWebhookStatusIndicator('inactive');
                updateWebhookButton('unregistered', bankName);
            }
        } else {
            // Default to inactive state if no status available
            updateWebhookStatusIndicator('inactive');
            updateWebhookButton('unregistered', bankName);
        }
    }

    /**
     * WEBHOOK: Update webhook status indicator visual state
     * @param {string} state - 'active', 'inactive', or 'loading'
     */
    function updateWebhookStatusIndicator(state) {
        var $indicator = $('#webhook-status-indicator');
        var $statusText = $('#webhook-status-text');
        var $statusDot = $('#webhook-status-dot');
        
        if (!$indicator.length) return;

        // Apply styles based on state
        switch(state) {
            case 'active':
                $indicator.css({
                    'border-color': 'rgba(46, 125, 50, 0.3)',
                    'background': 'rgba(232, 245, 233, 0.98)'
                });
                $statusText.text('✓').css('color', '#2e7d32');
                $statusDot.css({
                    'background-color': '#2e7d32',
                    'border-color': '#1b5e20',
                    'animation': 'none'
                });
                break;
                
            case 'inactive': 
                $indicator.css({
                    'border-color': 'rgba(211, 47, 47, 0.3)',
                    'background': 'rgba(255, 235, 238, 0.98)'
                });
                $statusText.text('✗').css('color', '#d32f2f');
                $statusDot.css({
                    'background-color': '#d32f2f',
                    'border-color': '#b71c1c',
                    'animation': 'none'
                });
                break;
                
            case 'loading':
                $indicator.css({
                    'border-color': 'rgba(255, 152, 0, 0.3)',
                    'background': 'rgba(255, 248, 225, 0.98)'
                });
                $statusText.text('...').css('color', '#ff9800');
                $statusDot.css({
                    'background-color': '#ff9800',
                    'border-color': '#ef6c00',
                    'animation': 'webhookPulse 1.5s infinite'
                });
                break;
                
            default:
                $indicator.css({
                    'border-color': 'rgba(0, 0, 0, 0.1)',
                    'background': 'rgba(255, 255, 255, 0.98)'
                });
                $statusText.text('?').css('color', '#333');
                $statusDot.css({
                    'background-color': '#ccc',
                    'border-color': 'rgba(0, 0, 0, 0.1)',
                    'animation': 'none'
                });
        }
        
        // Force layout recalculation to ensure styles are applied
        $indicator[0].offsetHeight;
    }
});