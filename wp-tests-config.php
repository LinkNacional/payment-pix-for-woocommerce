<?php
/**
 * wp-tests-config.php — Pix for WooCommerce
 *
 * Configuração do banco de dados de testes do WordPress.
 * Carregado pelo wp-phpunit/bootstrap.php via WP_PHPUNIT__TESTS_CONFIG.
 *
 * @package LknPaymentPixForWoocommerce
 */

// ── ABSPATH (caminho para o WordPress core) ────────────────────
//    WP_CORE_DIR é definido no phpunit.xml.dist.
//    Precisa ser caminho ABSOLUTO — dirname(__FILE__) é a raiz do projeto.
if (! defined('ABSPATH')) {
    $core_dir = getenv('WP_CORE_DIR') ?: 'vendor/roots/wordpress';
    // Garantir caminho absoluto
    if (strpos($core_dir, '/') !== 0) {
        $core_dir = dirname(__FILE__) . '/' . $core_dir;
    }
    define('ABSPATH', rtrim($core_dir, '/') . '/');
}

// ── MySQL ──────────────────────────────────────────────────────
define('DB_NAME',     'local_tests');
define('DB_USER',     'root');
define('DB_PASSWORD', 'root');
define('DB_HOST',     'localhost');
define('DB_CHARSET',  'utf8');
define('DB_COLLATE',  '');

// ── Table prefix ───────────────────────────────────────────────
//    Deve ser $table_prefix (variável local) para compatibilidade
//    com o bootstrap do WordPress PHPUnit.
$table_prefix = 'wptests_';

// ── Domínio e email ────────────────────────────────────────────
define('WP_TESTS_DOMAIN', 'localhost');
define('WP_TESTS_EMAIL',  'admin@example.org');
define('WP_TESTS_TITLE',  'Pix for WooCommerce — Test Suite');

// ── Debug ──────────────────────────────────────────────────────
define('WP_DEBUG',         true);
define('WP_DEBUG_LOG',     true);
define('WP_DEBUG_DISPLAY', false);
define('SAVEQUERIES',      false);

// ── PHP Binary (obrigatório para wp-phpunit) ──────────────────
define('WP_PHP_BINARY', 'php');

// ── Salt keys (valores fixos para testes determinísticos) ──────
define('AUTH_KEY',         'put your unique phrase here');
define('SECURE_AUTH_KEY',  'put your unique phrase here');
define('LOGGED_IN_KEY',    'put your unique phrase here');
define('NONCE_KEY',        'put your unique phrase here');
define('AUTH_SALT',        'put your unique phrase here');
define('SECURE_AUTH_SALT', 'put your unique phrase here');
define('LOGGED_IN_SALT',   'put your unique phrase here');
define('NONCE_SALT',       'put your unique phrase here');

// ── WordPress Content Directory ────────────────────────────────
//    Usa estrutura padrão; wp-phpunit gerencia os symlinks.
if (! defined('WP_CONTENT_DIR')) {
    define('WP_CONTENT_DIR', dirname(__FILE__) . '/wp-content');
}
if (! defined('WP_CONTENT_URL')) {
    define('WP_CONTENT_URL', 'http://' . WP_TESTS_DOMAIN . '/wp-content');
}

// ── Plugin Directory ───────────────────────────────────────────
//    Essencial para is_plugin_active() funcionar nos testes.
if (! defined('WP_PLUGIN_DIR')) {
    define('WP_PLUGIN_DIR', dirname(__FILE__));
}
