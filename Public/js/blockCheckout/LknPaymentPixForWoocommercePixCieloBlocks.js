const cieloPixSettings = window.wc.wcSettings.getSetting('lkn_cielo_pix_for_woocommerce_data', {})
const cieloPix = window.wp.htmlEntities.decodeEntities(cieloPixSettings.title || 'Cielo Pix')

const ContentCieloPix = props => {
  const wcComponents = window.wc.blocksComponents
  const [userCpf, setUserCpf] = window.wp.element.useState('')
  const {
    eventRegistration,
    emitResponse
  } = props
  const {
    onPaymentSetup
  } = eventRegistration
  
  const handleCpfChange = value => {
    const numericValue = value.replace(/\D/g, '')
    setUserCpf(numericValue)
  }
  
  const handleCpfBlur = () => {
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
    React.createElement('p', null, cieloPixSettings.description || 'Pay with Cielo Pix'), 
    React.createElement(wcComponents.TextInput, {
      label: 'CPF/CNPJ',
      maxlength: '18',
      value: userCpf,
      onChange: handleCpfChange,
      onBlur: handleCpfBlur
    })
  )
}

const blockGatewayCieloPix = {
  name: 'lkn_cielo_pix_for_woocommerce', // Corrigido para match com a classe PHP
  label: cieloPix,
  content: window.wp.element.createElement(ContentCieloPix),
  edit: window.wp.element.createElement(ContentCieloPix),
  canMakePayment: () => true,
  ariaLabel: cieloPix,
  supports: {
    features: cieloPixSettings.supports || []
  }
}

window.wc.wcBlocksRegistry.registerPaymentMethod(blockGatewayCieloPix)