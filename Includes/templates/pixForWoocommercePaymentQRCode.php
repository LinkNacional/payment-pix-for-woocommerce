<?php
if (! defined('ABSPATH')) {
    exit();
}
$telegramIconPath = PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/images/telegram.svg';

?>

<div class="lknPaymentPixForWoocommercePixFieldsWrapper">
    <div>
        <div id="lknPaymentPixForWoocommercePixQRCode"></div>
    </div>
</div>
<div class="lknPaymentPixForWoocommerceSharePixCodeDiv">
    <button
        id="lknPaymentPixForWoocommerceSharePixCodeButton"
    >
        <p>
            <?php esc_attr_e('Share', 'gateway-de-pagamento-pix-para-woocommerce') ?>
        </p>
    </button>
</div>

<div id="lknPaymentPixForWoocommerceShareModal">
    <div id="lknPaymentPixForWoocommerceShareModalContent">
        <div id="lknPaymentPixForWoocommerceCloseModalDiv">
            <button
                id="lknPaymentPixForWoocommerceCloseModal"
            >×</button>
        </div>
        <div id="lknPaymentPixForWoocommerceTitleButtonsDiv">
            <p id="lknPaymentPixForWoocommerceShareTitle">Compartilhe com</p>
            <div id="lknPaymentPixForWoocommerceShareButtons">
                <a
                    id="lknPaymentPixForWoocommerceShareButtonIconWhatsapp"
                    class="lknPaymentPixForWoocommerceShareButtonLink"
                >
                    <div class="lknPaymentPixForWoocommerceShareButtonIcon dashicons dashicons-whatsapp"></div>
                </a>
                <a
                    id="lknPaymentPixForWoocommerceShareButtonIconEmail"
                    class="lknPaymentPixForWoocommerceShareButtonLink"
                >
                    <div class="lknPaymentPixForWoocommerceShareButtonIcon dashicons dashicons-email"></div>
                </a>
                <a
                    id="lknPaymentPixForWoocommerceShareButtonIconTelegram"
                    class="lknPaymentPixForWoocommerceShareButtonLink"
                >
                    <div class="lknPaymentPixForWoocommerceShareButtonIcon dashicons">
                        <img src="<?php echo esc_url($telegramIconPath); ?>"
                            alt="Telegram Icon"
                            class="lknPaymentPixForWoocommerceTelegramIcon"
                            style="width: 1em; height: 1em; vertical-align: middle; overflow: hidden;"
                        />
                    </div>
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
            readonly
        >

        <button
            id="lknPaymentPixForWoocommercePixCodeButton"
        >
            <?php esc_attr_e('Copy', 'gateway-de-pagamento-pix-para-woocommerce') ?>
        </button>
    </div>
</div>