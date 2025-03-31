<?php
if (! defined('ABSPATH')) {
    exit();
}
$site_url = get_site_url();
$telegramIconPath = $site_url . '/wp-content/plugins/payment-pix-for-woocommerce/Public/images/telegram.svg';

?>
<div id="lknPaymentPixForWoocommerceShareModal">

    <div id="lknPaymentPixForWoocommerceShareModalContent">
        <div id="lknPaymentPixForWoocommerceCloseModalDiv">
            <button
                id="lknPaymentPixForWoocommerceCloseModal"
                onclick="changeModalVisibility()"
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

<div class="lknPaymentPixForWoocommercePixDiv">
    <div class="lknPaymentPixForWoocommercePixFieldsWrapper">
        <div>
            <img src=<?php echo esc_url($pixCodeImageUrl)?>
            id="lknPaymentPixForWoocommercePixQRCodePagHiper"></img>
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

    <div class="lknPaymentPixForWoocommercePixCodeDivQRCodeInputs">
        <input
            type="text"
            class="input-text"
            id="lknPaymentPixForWoocommercePixCodeInput"
            value="<?php echo esc_attr($pixCodeEmv) ?>"
            readonly
        >
        <button
            id="lknPaymentPixForWoocommercePixCodeButton"
        >
            <?php esc_attr_e('Copy', 'gateway-de-pagamento-pix-para-woocommerce') ?>
        </button>
    </div>
</div>