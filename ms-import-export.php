<?php
// ms-import-export.php

if ( ! defined( 'ABSPATH' ) ) { exit; }


add_action('admin_menu', function () {
    // Submenu: Export / Import (CSV)
    add_submenu_page(
        'wmsp-type',
        __('Export / Import', 'woocommerce-multiple-selection'),
        __('Export / Import', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'wms-import-export',
        'ms_wms_import_export_page_cb'
    );

});

add_action('admin_enqueue_scripts', function ($hook) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ( $screen && $screen->id === 'wmsp-type_page_wms-import-export' ) {
        // WooCommerce enhanced select (SelectWoo)
        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_script('selectWoo');
        wp_enqueue_style('select2');
    }
});


function ms_wms_import_export_page_cb() {
    if ( ! current_user_can('manage_woocommerce') ) return;

    $success = isset($_GET['msie']) && $_GET['msie'] === '1';
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WMSP Export / Import', 'woocommerce-multiple-selection'); ?></h1>

        <?php if ( $success ): ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e('WMSP CSV imported successfully.', 'woocommerce-multiple-selection'); ?></p>
            </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;max-width:1100px;">
            <!-- EXPORT -->
            <div class="card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;">
                <h2><?php esc_html_e('Export Product CSV', 'woocommerce-multiple-selection'); ?></h2>
                <p><?php esc_html_e('Select a product to export its Multiple Selection config as CSV.', 'woocommerce-multiple-selection'); ?></p>

                <form method="get" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
                    <input type="hidden" name="action" value="ms_ms_export_csv">
                    <?php wp_nonce_field('ms_ms_ie_export'); ?>

                    <p>
                        <label for="ms_export_product"><?php esc_html_e('Product', 'woocommerce'); ?></label><br>
                        <input type="hidden"
                               id="ms_export_product"
                               class="wc-product-search"
                               name="product_id"
                               data-placeholder="<?php esc_attr_e('Search for a product…', 'woocommerce'); ?>"
                               data-allow_clear="true"
                               data-action="woocommerce_json_search_products_and_variations" />
                    </p>

                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Export CSV', 'woocommerce'); ?></button></p>
                </form>
            </div>

            <!-- IMPORT -->
            <div class="card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;">
                <h2><?php esc_html_e('Import Product CSV', 'woocommerce-multiple-selection'); ?></h2>
                <p><?php esc_html_e('Upload a CSV in the required format to set the product’s Multiple Selection config. Attribute & flavors will be created if missing (case-insensitive).', 'woocommerce-multiple-selection'); ?></p>

                <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="ms_ms_import_csv">
                    <?php wp_nonce_field('ms_ms_ie_import'); ?>

                    <p>
                        <label for="ms_import_product"><?php esc_html_e('Target Product', 'woocommerce'); ?></label><br>
                        <input type="hidden"
                               id="ms_import_product"
                               class="wc-product-search"
                               name="product_id"
                               data-placeholder="<?php esc_attr_e('Search for a product…', 'woocommerce'); ?>"
                               data-allow_clear="true"
                               data-action="woocommerce_json_search_products_and_variations" />
                    </p>

                    <p>
                        <label for="ms_csv_file"><?php esc_html_e('CSV File', 'woocommerce'); ?></label><br>
                        <input type="file" id="ms_csv_file" name="ms_csv_file" accept=".csv" required>
                    </p>

                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Import CSV', 'woocommerce'); ?></button></p>
                </form>

                <?php
                // Exact preset that matches your CSV structure
                $ms_sample_lines = array(
                    'SETTINGS,E Juice Flavor,yes,,',
                    'QUANTITY,1pc,1,1,10',
                    'QUANTITY,2pc,2,1,20',
                    'QUANTITY,3pc,3,1,30',
                    'QUANTITY,By Box,1,5,40',
                    'FLAVOR,Blue Razz Ice-18mg,BLURA,18,no',
                    'FLAVOR,Blue Razz Ice-36mg,BLURA,0,yes',
                    'FLAVOR,Pink Berry-18mg,PIBE-1,20,no',
                    'FLAVOR,Pink Berry-36mg,PIBE-2,20,no',
                    'FLAVOR,Vanilla Crumble-18mg,VACR-1,19,no',
                    'FLAVOR,Vanilla Crumble-36mg,VACR-2,20,no',
                    'FLAVOR,Watermelon Strawberry-18mg,WAST-1,-5,yes',
                    'FLAVOR,Watermelon Strawberry-36mg,WAST-2,15,no',
                );
                $ms_sample_csv = implode("\n", $ms_sample_lines) . "\n";

                // Build secure sample download URL
                $ms_sample_url = wp_nonce_url(
                    add_query_arg(array('action' => 'ms_ms_sample_csv'), admin_url('admin-post.php')),
                    'ms_ms_ie_sample'
                );
                ?>
                <details style="margin-top:12px;">
                <summary><?php esc_html_e('CSV Format (exact preset)', 'woocommerce'); ?></summary>
                <pre style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #ccd0d4;padding:10px;border-radius:4px;"><?php echo esc_html($ms_sample_csv); ?></pre>
                <p><a class="button" href="<?php echo esc_url($ms_sample_url); ?>"><?php esc_html_e('Download Sample CSV', 'woocommerce'); ?></a></p>
                </details>

            </div>
        </div>
    </div>
    <?php
}
add_action('admin_post_ms_ms_sample_csv', function () use (&$ms_sample_lines) {
    if ( ! current_user_can('manage_woocommerce') ) {
        wp_die('Forbidden');
    }
    check_admin_referer('ms_ms_ie_sample');

    // If not in scope, re-declare here to be safe:
    if ( empty($ms_sample_lines) || ! is_array($ms_sample_lines) ) {
        $ms_sample_lines = array(
            'SETTINGS,E Juice Flavor,yes,,',
            'QUANTITY,1pc,1,1,10',
            'QUANTITY,2pc,2,1,20',
            'QUANTITY,3pc,3,1,30',
            'QUANTITY,By Box,1,5,40',
            'FLAVOR,Blue Razz Ice-18mg,BLURA,18,no',
            'FLAVOR,Blue Razz Ice-36mg,BLURA,0,yes',
            'FLAVOR,Pink Berry-18mg,PIBE-1,20,no',
            'FLAVOR,Pink Berry-36mg,PIBE-2,20,no',
            'FLAVOR,Vanilla Crumble-18mg,VACR-1,19,no',
            'FLAVOR,Vanilla Crumble-36mg,VACR-2,20,no',
            'FLAVOR,Watermelon Strawberry-18mg,WAST-1,-5,yes',
            'FLAVOR,Watermelon Strawberry-36mg,WAST-2,15,no',
        );
    }
    $csv = implode("\n", $ms_sample_lines) . "\n";

    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=wmsp-sample.csv');
    echo $csv;
    exit;
});


// ===== Helpers ===============================================================

function ms_ie_is_yes( $v ) {
    return in_array( strtolower( trim( (string) $v ) ), array('y','yes','true','1'), true );
}
function ms_ie_f( $v ) { return is_string($v) ? trim( wp_unslash($v) ) : ''; }

// Attribute taxonomy by label/slug (case-insensitive); create if missing.
function ms_ie_get_or_create_attribute_taxonomy( $label_or_slug ) {
    if ( ! function_exists('wc_get_attribute_taxonomies') ) return '';
    $target = strtolower( sanitize_text_field( $label_or_slug ) );

    foreach ( wc_get_attribute_taxonomies() as $t ) {
        if ( strtolower($t->attribute_label) === $target || strtolower($t->attribute_name) === sanitize_title($target) ) {
            return wc_attribute_taxonomy_name( $t->attribute_name ); // pa_xxx
        }
    }

    $attr_name = sanitize_title( $target );
    if ( function_exists('wc_create_attribute') ) {
        $id = wc_create_attribute(array(
            'name'         => $label_or_slug,
            'slug'         => $attr_name,
            'type'         => 'select',
            'order_by'     => 'menu_order',
            'has_archives' => true,
        ));
        if ( is_wp_error($id) ) {
            $id = wc_attribute_taxonomy_id_by_name( $attr_name );
            if ( ! $id ) return '';
        }
        if ( function_exists('wc_register_attribute_taxonomies') ) {
            wc_register_attribute_taxonomies(); // make usable now
        }
        return wc_attribute_taxonomy_name( $attr_name );
    }
    return '';
}

// Find/create term (case-insensitive). Returns slug.
function ms_ie_get_or_create_term_slug( $taxonomy, $term_name ) {
    $needle = strtolower( $term_name );
    $terms = get_terms(array('taxonomy'=>$taxonomy,'hide_empty'=>false));
    foreach ( (array) $terms as $t ) {
        if ( strtolower($t->name) === $needle || strtolower($t->slug) === sanitize_title($needle) ) {
            return $t->slug;
        }
    }
    $res = wp_insert_term( $term_name, $taxonomy, array('slug'=>sanitize_title($term_name)) );
    if ( is_wp_error($res) ) return sanitize_title($term_name);
    return get_term_field('slug', $res['term_id'], $taxonomy);
}

// Build redirect back to submenu
function ms_ie_redirect_url( $args = array() ) {
    $base = admin_url('admin.php?page=wms-import-export');
    return add_query_arg( $args, $base );
}

// ===== EXPORT ================================================================

add_action( 'admin_post_ms_ms_export_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_export');

    $product_id = absint( $_REQUEST['product_id'] ?? 0 );
    if ( ! $product_id ) wp_die('Missing product');

    $taxonomy   = get_post_meta( $product_id, '_custom_flavor_taxonomy', true );
    $quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
    $flavors    = get_post_meta( $product_id, '_custom_flavor_data', true );
    $split_mode = ( 'yes' === get_post_meta( $product_id, '_split_flavor_enabled', true ) ) ? 'yes' : 'no';

    if ( ! is_array($quantities) ) $quantities = array();
    if ( ! is_array($flavors) )    $flavors    = array();

    // Resolve human label for taxonomy
    $tax_label = $taxonomy;
    if ( $taxonomy && function_exists('wc_get_attribute_taxonomies') ) {
        $raw = str_replace('pa_', '', $taxonomy);
        foreach ( wc_get_attribute_taxonomies() as $t ) {
            if ( strtolower($t->attribute_name) === strtolower($raw) ) { $tax_label = $t->attribute_label; break; }
        }
    }

    $filename = 'wms-product-' . $product_id . '-config-' . date('Ymd-His') . '.csv';
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $out = fopen('php://output', 'w');

    // SETTINGS row
    fputcsv($out, array('SETTINGS', $tax_label ?: $taxonomy, $split_mode, '', ''));

    // QUANTITY rows: Title, Display Flavor, Qty/Flavor, Price
    foreach ( $quantities as $q ) {
        fputcsv($out, array('QUANTITY', $q['title'] ?? '', $q['pieces'] ?? '', $q['hold_qty'] ?? '', $q['price'] ?? ''));
    }

    // FLAVOR rows: Flavor Name, SKU, Stock, Buy Back
    $term_names = array();
    if ( $taxonomy ) {
        $terms = get_terms(array('taxonomy'=>$taxonomy,'hide_empty'=>false));
        foreach ( (array) $terms as $t ) $term_names[$t->slug] = $t->name;
    }
    foreach ( $flavors as $f ) {
        $slug = $f['flavor'] ?? '';
        $name = $term_names[$slug] ?? $slug;
        fputcsv($out, array('FLAVOR', $name, $f['sku'] ?? '', isset($f['stock']) ? $f['stock'] : '', ( ($f['buy_back_order'] ?? 'no') === 'yes' ? 'yes' : 'no' )));
    }

    fclose($out);
    exit;
} );

// ===== IMPORT ================================================================

add_action( 'admin_post_ms_ms_import_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_import');

    $product_id = absint( $_POST['product_id'] ?? 0 );
    if ( ! $product_id ) wp_die('Missing product');

    if ( empty($_FILES['ms_csv_file']['tmp_name']) ) wp_die('No file');
    $handled = wp_handle_upload( $_FILES['ms_csv_file'], array('test_form'=>false) );
    if ( isset($handled['error']) ) wp_die( esc_html($handled['error']) );

    $fp = fopen( $handled['file'], 'r' );
    if ( ! $fp ) wp_die('Cannot open file');

    $quantities = array();
    $flavors    = array();
    $split      = 'no';
    $taxonomy   = '';

    while ( ($row = fgetcsv($fp)) !== false ) {
        $type = strtolower( ms_ie_f($row[0] ?? '') );
        if ( ! $type ) continue;

        if ( 'settings' === $type ) {
            $label_or_slug = ms_ie_f($row[1] ?? '');
            $split         = ms_ie_is_yes($row[2] ?? '') ? 'yes' : 'no';
            if ( $label_or_slug ) {
                $taxonomy = ms_ie_get_or_create_attribute_taxonomy( $label_or_slug );
            }
        } elseif ( 'quantity' === $type ) {
            $quantities[] = array(
                'title'    => ms_ie_f($row[1] ?? ''),
                'pieces'   => (int) ms_ie_f($row[2] ?? ''),
                'hold_qty' => (int) ms_ie_f($row[3] ?? ''),
                'price'    => (float) ms_ie_f($row[4] ?? ''),
            );
        } elseif ( 'flavor' === $type ) {
            $flavors[] = array(
                '__name'         => ms_ie_f($row[1] ?? ''), // will resolve to slug
                'sku'            => ms_ie_f($row[2] ?? ''),
                'stock'          => (int) ms_ie_f($row[3] ?? ''),
                'buy_back_order' => ms_ie_is_yes($row[4] ?? '') ? 'yes' : 'no',
            );
        }
    }
    fclose($fp);

    if ( ! $taxonomy ) {
        // default fallback
        $taxonomy = ms_ie_get_or_create_attribute_taxonomy('Flavors');
    }

    // Ensure terms exist (case-insensitive), swap __name→slug
    foreach ( $flavors as $i => $f ) {
        $slug = ms_ie_get_or_create_term_slug( $taxonomy, $f['__name'] );
        $flavors[$i]['flavor'] = $slug;
        unset($flavors[$i]['__name']);
    }

    // Save metas
    update_post_meta( $product_id, '_custom_flavor_taxonomy', $taxonomy );
    update_post_meta( $product_id, '_custom_quantity_data', $quantities );
    update_post_meta( $product_id, '_custom_flavor_data', $flavors );

    if ( 'yes' === $split ) update_post_meta( $product_id, '_split_flavor_enabled', 'yes' );
    else                    delete_post_meta( $product_id, '_split_flavor_enabled' );

    // Sync product terms
    $slugs = array_values( array_unique( array_filter( array_map( function($f){ return $f['flavor'] ?? ''; }, $flavors ) ) ) );
    if ( $slugs ) wp_set_object_terms( $product_id, $slugs, $taxonomy, false );

    wp_safe_redirect( ms_ie_redirect_url( array('msie'=>'1') ) );
    exit;
} );

