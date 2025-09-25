=== Pix Payment Gateway for WooCommerce ===
Contributors: linknacional
Tags: woocommerce,payment,pix,c6,paghiper
Requires at least: 5.0
Tested up to: 6.8
Stable tag: 1.2.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://opensource.org/licenses/MIT

Receive payments through Pix, Pix with PagHiper, or Pix C6.

== Description ==

Integrate Pix, Pix with PagHiper, or Pix C6 into your WooCommerce store and enable your customers to pay via Pix.

[PagHiper](https://www.paghiper.com) is a payment platform that provides a secure and efficient payment gateway for businesses to accept Pix payments in Brazil. When a customer chooses Pix as the payment method, transaction data is securely sent to PagHiper to process the payment.

Pix C6 is a new payment gateway option, allowing direct integration with C6 Bank for Pix charge generation.

- [PagHiper’s Privacy Policy](https://www.paghiper.com/contratos/politica-de-privacidade-paghiper.pdf)
- [PagHiper’s Terms of Service](https://www.paghiper.com/contratos/termos-e-condicoes-de-uso-paghiper.pdf)

**Dependencies**

Pix Payment Gateway for WooCommerce plugin is dependent on WooCommerce plugin, please make sure WooCommerce is installed and properly configured before starting Pix Payment Gateway for WooCommerce installation.

**User instructions**

1. Search the WordPress sidebar for 'Pix Payment Gateway for WooCommerce'.
2. In the WooCommerce options, navigate to 'Payments' and then proceed to the settings for 'Pix', 'Pix with PagHiper', or 'Pix C6' as your preferred choice.
3. Configure the required credentials for your selected payment gateway.
4. Save your settings.

You have successfully configured Pix Payment Gateway for WooCommerce and enabled your customers to pay via Pix.

== Installation ==

1. Look in the sidebar for the WordPress plugins area;
2. In installed plugins look for the 'add new' option in the header;
3. Click on the 'submit plugin' option in the page title and upload the payment-pix-for-woocommerce-master.zip plugin;
4. Click on the 'install now' button and then activate the installed plugin;

The Pix Payment Gateway for WooCommerce plugin is now live and working.

== Usage ==

= Payments Settings =

1. After installing the plugin, access the WordPress admin dashboard and navigate to the WooCommerce settings.
2. In the sidebar menu, click on "WooCommerce" and then on "Settings".
3. In the "Payments" tab, you'll see a list of available payment methods.
4. Locate "Pix", "Pix with PagHiper", or "Pix C6" in the list of payment methods and go to settings.
5. Enter the required configuration information for each payment method.
6. After configuring the payment methods, make sure to activate each one by toggling the switch.

== Frequently Asked Questions ==

= What is the license of the plugin? =

* This plugin is released under a GPL license.

= What do I need to use this plugin? =

* Have installed the WooCommerce plugin.

== Changelog ==

= 1.2.1 = *2025/09/25*
* Adjustments for the WordPress environment.
* Translation fixes.
* README.md update.

= 1.2.0 = *2025/09/22*
* New C6 PIX payment gateway.
* New C6 PIX template.

= 1.1.3 = *2025/04/23*
* Change in actions to enable automatic updates.

= 1.1.2 = *2025/02/25*
* Change in the default template of the PIX payment method.

= 1.1.1 = *2024/11/04*
* Added composer.json file in main.yml.
* Fixed script insertion.
* Updated PagHiper documentation.
* Corrected translation variable name.
* Added checks for $_POST and $_GET variables.
* Verified attribute and URL escaping in template content.

= 1.1.0 = *2024/09/04*
* Add modal to share Pix code;
* Add Pix QRCode in the administrator settings;
* Add setting to hide Pix code when the order is paid.

= 1.0.0 = *2024/08/19*
* Plugin launch.

== Upgrade Notice ==
= 1.2.1 =
* Adjustments for the WordPress environment.
* Translation fixes.
* README.md update.

= 1.2.0 =
* New C6 PIX payment gateway.
* New C6 PIX template.

= 1.1.0 =
* Add modal to share Pix code;
* Add Pix QRCode in the administrator settings;
* Add setting to hide Pix code when the order is paid.

= 1.0.0 =
* Plugin launch.