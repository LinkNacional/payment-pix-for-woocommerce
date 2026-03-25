<?php
/**
 * Template dos campos de checkout PIX Bradesco
 *
 * @since      1.0.0
 * @package    LknPaymentPixForWoocommerce
 * @subpackage LknPaymentPixForWoocommerce/Includes/templates
 * @author     Link Nacional <contato@linknacional.com>
 */

defined('ABSPATH') || exit;
?>

<fieldset id="lkn-pix-bradesco-form" class="lkn-pix-form">
    <div class="form-row form-row-wide">
        <label for="bradesco_cpf_cnpj">
            <?php _e('CPF ou CNPJ', 'payment-pix-for-woocommerce'); ?>
            <span class="required">*</span>
        </label>
        <input 
            id="bradesco_cpf_cnpj" 
            name="bradesco_cpf_cnpj" 
            type="text" 
            class="input-text lkn-cpf-cnpj-mask" 
            placeholder="<?php _e('Digite seu CPF ou CNPJ', 'payment-pix-for-woocommerce'); ?>"
            maxlength="18"
            required
        />
        <span class="description">
            <?php _e('Necessário para identificação no PIX Bradesco', 'payment-pix-for-woocommerce'); ?>
        </span>
    </div>

    <?php if ($this->show_pix_button === 'yes'): ?>
    <div class="form-row form-row-wide lkn-pix-button-container">
        <button type="button" id="bradesco-pix-button" class="button lkn-pix-button">
            <img src="<?php echo plugin_dir_url(dirname(dirname(__FILE__))); ?>assets/icons/pix-icon.svg" alt="PIX" width="20" height="20">
            <?php _e('Pagar com PIX Bradesco', 'payment-pix-for-woocommerce'); ?>
        </button>
        <p class="lkn-pix-info">
            <?php _e('Pagamento instantâneo, disponível 24h por dia, 7 dias por semana', 'payment-pix-for-woocommerce'); ?>
        </p>
    </div>
    <?php endif; ?>

    <div class="clear"></div>
</fieldset>

<style>
.lkn-pix-form {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 20px;
    margin: 10px 0;
}

.lkn-pix-form .form-row {
    margin-bottom: 15px;
}

.lkn-pix-form label {
    font-weight: 600;
    color: #495057;
    display: block;
    margin-bottom: 5px;
}

.lkn-pix-form .required {
    color: #dc3545;
}

.lkn-pix-form input[type="text"] {
    width: 100%;
    padding: 12px;
    border: 1px solid #ced4da;
    border-radius: 4px;
    font-size: 16px;
    transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
}

.lkn-pix-form input[type="text"]:focus {
    border-color: #fd7e14;
    outline: 0;
    box-shadow: 0 0 0 0.2rem rgba(253, 126, 20, 0.25);
}

.lkn-pix-form .description {
    font-size: 14px;
    color: #6c757d;
    display: block;
    margin-top: 5px;
}

.lkn-pix-button-container {
    text-align: center;
    margin-top: 20px;
}

.lkn-pix-button {
    background: linear-gradient(45deg, #fd7e14, #e67e22);
    color: white !important;
    border: none;
    border-radius: 25px;
    padding: 12px 30px;
    font-size: 16px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    box-shadow: 0 4px 15px rgba(253, 126, 20, 0.3);
}

.lkn-pix-button:hover {
    background: linear-gradient(45deg, #e67e22, #d35400);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(253, 126, 20, 0.4);
}

.lkn-pix-button img {
    filter: brightness(0) invert(1);
}

.lkn-pix-info {
    margin-top: 10px;
    font-size: 14px;
    color: #6c757d;
    font-style: italic;
}

/* Feedback visual para validação */
.lkn-pix-form input.valid {
    border-color: #28a745;
}

.lkn-pix-form input.invalid {
    border-color: #dc3545;
}

.lkn-pix-form .error-message {
    color: #dc3545;
    font-size: 14px;
    margin-top: 5px;
    display: block;
}

/* Responsivo */
@media (max-width: 768px) {
    .lkn-pix-form {
        padding: 15px;
    }
    
    .lkn-pix-button {
        width: 100%;
        justify-content: center;
    }
}
</style>