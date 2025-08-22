<?php
/**
 * WMSP Export / Import (CSV)
 * - Submenu page under WMSP Type
 * - Export/Import handlers
 * - Custom product search (title or SKU) for Multiple Selection products
 * - Case-insensitive creation of attribute taxonomy and flavor terms
 * - Export guard: only allow products of type `multiple_selection`
 * - Import auto-sets product type to `multiple_selection`
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/*-----------------------------------------------------------------------------
 * Admin Menu: Export / Import Submenu
 *---------------------------------------------------------------------------*/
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

/*-----------------------------------------------------------------------------
 * Enqueue SelectWoo on our custom screen
 *---------------------------------------------------------------------------*/
add_action('admin_enqueue_scripts', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ( $screen && $screen->id === 'wmsp-type_page_wms-import-export' ) {
        // WooCommerce enhanced select (and styles)
        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');

        // SelectWoo / Select2 (defensive)
        wp_enqueue_script('selectWoo');
        wp_enqueue_style('select2');
    }
});

/*-----------------------------------------------------------------------------
 * Sample CSV helper (single source of truth)
 *---------------------------------------------------------------------------*/
if ( ! function_exists('ms_ie_sample_lines') ) {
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
}}
/*-----------------------------------------------------------------------------
 * Submenu Page Callback
 *---------------------------------------------------------------------------*/
if ( ! function_exists('ms_wms_import_export_page_cb') ) {
function ms_wms_import_export_page_cb() {
    if ( ! current_user_can('manage_woocommerce') ) return;

    $success   = isset($_GET['msie']) && $_GET['msie'] === '1';
    $err_code  = isset($_GET['msie_error']) ? sanitize_text_field($_GET['msie_error']) : '';
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WMSP Export / Import', 'woocommerce-multiple-selection'); ?></h1>

        <?php if ( $success ): ?>
            <div class="notice notice-success is-dismissible">
                <p><?php esc_html_e('WMSP CSV imported successfully.', 'woocommerce-multiple-selection'); ?></p>
            </div>
        <?php endif; ?>

        <?php if ( $err_code ): ?>
            <div class="notice notice-error is-dismissible">
                <p>
                <?php
                switch ($err_code) {
                    case 'missing_product':
                        esc_html_e('Please choose a product first.', 'woocommerce-multiple-selection'); break;
                    case 'no_file':
                        esc_html_e('Please select a CSV file to upload.', 'woocommerce-multiple-selection'); break;
                    case 'open_file':
                        esc_html_e('Could not open the uploaded CSV file.', 'woocommerce-multiple-selection'); break;
                    case 'not_ms_type':
                        esc_html_e('Export is allowed only for products with the “Multiple Selection” type.', 'woocommerce-multiple-selection'); break;
                    default:
                        echo esc_html( $err_code );
                }
                ?>
                </p>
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
                               data-allow_clear="true" />
                    </p>

                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Export CSV', 'woocommerce-multiple-selection'); ?></button></p>
                </form>
            </div>

            <!-- IMPORT -->
            <div class="card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;">
                <h2><?php esc_html_e('Import Product CSV', 'woocommerce-multiple-selection'); ?></h2>
                <p><?php esc_html_e('Upload a CSV in the required format. The attribute taxonomy and missing flavor terms will be created automatically (case-insensitive).', 'woocommerce-multiple-selection'); ?></p>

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
                               data-allow_clear="true" />
                    </p>

                    <p>
                        <label for="ms_csv_file"><?php esc_html_e('CSV File', 'woocommerce'); ?></label><br>
                        <input type="file" id="ms_csv_file" name="ms_csv_file" accept=".csv" required>
                    </p>

                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Import CSV', 'woocommerce-multiple-selection'); ?></button></p>
                </form>

                <?php
                $ms_sample_lines = ms_ie_sample_lines();
                $ms_sample_csv   = implode("\n", $ms_sample_lines) . "\n";
                $ms_sample_url   = wp_nonce_url(
                    add_query_arg(array('action' => 'ms_ms_sample_csv'), admin_url('admin-post.php')),
                    'ms_ms_ie_sample'
                );
                ?>
                <details style="margin-top:12px;">
                    <summary><?php esc_html_e('CSV Format (exact preset)', 'woocommerce-multiple-selection'); ?></summary>
                    <pre style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #ccd0d4;padding:10px;border-radius:4px;"><?php echo esc_html($ms_sample_csv); ?></pre>
                    <p><a class="button" href="<?php echo esc_url($ms_sample_url); ?>"><?php esc_html_e('Download Sample CSV', 'woocommerce-multiple-selection'); ?></a></p>
                </details>
            </div>
        </div>
    </div>

    <?php
    // Initialize the product search using our custom AJAX endpoint
    $ms_search_nonce = wp_create_nonce( 'ms_ie_search_products' );
    ?>
    <script>
    jQuery(function($){
        function initProductSearch($el){
            if (!$el.length || $el.data('select2')) return;
            var fn = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : null);
            if (!fn) return;

            $el[fn]({
                allowClear: true,
                minimumInputLength: 1,
                placeholder: $el.data('placeholder') || 'Search for a product…',
                ajax: {
                    url: ajaxurl,
                    dataType: 'json',
                    delay: 250,
                    data: function(params){
                        return {
                            term: params.term || '',
                            action: 'ms_ie_search_products',       // custom endpoint
                            security: '<?php echo esc_js($ms_search_nonce); ?>'
                        };
                    },
                    processResults: function(data){
                        // data is [{id:..., text:...}, ...]
                        return { results: data || [] };
                    },
                    cache: true
                }
            });
        }
        initProductSearch($('#ms_export_product'));
        initProductSearch($('#ms_import_product'));
    });
    </script>
    <?php
}}
/*-----------------------------------------------------------------------------
 * Custom AJAX: search Multiple Selection products by title or SKU
 *---------------------------------------------------------------------------*/
add_action('wp_ajax_ms_ie_search_products', function(){
    if ( ! current_user_can('manage_woocommerce') ) {
        wp_send_json_error('forbidden', 403);
    }
    check_ajax_referer('ms_ie_search_products', 'security');

    $term = isset($_GET['term']) ? wc_clean( wp_unslash( $_GET['term'] ) ) : '';
    $results = array();
    $ids     = array();

    global $wpdb;

    // 1) Find by SKU match
    if ( $term ) {
        $like = '%' . $wpdb->esc_like( $term ) . '%';
        $sku_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT pm.post_id
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                 WHERE pm.meta_key = '_sku'
                   AND pm.meta_value LIKE %s
                   AND tt.taxonomy = 'product_type'
                   AND t.slug = 'multiple_selection'
                 LIMIT 50",
                 $like
            )
        );
        if ( $sku_ids ) $ids = array_merge( $ids, $sku_ids );
    }

    // 2) Find by title
    $args = array(
        'post_type'      => 'product',
        'post_status'    => array( 'publish', 'draft', 'private' ),
        'posts_per_page' => 50,
        's'              => $term,
        'tax_query'      => array(
            array(
                'taxonomy' => 'product_type',
                'field'    => 'slug',
                'terms'    => array( 'multiple_selection' ),
            )
        ),
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'suppress_filters' => true,
    );
    $q = new WP_Query( $args );
    if ( $q->posts ) $ids = array_merge( $ids, $q->posts );

    // Unique IDs and format labels
    $ids = array_values( array_unique( array_map( 'absint', $ids ) ) );

    foreach ( $ids as $pid ) {
        $product = wc_get_product( $pid );
        if ( ! $product || 'multiple_selection' !== $product->get_type() ) {
            continue;
        }
        $title = get_the_title( $pid );
        $sku   = $product->get_sku();
        $label = $title . ( $sku ? " ($sku)" : '' ) . " [#$pid]";
        $results[] = array( 'id' => $pid, 'text' => $label );
    }

    wp_send_json( $results );
});

/*-----------------------------------------------------------------------------
 * Sample CSV download handler
 *---------------------------------------------------------------------------*/
add_action('admin_post_ms_ms_sample_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) {
        wp_die('Forbidden');
    }
    check_admin_referer('ms_ms_ie_sample');

    $csv = implode("\n", ms_ie_sample_lines()) . "\n";

    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=wmsp-sample.csv');
    echo $csv;
    exit;
});

/*-----------------------------------------------------------------------------
 * Helpers for CSV parsing + taxonomy/terms
 *---------------------------------------------------------------------------*/
if ( ! function_exists('ms_ie_is_yes') ) {
function ms_ie_is_yes( $v ) {
    return in_array( strtolower( trim( (string) $v ) ), array('y','yes','true','1'), true );
}}
if ( ! function_exists('ms_ie_f') ) {
function ms_ie_f( $v ) { return is_string($v) ? trim( wp_unslash($v) ) : ''; }
}

/**
 * Find or create attribute taxonomy by label or slug (case-insensitive).
 * Returns taxonomy name like 'pa_e-juice-flavor'.
 */
if ( ! function_exists('ms_ie_get_or_create_attribute_taxonomy') ) {
function ms_ie_get_or_create_attribute_taxonomy( $label_or_slug ) {
    if ( ! function_exists('wc_get_attribute_taxonomies') ) return '';
    $target = strtolower( sanitize_text_field( $label_or_slug ) );

    foreach ( wc_get_attribute_taxonomies() as $t ) {
        if ( strtolower($t->attribute_label) === $target || strtolower($t->attribute_name) === sanitize_title($target) ) {
            return wc_attribute_taxonomy_name( $t->attribute_name ); // 'pa_xxx'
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
            wc_register_attribute_taxonomies(); // usable immediately
        }
        return wc_attribute_taxonomy_name( $attr_name );
    }
    return '';
}}
/**
 * Find (case-insensitive) or create a term in a given taxonomy; return slug.
 */
if ( ! function_exists('ms_ie_get_or_create_term_slug') ) {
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
}}
/**
 * Build redirect back to our submenu
 */
if ( ! function_exists('ms_ie_redirect_url') ) {
function ms_ie_redirect_url( $args = array() ) {
    $base = admin_url('admin.php?page=wms-import-export');
    return add_query_arg( $args, $base );
}}
/*-----------------------------------------------------------------------------
 * EXPORT handler (guarded to multiple_selection type)
 *---------------------------------------------------------------------------*/
add_action( 'admin_post_ms_ms_export_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_export');

    $product_id = absint( $_REQUEST['product_id'] ?? 0 );
    if ( ! $product_id ) {
        wp_safe_redirect( ms_ie_redirect_url( array('msie_error' => 'missing_product') ) );
        exit;
    }

    $product = wc_get_product( $product_id );
    if ( ! $product || 'multiple_selection' !== $product->get_type() ) {
        // block export for any non-WMSP product type
        wp_safe_redirect( ms_ie_redirect_url( array('msie_error' => 'not_ms_type') ) );
        exit;
    }

    $taxonomy   = get_post_meta( $product_id, '_custom_flavor_taxonomy', true );
    $quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
    $flavors    = get_post_meta( $product_id, '_custom_flavor_data', true );
    $split_mode = ( 'yes' === get_post_meta( $product_id, '_split_flavor_enabled', true ) ) ? 'yes' : 'no';

    if ( ! is_array($quantities) ) $quantities = array();
    if ( ! is_array($flavors) )    $flavors    = array();

    // Resolve human label for taxonomy (for SETTINGS row)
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

    // QUANTITY rows: Title, Display Flavor (pieces), Qty/Flavor (hold_qty), Price
    foreach ( $quantities as $q ) {
        fputcsv($out, array(
            'QUANTITY',
            $q['title'] ?? '',
            $q['pieces'] ?? '',
            $q['hold_qty'] ?? '',
            $q['price'] ?? '',
        ));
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
        fputcsv($out, array(
            'FLAVOR',
            $name,
            $f['sku'] ?? '',
            isset($f['stock']) ? $f['stock'] : '',
            ( ($f['buy_back_order'] ?? 'no') === 'yes' ? 'yes' : 'no' )
        ));
    }

    fclose($out);
    exit;
});

/*-----------------------------------------------------------------------------
 * IMPORT handler (auto-sets product type to multiple_selection)
 *---------------------------------------------------------------------------*/
add_action( 'admin_post_ms_ms_import_csv', function () {
    if ( ! current_user_can('manage_woocommerce') ) wp_die('Forbidden');
    check_admin_referer('ms_ms_ie_import');

    $product_id = absint( $_POST['product_id'] ?? 0 );
    if ( ! $product_id ) {
        wp_safe_redirect( ms_ie_redirect_url( array('msie_error' => 'missing_product') ) );
        exit;
    }

    if ( empty($_FILES['ms_csv_file']['tmp_name']) ) {
        wp_safe_redirect( ms_ie_redirect_url( array('msie_error' => 'no_file') ) );
        exit;
    }

    $handled = wp_handle_upload( $_FILES['ms_csv_file'], array('test_form'=>false) );
    if ( isset($handled['error']) ) {
        wp_safe_redirect( ms_ie_redirect_url( array('msie_error' => rawurlencode($handled['error'])) ) );
        exit;
    }

    $fp = fopen( $handled['file'], 'r' );
    if ( ! $fp ) {
        wp_safe_redirect( ms_ie_redirect_url( array('msie_error' => 'open_file') ) );
        exit;
    }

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
        // default fallback if SETTINGS row omitted
        $taxonomy = ms_ie_get_or_create_attribute_taxonomy('Flavors');
    }

    // Ensure the product is the correct type for this plugin
    wp_set_object_terms( $product_id, 'multiple_selection', 'product_type', false );

    // Ensure terms exist (case-insensitive), swap __name→slug
    foreach ( $flavors as $i => $f ) {
        $name = $f['__name'];
        if ( $name === '' ) continue;
        $slug = ms_ie_get_or_create_term_slug( $taxonomy, $name );
        $flavors[$i]['flavor'] = $slug;
        unset($flavors[$i]['__name']);
    }

    // Save metas
    update_post_meta( $product_id, '_custom_flavor_taxonomy', $taxonomy );
    update_post_meta( $product_id, '_custom_quantity_data', $quantities );
    update_post_meta( $product_id, '_custom_flavor_data', $flavors );

    if ( 'yes' === $split ) update_post_meta( $product_id, '_split_flavor_enabled', 'yes' );
    else                    delete_post_meta( $product_id, '_split_flavor_enabled' );

    // Sync product terms so archives/filters work
    $slugs = array_values( array_unique( array_filter( array_map( function($f){ return $f['flavor'] ?? ''; }, $flavors ) ) ) );
    if ( $slugs ) {
        wp_set_object_terms( $product_id, $slugs, $taxonomy, false );
    }

    wp_safe_redirect( ms_ie_redirect_url( array('msie'=>'1') ) );
    exit;
});
