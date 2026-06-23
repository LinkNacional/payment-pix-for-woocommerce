<?php
if (! defined('ABSPATH')) {
    exit();
}
?>
<div class="payment_method_lkn_pix_for_woocommerce_rede_container">
    <?php if (!empty($description)) : ?>
        <p><?php echo esc_html($description); ?></p>
    <?php endif; ?>
    <?php if (isset($show_button) && $show_button === 'yes'): ?>
    <button
        type="button"
        id="lkn-rede-pix-button"
        class="pix-rede-shortcode-generate-button"
        onclick="(function() {
            const btn = this;
            btn.disabled = true;
            const button = document.querySelector('#place_order');
            if (button) {
                button.click();
            }
            setTimeout(function() { btn.disabled = false; }, 7000);
        })()"
        style="margin-top: 16px;"
    >
        <img
            src="<?php echo esc_url(PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Includes/assets/icons/pix.svg'); ?>"
            alt="Pix Icon"
        />
        <?php echo esc_html__('Complete and Generate PIX', 'payment-gateway-pix-for-woocommerce'); ?>
    </button>
<?php endif; ?>
</div>