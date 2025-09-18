const settingsPixForWoocommerceC6 = window.wc.wcSettings.getSetting('lkn_pix_for_woocommerce_c6_data', {});
const labelPixForWoocommerceC6 = window.wp.htmlEntities.decodeEntities(settingsPixForWoocommerceC6.title);

const ContentPixForWoocommerceC6 = props => {
  const wcComponents = window.wc.blocksComponents;
  const [userCpf, setUserCpf] = window.wp.element.useState('');
  const { eventRegistration, emitResponse } = props;
  const { onPaymentSetup } = eventRegistration;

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
      return {
        type: emitResponse.responseTypes.SUCCESS,
        meta: {
          paymentMethodData: {
            pix_for_woocommerce_cpf: userCpf
          }
        }
      };
    });
    return () => {
      unsubscribe();
    };
  }, [userCpf, emitResponse.responseTypes.ERROR, emitResponse.responseTypes.SUCCESS, onPaymentSetup]);

  return /*#__PURE__*/React.createElement("div", {
    className: "LknPixForWoocommerceC6PaymentFields"
  }, /*#__PURE__*/React.createElement("p", null, settingsPixForWoocommerceC6.description), /*#__PURE__*/React.createElement(wcComponents.TextInput, {
    id: "pix_for_woocommerce_cpf",
    label: "CPF/CNPJ",
    value: userCpf,
    onChange: handleCpfChange,
    onBlur: handleCpfBlur
  }));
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