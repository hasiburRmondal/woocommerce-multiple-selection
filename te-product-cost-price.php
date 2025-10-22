<?php
/**
 * TE – Product Cost Price (General Tab)
 * Adds a "Cost Price" numeric field to WooCommerce Product data → General for all product types.
 */

if (!defined('ABSPATH')) exit;

/**
 * Render field on General tab for ALL product types (including custom).
 */
add_action('woocommerce_product_options_general_product_data', function () {
    global $thepostid;
    $thepostid = $thepostid ?: get_the_ID();
    $value = get_post_meta($thepostid, '_te_cost_price', true);
    $currency_symbol = get_woocommerce_currency_symbol();

    // Get ALL registered product type slugs (includes custom types).
    if (function_exists('wc_get_product_types')) {
        $types = array_keys(wc_get_product_types());
    } else {
        // Fallback to common types if function not available (unlikely).
        $types = ['simple','variable','grouped','external'];
    }

    // Build "show_if_{type}" classes for wrapper & field.
    // $visibility_classes = implode(' ', array_map(
    //     static fn($t) => 'show_if_' . sanitize_html_class($t),
    //     $types
    // ));

    // Also include your known custom types explicitly (harmless if duplicates).
    // $extra_custom = ['multiple_selection', 'custom_selection'];
    // foreach ($extra_custom as $t) {
    //     $cls = 'show_if_' . sanitize_html_class($t);
    //     if (!str_contains($visibility_classes, $cls)) {
    //         $visibility_classes .= ' ' . $cls;
    //     }
    // }

    // Wrapper group uses the same visibility classes to avoid being hidden by Woo toggler.
    echo '<div class="options_group">';

    woocommerce_wp_text_input([
        'id'                => '_te_cost_price',
        'label'             => sprintf(__('Cost price (%s)', 'woocommerce'), $currency_symbol),
        'desc_tip'          => true,
        'description'       => __('Internal cost per unit. Not visible to customers.', 'woocommerce'),
        'type'              => 'text',
        'data_type'         => 'price',
        'value'             => $value,
        // Apply same classes on the <p> wrapper as well
        // 'wrapper_class'     => $visibility_classes,
        'custom_attributes' => [
            'inputmode' => 'decimal',
            'step'      => '0.01',
            'min'       => '0',
        ],
    ]);

    echo '</div>';
});

/**
 * Save the field for ALL product types.
 */
add_action('woocommerce_admin_process_product_object', function (WC_Product $product) {
    if (!isset($_POST['_te_cost_price'])) return;

    $raw   = wc_clean(wp_unslash($_POST['_te_cost_price']));
    $price = ($raw === '' ? '' : wc_format_decimal($raw));
    $product->update_meta_data('_te_cost_price', $price);
});

/**
 * Ensure Woo toggler re-evaluates visibility after our field renders.
 * (Sometimes needed on some admin setups or with other plugins.)
 */
add_action('admin_print_footer_scripts', function () {
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'product') return; // Only on product edit screen
    ?>
    <script>
    (function($){
        $(function(){
            // Re-trigger Woo's product type toggling to apply show_if_* classes.
            $('body').trigger('woocommerce-product-type-change');
        });
    })(jQuery);
    </script>
    <?php
});

/**
 * (Optional) Make it visible in the product list table as a column (uncomment if you want).
 */
/*
add_filter('manage_edit-product_columns', function($cols){
    $cols['te_cost_price'] = __('Cost Price', 'woocommerce');
    return $cols;
}, 20);

add_action('manage_product_posts_custom_column', function($column, $post_id){
    if ($column === 'te_cost_price') {
        $v = get_post_meta($post_id, '_te_cost_price', true);
        echo $v !== '' ? wc_price((float)$v) : '&mdash;';
    }
}, 10, 2);
*/
