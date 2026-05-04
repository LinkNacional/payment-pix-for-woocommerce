const settingsPixForWoocommerceSicoob = window.wc.wcSettings.getSetting('lkn_pix_for_woocommerce_sicoob_data', {});
const labelPixForWoocommerceSicoob = window.wp.htmlEntities.decodeEntities(settingsPixForWoocommerceSicoob.title);
const showPixButtonSicoob = settingsPixForWoocommerceSicoob.generate_pix_button === 'yes';
const useExternalCpfFieldSicoob = settingsPixForWoocommerceSicoob.use_external_cpf_field || false;
const externalCpfSourceSicoob = settingsPixForWoocommerceSicoob.external_cpf_source || 'none';

const ContentPixForWoocommerceSicoob = props => {
  const wcComponents = window.wc.blocksComponents;
  const [userCpf, setUserCpf] = window.wp.element.useState('');
  const { eventRegistration, emitResponse } = props;
  const { onPaymentSetup } = eventRegistration;

  // Function to get CPF/CNPJ from external plugins
  const getExternalCpfValue = () => {
    let cpfValue = '';
    
    if (externalCpfSourceSicoob === 'brazilian_fields') {
      // Try both CPF and CNPJ fields from Brazilian Fields plugin
      const cpfField = document.querySelector('#billing_cpf');
      const cnpjField = document.querySelector('#billing_cnpj');
      
      if (cpfField && cpfField.value) {
        cpfValue = cpfField.value.replace(/\D/g, '');
      } else if (cnpjField && cnpjField.value) {
        cpfValue = cnpjField.value.replace(/\D/g, '');
      }
    } else if (externalCpfSourceSicoob === 'woo_better') {
      // Get value from Woo Better Calculator plugin
      const documentField = document.querySelector('#billing_document');
      
      if (documentField && documentField.value) {
        cpfValue = documentField.value.replace(/\D/g, '');
      }
    }
    
    return cpfValue;
  };

  const handleCpfChange = value => {
    const numericValue = value.replace(/\D/g, '');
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
      // Get CPF/CNPJ value from external field or internal field
      let cpfValue = useExternalCpfFieldSicoob ? getExternalCpfValue() : userCpf;
      
      return {
        type: emitResponse.responseTypes.SUCCESS,
        meta: {
          paymentMethodData: {
            lkn_pix_for_woocommerce_sicoob_cpf_cnpj: cpfValue
          }
        }
      };
    });
    return () => {
      unsubscribe();
    };
  }, [userCpf, emitResponse.responseTypes.ERROR, emitResponse.responseTypes.SUCCESS, onPaymentSetup]);

  // Ao clicar no botão Pix, simula o clique no botão padrão
  const handlePixPayment = (event) => {
    const button = event.currentTarget;
    button.disabled = true; // trava o botão
    const checkoutButton = document.querySelector('.wc-block-components-checkout-place-order-button');
    if (checkoutButton) {
      checkoutButton.click();
    }
    // Reabilita o botão após 7 segundos
    setTimeout(() => {
      button.disabled = false;
    }, 7000);
  };

  return window.wp.element.createElement(
    "div",
    { className: "LknPixForWoocommerceSicoobPaymentFields" },
    window.wp.element.createElement("p", null, settingsPixForWoocommerceSicoob.description),
    // Only render CPF/CNPJ field if not using external plugins
    !useExternalCpfFieldSicoob && window.wp.element.createElement(wcComponents.TextInput, {
      id: "pix_for_woocommerce_sicoob_cpf_cnpj",
      label: "CPF/CNPJ",
      value: userCpf,
      onChange: handleCpfChange,
      onBlur: handleCpfBlur
    }),
    // Show notice if using external CPF field
    useExternalCpfFieldSicoob && window.wp.element.createElement(
      "p",
      { className: "external-cpf-notice", style: { fontSize: "0.9em", color: "#666", fontStyle: "italic", textAlign: "center" } },
      "CPF/CNPJ will be obtained from the form above."
    ),
    showPixButtonSicoob && window.wp.element.createElement(
      "button",
      {
        type: "button",
        className: "pix-generate-button",
        onClick: handlePixPayment
      },
      window.wp.element.createElement(
        "img",
        {
          src: settingsPixForWoocommerceSicoob.icon,
          alt: "Pix Icon"
        }
      ),
      settingsPixForWoocommerceSicoob.pixButton || "Complete and Generate PIX"
    )
  );
};

const PixForWoocommerceSicoobBlock = {
  name: 'lkn_pix_for_woocommerce_sicoob',
  label: labelPixForWoocommerceSicoob,
  content: window.wp.element.createElement(ContentPixForWoocommerceSicoob),
  edit: window.wp.element.createElement(ContentPixForWoocommerceSicoob),
  canMakePayment: () => true,
  ariaLabel: labelPixForWoocommerceSicoob,
  supports: {
    features: settingsPixForWoocommerceSicoob.supports
  }
};

window.wc.wcBlocksRegistry.registerPaymentMethod(PixForWoocommerceSicoobBlock);