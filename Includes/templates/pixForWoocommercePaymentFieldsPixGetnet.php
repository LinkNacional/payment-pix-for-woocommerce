<?php
if (! defined('ABSPATH')) {
    exit();
}
?>
<div class="payment_method_lkn_getnet_pix_for_woocommerce_container">
    <?php if (!empty($description)) : ?>
        <p class="lknPaymentPixForWoocommerceGetnetTitle"><?php echo esc_html($description); ?></p>
    <?php endif; ?>
    <div class="form-row form-row lknPaymentPixForWoocommerceGetnetInputContainer">
        <?php if (isset($generate_pix_button) && $generate_pix_button === 'yes') : ?>
            <button
                type="button"
                class="pix-shortcode-generate-button"
                id="pix-shortcode-getnet-generate-button"
            >
                <img
                    src="<?php echo esc_url(PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/icons/pix.svg'); ?>"
                    alt="Pix Icon"
                />
                <?php echo esc_html__('Complete and Generate PIX', 'payment-gateway-pix-for-woocommerce'); ?>
            </button>
        <?php endif; ?>
    </div>
</div>
