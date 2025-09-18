<?php
if (!isset($form_fields) || !is_array($form_fields)) return;

// Agrupa campos por títulos (type 'title')
$blocks = [];
$current_block = null;
$first_block_id = null;
foreach ($form_fields as $key => $field) {
    if ($field['type'] === 'title') {
        $current_block = sanitize_title($field['title']);
        if ($first_block_id === null) {
            $first_block_id = $current_block;
        }
        $blocks[$current_block]['title'] = $field['title'];
        continue;
    }
    if ($current_block !== null) {
        $blocks[$current_block]['fields'][$key] = $field;
    }
}
?>
<div class="admin-gateway-page-wrapper">
    <div class="admin-gateway-content">
        <div class="admin-gateway-main">
            <div class="admin-gateway-header">
                <h2 class="admin-gateway-title"><?php echo esc_html($method_title); ?></h2>
            </div>
            <nav class="admin-gateway-top-menu">
                <?php foreach ($blocks as $block_id => $block): ?>
                    <a href="#" class="admin-gateway-title-link<?php echo $block_id === $first_block_id ? ' active' : ''; ?>" data-target="block-<?php echo esc_attr($block_id); ?>">
                        <?php echo esc_html($block['title'] ?? ucfirst($block_id)); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('woocommerce-options'); ?>
                <?php foreach ($blocks as $block_id => $block): ?>
                    <div class="admin-gateway-block<?php echo $block_id === $first_block_id ? ' active' : ''; ?>" id="block-<?php echo esc_attr($block_id); ?>">
                        <?php foreach ($block['fields'] as $key => $field): ?>
                            <div class="admin-gateway-field-parent-flex">
                                <div class="admin-gateway-field-label-desc">
                                    <?php if (!empty($field['title']) && $field['type'] !== 'title'): ?>
                                        <span class="admin-gateway-label">
                                            <?php echo esc_html($field['title']); ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($field['description'])): ?>
                                        <span class="admin-gateway-description">
                                            <?php echo esc_html($field['description']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="admin-gateway-field-component-bg">
                                    <!-- Block Title ou Title -->
                                    <span class="admin-gateway-label">
                                        <?php
                                        if (!empty($field['block_title'])) {
                                            echo esc_html($field['block_title']);
                                        } elseif (!empty($field['title']) && $field['type'] !== 'title') {
                                            echo esc_html($field['title']);
                                        }
                                        ?>
                                    </span>
                                    <!-- Block Sub Title ou Description -->
                                    <?php
                                    $sub = !empty($field['block_sub_title']) ? $field['block_sub_title'] : (!empty($field['description']) ? $field['description'] : '');
                                    if ($sub):
                                    ?>
                                        <span class="admin-gateway-description">
                                            <?php echo esc_html($sub); ?>
                                        </span>
                                    <?php endif; ?>
                                    <hr class="admin-gateway-hr">
                                    <div class="admin-gateway-field-input-wrapper">
                                        <?php
                                        switch ($field['type']) {
                                            case 'text':
                                            case 'password':
                                            case 'number':
                                                ?>
                                                <input
                                                    type="<?php echo esc_attr($field['type']); ?>"
                                                    name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    value="<?php echo esc_attr($gateway->get_option($key)); ?>"
                                                    class="admin-gateway-input"
                                                    <?php
                                                    if (isset($field['custom_attributes']) && is_array($field['custom_attributes'])) {
                                                        foreach ($field['custom_attributes'] as $attr => $val) {
                                                            echo esc_attr($attr) . '="' . esc_attr($val) . '" ';
                                                        }
                                                    }
                                                    ?>
                                                />
                                                <?php
                                                break;
                                            case 'color':
                                                ?>
                                                <input
                                                    type="color"
                                                    name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    value="<?php echo esc_attr($gateway->get_option($key)); ?>"
                                                    class="admin-gateway-input"
                                                />
                                                <?php
                                                break;
                                            case 'url':
                                                ?>
                                                <input
                                                    type="url"
                                                    name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    value="<?php echo esc_attr($gateway->get_option($key)); ?>"
                                                    placeholder="https://"
                                                    class="admin-gateway-input"
                                                />
                                                <?php
                                                break;
                                            case 'button':
                                                $button_class = 'admin-gateway-button';
                                                if (empty($field['class'])) {
                                                    $button_class .= ' button button-primary';
                                                } else {
                                                    $button_class .= ' ' . esc_attr($field['class']);
                                                }
                                                ?>
                                                <button
                                                    type="button"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    class="<?php echo esc_attr($button_class); ?>"
                                                    <?php
                                                    if (isset($field['custom_attributes']) && is_array($field['custom_attributes'])) {
                                                        foreach ($field['custom_attributes'] as $attr => $val) {
                                                            echo esc_attr($attr) . '="' . esc_attr($val) . '" ';
                                                        }
                                                    }
                                                    ?>
                                                ><?php echo !empty($field['label']) ? esc_html($field['label']) : esc_html($field['title']); ?></button>
                                                <?php
                                                break;
                                            case 'textarea':
                                                ?>
                                                <textarea
                                                    name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    class="admin-gateway-textarea"
                                                ><?php echo esc_textarea($gateway->get_option($key)); ?></textarea>
                                                <?php
                                                break;
                                            case 'checkbox':
                                                ?>
                                                <div class="admin-gateway-checkbox-wrapper" style="display: flex; flex-direction: column;">
                                                    <label style="display: flex; align-items: center;">
                                                        <input
                                                            type="checkbox"
                                                            name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                            id="<?php echo esc_attr($key); ?>"
                                                            value="yes"
                                                            class="admin-gateway-checkbox"
                                                            <?php checked($gateway->get_option($key), 'yes'); ?>
                                                        />
                                                        <?php if (!empty($field['label'])): ?>
                                                            <span style="margin-left: 8px;">
                                                                <?php echo wp_kses_post($field['label']); ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </label>
                                                </div>
                                                <?php
                                                break;
                                            case 'select':
                                                ?>
                                                <select
                                                    name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    class="admin-gateway-select"
                                                >
                                                    <?php foreach ($field['options'] as $option_key => $option_label): ?>
                                                        <option value="<?php echo esc_attr($option_key); ?>" <?php selected($gateway->get_option($key), $option_key); ?>>
                                                            <?php echo esc_html($option_label); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php
                                                break;
                                            case 'file':
                                                ?>
                                                <input
                                                    type="file"
                                                    name="woocommerce_<?php echo esc_attr($gateway->id . '_' . $key); ?>"
                                                    id="<?php echo esc_attr($key); ?>"
                                                    class="admin-gateway-file"
                                                />
                                                <?php
                                                break;
                                        }
                                        ?>
                                        <?php if (!empty($field['input_description'])): ?>
                                            <div class="admin-gateway-input-description">
                                                <?php echo esc_html($field['input_description']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <div class="admin-gateway-submit-wrapper">
                    <button type="submit" class="button button-primary">
                        <?php esc_html_e('Save changes', 'gateway-de-pagamento-pix-para-woocommerce'); ?>
                    </button>
                </div>
            </form>
        </div>
        <aside class="admin-gateway-sidebar-bar">
            <div class="admin-gateway-sidebar">
                <?php
                $versions = 'Payment PIX for Woo ' . PAYMENT_PIX_FOR_WOOCOMMERCE_VERSION . ' | WooCommerce v' . WC()->version;

                wc_get_template(
                    'pixForWoocommercePaymentAdminSettingLinkCard.php',
                    array(
                        'backgrounds' => array(
                            'right' => plugin_dir_url(__FILE__) . '../assets/icons/backgroundCardRight.svg',
                            'left' => plugin_dir_url(__FILE__) . '../assets/icons/backgroundCardLeft.svg'
                        ),
                        'logo' => plugin_dir_url(__FILE__) . '../assets/images/linkNacionalLogo.webp',
                        'whatsapp' => plugin_dir_url(__FILE__) . '../assets/icons/whatsapp.svg',
                        'telegram' => plugin_dir_url(__FILE__) . '../assets/icons/telegram.svg',
                        'stars' => plugin_dir_url(__FILE__) . '../assets/icons/stars.svg',
                        'versions' => $versions
                    ),
                    '', // subpasta, pode ser vazio se não usar
                    plugin_dir_path(__FILE__) . '/'
                );
                ?>

                <div class="pixforwoo-status-card pixforwoo-status-card--success">
                    <div class="pixforwoo-status-card-header">
                        <span class="dashicons dashicons-yes"></span>
                        <h4 class="pixforwoo-status-card-title">NOVO: Gateway de pagamento C6</h4>
                    </div>
                    <p class="pixforwoo-status-card-description">
                        Agora você pode integrar pagamentos Pix diretamente com o C6 Bank no WooCommerce.
                    </p>
                </div>

                <div class="pixforwoo-status-card pixforwoo-status-card--success">
                    <div class="pixforwoo-status-card-header">
                        <span class="dashicons dashicons-layout"></span>
                        <h4 class="pixforwoo-status-card-title">NOVO: Template robusto e personalizado</h4>
                    </div>
                    <p class="pixforwoo-status-card-description">
                        Experimente a nova interface administrativa, mais moderna e intuitiva para gerenciar seus pagamentos.
                    </p>
                </div>

                <div class="pixforwoo-promotional-card">
                    <div class="pixforwoo-promotional-card-bg"></div>
                    <div class="pixforwoo-promotional-card-content">
                        <h3 class="pixforwoo-promotional-card-title">
                            Plugin: Link de Pagamento de Faturas para WooCommerce
                        </h3>
                        <p class="pixforwoo-promotional-card-description">
                            O Plugin Link de Pagamento é a solução completa para o seu negócio. Com ele, é possível gerar links de pagamento, parcelar compras em múltiplos cartões, configurar cobranças recorrentes, aplicar descontos e taxas, e criar orçamentos detalhados.
                        </p>
                        <div class="pixforwoo-promotional-card-buttons">
                            <a href="https://br.wordpress.org/plugins/invoice-payment-for-woocommerce/" target="_blank" class="pixforwoo-promotional-card-btn pixforwoo-promotional-card-btn-learn">
                                Saiba mais
                            </a>
                            <?php if (empty($invoice_plugin_installed) || !$invoice_plugin_installed): ?>
                                <a href="<?php echo esc_url('/wp-admin/update.php?action=install-plugin&plugin=invoice-payment-for-woocommerce&_wpnonce=' . $install_nonce); ?>"
                                target="_blank"
                                class="pixforwoo-promotional-card-btn pixforwoo-promotional-card-btn-install">
                                    Instalar
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</div>