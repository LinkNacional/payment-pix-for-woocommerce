<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit();
}
?>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">

<div class="pixforwoo-cielo-qrcode-content" id="pixforwoo-cielo-block">
    <div class="pixforwoo-cielo-qrcode-section">
        <div class="pixforwoo-cielo-qrcode-title-container">
            <span class="pixforwoo-cielo-qrcode-title-text">
                <?php echo esc_attr__('Instructions', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
            </span>
        </div>
        <div class="pixforwoo-cielo-qrcode-instructions">
            <span><?php echo esc_html__('In your bank app, scan the QR Code or copy and paste the PIX code.', 'gateway-de-pagamento-pix-para-woocommerce'); ?></span>
            <span><?php echo esc_html__('Payment confirmation is automatic.', 'gateway-de-pagamento-pix-para-woocommerce'); ?></span>
        </div>
        <div class="pixforwoo-cielo-qrcode-check-container">
            <span class="pixforwoo-cielo-qrcode-check-text">
                <?php echo esc_attr__('Next verification in (Number of attempts: 5):', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
            </span>
            <span id="pixforwoo-cielo-qrcode-timer">0s</span>
        </div>
        <div class="pixforwoo-cielo-qrcode-payment-check">
            <button class="pixforwoo-cielo-qrcode-payment-check-btn" disabled>
                <?php echo esc_attr__('I have already paid the PIX', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
            </button>
        </div>
        <span class="pixforwoo-cielo-qrcode-payment-check-info">
            <?php echo esc_attr__('By clicking this button, we will check if the payment has been successfully confirmed.', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
        </span>
    </div>
    <div class="pixforwoo-cielo-qrcode-section">
        <div class="pixforwoo-cielo-qrcode-value-container">
            <span class="pixforwoo-cielo-qrcode-value-title">
                <?php echo esc_attr__('Total', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
            </span>
            <span class="pixforwoo-cielo-qrcode-value-amount" id="pixforwoo-cielo-qrcode-currency-text">
                <?php echo isset($currencyTxt) ? wp_kses_post($currencyTxt) : ''; ?>
            </span>
            <span class="pixforwoo-cielo-qrcode-value-date">
                <?php echo isset($dueDateMsg) ? esc_attr($dueDateMsg) : ''; ?>
            </span>
        </div>
        <div class="pixforwoo-cielo-qrcode-copy-container">
            <input
                type="text"
                class="pixforwoo-cielo-qrcode-copy-input"
                readonly
                style="border: none; background-color: #D9D9D9;"
                value="<?php echo isset($pixString) ? esc_attr($pixString) : ''; ?>"
            >
            <input
                type="hidden"
                id="pixforwoo-cielo-qrcode-donation-id"
                value="<?php echo esc_attr($donationId); ?>"
            >
            <input
                type="hidden"
                id="pixforwoo-cielo-qrcode-payment-id"
                value="<?php echo esc_attr($paymentId); ?>"
            >
            <button class="pixforwoo-cielo-qrcode-copy-btn">
                <?php echo esc_attr__('COPY', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
            </button>
        </div>
        <div class="pixforwoo-cielo-qrcode-image-container">
            <?php if (!empty($base64Image)): ?>
                <img src="data:image/png;base64,<?php echo esc_attr($base64Image); ?>" class="pixforwoo-cielo-qrcode-img" alt="PIX QR Code">
            <?php endif; ?>
        </div>
    </div>
</div>