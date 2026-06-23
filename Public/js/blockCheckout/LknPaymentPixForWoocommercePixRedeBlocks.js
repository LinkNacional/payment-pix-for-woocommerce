const settingsPaymentPixRede = window.wc.wcSettings.getSetting('lkn_rede_pix_for_woocommerce_data', {})
const labelPaymentPixRede = window.wp.htmlEntities.decodeEntities(settingsPaymentPixRede.title)

const showButtonRede = settingsPaymentPixRede.show_button === 'yes'

const ContentPaymentPixRede = props => {
    const handlePixPayment = (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        const checkoutButton = document.querySelector('.wc-block-components-checkout-place-order-button');
        if (checkoutButton) {
            checkoutButton.click();
        }
        setTimeout(() => {
            button.disabled = false;
        }, 7000);
    };

    // Remove the SVG logo - keep it simple like C6
    return window.wp.element.createElement(
        "div",
        { className: "LknPixForWoocommerceRedePaymentFields" },
        window.wp.element.createElement("p", null, settingsPaymentPixRede.description),
        showButtonRede && window.wp.element.createElement(
            "button",
            {
                type: "button",
                className: "pix-generate-button",
                onClick: handlePixPayment
            },
            window.wp.element.createElement(
                "img",
                {
                    src: settingsPaymentPixRede.icon,
                    alt: "Pix Icon"
                }
            ),
            settingsPaymentPixRede.pixButton || "Complete and Generate PIX"
        )
    )
}

const BlockGatewayPaymentPixRede = {
    name: 'lkn_rede_pix_for_woocommerce',
    label: labelPaymentPixRede,
    content: window.wp.element.createElement(ContentPaymentPixRede),
    edit: window.wp.element.createElement(ContentPaymentPixRede),
    canMakePayment: () => true,
    ariaLabel: labelPaymentPixRede,
    supports: {
        features: settingsPaymentPixRede.supports
    }
}

window.wc.wcBlocksRegistry.registerPaymentMethod(BlockGatewayPaymentPixRede)
