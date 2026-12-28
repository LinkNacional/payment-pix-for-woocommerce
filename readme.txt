=== Pix for WooCommerce ===
Contributors: linknacional
Tags: woocommerce, bradesco, pix, c6, sicoob
Requires at least: 5.0
Tested up to: 7.1
Stable tag: 1.14.4
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Donate link: https://paraquemdoar.org/doar/

Accept Pix payments via Key, PagHiper, C6, SICOOB, Bradesco, Cielo, Rede, Banco do Brasil, Asaas, or Getnet. The complete Pix solution for WooCommerce stores in Brazil.


== Description ==

Integrate **Pix**, Brazil's revolutionary instant payment system, into your [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) store with our powerful and flexible gateway plugin.

Offer your customers a fast, secure, and modern checkout experience. This plugin allows you to receive Pix payments through ten different methods, giving you the flexibility to choose what works best for your business:

* **Direct Pix Key**
* **PagHiper Gateway**
* **C6 Bank Integration**
* **SICOOB Bank Integration**
* **Bradesco Bank Integration**
* **Cielo Pix Gateway**
* **Rede Pix Gateway**
* **Bank BB Integration - Banco do Brasil Pix API**
* **Asaas Pix Gateway**
* **Getnet Pix Gateway**


== Features ==

* **Ten Integration Modes:** Choose the best way to receive Pix payments.
    * **Direct Pix Key:** The simplest setup. Just enter your registered Pix key (CPF/CNPJ, E-mail, Phone, Randon Code) and you're ready to sell. The plugin generates a "copy and paste" code and a QR Code for your customers.
    * **PagHiper Gateway:** Automate your sales with [PagHiper](https://www.paghiper.com). This integration provides a robust gateway to generate charges and automatically confirm payments, giving you and your customers more security and convenience.
    * **C6 Bank Integration:** Perfect for C6 Bank clients. Connect your account directly for seamless Pix charge generation and real-time automatic payment confirmation.
    * **SICOOB Bank Integration:** Perfect for SICOOB Bank clients. Connect your account directly for seamless Pix charge generation and real-time automatic payment confirmation.
    * **Bradesco Bank Integration:** Perfect for Bradesco Bank clients. Connect your account directly for seamless Pix charge generation and real-time automatic payment confirmation.
    * **Cielo Pix Gateway:** Accept Pix payments through Cielo, one of Brazil's largest payment processors, with automatic order confirmation.
    * **Rede Pix Gateway:** Accept Pix payments through Rede (Itaú), with automatic order confirmation and robust integration.
    * **Banco do Brasil Bank Integration:** Perfect for Banco do Brasil BB Bank clients. Connect your account directly for seamless Pix charge generation and real-time automatic payment confirmation.
    * **Asaas Pix Gateway:** Accept Pix payments through [Asaas](https://www.asaas.com), a Brazilian payments platform, with automatic order confirmation.
    * **Getnet Pix Gateway:** Accept Pix payments through Getnet (Santander), with automatic order confirmation driven by the Getnet payment notification.

* **Automatic QR Code Generation:** A dynamic QR Code is generated for every order.
* **"Pix Copia e Cola" Button:** A one-click button for customers on desktop to easily copy the payment code.
* **Automatic Order Confirmation:** Integrations with PagHiper, C6 Bank, SICOOB Bank, Bradesco Bank, Cielo, Rede, Asaas, and Getnet handle payment confirmation automatically, updating the order status in WooCommerce.
* **Easy to Configure:** A clean and intuitive settings panel to get you started in minutes.

Start selling with Pix today and boost your conversions in the Brazilian market!

== Screenshots ==

1. C6 Pix payment template on checkout.
2. C6 Pix gateway payment option on the WooCommerce checkout page.
3. C6 Pix gateway configuration page in the admin panel.
4. Basic Pix payment template on checkout.
5. Basic Pix gateway payment option on the WooCommerce checkout page.
6. Basic Pix gateway configuration page in the admin panel.
7. PagHiper Pix payment template on checkout.
8. PagHiper Pix gateway payment option on the WooCommerce checkout page.
9. PagHiper Pix gateway configuration page in the admin panel.

== Recommended Integrations ==

The plugin ships direct integrations for Pix Key, PagHiper, C6, SICOOB, Bradesco, Cielo, Rede, Banco do Brasil, Asaas and Getnet. If you need to process Pix payments through other major Brazilian gateways, we recommend the following official plugins:

* **Payment Method Discounts:** To configure discounts based on payment methods, we recommend using the [Link Invoice for WooCommerce](https://br.wordpress.org/plugins/invoice-payment-for-woocommerce/) plugin.
* **Cielo:** To accept Pix payments through the Cielo gateway, we recommend using the [Cielo para WooCommerce](https://br.wordpress.org/plugins/lkn-wc-gateway-cielo/) plugin.
* **eRede (Itaú):** For processing Pix payments with the eRede (Itaú) gateway, we recommend the [Rede para WooCommerce](https://wordpress.org/plugins/woo-rede/) plugin.


== Minimum Requirements ==

For this plugin to work correctly, you will need:

* WordPress version 5.0 or later.
* WooCommerce version 5.0 or later.
* PHP version 8.2 or later.
* An active SSL Certificate is highly recommended for secure transactions.


== Installation ==

There are two ways to install the Pix Payment Gateway for WooCommerce plugin:

= From your WordPress Dashboard (Recommended) =

1. In your WordPress admin panel, navigate to **Plugins > Add New**.
2. Use the search bar to find "Pix Payment Gateway for WooCommerce".
3. Locate the plugin in the search results and click the **Install Now** button.
4. Once the installation is complete, click the **Activate** button.

= Manual Upload via .zip File =

1. Download the plugin's `.zip` file from the official WordPress.org plugin page.
2. In your WordPress admin panel, navigate to **Plugins > Add New**.
3. At the top of the page, click the **Upload Plugin** button.
4. Click **Choose File** and select the `.zip` file you downloaded in step 1.
5. Click **Install Now**.
6. After the installation is complete, click the **Activate Plugin** button.

After activation, you can configure the plugin by navigating to **WooCommerce > Settings > Payments**.

== Usage ==

Configuring the plugin is straightforward. Follow these steps to set up your desired Pix payment method.

= Activating the Payment Method =

1. In your WordPress admin area, go to **WooCommerce > Settings**.
2. Click on the **Payments** tab.
3. You will see a list of all available payment gateways. Locate the one you want to configure:
    * **Pix Key**
    * **Pix with PagHiper**
    * **Pix C6**
    * **Pix SICOOB**
    * **Pix Bradesco**
4. Enable your chosen method by using the toggle switch.
5. Click the **Manage** button to enter its specific settings.

= Configuration Details =

After clicking **Manage**, you will need to fill in the required information for your chosen method:

* **For Pix Key:**
    1. Enter a **Title** and **Description** that will be shown to your customer at checkout.
    2. Add your registered **Pix Key** (e.g., your e-mail, phone number, or CNPJ).
    3. Click **Save changes**.

* **For Pix with PagHiper:**
    1. Enter the **Title** and **Description**.
    2. Input your PagHiper **API Key** and **Token** (found in your PagHiper dashboard).
    3. Configure any other available settings to your preference.
    4. Click **Save changes**.

* **For Pix C6:**
    1. Enter the **Title** and **Description**.
    2. Input your C6 Bank API credentials: **Client ID** and **Client Secret**.
    3. Adjust additional settings as needed.
    4. Click **Save changes**.

* **For Pix SICOOB:**
    1. Enter the **Title** and **Description**.
    2. Input your SICOOB Bank API credentials: **Client ID** and **Access Token**.
    3. Enter your registered **Pix Key** at SICOOB.
    4. Adjust additional settings as needed.
    5. Click **Save changes**.

* **For Pix Bradesco:**
    1. Enter the **Title** and **Description**.
    2. Input your Bradesco Bank API credentials: **Client ID** and **Client Secret**.
    3. Upload your Bradesco mTLS certificates (.cert and .key files).
    4. Enter your registered **Pix Key** at Bradesco.
    5. Adjust additional settings as needed.
    6. Click **Save changes**.

* **For Cielo Pix Gateway:**
    1. Enter the **Title** and **Description**.
    2. Input your Cielo **Merchant Id** and **Merchant Key** (found in your Cielo dashboard).
    3. Configure any other available settings to your preference.
    4. Click **Save changes**.

* **For Rede Pix Gateway:**
    1. Enter the **Title** and **Description**.
    2. Input your Rede **Pv** and **Token** (found in your Rede dashboard).
    3. Configure any other available settings to your preference.
    4. Click **Save changes**.

Your configured Pix method will now be available for customers at checkout.

== Enjoying the Plugin? ==

If you find the **Pix Payment Gateway for WooCommerce** plugin useful, please consider leaving a 5-star review on WordPress.org.

Your feedback is invaluable to us. It not only helps other store owners discover the plugin but also motivates us to continue developing and improving it. A positive review is the best way to show your support for our work.

[**Leave your review here!**](https://wordpress.org/support/plugin/payment-gateway-pix-for-woocommerce/reviews/#new-post)

Thank you for being a part of our community!


== Frequently Asked Questions ==

= Which integration method should I use: Pix Key, PagHiper, C6 Bank, SICOOB Bank, or Bradesco Bank? =

* This depends on your needs:
* **Pix Key:** Choose this for the simplest and quickest setup. It's ideal if you are just starting or have a low volume of sales and don't mind confirming payments manually by checking your bank statement.
* **PagHiper:** Choose this if you want a robust and automated solution that works with any Brazilian bank. PagHiper handles the charge generation and confirms the payment for you, automatically updating the order status in WooCommerce.
* **C6 Bank:** This is the perfect choice if you are a C6 Bank client. It offers a direct, secure, and automated integration with your bank account, also with automatic payment confirmation.
* **SICOOB Bank:** This is the perfect choice if you are a SICOOB Bank client. It offers a direct, secure, and automated integration with your bank account, also with automatic payment confirmation.
* **Bradesco Bank:** This is the perfect choice if you are a Bradesco Bank client. It offers a direct, secure, and automated integration with your bank account, also with automatic payment confirmation.

= Does the plugin automatically confirm payments and update the order status? =

* **Yes, for PagHiper, C6 Bank, SICOOB Bank, and Bradesco Bank integrations.** These methods communicate directly with the payment provider's API to confirm payments in real-time and update the order status automatically (e.g., from "Pending payment" to "Processing").
* **No, for the Pix Key method.** This method only generates a QR Code for your key. You will need to manually verify that you have received the payment in your bank account and then update the order status yourself in WooCommerce.

= Is there any fee to use this plugin? =

* The plugin itself is free and open-source, released under the GPL license.
* However, the payment services you connect to may have their own transaction fees. C6 Bank, SICOOB Bank, Bradesco Bank, and PagHiper have their own pricing plans for processing payments. The direct Pix Key method is usually subject to the fees of your own bank account for receiving payments. Please consult your payment provider for details.

= Do I need an SSL Certificate on my website? =

* **Yes, absolutely.** An SSL Certificate is essential for any e-commerce store. It encrypts the data between your customer's browser and your server, ensuring security and building trust. WooCommerce itself recommends (and often requires) an active SSL certificate to handle payments safely.

= Where do I find my API credentials for PagHiper, C6 Bank, SICOOB Bank, or Bradesco Bank? =

* **For PagHiper:** You can find your `apiKey` and `token` by logging into your PagHiper account dashboard, usually in a section called "Credenciais" or "API".
* **For C6 Bank:** You will need to generate `Client ID` and `Client Secret` credentials for API access. This process is done within your C6 Bank business account portal. Please refer to C6 Bank's official documentation for API credentials.
* **For SICOOB Bank:** You will need to obtain `Client ID` and `Access Token` credentials for API access. This process is done within your SICOOB Bank business account portal. Please refer to SICOOB Bank's official documentation for API credentials.
* **For Bradesco Bank:** You will need to generate `Client ID` and `Client Secret` credentials for API access, as well as upload mTLS certificates (.cert and .key files). This process is done within your Bradesco Bank business account portal. Please refer to Bradesco Bank's official documentation for API credentials.

== Support ==

If you need help or have questions, please post them in the [support forum](https://wordpress.org/support/plugin/payment-gateway-pix-for-woocommerce/) for the plugin on WordPress.org. We will be happy to assist you there.

== Changelog ==
= 1.14.4 - 2026/12/28 =
* Security: the public Banco do Brasil devolution webhook no longer trusts only the payload. A `devolucao` notification now re-queries the BB API (`GET /pix/v2/pix/{e2eid}`) before touching the order and only applies `refunded` when the bank confirms the devolution with the same id, status `DEVOLVIDO` and an amount no greater than the order total.
* Security: the `txid` returned by the bank must match the one stored on the order; if the API query fails or there is no e2eid, the notification is ignored and the order keeps its current status.
* Tests: new feature suite covering a forged devolution, a bank-confirmed devolution, an amount above the order total, another order's `txid` and an unpaid order.

= 1.14.3 - 2026/11/24 =
* Fix: the certificate upload for C6, Bradesco and Banco do Brasil validates the file content instead of its extension. The banks deliver the certificate and key with no extension in the name, and the previous validation rejected them with "Invalid file extension". The certificate is now recognized by `openssl_x509_read()` and the key by `openssl_pkey_get_private()`; files that are not valid PEM are still rejected.
* Fix: saving the settings with the certificates filled in wiped the other fields (credentials, Pix key, environment). The save replaced the whole option with whatever arrived in the request. Settings are now merged with the existing ones and an empty payload is rejected with HTTP 400 instead of overwriting everything (C6, Bradesco and Banco do Brasil).
* Fix: the settings page reloaded when clicking "Save changes" because the script looked for a form with `id="mainform"` that the plugin does not render. The submit is now intercepted and sent over AJAX (C6, Cielo, Rede, Sicoob, Bradesco, Banco do Brasil, Asaas, Getnet, PagHiper and Pix).
* Security: filename validation, the 2 MB limit and the PHP code block on the content remain active on the certificate upload.
* Tweak: removed the extension and MIME parameters that were no longer used by the validation functions.
* Tests: new feature test suite covering the certificate validation on the three gateways, with cases for a file without extension, plain text, disguised PHP code, empty file and path traversal.

= 1.14.2 - 2026/11/23 =
* Security: inbound rate limiting on public routes, a sliding window of 30 requests per minute per IP on the webhooks (C6, Bradesco, Banco do Brasil, Sicoob, PagHiper and Getnet) and 40 per minute on the status check routes, answering HTTP 429 when exceeded. When the limit is crossed the IP is blocked for 10 minutes and the site administrators receive an alert email.
* Security: the amount reported by the institution is compared with the order total before confirmation (C6, Bradesco, Banco do Brasil, Sicoob and Asaas). An amount below the total keeps the order pending, writes an order note and stores the `_<gateway>_amount_mismatch` metadata.
* Fix: the Pix Rede `pixCompleteStatus()` read the Cielo settings (`woocommerce_lkn_cielo_pix_for_woocommerce_settings`) and used the wrong completion status.
* Fix: the `clearOrderLogs` route only sanitized `gateway_id` as text; an empty value wiped the log metadata for every gateway. It now has an allowlist of gateways and answers 400 for an invalid value.
* Tweak: `clearOrderLogs` processes orders in batches of 200 instead of loading every order at once, and returns only the number of cleared entries.

= 1.14.1 - 2026/11/23 =
* Security fix: C6, Bradesco, Banco do Brasil, Sicoob and PagHiper webhooks no longer confirm a payment based solely on the request body.
* Security fix: the payment status is queried from the bank API before the order is changed, and confirmation only happens when the institution reports the payment as completed.
* Security fix: transaction identifier is validated against the one stored on the order, rejecting repeated notifications.
* Tweak: webhook source IP is recorded in the order metadata for auditing.
* Tweak: when the bank API cannot be reached the notification is refused and the order stays pending.
* Tweak: translation catalog regenerated, the .pot was outdated since 1.14.0 and 127 strings were missing (Asaas, Getnet, refunds and devolutions).
* Fix: 19 strings used the wrong text domain (`payment-pix-for-woocommerce`) and were never translated.
* Tweak: pt_BR translation completed (614/614, no fuzzy and no obsolete entries) and the .mo rebuilt.
* Tweak: release package ships only the .pot, while .po and .mo stay versioned in the repository.
* Tweak: readme.txt renamed to lowercase and kept in English in the repository as lean documentation, with the changelog timeline in the official format and dates restored.

= 1.14.0 - 2026/09/18 =
* New: Asaas Pix payment gateway.
* New: Getnet Pix payment gateway.
* Tweak: Payment gateway styling for better theme compatibility.
* Fix: C6 Pix generation button on checkout.

= 1.13.0 - 2026/08/04 =
* New: Auto-refresh upon detecting C6 PIX order completion on the front-end.

= 1.12.0 - 2026/07/31 =
* New: Banco do Brasil payment gateway.
* Tweak: Remaining texts for translation.

= 1.11.4 - 2026/07/20 =
* Fix: C6 callback label.

= 1.11.3 - 2026/07/20 =
* Fix: Bradesco payment gateway constructor loading.
* Fix: Request parameter for Bradesco + C6.

= 1.11.2 - 2026/07/06 =
* Fix: Payment gateway image in the shortcode checkout version.

= 1.11.1 - 2026/07/03 =
* Fix: CPF/CNPJ component detection.

= 1.11.0 - 2026/06/23 =
* New standardized template for PIX payment gateways.
* Adjustments to payment gateways for CPF/CNPJ field detection.

= 1.10.3 - 2026/05/14 =
* New icon and banner for the plugin.

= 1.10.2 - 2026/05/08 =
* Adjustment to the Bradesco field ID.
* Adjustment to the Cielo layout.

= 1.10.1 - 2026/05/08 =
* Adjustment to the script on the classic checkout page.

= 1.10.0 - 2026/05/05 =
* New Bradesco PIX payment gateway.

= 1.9.0 - 2026/05/04 =
* New SICOOB PIX payment gateway.

= 1.8.0 - 2026/03/26 =
* Adjustments to the C6 payment gateway.

= 1.7.0 - 2026/03/23 =
* New webhook system for C6.
* Improvements to order notes in C6.

= 1.6.3 - 2026/03/19 =
* Removed MIME validation for certificate files.

= 1.6.2 - 2026/03/16 =
* Adjustment in CRT + KEY file validation.

= 1.6.1 - 2026/03/12 =
* Adjustment to error messages when saving data on the gateway configuration page.

= 1.6.0 - 2026/03/11 =
* Adjustment to the C6 certificate upload system.
* Template adjustments for C6, Rede, Cielo, and PagHiper.
* Security improvements to request routes.

= 1.5.0 - 2026/03/09 =
* New cron system for C6 PIX payment.

= 1.4.0 - 2025/12/24 =
* New Cielo Pix payment gateway.
* New Rede Pix payment gateway.

= 1.3.0 - 2025/11/17 =
* New PIX template for basic PIX.
* New PIX template for PagHiper.

= 1.2.2 - 2025/10/29 =
* Fix in basic PIX + PagHiper payment methods.

= 1.2.1 - 2025/09/25 =
* Adjustments for the WordPress environment.
* Translation fixes.
* README.md update.

= 1.2.0 - 2025/09/22 =
* New C6 PIX payment gateway.
* New C6 PIX template.

= 1.1.3 - 2025/04/23 =
* Change in actions to enable automatic updates.

= 1.1.2 - 2025/02/25 =
* Change in the default template of the PIX payment method.

= 1.1.1 - 2024/11/04 =
* Added composer.json file in main.yml.
* Fixed script insertion.
* Updated PagHiper documentation.
* Corrected translation variable name.
* Added checks for $_POST and $_GET variables.
* Verified attribute and URL escaping in template content.

= 1.1.0 - 2024/09/04 =
* Add modal to share Pix code;
* Add Pix QRCode in the administrator settings;
* Add setting to hide Pix code when the order is paid.

= 1.0.0 - 2024/08/19 =
* Plugin launch.

== Upgrade Notice ==
= 1.14.4 =
Security update: the Banco do Brasil devolution webhook now verifies the refund with the bank API before changing the order status. Update as soon as possible.

= 1.14.3 =
Fix: uploading the certificates no longer wipes the other gateway settings, the settings page no longer reloads on save, and the certificate files sent by the banks without an extension are now accepted. Update recommended.

= 1.14.2 =
Security update: inbound rate limiting on the public webhook and status routes, plus the amount reported by the bank is compared with the order total before a payment is confirmed. Update as soon as possible.

= 1.14.1 =
Security update: payment confirmation webhooks now verify the transaction with the bank API before changing the order status. Update as soon as possible.

= 1.14.0 =
* New Asaas Pix payment gateway.
* New Getnet Pix payment gateway.
* Payment gateway styling for better theme compatibility.
* Fix C6 Pix generation button on checkout.

= 1.2.2 =
* Fix payment pix.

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
