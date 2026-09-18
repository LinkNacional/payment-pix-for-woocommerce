const settingsPixForWoocommerceGetnet = window.wc.wcSettings.getSetting('lkn_getnet_pix_for_woocommerce_data', {});
const labelPixForWoocommerceGetnet = window.wp.htmlEntities.decodeEntities(settingsPixForWoocommerceGetnet.title);
const showPixButtonGetnet = settingsPixForWoocommerceGetnet.generate_pix_button === 'yes';

const ContentPixForWoocommerceGetnet = props => {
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

  return window.wp.element.createElement(
    "div",
    { className: "LknPixForWoocommerceGetnetPaymentFields" },
    window.wp.element.createElement("p", null, settingsPixForWoocommerceGetnet.description),
    showPixButtonGetnet && window.wp.element.createElement(
      "button",
      {
        type: "button",
        className: "pix-generate-button",
        onClick: handlePixPayment
      },
      window.wp.element.createElement(
        "img",
        {
          src: settingsPixForWoocommerceGetnet.icon,
          alt: "Pix Icon"
        }
      ),
      settingsPixForWoocommerceGetnet.pixButton || "Complete and Generate PIX"
    )
  );
};

const Block_Gateway_lkn_getnet_pix_for_woocommerce = {
  name: 'lkn_getnet_pix_for_woocommerce',
  label: labelPixForWoocommerceGetnet,
  content: window.wp.element.createElement(ContentPixForWoocommerceGetnet),
  edit: window.wp.element.createElement(ContentPixForWoocommerceGetnet),
  canMakePayment: () => true,
  ariaLabel: labelPixForWoocommerceGetnet,
  supports: {
    features: settingsPixForWoocommerceGetnet.supports
  }
};

window.wc.wcBlocksRegistry.registerPaymentMethod(Block_Gateway_lkn_getnet_pix_for_woocommerce);
