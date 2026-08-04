const settingsPixForWoocommerceC6 = window.wc.wcSettings.getSetting('lkn_pix_for_woocommerce_c6_data', {});
const labelPixForWoocommerceC6 = window.wp.htmlEntities.decodeEntities(settingsPixForWoocommerceC6.title);
const showPixButtonC6 = settingsPixForWoocommerceC6.generate_pix_button === 'yes';

const ContentPixForWoocommerceC6 = props => {
  const wcComponents = window.wc.blocksComponents;
  const [userCpf, setUserCpf] = window.wp.element.useState('');
  const [hasExternalField, setHasExternalField] = window.wp.element.useState(false);
  const { eventRegistration, emitResponse } = props;
  const { onPaymentSetup } = eventRegistration;

  // Auto-detect external CPF/CNPJ fields in the DOM
  window.wp.element.useEffect(() => {
    const externalSelectors = '#billing_cpf, #billing_cnpj, #billing_document';
    
    // Check immediately (field may already exist)
    const existingEl = document.querySelector(externalSelectors);
    let externalFieldFound = false;

    if (existingEl) {
      externalFieldFound = true;
      setHasExternalField(true);
      setUserCpf(existingEl.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase());
    } else {
    }

    // Poll every 1s — only stops on gateway change (unmount)
    // Uses externalFieldFound boolean to skip redundant work
    const timer = setInterval(() => {
      const externalEl = document.querySelector(externalSelectors);

      if (externalEl) {
        if (!externalFieldFound) {
          externalFieldFound = true;
          setHasExternalField(true);
          setUserCpf(externalEl.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase());
        } else {
        }
      } else {
        if (externalFieldFound) {
          externalFieldFound = false;
          setHasExternalField(false);
          setUserCpf('');
        } else {
        }
      }
    }, 1000);

    return () => {
      clearInterval(timer);
    };
  }, []);

  // Get value from external field on payment setup
  const getExternalCpfValue = () => {
    const cpfField = document.querySelector('#billing_cpf');
    const cnpjField = document.querySelector('#billing_cnpj');
    const docField = document.querySelector('#billing_document');

    if (cpfField && cpfField.value) return cpfField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    if (cnpjField && cnpjField.value) return cnpjField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    if (docField && docField.value) return docField.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    return '';
  };

  const handleCpfChange = value => {
    const numericValue = value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
    setUserCpf(numericValue);
  };

  const handleCpfBlur = () => {
    let maskedValue = '';
    const value = userCpf;
    if (value.length === 11) {
      maskedValue = value.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
    } else if (value.length === 14) {
      maskedValue = value.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
    } else {
      maskedValue = value;
    }
    setUserCpf(maskedValue);
  };

  window.wp.element.useEffect(() => {
    const unsubscribe = onPaymentSetup(async () => {
      let cpfValue = hasExternalField ? getExternalCpfValue() : userCpf;
      
      return {
        type: emitResponse.responseTypes.SUCCESS,
        meta: {
          paymentMethodData: {
            pix_for_woocommerce_cpf_cnpj: cpfValue
          }
        }
      };
    });
    return () => {
      unsubscribe();
    };
  }, [userCpf, hasExternalField, emitResponse.responseTypes.ERROR, emitResponse.responseTypes.SUCCESS, onPaymentSetup]);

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
    { className: "LknPixForWoocommerceC6PaymentFields" },
    window.wp.element.createElement("p", null, settingsPixForWoocommerceC6.description),
    !hasExternalField && window.wp.element.createElement(wcComponents.TextInput, {
      id: "pix_for_woocommerce_cpf_cnpj",
      label: "CPF/CNPJ",
      value: userCpf,
      onChange: handleCpfChange,
      onBlur: handleCpfBlur
    }),
    hasExternalField && window.wp.element.createElement(
      "p",
      { className: "external-cpf-notice", style: { fontSize: "0.9em", color: "#666", fontStyle: "italic", textAlign: "center" } },
      settingsPixForWoocommerceC6.externalCpfNotice || "CPF/CNPJ will be obtained from the form above."
    ),
    showPixButtonC6 && window.wp.element.createElement(
      "button",
      {
        type: "button",
        className: "pix-generate-button",
        onClick: handlePixPayment
      },
      window.wp.element.createElement(
        "img",
        {
          src: settingsPixForWoocommerceC6.icon,
          alt: "Pix Icon"
        }
      ),
      settingsPixForWoocommerceC6.pixButton || "Complete and Generate PIX"
    )
  );
};

const Block_Gateway_lkn_pix_for_woocommerce_c6 = {
  name: 'lkn_pix_for_woocommerce_c6',
  label: labelPixForWoocommerceC6,
  content: window.wp.element.createElement(ContentPixForWoocommerceC6),
  edit: window.wp.element.createElement(ContentPixForWoocommerceC6),
  canMakePayment: () => true,
  ariaLabel: labelPixForWoocommerceC6,
  supports: {
    features: settingsPixForWoocommerceC6.supports
  }
};

window.wc.wcBlocksRegistry.registerPaymentMethod(Block_Gateway_lkn_pix_for_woocommerce_c6);
