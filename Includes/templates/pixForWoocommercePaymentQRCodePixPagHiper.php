<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

?>

<div class="lknPaymentPixForWoocommercePixDiv">
    <div class="lknPaymentPixForWoocommercePixFieldsWrapper">
        <div>
            <img src=<?php echo esc_url($pixCodeImageUrl)?> id="lknPaymentPixForWoocommercePixQRCode"></img>
        </div>
    </div>

    <div class="lknPaymentPixForWoocommercePixCodeDiv">
        <input 
            type="text" 
            class="input-text" 
            id="lknPaymentPixForWoocommercePixCodeInput"
            value="<?php echo esc_attr($pixCodeEmv) ?>"
            readonly>
        <button class="button alt wp-element-button" id="lknPaymentPixForWoocommercePixCodeButton">
            <?php esc_attr_e('Copy', 'payment-pix-for-woocommerce') ?>
        </button>
    </div>
</div>