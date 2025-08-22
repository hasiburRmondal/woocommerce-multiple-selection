<?php
// ms-import-export.php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/*------------------------------------------------------------------------------
 * Submenu: Export / Import
 *----------------------------------------------------------------------------*/
add_action('admin_menu', function () {
    add_submenu_page(
        'wmsp-type',
        __('Export / Import', 'woocommerce-multiple-selection'),
        __('Export / Import', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'wms-import-export',
        'ms_wms_import_export_page_cb'
    );
});

/*------------------------------------------------------------------------------
 * Assets for our screen
 *----------------------------------------------------------------------------*/
add_action('admin_enqueue_scripts', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ( $screen && $screen->id === 'wmsp-type_page_wms-import-export' ) {
        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_script('selectWoo');
        wp_enqueue_style('select2');
    }
});

/*------------------------------------------------------------------------------
 * Sample CSV
 *----------------------------------------------------------------------------*/
function ms_ie_sample_lines() {
    return array(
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

/*------------------------------------------------------------------------------
 * Small helpers
 *----------------------------------------------------------------------------*/
function ms_ie_is_yes( $v ) { return in_array( strtolower( trim( (string) $v ) ), array('y','yes','true','1'), true ); }
function ms_ie_f( $v ) { return is_string($v) ? trim( wp_unslash($v) ) : ''; }

function ms_ie_get_or_create_attribute_taxonomy( $label_or_slug ) {
    if ( ! function_exists('wc_get_attribute_taxonomies') ) return '';
    $target = strtolower( sanitize_text_field( $label_or_slug ) );
    foreach ( wc_get_attribute_taxonomies() as $t ) {
        if ( strtolower($t->attribute_label) === $target || strtolower($t->attribute_name) === sanitize_title($target) ) {
            return wc_attribute_taxonomy_name( $t->attribute_name );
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
            wc_register_attribute_taxonomies();
        }
        return wc_attribute_taxonomy_name( $attr_name );
    }
    return '';
}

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

function ms_ie_redirect_url( $args = array() ) {
    $base = admin_url('admin.php?page=wms-import-export');
    return add_query_arg( $args, $base );
}

/*------------------------------------------------------------------------------
 * Page
 *----------------------------------------------------------------------------*/
function ms_wms_import_export_page_cb() {
    if ( ! current_user_can('manage_woocommerce') ) return;

    $success  = isset($_GET['msie']) && $_GET['msie'] === '1';
    $err_code = isset($_GET['msie_error']) ? sanitize_text_field($_GET['msie_error']) : '';

    $ms_search_nonce = wp_create_nonce( 'ms_ie_search_products' );
    $sample_url = wp_nonce_url(
        add_query_arg(array('action' => 'ms_ms_sample_csv'), admin_url('admin-post.php')),
        'ms_ms_ie_sample'
    );
    $ms_sample_csv = implode("\n", ms_ie_sample_lines()) . "\n";
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WMSP Export / Import', 'woocommerce-multiple-selection'); ?></h1>

        <?php if ($success): ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e('WMSP CSV imported successfully.', 'woocommerce-multiple-selection'); ?></p></div>
        <?php endif; ?>

        <?php if ($err_code): ?>
            <div class="notice notice-error is-dismissible"><p>
            <?php
                switch ($err_code) {
                    case 'missing_product': esc_html_e('Please choose a product first.', 'woocommerce-multiple-selection'); break;
                    case 'no_file':         esc_html_e('Please select a CSV file to upload.', 'woocommerce-multiple-selection'); break;
                    case 'open_file':       esc_html_e('Could not open the uploaded CSV file.', 'woocommerce-multiple-selection'); break;
                    case 'not_ms_type':     esc_html_e('Export is allowed only for products with the “Multiple Selection” type.', 'woocommerce-multiple-selection'); break;
                    default:                echo esc_html($err_code);
                }
            ?>
            </p></div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;max-width:1100px;">
            <!-- EXPORT -->
            <div class="card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;">
                <h2><?php esc_html_e('Export Product CSV', 'woocommerce-multiple-selection'); ?></h2>
                <p><?php esc_html_e('Pick a Multiple Selection product to export its config as CSV.', 'woocommerce-multiple-selection'); ?></p>

                <form method="get" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
                    <input type="hidden" name="action" value="ms_ms_export_csv">
                    <?php wp_nonce_field('ms_ms_ie_export'); ?>

                    <p>
                        <label for="ms_export_product"><?php esc_html_e('Product', 'woocommerce'); ?></label><br>
                        <input type="hidden" id="ms_export_product" class="ms-product-search" name="product_id"
                               data-placeholder="<?php esc_attr_e('Search Multiple Selection products…', 'woocommerce'); ?>" />
                    </p>

                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Export CSV', 'woocommerce-multiple-selection'); ?></button></p>
                </form>
            </div>

            <!-- IMPORT -->
            <div class="card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;">
                <h2><?php esc_html_e('Import Product CSV', 'woocommerce-multiple-selection'); ?></h2>
                <p><?php esc_html_e('Upload a CSV in the required format. Attribute taxonomy and missing flavor terms will be created automatically (case-insensitive). The product will be set to Multiple Selection type.', 'woocommerce-multiple-selection'); ?></p>

                <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="ms_ms_import_csv">
                    <?php wp_nonce_field('ms_ms_ie_import'); ?>

                    <p>
                        <label for="ms_import_product"><?php esc_html_e('Target Product', 'woocommerce'); ?></label><br>
                        <input type="hidden" id="ms_import_product" class="ms-product-search" name="product_id"
                               data-placeholder="<?php esc_attr_e('Search Multiple Selection products…', 'woocommerce'); ?>" />
                    </p>

                    <p>
                        <label for="ms_csv_file"><?php esc_html_e('CSV File', 'woocommerce'); ?></label><br>
                        <input type="file" id="ms_csv_file" name="ms_csv_file" accept=".csv" required>
                    </p>

                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Import CSV', 'woocommerce-multiple-selection'); ?></button></p>
                </form>

                <details style="margin-top:12px;">
                    <summary><?php esc_html_e('CSV Format (exact preset)', 'woocommerce'); ?></summary>
                    <pre style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #ccd0d4;padding:10px;border-radius:4px;"><?php echo esc_html($ms_sample_csv); ?></pre>
                    <p><a class="button" href="<?php echo esc_url($sample_url); ?>"><?php esc_html_e('Download Sample CSV', 'woocommerce'); ?></a></p>
                </details>
            </div>
        </div>
    </div>

    <script>
    jQuery(function($){
        function initMSProductSearch($el){
            var fn = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : null);
            if (!fn) return;

            $el[fn]({
                allowClear: true,
                minimumInputLength: 0,
                placeholder: $el.data('placeholder') || 'Search…',
                ajax: {
                    url: ajaxurl,
                    dataType: 'json',
                    delay: 200,
                    data: function(params){
                        return {
                            term: params.term || '',
                            action: 'ms_ie_search_products',
                            security: '<?php echo esc_js( wp_create_nonce( "ms_ie_search_products" ) ); ?>'
                        };
                    },
                    processResults: function(data){ return { results: data || [] }; },
                    error: function(xhr){ if (window.console) console.error('ms_ie_search_products error:', xhr && xhr.responseText); },
                    cache: true
                }
            });

            // Nudge Select2 to fetch on open when the box is empty.
            $el.on('select2:open select2-open', function() {
                var $search = $('.select2-container--open .select2-search__field');
                if ($search.length && !$search.val()) { $search.val(' ').trigger('input'); }
            });
        }
        initMSProductSearch($('#ms_export_product'));
        initMSProductSearch($('#ms_import_product'));
    });
    </script>
    <?php
}

/*------------------------------------------------------------------------------
 * AJAX: search ONLY Multiple Selection products (by title or SKU).
 * Works with empty term (returns recent).
 *----------------------------------------------------------------------------*/
add_action('wp_ajax_ms_ie_search_products', function(){
    if ( ! current_user_can('manage_woocommerce') ) wp_send_json_error('forbidden', 403);
    check_ajax_referer('ms_ie_search_products', 'security');

    global $wpdb;
    $term = isset($_GET['term']) ? wc_clean( wp_unslash( $_GET['term'] ) ) : '';
    $like = '%' . $wpdb->esc_like( $term ) . '%';

    // Product type filter (taxonomy: product_type, term: multiple_selection)
    $ids_title = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT p.ID
           FROM {$wpdb->posts} p
           INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
           INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
           INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
          WHERE p.post_type = 'product'
            AND p.post_status IN('publish','draft','private')
            AND tt.taxonomy = 'product_type'
            AND t.slug = 'multiple_selection'
            AND (%s = '' OR p.post_title LIKE %s OR p.post_name LIKE %s)
          ORDER BY p.post_date DESC
          LIMIT 80",
        $term, $like, $like
    ) );

    $ids_sku = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT pm.post_id
           FROM {$wpdb->postmeta} pm
           INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
           INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
           INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
           INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
          WHERE pm.meta_key = '_sku'
            AND (%s = '' OR pm.meta_value LIKE %s)
            AND p.post_type = 'product'
            AND p.post_status IN('publish','draft','private')
            AND tt.taxonomy = 'product_type'
            AND t.slug = 'multiple_selection'
          LIMIT 80",
        $term, $like
    ) );

    $ids = array_unique( array_merge( (array)$ids_title, (array)$ids_sku ) );
    if ( ! $ids ) { wp_send_json( array() ); }

    $results = array();
    foreach ( $ids as $pid ) {
        $product = wc_get_product( $pid );
        if ( ! $product ) continue;
        // Safety: only include multiple_selection type
        if ( method_exists($product, 'get_type') && $product->get_type() !== 'multiple_selection' ) continue;

        $sku   = $product->get_sku();
        $label = get_the_title($pid) . ( $sku ? " ($sku)" : '' ) . " [#$pid]";
        $results[] = array('id'=>$pid, 'text'=>$label);
    }

    // With no search term, keep it short.
    if ( empty($term) && count($results) > 30 ) {
        $results = array_slice($results, 0, 30);
    }

    wp_send_json( $results );
});

/*------------------------------------------------------------------------------
 * Sample CSV download
 *----------------------------------------------------------------------------*/
add_action('admin_post_ms_ms_sample_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_sample');

    $csv = implode("\n", ms_ie_sample_lines()) . "\n";
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=wmsp-sample.csv');
    echo $csv;
    exit;
});

/*------------------------------------------------------------------------------
 * EXPORT (guard: only multiple_selection type)
 *----------------------------------------------------------------------------*/
add_action( 'admin_post_ms_ms_export_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_export');

    $product_id = absint( $_REQUEST['product_id'] ?? 0 );
    if ( ! $product_id ) { wp_safe_redirect( ms_ie_redirect_url(array('msie_error'=>'missing_product')) ); exit; }

    $product = wc_get_product( $product_id );
    if ( ! $product || 'multiple_selection' !== $product->get_type() ) {
        wp_safe_redirect( ms_ie_redirect_url(array('msie_error'=>'not_ms_type')) ); exit;
    }

    $taxonomy   = get_post_meta( $product_id, '_custom_flavor_taxonomy', true );
    $quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
    $flavors    = get_post_meta( $product_id, '_custom_flavor_data', true );
    $split_mode = ( 'yes' === get_post_meta( $product_id, '_split_flavor_enabled', true ) ) ? 'yes' : 'no';

    if ( ! is_array($quantities) ) $quantities = array();
    if ( ! is_array($flavors) )    $flavors    = array();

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

    fputcsv($out, array('SETTINGS', $tax_label ?: $taxonomy, $split_mode, '', ''));

    foreach ( $quantities as $q ) {
        fputcsv($out, array('QUANTITY', $q['title'] ?? '', $q['pieces'] ?? '', $q['hold_qty'] ?? '', $q['price'] ?? ''));
    }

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
});

/*------------------------------------------------------------------------------
 * IMPORT (auto-sets product type to multiple_selection)
 *----------------------------------------------------------------------------*/
add_action( 'admin_post_ms_ms_import_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_import');

    $product_id = absint( $_POST['product_id'] ?? 0 );
    if ( ! $product_id ) { wp_safe_redirect( ms_ie_redirect_url(array('msie_error'=>'missing_product')) ); exit; }

    if ( empty($_FILES['ms_csv_file']['tmp_name']) ) { wp_safe_redirect( ms_ie_redirect_url(array('msie_error'=>'no_file')) ); exit; }
    $handled = wp_handle_upload( $_FILES['ms_csv_file'], array('test_form'=>false) );
    if ( isset($handled['error']) ) { wp_safe_redirect( ms_ie_redirect_url(array('msie_error'=>rawurlencode($handled['error']))) ); exit; }

    $fp = fopen( $handled['file'], 'r' );
    if ( ! $fp ) { wp_safe_redirect( ms_ie_redirect_url(array('msie_error'=>'open_file')) ); exit; }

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
            if ( $label_or_slug ) $taxonomy = ms_ie_get_or_create_attribute_taxonomy( $label_or_slug );
        } elseif ( 'quantity' === $type ) {
            $quantities[] = array(
                'title'    => ms_ie_f($row[1] ?? ''),
                'pieces'   => (int) ms_ie_f($row[2] ?? ''),
                'hold_qty' => (int) ms_ie_f($row[3] ?? ''),
                'price'    => (float) ms_ie_f($row[4] ?? ''),
            );
        } elseif ( 'flavor' === $type ) {
            $flavors[] = array(
                '__name'         => ms_ie_f($row[1] ?? ''),
                'sku'            => ms_ie_f($row[2] ?? ''),
                'stock'          => (int) ms_ie_f($row[3] ?? ''),
                'buy_back_order' => ms_ie_is_yes($row[4] ?? '') ? 'yes' : 'no',
            );
        }
    }
    fclose($fp);

    if ( ! $taxonomy ) $taxonomy = ms_ie_get_or_create_attribute_taxonomy('Flavors');

    // Ensure product type
    wp_set_object_terms( $product_id, 'multiple_selection', 'product_type', false );

    // Create/resolve terms
    foreach ( $flavors as $i => $f ) {
        $slug = ms_ie_get_or_create_term_slug( $taxonomy, $f['__name'] );
        $flavors[$i]['flavor'] = $slug;
        unset($flavors[$i]['__name']);
    }

    update_post_meta( $product_id, '_custom_flavor_taxonomy', $taxonomy );
    update_post_meta( $product_id, '_custom_quantity_data', $quantities );
    update_post_meta( $product_id, '_custom_flavor_data', $flavors );
    if ( 'yes' === $split ) update_post_meta( $product_id, '_split_flavor_enabled', 'yes' );
    else                    delete_post_meta( $product_id, '_split_flavor_enabled' );

    $slugs = array_values( array_unique( array_filter( array_map( function($f){ return $f['flavor'] ?? ''; }, $flavors ) ) ) );
    if ( $slugs ) wp_set_object_terms( $product_id, $slugs, $taxonomy, false );

    wp_safe_redirect( ms_ie_redirect_url( array('msie'=>'1') ) );
    exit;
});
