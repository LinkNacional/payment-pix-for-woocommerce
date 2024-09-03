pixCodeButton = document.querySelector('#lknPaymentPixForWoocommercePixCodeButton')
if(pixCodeButton){
        
    pixCodeButton.addEventListener('click', (e) => {
        e.preventDefault()
        
        linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
        linkInput.select()
        navigator.clipboard.writeText(linkInput.value)
    })
      
    function changeModalVisibility(){
        modal = document.querySelector('#lknPaymentPixForWoocommerceShareModal')
        if(modal){
            if(modal.style.display == 'none' ||  !modal.style.display){
            modal.style.display = 'flex'
            }else{
            modal.style.display = 'none'
            }  
        }
    }
      
    shareButton = document.querySelector('#lknPaymentPixForWoocommerceSharePixCodeButton')
    if(shareButton){
        shareButton.addEventListener('click', () => {
            changeModalVisibility()
        })
    }
    
    pixSpan = document.querySelector('#lknPaymentPixForWoocommercePixCodeSpan')
    if(pixSpan && shareButton){
        spanStyle = getComputedStyle(pixSpan).width
        shareButton.style.width = spanStyle
    }
      
    shareButtonEmail = document.querySelector('#lknPaymentPixForWoocommerceShareButtonIconEmail')
    shareButtonWhatsapp = document.querySelector('#lknPaymentPixForWoocommerceShareButtonIconWhatsapp')
    shareButtonTelegram = document.querySelector('#lknPaymentPixForWoocommerceShareButtonIconTelegram')
    linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
      
    if(
        shareButtonEmail && 
        linkInput &&
        shareButtonWhatsapp &&
        shareButtonTelegram
    ){
        shareButtonWhatsapp.href = 'https://api.whatsapp.com/send?text=' + linkInput.value
        shareButtonTelegram.href = 'https://t.me/share/url?url=' + linkInput.value
        shareButtonEmail.href    = 'mailto:?subject=Pix&body=' + linkInput.value
    
        shareButtonWhatsapp.target = "_blank"
        shareButtonTelegram.target = "_blank"
    }
      
      
      
    //Lógica para alterar o texto do botão caso o tema seja o Divi
    shareButtons = document.querySelectorAll('.lknPaymentPixForWoocommerceShareButtonIcon')
    if(shareButtons && currentTheme == 'Divi' || currentTheme == 'Divi Ecommerce'){
        shareButtons.forEach(shareButton => {
            shareButton.style.color = '#2EA3F2'
        })
    }
}