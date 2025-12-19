const cieloPixSettingsWoocommerce = window.wc.wcSettings.getSetting('lkn_cielo_pix_for_woocommerce_data', {})
const cieloPixWoocommerce = window.wp.htmlEntities.decodeEntities(cieloPixSettingsWoocommerce.title || 'Cielo Pix')

const ContentCieloPixWoocommerce = props => {
  const wcComponents = window.wc.blocksComponents
  const [userCpf, setUserCpf] = window.wp.element.useState('')
  const {
    eventRegistration,
    emitResponse
  } = props
  const {
    onPaymentSetup
  } = eventRegistration
  
  const handleCpfChangeWoocommerce = value => {
    const numericValue = value.replace(/\D/g, '')
    setUserCpf(numericValue)
  }
  
  const handleCpfBlurWoocommerce = () => {
    let maskedValue = ''
    const value = userCpf

    if (value.length === 11) {
      // CPF mask
      maskedValue = value.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4')
    } else if (value.length === 14) {
      // CNPJ mask
      maskedValue = value.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5')
    } else {
      maskedValue = value
    }
    setUserCpf(maskedValue)
  }
  
  window.wp.element.useEffect(() => {
    const unsubscribe = onPaymentSetup(async () => {
      return {
        type: emitResponse.responseTypes.SUCCESS,
        meta: {
          paymentMethodData: {
            billing_cpf: userCpf
          }
        }
      }
    })

    return () => {
      unsubscribe()
    }
  }, [userCpf, emitResponse.responseTypes.ERROR, emitResponse.responseTypes.SUCCESS, onPaymentSetup])
  
  return React.createElement('div', {
    id: 'LknCieloPixFields'
  }, 
    React.createElement('p', null, cieloPixSettingsWoocommerce.description || 'Pay with Cielo Pix'), 
    React.createElement(wcComponents.TextInput, {
      label: 'CPF/CNPJ',
      maxlength: '18',
      value: userCpf,
      onChange: handleCpfChangeWoocommerce,
      onBlur: handleCpfBlurWoocommerce
    })
  )
}

const blockGatewayCieloPixWoocommerce = {
  name: 'lkn_cielo_pix_for_woocommerce', // Corrigido para match com a classe PHP
  label: cieloPixWoocommerce,
  content: window.wp.element.createElement(ContentCieloPixWoocommerce),
  edit: window.wp.element.createElement(ContentCieloPixWoocommerce),
  canMakePayment: () => true,
  ariaLabel: cieloPixWoocommerce,
  supports: {
    features: cieloPixSettingsWoocommerce.supports || []
  }
}

window.wc.wcBlocksRegistry.registerPaymentMethod(blockGatewayCieloPixWoocommerce)