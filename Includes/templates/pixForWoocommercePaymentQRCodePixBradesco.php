<?php
/**
 * Template do QR Code PIX Bradesco
 *
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Includes/templates
 * @author     Link Nacional <contato@linknacional.com>
 */

defined('ABSPATH') || exit;

$expires_at = $order->get_meta('_pix_expires_at');
$formatted_expires = $expires_at ? date('d/m/Y H:i:s', strtotime($expires_at)) : '';
?>

<div id="lkn-pix-bradesco-container" class="lkn-pix-container">
    <div class="lkn-pix-header">
        <h3><?php _e('Pagamento PIX Bradesco', 'payment-pix-for-woocommerce'); ?></h3>
        <div class="lkn-pix-status" id="pix-status">
            <span class="status-icon">⏳</span>
            <span class="status-text"><?php _e('Aguardando pagamento...', 'payment-pix-for-woocommerce'); ?></span>
        </div>
    </div>

    <div class="lkn-pix-content">
        <div class="lkn-pix-qr-section">
            <div class="lkn-pix-qr-code">
                <img src="<?php echo esc_url($qr_code); ?>" alt="<?php _e('QR Code PIX', 'payment-pix-for-woocommerce'); ?>" />
                <div class="lkn-pix-qr-overlay" style="display: none;">
                    <div class="lkn-pix-success-icon">✓</div>
                    <p><?php _e('Pagamento confirmado!', 'payment-pix-for-woocommerce'); ?></p>
                </div>
            </div>
            
            <div class="lkn-pix-instructions">
                <h4><?php _e('Como pagar:', 'payment-pix-for-woocommerce'); ?></h4>
                <ol>
                    <li><?php _e('Abra o app do seu banco ou carteira digital', 'payment-pix-for-woocommerce'); ?></li>
                    <li><?php _e('Escaneie o QR Code acima', 'payment-pix-for-woocommerce'); ?></li>
                    <li><?php _e('Ou copie e cole o código PIX abaixo', 'payment-pix-for-woocommerce'); ?></li>
                    <li><?php _e('Confirme o pagamento', 'payment-pix-for-woocommerce'); ?></li>
                </ol>
            </div>
        </div>

        <div class="lkn-pix-code-section">
            <div class="lkn-pix-code-container">
                <label for="pix-code"><?php _e('Código PIX:', 'payment-pix-for-woocommerce'); ?></label>
                <div class="lkn-pix-code-input-wrapper">
                    <input 
                        type="text" 
                        id="pix-code" 
                        class="lkn-pix-code-input" 
                        value="<?php echo esc_attr($emv); ?>" 
                        readonly
                    />
                    <button type="button" id="copy-pix-code" class="lkn-pix-copy-btn" title="<?php _e('Copiar código', 'payment-pix-for-woocommerce'); ?>">
                        <span class="copy-icon">📋</span>
                        <span class="copy-text"><?php _e('Copiar', 'payment-pix-for-woocommerce'); ?></span>
                    </button>
                </div>
                <div id="copy-feedback" class="lkn-pix-copy-feedback" style="display: none;">
                    <?php _e('Código copiado com sucesso!', 'payment-pix-for-woocommerce'); ?>
                </div>
            </div>

            <?php if ($formatted_expires): ?>
            <div class="lkn-pix-expiry">
                <p>
                    <strong><?php _e('Válido até:', 'payment-pix-for-woocommerce'); ?></strong>
                    <span id="pix-expiry-time"><?php echo esc_html($formatted_expires); ?></span>
                </p>
                <div id="pix-countdown" class="lkn-pix-countdown"></div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="lkn-pix-info-section">
        <div class="lkn-pix-info-grid">
            <div class="lkn-pix-info-item">
                <span class="info-icon">🏦</span>
                <div class="info-content">
                    <h5><?php _e('Bradesco', 'payment-pix-for-woocommerce'); ?></h5>
                    <p><?php _e('Pagamento via PIX Bradesco', 'payment-pix-for-woocommerce'); ?></p>
                </div>
            </div>
            <div class="lkn-pix-info-item">
                <span class="info-icon">⚡</span>
                <div class="info-content">
                    <h5><?php _e('Instantâneo', 'payment-pix-for-woocommerce'); ?></h5>
                    <p><?php _e('Pagamento em tempo real', 'payment-pix-for-woocommerce'); ?></p>
                </div>
            </div>
            <div class="lkn-pix-info-item">
                <span class="info-icon">🔒</span>
                <div class="info-content">
                    <h5><?php _e('Seguro', 'payment-pix-for-woocommerce'); ?></h5>
                    <p><?php _e('Protegido pelo Banco Central', 'payment-pix-for-woocommerce'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="lkn-pix-footer">
        <p class="lkn-pix-note">
            <?php _e('Após o pagamento, seu pedido será confirmado automaticamente. Você receberá um e-mail de confirmação.', 'payment-pix-for-woocommerce'); ?>
        </p>
        <button type="button" id="check-payment" class="lkn-pix-check-btn">
            <span class="loading-spinner" style="display: none;">⟳</span>
            <?php _e('Verificar Pagamento', 'payment-pix-for-woocommerce'); ?>
        </button>
    </div>
</div>

<style>
.lkn-pix-container {
    max-width: 600px;
    margin: 20px auto;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
    overflow: hidden;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

.lkn-pix-header {
    background: linear-gradient(135deg, #fd7e14, #e67e22);
    color: white;
    padding: 20px;
    text-align: center;
}

.lkn-pix-header h3 {
    margin: 0 0 10px 0;
    font-size: 24px;
    font-weight: 600;
}

.lkn-pix-status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255, 255, 255, 0.2);
    padding: 8px 16px;
    border-radius: 20px;
    font-size: 14px;
}

.lkn-pix-content {
    padding: 30px;
}

.lkn-pix-qr-section {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
    margin-bottom: 30px;
}

.lkn-pix-qr-code {
    text-align: center;
    position: relative;
}

.lkn-pix-qr-code img {
    max-width: 200px;
    height: auto;
    border: 4px solid #fd7e14;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(253, 126, 20, 0.3);
}

.lkn-pix-qr-overlay {
    position: absolute;
    top: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 200px;
    height: 200px;
    background: rgba(40, 167, 69, 0.95);
    border-radius: 12px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: white;
}

.lkn-pix-success-icon {
    font-size: 48px;
    margin-bottom: 10px;
}

.lkn-pix-instructions h4 {
    color: #495057;
    margin-bottom: 15px;
    font-size: 18px;
}

.lkn-pix-instructions ol {
    padding-left: 20px;
    line-height: 1.6;
}

.lkn-pix-instructions li {
    margin-bottom: 8px;
    color: #6c757d;
}

.lkn-pix-code-container {
    margin-bottom: 20px;
}

.lkn-pix-code-container label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #495057;
}

.lkn-pix-code-input-wrapper {
    display: flex;
    gap: 10px;
}

.lkn-pix-code-input {
    flex: 1;
    padding: 12px;
    border: 2px solid #e9ecef;
    border-radius: 6px;
    font-family: monospace;
    font-size: 14px;
    background: #f8f9fa;
}

.lkn-pix-copy-btn {
    background: #fd7e14;
    color: white;
    border: none;
    border-radius: 6px;
    padding: 12px 20px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 5px;
}

.lkn-pix-copy-btn:hover {
    background: #e67e22;
    transform: translateY(-1px);
}

.lkn-pix-copy-feedback {
    margin-top: 10px;
    padding: 8px;
    background: #d4edda;
    color: #155724;
    border-radius: 4px;
    font-size: 14px;
}

.lkn-pix-expiry {
    text-align: center;
    padding: 15px;
    background: #fff3cd;
    border-radius: 8px;
    border-left: 4px solid #ffc107;
}

.lkn-pix-countdown {
    font-size: 18px;
    font-weight: 600;
    color: #856404;
    margin-top: 5px;
}

.lkn-pix-info-section {
    background: #f8f9fa;
    padding: 20px 30px;
}

.lkn-pix-info-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.lkn-pix-info-item {
    display: flex;
    align-items: center;
    gap: 12px;
}

.info-icon {
    font-size: 24px;
}

.info-content h5 {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: #495057;
}

.info-content p {
    margin: 2px 0 0 0;
    font-size: 12px;
    color: #6c757d;
}

.lkn-pix-footer {
    padding: 20px 30px;
    text-align: center;
    border-top: 1px solid #e9ecef;
}

.lkn-pix-note {
    margin-bottom: 20px;
    color: #6c757d;
    font-size: 14px;
    line-height: 1.5;
}

.lkn-pix-check-btn {
    background: #28a745;
    color: white;
    border: none;
    border-radius: 25px;
    padding: 12px 30px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.lkn-pix-check-btn:hover {
    background: #218838;
    transform: translateY(-1px);
}

.loading-spinner {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Responsivo */
@media (max-width: 768px) {
    .lkn-pix-qr-section {
        grid-template-columns: 1fr;
        text-align: center;
    }
    
    .lkn-pix-info-grid {
        grid-template-columns: 1fr;
    }
    
    .lkn-pix-code-input-wrapper {
        flex-direction: column;
    }
    
    .lkn-pix-copy-btn {
        justify-content: center;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar funcionalidades
    initPixPaymentPage();
});

function initPixPaymentPage() {
    setupCopyButton();
    setupCountdown();
    setupPaymentChecker();
}

function setupCopyButton() {
    const copyBtn = document.getElementById('copy-pix-code');
    const pixCode = document.getElementById('pix-code');
    const feedback = document.getElementById('copy-feedback');
    
    if (copyBtn && pixCode) {
        copyBtn.addEventListener('click', function() {
            pixCode.select();
            pixCode.setSelectionRange(0, 99999);
            
            try {
                document.execCommand('copy');
                showCopyFeedback();
            } catch (err) {
                console.error('Erro ao copiar:', err);
            }
        });
    }
    
    function showCopyFeedback() {
        if (feedback) {
            feedback.style.display = 'block';
            setTimeout(() => {
                feedback.style.display = 'none';
            }, 3000);
        }
    }
}

function setupCountdown() {
    const expiryElement = document.getElementById('pix-expiry-time');
    const countdownElement = document.getElementById('pix-countdown');
    
    if (expiryElement && countdownElement) {
        const expiryTime = new Date(expiryElement.textContent.split(' ').reverse().join(' ') + ' GMT-3');
        
        const countdownInterval = setInterval(function() {
            const now = new Date().getTime();
            const timeLeft = expiryTime.getTime() - now;
            
            if (timeLeft > 0) {
                const hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
                
                countdownElement.innerHTML = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            } else {
                countdownElement.innerHTML = '<?php _e("Expirado", "payment-pix-for-woocommerce"); ?>';
                clearInterval(countdownInterval);
                showExpiryMessage();
            }
        }, 1000);
    }
}

function setupPaymentChecker() {
    const checkBtn = document.getElementById('check-payment');
    const spinner = checkBtn?.querySelector('.loading-spinner');
    
    if (checkBtn) {
        checkBtn.addEventListener('click', function() {
            checkPaymentStatus();
        });
    }
    
    // Verificação automática a cada 10 segundos
    setInterval(checkPaymentStatus, 10000);
    
    function checkPaymentStatus() {
        if (!checkBtn || !spinner) return;
        
        checkBtn.disabled = true;
        spinner.style.display = 'inline-block';
        
        // Simular verificação (implementar AJAX real)
        setTimeout(() => {
            checkBtn.disabled = false;
            spinner.style.display = 'none';
            
            // Se pago, mostrar sucesso
            // showPaymentSuccess();
        }, 2000);
    }
}

function showPaymentSuccess() {
    const qrOverlay = document.querySelector('.lkn-pix-qr-overlay');
    const statusElement = document.getElementById('pix-status');
    
    if (qrOverlay) {
        qrOverlay.style.display = 'flex';
    }
    
    if (statusElement) {
        statusElement.innerHTML = '<span class="status-icon">✅</span><span class="status-text"><?php _e("Pagamento confirmado!", "payment-pix-for-woocommerce"); ?></span>';
    }
    
    // Redirecionar após alguns segundos (opcional)
    setTimeout(() => {
        window.location.reload();
    }, 3000);
}

function showExpiryMessage() {
    const container = document.getElementById('lkn-pix-bradesco-container');
    if (container) {
        container.innerHTML = `
            <div class="lkn-pix-expired">
                <h3><?php _e("PIX Expirado", "payment-pix-for-woocommerce"); ?></h3>
                <p><?php _e("O tempo para pagamento expirou. Por favor, faça um novo pedido.", "payment-pix-for-woocommerce"); ?></p>
                <button onclick="window.location.reload()" class="lkn-pix-check-btn">
                    <?php _e("Tentar Novamente", "payment-pix-for-woocommerce"); ?>
                </button>
            </div>
        `;
    }
}
</script>