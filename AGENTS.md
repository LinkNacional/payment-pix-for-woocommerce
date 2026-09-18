# Pix for WooCommerce

## Project Structure

```
payment-pix-for-woocommerce/
├── payment-pix-for-woocommerce.php        # Plugin bootstrap (metadata, WP plugin header)
├── payment-pix-for-woocommerce-file.php    # Core bootstrap (constants, activation hooks, autoload, plugin runner)
├── uninstall.php                           # Uninstall handler
├── index.php                               # Entry guard
├── Admin/
│   ├── LknPaymentPixForWoocommerceAdmin.php # Admin-specific hooks & rendering
│   ├── index.php
│   └── partials/                            # Admin view templates
├── Includes/
│   ├── LknPaymentPixForWoocommerce.php              # Core plugin class (loader, DI container)
│   ├── LknPaymentPixForWoocommerceLoader.php        # Hook registrar
│   ├── LknPaymentPixForWoocommerceI18n.php          # Internationalization
│   ├── LknPaymentPixForWoocommerceActivator.php     # Activation routines
│   ├── LknPaymentPixForWoocommerceDeactivator.php   # Deactivation routines
│   ├── LknPaymentPixForWoocommerceHelper.php        # Shared helper utilities
│   ├── LknPaymentPixForWoocommercePix.php           # Base Pix Key gateway (direct key)
│   ├── LknPaymentPixForWoocommercePixBlocks.php     # Pix Key — WooCommerce Blocks support
│   ├── LknPaymentPixForWoocommercePixEndpoint.php   # Pix Key — REST endpoint for QR/code
│   ├── LknPaymentPixForWoocommercePixPagHiper.php           # PagHiper gateway
│   ├── LknPaymentPixForWoocommercePixPagHiperBlocks.php     # PagHiper — Blocks support
│   ├── LknPaymentPixForWoocommercePixPagHiperEndpoint.php   # PagHiper — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixC6.php                 # C6 Bank gateway
│   ├── LknPaymentPixForWoocommercePixC6Blocks.php           # C6 — Blocks support
│   ├── LknPaymentPixForWoocommercePixC6Endpoint.php         # C6 — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixSicoob.php             # SICOOB Bank gateway
│   ├── LknPaymentPixForWoocommerceSicoobBlocks.php          # SICOOB — Blocks support
│   ├── LknPaymentPixForWoocommerceSicoobEndpoint.php        # SICOOB — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixBradesco.php           # Bradesco Bank gateway
│   ├── LknPaymentPixForWoocommercePixBradescoBlocks.php     # Bradesco — Blocks support
│   ├── LknPaymentPixForWoocommercePixBradescoEndpoint.php   # Bradesco — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixCielo.php              # Cielo Pix gateway
│   ├── LknPaymentPixForWoocommercePixCieloBlocks.php        # Cielo — Blocks support
│   ├── LknPaymentPixForWoocommercePixCieloEndpoint.php      # Cielo — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixCieloRequest.php       # Cielo — API request helper
│   ├── LknPaymentPixForWoocommercePixRede.php               # Rede Pix gateway
│   ├── LknPaymentPixForWoocommercePixRedeBlocks.php         # Rede — Blocks support
│   ├── LknPaymentPixForWoocommercePixRedeEndpoint.php       # Rede — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixRedeHelper.php         # Rede — helper utilities
│   ├── LknPaymentPixForWoocommercePixRedeRequest.php        # Rede — API request helper
│   ├── LknPaymentPixForWoocommercePixAsaas.php              # Asaas gateway
│   ├── LknPaymentPixForWoocommercePixAsaasBlocks.php        # Asaas — Blocks support
│   ├── LknPaymentPixForWoocommercePixAsaasEndpoint.php      # Asaas — webhook endpoint
│   ├── LknPaymentPixForWoocommercePixGetnet.php             # Getnet gateway
│   ├── LknPaymentPixForWoocommercePixGetnetBlocks.php       # Getnet — Blocks support
│   ├── LknPaymentPixForWoocommercePixGetnetEndpoint.php     # Getnet — notification endpoint
│   ├── index.php
│   └── templates/                            # Gateway payment field & QR code templates
├── Public/
│   ├── LknPaymentPixForWoocommercePublic.php # Frontend/public-facing hooks
│   ├── index.php
│   └── partials/                             # Public view templates
├── languages/                                # .pot / .po translation files
├── vendor/                                   # Composer dependencies
├── composer.json
├── package.json                              # Node deps (qrcode, eslint)
└── .github/workflows/
```

## Namespace & Autoload

- **PSR-4 root:** `Lkn\`
- **Mappings:**
  - `Lkn\PaymentPixForWoocommerce\Includes\` → `Includes/`
  - `Lkn\PaymentPixForWoocommerce\Admin\` → `Admin/`
  - `Lkn\PaymentPixForWoocommerce\PublicView\` → `Public/`

## Naming Conventions

- **Plugin Name:** Pix for WooCommerce
- **Text Domain:** `lkn-payment-pix-for-woocommerce`
- **Classes:** `LknPaymentPixForWoocommerce*` (PascalCase)
- **Functions:** `payment_pix_for_woocommerce_*` (snake_case)
- **Hooks:** `payment_pix_for_woocommerce_*` (snake_case)
- **Constants:** `PAYMENT_PIX_FOR_WOOCOMMERCE_*` (UPPER_SNAKE)
- **Asset handles (CSS/JS):** `payment-pix-for-woocommerce`
- **`@package` doc tag:** `LknPaymentPixForWoocommerce`
- **Gateway IDs (defined in `PAYMENT_PIX_FOR_WOOCOMMERCE_GATEWAY_IDS`):**
  - `lkn_pix_for_woocommerce_c6`
  - `lkn_pix_for_woocommerce_sicoob`
  - `lkn_cielo_pix_for_woocommerce`
  - `lkn_rede_pix_for_woocommerce`
  - `lkn_pix_bradesco`
  - `lkn_asaas_pix_for_woocommerce`
  - `lkn_getnet_pix_for_woocommerce`

## Architecture & SOLID Principles

**Single Responsibility Principle (SRP)**
- Each gateway (Pix Key, PagHiper, C6, SICOOB, Bradesco, Cielo, Rede) has its own class, Blocks class, and Endpoint class.
- Separate concerns: Admin, Public, Includes gateways, and templates.

**Open/Closed Principle (OCP)**
- Add new Pix gateways by creating new `*Pix*.php`, `*Pix*Blocks.php`, and `*Pix*Endpoint.php` classes — never modify existing gateway code.
- Use WordPress action/filter hooks: `add_action()`, `add_filter()`, `apply_filters()`, `do_action()`.

**Liskov Substitution Principle (LSP)**
- All gateways extend `WC_Payment_Gateway`; must be substitutable without breaking checkout flow.

**Interface Segregation Principle (ISP)**
- Blocks integration classes are separate from gateway logic classes.

**Dependency Inversion Principle (DIP)**
- Gateway helpers (`*Helper.php`, `*Request.php`) abstract API communication.

## Development Methodology

- Test-Driven Development (TDD)-based development.

## Code Standards

**WordPress Coding Standards**
- Follow WordPress 6.5+ PHP 8.2+, JavaScript, CSS coding standards strictly.
- Internationalize all user-facing strings: `__()`, `_e()`, `_n()`.

**Proibido: Inline `<script>` e `<style>` em arquivos PHP**
- Nunca incluir tags `<script>` ou `<style>` diretamente em templates ou código PHP.
- Todo CSS deve ser carregado via `wp_enqueue_style()`.
- Todo JavaScript deve ser carregado via `wp_enqueue_script()`.
- **Proibido `wp_add_inline_script()` com lógica JavaScript.** Blocos de código JS (event listeners, funções, condicionais, manipulação de DOM) devem estar em arquivos `.js` enfileirados.
- **Única exceção permitida para `wp_add_inline_script()`:** configuração inline de um único objeto/variável global que um script enfileirado precisa para inicializar (ex: `window.myPluginConfig = {...};`). Sempre prefira `wp_localize_script()` para dados PHP → JS.
- Dados PHP → JS devem passar exclusivamente por `wp_localize_script()` — nunca via `wp_add_inline_script()` com lógica, e nunca via `<script>var x = <?php echo ... ?></script>`.

**Sanitização de Superglobais (`$_GET`, `$_POST`, `$_REQUEST`, `$_SERVER`, `$_COOKIE`)**
- Toda variável vinda de superglobal deve passar por `wp_unslash()` + sanitização adequada ANTES de qualquer uso.
- Padrão obrigatório:

```php
// ✅ Correto
$value = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
$email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
$int_val = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
$html = isset($_POST['desc']) ? wp_kses_post(wp_unslash($_POST['desc'])) : '';

// ❌ Errado — nunca usar superglobais sem sanitização
$value = $_GET['key'];
$email = $_POST['email'];
```

- Tipos de sanitização por contexto:
  - Texto simples → `sanitize_text_field(wp_unslash($var))`
  - E-mail → `sanitize_email(wp_unslash($var))`
  - URL → `esc_url_raw(wp_unslash($var))`
  - Inteiro → `absint(wp_unslash($var))`
  - Chave alfanumérica → `sanitize_key(wp_unslash($var))`
  - HTML controlado → `wp_kses_post(wp_unslash($var))`
  - Array → `map_deep(wp_unslash($array), 'sanitize_text_field')`
  - Float → `floatval(wp_unslash($var))`

**Nonce Verification**
- Todo formulário admin/frontend deve ter nonce field: `wp_nonce_field('action_name', 'nonce_field_name')`.
- Toda rota que processa POST/GET deve verificar nonce: `wp_verify_nonce($nonce, 'action_name')`.
- Para AJAX: `check_ajax_referer('action_name', 'nonce_field_name')`.
- Para endpoints REST personalizados: validar `nonce` manualmente ou usar `permission_callback`.

**Escapamento de Output**
- HTML → `esc_html()`
- Atributos HTML → `esc_attr()`
- URLs → `esc_url()`
- Texto traduzido com HTML → `wp_kses_post()`
- Textarea → `esc_textarea()`
- Nunca usar `echo $var` sem escapamento.

## Gateway Architecture Pattern

Each Pix gateway follows a three-class pattern:

1. **Gateway class** (`LknPaymentPixForWoocommercePix*`) — extends `WC_Payment_Gateway`. Handles admin options, payment processing, and QR code generation.
2. **Blocks class** (`LknPaymentPixForWoocommercePix*Blocks`) — WooCommerce Blocks checkout integration via `register_payment_method_integration`.
3. **Endpoint class** (`LknPaymentPixForWoocommercePix*Endpoint`) — REST API endpoints for QR code retrieval, webhook callbacks, and payment confirmation.

Templates live under `Includes/templates/`:
- `pixForWoocommercePaymentFields*.php` — Checkout payment fields per gateway.
- `pixForWoocommercePaymentQRCode*.php` — QR code + "copy and paste" display per gateway.
- `pixForWoocommercePaymentAdminFields.php` — Shared admin fields template.

## Payment Confirmation Flows

- **Direct Pix Key:** Manual — merchant checks bank statement and updates order status.
- **PagHiper, C6, SICOOB, Bradesco, Cielo, Rede:** Automatic — webhook/cron endpoints receive payment confirmation and update order status to "Processing".

## JavaScript Dependency

- **qrcode** (npm, v1.5.3+) — Generates QR codes client-side from the Pix "copia e cola" string.

## Testing Requirements

**Unit Tests**
- Write PHPUnit tests for gateway logic, helper functions, and endpoint handlers.
- Mock external dependencies (WooCommerce, WordPress functions, bank APIs).

**Integration Tests**
- Test plugin activation/deactivation scenarios.
- Test compatibility with WooCommerce and WooCommerce Blocks updates.
- Validate payment processing workflows end-to-end.

**Test Structure**

```php
// File: tests/unit/test-class-name.php
class Test_Class_Name extends WP_UnitTestCase {
    public function setUp(): void {
        parent::setUp();
        // Setup test data
    }

    public function test_specific_functionality() {
        // Arrange, Act, Assert pattern
    }
}
```

## Build Commands

```bash
# Install PHP dependencies
composer install

# Install JS dependencies
npm install

# Static analysis
vendor/bin/phan
```

## WordPress Plugin Specifics

**Hooks Priority**
- Use appropriate hook priorities; document why specific priorities are chosen.

**Database Operations**
- Use `$wpdb` prepared statements for custom queries.
- Leverage WordPress meta APIs when possible.
- Cleanup routines in `uninstall.php`.

**Asset Management**
- Use `wp_enqueue_script()` and `wp_enqueue_style()` properly.
- Asset versioning via `PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION`.

## Error Handling

- Use `WP_Error` for recoverable errors.
- Log errors without exposing sensitive information (API keys, tokens).
- User-friendly error messages on checkout and admin pages.
- Graceful degradation for optional API features.

## Performance

- Cache expensive API calls using WordPress transients.
- Lazy-load admin-only functionality.
- Optimize database queries — avoid N+1 problems.
- Minimize frontend asset footprint on non-checkout pages.

## Security

- **Todas as regras de sanitização, nonce e escapamento da seção [Code Standards](#code-standards) se aplicam — sem exceções.**
- API credentials (Client ID, Client Secret, tokens, Merchant Key) nunca expostos no client-side.
- QR code e "copia e cola" gerados no servidor; apenas o resultado final chega ao frontend.
- Webhook endpoints: validar origem da requisição, verificar assinatura quando disponível (PagHiper, Cielo, Rede).
- Requisições a APIs bancárias devem usar `wp_remote_post()` / `wp_remote_get()` — nunca `file_get_contents()` ou `curl_*` direto.
- Certificados digitais (.cert, .key): validar estrutura antes de armazenar; nunca expor conteúdo em logs ou telas de admin.
- Sanitização em massa de arrays: usar `map_deep(wp_unslash($array), 'sanitize_text_field')`.
