<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) exit;

/**
 * Helper: Extract strength (suffix) from flavor name if split mode enabled
 */
if (!function_exists('ms_extract_strength_from_flavor')) {
    function ms_extract_strength_from_flavor($product_id, $flavor_name) {
        $split_enabled = get_post_meta($product_id, '_split_flavor_enabled', true) === 'yes';
        if (!$split_enabled) return '';

        $parts = explode('-', $flavor_name);
        return count($parts) > 1 ? end($parts) : '';
    }
}

// Submenu: Flavor Sales Report
function register_sales_report() {
    add_submenu_page(
        'wmsp-type',
        __('Flavor Sales Report', 'woocommerce-multiple-selection'),
        __('Flavor Sales Report', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-flavor-sales-report',
        'ms_flavor_sales_report_admin_page'
    );
}
add_action('admin_menu', 'register_sales_report', 11); // earlier

function ms_flavor_sales_report_admin_page() {
    // Date filters
    $date_from = isset($_GET['date_from']) && $_GET['date_from'] ? sanitize_text_field($_GET['date_from']) : date('Y-m-01');
    $date_to   = isset($_GET['date_to']) && $_GET['date_to'] ? sanitize_text_field($_GET['date_to']) : date('Y-m-d');

    // Query completed orders
    $args = [
        'status'       => 'completed',
        'limit'        => -1,
        'date_created' => $date_from . '...' . $date_to,
        'return'       => 'ids'
    ];
    $order_ids = wc_get_orders($args);

    $flavors_data = [];

    // Get flavor setup from multiple_selection products
    $product_args = [
        'post_type'      => 'product',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'tax_query'      => [
            [
                'taxonomy' => 'product_type',
                'field'    => 'slug',
                'terms'    => 'multiple_selection',
            ]
        ]
    ];
    $product_query = new WP_Query($product_args);

    foreach ($product_query->posts as $post) {
        $product_id   = $post->ID;
        $product      = wc_get_product($product_id);
        $product_name = $product ? $product->get_name() : get_the_title($product_id);
        $taxonomy     = function_exists('ms_get_flavor_taxonomy') ? ms_get_flavor_taxonomy($product_id) : 'pa_flavors';
        $flavors      = get_post_meta($product_id, '_custom_flavor_data', true);
        if (!is_array($flavors)) $flavors = [];

        foreach ($flavors as $flavor) {
            $flavor_slug = $flavor['flavor'] ?? '';
            $sku         = $flavor['sku'] ?? '';

            if (!$flavor_slug) continue;

            $term = get_term_by('slug', $flavor_slug, $taxonomy);
            $flavor_name = $term ? $term->name : $flavor_slug;

            if (!isset($flavors_data[$flavor_slug])) {
                $flavors_data[$flavor_slug] = [
                    'name'              => $flavor_name,
                    'taxonomy'          => $taxonomy,
                    'sales'             => 0,
                    'products'          => [],
                ];
            }

            // Store product info with SKU
            $flavors_data[$flavor_slug]['products'][$product_id] = [
                'name'      => $product_name,
                'sku'       => $sku,
            ];
        }
    }

    // Process completed orders
    foreach ($order_ids as $order_id) {
        $order = wc_get_order($order_id);

        foreach ($order->get_items() as $item) {
            $custom_data = $item->get_meta('_custom_selection_data', true);
            if (!$custom_data || empty($custom_data['flavors']) || !is_array($custom_data['flavors'])) continue;

            $product_id = $item->get_product_id();
            $quantity   = $item->get_quantity();

            $taxonomy   = function_exists('ms_get_flavor_taxonomy') ? ms_get_flavor_taxonomy($product_id) : 'pa_flavors';
            $flavor_counts = array_count_values($custom_data['flavors']);
            $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
            if (!is_array($quantities)) $quantities = [];

            $hold_qty = 1;
            if (isset($custom_data['key'], $quantities[$custom_data['key']])) {
                $hold_qty = intval($quantities[$custom_data['key']]['hold_qty']);
            }

            foreach ($flavor_counts as $flavor_slug => $count) {
                $sold = $count * $hold_qty * $quantity;

                if (!isset($flavors_data[$flavor_slug])) {
                    $term = get_term_by('slug', $flavor_slug, $taxonomy);
                    $flavor_name = $term ? $term->name : $flavor_slug;
                    $flavors_data[$flavor_slug] = [
                        'name'              => $flavor_name,
                        'taxonomy'          => $taxonomy,
                        'sales'             => 0,
                        'products'          => [],
                    ];
                }

                $flavors_data[$flavor_slug]['sales'] += $sold;

                // Ensure product info exists
                $product = wc_get_product($product_id);
                $sku = '';
                $flavors_meta = get_post_meta($product_id, '_custom_flavor_data', true);
                if (is_array($flavors_meta)) {
                    foreach ($flavors_meta as $flavor) {
                        if (($flavor['flavor'] ?? '') === $flavor_slug) {
                            $sku = $flavor['sku'] ?? '';
                            break;
                        }
                    }
                }

                $flavors_data[$flavor_slug]['products'][$product_id] = [
                    'name' => $product ? $product->get_name() : get_the_title($product_id),
                    'sku'  => $sku,
                ];
            }
        }
    }

    // Keep only flavors with sales > 0
    $flavors_data = array_filter($flavors_data, fn($data) => $data['sales'] > 0);

    // Sort by sales DESC
    uasort($flavors_data, fn($a, $b) => $b['sales'] <=> $a['sales']);

    // CSV Export
    if (isset($_GET['export']) && $_GET['export'] == 'csv') {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $filename = 'flavor-sales-report-' . date('Ymd-Hi') . '.csv';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['SKU', 'Product Name', 'Taxonomy Name', 'Variant', 'Nic Strength', 'Sales Qty']);
        foreach ($flavors_data as $slug => $data) {
            $taxonomy_obj  = get_taxonomy($data['taxonomy']);
            $taxonomy_name = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $data['taxonomy'];

            $taxonomy_url = admin_url('edit-tags.php?taxonomy=' . $data['taxonomy'] . '&post_type=product');
            $flavor_url   = admin_url('edit.php?taxonomy=' . $data['taxonomy'] . '&term=' . $slug . '&post_type=product');

            foreach ($data['products'] as $pid => $prod_data) {
                $strength = ms_extract_strength_from_flavor($pid, $data['name']);
                fputcsv($out, [
                    $prod_data['sku'],
                    $prod_data['name'],
                    '=HYPERLINK("' . $taxonomy_url . '","' . str_replace('"','""',$taxonomy_name) . '")',
                    '=HYPERLINK("' . $flavor_url . '","' . str_replace('"','""',$data['name']) . '")',
                    $strength,
                    $data['sales']
                ]);
            }
        }
        fclose($out);
        exit;
    }

    // HTML Output
    ?>
    <div class="wrap">
        <h1><?php _e('Variant Sales Report (Completed Orders Only)', 'woocommerce'); ?></h1>
        <form method="get" style="margin-bottom:20px;">
            <input type="hidden" name="page" value="ms-flavor-sales-report" />
            &nbsp; From:
            <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>" />
            &nbsp; To:
            <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>" />
            &nbsp; <button type="submit" class="button button-primary">Filter</button>
            <a href="<?php echo esc_url(add_query_arg([
                'page'=>'ms-flavor-sales-report',
                'date_from'=>$date_from,
                'date_to'=>$date_to,
                'export'=>'csv'
            ], admin_url('admin.php'))); ?>" class="button">Export CSV</a>
        </form>
        <table class="widefat fixed striped">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>SKU</th>
                    <th>Product Name</th>
                    <th>Taxonomy Name</th>
                    <th>Variant</th>
                    <th>Nic Strength</th>
                    <th>Sales Qty</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($flavors_data)) : ?>
                    <tr><td colspan="7">No variant data found.</td></tr>
                <?php else: ?>
                    <?php $row_num = 1; foreach ($flavors_data as $slug => $data): ?>
                        <?php
                        $taxonomy_obj  = get_taxonomy($data['taxonomy']);
                        $taxonomy_name = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $data['taxonomy'];
                        $taxonomy_link = admin_url('edit-tags.php?taxonomy=' . $data['taxonomy'] . '&post_type=product');
                        $flavor_link   = admin_url('edit.php?taxonomy=' . $data['taxonomy'] . '&term=' . $slug . '&post_type=product');
                        foreach ($data['products'] as $pid => $prod_data):
                            $strength = ms_extract_strength_from_flavor($pid, $data['name']);
                        ?>
                        <tr>
                            <td><?php echo $row_num++; ?></td>
                            <td><?php echo esc_html($prod_data['sku']); ?></td>
                            <td><a href="<?php echo esc_url(admin_url('post.php?post=' . $pid . '&action=edit')); ?>" target="_blank"><?php echo esc_html($prod_data['name']); ?></a></td>
                            <td><a href="<?php echo esc_url($taxonomy_link); ?>" target="_blank"><?php echo esc_html($taxonomy_name); ?></a></td>
                            <td><a href="<?php echo esc_url($flavor_link); ?>" target="_blank"><?php echo esc_html($data['name']); ?></a></td>
                            <td><?php echo esc_html($strength); ?></td>
                            <td><?php echo esc_html($data['sales']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
