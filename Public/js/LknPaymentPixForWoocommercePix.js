lknPaymentPixForWoocommercePixCodeButton = document.querySelector('#lknPaymentPixForWoocommercePixCodeButton')
if(lknPaymentPixForWoocommercePixCodeButton){
    lknPaymentPixForWoocommercePixCodeButton.addEventListener('click', function (e) {
        e.preventDefault();

        const linkInput = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
        linkInput.select()
        navigator.clipboard.writeText(linkInput.value)
    });
}

function lknPGPFGGiveWPCrcChecksum(string) {
    let crc = 0xFFFF
    const strlen = string.length

    for (let c = 0; c < strlen; c++) {
        crc ^= string.charCodeAt(c) << 8
        for (let i = 0; i < 8; i++) {
            if (crc & 0x8000) {
                crc = (crc << 1) ^ 0x1021
            } else {
                crc = crc << 1
            }
        }
    }
    let hex = crc & 0xFFFF
    if (hex < 0) {
        hex = 0xFFFFFFFF + hex + 1
    }
    hex = parseInt(hex, 10).toString(16).toUpperCase().padStart(4, '0')

    return hex
}

if(document.querySelector('#woocommerce_lkn_pix_for_woocommerce_pix_qr_code')){
    let keyTypeElement = document.querySelector('#woocommerce_lkn_pix_for_woocommerce_pix_key_type');
    let keyElement = document.querySelector('#woocommerce_lkn_pix_for_woocommerce_pix_key');
    let nameElement = document.querySelector('#woocommerce_lkn_pix_for_woocommerce_pix_name');
    let cityElement = document.querySelector('#woocommerce_lkn_pix_for_woocommerce_pix_city');

    phpVariables.pixKeyType = keyTypeElement && keyTypeElement.value;
    phpVariables.pixKey = keyElement && keyElement.value;
    phpVariables.pixName = nameElement && nameElement.value;
    phpVariables.pixCity = cityElement && cityElement.value;
    phpVariables.pixAmount = '';
}

function lknPGPFGGiveWPPixBuilder(amount = '') {
    const pixType = phpVariables.pixKeyType
    const pixKey = phpVariables.pixKey
    const pixName = phpVariables.pixName
    const pixCity = phpVariables.pixCity
    
    let key
    switch (pixType) {
        case 'tel':
            key = (pixKey.substr(0, 3) === '+55') ? pixKey : '+55' + pixKey.replace(/\D/g, '')
            break
        case 'cpf':
            key = pixKey.replace(/\D/g, '')
            break
        case 'cnpj':
            key = pixKey.replace(/\D/g, '')
            break
        default:
            key = pixKey
            break
    }
    const keyName = (pixName.length > 25) ? pixName.substr(0, 25).normalize('NFD').replace(/[\u0300-\u036f]/g, '') : pixName.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    const keyCity = (pixCity.length > 15) ? pixCity.substr(0, 15).normalize('NFD').replace(/[\u0300-\u036f]/g, '') : pixCity.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    const keyId = '***'

    // (00 Payload Format Indicator)
    // (26 Merchant Account Information)
    //   (00 GUI - Default br.gov.bcb.pix)
    //   (01 Chave Pix)
    // (52 Merchant Category Code)
    // (53 Transaction  Currency - BRL 986)
    // (54 Transaction Amount - Optional)
    // (58 Country Code - BR)
    // (59 Merchant Name)
    // (60 Merchant City)
    // (62 Additional Data Field - Default ***)
    // (63 CRC16 Chcksum)

    let qr = '000201'
    qr += '26' + (22 + key.length).toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false })
    qr += '0014BR.GOV.BCB.PIX'
    qr += '01' + key.length.toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false }) + key
    qr += '52040000'
    qr += '5303986' + ((amount.length === 0) ? '' : ('54' + amount.length.toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false }) + amount))
    qr += '5802BR'
    qr += '59' + keyName.length.toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false }) + keyName
    qr += '60' + keyCity.length.toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false }) + keyCity
    qr += '62' + (4 + keyId.length).toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false }) + '05' + keyId.length.toLocaleString('en-US', { minimumIntegerDigits: 2, useGrouping: false }) + keyId
    qr += '6304'
    qr += lknPGPFGGiveWPCrcChecksum(qr)

    return qr
}


divPixQRCode = document.querySelector('#lknPaymentPixForWoocommercePixQRCode')
if(divPixQRCode){
    console.log('divPixQRCode', divPixQRCode)

    const pixCode = lknPGPFGGiveWPPixBuilder(phpVariables.pixAmount);
    pixCodeInput  = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
    if(pixCodeInput){
        pixCodeInput.value = pixCode;
    }
    
    // Increase the size of the QR Code
    const qr = qrcode(10, 'L'); // Set the typeNumber to 10 for larger size and errorCorrectionLevel to 'L'
    qr.addData(pixCode);
    qr.make();
    
    // Generate the QR Code image
    const qrImage = qr.createImgTag(3); // Set the cellSize to 10 for larger size
    divPixQRCode.innerHTML = qrImage;
}else{

    pixCodeInput  = document.querySelector('#lknPaymentPixForWoocommercePixCodeInput')
    if(pixCodeInput){
        const pixCode = lknPGPFGGiveWPPixBuilder(phpVariables.pixAmount);
        pixCodeInput.value = pixCode;
        // Increase the size of the QR Code
        const qr = qrcode(10, 'L'); // Set the typeNumber to 10 for larger size and errorCorrectionLevel to 'L'
        qr.addData(pixCode);
        qr.make();
        
        // Generate the QR Code image
        const qrImage = qr.createImgTag(3); // Set the cellSize to 10 for larger size
        
        pixQRCodeInput = document.querySelector('#woocommerce_lkn_pix_for_woocommerce_pix_qr_code');
        if(pixQRCodeInput){
            divPixQRCode = pixQRCodeInput.parentNode
        
            pixQRCodeInput.parentNode.innerHTML = qrImage;
        
            parser = new DOMParser();
            qrCodeImage = qr.createImgTag(8);
            img = parser.parseFromString(qrCodeImage, 'text/html').querySelector('img');
        
            aDownloadQRCode = document.createElement('a');
            aDownloadQRCode.href = img.src;
            aDownloadQRCode.download = 'QRCode.png';
            aDownloadQRCode.textContent = phpVariables.downloadQRCodeText;
        
            divPixQRCode.appendChild(aDownloadQRCode);
            divPixQRCode.style.width = 'fit-content';
            divPixQRCode.style.display = 'flex';
            divPixQRCode.style.flexDirection = 'column';
            divPixQRCode.style.alignItems = 'center';
            divPixQRCode.style.gap = '10px';
        }
    }
    
}
