<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
$telegramIconPath =  PAYMENT_PIX_FOR_WOOCOMMERCE_DIR . 'Public/images/telegram.svg';
$telegramIconContent = file_get_contents($telegramIconPath);

?>

<script type="text/javascript" src="<?php echo esc_attr(PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . '/Public/js/LknPaymentPixForWoocommerceQRCode.js') ?>"></script>
<div class="lknPaymentPixForWoocommercePixFieldsWrapper">
    <div>
        <div id="lknPaymentPixForWoocommercePixQRCode"></div>
    </div>
</div>
<div class="lknPaymentPixForWoocommerceSharePixCodeDiv">
    <button
        class="button alt wp-element-button"
        id="lknPaymentPixForWoocommerceSharePixCodeButton"
    >
        <p>
            <?php esc_attr_e('Share', 'payment-pix-for-woocommerce') ?>
        </p>
    </button>
</div>

<div id="lknPaymentPixForWoocommerceShareModal">
    <div id="lknPaymentPixForWoocommerceShareModalContent">
        <div id="lknPaymentPixForWoocommerceCloseModalDiv">
            <button  id="lknPaymentPixForWoocommerceCloseModal" onclick="changeModalVisibility()">×</button>
        </div>
        <div id="lknPaymentPixForWoocommerceTitleButtonsDiv">        
            <p id="lknPaymentPixForWoocommerceShareTitle">Compartilhe com</p>
            <div id="lknPaymentPixForWoocommerceShareButtons">
                <a id="lknPaymentPixForWoocommerceShareButtonIconWhatsapp" class="lknPaymentPixForWoocommerceShareButtonLink">
                    <button  class="button alt wp-element-button lknPaymentPixForWoocommerceShareButton">
                        <div class="lknPaymentPixForWoocommerceShareButtonIcon dashicons dashicons-whatsapp"></div>
                    </button>
                </a>
                <a id="lknPaymentPixForWoocommerceShareButtonIconEmail" class="lknPaymentPixForWoocommerceShareButtonLink">
                    <button id="lknPaymentPixForWoocommerceShareButtonIconEmail" class="button alt wp-element-button lknPaymentPixForWoocommerceShareButton">
                        <div class="lknPaymentPixForWoocommerceShareButtonIcon dashicons dashicons-email"></div>
                    </button>
                </a>
                <a id="lknPaymentPixForWoocommerceShareButtonIconTelegram" class="lknPaymentPixForWoocommerceShareButtonLink">
                    <button id="lknPaymentPixForWoocommerceShareButtonIconTelegram" class="button alt wp-element-button lknPaymentPixForWoocommerceShareButton">
                        <div class="lknPaymentPixForWoocommerceShareButtonIcon dashicons">
                            <?php echo $telegramIconContent; ?>
                        </div>
                    </button>
                </a>
            </div>
        </div>
    </div>
</div>

<div class="lknPaymentPixForWoocommercePixCodeDiv">
    <div class="lknPaymentPixForWoocommercePixCodeDivQRCodeInputs">
        <input 
        type="text" 
        class="input-text" 
        id="lknPaymentPixForWoocommercePixCodeInput"
        readonly>
        
        <button class="button alt wp-element-button" id="lknPaymentPixForWoocommercePixCodeButton">
            <?php esc_attr_e('Copy', 'payment-pix-for-woocommerce') ?>
        </button>
    </div>
</div>