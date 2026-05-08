const settingsPixForWoocommerceCielo = window.wc.wcSettings.getSetting('lkn_cielo_pix_for_woocommerce_data', {});
const labelPixForWoocommerceCielo = window.wp.htmlEntities.decodeEntities(settingsPixForWoocommerceCielo.title) || 'PIX Cielo';
const showPixButtonCielo = settingsPixForWoocommerceCielo.generate_pix_button === 'yes';
const useExternalCpfFieldCielo = settingsPixForWoocommerceCielo.use_external_cpf_field || false;
const externalCpfSourceCielo = settingsPixForWoocommerceCielo.external_cpf_source || 'none';

const ContentPixForWoocommerceCielo = props => {
  const wcComponents = window.wc.blocksComponents;
  const [userCpf, setUserCpf] = window.wp.element.useState('');
  const { eventRegistration, emitResponse } = props;
  const { onPaymentSetup } = eventRegistration;

  // Function to get CPF/CNPJ from external plugins
  const getExternalCpfValue = () => {
    let cpfValue = '';
    
    if (externalCpfSourceCielo === 'brazilian_fields') {
      // Try both CPF and CNPJ fields from Brazilian Fields plugin
      const cpfField = document.querySelector('#billing_cpf');
      const cnpjField = document.querySelector('#billing_cnpj');
      
      if (cpfField && cpfField.value) {
        cpfValue = cpfField.value.replace(/\D/g, '');
      } else if (cnpjField && cnpjField.value) {
        cpfValue = cnpjField.value.replace(/\D/g, '');
      }
    } else if (externalCpfSourceCielo === 'woo_better') {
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
      let cpfValue = useExternalCpfFieldCielo ? getExternalCpfValue() : userCpf;
      
      return {
        type: emitResponse.responseTypes.SUCCESS,
        meta: {
          paymentMethodData: {
            billing_cpf: cpfValue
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
    { className: "LknPixForWoocommerceCieloPaymentFields" },
    window.wp.element.createElement("p", null, settingsPixForWoocommerceCielo.description),
    // Only render CPF/CNPJ field if not using external plugins
    !useExternalCpfFieldCielo && window.wp.element.createElement(wcComponents.TextInput, {
      id: "pix_for_woocommerce_cielo_cpf_cnpj",
      label: "CPF/CNPJ",
      value: userCpf,
      onChange: handleCpfChange,
      onBlur: handleCpfBlur
    }),
    // Show notice if using external CPF field
    useExternalCpfFieldCielo && window.wp.element.createElement(
      "p",
      { className: "external-cpf-notice", style: { fontSize: "0.9em", color: "#666", fontStyle: "italic", textAlign: "center" } },
      "CPF/CNPJ will be obtained from the form above."
    ),
    showPixButtonCielo && window.wp.element.createElement(
      "button",
      {
        type: "button",
        className: "pix-generate-button",
        onClick: handlePixPayment
      },
      window.wp.element.createElement(
        "img",
        {
          src: settingsPixForWoocommerceCielo.icon,
          alt: "Pix Icon"
        }
      ),
      settingsPixForWoocommerceCielo.pixButton || "Complete and Generate PIX"
    )
  );
};

const PixForWoocommerceCieloBlock = {
  name: 'lkn_cielo_pix_for_woocommerce',
  label: labelPixForWoocommerceCielo,
  content: window.wp.element.createElement(ContentPixForWoocommerceCielo),
  edit: window.wp.element.createElement(ContentPixForWoocommerceCielo),
  canMakePayment: () => true,
  ariaLabel: labelPixForWoocommerceCielo,
  supports: {
    features: settingsPixForWoocommerceCielo.supports || ['products']
  }
};

window.wc.wcBlocksRegistry.registerPaymentMethod(PixForWoocommerceCieloBlock);