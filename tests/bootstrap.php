<?php
/**
 * PHPUnit Bootstrap — Pix for WooCommerce
 *
 * Carrega o WordPress em modo de teste, ativa WooCommerce e o plugin.
 * wp-phpunit/wp-phpunit é instalado via Composer (vendor/).
 * A env WP_PHPUNIT__DIR é definida automaticamente por __loaded.php.
 *
 * @package LknPaymentPixForWoocommerce
 */

// ── 1. Autoloader do Composer ──────────────────────────────────
//    vendor/wp-phpunit/wp-phpunit/__loaded.php define WP_PHPUNIT__DIR.
$composer_autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (! file_exists($composer_autoload)) {
    fwrite(STDERR, "[PHPUnit Bootstrap] ERRO: vendor/autoload.php não encontrado. Execute 'composer install'.\n");
    exit(1);
}

require_once $composer_autoload;

// ── 2. Biblioteca de testes do WordPress (via Composer) ────────
$_tests_dir = getenv('WP_PHPUNIT__DIR');

if (! $_tests_dir || ! file_exists($_tests_dir . '/includes/functions.php')) {
    fwrite(
        STDERR,
        "[PHPUnit Bootstrap] ERRO: wp-phpunit não encontrado em '{$_tests_dir}'.\n"
        . "Verifique se wp-phpunit/wp-phpunit está no composer.json (require-dev).\n"
    );
    exit(1);
}

// ── 3. Carregar funções de bootstrap do WP ──────────────────────
require_once $_tests_dir . '/includes/functions.php';

// ── 4. Ativar plugins antes do bootstrap ────────────────────────
tests_add_filter('muplugins_loaded', function () {
    $project_root = dirname(__DIR__);

    // 4a. WooCommerce (deve ser carregado primeiro — nosso plugin depende dele)
    $wc_main_file = $project_root . '/wp-content/plugins/woocommerce/woocommerce.php';

    if (file_exists($wc_main_file)) {
        echo "[PHPUnit Bootstrap] Ativando WooCommerce: {$wc_main_file}\n";
        require_once $wc_main_file;
    } else {
        fwrite(STDERR, "[PHPUnit Bootstrap] AVISO: WooCommerce não encontrado em {$wc_main_file}\n");
    }

    // 4b. Nosso plugin
    $plugin_main_file = $project_root . '/payment-pix-for-woocommerce.php';

    if (! file_exists($plugin_main_file)) {
        fwrite(STDERR, "[PHPUnit Bootstrap] ERRO: Arquivo principal do plugin não encontrado: {$plugin_main_file}\n");
        return;
    }

    echo "[PHPUnit Bootstrap] Ativando plugin: {$plugin_main_file}\n";
    require_once $plugin_main_file;
});

// ── 5. Carregar o bootstrap do WordPress PHPUnit ────────────────
require_once $_tests_dir . '/includes/bootstrap.php';

echo "[PHPUnit Bootstrap] Ambiente de testes WordPress carregado com sucesso.\n";
echo "[PHPUnit Bootstrap] WP_PHPUNIT__DIR = {$_tests_dir}\n";
