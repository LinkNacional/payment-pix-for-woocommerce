jQuery(document).ready(function ($) {
    
    // WEBHOOK: Initialize webhook status indicator system
    initializeWebhookStatusSystem();

    // Load Bradesco admin functionality if present
    if (typeof initBradescoAdminFunctions === 'function') {
        initBradescoAdminFunctions();
    }

    // Test Integration functionality
    $('#test_integration').on('click', function (e) {
        e.preventDefault();

        // Pega os campos necessários
        var client_id = $('#client_id').val();
        var client_secret = $('#client_secret').val();
        var pix_key = $('#pix_key').val();
        var environment = $('#environment').val() || 'sandbox';

        // Cria ou seleciona a div de resultado
        var $resultDiv = $('#pix-test-integration-result');
        if (!$resultDiv.length) {
            $resultDiv = $('<div id="pix-test-integration-result"></div>');
            $('#test_integration').after($resultDiv);
        }
        $resultDiv.html('<span>Testing integration...</span>');

        // SECURITY: Use pre-generated secure nonce instead of AJAX call
        var nonce = null;
        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.test_integration) {
            nonce = pixC6AdminNonces.test_integration;
        }
        
        if (!nonce) {
            $resultDiv.html('<span class="pix-test-integration-error">Security error: nonce not found.</span>');
            return;
        }

        // Faz a requisição AJAX principal com o nonce seguro
        $.post(ajaxurl, {
            action: 'pixforwoo_test_c6_pix_charge',
            client_id: client_id,
            client_secret: client_secret,
            pix_key: pix_key,
            environment: environment,
            pixforwoo_nonce: nonce
        }, function (response) {
            $resultDiv.empty();
            if (response.success && response.data.status === 'success') {
                var img = $('<img />', {
                        src: response.data.qrcode_url,
                        alt: 'Pix QRCode',
                        class: 'pix-test-integration-qrcode'
                    });
                    $resultDiv.append('<span>PIX successfully created!</span><br/>');
                    $resultDiv.append(img);
                } else {
                    var errorMsg = response.data && response.data.message ? response.data.message : 'Unknown error.';
                    $resultDiv.append('<span class="pix-test-integration-error">' + errorMsg + '</span>');
                }
            }).fail(function () {
                $resultDiv.html('<span class="pix-test-integration-error">AJAX request failed.</span>');
            });
    });

    // WEBHOOK: Register webhook functionality
    $('#register_webhook').on('click', function (e) {
        e.preventDefault();

        // Store button state for restoration after delay
        var $button = $(this);
        var originalText = $button.text();
        var originalDisabled = $button.prop('disabled');
        var originalClass = $button.hasClass('button-primary') ? 'button-primary' : 'button-secondary';
        
        // Immediately disable button and show processing state
        $button
            .prop('disabled', true)
            .text('Processing...')
            .removeClass('button-primary button-secondary')
            .addClass('button-secondary');

        executeWebhookRegistration();
        
        // Set 4-second delay before allowing normal execution
        setTimeout(function() {
            // Restore button to original state after delay
            $button
                .prop('disabled', originalDisabled)
                .text(originalText)
                .removeClass('button-primary button-secondary')
                .addClass(originalClass);
            
            // Now execute the original webhook registration functionality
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
            $resultDiv.html('<span>Registering webhook...</span>');

            // SECURITY: Use pre-generated secure nonce
            var nonce = null;
            if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.register_webhook) {
                nonce = pixC6AdminNonces.register_webhook;
            }
            
            if (!nonce) {
                $resultDiv.html('<span class="pix-webhook-register-error">Security error: nonce not found.</span>');
                updateWebhookStatusIndicator('inactive');
                return;
            }

            // Make AJAX request to register webhook
            $.post(ajaxurl, {
                action: 'pixforwoo_register_c6_webhook',
                pixforwoo_nonce: nonce
            }, function (response) {
                $resultDiv.empty();
                if (response.success && response.data.status === 'success') {
                    $resultDiv.append('<span class="pix-webhook-register-success">' + response.data.message + '</span>');
                    // Update indicator to active state
                    updateWebhookStatusIndicator('active');
                    // Update button to registered state
                    updateWebhookButton('registered');
                } else {
                    var errorMsg = response.data && response.data.message 
                        ? response.data.message 
                        : 'Unknown error occurred while registering webhook.';
                    $resultDiv.append('<span class="pix-webhook-register-error">' + errorMsg + '</span>');
                    // Update indicator to inactive state
                    updateWebhookStatusIndicator('inactive');
                    // Keep button in unregistered state
                    updateWebhookButton('unregistered');
                }
            }).fail(function (xhr, textStatus, errorThrown) {
                $resultDiv.html('<span class="pix-webhook-register-error">AJAX request failed: ' + textStatus + '</span>');
                updateWebhookStatusIndicator('inactive');
                // Keep button in unregistered state
                updateWebhookButton('unregistered');
            });
        }
    });

    /**
     * WEBHOOK: Update webhook status from server data (called externally after save)
     */
    function updateWebhookStatusFromServer() {
        // Make AJAX call to get updated webhook status
        var nonce = null;
        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.save_settings) {
            nonce = pixC6AdminNonces.save_settings;
        }
        
        if (!nonce) {
            return;
        }

        $.post(ajaxurl, {
            action: 'pixforwoo_get_c6_webhook_status',
            _ajax_nonce: nonce
        }, function (response) {
            if (response.success && response.data.webhook_status) {
                var webhookStatus = response.data.webhook_status;
                
                if (webhookStatus.registered === true) {
                    updateWebhookStatusIndicator('active');
                    updateWebhookButton('registered');
                } else {
                    updateWebhookStatusIndicator('inactive');
                    updateWebhookButton('unregistered');
                }
            }
        }).fail(function() {
            // If AJAX fails, keep current status
        });
    }

    /**
     * WEBHOOK: Update webhook button state based on registration status
     * @param {string} status - 'registered' or 'unregistered'
     */
    function updateWebhookButton(status) {
        var $button = $('#register_webhook');
        
        if (!$button.length) return;
        
        if (status === 'registered') {
            $button
                .prop('disabled', true)
                .removeClass('button-primary')
                .addClass('button-secondary')
                .text('Webhook Already Registered')
                .attr('title', 'Webhook is already registered. Unregister first to register again.');
        } else {
            $button
                .prop('disabled', false)
                .removeClass('button-secondary')
                .addClass('button-primary')
                .text('Register Webhook with C6 Bank')
                .removeAttr('title');
        }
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
        // Check if webhook status is available from PHP
        if (typeof pixC6AdminNonces !== 'undefined' && pixC6AdminNonces.webhook_status) {
            var webhookStatus = pixC6AdminNonces.webhook_status;
            
            if (webhookStatus.registered === true) {
                updateWebhookStatusIndicator('active');
                updateWebhookButton('registered');
            } else {
                updateWebhookStatusIndicator('inactive');
                updateWebhookButton('unregistered');
            }
        } else {
            // Default to inactive state if no status available
            updateWebhookStatusIndicator('inactive');
            updateWebhookButton('unregistered');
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