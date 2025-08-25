<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin Menu for Notify Requests
 */
add_action('admin_menu', function () {
    add_submenu_page(
        'wmsp-type',
        __('Notify Me Requests', 'woocommerce-multiple-selection'),
        __('Notify Requests', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-notify-requests',
        'ms_render_notify_requests_page'
    );
});

// Submenu: Flavor Sales Report
function notify_requests() {
    add_submenu_page(
        'wmsp-type',
        __('Notify Me Requests', 'woocommerce-multiple-selection'),
        __('Notify Requests', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-notify-requests',
        'ms_render_notify_requests_page'
    );
}
add_action('admin_menu', 'notify_requests', 10); // default

/**
 * Render Notify Requests Page
 */
function ms_render_notify_requests_page() {
    global $wpdb;

    // Clean duplicates before rendering
    ms_remove_notify_duplicates();

    $table_name = $wpdb->prefix . 'ms_notify_requests';

    // Get filters
    $status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
    $date_from = isset($_GET['date_from']) ? sanitize_text_field($_GET['date_from']) : '';
    $date_to   = isset($_GET['date_to']) ? sanitize_text_field($_GET['date_to']) : '';

    // Build query
    $where = "WHERE 1=1";
    $params = [];

    if ($status_filter && $status_filter !== 'all') {
        $where .= " AND status = %s";
        $params[] = $status_filter;
    }

    if ($date_from) {
        $where .= " AND submitted_at >= %s";
        $params[] = $date_from . " 00:00:00";
    }
    if ($date_to) {
        $where .= " AND submitted_at <= %s";
        $params[] = $date_to . " 23:59:59";
    }

    // Query with filters
    $sql = "SELECT * FROM $table_name $where ORDER BY submitted_at DESC";
    $requests = $params ? $wpdb->get_results($wpdb->prepare($sql, ...$params)) : $wpdb->get_results($sql);

    // CSV Export
    if (isset($_POST['export_notify_requests'])) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $filename = 'notify_requests_' . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment;filename=' . $filename);

        $output = fopen('php://output', 'w');
        // Added SKU as separate column and taxonomy label
        fputcsv($output, ['Name', 'Email', 'Product', 'Taxonomy', 'Flavor', 'SKU', 'Nic Strength', 'Submitted At', 'Status']);

        foreach ($requests as $req) {
            $product_title = get_the_title($req->product_id);

            // Get taxonomy slug and label
            $taxonomy_slug = ms_get_flavor_taxonomy($req->product_id);
            $attr_name = str_replace('pa_', '', $taxonomy_slug);
            $taxonomy_obj = wc_get_attribute_taxonomies();
            $taxonomy_label = $taxonomy_slug;
            foreach ($taxonomy_obj as $tax) {
                if ($tax->attribute_name === $attr_name) {
                    $taxonomy_label = $tax->attribute_label;
                    break;
                }
            }

            $flavor_parts = ms_split_flavor_name($req->product_id, $req->flavor);

            // Get SKU for this flavor
            $sku = '';
            $flavors_meta = get_post_meta($req->product_id, '_custom_flavor_data', true);
            if (is_array($flavors_meta)) {
                foreach ($flavors_meta as $f) {
                    if (!empty($f['flavor']) && $f['flavor'] === $req->flavor) {
                        $sku = $f['sku'] ?? '';
                        break;
                    }
                }
            }

            fputcsv($output, [
                $req->name,
                $req->email,
                $product_title,
                $taxonomy_label,
                $flavor_parts['prefix'],
                $sku,
                $flavor_parts['suffix'],
                $req->submitted_at,
                $req->status . ($req->status === 'notified' ? ' (' . $req->notified_at . ')' : '')
            ]);
        }
        fclose($output);
        exit;
    }

    ?>
    <div class="wrap">
        <h1>Notify Me Requests</h1>

        <!-- Filter Form -->
        <form method="get" action="">
            <input type="hidden" name="page" value="ms-notify-requests">

            <label>Date From:
                <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>">
            </label>

            <label>Date To:
                <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>">
            </label>

            <label>Status:
                <select name="status">
                    <option value="all" <?php selected($status_filter, 'all'); ?>>All</option>
                    <option value="pending" <?php selected($status_filter, 'pending'); ?>>Pending</option>
                    <option value="notified" <?php selected($status_filter, 'notified'); ?>>Notified</option>
                </select>
            </label>


            <button type="submit" class="button">Filter</button>
            <a href="<?php echo admin_url('admin.php?page=ms-notify-requests'); ?>" class="button">Clear Filters</a>
        </form>

        <!-- Export button -->
        <form method="post" action="" style="margin-top: 10px;">
            <input type="submit" name="export_notify_requests" class="button button-primary" value="Export to CSV">
        </form>

        <table class="widefat striped" style="margin-top:20px;">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Product</th>
                    <th>Taxonomy</th>
                    <th>Flavor</th>
                    <th>Nic Strength</th>
                    <th>Submitted At</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($requests) :
                    $count = 1;
                    foreach ($requests as $req) :

                        $product_title = get_the_title($req->product_id);

                        // Get taxonomy slug and label
                        $taxonomy_slug = ms_get_flavor_taxonomy($req->product_id);
                        $attr_name = str_replace('pa_', '', $taxonomy_slug);
                        $taxonomy_obj = wc_get_attribute_taxonomies();
                        $taxonomy_label = $taxonomy_slug;
                        foreach ($taxonomy_obj as $tax) {
                            if ($tax->attribute_name === $attr_name) {
                                $taxonomy_label = $tax->attribute_label;
                                break;
                            }
                        }

                        $flavor_parts = ms_split_flavor_name($req->product_id, $req->flavor);

                        // Get SKU for this flavor
                        $sku = '';
                        $flavors_meta = get_post_meta($req->product_id, '_custom_flavor_data', true);
                        if (is_array($flavors_meta)) {
                            foreach ($flavors_meta as $f) {
                                if (!empty($f['flavor']) && $f['flavor'] === $req->flavor) {
                                    $sku = $f['sku'] ?? '';
                                    break;
                                }
                            }
                        }

                        // Admin links
                        $product_link = admin_url('post.php?post=' . $req->product_id . '&action=edit');
                        $taxonomy_link = admin_url('edit-tags.php?taxonomy=' . $taxonomy_slug . '&post_type=product');
                        $flavor_link = admin_url('edit.php?taxonomy=' . $taxonomy_slug . '&term=' . $req->flavor . '&post_type=product');

                        // Color code for status
                        $status_class = ($req->status === 'notified') ? 'status-notified' : 'status-pending';
                ?>
                    <tr>
                        <td><?php echo $count++; ?></td>
                        <td><?php echo esc_html($req->name); ?></td>
                        <td><?php echo esc_html($req->email); ?></td>

                        <td>
                            <a href="<?php echo esc_url($product_link); ?>" target="_blank">
                                <?php echo esc_html($product_title); ?>
                            </a>
                        </td>
                        <td>
                            <a href="<?php echo esc_url($taxonomy_link); ?>" target="_blank">
                                <?php echo esc_html($taxonomy_label); ?>
                            </a>
                        </td>

                        <td>
                            <a href="<?php echo esc_url($flavor_link); ?>" target="_blank">
                                <?php echo esc_html($flavor_parts['prefix']); ?>
                            </a>
                            <?php if ($sku) : ?>
                                <br><small>SKU: <?php echo esc_html($sku); ?></small>
                            <?php endif; ?>
                        </td>

                        <td><?php echo esc_html($flavor_parts['suffix']); ?></td>
                        <td><?php echo esc_html($req->submitted_at); ?></td>
                        <td>
                            <span class="<?php echo esc_attr($status_class); ?>">
                                <?php echo esc_html($req->status); ?>
                                <?php if ($req->status === 'notified' && $req->notified_at) {
                                    echo '<br><small>' . esc_html($req->notified_at) . '</small>';
                                } ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach;
                else : ?>
                    <tr><td colspan="9">No requests found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <style>
        .status-pending { color: #b58900; font-weight: bold; }
        .status-notified { color: #22863a; font-weight: bold; }
    </style>
    <?php
}
