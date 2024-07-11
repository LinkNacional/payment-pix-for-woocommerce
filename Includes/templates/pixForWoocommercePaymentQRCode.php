<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

?>

<script type="text/javascript" src="<?php echo esc_attr(PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . '/Public/js/LknPaymentPixForWoocommerceQRCode.js') ?>"></script>
<div class="LknPaymentPixForWoocommercePixFieldsWrapper">
    <div>
        <div id="placeHolder"></div>
    </div>
</div>

<div class="LknPaymentPixForWoocommercePixCodeDiv">
    <span class="woocommerce-input-wrapper" id="LknPaymentPixForWoocommercePixCodeSpan">
        <input 
            type="text" 
            class="input-text" 
            id="LknPaymentPixForWoocommercePixCodeInput"
            readonly>
    </span>
    <button class="button alt wp-element-button" id="LknPaymentPixForWoocommercePixCodeButton">
        <span class="dashicons dashicons-clipboard"></span>
    </button>
</div>