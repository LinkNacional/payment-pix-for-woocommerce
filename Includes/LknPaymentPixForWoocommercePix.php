<?php
namespace Lkn\PaymentPixForWoocommerce\Includes;

use Exception;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

class LknPaymentPixForWoocommercePix extends WC_Payment_Gateway {

    public $configs;
    public $log;
    public $debug;

    public function __construct() {
        $this->id = 'lkn_payment_pix_for_woocommerce_pix';
        $this->title = 'Pix QR Code';
        $this->has_fields = true; 
        $this->method_title       = esc_attr__( 'Pay with the Pix', 'payment-pix-for-woocommerce' );
        $this->method_description = esc_attr__( 'Enables and configures payments with Pix', 'payment-pix-for-woocommerce' );


        // Define os campos de configuração do método de pagamento
        $this->init_form_fields();
        $this->init_settings();

        // Define as configurações do método de pagamento
        $this->title = $this->get_option('title');
        $this->log = $this->get_logger();
        $this->debug = $this->get_option( 'debug' );
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled'       => array(
                'title'   => esc_attr__( 'Enable/Disable', 'payment-pix-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enables payment with Maxipago Pix', 'payment-pix-for-woocommerce'),
                'default' => 'no'
            ),
            'title'         => array(
                'title'       => esc_attr__('Title', 'payment-pix-for-woocommerce'),
                'type'        => 'text',
                'description' => __('This controls the title which the user sees during checkout.', 'payment-pix-for-woocommerce'),
                'default'     => __('Pay with the Maxipago Pix', 'payment-pix-for-woocommerce'),
                'desc_tip'    => true,
            ),            
            'maxipago' => array(
				'title' => esc_attr__( 'General configuration', 'payment-pix-for-woocommerce' ),
				'type'  => 'title',
			),
            'license' => array(
                'title' => esc_attr__( 'License', 'payment-pix-for-woocommerce' ),
                'type' => 'password',
                'custom_attributes' => array(
                    'required' => 'required'
                ),
                'description' => esc_attr__( 'License for Rede for WooCommerce plugin extensions.', 'payment-pix-for-woocommerce' ),
                'desc_tip' => true,
                'default' => '',
            ),
            'environment' => array(
				'title'       => esc_attr__( 'Reference Number', 'payment-pix-for-woocommerce' ),
				'type'        => 'select',
				'description' => esc_attr__( 'Choose the environment', 'payment-pix-for-woocommerce' ),
				'desc_tip'    => true,
				'class'       => 'wc-enhanced-select',
				'default'     => esc_attr__( 'test', 'payment-pix-for-woocommerce' ),
				'options' => array(
					'test'       => esc_attr__( 'Tests', 'payment-pix-for-woocommerce' ),
					'production' => esc_attr__( 'Production', 'payment-pix-for-woocommerce' ),
				),
			),
            'merchant_id'   => array(
                'title'       => __('Merchant ID', 'payment-pix-for-woocommerce'),
                'type'        => 'password',
                'description' => __('Your Maxipago Merchant ID.', 'payment-pix-for-woocommerce'),
                'default'     => '',
                'desc_tip'    => true,
                'required'    => true,
            ),
            'merchant_key'  => array(
                'title'       => __('Merchant Key', 'payment-pix-for-woocommerce'),
                'type'        => 'password',
                'description' => __('Your Maxipago Merchant Key.', 'payment-pix-for-woocommerce'),
                'default'     => '',
                'desc_tip'    => true,
                'required'    => true,
            ),
            'maxipago_pix' => array(
				'title' => esc_attr__( 'Pix Settings', 'payment-pix-for-woocommerce' ),
				'type'  => 'title',
			),
            'expiration_type' => array(
                'title'       => esc_attr__( 'Validity Type', 'payment-pix-for-woocommerce' ),
                'type'        => 'select',
                'description' => esc_attr__( 'Choose the pix validity type', 'payment-pix-for-woocommerce' ),
                'desc_tip'    => true,
                'class'       => 'wc-enhanced-select',
                'default'     => 'day',
                'options'     => array(
                    'day'    => esc_attr__( 'Day(s)', 'payment-pix-for-woocommerce' ),
                    'month'  => esc_attr__( 'Month(s)', 'payment-pix-for-woocommerce' ),
                ),
            ),
            'expiration_count' => array(
                'title'       => esc_attr__( 'Validity Number', 'payment-pix-for-woocommerce' ),
                'type'        => 'number',
                'description' => esc_attr__( 'Enter the pix validity number', 'payment-pix-for-woocommerce' ),
                'desc_tip'    => true,
                'default'     => '1',
                'required'    => true,
            ),
            'developers' => array(
                'title' => esc_attr__( 'Developer Settings', 'payment-pix-for-woocommerce' ),
                'type'  => 'title',
            ),
            'debug' => array(
                'title'   => esc_attr__( 'Debug', 'payment-pix-for-woocommerce' ),
                'type'    => 'checkbox',
                'label'   => esc_attr__( 'Enable debug logs', 'payment-pix-for-woocommerce' ),
            )
            
        );
    }

    public function payment_fields() { 
        
        wc_get_template(
            '/maxipagoPaymentPaymentFields.php',
            array(),
            'woocommerce/maxipago/',
            plugin_dir_path( __FILE__ ) . 'templates/'
        );
		wp_enqueue_style( 'woo-maxipago-pix-style', PAYMENT_PIX_FOR_WOOCOMMERCE_DIR_URL . 'Public/css/LknRedeForWoocommercePaymentFields.css', array(), '1.0.0', 'all' );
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
                
            } catch ( Exception $e ) {
				$this->add_error( $e->getMessage() );
                $valid = false;
			}
		}
                
		if ( $valid ) {
            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url( $order ),
            );
		} else {
            return array(
                'result'   => 'fail',
                'redirect' => '',
            );
		}
        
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


}
?>