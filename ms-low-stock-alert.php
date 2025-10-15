<?php
// Exit if accessed directly
if (!defined('ABSPATH')) exit;

/**
 * Get threshold (per product or WooCommerce global, min 5)
 */
function ms_get_stock_threshold($product_id) {
    $product_threshold = get_post_meta($product_id, '_low_stock_amount', true);

    if ($product_threshold !== '') {
        $threshold = intval($product_threshold);
    } else {
        $threshold = intval(get_option('woocommerce_notify_low_stock_amount', 5));
    }

    // Ensure minimum threshold is 5
    return max($threshold, 5);
}

/**
 * Send email alert
 */
function ms_send_low_stock_email($rows, $context = 'Update') {
    if (empty($rows)) return;

    $admin_mail = get_option('admin_email');
    if (!$admin_mail) {
        // Fallback to a default email if admin email is not set
        $admin_mail = 'sales@thevapersworld.com';
    };
    // $to = 'hasibur@techievolve.com'; // Change to dynamic admin email if needed
    $to = $admin_mail;
    $subject = 'Low Stock Alert - Variant ' . $context;
    $headers = [
    'Content-Type: text/html; charset=UTF-8',
    'From: ' . get_bloginfo('name') . ' <' . trim($admin_email) . '>',
];


    $message = '<h2>Low Stock / Out of Stock Variants</h2><table border="1" cellpadding="5" cellspacing="0">';
    $message .= '<tr><th>SKU</th><th>Product</th><th>Variant</th><th>Strength</th><th>Stock</th><th>Status</th></tr>';
    foreach ($rows as $r) {
        $message .= '<tr>';
        $message .= '<td>' . esc_html($r['sku']) . '</td>';
        $message .= '<td>' . esc_html($r['product_name']) . '</td>';
        $message .= '<td>' . esc_html($r['flavor_name']) . '</td>';
        $message .= '<td>' . esc_html($r['strength']) . '</td>';
        $message .= '<td>' . esc_html($r['stock']) . '</td>';
        $message .= '<td>' . esc_html($r['status']) . '</td>';
        $message .= '</tr>';
    }
    $message .= '</table>';
    
    // Add report link dynamically
    $report_url = admin_url('admin.php?page=ms-flavor-stock-report');
    $message .= '<p><a href="' . esc_url($report_url) . '" target="_blank" style="display:inline-block;margin-top:10px;padding:8px 12px;background:#2271b1;color:#fff;text-decoration:none;border-radius:3px;">View Full Stock Report</a></p>';


    // Send and log result
    $sent = wp_mail($to, $subject, $message, $headers);
    // error_log('Low Stock Email Attempt: ' . ($sent ? 'SENT' : 'FAILED'));
}

/**
 * Unified checker for low stock
 */
function ms_check_and_send_low_stock_alert($product_id, $context = 'Update') {
    // Only check multiple_selection products
    $terms = wp_get_post_terms($product_id, 'product_type', ['fields' => 'slugs']);
    if (!in_array('multiple_selection', $terms, true)) return;

    $threshold = ms_get_stock_threshold($product_id);
    $taxonomy  = ms_get_flavor_taxonomy($product_id);
    $flavors   = get_post_meta($product_id, '_custom_flavor_data', true);
    if (!is_array($flavors) || empty($flavors)) return;

    $low_stock_rows = [];

    foreach ($flavors as $flavor) {
        $stock_qty   = intval($flavor['stock'] ?? 0);
        $sku         = $flavor['sku'] ?? '';
        $flavor_slug = $flavor['flavor'] ?? '';

        // Trigger for <= threshold (includes 0)
        if ($stock_qty <= $threshold) {
            $term = get_term_by('slug', $flavor_slug, $taxonomy);
            $flavor_name = $term ? $term->name : $flavor_slug;

            $low_stock_rows[] = [
                'sku'          => $sku,
                'product_name' => get_the_title($product_id),
                'flavor_name'  => $flavor_name,
                'strength'     => ms_extract_strength_from_flavor($product_id, $flavor_name),
                'stock'        => $stock_qty,
                'status'       => ms_get_flavor_status($stock_qty),
            ];
        }
    }

    // Debug log to confirm trigger
    if (!empty($low_stock_rows)) {
        // error_log('Low stock check for Product ID ' . $product_id . ': ' . print_r($low_stock_rows, true));
        ms_send_low_stock_email($low_stock_rows, $context);
    }
}

/**
 * 1. Trigger when product manually saved (admin)
 */
// add_action('save_post_product', function($post_id, $post, $update) {
//     if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
//     if (wp_is_post_revision($post_id)) return;

//     ms_check_and_send_low_stock_alert($post_id, 'Manual Update');
// }, 20, 3);

/**
 * 2. Trigger when WooCommerce reduces stock (any status)
 */
add_action('woocommerce_reduce_order_stock', function($order) {
    if (!$order instanceof WC_Order) return;

    foreach ($order->get_items() as $item) {
        $product_id = $item->get_product_id();
        ms_check_and_send_low_stock_alert($product_id, 'Order Stock Reduction');
    }
}, 20, 1);

/**
 * 3. Trigger when _custom_flavor_data meta is updated directly (custom stock adjustments)
 */
// add_action('updated_post_meta', function($meta_id, $object_id, $meta_key, $meta_value){
//     if ($meta_key === '_custom_flavor_data') {
//         ms_check_and_send_low_stock_alert($object_id, 'Meta Update');
//     }
// }, 10, 4);
