const pixCodeButton = document.querySelector('#lknPaymentPixForWoocommercePixCodeButton')
if (pixCodeButton) {
  pixCodeButton.addEventListener('click', (e) => {
    e.preventDefault()

    const linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
    linkInput.select()
    navigator.clipboard.writeText(linkInput.value)
  })

  function changeModalVisibility() {
    const modal = document.querySelector('#lknPaymentPixForWoocommerceShareModal')
    const modalContent = document.querySelector('#lknPaymentPixForWoocommerceShareModalContent')
    if (modal && modalContent) {
      modal.addEventListener('click', () => {
        modal.style.display = 'none'
      })
      modalContent.addEventListener('click', (event) => {
        event.stopPropagation()
      })
      if (modal.style.display == 'none' || !modal.style.display) {
        modal.style.display = 'flex'
      } else {
        modal.style.display = 'none'
      }
    }
  }

  const shareButton = document.querySelector('#lknPaymentPixForWoocommerceSharePixCodeButton')
  if (shareButton) {
    shareButton.addEventListener('click', () => {
      changeModalVisibility()
    })
  }

  const pixSpan = document.querySelector('#lknPaymentPixForWoocommercePixCodeSpan')
  if (pixSpan && shareButton) {
    const spanStyle = getComputedStyle(pixSpan).width
    shareButton.style.width = spanStyle
  }

  const shareButtonEmail = document.querySelector('#lknPaymentPixForWoocommerceShareButtonIconEmail')
  const shareButtonWhatsapp = document.querySelector('#lknPaymentPixForWoocommerceShareButtonIconWhatsapp')
  const shareButtonTelegram = document.querySelector('#lknPaymentPixForWoocommerceShareButtonIconTelegram')
  const linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')

  if (
    shareButtonEmail &&
    linkInput &&
    shareButtonWhatsapp &&
    shareButtonTelegram
  ) {
    shareButtonWhatsapp.href = 'https://api.whatsapp.com/send?text=' + linkInput.value
    shareButtonTelegram.href = 'https://t.me/share/url?url=' + linkInput.value
    shareButtonEmail.href = 'mailto:?subject=Pix&body=' + linkInput.value

    shareButtonWhatsapp.target = '_blank'
    shareButtonTelegram.target = '_blank'
  }

  // Lógica para alterar o texto do botão caso o tema seja o Divi
  const shareButtons = document.querySelectorAll('.lknPaymentPixForWoocommerceShareButtonIcon')
  if (shareButtons && currentTheme == 'Divi' || currentTheme == 'Divi Ecommerce') {
    shareButtons.forEach(shareButton => {
      shareButton.style.color = '#2EA3F2'
    })
  }
}
