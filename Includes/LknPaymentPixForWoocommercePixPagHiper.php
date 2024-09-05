<?php
namespace Lkn\PaymentPixForWoocommerce\Includes;

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePixPagHiper extends WC_Payment_Gateway {

    public $configs;
    public $log;
    public $debug;

    public function __construct() {
        $this->id = 'lkn_pix_for_woocommerce_paghiper';
        $this->title = 'Pix PagHiper';        
        $this->has_fields = true; 
        $this->method_title       = esc_attr__( 'Pay with the Pix PagHiper', 'payment-pix-for-woocommerce' );
        $this->method_description = esc_attr__( 'Enable automatic payment confirmation through a PagHiper account', 'payment-pix-for-woocommerce' );


        // Define os campos de configuração do método de pagamento
        $this->init_form_fields();
        $this->init_settings();

        // Define as configurações do método de pagamento
        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option( 'debug' );
    }

    public function showPix($orderWCID){
        $order = wc_get_order( $orderWCID );

        if($order->get_payment_method() == 'lkn_pix_for_woocommerce_paghiper'){   
            if((($order->get_status() == 'processing' || $order->get_status() == 'completed') && $this->get_option('hidde_paid_pix') === 'yes')){
                return;
            }            
            wc_get_template(
                '/pixForWoocommercePaymentQRCodePixPagHiper.php',
                array(
                    'pixCodeBase64' => $order->get_meta('_pix_qrcode_base64'),
                    'pixCodeImageUrl' => $order->get_meta('_pix_qrcode_image_url'),
                    'pixCodeEmv' => $order->get_meta('_pix_qrcode_emv')
                ),
                'woocommerce/payment/',
                plugin_dir_path( __FILE__ ) . 'templates/'
            );
            
            wp_enqueue_script( 'lkn-woo-payment-pix-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixPagHiper.js', array(), '1.0.0', 'all' );
            wp_localize_script( 'lkn-woo-payment-pix-js', 'phpVariables', array( 
                'copiedText' => __('Copied!', 'payment-pix-for-woocommerce'),
            ));

            wp_enqueue_script( 'lkn-woo-payment-pix-share-modal-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixShareModal.js', array(), '1.0.0', 'all' );
            wp_localize_script('lkn-woo-payment-pix-share-modal-js', 'currentTheme', wp_get_theme()->get('Name'));
            
            wp_enqueue_style( 'lkn-woo-payment-pix-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixPagHiper.css', array(), '1.0.0', 'all' );
        }
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled'       => array(
                'title'   => esc_attr__( 'Enable/Disable', 'payment-pix-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enables payment with Pix', 'payment-pix-for-woocommerce'),
                'default' => 'no'
            ),
            'title'         => array(
                'title'       => esc_attr__('Title', 'payment-pix-for-woocommerce'),
                'type'        => 'text',
                'description' => __('This field controls the title which the user sees during checkout.', 'payment-pix-for-woocommerce'),
                'default'     => __('Pay with the Pix PagHiper', 'payment-pix-for-woocommerce'),
                'desc_tip'    => true,
            ),
            'title_general' => array(
				'title' => esc_attr__( 'General settings', 'payment-pix-for-woocommerce' ),
				'type'  => 'title',
			),            
            'api_key' => array(
                'title' => esc_attr__( 'PagHiper API Key', 'payment-pix-for-woocommerce' ),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__( 'Enter your PagHiper API key.', 'payment-pix-for-woocommerce' ),
                'desc_tip' => true,
                'default' => '',
            ),
            'api_token' => array(
                'title' => esc_attr__( 'PagHiper API Token', 'payment-pix-for-woocommerce' ),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__( 'Enter your PagHiper API token.', 'payment-pix-for-woocommerce' ),
                'desc_tip' => true,
                'default' => '',
            ),
            'pix_key_type' => array(
                'title'       => esc_attr__( 'Pix validity in days', 'payment-pix-for-woocommerce' ),
                'type'        => 'number',
                'description' => esc_attr__( 'Enter the validity of the pix in days. By default, the validity lasts until the end of the day.', 'payment-pix-for-woocommerce' ),
                'default'        => 0,
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'min'  => '0',
                    'step' => '1',
                ),
            ),
            'pix_min_value' => array(
                'title'       => esc_attr__( 'Minimum value to generate Pix', 'payment-pix-for-woocommerce' ),
                'type'        => 'number',
                'description' => esc_attr__( 'Enter the minimum purchase value to generate the pix', 'payment-pix-for-woocommerce' ),
                'default'        => 3,
                'desc_tip'    => true,
                'custom_attributes' => array(
                    'min'  => '3',
                    'max'  => '3',
                    'step' => '1',
                    'readonly' => 'readonly',
                ),
            ),
            'hidde_paid_pix' => array(
                'title' => esc_attr__( 'Hide Pix after payment', 'payment-pix-for-woocommerce' ),
                'label' => esc_attr__( 'Hide Pix QRCode for logged in customers with processing or completed order', 'payment-pix-for-woocommerce' ),
                'type' => 'checkbox',
                'desc_tip'    => true,
                'description' => esc_attr__( 'Enable this option to hide the Pix QR Code in my customer account that is processing or completed.', 'payment-pix-for-woocommerce' ),
                'default' =>  'no',
            ),
            'debug' => array(
                'title' => esc_attr__( 'Debug', 'payment-pix-for-woocommerce' ),
                'type' => 'checkbox',
                'label' => esc_attr__( 'Enable debug logs.', 'payment-pix-for-woocommerce' ) . ' ' . wp_kses_post( '<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ) . '" target="_blank">'. __('See logs', 'payment-pix-for-woocommerce') .'</a>'),
                'default' =>  'no',
            )
            
        );
    }

    public function payment_fields() { 
        
        wc_get_template(
            '/pixForWoocommercePaymentFieldsPixPagHiper.php',
            array(),
            'woocommerce/pix/',
            plugin_dir_path( __FILE__ ) . 'templates/'
        );
		wp_enqueue_style( 'lknPaymentPixForWoocommercePixPagHiperCss', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknPaymentPixForWoocommercePixPagHiper.css', array(), '1.0.0', 'all' );
        
    }
    
    final public function get_logger() {
        if ( class_exists( 'WC_Logger' ) ) {
            return new WC_Logger();
        } else {
            global $woocommerce;

            return $woocommerce->logger();
        }
    }

    public function process_payment($orderId) {
        
        $order = wc_get_order( $orderId );
        
		$valid = true;
        
		if ( $valid) {        
            
			try {
                if($_POST['pix_for_woocommerce_cpf'] === '' || !$this->validateCpfCnpj($_POST['pix_for_woocommerce_cpf'])){
                    throw new Exception(__('Please enter a valid CPF or CNPJ.', 'payment-pix-for-woocommerce'));
                }
                if ($this->get_option('api_key') == '') {
                    throw new Exception(__('API key is not configured. Please set the api key in the plugin settings.', 'payment-pix-for-woocommerce'));
                }
                $cpf = $_POST['pix_for_woocommerce_cpf'];
                $email = $order->get_billing_email();
                $tel = $order->get_billing_phone();
                
                $data = array(
                    "apiKey" => $this->get_option('api_key'),
                    "order_id" => $order->get_id(),
                    "payer_email" => $email,
                    "payer_name" => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                    "payer_cpf_cnpj" => $cpf,
                    "days_due_date" => $this->get_option('pix_key_type'),
                    "notification_url" => home_url('/wp-json/pixPagHiper/verifyPix'),
                    'partners_id' => '14P9ZE4C',
                    "items" => array()
                );

                // Adicione os itens da ordem ao array de itens
                foreach ($order->get_items() as $item) {                    
                    $product = $item->get_product();
                    $data['items'][] = array(
                        "item_id" => $product->get_id(),
                        "description" => $product->get_name(),
                        "quantity" => $item->get_quantity(),
                        "price_cents" => $product->get_price() * 100
                    );
                }

                
                $url = "https://pix.paghiper.com/invoice/create/";

                $response = wp_remote_post( $url, array(
                    'method' => 'POST',
                    'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
                    'body' => wp_json_encode($data)
                    )
                );
                
                
                if ( is_wp_error( $response ) ) {
                    $error_message = $response->get_error_message();
                    throw new Exception($error_message);
                } else {
                    $bodyResponse = json_decode(wp_remote_retrieve_body( $response ))->pix_create_request;
                    if ($this->get_option('debug') === 'yes') {
                        $this->log->log('info', $this->id, array(
                            'response' => array(
                                'image_url' => $bodyResponse->pix_code->qrcode_image_url,
                                'qrcode_base64' => $bodyResponse->pix_code->qrcode_base64,
                                'qrcode_emv' => $bodyResponse->pix_code->qrcode_emv,
                                'transaction_id' => $bodyResponse->transaction_id,
                                'result' => $bodyResponse->result,
                                'response_message' => $bodyResponse->response_message
                            ),
                            'request' => array(
                                'url' => $url,
                                'data' => $data
                            ),
                        ));
                    }
                    if($bodyResponse->result == 'success'){
                        $order->update_meta_data('_pix_qrcode_image_url', $bodyResponse->pix_code->qrcode_image_url);
                        $order->update_meta_data('_pix_qrcode_base64', $bodyResponse->pix_code->qrcode_base64);
                        $order->update_meta_data('_pix_qrcode_emv', $bodyResponse->pix_code->emv);
                        $order->update_meta_data('_pix_transaction_id', $bodyResponse->transaction_id);
                        $order->save();
                    }else{
                        throw new Exception($bodyResponse->response_message);
                    }
                }
            } catch ( Exception $e ) {
				$this->add_error( $e->getMessage() );
                $valid = false;
			}
		}
                
		if ( $valid ) {
            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url( $order )
            );
		} else {
            return array(
                'result'   => 'fail',
                'redirect' => ''
            );
		}
        
    }

    public function validateCpfCnpj($cpfCnpj) {
        // Remove caracteres especiais
        $cpfCnpj = preg_replace('/[^0-9]/', '', $cpfCnpj);

        // Verifica se é CPF
        if (strlen($cpfCnpj) === 11) {
            // Verifica se todos os dígitos são iguais
            if (preg_match('/(\d)\1{10}/', $cpfCnpj)) {
                return false;
            }

            // Calcula o primeiro dígito verificador
            $sum = 0;
            for ($i = 0; $i < 9; $i++) {
                $sum += intval($cpfCnpj[$i]) * (10 - $i);
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $sum += intval($cpfCnpj[$i]) * (11 - $i);
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Verifica se os dígitos verificadores estão corretos
            if ($cpfCnpj[9] == $digit1 && $cpfCnpj[10] == $digit2) {
                return true;
            } else {
                return false;
            }
        }
        // Verifica se é CNPJ
        elseif (strlen($cpfCnpj) === 14) {
            // Verifica se todos os dígitos são iguais
            if (preg_match('/(\d)\1{13}/', $cpfCnpj)) {
                return false;
            }

            // Calcula o primeiro dígito verificador
            $sum = 0;
            $weights = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 12; $i++) {
                $sum += intval($cpfCnpj[$i]) * $weights[$i];
            }
            $digit1 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Calcula o segundo dígito verificador
            $sum = 0;
            $weights = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < 13; $i++) {
                $sum += intval($cpfCnpj[$i]) * $weights[$i];
            }
            $digit2 = ($sum % 11 < 2) ? 0 : 11 - ($sum % 11);

            // Verifica se os dígitos verificadores estão corretos
            if ($cpfCnpj[12] == $digit1 && $cpfCnpj[13] == $digit2) {
                return true;
            } else {
                return false;
            }
        }

        return false;
    }
    
    public function add_error( $message ) {
		global $woocommerce;

		$title = '<strong>' . esc_html( $this->title ) . ':</strong> ';

		if ( function_exists( 'wc_add_notice' ) ) {
			$message = wp_kses( $message, array() );
			throw new Exception(wp_kses_post("{$title} {$message}"));
		} else {
			$woocommerce->add_error( $title . $message );
		}
	}

    public function checkoutScripts(): void {
        wp_enqueue_script( 'LknPaymentPixForWoocommerceFixInfiniteLoading-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommerceFixInfiniteLoading.js', array(), '1.0.0', true );
        wp_enqueue_script( 'LknPaymentPixForWoocommercePixPagHiper-js', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/js/LknPaymentPixForWoocommercePixPagHiper.js', array(), '1.0.0', true );
        wp_localize_script( 'LknPaymentPixForWoocommercePixPagHiper', 'phpVariables', array( 
            'copiedText' => __('Copied!', 'payment-pix-for-woocommerce'),
        ));
    }
}
?>