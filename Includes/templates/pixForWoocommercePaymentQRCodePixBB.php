<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit();
}
?>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">

<div class="pixforwoo-qrcode-bb-content" id="pixforwoo-bb-block">
    <div class="pixforwoo-qrcode-bb-section">
        <div class="pixforwoo-qrcode-bb-title-container">
            <span class="pixforwoo-qrcode-bb-title-text">
                <?php echo esc_attr__('Instructions', 'payment-gateway-pix-for-woocommerce'); ?>
            </span>
        </div>
        <div class="pixforwoo-qrcode-bb-instructions">
            <span><?php echo esc_html__('In your bank app, scan the QR Code or copy and paste the PIX code.', 'payment-gateway-pix-for-woocommerce'); ?></span>
            <span><?php echo esc_html__('Payment confirmation is automatic.', 'payment-gateway-pix-for-woocommerce'); ?></span>
        </div>
        <div class="pixforwoo-qrcode-bb-check-container">
            <span class="pixforwoo-qrcode-bb-check-text">
                <?php echo esc_attr__('Next verification in (Number of attempts: 5):', 'payment-gateway-pix-for-woocommerce'); ?>
            </span>
            <span id="pixforwoo-qrcode-bb-timer">0s</span>
        </div>
        <div class="pixforwoo-qrcode-bb-payment-check">
            <button class="pixforwoo-qrcode-bb-payment-check-btn" disabled>
                <?php echo esc_attr__('I have already paid the PIX', 'payment-gateway-pix-for-woocommerce'); ?>
            </button>
        </div>
        <span class="pixforwoo-qrcode-bb-payment-check-info">
            <?php echo esc_attr__('By clicking this button, we will check if the payment has been successfully confirmed.', 'payment-gateway-pix-for-woocommerce'); ?>
        </span>
    </div>
    <div class="pixforwoo-qrcode-bb-section">
        <div class="pixforwoo-qrcode-bb-value-container">
            <span class="pixforwoo-qrcode-bb-value-title">
                <?php echo esc_attr__('Total', 'payment-gateway-pix-for-woocommerce'); ?>
            </span>
            <span class="pixforwoo-qrcode-bb-value-amount" id="pixforwoo-qrcode-bb-currency-text">
                <?php echo isset($currencyTxt) ? wp_kses_post($currencyTxt) : ''; ?>
            </span>
            <span class="pixforwoo-qrcode-bb-value-date">
                <?php echo isset($dueDateMsg) ? esc_attr($dueDateMsg) : ''; ?>
            </span>
        </div>
        <div class="pixforwoo-qrcode-bb-copy-container">
            <input
                type="text"
                class="pixforwoo-qrcode-bb-copy-input"
                readonly
                style="border: none; background-color: #D9D9D9;"
                value="<?php echo isset($pixCodeEmv) ? esc_attr($pixCodeEmv) : ''; ?>"
            >
            <input
                type="hidden"
                id="pixforwoo-qrcode-bb-donation-id"
                value="<?php echo esc_attr($donationId); ?>"
            >

            <input
                type="hidden"
                id="pixforwoo-qrcode-bb-expiration-date"
                value="<?php echo esc_attr($expirationPixDate); ?>"
            >
            <button class="pixforwoo-qrcode-bb-copy-btn">
                <?php echo esc_attr__('COPY', 'payment-gateway-pix-for-woocommerce'); ?>
            </button>
        </div>
        <div class="pixforwoo-qrcode-bb-image-container">
            <?php if (!empty($pixCodeBase64)): ?>
                <img src="data:image/png;base64,<?php echo esc_attr($pixCodeBase64); ?>" class="pixforwoo-qrcode-bb-img" alt="PIX QR Code">
            <?php elseif (!empty($pixCodeImageUrl)): ?>
                <img src="<?php echo esc_url($pixCodeImageUrl); ?>" class="pixforwoo-qrcode-bb-img" alt="PIX QR Code">
            <?php endif; ?>
        </div>
    </div>
</div>