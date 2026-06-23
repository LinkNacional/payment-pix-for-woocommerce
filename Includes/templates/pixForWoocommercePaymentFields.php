<?php
if (! defined('ABSPATH')) {
    exit();
}

?>

<div class="lknPaymentPixForWoocommercePaymentFields">
    <?php if (!empty($description)) : ?>
        <p><?php echo esc_html($description); ?></p>
    <?php endif; ?>
    <span class="pix-placeholder-last-child" style="display:none"></span>
</div>