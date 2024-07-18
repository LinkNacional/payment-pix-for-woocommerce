<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

?>

<script type="text/javascript" src="<?php echo esc_attr(PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . '/Public/js/LknPaymentPixForWoocommerceQRCode.js') ?>"></script>
<div class="lknPaymentPixForWoocommercePixFieldsWrapper">
    <div>
        <div id="lknPaymentPixForWoocommercePixQRCode"></div>
    </div>
</div>

<div class="lknPaymentPixForWoocommercePixCodeDiv">
    <span class="woocommerce-input-wrapper" id="lknPaymentPixForWoocommercePixCodeSpan">
        <input 
            type="text" 
            class="input-text" 
            id="lknPaymentPixForWoocommercePixCodeInput"
            readonly>
    </span>
    <button class="button alt wp-element-button" id="lknPaymentPixForWoocommercePixCodeButton">
        <?php esc_attr_e('Copy', 'payment-pix-for-woocommerce') ?>
    </button>
</div>