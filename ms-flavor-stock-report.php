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

/**
 * Helper: Get flavor stock status
 */
function ms_get_flavor_status($stock_qty) {
    if ($stock_qty < 0) {
        return 'Buy Back';
    } elseif ($stock_qty == 0) {
        return 'Out Of Stock';
    } elseif ($stock_qty <= 5) {
        return 'Low Stock';
    } else {
        return 'In Stock';
    }
}

// Submenu: Flavor Stock Report
function register_stock_report() {
    add_submenu_page(
        'wmsp-type',
        __('Flavor Stock Report', 'woocommerce-multiple-selection'),
        __('Flavor Stock Report', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-flavor-stock-report',
        'ms_flavor_stock_report_admin_page'
    );
}
add_action('admin_menu', 'register_stock_report', 10); // default

function ms_flavor_stock_report_admin_page() {
    $paged     = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $per_page  = 50;
    $search    = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
    $status_filter = isset($_GET['status_filter']) ? sanitize_text_field($_GET['status_filter']) : '';

    // Get all multiple_selection products
    $args = [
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

    $query = new WP_Query($args);
    $rows = [];
    $count = 1;
    $low_stock_threshold = 5; // threshold for alert email
    $low_stock_rows = [];

    foreach ($query->posts as $post) {
        $product_id   = $post->ID;
        $product      = wc_get_product($product_id);
        $product_name = $product ? $product->get_name() : get_the_title($product_id);

        $taxonomy = ms_get_flavor_taxonomy($product_id);
        $flavors  = get_post_meta($product_id, '_custom_flavor_data', true);
        if (!is_array($flavors)) $flavors = [];

        foreach ($flavors as $flavor) {
            $flavor_slug = $flavor['flavor'] ?? '';
            $stock_qty   = intval($flavor['stock'] ?? 0);
            $sku         = $flavor['sku'] ?? '';

            $term = get_term_by('slug', $flavor_slug, $taxonomy);
            $flavor_name = $term ? $term->name : $flavor_slug;

            // Search filter
            $search_text = strtolower($search);
            if ($search_text) {
                $haystack = strtolower($sku . ' ' . $product_name . ' ' . $taxonomy . ' ' . $flavor_name . ' ' . $stock_qty);
                if (strpos($haystack, $search_text) === false) {
                    continue;
                }
            }

            // Determine status
            $status = ms_get_flavor_status($stock_qty);

            // Apply status filter
            if ($status_filter && $status !== $status_filter) {
                continue;
            }

            $row_data = [
                'no'           => $count++,
                'sku'          => $sku,
                'product_id'   => $product_id,
                'product_name' => $product_name,
                'taxonomy'     => $taxonomy,
                'flavor_slug'  => $flavor_slug,
                'flavor_name'  => $flavor_name,
                'strength'     => ms_extract_strength_from_flavor($product_id, $flavor_name),
                'stock'        => $stock_qty,
                'status'       => $status
            ];

            $rows[] = $row_data;

            // Collect for email alert
            if ($stock_qty <= $low_stock_threshold) {
                $low_stock_rows[] = $row_data;
            }
        }
    }

    // Pagination
    $total_rows   = count($rows);
    $total_pages  = ceil($total_rows / $per_page);
    $rows_to_display = array_slice($rows, ($paged - 1) * $per_page, $per_page);

    // CSV Export
    if (isset($_GET['export']) && $_GET['export'] == 'csv') {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $filename = 'flavor-stock-report-' . date('Ymd-Hi') . '.csv';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['SKU', 'Product Name', 'Taxonomy Name', 'Variant', 'Nic Strength', 'Stock', 'Status']);
        foreach ($rows as $row) {
            $taxonomy_obj  = get_taxonomy($row['taxonomy']);
            $taxonomy_name = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $row['taxonomy'];

            fputcsv($out, [
                $row['sku'],
                $row['product_name'],
                $taxonomy_name,
                $row['flavor_name'],
                $row['strength'],
                $row['stock'],
                $row['status']
            ]);
        }
        fclose($out);
        exit;
    }

    ?>
    <div class="wrap">
        <h1><?php _e('Variant Stock Report', 'woocommerce'); ?></h1>

        <!-- Search & Status Filter -->
        <form method="get" style="margin-bottom:20px;">
            <input type="hidden" name="page" value="ms-flavor-stock-report" />
            <input type="text" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search SKU, Product, Taxonomy, Variant, or Stock" style="width: 300px;" />
            <select name="status_filter" style="margin-left:10px;">
                <option value=""><?php _e('All Status', 'woocommerce'); ?></option>
                <option value="In Stock" <?php selected($status_filter, 'In Stock'); ?>>In Stock</option>
                <option value="Low Stock" <?php selected($status_filter, 'Low Stock'); ?>>Low Stock</option>
                <option value="Buy Back" <?php selected($status_filter, 'Buy Back'); ?>>Buy Back</option>
                <option value="Out Of Stock" <?php selected($status_filter, 'Out Of Stock'); ?>>Out Of Stock</option>
            </select>
            <button type="submit" class="button button-primary">Search</button>
            <a href="<?php echo esc_url(add_query_arg([
                'page'=>'ms-flavor-stock-report',
                'export'=>'csv',
                'status_filter' => $status_filter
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
                    <th>Stock</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows_to_display)) : ?>
                    <tr><td colspan="8">No Variants found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows_to_display as $row): ?>
                        <?php
                        $product_link = admin_url('post.php?post=' . $row['product_id'] . '&action=edit');
                        $taxonomy_obj  = get_taxonomy($row['taxonomy']);
                        $taxonomy_name = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $row['taxonomy'];
                        $taxonomy_link = admin_url('edit-tags.php?taxonomy=' . $row['taxonomy'] . '&post_type=product');
                        $flavor_link   = admin_url('edit.php?taxonomy=' . $row['taxonomy'] . '&term=' . $row['flavor_slug'] . '&post_type=product');

                        // Determine color for status
                        $status_color = '';
                        if ($row['status'] === 'In Stock') {
                            $status_color = 'color: green; font-weight: bold;';
                        } elseif ($row['status'] === 'Low Stock') {
                            $status_color = 'color: orange; font-weight: bold;';
                        } elseif ($row['status'] === 'Out Of Stock') {
                            $status_color = 'color: red; font-weight: bold;';
                        } elseif ($row['status'] === 'Buy Back') {
                            $status_color = 'color: blue; font-weight: bold;';
                        }
                        ?>
                        <tr>
                            <td><?php echo esc_html($row['no']); ?></td>
                            <td><?php echo esc_html($row['sku']); ?></td>
                            <td><a href="<?php echo esc_url($product_link); ?>"><?php echo esc_html($row['product_name']); ?></a></td>
                            <td><a href="<?php echo esc_url($taxonomy_link); ?>"><?php echo esc_html($taxonomy_name); ?></a></td>
                            <td><a href="<?php echo esc_url($flavor_link); ?>"><?php echo esc_html($row['flavor_name']); ?></a></td>
                            <td><?php echo esc_html($row['strength']); ?></td>
                            <td><?php echo esc_html($row['stock']); ?></td>
                            <td style="<?php echo esc_attr($status_color); ?>"><?php echo esc_html($row['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div style="margin-top:20px;">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <?php
                    $base_url = remove_query_arg(['paged'], $_SERVER['REQUEST_URI']);
                    $url = esc_url(add_query_arg(['paged'=>$i], $base_url));
                    ?>
                    <?php if ($i == $paged): ?>
                        <span style="margin:0 4px 0 0; font-weight:bold;">[<?php echo $i; ?>]</span>
                    <?php else: ?>
                        <a href="<?php echo $url; ?>" style="margin:0 4px 0 0;"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
