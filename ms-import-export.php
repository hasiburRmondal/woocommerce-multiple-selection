<?php
// ms-import-export.php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Helpers
 */

// Case-insensitive “truthy yes”
function ms_ie_is_yes( $v ) {
    $v = is_string($v) ? trim($v) : $v;
    return in_array( strtolower( (string) $v ), array('y','yes','true','1'), true );
}

// Trim/normalize a CSV field
function ms_ie_f( $v ) {
    return is_string($v) ? trim( wp_unslash( $v ) ) : '';
}

/**
 * Find or create attribute taxonomy by label or slug (case-insensitive).
 * Returns taxonomy name like 'pa_e-juice-flavor'.
 */
function ms_ie_get_or_create_attribute_taxonomy( $label_or_slug ) {
    if ( ! function_exists('wc_get_attribute_taxonomies') ) return '';

    $target = strtolower( sanitize_text_field( $label_or_slug ) );

    // 1) See if it already exists (match by name or slug, case-insensitive)
    $taxes = wc_get_attribute_taxonomies();
    foreach ( (array) $taxes as $t ) {
        $name_l = strtolower( (string) $t->attribute_label );
        $slug_l = strtolower( (string) $t->attribute_name ); // raw (without 'pa_')
        if ( $name_l === $target || $slug_l === sanitize_title( $target ) ) {
            return wc_attribute_taxonomy_name( $t->attribute_name ); // 'pa_xxx'
        }
    }

    // 2) Create attribute taxonomy
    $attr_name = sanitize_title( $target ); // without 'pa_'
    $args = array(
        'name'         => $label_or_slug,           // human label
        'slug'         => $attr_name,               // machine name (no 'pa_')
        'type'         => 'select',
        'order_by'     => 'menu_order',
        'has_archives' => true,
    );

    if ( function_exists('wc_create_attribute') ) {
        $id = wc_create_attribute( $args );
        if ( is_wp_error( $id ) ) {
            // if exists under different case, try to resolve
            $id = wc_attribute_taxonomy_id_by_name( $attr_name );
            if ( ! $id ) return '';
        }
        // Make sure WC registers it for this request.
        if ( function_exists('wc_register_attribute_taxonomies') ) {
            wc_register_attribute_taxonomies();
        }
        return wc_attribute_taxonomy_name( $attr_name ); // 'pa_xxx'
    }
    return '';
}

/**
 * Find (case-insensitive) or create a term in a given taxonomy; return slug.
 */
function ms_ie_get_or_create_term_slug( $taxonomy, $term_name ) {
    $needle = strtolower( $term_name );

    $terms = get_terms( array(
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'fields'     => 'all',
    ) );

    foreach ( (array) $terms as $t ) {
        if ( strtolower( $t->name ) === $needle || strtolower( $t->slug ) === sanitize_title( $needle ) ) {
            return $t->slug;
        }
    }

    $result = wp_insert_term( $term_name, $taxonomy, array( 'slug' => sanitize_title( $term_name ) ) );
    if ( is_wp_error( $result ) ) {
        // If collision happens, return sanitized slug anyway
        return sanitize_title( $term_name );
    }
    return get_term_field( 'slug', $result['term_id'], $taxonomy );
}

/**
 * EXPORT handler
 */
add_action( 'admin_post_ms_ms_export_csv', function() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( __( 'Forbidden', 'woocommerce' ) );
    $nonce = isset($_POST['ms_ie_nonce']) ? $_POST['ms_ie_nonce'] : ( $_GET['ms_ie_nonce'] ?? '' );
    if ( ! wp_verify_nonce( $nonce, 'ms_import_export_csv' ) ) wp_die( __( 'Bad nonce', 'woocommerce' ) );

    $product_id = absint( $_REQUEST['product_id'] ?? 0 );
    if ( ! $product_id ) wp_die( __( 'Missing product', 'woocommerce' ) );

    $taxonomy     = get_post_meta( $product_id, '_custom_flavor_taxonomy', true );
    $quantities   = get_post_meta( $product_id, '_custom_quantity_data', true );
    $flavors      = get_post_meta( $product_id, '_custom_flavor_data', true );
    $split_mode   = ( 'yes' === get_post_meta( $product_id, '_split_flavor_enabled', true ) ) ? 'yes' : 'no';

    if ( ! is_array( $quantities ) ) $quantities = array();
    if ( ! is_array( $flavors ) )    $flavors    = array();

    // Resolve a human label for the taxonomy
    $tax_label = $taxonomy;
    if ( $taxonomy && function_exists('wc_get_attribute_taxonomies') ) {
        $raw = str_replace('pa_', '', $taxonomy);
        foreach ( wc_get_attribute_taxonomies() as $t ) {
            if ( strtolower( $t->attribute_name ) === strtolower( $raw ) ) {
                $tax_label = $t->attribute_label;
                break;
            }
        }
    }

    $filename = 'wms-product-' . $product_id . '-config-' . date('Ymd-His') . '.csv';

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=' . $filename );
    $out = fopen( 'php://output', 'w' );

    // SETTINGS
    fputcsv( $out, array( 'SETTINGS', $tax_label ?: $taxonomy, $split_mode, '', '' ) );

    // QUANTITY rows
    foreach ( $quantities as $q ) {
        fputcsv( $out, array(
            'QUANTITY',
            $q['title'] ?? '',
            $q['pieces'] ?? '',
            $q['hold_qty'] ?? '',
            $q['price'] ?? '',
        ) );
    }

    // FLAVOR rows (use term name if possible)
    $term_names = array();
    if ( $taxonomy ) {
        $terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
        foreach ( (array) $terms as $t ) $term_names[ $t->slug ] = $t->name;
    }

    foreach ( $flavors as $f ) {
        $slug = $f['flavor'] ?? '';
        $name = $term_names[ $slug ] ?? $slug;
        fputcsv( $out, array(
            'FLAVOR',
            $name,
            $f['sku'] ?? '',
            isset($f['stock']) ? $f['stock'] : '',
            ( ( $f['buy_back_order'] ?? 'no' ) === 'yes' ? 'yes' : 'no' ),
        ) );
    }

    fclose( $out );
    exit;
} );

/**
 * IMPORT handler
 */
add_action( 'admin_post_ms_ms_import_csv', function() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( __( 'Forbidden', 'woocommerce' ) );
    if ( ! wp_verify_nonce( $_POST['ms_ie_nonce'] ?? '', 'ms_import_export_csv' ) ) wp_die( __( 'Bad nonce', 'woocommerce' ) );

    $product_id = absint( $_POST['product_id'] ?? 0 );
    if ( ! $product_id ) wp_die( __( 'Missing product', 'woocommerce' ) );

    if ( empty($_FILES['ms_csv_file']['tmp_name']) ) wp_die( __( 'No file uploaded', 'woocommerce' ) );

    $file = $_FILES['ms_csv_file'];
    $handled = wp_handle_upload( $file, array( 'test_form' => false ) );
    if ( isset($handled['error']) ) wp_die( esc_html( $handled['error'] ) );

    $path = $handled['file'];
    $handle = fopen( $path, 'r' );
    if ( ! $handle ) wp_die( __( 'Cannot open uploaded file', 'woocommerce' ) );

    $quantities = array();
    $flavors    = array();
    $split      = 'no';
    $taxonomy   = ''; // target taxonomy (pa_xxx)
    $tax_label  = '';

    while ( ( $row = fgetcsv( $handle ) ) !== false ) {
        if ( count($row) === 0 ) continue;
        $type = strtolower( ms_ie_f( $row[0] ?? '' ) );
        if ( ! $type ) continue;

        if ( 'settings' === $type ) {
            $tax_label_or_slug = ms_ie_f( $row[1] ?? '' );
            $split             = ms_ie_is_yes( $row[2] ?? '' ) ? 'yes' : 'no';
            if ( $tax_label_or_slug ) {
                $taxonomy = ms_ie_get_or_create_attribute_taxonomy( $tax_label_or_slug );
                $tax_label = $tax_label_or_slug;
            }
        }
        elseif ( 'quantity' === $type ) {
            $quantities[] = array(
                'title'    => ms_ie_f( $row[1] ?? '' ),
                'pieces'   => (int) ms_ie_f( $row[2] ?? '' ),
                'hold_qty' => (int) ms_ie_f( $row[3] ?? '' ),
                'price'    => (float) ms_ie_f( $row[4] ?? '' ),
            );
        }
        elseif ( 'flavor' === $type ) {
            $name  = ms_ie_f( $row[1] ?? '' );
            $sku   = ms_ie_f( $row[2] ?? '' );
            $stock = (int) ms_ie_f( $row[3] ?? '' );
            $bbo   = ms_ie_is_yes( $row[4] ?? '' ) ? 'yes' : 'no';

            $flavors[] = array(
                '__name'        => $name, // temp, resolve to slug later
                'sku'           => $sku,
                'stock'         => $stock,
                'buy_back_order'=> $bbo,
            );
        }
    }
    fclose( $handle );

    // Safety: must have taxonomy, at least one quantity & one flavor.
    if ( ! $taxonomy ) {
        // Try default if omitted
        $taxonomy = ms_ie_get_or_create_attribute_taxonomy( 'Flavors' );
    }

    // Resolve/ensure terms, replace __name with slug
    foreach ( $flavors as $i => $f ) {
        $term_name = $f['__name'];
        if ( ! $term_name ) continue;
        $slug = ms_ie_get_or_create_term_slug( $taxonomy, $term_name );
        $flavors[$i]['flavor'] = $slug;
        unset( $flavors[$i]['__name'] );
    }

    // Save metas
    update_post_meta( $product_id, '_custom_flavor_taxonomy', $taxonomy );
    update_post_meta( $product_id, '_custom_quantity_data', $quantities );
    update_post_meta( $product_id, '_custom_flavor_data', $flavors );

    if ( 'yes' === $split ) {
        update_post_meta( $product_id, '_split_flavor_enabled', 'yes' );
    } else {
        delete_post_meta( $product_id, '_split_flavor_enabled' );
    }

    // Sync terms to product (so filters/archives work)
    $slugs = array();
    foreach ( $flavors as $f ) {
        if ( ! empty( $f['flavor'] ) ) $slugs[] = $f['flavor'];
    }
    $slugs = array_values( array_unique( array_filter( $slugs ) ) );
    if ( $slugs ) {
        wp_set_object_terms( $product_id, $slugs, $taxonomy, false );
    }

    // Done -> back to product edit with success notice
    $redirect = add_query_arg( array(
        'post'   => $product_id,
        'action' => 'edit',
        'msie'   => '1',
    ), admin_url('post.php') );

    wp_safe_redirect( $redirect );
    exit;
} );
