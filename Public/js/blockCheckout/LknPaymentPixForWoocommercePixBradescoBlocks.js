const settingsPixForWoocommerceBradesco = window.wc.wcSettings.getSetting('lkn_pix_bradesco_data', {});
const labelPixForWoocommerceBradesco = window.wp.htmlEntities.decodeEntities(settingsPixForWoocommerceBradesco.title) || 'PIX Bradesco';
const showPixButtonBradesco = settingsPixForWoocommerceBradesco.generate_pix_button === 'yes';
const useExternalCpfFieldBradesco = settingsPixForWoocommerceBradesco.use_external_cpf_field || false;
const externalCpfSourceBradesco = settingsPixForWoocommerceBradesco.external_cpf_source || 'none';

const ContentPixForWoocommerceBradesco = props => {
  const wcComponents = window.wc.blocksComponents;
  const [userCpf, setUserCpf] = window.wp.element.useState('');
  const { eventRegistration, emitResponse } = props;
  const { onPaymentSetup } = eventRegistration;

  // Function to get CPF/CNPJ from external plugins
  const getExternalCpfValue = () => {
    let cpfValue = '';
    
    if (externalCpfSourceBradesco === 'brazilian_fields') {
      // Try both CPF and CNPJ fields from Brazilian Fields plugin
      const cpfField = document.querySelector('#billing_cpf');
      const cnpjField = document.querySelector('#billing_cnpj');
      
      if (cpfField && cpfField.value) {
        cpfValue = cpfField.value.replace(/\D/g, '');
      } else if (cnpjField && cnpjField.value) {
        cpfValue = cnpjField.value.replace(/\D/g, '');
      }
    } else if (externalCpfSourceBradesco === 'woo_better') {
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
      let cpfValue = useExternalCpfFieldBradesco ? getExternalCpfValue() : userCpf;
      
      return {
        type: emitResponse.responseTypes.SUCCESS,
        meta: {
          paymentMethodData: {
            lkn_pix_for_woocommerce_bradesco_cpf_cnpj: cpfValue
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
    { className: "LknPixForWoocommerceBradescoPaymentFields" },
    window.wp.element.createElement("p", null, settingsPixForWoocommerceBradesco.description),
    // Only render CPF/CNPJ field if not using external plugins
    !useExternalCpfFieldBradesco && window.wp.element.createElement(wcComponents.TextInput, {
      id: "pix_for_woocommerce_bradesco_cpf_cnpj",
      label: "CPF/CNPJ",
      value: userCpf,
      onChange: handleCpfChange,
      onBlur: handleCpfBlur
    }),
    // Show notice if using external CPF field
    useExternalCpfFieldBradesco && window.wp.element.createElement(
      "p",
      { className: "external-cpf-notice", style: { fontSize: "0.9em", color: "#666", fontStyle: "italic", textAlign: "center" } },
      "CPF/CNPJ will be obtained from the form above."
    ),
    showPixButtonBradesco && window.wp.element.createElement(
      "button",
      {
        type: "button",
        className: "pix-generate-button",
        onClick: handlePixPayment
      },
      window.wp.element.createElement(
        "img",
        {
          src: settingsPixForWoocommerceBradesco.icon,
          alt: "Pix Icon"
        }
      ),
      settingsPixForWoocommerceBradesco.pixButton || "Complete and Generate PIX"
    )
  );
};

const PixForWoocommerceBradescoBlock = {
  name: 'lkn_pix_bradesco',
  label: labelPixForWoocommerceBradesco,
  content: window.wp.element.createElement(ContentPixForWoocommerceBradesco),
  edit: window.wp.element.createElement(ContentPixForWoocommerceBradesco),
  canMakePayment: () => true,
  ariaLabel: labelPixForWoocommerceBradesco,
  supports: {
    features: settingsPixForWoocommerceBradesco.supports || ['products']
  }
};

window.wc.wcBlocksRegistry.registerPaymentMethod(PixForWoocommerceBradescoBlock);