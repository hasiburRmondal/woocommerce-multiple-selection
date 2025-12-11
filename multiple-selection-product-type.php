<?php
/**
 * Plugin Name: WooCommerce Multiple Selection Product Type (Dynamic Attribute)
 * Description: Adds a custom product type with repeatable quantity and dynamic attribute (flavor/option) selection, per-flavor stock/backorder logic, and "Notify Me" workflow.
 * Version: 2.16.2
 * Author: TechiEvolve
 * Author URI: https://techievolve.com/
 * Text Domain: woocommerce-multiple-selection
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package WooCommerce_Multiple_Selection
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ---------------------------------------------------------------------
 * Constants & Bootstrap
 * ---------------------------------------------------------------------
 */
define( 'MS_WC_MULTI_SELECTION_VERSION', '2.16.2' );
define( 'MS_WC_MULTI_SELECTION_FILE', __FILE__ );
define( 'MS_WC_MULTI_SELECTION_DIR', plugin_dir_path( __FILE__ ) );
define( 'MS_WC_MULTI_SELECTION_URL', plugin_dir_url( __FILE__ ) );
// 'signed' (Pattern A) or 'token' (Pattern B)
if (!defined('MS_CART_RESTORE_MODE')) {
    define('MS_CART_RESTORE_MODE', 'token'); // default to robust tokenized restore
}

// 'checkout' = show a notice at Cart/Checkout, 'internal' = no notice (default)
if (!defined('MS_BUY_BACK_NOTICE_MODE')) {
    define('MS_BUY_BACK_NOTICE_MODE', 'checkout'); // 'checkout' or 'internal'
}

function ms_is_ms_product($pid){ $p = wc_get_product($pid); return $p && $p->get_type()==='multiple_selection'; }

function ms_restore_add_line($line){
    $pid = absint($line['product_id'] ?? 0);
    $qty = max(1, (int)($line['quantity'] ?? 1));
    $sel = $line['custom_selection_data'] ?? null;

    if (!$pid || !wc_get_product($pid)) return false;

    if (ms_is_ms_product($pid)) {
        if (!is_array($sel) || !isset($sel['key'], $sel['flavors'])) return false;
        WC()->cart->add_to_cart($pid, $qty, 0, [], [
            'custom_selection_data' => $sel,
            'unique_key'            => md5(wp_json_encode($sel)),
        ]);
        return true;
    }
    WC()->cart->add_to_cart($pid, $qty);
    return true;
}


/**
 * Load textdomain
 */
add_action( 'init', function() {
	load_plugin_textdomain( 'woocommerce-multiple-selection', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

/**
 * WooCommerce dependency check
 */
function ms_wc_is_active() {
	return class_exists( 'WooCommerce' );
}

add_action('admin_notices', function () {
    if ( ! current_user_can('manage_woocommerce') ) return;

    if ( ! ms_wc_is_active() ) {
        echo '<div class="notice notice-error"><p><strong>WooCommerce Multiple Selection Product Type</strong> requires WooCommerce to be active.</p></div>';
    }

    if ( isset($_GET['msie']) && '1' === $_GET['msie'] ) {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ( $screen && 'product' === $screen->post_type && in_array($screen->base, array('post','post-new'), true) ) {
            echo '<div class="notice notice-success is-dismissible"><p>WMSP CSV imported successfully.</p></div>';
        }
    }
});


/**
 * ---------------------------------------------------------------------
 * Activation: DB table (notify) + rewrite flush
 * ---------------------------------------------------------------------
 */
register_activation_hook( __FILE__, 'ms_create_notify_table' );
register_activation_hook( __FILE__, function() {
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function() {
	flush_rewrite_rules();
} );

// Row action link: Settings
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('admin.php?page=ms-multi-selection');
    $settings_link = '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'woocommerce-multiple-selection') . '</a>';
    array_unshift($links, $settings_link); // put before "Deactivate"
    return $links;
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('admin.php?page=wms-licence');
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('WMS Licence', 'woocommerce-multiple-selection') . '</a>');
    return $links;
});


// Row meta links (under the description)
add_filter('plugin_row_meta', function ($links, $file) {
    if ($file === plugin_basename(__FILE__)) {
        $links[] = '<a href="https://techievolve.com/" target="_blank" rel="noopener">' . esc_html__('Support', 'woocommerce-multiple-selection') . '</a>';
        $links[] = '<a href="https://techievolve.com/" target="_blank" rel="noopener">' . esc_html__('Docs', 'woocommerce-multiple-selection') . '</a>';
    }
    return $links;
}, 10, 2);

/**
 * ---------------------------------------------------------------------
 * GitHub: Helper to fetch the token
 * ---------------------------------------------------------------------
 */
function ms_get_github_token() {
    // filter → env → constant → option
    $t = apply_filters('ms_github_token', null);
    if ($t) return $t;
    $t = getenv('MS_GITHUB_TOKEN');
    if ($t) return $t;
    if (defined('MS_GITHUB_TOKEN') && MS_GITHUB_TOKEN) return MS_GITHUB_TOKEN;
    $t = get_option('ms_github_token');
    return $t ?: null;
}


/**
 * ---------------------------------------------------------------------
 * GitHub Auto Updates via Plugin Update Checker ---
 * ---------------------------------------------------------------------
 */
// Safe GitHub updater: admin-only, token optional.
/**
 * GitHub Auto Updates with Better Error Handling
 */
/**
 * ---------------------------------------------------------------------
 * GitHub Auto Updates (FIXED - No More 401 Errors)
 * ---------------------------------------------------------------------
 */

// Only initialize update checker if we have a valid token
add_action('plugins_loaded', function () {
  if (!is_admin()) return;

  // Get token first
  $github_token = ms_get_github_token();
  
  // If no token, don't even try to check for updates
  if (empty($github_token)) {
    return; // STOP HERE - prevents 401 errors
  }

  // Check if update checker library exists
  $update_checker_path = __DIR__ . '/inc/ms-plugin-update-checker/plugin-update-checker.php';
  if (!file_exists($update_checker_path)) {
    return;
  }

  if (!class_exists('\YahnisElsts\PluginUpdateChecker\v5\PucFactory')) {
    require_once $update_checker_path;
  }

  try {
    $checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
      'https://github.com/hasiburRmondal/woocommerce-multiple-selection',
      __FILE__,
      'multiple-selection-product-type'
    );

    $checker->setBranch('main');

    if ($api = $checker->getVcsApi()) {
      $api->enableReleaseAssets();
      $api->setAuthentication($github_token);
    }

    // Suppress error notices completely
    add_filter('puc_request_info_result-multiple-selection-product-type', function($result) {
      if (is_wp_error($result)) {
        return null; // Return null instead of error
      }
      return $result;
    }, 10, 2);

  } catch (Exception $e) {
    // Silently catch errors
  }
}, 999);

// Show info notice only on WMSP pages (not everywhere)
add_action('admin_notices', function () {
    $screen = get_current_screen();
    
    // Only show on WMSP settings pages
    if (!$screen || !in_array($screen->id, ['toplevel_page_wmsp-type', 'wmsp-type_page_wms-licence'])) {
        return;
    }

    if (!current_user_can('manage_options')) return;
    if (ms_get_github_token()) return;

    $url = admin_url('admin.php?page=wms-licence');
    echo '<div class="notice notice-info is-dismissible"><p>'
        . '<strong>WMSP:</strong> '
        . 'Automatic updates disabled. '
        . '<a href="' . esc_url($url) . '" class="button button-small">Add GitHub Token</a>'
        . '</p></div>';
});


/**
 * ---------------------------------------------------------------------
 * Admin Menu: WMSP Type (top-level) + WMS Licence (submenu)
 * ---------------------------------------------------------------------
 */
add_action('admin_menu', function () {
    // Top-level menu
    add_menu_page(
        __('WMSP Type', 'woocommerce-multiple-selection'),   // Page title
        __('WMSP Type', 'woocommerce-multiple-selection'),   // Menu title
        'manage_options',                                     // Capability
        'wmsp-type',                                          // Menu slug
        'ms_wmsp_type_page_screen',                           // Callback
        'dashicons-products',                                 // Icon
        56                                                    // Position (near WooCommerce)
    );
});

// Submenu: WMS Licence
function register_wms_licence() {
    add_submenu_page(
        'wmsp-type',
        __('WMS Licence', 'woocommerce-multiple-selection'),
        __('WMS Licence', 'woocommerce-multiple-selection'),
        'manage_options',
        'wms-licence',
        'ms_wms_licence_page_screen'
    );
}
add_action('admin_menu', 'register_wms_licence', 13); // later

// Optional: main page screen (can be a simple intro or redirect to Licence)
if (!function_exists('ms_wmsp_type_page_screen')) {
function ms_wmsp_type_page_screen() {
    if (!current_user_can('manage_options')) return;
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WMSP Type', 'woocommerce-multiple-selection'); ?></h1>
        <p><?php esc_html_e('Welcome to WMSP Type. Use the submenu “WMS Licence” to configure update access.', 'woocommerce-multiple-selection'); ?></p>
        <p><a class="button button-primary" href="<?php echo esc_url( admin_url('admin.php?page=wms-licence') ); ?>">
            <?php esc_html_e('Go to WMS Licence', 'woocommerce-multiple-selection'); ?>
        </a></p>
    </div>
    <?php
}}
 
// Submenu screen: WMS Licence (token form)
if (!function_exists('ms_wms_licence_page_screen')) {
function ms_wms_licence_page_screen() {
    if (!current_user_can('manage_options')) return;

    if (isset($_POST['ms_nonce']) && wp_verify_nonce($_POST['ms_nonce'], 'ms_save_token')) {
        $token = isset($_POST['ms_github_token']) ? trim(sanitize_text_field($_POST['ms_github_token'])) : '';
        update_option('ms_github_token', $token);
        echo '<div class="updated"><p>' . esc_html__('Token saved.', 'woocommerce-multiple-selection') . '</p></div>';
        // Force WP to re-check updates right away
        delete_site_transient('update_plugins');
    }

    $current = get_option('ms_github_token', '');
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WMS Licence', 'woocommerce-multiple-selection'); ?></h1>
        <p><?php esc_html_e('Enter a read-only GitHub token with repository read access for private updates.', 'woocommerce-multiple-selection'); ?></p>
        <form method="post">
            <?php wp_nonce_field('ms_save_token', 'ms_nonce'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="ms_github_token"><?php esc_html_e('GitHub Token', 'woocommerce-multiple-selection'); ?></label></th>
                    <td>
                        <input type="password" id="ms_github_token" name="ms_github_token"
                               value="<?php echo esc_attr($current); ?>" class="regular-text" autocomplete="off">
                        <p class="description">
                            <?php esc_html_e('Use a fine-grained personal access token with read-only access to the repo. Leave blank to remove.', 'woocommerce-multiple-selection'); ?>
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save Token', 'woocommerce-multiple-selection')); ?>
        </form>
    </div>
    <?php
}}



/**
 * ---------------------------------------------------------------------
 * Utility: Get selected taxonomy
 * ---------------------------------------------------------------------
 */
function ms_get_flavor_taxonomy( $product_id ) {
	$tax = get_post_meta( $product_id, '_custom_flavor_taxonomy', true );
	return $tax ? $tax : 'pa_flavors';
}

/**
 * ---------------------------------------------------------------------
 * Global Flavor Stock Check Helpers
 * ---------------------------------------------------------------------
 */
function ms_get_cart_flavor_requirements() {
	$flavor_needs = array();
	if ( ! WC()->cart ) {
		return $flavor_needs;
	}

	foreach ( WC()->cart->get_cart() as $cart_item ) {
		if ( isset( $cart_item['custom_selection_data'] ) ) {
			$product_id = $cart_item['product_id'];
			$custom_data = $cart_item['custom_selection_data'];
			$quantities  = get_post_meta( $product_id, '_custom_quantity_data', true );
			if ( ! is_array( $quantities ) ) {
				$quantities = array();
			}
			$hold_qty = 1;
			if ( isset( $custom_data['key'], $quantities[ $custom_data['key'] ] ) ) {
				$hold_qty = intval( $quantities[ $custom_data['key'] ]['hold_qty'] );
			}
			$flavor_counts = array_count_values( $custom_data['flavors'] ?? array() );
			foreach ( $flavor_counts as $slug => $count ) {
				$needed = $count * $hold_qty * $cart_item['quantity'];
				if ( ! isset( $flavor_needs[ $product_id ] ) ) {
					$flavor_needs[ $product_id ] = array();
				}
				if ( ! isset( $flavor_needs[ $product_id ][ $slug ] ) ) {
					$flavor_needs[ $product_id ][ $slug ] = 0;
				}
				$flavor_needs[ $product_id ][ $slug ] += $needed;
			}
		}
	}
	return $flavor_needs;
}

// ===== Helper: get custom base label ("Flavor" / "Variant" / etc.) =====
// Base label for flavor UI ("Flavor" by default; becomes custom if enabled)
if ( ! function_exists('ms_get_flavor_label_base') ) {
    function ms_get_flavor_label_base( $product_id ) {
        $enabled = get_post_meta($product_id, '_ms_flavor_label_enable', true) === 'yes';
        $text    = $enabled ? trim((string) get_post_meta($product_id, '_ms_flavor_label_text', true)) : '';
        $base    = $text !== '' ? $text : __('Flavor','woocommerce');
        return rtrim($base, ':'); // keep it clean, no trailing colon
    }
}



/**
 * Validate global flavor stock across the cart.
 *
 * @param bool $return_error If true, return first error string instead of adding notices.
 * @return true|string
 */
function ms_validate_global_flavor_stock( $return_error = false ) {
	$flavor_needs = ms_get_cart_flavor_requirements();

	foreach ( $flavor_needs as $product_id => $needs ) {
		$taxonomy = ms_get_flavor_taxonomy( $product_id );

		// Load flavor data (stock + buy_back_order).
		$flavor_data = get_post_meta( $product_id, '_custom_flavor_data', true );
		if ( ! is_array( $flavor_data ) ) {
			$flavor_data = array();
		}
		$flavor_map = array();
		foreach ( $flavor_data as $f ) {
			$key                    = $f['flavor'];
			$flavor_map[ $key ]     = array(
				'stock'          => intval( $f['stock'] ?? 0 ),
				'buy_back_order' => $f['buy_back_order'] ?? 'no',
			);
		}

		foreach ( $needs as $slug => $need ) {
			$flavor_info = $flavor_map[ $slug ] ?? array( 'stock' => 0, 'buy_back_order' => 'no' );

			// Skip if Buy Back Order is enabled.
			if ( 'yes' === $flavor_info['buy_back_order'] ) {
				continue;
			}

			$available = intval( $flavor_info['stock'] );
			if ( $available < $need ) {
				$term        = get_term_by( 'slug', $slug, $taxonomy );
				$flavor_name = $term ? $term->name : $slug;
				$msg         = sprintf( __( 'Flavor "%s" only has %d in stock. Required: %d.', 'woocommerce' ), esc_html( $flavor_name ), intval( $available ), intval( $need ) );
				if ( $return_error ) {
					return $msg;
				}
				wc_add_notice( $msg, 'error' );
			}
		}
	}
	return true;
}

/**
 * ---------------------------------------------------------------------
 * Register custom product type
 * ---------------------------------------------------------------------
 */
add_filter( 'product_type_selector', function( $types ) {
	$types['multiple_selection'] = __( 'Multiple Selection', 'woocommerce' );
	return $types;
} );

add_action( 'init', function() {
	if ( ! class_exists( 'WC_Product_Multiple_Selection' ) ) {
		class WC_Product_Multiple_Selection extends WC_Product_Simple {
			public function get_type() { return 'multiple_selection'; }
			public function is_purchasable() { return true; }
			public function is_in_stock() { return true; }
		}
	}
} );

add_filter( 'woocommerce_product_class', function( $classname, $product_type, $product_id ) {
	if ( 'multiple_selection' === $product_type ) {
		return 'WC_Product_Multiple_Selection';
	}
	return $classname;
}, 10, 3 );

/**
 * ---------------------------------------------------------------------
 * Admin Product Data: Custom Variations Panel
 * ---------------------------------------------------------------------
 */
add_filter( 'woocommerce_product_data_tabs', function( $tabs ) {
	$tabs['custom_variations'] = array(
		'label'    => __( 'Custom Variations', 'woocommerce' ),
		'target'   => 'custom_variations_data',
		'class'    => array( 'show_if_multiple_selection' ),
		'priority' => 21,
	);
	return $tabs;
} );

add_action('woocommerce_product_data_panels', function () {
    global $post;

    // ---- Safe context
    $product_id = $post ? (int) $post->ID : 0;
    $product    = $product_id ? wc_get_product($product_id) : null;
    $is_ms      = ($product && $product->get_type() === 'multiple_selection');

    // Always render the container so the tab exists
    echo '<div id="custom_variations_data" class="panel woocommerce_options_panel"><div class="options_group">';

    // If NOT Multiple Selection → print only a tiny note and bail (no JS)
    if ( ! $is_ms ) {
        echo '<p class="description">'
           . esc_html__('Switch product type to “Multiple Selection” and click Update. Reload the page to configure options.', 'woocommerce')
           . '</p></div></div>';
        return;
    }

    // ---- From here on we know it's a Multiple Selection product
    $taxonomies       = wc_get_attribute_taxonomies();
    $selected         = get_post_meta($product_id, '_custom_flavor_taxonomy', true);
    $taxonomy         = $selected ?: 'pa_flavors';

    // get_terms only if taxonomy exists
    $flavors = ( $taxonomy && taxonomy_exists($taxonomy) )
        ? get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false])
        : [];

    if ( is_wp_error($flavors) ) { $flavors = []; }

    $saved_quantities = get_post_meta($product_id, '_custom_quantity_data', true);
    if (!is_array($saved_quantities)) $saved_quantities = [];

    $saved_flavors = get_post_meta($product_id, '_custom_flavor_data', true);
    if (!is_array($saved_flavors)) $saved_flavors = [];

    $admin_terms_nonce = wp_create_nonce('ms_admin_terms_nonce');

    // build options once for JS
    $flavor_options = [];
    foreach ($flavors as $t) {
        if ($t && ! is_wp_error($t)) {
            $flavor_options[] = ['value' => $t->slug, 'name' => $t->name];
        }
    }

    $label_enabled = get_post_meta($product_id, '_ms_flavor_label_enable', true) === 'yes';
    $label_text    = get_post_meta($product_id, '_ms_flavor_label_text', true);
    ?>

    <p class="form-field custom_flavor_taxonomy_field show_if_multiple_selection">
        <label for="custom_flavor_taxonomy"><?php esc_html_e('Variant Attribute', 'woocommerce'); ?></label>
        <select id="custom_flavor_taxonomy" name="custom_flavor_taxonomy" style="min-width:180px;">
            <option value=""><?php esc_html_e('Select an attribute taxonomy', 'woocommerce'); ?></option>
            <?php foreach ($taxonomies as $tax) : ?>
                <option value="pa_<?php echo esc_attr($tax->attribute_name); ?>" <?php selected($selected, 'pa_'.$tax->attribute_name); ?>>
                    <?php echo esc_html($tax->attribute_label); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>
    <!-- Custom front-end label control -->
<p class="form-field show_if_multiple_selection">
    <label for="ms_flavor_label_enable">
        <input type="checkbox" id="ms_flavor_label_enable" name="ms_flavor_label_enable" value="yes" <?php checked( $label_enabled, true ); ?> />
        <?php esc_html_e('Use custom label for flavor fields', 'woocommerce'); ?>
    </label>
</p>
<p class="form-field show_if_multiple_selection" id="ms_flavor_label_text_wrap" style="<?php echo $label_enabled ? '' : 'display:none;'; ?>">
    <label for="ms_flavor_label_text"><?php esc_html_e('Custom label text', 'woocommerce'); ?></label>
    <input type="text" id="ms_flavor_label_text" name="ms_flavor_label_text" value="<?php echo esc_attr($label_text); ?>" placeholder="<?php esc_attr_e('e.g. Variant', 'woocommerce'); ?>" style="min-width:260px;" />
</p>

<script>
jQuery(function($){
    const $cb = $('#ms_flavor_label_enable');
    const $wrap = $('#ms_flavor_label_text_wrap');
    $cb.on('change', function(){ $wrap.toggle( this.checked ); });
});
</script>

        <!-- Bulk Quantity Option Section -->
<!-- Bulk Quantity Option Section -->
<table class="widefat" style="margin-bottom: 14px;">
    <tr>
        <th style="width: 100px;"><?php esc_html_e('Bulk Range:', 'woocommerce'); ?></th>
        <td style="width: 80px;">
            <input type="number" id="bulk_qty_range" min="1" value="1" style="width:60px;" placeholder="<?php esc_attr_e('e.g. 4', 'woocommerce'); ?>" />
        </td>
        <th style="width: 100px;"><?php esc_html_e('Base Price:', 'woocommerce'); ?></th>
        <td style="width: 100px;">
            <input type="number" id="bulk_qty_price" step="any" min="0" value="0" style="width:80px;" placeholder="<?php esc_attr_e('e.g. 10.00', 'woocommerce'); ?>" />
        </td>
        <th style="width: 100px;"><?php esc_html_e('Base Title:', 'woocommerce'); ?></th>
        <td style="width: 100px;">
            <input type="text" id="bulk_qty_title" value="pc" style="width:60px;" placeholder="<?php esc_attr_e('e.g. pc', 'woocommerce'); ?>" />
        </td>
        <td style="width: 150px;">
            <button type="button" id="bulk-qty-option-btn" class="button"><?php esc_html_e('Bulk QTY Option', 'woocommerce'); ?></button>
        </td>
    </tr>
</table>

    <p><strong><?php esc_html_e('Quantity Options', 'woocommerce'); ?></strong></p>
    <table id="quantity-repeater" class="widefat">
        <thead>
            <tr>
				<th style="width:28px;">↕</th>
				<th>Title</th>
				<th>Display Variant</th>
				<th>Qty/Variant</th>
				<th>Regular Price</th><th>Price</th>
			    <th>
					<?php
						/* show weight unit in header */
						$wu = get_option('woocommerce_weight_unit','kg');
						printf(esc_html__('Weight (%s)','woocommerce'), esc_html($wu));
					?>
				</th>
				<th>Action</th>
			</tr>
        </thead>
        <tbody>
            <?php foreach ($saved_quantities as $quantity) : ?>
				<tr>
				<td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
				<td><input type="text" class="title" value="<?php echo esc_attr($quantity['title'] ?? ''); ?>" /></td>
				<td><input type="number" class="pieces" value="<?php echo esc_attr($quantity['pieces'] ?? ''); ?>" /></td>
				<td><input type="number" class="hold_qty" value="<?php echo esc_attr($quantity['hold_qty'] ?? ''); ?>" /></td>
				<td><input type="number" step="any" class="regular_price" value="<?php echo esc_attr($quantity['regular_price'] ?? ''); ?>" /></td>
				<td><input type="number" step="any" class="price" value="<?php echo esc_attr($quantity['price'] ?? ''); ?>" /></td>
				<td><input type="number" step="any" class="weight" value="<?php echo esc_attr($quantity['weight'] ?? ''); ?>" /></td>
				<td><button type="button" class="button remove_row"><?php esc_html_e('Remove','woocommerce'); ?></button></td>
				</tr>

            <?php endforeach; ?>
        </tbody>
    </table>
    <button type="button" class="button add_quantity_row"><?php esc_html_e('Add Quantity', 'woocommerce'); ?></button>
    <button type="button" class="button remove_all_quantity_rows"><?php esc_html_e('Remove All', 'woocommerce'); ?></button>

    <p style="margin-top:14px;"><strong><?php esc_html_e('Variant Options', 'woocommerce'); ?></strong></p>
    <div style="display:flex; gap:8px; align-items:center; margin:8px 0 14px;">
        <!-- <button type="button" class="button" id="bulk-add-btn"><?php esc_html_e('Bulk Add', 'woocommerce'); ?></button> -->
        <button type="button" class="button" id="ms-export-attr-terms"><?php esc_html_e('Export', 'woocommerce'); ?></button>
        <button type="button" class="button" id="ms-import-attr-terms"><?php esc_html_e('Import', 'woocommerce'); ?></button>

        <!-- NEW: Bulk stock setter -->
        <button type="button" class="button" id="ms-bulk-stock-open" style="margin-left:10px;">
            <?php esc_html_e('Set Bulk Stock', 'woocommerce'); ?>
        </button>

        <!-- NEW: Bulk Variant Cost setter -->
        <button type="button" class="button" id="ms-bulk-cost-open" style="margin-left:10px;">
        <?php esc_html_e('Set Bulk Cost', 'woocommerce'); ?>
        </button>


        <!-- Auto Generate SKU -->
        <button type="button" class="button regenerate_all_skus"><?php esc_html_e('Regenerate All SKUs', 'woocommerce'); ?></button>
    </div>

    <div id="ms-import-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:100000; align-items:center; justify-content:center;">
        <div style="background:#fff; width:640px; max-width:95vw; padding:18px 18px 14px; border-radius:10px; position:relative;">
            <button type="button" id="ms-import-close" class="button" style="position:absolute; right:10px; top:10px;">×</button>
            <h3 style="margin:0 0 10px;"><?php esc_html_e('Import Flavors to Selected Attribute', 'woocommerce'); ?></h3>
            <p style="margin:6px 0 10px;"><?php esc_html_e('Paste one or more flavor names separated by "|" or new lines. Missing flavors will be created.', 'woocommerce'); ?></p>
            <textarea id="ms-import-textarea" rows="8" style="width:100%;"></textarea>
            <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
                <button type="button" class="button button-primary" id="ms-import-submit"><?php esc_html_e('Import Now', 'woocommerce'); ?></button>
            </div>
        </div>
    </div>

    <!-- Bulk Stock Modal -->
    <div id="ms-bulk-stock-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:100000; align-items:center; justify-content:center;">
        <div style="background:#fff; width:480px; max-width:95vw; padding:18px 18px 14px; border-radius:10px; position:relative;">
            <button type="button" id="ms-bulk-stock-close" class="button" style="position:absolute; right:10px; top:10px;">×</button>
            <h3 style="margin:0 0 10px;"><?php esc_html_e('Set Bulk Stock for All Flavors', 'woocommerce'); ?></h3>
            <p style="margin:6px 0 12px;"><?php esc_html_e('Enter a quantity to apply to every "Stock Qty" field in the Flavor table. Negative values are allowed for back order workflows.', 'woocommerce'); ?></p>

            <div style="display:flex; gap:10px; align-items:center; margin-top:6px;">
                <label for="ms-bulk-stock-input" style="min-width:110px;"><?php esc_html_e('Stock Qty', 'woocommerce'); ?></label>
                <input type="number" id="ms-bulk-stock-input" step="1" min="-999999" style="width:160px;" placeholder="<?php esc_attr_e('e.g. 25', 'woocommerce'); ?>">
            </div>

            <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:16px;">
                <button type="button" class="button" id="ms-bulk-stock-cancel"><?php esc_html_e('Cancel', 'woocommerce'); ?></button>
                <button type="button" class="button button-primary" id="ms-bulk-stock-apply"><?php esc_html_e('Apply to All', 'woocommerce'); ?></button>
            </div>
        </div>
    </div>

    <!-- Bulk Cost Price Model -->
    <div id="ms-bulk-cost-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.3); z-index:100000; align-items:center; justify-content:center;">
    <div style="background:#fff; width:480px; max-width:95vw; padding:18px; border-radius:10px; position:relative;">
        <button type="button" id="ms-bulk-cost-close" class="button" style="position:absolute; right:10px; top:10px;">×</button>
        <h3 style="margin:0 0 10px;"><?php esc_html_e('Set Bulk Cost for All Flavors', 'woocommerce'); ?></h3>
        <div style="display:flex; gap:10px; align-items:center; margin-top:6px;">
        <label for="ms-bulk-cost-input" style="min-width:110px;"><?php esc_html_e('Cost Price', 'woocommerce'); ?></label>
        <input type="number" id="ms-bulk-cost-input" step="any" style="width:160px;" placeholder="<?php esc_attr_e('e.g. 2.50', 'woocommerce'); ?>">
        </div>
        <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:16px;">
        <button type="button" class="button" id="ms-bulk-cost-cancel"><?php esc_html_e('Cancel', 'woocommerce'); ?></button>
        <button type="button" class="button button-primary" id="ms-bulk-cost-apply"><?php esc_html_e('Apply to All', 'woocommerce'); ?></button>
        </div>
    </div>
    </div>


    <p class="form-field show_if_multiple_selection">
        <label for="split_flavor_mode">
            <input type="checkbox" name="split_flavor_mode" id="split_flavor_mode" value="yes" <?php checked(get_post_meta($product_id, '_split_flavor_enabled', true), 'yes'); ?> />
            <?php esc_html_e('Enable Split Variant Mode', 'woocommerce'); ?>
        </label>
    </p>

    <div id="bulk-add-flavors" style="display:none;margin-top:10px;padding:10px;border:1px solid #ccc;">
        <p><strong><?php esc_html_e('Bulk Add Flavors (Search & Select)', 'woocommerce'); ?></strong></p>
        <div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;">
            <select id="bulk-flavor-select" multiple="multiple" style="width:350px;"></select>
            <div style="display:flex;gap:10px;align-items:center;margin-top:8px;">
                <input type="number" id="bulk-flavor-select-stock" placeholder="Stock Qty" min="0" style="width:100px;padding:5px;" />
                <button type="button" class="button" id="process-flavor-select"><?php esc_html_e('Add Bulk Flavors', 'woocommerce'); ?></button>
            </div>
        </div>
    </div>

    <table id="flavor-repeater" class="widefat">
        <thead>
            <tr>
                <th style="width:28px;">↕</th>
                <th><?php esc_html_e('Variant', 'woocommerce'); ?></th>
                <th><?php esc_html_e('SKU', 'woocommerce'); ?></th>
                <th><?php esc_html_e('Stock Qty', 'woocommerce'); ?></th>
                <th><?php esc_html_e('Cost Price', 'woocommerce'); ?></th>
                <th><input type="checkbox" id="buy_back_order_all" /> <?php esc_html_e('Buy Back', 'woocommerce'); ?></th>
                <th><?php esc_html_e('Action', 'woocommerce'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($saved_flavors as $flavor) : ?>
                <tr>
                    <td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
                    <td>
                        <select class="flavor">
                            <?php foreach ($flavors as $flavor_term) : ?>
                                <option value="<?php echo esc_attr($flavor_term->slug); ?>" <?php selected($flavor['flavor'] ?? '', $flavor_term->slug); ?>>
                                    <?php echo esc_html($flavor_term->name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="text" class="sku"   value="<?php echo esc_attr($flavor['sku'] ?? ''); ?>" /></td>
                    <td><input type="number" class="stock" value="<?php echo esc_attr($flavor['stock'] ?? ''); ?>" /></td>
                    <td><input type="number" step="any" class="variant_cost_price" value="<?php echo esc_attr($flavor['variant_cost_price'] ?? ''); ?>" /></td>
                    <td><input type="checkbox" class="buy_back_order" <?php checked(($flavor['buy_back_order'] ?? 'no') === 'yes'); ?> /></td>
                    <td><button type="button" class="button remove_row"><?php esc_html_e('Remove', 'woocommerce'); ?></button></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <button type="button" class="button add_flavor_row"><?php esc_html_e('Add Variant', 'woocommerce'); ?></button>
    <button type="button" class="button remove_all_flavor_rows"><?php esc_html_e('Remove All Variant', 'woocommerce'); ?></button>

    <input type="hidden" id="custom_quantity_data" name="custom_quantity_data" value="">
    <input type="hidden" id="custom_flavor_data"   name="custom_flavor_data"   value="">
    <input type="hidden" id="current_flavor_taxonomy" value="<?php echo esc_attr($taxonomy); ?>" />
    <input type="hidden" id="ms_product_id" value="<?php echo (int) $product_id; ?>">
    <input type="hidden" id="ms_admin_terms_nonce" value="<?php echo esc_attr($admin_terms_nonce); ?>" />

    <!-- Admin JS (scoped + boot-guarded) -->
<script>
      jQuery(function($){
        const $panel  = $('#custom_variations_data');
        const $ptype  = $('#product-type');
        const BOOT_KEY = 'msBooted';
        if (!$panel.length) return;

        function destroyMS(){
          $('#post').off('.ms');
          $panel.off('.ms .ms-ei .ms-tax');
          $ptype.off('.ms-boot .ms-ei .ms-tax');
          $panel.removeData(BOOT_KEY);
        }
        function initMS(){
          if ($panel.data(BOOT_KEY)) return;
          $panel.data(BOOT_KEY, true);

          // builders
    function addQuantityRow(title='', pieces='', hold_qty='', price='', regular_price='', weight=''){
    const row = `<tr>
    	<td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
    	<td><input type="text" class="title" value="${title}" /></td>
    	<td><input type="number" class="pieces" value="${pieces}" /></td>
    	<td><input type="number" class="hold_qty" value="${hold_qty}" /></td>
    	<td><input type="number" step="any" class="regular_price" value="${regular_price}" /></td>
    	<td><input type="number" step="any" class="price" value="${price}" /></td>
    	<td><input type="number" step="any" class="weight" value="${weight}" /></td>
    	<td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
    </tr>`;
    $panel.find('#quantity-repeater tbody').append(row);
    initQtySortable();
    }


          function addFlavorRow(flavor='', sku='', stock='', buyBack=false, variant_cost=''){
            const opts = <?php echo wp_json_encode($flavor_options); ?>;
            let optionsHtml = '';
            opts.forEach(o => { optionsHtml += `<option value="${o.value}" ${flavor===o.value?'selected':''}>${o.name}</option>`; });

            // inherit from master if buyBack not explicitly passed
            const masterChecked = $('#buy_back_order_all').is(':checked');
            const checked = (buyBack === true) ? true : masterChecked;

            const row = `<tr>
              <td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
              <td><select class="flavor">${optionsHtml}</select></td>
              <td><input type="text" class="sku" value="${sku}" /></td>
              <td><input type="number" class="stock" value="${stock}" /></td>
              <td><input type="number" step="any" class="variant_cost_price" value="${variant_cost}" /></td>
              <td><input type="checkbox" class="buy_back_order" ${checked?'checked':''} /></td>
              <td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
            </tr>`;
            $panel.find('#flavor-repeater tbody').append(row);
            initFlavorSortable();
          }

          // sortables
          function initFlavorSortable(){
            const $tb = $panel.find('#flavor-repeater tbody');
            function fixHelper(e,ui){ ui.children().each(function(){ $(this).width($(this).width()); }); return ui; }
            if ($tb.data('ui-sortable')) $tb.sortable('refresh');
            else $tb.sortable({handle:'.ms-row-handle', helper:fixHelper, containment:'parent', axis:'y', tolerance:'pointer'});
          }
          function initQtySortable(){
            const $tb = $panel.find('#quantity-repeater tbody');
            function fixHelper(e,ui){ ui.children().each(function(){ $(this).width($(this).width()); }); return ui; }
            if ($tb.data('ui-sortable')) $tb.sortable('refresh');
            else $tb.sortable({handle:'.ms-row-handle', helper:fixHelper, containment:'parent', axis:'y', tolerance:'pointer'});
          }
          initFlavorSortable(); initQtySortable();

          // row btns
          $panel
            .on('click.ms', '.add_quantity_row', () => addQuantityRow())
            .on('click.ms', '.add_flavor_row',   () => addFlavorRow())
            .on('click.ms', '.remove_row', function(){ $(this).closest('tr').remove(); });

          // Remove All Quantity Rows button
          $panel.on('click.ms', '.remove_all_quantity_rows', function(){
              if (confirm('<?php echo esc_js(__('Are you sure you want to remove all quantity options?', 'woocommerce')); ?>')) {
                  $panel.find('#quantity-repeater tbody tr').remove();
                  // Optionally, clear the hidden field
                  $panel.find('#custom_quantity_data').val('');
              }
          });

          // Remove All Variant Rows button
          $panel.on('click.ms', '.remove_all_flavor_rows', function(){
              if (confirm('<?php echo esc_js(__('Are you sure you want to remove all variant options?', 'woocommerce')); ?>')) {
                  $panel.find('#flavor-repeater tbody tr').remove();
                  // Optionally, clear the hidden field
                  $panel.find('#custom_flavor_data').val('');
              }
          });

          // Bulk QTY Option button
          $panel.on('click.ms', '#bulk-qty-option-btn', function(){
              const rangeInput = $panel.find('#bulk_qty_range');
              const rangeValue = parseInt(rangeInput.val(), 10);
              if (isNaN(rangeValue) || rangeValue < 1) {
                  alert('<?php echo esc_js(__('Please enter a valid number greater than 0.', 'woocommerce')); ?>');
                  return;
              }

              const priceInput = $panel.find('#bulk_qty_price');
              const basePrice = parseFloat(priceInput.val()) || 0;
              if (isNaN(basePrice) || basePrice < 0) {
                  alert('<?php echo esc_js(__('Please enter a valid base price.', 'woocommerce')); ?>');
                  return;
              }

              const titleInput = $panel.find('#bulk_qty_title');
              let baseTitle = titleInput.val().trim() || 'pc'; // Default base title

              // Generate rows
              for (let i = 1; i <= rangeValue; i++) {
                  const title = `${i}${baseTitle}`;
                  const pieces = i;
                  const hold_qty = 1;
                  const price = (basePrice * i).toFixed(2); // Multiply base price by row number
                  const regular_price = ''; // Regular price can be left blank or set as needed
                  const weight = ''; // Weight can be left blank or set as needed

                  addQuantityRow(title, pieces, hold_qty, price, regular_price, weight);
              }

              // Clear the input fields after generating rows
              rangeInput.val('');
              priceInput.val('');
              titleInput.val('pc'); // Reset to default
          });

      // Regenerate All SKUs button
          $panel.on('click.ms', '.regenerate_all_skus', function(){
              if (confirm('<?php echo esc_js(__('Are you sure you want to regenerate all SKUs?', 'woocommerce')); ?>')) {
                  $panel.find('#flavor-repeater tbody tr').each(function(){
                      const $row = $(this);
                      const $skuInput = $row.find('.sku');
                      const selectedVariant = $row.find('.flavor').val();
                      if (selectedVariant) {
                          generateUniqueSKU($row, selectedVariant);
                      }
                  });
              }
          });
          // Auto-generate SKU when variant is selected
          $panel.on('change.ms', '.flavor', function(){
              const $row = $(this).closest('tr');
              const $skuInput = $row.find('.sku');
              const selectedVariant = $(this).val();
              if (selectedVariant && !$skuInput.val()) {
                  generateUniqueSKU($row, selectedVariant);
              }
          });

          // Regenerate All SKUs button
          // $panel.on('click.ms', '.regenerate_all_skus', function(){
          //     if (confirm('<?php echo esc_js(__('Are you sure you want to regenerate all SKUs?', 'woocommerce')); ?>')) {
          //         $panel.find('#flavor-repeater tbody tr').each(function(){
          //             const $row = $(this);
          //             const $skuInput = $row.find('.sku');
          //             const selectedVariant = $row.find('.flavor').val();
          //             if (selectedVariant) {
          //                 generateUniqueSKU($row, selectedVariant);
          //             }
          //         });
          //     }
          // });
          // Auto-generate SKU when "Import" button is clicked
          // $panel.on('click.ms-ei', '#ms-import-submit', function(){
          //     const $sel = $panel.find('#bulk-flavor-select');
          //     const selected = $sel.data('select2') ? $sel.select2('data') : [];
          //     const stockQty = parseInt($panel.find('#bulk-flavor-select-stock').val(),10) || 0;
          //     // if (!selected.length){ alert('Please select at least one flavor.'); return; }
          //     const $tbody = $panel.find('#flavor-repeater tbody');
          //     selected.forEach(function(f){
          //         let exists = false;
          //         $tbody.find('select.flavor').each(function(){ if ($(this).val() === f.id) exists = true; });
          //         if (!exists){
          //             const newRow = addFlavorRow(f.id, '', stockQty, false);
          //             generateUniqueSKU(newRow, f.id);
          //         }
          //     });
          //     if ($sel.data('select2')) $sel.val(null).trigger('change');
          //     $panel.find('#bulk-flavor-select-stock').val('');
          //     initFlavorSortable();
          // });

          // Helper function to generate a random alphanumeric 6-character string
          function getRandomAlphanumeric(length = 6) {
              const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
              let result = '';
              for (let i = 0; i < length; i++) {
                  result += chars.charAt(Math.floor(Math.random() * chars.length));
              }
              return result;
          }

          // Helper function to generate and set a unique SKU
          function generateUniqueSKU($row, selectedVariant) {
              // const skuBase = selectedVariant.replace(/\s+/g, '').toLowerCase();
              const skuBase = selectedVariant.replace(/[^a-z0-9]/g, '').toLowerCase();
              const randomString = getRandomAlphanumeric(6);
              const timestamp = Date.now();
              const uniqueSKU = `${skuBase}${timestamp}${randomString}`;
              $row.find('.sku').val(uniqueSKU);
          }

          // save hidden fields on submit
          $('#post').off('submit.ms').on('submit.ms', function(){
            const q=[], f=[];
            $panel.find('#quantity-repeater tbody tr').each(function(){
              q.push({
    		title: $(this).find('.title').val(),
    		pieces: $(this).find('.pieces').val(),
    		hold_qty: $(this).find('.hold_qty').val(),
    		regular_price: $(this).find('.regular_price').val(),
    		price: $(this).find('.price').val(),
    		weight: $(this).find('.weight').val()
              });
            });
            $panel.find('#custom_quantity_data').val(JSON.stringify(q));
            $panel.find('#flavor-repeater tbody tr').each(function(){
              f.push({
                flavor: $(this).find('.flavor').val(),
                sku: $(this).find('.sku').val(),
                stock: $(this).find('.stock').val(),
                variant_cost_price: $(this).find('.variant_cost_price').val(),
                buy_back_order: $(this).find('.buy_back_order').is(':checked') ? 'yes' : 'no'
              });
            });
            $panel.find('#custom_flavor_data').val(JSON.stringify(f));
          });

          // Select2 (no auto-open loops)
          function enhance($el, opts){
            if ($.fn.selectWoo) return $el.selectWoo(opts);
            if ($.fn.select2)   return $el.select2(opts);
            return $el;
          }
          enhance($panel.find('#bulk-flavor-select'), {
            ajax:{
              url: ajaxurl, dataType:'json', delay:250,
              data: p => ({ action:'search_pa_flavors_terms', q:p.term, taxonomy: $panel.find('#current_flavor_taxonomy').val(), security: $panel.find('#ms_admin_terms_nonce').val() }),
              processResults: d => ({ results: d.data }),
              cache:true
            },
            minimumInputLength:1, placeholder:'Search flavors...', width:'resolve'
          });

          $panel.on('click.ms', '#bulk-add-btn', function(){
            $panel.find('#bulk-add-flavors').toggle();
            const $s = $panel.find('#bulk-flavor-select');
            if ($s.data('select2') && !$('.select2-container--open').length) {
              requestAnimationFrame(()=> $s.select2('open'));
            }
          });

          $panel.on('click.ms', '#process-flavor-select', function(){
            const $sel = $panel.find('#bulk-flavor-select');
            const selected = $sel.data('select2') ? $sel.select2('data') : [];
            const stockQty = parseInt($panel.find('#bulk-flavor-select-stock').val(),10) || 0;
            if (!selected.length){ alert('Please select at least one flavor.'); return; }
            const $tbody = $panel.find('#flavor-repeater tbody');

            // inherit master checkbox state for bulk-added rows
            const masterChecked = $('#buy_back_order_all').is(':checked');
            const buyBackCell = `<input type="checkbox" class="buy_back_order" ${masterChecked?'checked':''} />`;

            selected.forEach(function(f){
              let exists = false;
              $tbody.find('select.flavor').each(function(){ if ($(this).val() === f.id) exists = true; });
              if (!exists){
                $tbody.append(`<tr>
                  <td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
                  <td><select class="flavor"><option value="${f.id}" selected>${f.text}</option></select></td>
                  <td><input type="text" class="sku" value="" /></td>
                  <td><input type="number" class="stock" value="${stockQty}" /></td>
                  <td>${buyBackCell}</td>
                  <td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
                </tr>`);
              }
            });
            if ($sel.data('select2')) $sel.val(null).trigger('change');
            $panel.find('#bulk-flavor-select-stock').val('');
            initFlavorSortable();
          });

          // Export / Import
          $panel
            .on('click.ms-ei', '#ms-export-attr-terms', function(e){
              e.preventDefault();
              const taxonomy = $panel.find('#custom_flavor_taxonomy').val() || '';
              const product_id = parseInt($panel.find('#ms_product_id').val(), 10) || 0;
              if (!taxonomy){ alert('<?php echo esc_js(__('Please select a Variant Attribute first.', 'woocommerce')); ?>'); return; }
              $.ajax({
                url: ajaxurl, method:'POST', dataType:'json',
                data:{ action:'ms_export_attr_terms', taxonomy, product_id, security:$panel.find('#ms_admin_terms_nonce').val() },
                success: function(resp){
                  if (!resp?.success || !resp.data?.content){ alert(resp?.data || 'Export failed.'); return; }
                  const fname = resp.data.filename || ('flavors-' + (product_id || 'product') + '.txt');
                  const blob  = new Blob([resp.data.content], {type:'text/plain'});
                  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = fname;
                  document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(a.href);
                },
                error: function(){ alert('Export failed (AJAX).'); }
              });
            })
            .on('click.ms-ei', '#ms-import-attr-terms', function(e){
              e.preventDefault();
              const taxonomy = $panel.find('#custom_flavor_taxonomy').val() || '';
              if (!taxonomy){ alert('<?php echo esc_js(__('Please select a Variant Attribute first.', 'woocommerce')); ?>'); return; }
              $panel.find('#ms-import-textarea').val('');
              $panel.find('#ms-import-modal').css('display','flex');
            })
            .on('click.ms-ei', '#ms-import-close', function(){ $panel.find('#ms-import-modal').hide(); })
            .on('click.ms-ei', '#ms-import-submit', function(){
              const taxonomy = $panel.find('#custom_flavor_taxonomy').val() || '';
              let raw = ($panel.find('#ms-import-textarea').val() || '').trim();
              if (!raw){ alert('<?php echo esc_js(__('Please paste one or more flavors.', 'woocommerce')); ?>'); return; }
              let parts = raw.split(/[|\n\r]+/).map(s=>s.trim()).filter(Boolean);
              if (!parts.length){ alert('<?php echo esc_js(__('No valid flavors found.', 'woocommerce')); ?>'); return; }
              const $btn = $(this).prop('disabled', true);
              $.ajax({
                url: ajaxurl, method:'POST', dataType:'json',
                data:{ action:'ms_import_attr_terms', taxonomy, names: JSON.stringify(parts), security:$panel.find('#ms_admin_terms_nonce').val() },
                success: function(resp){
                  $btn.prop('disabled', false);
                  if (!resp?.success || !Array.isArray(resp.data?.terms)){ alert(resp?.data || 'Import failed.'); return; }
                  const $tbody = $panel.find('#flavor-repeater tbody');
                  const existing = new Set(); $tbody.find('select.flavor').each(function(){ existing.add($(this).val()); });

                  // inherit master checkbox state for imported rows
                  const masterChecked = $('#buy_back_order_all').is(':checked');
                  const buyBackCell = `<input type="checkbox" class="buy_back_order" ${masterChecked?'checked':''} />`;

                  resp.data.terms.forEach(function(t){
                    if (!t || !t.slug || existing.has(t.slug)) return;
                    $tbody.append(`<tr>
                      <td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
                      <td><select class="flavor"><option value="${t.slug}" selected>${t.name}</option></select></td>
                      <td><input type="text" class="sku" value="" /></td>
                      <td><input type="number" class="stock" value="0" /></td>
                      <td>${buyBackCell}</td>
                      <td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
                    </tr>`);
                    existing.add(t.slug);
                  });
                  $panel.find('#ms-import-modal').hide();
                  initFlavorSortable();
                },
                error: function(){ $btn.prop('disabled', false); alert('Import failed (AJAX).'); }
              });
            });

              // ===== Bulk Stock Modal (open/close/apply) =====
              const $bulkModal = $panel.find('#ms-bulk-stock-modal');
              const $bulkInput = $panel.find('#ms-bulk-stock-input');

              // Open modal
              $panel.on('click.ms', '#ms-bulk-stock-open', function(){
              $bulkInput.val('');
              $bulkModal.css('display', 'flex');
              // focus after paint
              setTimeout(()=> $bulkInput.trigger('focus'), 10);
              });

              // Close helpers
              function closeBulkModal(){ $bulkModal.hide(); }
              $panel.on('click.ms', '#ms-bulk-stock-close, #ms-bulk-stock-cancel', closeBulkModal);

              // Backdrop click to close (only when clicking the backdrop, not the inner box)
              $bulkModal.on('click.ms', function(e){
              if (e.target === this) closeBulkModal();
              });

              // Esc to close
              $(document).on('keydown.ms', function(e){
              if (e.key === 'Escape' && $bulkModal.is(':visible')) closeBulkModal();
              });

              // Apply to all flavor stock inputs
              $panel.on('click.ms', '#ms-bulk-stock-apply', function(){
              const $tbody = $panel.find('#flavor-repeater tbody');
              if (!$tbody.find('tr').length){
                  alert('<?php echo esc_js(__('No flavor rows to update.', 'woocommerce')); ?>');
                  return;
              }
              let raw = ($bulkInput.val() || '').trim();
              if (raw === ''){
                  alert('<?php echo esc_js(__('Please enter a stock quantity.', 'woocommerce')); ?>');
                  $bulkInput.trigger('focus');
                  return;
              }
              let val = parseInt(raw, 10);
              if (Number.isNaN(val)){
                  alert('<?php echo esc_js(__('Please enter a valid integer.', 'woocommerce')); ?>');
                  $bulkInput.trigger('focus');
                  return;
              }

              // Set every "Stock Qty" input
              $tbody.find('input.stock').each(function(){ this.value = String(val); });

              // Tiny visual confirmation
              const btn = this;
              const prev = btn.textContent;
              btn.textContent = '<?php echo esc_js(__('Applied!', 'woocommerce')); ?>';
              setTimeout(()=>{ btn.textContent = prev; closeBulkModal(); }, 700);
              });

              // Toggle custom label input visibility
              $panel.on('change.ms', '#ms_flavor_label_enable', function(){
              if (this.checked) {
                  $panel.find('#ms_flavor_label_wrap').slideDown(150);
              } else {
                  $panel.find('#ms_flavor_label_wrap').slideUp(150);
              }
              });

              // Also support correct _text_wrap id without removing the original
              $panel.on('change.ms', '#ms_flavor_label_enable', function(){
                const $wrap = $panel.find('#ms_flavor_label_text_wrap');
                if ($wrap.length){
                    this.checked ? $wrap.slideDown(150) : $wrap.slideUp(150);
                }
              });

            // Bulk Cost Modal (open/close/apply)
            $panel.on('click.ms', '#ms-bulk-cost-open',  () => { $panel.find('#ms-bulk-cost-modal').css('display','flex'); });
            $panel.on('click.ms', '#ms-bulk-cost-close', () => { $panel.find('#ms-bulk-cost-modal').hide(); });
            $panel.on('click.ms', '#ms-bulk-cost-cancel',() => { $panel.find('#ms-bulk-cost-modal').hide(); });

            // Apply to all
            $panel.on('click.ms', '#ms-bulk-cost-apply', function(){
            const v = $panel.find('#ms-bulk-cost-input').val();
            $panel.find('#flavor-repeater tbody input.variant_cost_price').val(v);
            $panel.find('#ms-bulk-cost-modal').hide();
            });


          // Master "Back Order" -> toggle all row checkboxes
          $panel.on('change.ms', '#buy_back_order_all', function(){
              const on = this.checked;
              $panel.find('#flavor-repeater tbody .buy_back_order').prop('checked', on);
          });

          // Keep master in sync with individual row checkboxes
          $panel.on('change.ms', '#flavor-repeater tbody .buy_back_order', function(){
              const $rows = $panel.find('#flavor-repeater tbody .buy_back_order');
              const allChecked = $rows.length > 0 && $rows.filter(':checked').length === $rows.length;
              $('#buy_back_order_all').prop('checked', allChecked);
          });


          // taxonomy field change inside our panel
          $panel.off('change.ms-tax', '#custom_flavor_taxonomy').on('change.ms-tax', '#custom_flavor_taxonomy', function(){
            if ($panel.find('#flavor-repeater tbody tr').length){
              if (!confirm('<?php echo esc_js('Changing the Variant Attribute will remove all current Variant Options. Do you want to proceed?'); ?>')){
                this.value = this.defaultValue || ''; return false;
              }
            }
            $panel.find('#flavor-repeater tbody').empty();
            $panel.find('#custom_flavor_data').val('');
            $panel.find('#bulk-flavor-select').val(null).trigger('change');
            $panel.find('#bulk-flavor-select-stock').val('');
            this.defaultValue = this.value;
          });
        } // initMS

        // Boot (we are already on an MS product here) and re-init if type toggled
        initMS();
        $ptype.off('change.ms-boot').on('change.ms-boot', function(){ destroyMS(); if ($(this).val()==='multiple_selection') initMS(); });
      });
</script>


    <style>
      #flavor-repeater .ms-drag, #quantity-repeater .ms-drag { width:28px; text-align:center; }
      .ms-row-handle{ cursor:move; display:inline-block; font-size:18px; line-height:1; opacity:.6; }
      .ms-row-handle:hover{ opacity:1; }
      #flavor-repeater tbody tr.ui-sortable-helper,
      #quantity-repeater tbody tr.ui-sortable-helper{ background:#fffbe6; }
		#quantity-repeater tbody tr td input[type=email], 
		#quantity-repeater tbody tr td input[type=number], 
		#quantity-repeater tbody tr td input[type=password], 
		#quantity-repeater tbody tr td input[type=text] {
			width: 100% !important;
		}
		#flavor-repeater tbody tr td input[type=text],
        #flavor-repeater tbody tr td input[type=number]{
			width: 100% !important;
		}
    </style>

    <?php
    echo '</div></div>'; // options_group + panel
});


/**
 * Export ONLY this product's assigned flavor names (one per line) as a .txt file.
 */
remove_all_actions('wp_ajax_ms_export_attr_terms'); // ensure only one handler
add_action('wp_ajax_ms_export_attr_terms', function () {
    // Cap & nonce (keep them strict, but make errors clear)
    if ( ! current_user_can('manage_woocommerce') ) {
        wp_send_json_error('Permission denied (manage_woocommerce required).', 403);
    }
    if ( ! check_ajax_referer('ms_admin_terms_nonce', 'security', false) ) {
        wp_send_json_error('Security check failed (bad or missing nonce).', 400);
    }

    // Product ID: prefer posted value, then GET param, then current screen/post
    $product_id = 0;
    if ( isset($_POST['product_id']) ) $product_id = absint($_POST['product_id']);
    if ( ! $product_id && isset($_GET['post']) ) $product_id = absint($_GET['post']);
    if ( ! $product_id && isset($_POST['post_ID']) ) $product_id = absint($_POST['post_ID']);

    // As a last resort, try global $post if available
    if ( ! $product_id ) {
        $maybe_post = get_post();
        if ( $maybe_post && $maybe_post->post_type === 'product' ) {
            $product_id = (int) $maybe_post->ID;
        }
    }
    if ( ! $product_id ) {
        wp_send_json_error('Missing product ID.', 400);
    }

    // Taxonomy: prefer posted; else use the product’s saved one
    $taxonomy = '';
    if ( isset($_POST['taxonomy']) ) {
        $taxonomy = sanitize_text_field(wp_unslash($_POST['taxonomy']));
    }
    if ( ! $taxonomy ) {
        $taxonomy = ms_get_flavor_taxonomy($product_id);
    }
    if ( ! $taxonomy || ! taxonomy_exists($taxonomy) ) {
        wp_send_json_error('Invalid or missing variant attribute taxonomy.', 400);
    }

    // Read only the product’s saved flavor rows
    $saved_flavors = get_post_meta($product_id, '_custom_flavor_data', true);
    if ( ! is_array($saved_flavors) || empty($saved_flavors) ) {
        wp_send_json_error('This product has no assigned flavors to export.', 400);
    }

    $names = array();
    foreach ( $saved_flavors as $row ) {
        $slug = isset($row['flavor']) ? sanitize_title($row['flavor']) : '';
        if ( ! $slug ) continue;

        $term = get_term_by('slug', $slug, $taxonomy);
        // If term vanished, export slug so you still see the value
        $names[] = ($term && ! is_wp_error($term)) ? $term->name : $slug;
    }

    // De-dupe while preserving order
    $names = array_values(array_unique(array_filter($names, 'strlen')));

    if ( empty($names) ) {
        wp_send_json_error('No valid flavors found for this product.', 400);
    }

    $product = wc_get_product($product_id);
    $base    = $product ? sanitize_title($product->get_name()) : ('product-' . $product_id);

    wp_send_json_success(array(
        'filename' => $base . '-flavors.txt',
        'content'  => implode("\n", $names),
    ));
});


/**
 * Import terms (case-insensitive). Creates missing terms, returns slugs & names.
 */
add_action('wp_ajax_ms_import_attr_terms', function () {
	if ( ! current_user_can('manage_woocommerce') ) {
		wp_send_json_error('forbidden', 403);
	}
	check_ajax_referer('ms_admin_terms_nonce', 'security');

	$taxonomy = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
	$namesRaw = isset($_POST['names']) ? wp_unslash($_POST['names']) : '[]';

	if ( ! $taxonomy || ! taxonomy_exists($taxonomy) ) {
		wp_send_json_error(__('Invalid taxonomy.', 'woocommerce'), 400);
	}

	$names = json_decode($namesRaw, true);
	if ( ! is_array($names) ) $names = [];

	// Build a lookup of existing names (case-insensitive)
	$existing = get_terms([
		'taxonomy'   => $taxonomy,
		'hide_empty' => false,
		'fields'     => 'all',
		'number'     => 0,
	]);

	$by_lower_name = [];
	if ( ! is_wp_error($existing) ) {
		foreach ($existing as $t) {
			$by_lower_name[mb_strtolower($t->name)] = $t;
		}
	}

	$created_or_found = [];

	foreach ($names as $name) {
		$name = trim(wp_strip_all_tags($name));
		if ($name === '') continue;

		$key = mb_strtolower($name);

		if ( isset($by_lower_name[$key]) ) {
			$t = $by_lower_name[$key];
			$created_or_found[] = ['slug' => $t->slug, 'name' => $t->name];
			continue;
		}

		// Not found (case-insensitive) → create
		$ins = wp_insert_term($name, $taxonomy);
		if ( is_wp_error($ins) ) {
			// If "term_exists", return that term instead of failing
			if ( $ins->get_error_code() === 'term_exists' ) {
				$tid = (int) $ins->get_error_data();
				$t   = get_term($tid, $taxonomy);
				if ($t && ! is_wp_error($t)) {
					$by_lower_name[$key] = $t;
					$created_or_found[]  = ['slug' => $t->slug, 'name' => $t->name];
				}
			}
			// else: skip silently; or collect errors if you want to alert.
			continue;
		}

		$tid = (int) ($ins['term_id'] ?? 0);
		$t   = $tid ? get_term($tid, $taxonomy) : null;
		if ($t && ! is_wp_error($t)) {
			$by_lower_name[$key] = $t;
			$created_or_found[]  = ['slug' => $t->slug, 'name' => $t->name];
		}
	}

	wp_send_json_success(['terms' => $created_or_found]);
});


// Ensure WooCommerce's SelectWoo is available on product edit screens
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'post.php' && $hook !== 'post-new.php') return;
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->post_type !== 'product') return;

    $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
    $product = $post_id ? wc_get_product($post_id) : null;
    $is_ms   = ($product && $product->get_type() === 'multiple_selection');

    if ($is_ms) {
        if (wp_script_is('selectWoo', 'registered')) wp_enqueue_script('selectWoo');
        if (wp_style_is('select2',   'registered')) wp_enqueue_style('select2');
        wp_enqueue_script('jquery-ui-sortable');
    }
});



/**
 * Save panel data (taxonomy and custom data)
 */
add_action( 'woocommerce_process_product_meta', function( $post_id ) {
	if ( isset( $_POST['custom_flavor_taxonomy'] ) ) {
		update_post_meta( $post_id, '_custom_flavor_taxonomy', sanitize_text_field( wp_unslash( $_POST['custom_flavor_taxonomy'] ) ) );
	}

	// if ( isset( $_POST['custom_quantity_data'] ) ) {
	// 	$data = json_decode( stripslashes( $_POST['custom_quantity_data'] ), true );
	// 	if ( ! is_array( $data ) ) {
	// 		$data = array();
	// 	}
	// 	update_post_meta( $post_id, '_custom_quantity_data', wc_clean( $data ) );
	// }

    // Save custom front-end flavor label
    // Custom flavor label (checkbox + text)
    if ( isset($_POST['ms_flavor_label_enable']) ) {
        update_post_meta($post_id, '_ms_flavor_label_enable', 'yes');
    } else {
        delete_post_meta($post_id, '_ms_flavor_label_enable');
    }
    if ( isset($_POST['ms_flavor_label_text']) ) {
        update_post_meta($post_id, '_ms_flavor_label_text', sanitize_text_field($_POST['ms_flavor_label_text']));
    }



	if (isset($_POST['custom_quantity_data'])) {
		$raw = json_decode(stripslashes($_POST['custom_quantity_data']), true);
		$raw = is_array($raw) ? $raw : [];
		$clean = [];
		foreach ($raw as $row) {
		$clean[] = [
			'title'         => sanitize_text_field($row['title'] ?? ''),
			'pieces'        => (int) ($row['pieces'] ?? 0),
			'hold_qty'      => (int) ($row['hold_qty'] ?? 0),
			'regular_price' => (isset($row['regular_price']) && $row['regular_price'] !== '') ? (float) $row['regular_price'] : '',
			'price'         => (isset($row['price']) && $row['price'] !== '') ? (float) $row['price'] : 0,
			'weight'        => (isset($row['weight']) && $row['weight'] !== '') ? (float) $row['weight'] : '',
		];
		}
		update_post_meta($post_id, '_custom_quantity_data', $clean);
	}

	if ( isset( $_POST['custom_flavor_data'] ) ) {
		$raw_flavor_data = json_decode( stripslashes( $_POST['custom_flavor_data'] ), true );
		if ( ! is_array( $raw_flavor_data ) ) {
			$raw_flavor_data = array();
		}

		$flavorData = array();
		foreach ( $raw_flavor_data as $flavor ) {
			$flavorData[] = array(
				'flavor'         => sanitize_text_field( $flavor['flavor'] ),
				'sku'            => sanitize_text_field( $flavor['sku'] ),
				'stock'          => intval( $flavor['stock'] ),
                'variant_cost_price' => (isset($flavor['variant_cost_price']) && $flavor['variant_cost_price'] !== '') ? (float)$flavor['variant_cost_price'] : '',
				'buy_back_order' => ( isset( $flavor['buy_back_order'] ) && 'yes' === $flavor['buy_back_order'] ) ? 'yes' : 'no',
			);
		}

		update_post_meta( $post_id, '_custom_flavor_data', $flavorData );

		// Sync taxonomy terms.
		$flavor_slugs = array_filter(
			array_unique(
				array_map(
					function( $f ) {
						return sanitize_title( $f['flavor'] ?? '' );
					},
					$flavorData
				)
			)
		);
		$taxonomy = ms_get_flavor_taxonomy( $post_id );
		if ( ! empty( $flavor_slugs ) && $taxonomy ) {
			wp_set_object_terms( $post_id, $flavor_slugs, $taxonomy, false );
		}
	}

	if ( isset( $_POST['split_flavor_mode'] ) ) {
		update_post_meta( $post_id, '_split_flavor_enabled', 'yes' );
	} else {
		delete_post_meta( $post_id, '_split_flavor_enabled' );
	}
} );

/**
 * Search flavors AJAX (for Select2) - ADMIN only, secure with nonce & caps
 */
add_action( 'wp_ajax_search_pa_flavors_terms', function() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( 'forbidden', 403 );
	}
	check_ajax_referer( 'ms_admin_terms_nonce', 'security' );

	$q        = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ) ) : 'pa_flavors';

	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'name__like' => $q,
			'number'     => 20,
		)
	);

	$results = array();
	foreach ( $terms as $term ) {
		$results[] = array( 'id' => $term->slug, 'text' => $term->name );
	}
	wp_send_json_success( $results );
} );

/**
 * ---------------------------------------------------------------------
 * Front-end: Replace Add to Cart Button / Form rendering
 * ---------------------------------------------------------------------
 */
add_filter( 'woocommerce_is_purchasable', function( $is_purchasable, $product ) {
	if ( $product instanceof WC_Product && 'multiple_selection' === $product->get_type() ) {
		return true;
	}
	return $is_purchasable;
}, 10, 2 );

add_filter( 'woocommerce_is_in_stock', function( $is_in_stock, $product ) {
	if ( $product instanceof WC_Product && 'multiple_selection' === $product->get_type() ) {
		return true;
	}
	return $is_in_stock;
}, 10, 2 );

/**
 * Render custom selection UI on single product
 */
add_action( 'woocommerce_single_product_summary', function() {
	global $product;
	if ( ! ( $product instanceof WC_Product ) || 'multiple_selection' !== $product->get_type() ) {
		return;
	}
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );

	$product_id = $product->get_id();
	$taxonomy   = ms_get_flavor_taxonomy( $product_id );

	$quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
	if ( ! is_array( $quantities ) ) {
		$quantities = array();
	}
	$flavors = get_post_meta( $product_id, '_custom_flavor_data', true );
	if ( ! is_array( $flavors ) ) {
		$flavors = array();
	}
	if ( empty( $quantities ) || empty( $flavors ) ) {
		echo '<p>' . esc_html__( 'This product is not properly configured.', 'woocommerce' ) . '</p>';
		return;
	}

	// Determine split mode once (bugfix: it was inside loop in original).
	$split_enabled = ( 'yes' === get_post_meta( $product_id, '_split_flavor_enabled', true ) );

	$flavor_terms = array();
	foreach ( $flavors as $flavor ) {
		$term = get_term_by( 'slug', $flavor['flavor'] ?? '', $taxonomy );
		if ( $term ) {
			if ( $split_enabled ) {
				$parts  = explode( '-', $term->name );
				$suffix = array_pop( $parts ); // e.g., 6mg
				$prefix = implode( '-', $parts );

				$flavor_terms[] = array(
					'flavor'         => $flavor['flavor'],
					'prefix'         => $prefix,
					'suffix'         => $suffix,
					'stock'          => $flavor['stock'],
					'buy_back_order' => $flavor['buy_back_order'] ?? 'no',
				);
			} else {
				$flavor_terms[] = array(
					'flavor'         => $flavor['flavor'],
					'name'           => $term->name,
					'stock'          => $flavor['stock'],
					'buy_back_order' => $flavor['buy_back_order'] ?? 'no',
				);
			}
		}
	}

	$notify_nonce = wp_create_nonce( 'ms_notify_nonce' );
	?>
	<form class="cart" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype='multipart/form-data'>
		<div class="quantity-tabs" style="margin-bottom:20px;">
			<p><?php esc_html_e( 'Select Quantity option', 'woocommerce' ); ?></p>
			<?php foreach ( $quantities as $key => $qty ) : ?>
			<button type="button" class="qty-tab"
				data-key="<?php echo esc_attr($key); ?>"
				data-pieces="<?php echo esc_attr($qty['pieces'] ?? ''); ?>"
				data-price="<?php echo esc_attr($qty['price'] ?? ''); ?>"
				data-regular="<?php echo esc_attr($qty['regular_price'] ?? ''); ?>"
				data-weight="<?php echo esc_attr($qty['weight'] ?? ''); ?>"
				style="margin-right:10px;padding:8px 16px;background:#f1f1f1;border:1px solid #ccc;cursor:pointer;">
				<?php echo esc_html($qty['title'] ?? ''); ?>
			</button>
			<?php endforeach; ?>

		</div>

		<div id="flavor-dropdowns" style="margin-bottom:20px;">
			<p><?php esc_html_e( 'Please select a quantity option above.', 'woocommerce' ); ?></p>
		</div>

		<div id="price-display" style="margin-bottom:20px;">
		<strong><?php esc_html_e('Price:', 'woocommerce'); ?></strong>
		<span id="price-regular" style="margin-left:8px;text-decoration:line-through;display:none;"></span>
		<span id="price-sale" style="margin-left:8px;"></span>
		</div>


		<div class="quantity" style="margin-bottom:20px;">
			<label for="quantity"><?php esc_html_e( 'Quantity', 'woocommerce' ); ?></label>
			<input type="number" id="quantity" class="input-text qty text" step="1" min="1" name="quantity" value="1" title="Qty" size="4" />
		</div>

		<input type="hidden" name="custom_selection_data" id="custom_selection_data" />
		<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>" />
		<?php // pass notify nonce for ajax form: ?>
		<input type="hidden" id="ms_notify_nonce" value="<?php echo esc_attr( $notify_nonce ); ?>" />
		<button type="submit" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>" class="single_add_to_cart_button button alt"><?php echo esc_html( $product->single_add_to_cart_text() ); ?></button>
	</form>

<script>
    document.addEventListener('DOMContentLoaded', function () {
    // The PHP prints these just above
    const quantities   = <?php echo wp_json_encode($quantities); ?>;
    const flavorsRaw   = <?php echo wp_json_encode($flavor_terms); ?>;
    const splitEnabled = <?php echo $split_enabled ? 'true' : 'false'; ?>;

    // NEW: dynamic front-end texts (from the admin checkbox + text field)
    <?php
        $lbl_enabled  = get_post_meta($product_id, '_ms_flavor_label_enable', true) === 'yes';
        $lbl_text_raw = $lbl_enabled ? trim((string) get_post_meta($product_id, '_ms_flavor_label_text', true)) : '';
        // Base word used for "X 1:", "X 2:"
        $base         = $lbl_text_raw !== '' ? $lbl_text_raw : __('Flavor', 'woocommerce');
        $base_clean   = trim(rtrim($base, ':'));
        // Section heading replaces "Select Flavor:"
        $heading      = $lbl_text_raw !== '' ? $lbl_text_raw : __('Select Flavor:', 'woocommerce');
        // Placeholder replaces "Select a flavor"
        $placeholder  = 'Select a ' . strtolower($base_clean);
    ?>
    const flavorHeading     = <?php echo wp_json_encode($heading); ?>;
    const flavorLabelBase   = <?php echo wp_json_encode($base_clean); ?>;
    const flavorPlaceholder = <?php echo wp_json_encode($placeholder); ?>;

    // Hard guards to avoid lockups
    if (!Array.isArray(quantities) || !Array.isArray(flavorsRaw)) return;

    const qtyTabs          = document.querySelectorAll('.qty-tab');
    const flavorWrap       = document.getElementById('flavor-dropdowns');
    const priceRegularEl   = document.getElementById('price-regular');
    const priceSaleEl      = document.getElementById('price-sale');
    const customSelInput   = document.getElementById('custom_selection_data');
    const qtyInput         = document.getElementById('quantity');

    // --- dynamic base label ("Flavor" by default; "Variant" etc. when enabled) ---
    const baseLabelRaw = <?php echo wp_json_encode( ms_get_flavor_label_base( $product_id ) ); ?>;
    const baseLabel    = (baseLabelRaw || 'Flavor').replace(/:\s*$/, '');


    let selectedQuantityKey = null;

    const singleQuantityMode = qtyTabs.length === 1;

    // Utilities
    //   function money(v){ return '<?php //echo esc_js(get_woocommerce_currency_symbol()); ?>' + Number(v||0).toFixed(2); }
    // const currencySymbol = <?php //echo wp_json_encode(get_woocommerce_currency_symbol()); ?>;
    // function money(v){ return currencySymbol + Number(v||0).toFixed(2); }
    const currencySymbolRaw = <?php echo wp_json_encode(get_woocommerce_currency_symbol()); ?>;
    const currencySymbol = (()=>{
    const ta = document.createElement('textarea');
    ta.innerHTML = currencySymbolRaw;           // decode any HTML entities
    return ta.value || currencySymbolRaw;
    })();
    function money(v){ return currencySymbol + Number(v || 0).toFixed(2); }


    function showPrice(price, regular){
        if (regular && Number(regular) > Number(price)) {
        priceRegularEl.textContent = money(regular);
        priceRegularEl.style.display = '';
        priceSaleEl.textContent = money(price);
        } else {
        priceRegularEl.textContent = '';
        priceRegularEl.style.display = 'none';
        priceSaleEl.textContent = money(price);
        }
    }

    function firstValidSlug(list) {
        for (const f of list) {
        const stock = parseInt(f.stock || 0, 10);
        const bbo   = String(f.buy_back_order) === 'yes';
        if (stock > 0 || bbo) return f.flavor;
        }
        return list[0] ? list[0].flavor : '';
    }

    // Build one <select> via DOM API (faster than big innerHTML)
    function buildSelect(id, labelText, options, placeholder) {
        const container = document.createElement('div');
        container.style.margin = '10px 0';

        const label = document.createElement('label');
        label.textContent = labelText;
        label.setAttribute('for', id);

        const select = document.createElement('select');
        select.id = id;
        select.name = 'flavor-select[]';
        select.required = true;
        select.style.width = '100%';
        select.style.padding = '5px';

        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = placeholder;
        select.appendChild(ph);

        const frag = document.createDocumentFragment();
        for (const f of options) {
        const opt = document.createElement('option');
        opt.value = f.flavor;
        const isOOS = (parseInt(f.stock||0,10) <= 0) && String(f.buy_back_order) !== 'yes';
        opt.textContent = splitEnabled ? (f.prefix + (isOOS ? ' (Out of stock)' : '')) 
                                        : ((f.name || f.prefix) + (isOOS ? ' (Out of stock)' : ''));
        if (isOOS) opt.style.color = '#6e6e6e';
        frag.appendChild(opt);
        }
        select.appendChild(frag);

        container.appendChild(label);
        container.appendChild(select);
        return {container, select};
    }

    function updateCustomSelection() {
        if (selectedQuantityKey === null) return;
        const selects = flavorWrap.querySelectorAll('select[id^="flavor-select-"]');
        const selected = [];
        selects.forEach(s => { if (s.value) selected.push(s.value); });
        customSelInput.value = JSON.stringify({ key: selectedQuantityKey, flavors: selected });
    }

    function populateFlavors(pieces) {
        // Clear target safely
        flavorWrap.innerHTML = '';

        // Split-enabled: render a strength select first, then flavor selects
        if (splitEnabled) {
        const strengths = Array.from(new Set(flavorsRaw.map(f => String(f.suffix||'').toLowerCase()).filter(Boolean)));
        const label = document.createElement('p');
        label.innerHTML = '<strong><?php echo esc_js('Select Nic Strength:'); ?></strong>';
        flavorWrap.appendChild(label);

        const strengthSelect = document.createElement('select');
        strengthSelect.id = 'suffix-select';
        strengthSelect.style.width = '100%';
        strengthSelect.style.padding = '5px';

        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = '<?php echo esc_js('Select Nic Strength'); ?>';
        strengthSelect.appendChild(ph);

        strengths.forEach(suf => {
            const opt = document.createElement('option');
            opt.value = suf;
            opt.textContent = suf;
            strengthSelect.appendChild(opt);
        });

        const prefixHolder = document.createElement('div');
        prefixHolder.id = 'prefix-dropdowns';

        flavorWrap.appendChild(strengthSelect);
        flavorWrap.appendChild(prefixHolder);

        strengthSelect.addEventListener('change', () => {
            prefixHolder.innerHTML = '';
            const selSuffix = String(strengthSelect.value || '').toLowerCase();
            if (!selSuffix) { updateCustomSelection(); return; }

            const matching = flavorsRaw.filter(f => String(f.suffix||'').toLowerCase() === selSuffix);

            // Build N selects
            for (let i = 0; i < pieces; i++) {
            const id = `flavor-select-${i}`;
            // CHANGED: dynamic per-select label & placeholder
            const {container, select} = buildSelect(
                id,
                flavorLabelBase + ' ' + (i+1) + ':',
                matching,
                flavorPlaceholder
            );
            prefixHolder.appendChild(container);
            select.addEventListener('change', updateCustomSelection);
            }

            // Auto-pick Flavor 1 when only one quantity option is present
            if (singleQuantityMode) {
            const s0 = document.getElementById('flavor-select-0');
            const slug = firstValidSlug(matching);
            if (s0 && slug && !s0.value) { s0.value = slug; }
            }
            updateCustomSelection();
        });

        return;
        }

        // Not split-enabled → directly render N selects from full list
        {
        const title = document.createElement('p');
        // CHANGED: use dynamic heading
        title.innerHTML = '<strong>' + flavorHeading + '</strong>';
        flavorWrap.appendChild(title);

        for (let i = 0; i < pieces; i++) {
            const id = `flavor-select-${i}`;
            // CHANGED: dynamic per-select label & placeholder
            const {container, select} = buildSelect(
                id,
                flavorLabelBase + ' ' + (i+1) + ':',
                flavorsRaw,
                flavorPlaceholder
            );
            flavorWrap.appendChild(container);
            select.addEventListener('change', updateCustomSelection);
        }

        if (singleQuantityMode) {
            const s0 = document.getElementById('flavor-select-0');
            const slug = firstValidSlug(flavorsRaw);
            if (s0 && slug && !s0.value) { s0.value = slug; }
        }
        updateCustomSelection();
        }
    }

    function activateTab(btn) {
        // visual
        document.querySelectorAll('.qty-tab').forEach(b=>{
        b.classList.remove('active-tab');
        b.style.background = '#f1f1f1';
        b.style.color = '#333';
        });
        btn.classList.add('active-tab');
        btn.style.background = '#0073aa';
        btn.style.color = '#fff';
    }

    function onQtyTabClick(e) {
        e.preventDefault();
        const btn = e.currentTarget;
        activateTab(btn);

        const key     = parseInt(btn.dataset.key, 10);
        const pieces  = parseInt(btn.dataset.pieces || 0, 10);
        const price   = parseFloat(btn.dataset.price || 0);
        const regular = parseFloat(btn.dataset.regular || 0);

        selectedQuantityKey = key;
        populateFlavors(pieces);
        showPrice(price, regular);
        customSelInput.value = JSON.stringify({ key: key, flavors: [] });
    }

    // Bind qty tabs
    qtyTabs.forEach(btn => btn.addEventListener('click', onQtyTabClick));

    // Submit guard (same logic, but fast)
    const cartForm = document.querySelector('form.cart');
    if (cartForm) {
        cartForm.addEventListener('submit', function (ev) {
        if (selectedQuantityKey === null) {
            alert('<?php echo esc_js('Please select a quantity option.'); ?>');
            ev.preventDefault(); return false;
        }
        const pieces = parseInt((quantities[selectedQuantityKey]||{}).pieces || 0, 10);
        const holdQty = parseInt((quantities[selectedQuantityKey]||{}).hold_qty || 0, 10);
        const q = parseInt(qtyInput ? qtyInput.value : 1, 10) || 1;

        const picks = [];
        flavorWrap.querySelectorAll('select[id^="flavor-select-"]').forEach(s=>{
            if (s.value) picks.push(s.value);
        });
        if (picks.length < pieces) {
            // CHANGED: dynamic label in validation message
            alert('Please select a ' + flavorLabelBase.toLowerCase() + ' for all ' + pieces + ' pieces.');
            ev.preventDefault(); return false;
        }

        // Local stock check
        const map = {};
        picks.forEach(slug => map[slug] = (map[slug]||0) + 1);

        for (const slug in map) {
            const info = flavorsRaw.find(f => f.flavor === slug);
            if (!info) continue;
            const required = map[slug] * holdQty * q;
            const bbo = String(info.buy_back_order) === 'yes';
            const stock = parseInt(info.stock || 0, 10);
            if (!bbo && stock < required) {
            const name = info.name || info.prefix || slug;
            alert('Stock limit exceeded:\n' + name + ': Need ' + required + ', only ' + stock + ' available');
            ev.preventDefault(); return false;
            }
        }

        customSelInput.value = JSON.stringify({ key: selectedQuantityKey, flavors: picks });
        return true;
        });
    }

    // Auto-select first tab to render UI
    if (qtyTabs[0]) qtyTabs[0].click();
    });
</script>



	<style>
	.qty-tab.active-tab { background:#f50133 !important; color:#fff !important; }
	.qty-tab:hover { background:#f50133 !important; color:#fff !important; }
	
	</style>
	<?php
}, 25 );

/**
 * ---------------------------------------------------------------------
 * Save Cart/Order Meta, Validate, Stock, Price, Display, etc.
 * ---------------------------------------------------------------------
 */
add_filter( 'woocommerce_add_cart_item_data', function( $cart_item_data, $product_id, $variation_id ) {
	if ( isset( $_POST['custom_selection_data'] ) && ! empty( $_POST['custom_selection_data'] ) ) {
		$custom_data = json_decode( stripslashes( $_POST['custom_selection_data'] ), true );
		if ( $custom_data && isset( $custom_data['key'] ) && isset( $custom_data['flavors'] ) ) {
			$cart_item_data['custom_selection_data'] = $custom_data;
			$cart_item_data['unique_key']           = md5( wp_json_encode( $custom_data ) );
		}
	}
	return $cart_item_data;
}, 10, 3 );

// Ensure custom_selection_data survives session/restore
add_filter('woocommerce_get_cart_item_from_session', function ($item, $values, $key) {
    if (!empty($values['custom_selection_data']) && is_array($values['custom_selection_data'])) {
        $item['custom_selection_data'] = $values['custom_selection_data'];
        // keep your unique key stable
        $item['unique_key'] = md5(wp_json_encode($values['custom_selection_data']));
    }
    return $item;
}, 10, 3);


/**
 * Primary add_to_cart validation (kept intact, enhanced)
 */
add_filter( 'woocommerce_add_to_cart_validation', function( $passed, $product_id, $quantity ) {
	$product = wc_get_product( $product_id );
	if ( $product && 'multiple_selection' === $product->get_type() ) {
		if ( ! isset( $_POST['custom_selection_data'] ) || empty( $_POST['custom_selection_data'] ) ) {
			wc_add_notice( __( 'Please select quantity and flavors before adding to cart.', 'woocommerce' ), 'error' );
			return false;
		}

		$custom_data = json_decode( stripslashes( $_POST['custom_selection_data'] ), true );
		if ( ! $custom_data || ! isset( $custom_data['key'] ) || ! isset( $custom_data['flavors'] ) ) {
			wc_add_notice( __( 'Invalid selection data. Please try again.', 'woocommerce' ), 'error' );
			return false;
		}

		$quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
		if ( ! is_array( $quantities ) ) {
			$quantities = array();
		}
		if ( ! isset( $quantities[ $custom_data['key'] ] ) ) {
			wc_add_notice( __( 'Invalid quantity selection.', 'woocommerce' ), 'error' );
			return false;
		}

		$required_pieces = intval( $quantities[ $custom_data['key'] ]['pieces'] );
		if ( count( $custom_data['flavors'] ) !== $required_pieces ) {
			wc_add_notice( sprintf( __( 'Please select exactly %d flavors.', 'woocommerce' ), $required_pieces ), 'error' );
			return false;
		}

		$available_flavors = get_post_meta( $product_id, '_custom_flavor_data', true );
		if ( ! is_array( $available_flavors ) ) {
			$available_flavors = array();
		}
		$flavor_data_map = array();
		foreach ( $available_flavors as $flavor ) {
			if ( isset( $flavor['flavor'] ) ) {
				$flavor_data_map[ $flavor['flavor'] ] = array(
					'stock'          => intval( $flavor['stock'] ?? 0 ),
					'buy_back_order' => $flavor['buy_back_order'] ?? 'no',
				);
			}
		}

		$flavor_counts = array_count_values( $custom_data['flavors'] );
		$hold_qty      = intval( $quantities[ $custom_data['key'] ]['hold_qty'] );

		// Simulate cart after addition
		$cart_flavor_requirements = array();
		$cart = WC()->cart;
		if ( $cart ) {
			foreach ( $cart->get_cart() as $cart_item ) {
				if ( isset( $cart_item['custom_selection_data'] ) ) {
					$cart_quantities = get_post_meta( $cart_item['product_id'], '_custom_quantity_data', true );
					if ( ! is_array( $cart_quantities ) ) {
						$cart_quantities = array();
					}
					$cart_hold_qty = 1;
					if ( isset( $cart_quantities[ $cart_item['custom_selection_data']['key'] ] ) ) {
						$cart_hold_qty = intval( $cart_quantities[ $cart_item['custom_selection_data']['key'] ]['hold_qty'] );
					}
					$cart_flavor_counts = array_count_values( $cart_item['custom_selection_data']['flavors'] ?? array() );
					foreach ( $cart_flavor_counts as $slug => $count ) {
						$need = $count * $cart_hold_qty * $cart_item['quantity'];
						if ( ! isset( $cart_flavor_requirements[ $slug ] ) ) {
							$cart_flavor_requirements[ $slug ] = 0;
						}
						$cart_flavor_requirements[ $slug ] += $need;
					}
				}
			}
		}

		foreach ( $flavor_counts as $slug => $count ) {
			$flavor_info = $flavor_data_map[ $slug ] ?? array( 'stock' => 0, 'buy_back_order' => 'no' );

			// Skip check if buy back order enabled.
			if ( 'yes' === ( $flavor_info['buy_back_order'] ?? 'no' ) ) {
				continue;
			}

			$this_line_need = $count * $hold_qty * $quantity;
			$total_need     = ( $cart_flavor_requirements[ $slug ] ?? 0 ) + $this_line_need;
			$available      = intval( $flavor_info['stock'] ?? 0 );

			if ( $available < $total_need ) {
				$taxonomy    = ms_get_flavor_taxonomy( $product_id );
				$term        = get_term_by( 'slug', $slug, $taxonomy );
				$flavor_name = $term ? $term->name : $slug;
				wc_add_notice(
					sprintf(
						__( 'The flavor "%s" does not have enough stock. Required: %d, Available: %d', 'woocommerce' ),
						esc_html( $flavor_name ),
						intval( $total_need ),
						intval( $available )
					),
					'error'
				);
				return false;
			}
		}
	}
	return $passed;
}, 10, 3 );

add_filter('woocommerce_add_to_cart_validation', function($passed, $product_id, $qty){
    $product = wc_get_product($product_id);
    if (!$product || $product->get_type() !== 'multiple_selection') return $passed;

    $payload = isset($_POST['custom_selection_data']) ? json_decode(stripslashes($_POST['custom_selection_data']), true) : null;
    if (!is_array($payload) || !isset($payload['key'])) return $passed;

    $qs = get_post_meta($product_id, '_custom_quantity_data', true);
    $qs = is_array($qs) ? $qs : [];
    $row = $qs[$payload['key']] ?? null;
    $row_price = isset($row['price']) ? (float) $row['price'] : null;

    if ($row_price === null || $row_price <= 0) {
        wc_add_notice(__('This option is not priced. Please choose another.', 'woocommerce'), 'error');
        return false;
    }
    return $passed;
}, 9, 3);


/**
 * Legacy/secondary validation hook from original code kept but disabled by default.
 * To re-enable, define('MS_ENABLE_LEGACY_VALIDATION', true) in wp-config.php.
 * (We keep the code to honor "don't delete any step code".)
 */
if ( defined( 'MS_ENABLE_LEGACY_VALIDATION' ) && MS_ENABLE_LEGACY_VALIDATION ) {
	add_filter( 'woocommerce_add_to_cart_validation', function( $passed, $product_id, $quantity, $variation_id = null, $variations = null ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || 'multiple_selection' !== $product->get_type() ) {
			return $passed;
		}
		$selection_data = isset( $_POST['custom_selection_data'] ) ? json_decode( stripslashes( $_POST['custom_selection_data'] ), true ) : array();
		if ( ! is_array( $selection_data ) ) {
			return false;
		}
		$flavors   = isset( $selection_data['flavors'] ) ? $selection_data['flavors'] : array();
		$flavor_counts = array(); // keep defined (legacy shape)
		$hold_qty = 0;
		foreach ( $flavors as $slug ) {
			if ( ! isset( $flavor_counts[ $slug ] ) ) {
				$flavor_counts[ $slug ] = 0;
			}
			if ( $flavor_counts[ $slug ] < $hold_qty ) {
				wc_add_notice( __( 'Selected flavor has insufficient stock.', 'woocommerce' ), 'error' );
				return false;
			}
		}
		return true;
	}, 10, 5 );
}

/**
 * Block checkout if any Multiple Selection product is missing custom selection data
 * or has an unpriced quantity row. Runs on both Cart and Checkout pages.
 */
add_action('woocommerce_check_cart_items', function () {
    if (is_admin() && !defined('DOING_AJAX')) return;
    if (!WC()->cart) return;

    $has_error = false;

    foreach (WC()->cart->get_cart() as $ci) {
        $product = isset($ci['data']) ? $ci['data'] : null;
        if (!$product || $product->get_type() !== 'multiple_selection') continue;

        $pid = (int) ($ci['product_id'] ?? 0);
        $qty = (int) ($ci['quantity'] ?? 1);
        $sel = $ci['custom_selection_data'] ?? null;

        // 1) Must have custom_selection_data with key + flavors
        if (!is_array($sel) || !isset($sel['key']) || !isset($sel['flavors']) || !is_array($sel['flavors']) || count($sel['flavors']) === 0) {
            wc_add_notice(
                sprintf(
                    __('Please configure flavors for "%s" before checkout.', 'woocommerce'),
                    $product->get_name()
                ),
                'error'
            );
            $has_error = true;
            continue;
        }

        // 2) Pieces & price must be valid for the selected quantity row
        $qs = get_post_meta($pid, '_custom_quantity_data', true);
        $qs = is_array($qs) ? $qs : [];
        $row = $qs[$sel['key']] ?? null;

        $pieces = isset($row['pieces']) ? (int) $row['pieces'] : 0;
        $price  = isset($row['price'])  ? (float) $row['price']  : 0.0;

        if ($pieces <= 0 || count($sel['flavors']) !== $pieces) {
            wc_add_notice(
                sprintf(
                    __('Please select exactly %1$d flavors for "%2$s".', 'woocommerce'),
                    max(1, $pieces),
                    $product->get_name()
                ),
                'error'
            );
            $has_error = true;
        }

        if ($price <= 0) {
            wc_add_notice(
                sprintf(
                    __('Selected option for "%s" has no price. Please update your selection.', 'woocommerce'),
                    $product->get_name()
                ),
                'error'
            );
            $has_error = true;
        }
    }

    // If any errors added, force WooCommerce to treat the cart as invalid
    if ($has_error) {
        add_filter('woocommerce_cart_has_errors', '__return_true', 99);
    }
});

// function ms_cart_backorder_audit() {
//     $results = []; // list of rows with: product_id, product_name, flavor_slug, flavor_name, need, stock, buy_back_order
//     if (!WC()->cart) return $results;

//     foreach (WC()->cart->get_cart() as $ci) {
//         if (empty($ci['custom_selection_data'])) continue;
//         $pid = (int)($ci['product_id'] ?? 0);
//         $sel = $ci['custom_selection_data'];
//         $qty = (int)($ci['quantity'] ?? 1);
//         if (!$pid || !isset($sel['key'], $sel['flavors'])) continue;

//         $qs = get_post_meta($pid, '_custom_quantity_data', true);
//         $qs = is_array($qs) ? $qs : [];
//         $row = $qs[$sel['key']] ?? null;
//         $hold = isset($row['hold_qty']) ? (int)$row['hold_qty'] : 1;

//         $flavors = get_post_meta($pid, '_custom_flavor_data', true);
//         $flavors = is_array($flavors) ? $flavors : [];
//         $map = [];
//         foreach ($flavors as $f) {
//             if (!empty($f['flavor'])) {
//                 $map[$f['flavor']] = [
//                     'stock' => (int)($f['stock'] ?? 0),
//                     'bbo'   => ($f['buy_back_order'] ?? 'no') === 'yes',
//                 ];
//             }
//         }

//         $taxonomy = ms_get_flavor_taxonomy($pid);
//         $counts = array_count_values((array)$sel['flavors']);

//         foreach ($counts as $slug => $count) {
//             $info = $map[$slug] ?? ['stock'=>0, 'bbo'=>false];
//             $need = $count * $hold * $qty;
//             $stock = (int)$info['stock'];

//             if ($need > $stock) {
//                 $term = get_term_by('slug', $slug, $taxonomy);
//                 $results[] = [
//                     'product_id'   => $pid,
//                     'product_name' => get_the_title($pid),
//                     'flavor_slug'  => $slug,
//                     'flavor_name'  => $term ? $term->name : $slug,
//                     'need'         => $need,
//                     'stock'        => $stock,
//                     'buy_back_order' => $info['bbo'],
//                 ];
//             }
//         }
//     }
//     return $results;
// }

// add_action('woocommerce_check_cart_items', function () {
//     if (MS_BBO_NOTICE_MODE !== 'show') return;
//     $rows = ms_cart_backorder_audit();
//     if (!$rows) return;

//     // Group only BBO cases and show a single compact notice
//     $lines = [];
//     foreach ($rows as $r) {
//         if (!$r['buy_back_order']) continue; // if not BBO, validation already blocked elsewhere
//         $lines[] = sprintf(
//             '%s — %s (%d needed, %d in stock)',
//             esc_html($r['product_name']),
//             esc_html($r['flavor_name']),
//             (int)$r['need'],
//             (int)$r['stock']
//         );
//     }
//     if ($lines) {
//         wc_add_notice(
//             sprintf(
//                 /* translators: list of backordered flavor lines */
//                 __('Some selections will ship on backorder: %s', 'woocommerce'),
//                 implode('; ', $lines)
//             ),
//             'notice' // non-blocking
//         );
//     }
// });

// add_action('woocommerce_checkout_create_order', function($order, $data){
//     $rows = ms_cart_backorder_audit();
//     if (!$rows) return;

//     // Build a compact summary and tag the order
//     $note_lines = [];
//     foreach ($rows as $r) {
//         $note_lines[] = sprintf(
//             '%s — %s: need %d, stock %d%s',
//             $r['product_name'],
//             $r['flavor_name'],
//             (int)$r['need'],
//             (int)$r['stock'],
//             $r['buy_back_order'] ? ' (BBO enabled)' : ''
//         );
//     }

//     if ($note_lines) {
//         $summary = "Multiple Selection stock audit:\n" . implode("\n", $note_lines);
//         $order->add_order_note($summary);
//         $order->update_meta_data('_ms_exceeds_inventory', 'yes');
//         $order->update_meta_data('_ms_exceeds_inventory_details', $note_lines); // array for programmatic use
//     }
// }, 10, 2);

add_action('woocommerce_check_cart_items', function () {
    if (MS_BUY_BACK_NOTICE_MODE !== 'checkout') return;
    if (!WC()->cart) return;

    $should_inform = false;

    foreach (WC()->cart->get_cart() as $ci) {
        if (empty($ci['custom_selection_data'])) continue;

        $pid   = (int) ($ci['product_id'] ?? 0);
        $qkey  = $ci['custom_selection_data']['key'] ?? null;
        $flavs = (array) ($ci['custom_selection_data']['flavors'] ?? []);
        $qty   = (int) ($ci['quantity'] ?? 1);

        $qs = get_post_meta($pid, '_custom_quantity_data', true);
        $qs = is_array($qs) ? $qs : [];
        $hold = isset($qs[$qkey]['hold_qty']) ? (int) $qs[$qkey]['hold_qty'] : 1;

        $table = get_post_meta($pid, '_custom_flavor_data', true);
        $table = is_array($table) ? $table : [];

        // map slug -> row
        $idx = [];
        foreach ($table as $k => $row) if (!empty($row['flavor'])) $idx[$row['flavor']] = $row;

        $counts = array_count_values($flavs);
        foreach ($counts as $slug => $count) {
            $row   = $idx[$slug] ?? null;
            $need  = $count * $hold * $qty;
            $stock = isset($row['stock']) ? (int) $row['stock'] : 0;
            $bbo   = ($row['buy_back_order'] ?? 'no') === 'yes';

            if ($bbo || $need > $stock) { $should_inform = true; break 2; }
        }
    }

    if ($should_inform) {
        wc_add_notice(__('One or more items in your order are currently being restocked and will ship shortly. Thank you for your patience!.', 'woocommerce'), 'notice');
    }
});

// Badges in WP-Admin - start

/**
 * =============================================================
 * ADMIN — BUY BACK BADGES (robust)
 * - "Buy Back Item" beside the line item name (single order)
 * - "Buy Back Flavor" beside each matching flavor meta value
 * - "Buy Back Order" badge in Orders list (Classic & HPOS + fallback filter)
 * - Only uses order-time metas: _ms_buy_back_item, _ms_buy_back_flavors
 * =============================================================
 */

if ( ! function_exists('ms_order_has_buy_back_items') ) {
	function ms_order_has_buy_back_items( $order ) {
		if ( ! $order instanceof WC_Order ) return false;
		foreach ( $order->get_items('line_item') as $item ) {
			if ( 'yes' === $item->get_meta('_ms_buy_back_item', true) ) return true;
			$fl = $item->get_meta('_ms_buy_back_flavors', true);
			if ( is_array($fl) && !empty($fl) ) return true;
		}
		return false;
	}
}

/** -------------------------
 *  Single order – line title
 * ------------------------- */
add_filter('woocommerce_order_item_name', function ($name, $item) {
	if ( ! is_admin() ) return $name;
	if ( $item instanceof WC_Order_Item_Product && 'yes' === $item->get_meta('_ms_buy_back_item', true) ) {
		$name .= ' <span class="ms-badge ms-badge--item">Buy Back Item</span>';
	}
	return $name;
}, 50, 2);

/** ----------------------------------------------------------------------
 *  Single order – mark flavor meta that matches _ms_buy_back_flavors slugs
 * ---------------------------------------------------------------------- */
// add_filter('woocommerce_order_item_get_formatted_meta_data', function ($formatted, $item) {
// 	if ( ! is_admin() || ! ($item instanceof WC_Order_Item_Product) ) return $formatted;

// 	$slugs = $item->get_meta('_ms_buy_back_flavors', true);
// 	if ( empty($slugs) || ! is_array($slugs) ) return $formatted;

// 	$product_id = $item->get_product_id();
// 	$names_set  = [];

// 	// Resolve each slug to the *displayed* name, so comparison works.
// 	foreach ($slugs as $slug) {
// 		$slug = sanitize_title($slug);

// 		$name = '';
// 		// Use helper if available (handles split mode names)
// 		if ( function_exists('ms_split_flavor_name') ) {
// 			$parts = ms_split_flavor_name($product_id, $slug);
// 			$name  = isset($parts['prefix']) ? (string) $parts['prefix'] : '';
// 		}

// 		// Fallback: resolve via taxonomy term name
// 		if ($name === '') {
// 			if ( function_exists('ms_get_flavor_taxonomy') ) {
// 				$tax  = ms_get_flavor_taxonomy($product_id);
// 				if ( $tax && taxonomy_exists($tax) ) {
// 					$term = get_term_by('slug', $slug, $tax);
// 					if ( $term && ! is_wp_error($term) ) {
// 						$name = $term->name;
// 					}
// 				}
// 			}
// 		}

// 		if ($name === '') $name = $slug; // last resort
// 		$names_set[ mb_strtolower( wp_strip_all_tags( $name ) ) ] = true;
// 	}

// 	// Inject badge next to any meta row whose key contains "flavor"
// 	foreach ($formatted as $i => $meta) {
// 		if ( empty($meta->display_key) || empty($meta->display_value) ) continue;

// 		$key_l = mb_strtolower( trim( wp_strip_all_tags( (string) $meta->display_key ) ) );
// 		if ( strpos($key_l, 'flavor') === false ) continue; // First/Second/Third Flavor

// 		$val = trim( wp_strip_all_tags( (string) $meta->display_value ) );
// 		if ( $val !== '' && isset($names_set[ mb_strtolower($val) ]) ) {
// 			$formatted[$i]->display_value = esc_html($val) .
// 				' <span class="ms-badge ms-badge--flavor">Buy Back Flavor</span>';
// 		}
// 	}

// 	return $formatted;
// }, 50, 2);

/** --------------------------------------------------------------
 *  Orders list – show "Buy Back Order" badge by order number
 * -------------------------------------------------------------- */

if ( is_admin() ) {
	// Classic posts table
	add_action('manage_shop_order_posts_custom_column', function ($column, $post_id) {
		if ($column !== 'order_number') return;
		$order = wc_get_order($post_id);
		if ( $order && ms_order_has_buy_back_items($order) ) {
			echo ' <span class="ms-badge ms-badge--order">Buy Back Order</span>';
		}
	}, 99, 2);

	// HPOS table
	add_action('manage_woocommerce_page_wc-orders_custom_column', function ($column, $order) {
		if ($column !== 'order_number') return;
		if ( $order instanceof WC_Order && ms_order_has_buy_back_items($order) ) {
			echo ' <span class="ms-badge ms-badge--order">Buy Back Order</span>';
		}
	}, 99, 2);

	// Extra fallback (works on both classic & HPOS where available)
	add_filter('woocommerce_admin_order_number', function ($number, $order) {
		if ( $order instanceof WC_Order && ms_order_has_buy_back_items($order) ) {
			$number .= ' <span class="ms-badge ms-badge--order">Buy Back Order</span>';
		}
		return $number;
	}, 20, 2);
}

/** ---------------------------------------------
 *  Hide internal metas from the meta table UI
 * --------------------------------------------- */
add_filter('woocommerce_hidden_order_itemmeta', function($hidden){
	$hidden[] = '_ms_buy_back_item';
	$hidden[] = '_ms_buy_back_flavors';
	$hidden[] = '_ms_buy_back_names'; // if you ever store this
	$hidden[] = 'Buy Back Order';     // legacy visible label
	return $hidden;
});

/** -----------------
 *  Small admin CSS
 * ----------------- */
add_action('admin_head', function(){ ?>
	<style>
		.ms-badge{
			display:inline-block;
			margin-left:6px;
			padding:2px 8px;
			border-radius:999px;
			font-size:11px; line-height:1.6;
			font-weight:600;
			background:#d63638; color:#fff;
			vertical-align:middle; white-space:nowrap;
		}
		.ms-badge--item   { background:#cc1818; }
		.ms-badge--flavor { background:#d63638; }
		.ms-badge--order  { background:#ca4a1f; } /* orange for list badge */
	</style>
<?php });

// Badges in WP-Admin - end

/**
 * Ensure global stock checks happen on cart updates & checkout
 */
add_action( 'woocommerce_after_cart_item_quantity_update', function( $cart_item_key, $quantity, $old_quantity, $cart ) {
	ms_validate_global_flavor_stock();
}, 10, 4 );

add_action( 'woocommerce_checkout_process', function() {
	ms_validate_global_flavor_stock();
} );

/**
 * Price from selected quantity tier
 */
// add_action('woocommerce_before_calculate_totals', function($cart){
//     if (is_admin() && !defined('DOING_AJAX')) return;
//     foreach ($cart->get_cart() as $ci_key => $ci) {
//         if (!isset($ci['data']) || $ci['data']->get_type() !== 'multiple_selection') continue;
//         $key = $ci['custom_selection_data']['key'] ?? null;
//         if ($key === null) continue;
//         $qs = get_post_meta($ci['product_id'], '_custom_quantity_data', true);
//         $qs = is_array($qs) ? $qs : [];
//         $row_price = isset($qs[$key]['price']) ? (float) $qs[$key]['price'] : null;
//         if ($row_price === null || $row_price <= 0) {
//             wc_add_notice(__('One selected option is not priced. Please update your cart.', 'woocommerce'), 'error');
//             // You can choose to set a fallback or leave current price (safer to block at validation).
//             // $ci['data']->set_price( max(0.01, (float)$ci['data']->get_regular_price() ) );
//         } else {
//             $ci['data']->set_price($row_price);
//         }
//     }
// }, 20);

add_action('woocommerce_before_calculate_totals', function($cart){
  if (is_admin() && !defined('DOING_AJAX')) return;
  foreach ($cart->get_cart() as $ci) {
    if (!isset($ci['data']) || $ci['data']->get_type() !== 'multiple_selection') continue;

    $pid = (int) ($ci['product_id'] ?? 0);
    $key = $ci['custom_selection_data']['key'] ?? null;

    $qs = get_post_meta($pid, '_custom_quantity_data', true);
    $qs = is_array($qs) ? $qs : [];
    $row = $qs[$key] ?? null;

    $row_price = isset($row['price']) ? (float) $row['price'] : null;
    if ($row_price === null || $row_price <= 0) {
      wc_add_notice(__('One selected option is not priced. Please update your cart.', 'woocommerce'), 'error');
    } else {
      $ci['data']->set_price($row_price);        // keep using main Price for math
    }

    // New: set per-line weight if provided (shipping calc)
    if (isset($row['weight']) && $row['weight'] !== '') {
      $ci['data']->set_weight( (float) $row['weight'] );    // unit = store setting
    }
  }
}, 20);


/**
 * Flavor name splitting utility
 */
function ms_split_flavor_name( $product_id, $slug ) {
	$split_enabled = ( 'yes' === get_post_meta( $product_id, '_split_flavor_enabled', true ) );
	$taxonomy      = ms_get_flavor_taxonomy( $product_id );
	$term          = get_term_by( 'slug', $slug, $taxonomy );

	if ( ! $term ) {
		return array( 'prefix' => $slug, 'suffix' => '', 'full' => $slug );
	}

	$name = $term->name;
	if ( ! $split_enabled ) {
		return array( 'prefix' => $name, 'suffix' => '', 'full' => $name );
	}

	$parts  = explode( '-', $name );
	$suffix = strtolower( array_pop( $parts ) );
	$prefix = implode( '-', $parts );

	return array(
		'prefix' => $prefix,
		'suffix' => $suffix,
		'full'   => $prefix . ' ' . $suffix,
	);
}

/**
 * Cart line item name decorations (quantity, nic strength, flavors)
 */
add_filter( 'woocommerce_cart_item_name', function ( $name, $cart_item, $cart_item_key ) {
	if ( empty( $cart_item['custom_selection_data'] ) || ! is_array( $cart_item['custom_selection_data'] ) ) {
		return $name;
	}

	$custom_data = $cart_item['custom_selection_data'];

	// Quantity title
	$quantities = get_post_meta( $cart_item['product_id'], '_custom_quantity_data', true );
	$quantities = is_array( $quantities ) ? $quantities : [];
	$quantity_title = ( isset( $custom_data['key'], $quantities[ $custom_data['key'] ]['title'] ) )
		? esc_html( $quantities[ $custom_data['key'] ]['title'] )
		: '';

	// Nic strength (from first flavor if split-mode naming is used)
	$strength = '';
	if ( ! empty( $custom_data['flavors'][0] ) ) {
		$first_flavor_parts = ms_split_flavor_name( $cart_item['product_id'], $custom_data['flavors'][0] );
		$strength = ! empty( $first_flavor_parts['suffix'] ) ? esc_html( $first_flavor_parts['suffix'] ) : '';
	}

	// Dynamic base label (Flavor / Variant / etc.)
	if ( function_exists( 'ms_get_flavor_label_base' ) ) {
		$base_label = ms_get_flavor_label_base( $cart_item['product_id'] );
	} else {
		$enabled    = get_post_meta( $cart_item['product_id'], '_ms_flavor_label_enable', true ) === 'yes';
		$text       = $enabled ? trim( (string) get_post_meta( $cart_item['product_id'], '_ms_flavor_label_text', true ) ) : '';
		$base_label = rtrim( $text !== '' ? $text : __( 'Flavor', 'woocommerce' ), ':' );
	}

	// Flavor rows
	$labels       = array( 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth' );
	$flavors_html = '';
	if ( ! empty( $custom_data['flavors'] ) && is_array( $custom_data['flavors'] ) ) {
		foreach ( $custom_data['flavors'] as $i => $slug ) {
			$parts      = ms_split_flavor_name( $cart_item['product_id'], $slug );
			$ordinal    = $labels[ $i ] ?? ( $i + 1 );
			$label_text = $ordinal . ' ' . $base_label; // e.g., "First Variant"
			$flavors_html .= '<div><strong>' . esc_html( $label_text ) . ':</strong> ' . esc_html( $parts['prefix'] ) . '</div>';
		}
	}

	// Output
	$output  = '<div class="custom-cart-data" style="font-size:14px;margin-top:4px;">';
	if ( $quantity_title ) {
		$output .= '<div><strong>' . esc_html__( 'Quantity:', 'woocommerce' ) . '</strong> ' . $quantity_title . '</div>';
	}
	if ( $strength ) {
		$output .= '<div><strong>' . esc_html__( 'Nic Strength:', 'woocommerce' ) . '</strong> ' . $strength . '</div>';
	}
	$output .= $flavors_html . '</div>';

	return $name . $output;
}, 10, 3 );



/**
 * Persist custom data to order items (meta)
 */
// SINGLE callback to: (1) store raw meta, (2) add human-readable meta,
// and (3) reduce flavor stock. This will be rendered by wc_display_item_meta()
// in admin, emails, and PDF plugins.
// SINGLE callback to: (1) store raw meta, (2) add human-readable meta,
// and (3) reduce flavor stock + PERSIST Buy Back flags to the order item.
add_action('woocommerce_checkout_create_order_line_item', 'ms_on_create_order_line_item', 10, 4);
function ms_on_create_order_line_item( $item, $cart_item_key, $values, $order ) {

    // (1) keep raw
    if ( empty($values['custom_selection_data']) || !is_array($values['custom_selection_data']) ) {
        return;
    }
    if ( ! $item->get_meta('_custom_selection_data', true) ) {
        $item->add_meta_data('_custom_selection_data', $values['custom_selection_data'], true);
    }

    $custom     = $values['custom_selection_data'];
    $product_id = (int) ($values['product_id'] ?? $item->get_product_id());
    $order_qty  = (int) ($values['quantity'] ?? $item->get_quantity());

    $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
    $quantities = is_array($quantities) ? $quantities : [];

    $flavors_table = get_post_meta($product_id, '_custom_flavor_data', true);
    $flavors_table = is_array($flavors_table) ? $flavors_table : [];

    // === Dynamic base label ("Flavor" / "Variant" / etc.) ===
    if ( function_exists('ms_get_flavor_label_base') ) {
        $base_label = ms_get_flavor_label_base( $product_id );
    } else {
        $enabled    = get_post_meta($product_id, '_ms_flavor_label_enable', true) === 'yes';
        $text       = $enabled ? trim((string) get_post_meta($product_id, '_ms_flavor_label_text', true)) : '';
        $base_label = rtrim( $text !== '' ? $text : __('Flavor','woocommerce'), ':' );
    }

    // (2) readable meta (Quantity / Nic Strength / First..Tenth {BaseLabel})
    if ( isset($custom['key'], $quantities[$custom['key']]['title']) && ! $item->get_meta('Quantity', true) ) {
        $item->add_meta_data('Quantity', (string) $quantities[$custom['key']]['title'], true);
    }
    if ( isset($quantities[$custom['key']]['weight']) && $quantities[$custom['key']]['weight'] !== '' ) {
        $item->add_meta_data('Weight', wc_format_weight((float)$quantities[$custom['key']]['weight']), true);
    }
    if ( ! empty($custom['flavors'][0]) ) {
        $first = ms_split_flavor_name($product_id, $custom['flavors'][0]);
        if ( ! empty($first['suffix']) && ! $item->get_meta('Nic Strength', true) ) {
            $item->add_meta_data('Nic Strength', $first['suffix'], true);
        }
    }

    $labels = array('First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth');

    // Collect which slugs were Buy Back / short at order time
    $buy_back_flavor_slugs = array();

    // Build quick index slug -> row
    $index = [];
    foreach ($flavors_table as $k => $row) {
        if (!empty($row['flavor'])) $index[$row['flavor']] = $k;
    }

    if ( ! empty($custom['flavors']) && is_array($custom['flavors']) ) {
        foreach ($custom['flavors'] as $i => $slug) {
            $parts = ms_split_flavor_name($product_id, $slug);
            $label = ($labels[$i] ?? ($i+1).'th') . ' ' . $base_label;

            if ( ! $item->get_meta($label, true) ) {
                // Tag if Buy Back at order-time
                $is_bbo_flavor = false;
                if (isset($index[$slug])) {
                    $row = $flavors_table[$index[$slug]] ?? null;
                    if ($row && ($row['buy_back_order'] ?? 'no') === 'yes') {
                        $is_bbo_flavor = true;
                        $buy_back_flavor_slugs[] = $slug;
                    }
                }

                $flavor_name = $parts['prefix'];
                if ($is_bbo_flavor) {
                    $flavor_name .= ' ' . '<span style="color:#fff;background:#d63638;padding:1px 6px;border-radius:8px;font-size:10px;margin-left:4px;">'
                                  . esc_html__('Buy Back', 'woocommerce') . '</span>';
                }
                $item->add_meta_data($label, $flavor_name, true);
            }
        }
    }

    // (3) reduce/mark Buy Back (also mark if stock was insufficient)
    $hold_qty = isset($custom['key'], $quantities[$custom['key']]['hold_qty']) ? (int)$quantities[$custom['key']]['hold_qty'] : 1;

    $is_buy_back_line = false;

    if ( ! empty($custom['flavors']) ) {
        $counts = array_count_values( (array) $custom['flavors'] );

        foreach ($counts as $slug => $count) {
            if ( ! isset($index[$slug]) ) continue;

            $k      = $index[$slug];
            $row    = $flavors_table[$k];
            $need   = $count * $hold_qty * $order_qty;
            $stock  = isset($row['stock']) ? (int) $row['stock'] : 0;
            $bbo    = ($row['buy_back_order'] ?? 'no') === 'yes';

            // Line is Buy Back if any flavor is Buy Back OR need exceeds stock.
            if ($bbo || $need > $stock) {
                $is_buy_back_line = true;
                if ($need > $stock) {
                    $buy_back_flavor_slugs[] = $slug;
                }
            }

            // Keep your existing stock math
            $flavors_table[$k]['stock'] = $bbo ? ($stock - $need) : max(0, $stock - $need);
        }

        update_post_meta($product_id, '_custom_flavor_data', $flavors_table);
    }

    // === PERSISTENT FLAGS (order-time, never change later) ===
    if ($is_buy_back_line) {
        // (A) Permanent boolean on the item
        $item->update_meta_data('_ms_buy_back_item', 'yes');

        // (B) Permanent list of the exact flavor slugs that were Buy Back / short at order-time
        $buy_back_flavor_slugs = array_values(array_unique(array_map('sanitize_title', $buy_back_flavor_slugs)));
        if (!empty($buy_back_flavor_slugs)) {
            $item->update_meta_data('_ms_buy_back_flavors', $buy_back_flavor_slugs);
        }

        // (C) Optional visible label (legacy) + order-level flag/note
        if (!$item->get_meta('Buy Back Order', true)) {
            $item->add_meta_data('Buy Back Order', 'Yes', true);
        }
        $order->update_meta_data('_ms_has_buy_back', 'yes');
        $order->add_order_note(__('This order contains Buy Back items (will fulfill as stock arrives).', 'woocommerce'));
    }
}


/**
 * Hide Buy Back labels/fields from customer views (My Account, Thank You, Emails),
 * but keep showing them in WP Admin.
 */
/**
 * Hide Buy Back labels/fields from all customer-facing contexts:
 * - My Account order view
 * - Thank you page
 * - Customer emails
 * - PDF Invoices
 * Admin screens still show them.
 */
add_filter('woocommerce_order_item_get_formatted_meta_data', function ($formatted, $item) {
    if ( is_admin() ) {
        return $formatted; // Keep admin view intact
    }

    $out = [];
    foreach ($formatted as $m) {
        $key = isset($m->key) ? (string) $m->key : '';

        // Hide "Buy Back Order" completely
        if ($key === 'Buy Back Order') {
            continue;
        }

        // Strip Buy Back badge spans from flavor values
        if (preg_match('/Flavor$/', $key)) {
            if (isset($m->display_value)) {
                $m->display_value = wp_strip_all_tags((string) $m->display_value);
            }
            if (isset($m->value)) {
                $m->value = wp_strip_all_tags((string) $m->value);
            }
        }

        $out[] = $m;
    }
    return $out;
}, 10, 2);

/**
 * Extra safeguard: also hide "Buy Back" metas from invoice plugins that may not
 * use woocommerce_order_item_get_formatted_meta_data.
 */
add_filter('woocommerce_hidden_order_itemmeta', function ($hidden) {
    $hidden[] = 'Buy Back Order';
    $hidden[] = '_ms_buy_back_item';
    $hidden[] = '_ms_buy_back_flavors';
    return $hidden;
});



add_filter('woocommerce_admin_order_number', function($order_number, $order){
    if ($order->get_meta('_ms_has_buy_back') === 'yes') {
        $order_number .= ' <span style="display:inline-block;padding:2px 6px;border-radius:10px;background:#d63638;color:#fff;font-size:11px;line-height:1;">'
                       . esc_html__('Buy Back', 'woocommerce') . '</span>';
    }
    return $order_number;
}, 10, 2);



/**
 * Make Woo REST /orders include our Multiple Selection details so the Woo mobile app shows them.
 * - REST-only (no DB writes)
 * - Adds Quantity/Nic Strength/First..Tenth Flavor to line_item meta_data if missing
 * - (Optional) Append a comma-separated summary to REST item name
 *
 * Opt-in (recommended if the app still ignores meta):
 *   define('MS_WOO_APP_APPEND_NAME', true);  // in wp-config.php
 */

if ( ! defined('MS_WOO_APP_APPEND_NAME') ) {
    define('MS_WOO_APP_APPEND_NAME', false); // default: meta only, no name change
}

function ms_rest_enrich_order_items($response, $order, $request) {
    if ( is_wp_error($response) ) return $response;
    if ( ! defined('REST_REQUEST') || ! REST_REQUEST ) return $response;

    $data = $response->get_data();
    if ( empty($data['line_items']) ) return $response;

    // Map line item ID -> index in REST payload
    $idx_by_id = [];
    foreach ($data['line_items'] as $i => $li) {
        if ( isset($li['id']) ) $idx_by_id[(int)$li['id']] = $i;
    }

    foreach ( $order->get_items('line_item') as $item ) {
        $iid = (int) $item->get_id();
        if ( ! isset($idx_by_id[$iid]) ) continue;

        $custom = $item->get_meta('_custom_selection_data');
        if ( empty($custom) || ! is_array($custom) ) continue; // nothing to show

        $product    = $item->get_product();
        $product_id = $product ? $product->get_id() : 0;

        $i = $idx_by_id[$iid];
        if ( empty($data['line_items'][$i]['meta_data']) || ! is_array($data['line_items'][$i]['meta_data']) ) {
            $data['line_items'][$i]['meta_data'] = [];
        }
        $meta =& $data['line_items'][$i]['meta_data'];

        $has_key = static function ($key) use ($meta) {
            foreach ($meta as $m) {
                if ( isset($m['key']) && strcasecmp($m['key'], $key) === 0 ) return true;
            }
            return false;
        };
        $add_meta = static function ($key, $value) use (&$meta, $has_key) {
            $value = (string) $value;
            if ($value === '' || $has_key($key)) return;
            $meta[] = [
                'key'           => $key,
                'value'         => $value,
                'display_key'   => $key,
                'display_value' => $value,
            ];
        };

        // Quantity title (e.g., "3pc")
        $qtitle = '';
        $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
        if ( is_array($quantities) && isset($custom['key'], $quantities[$custom['key']]['title']) ) {
            $qtitle = (string) $quantities[$custom['key']]['title'];
            $add_meta('Quantity', $qtitle);
        }

        // Nic strength from 1st flavor suffix (split mode)
        if ( ! empty($custom['flavors'][0]) ) {
            $first = ms_split_flavor_name($product_id, $custom['flavors'][0]);
            if ( ! empty($first['suffix']) ) {
                $add_meta('Nic Strength', $first['suffix']);
            }
        }

        // --- Dynamic base label ("Flavor" / "Variant" / etc.) ---
        if ( function_exists('ms_get_flavor_label_base') ) {
            $base_label = ms_get_flavor_label_base( $product_id );
        } else {
            $enabled = get_post_meta($product_id, '_ms_flavor_label_enable', true) === 'yes';
            $text    = $enabled ? trim((string) get_post_meta($product_id, '_ms_flavor_label_text', true)) : '';
            $base_label = rtrim( $text !== '' ? $text : __('Flavor','woocommerce'), ':' );
        }

        // Flavor rows (prefix part)
        $labels = ['First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth'];
        $flavor_names = [];
        foreach ( (array) ($custom['flavors'] ?? []) as $n => $slug ) {
            $parts   = ms_split_flavor_name($product_id, $slug);
            $ordinal = $labels[$n] ?? ($n + 1) . 'th';
            $label   = $ordinal . ' ' . $base_label; // e.g., "Second Variant"
            $add_meta($label, $parts['prefix']);
            $flavor_names[] = $parts['prefix'];
        }

        // (Optional) append readable summary to REST item name ONLY
        if ( MS_WOO_APP_APPEND_NAME ) {
            $tokens = array_filter(array_merge(
                $qtitle !== '' ? [$qtitle] : [],
                $flavor_names
            ), 'strlen');

            if ( $tokens ) {
                $suffix = ' — ' . implode(', ', $tokens);
                if ( strpos($data['line_items'][$i]['name'], $suffix) === false ) {
                    $data['line_items'][$i]['name'] = rtrim($data['line_items'][$i]['name']) . $suffix;
                }
            }
        }
    }

    $response->set_data($data);
    return $response;
}


// Hook both filter names for WooCommerce version compatibility (some use *_object).
add_filter('woocommerce_rest_prepare_shop_order',        'ms_rest_enrich_order_items', 20, 3);
add_filter('woocommerce_rest_prepare_shop_order_object', 'ms_rest_enrich_order_items', 20, 3);


/**
 * Price HTML on loops/single (min price display kept)
 */
add_filter('woocommerce_get_price_html', function($price, $product){
    if ($product->get_type() !== 'multiple_selection') return $price;

    $qs = get_post_meta($product->get_id(), '_custom_quantity_data', true);
    if (!is_array($qs) || empty($qs)) return $price;

    // pick the row with the lowest effective price
    $min_row = null;
    foreach ($qs as $row) {
        // Be defensive about missing keys
        $p = isset($row['price']) ? (float)$row['price'] : INF;
        if (!isset($min_row) || $p < (isset($min_row['price']) ? (float)$min_row['price'] : INF)) {
            $min_row = $row;
        }
    }
    if (!$min_row || !isset($min_row['price'])) return $price;

    $p = (float) $min_row['price'];
    $r = (isset($min_row['regular_price']) && $min_row['regular_price'] !== '' ) ? (float)$min_row['regular_price'] : 0;

    if ($r > $p) {
        // sale style: regular crossed, then sale
        return wc_format_sale_price( wc_price($r), wc_price($p) );
    }
    return wc_price($p);
}, 10, 2);


/**
 * Change loop button text & behavior
 */
add_filter( 'woocommerce_product_add_to_cart_text', function( $text, $product ) {
	if ( 'multiple_selection' === $product->get_type() ) {
		if ( is_shop() || is_product_category() || is_product_tag() ) {
			return __( 'Select Options', 'woocommerce' );
		}
	}
	return $text;
}, 10, 2 );

add_filter( 'woocommerce_loop_add_to_cart_link', function( $button, $product ) {
	if ( 'multiple_selection' === $product->get_type() ) {
		if ( is_shop() || is_product_category() || is_product_tag() ) {
			$url   = get_permalink( $product->get_id() );
			$label = __( 'Select Options', 'woocommerce' );
			return '<a href="' . esc_url( $url ) . '" class="button select-options">' . esc_html( $label ) . '</a>';
		}
	}
	return $button;
}, 10, 2 );

/**
 * ---------------------------------------------------------------------
 * Restock flavors on cancelled/refunded/failed
 * ---------------------------------------------------------------------
 */
add_action( 'woocommerce_order_status_cancelled', 'ms_restock_flavors_on_status', 10, 2 );
add_action( 'woocommerce_order_status_refunded',  'ms_restock_flavors_on_status', 10, 2 );
add_action( 'woocommerce_order_status_failed',    'ms_restock_flavors_on_status', 10, 2 );

function ms_restock_flavors_on_status( $order_id, $order = null ) {
	if ( ! $order ) {
		$order = wc_get_order( $order_id );
	}
	if ( ! $order ) {
		return;
	}

	// Prevent double restock
	if ( 'yes' === $order->get_meta( '_ms_flavors_restocked' ) ) {
		return;
	}

	foreach ( $order->get_items() as $item ) {
		$custom_data = $item->get_meta( '_custom_selection_data' );
		if ( ! $custom_data || ! isset( $custom_data['key'], $custom_data['flavors'] ) ) {
			continue;
		}

		$product_id = $item->get_product_id();
		$quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
		if ( ! is_array( $quantities ) ) {
			$quantities = array();
		}
		$hold_qty = 1;
		if ( isset( $quantities[ $custom_data['key'] ] ) ) {
			$hold_qty = intval( $quantities[ $custom_data['key'] ]['hold_qty'] );
		}

		$flavor_counts = array_count_values( $custom_data['flavors'] );
		$order_qty     = $item->get_quantity();

		$flavors = get_post_meta( $product_id, '_custom_flavor_data', true );
		if ( ! is_array( $flavors ) ) {
			$flavors = array();
		}

		foreach ( $flavors as $k => $flavor ) {
			$slug = $flavor['flavor'] ?? '';
			if ( isset( $flavor_counts[ $slug ] ) ) {
				$restock_amount       = $flavor_counts[ $slug ] * $hold_qty * $order_qty;
				$flavors[ $k ]['stock'] = intval( $flavor['stock'] ) + $restock_amount;
			}
		}
		update_post_meta( $product_id, '_custom_flavor_data', $flavors );
	}

	$order->update_meta_data( '_ms_flavors_restocked', 'yes' );
	$order->save();
}

/**
 * ---------------------------------------------------------------------
 * Notify Me Modal & Handlers
 * ---------------------------------------------------------------------
 */
add_action( 'wp_footer', function () {
	if ( is_product() ) :
		?>
		<div id="notifyModal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.6);z-index:9999;align-items:center;justify-content:center;">
			<div class="notify-modal-content" style="background:#fff;">
				<button class="notify-close" type="button" onclick="jQuery('#notifyModal').hide()" style="margin-left:10px;">X</button>
				<h3 style="margin-top:0;"><?php echo esc_html__( 'Notify Me When Instock', 'woocommerce' ); ?></h3>
				<p id="notifyProductInfo"></p>
				<form id="notifyForm">
					<input type="text" name="name" placeholder="<?php echo esc_attr__( 'Your Name', 'woocommerce' ); ?>" required style="width:100%;margin-bottom:10px;"><br>
					<input type="email" name="email" placeholder="<?php echo esc_attr__( 'Your Email', 'woocommerce' ); ?>" required style="width:100%;margin-bottom:10px;"><br>
					<input type="hidden" name="product_id" id="notifyProductId">
					<input type="hidden" name="flavor_name" id="notifyFlavorName">
					<input type="hidden" name="security" id="ms_notify_form_nonce" value="<?php echo esc_attr( wp_create_nonce( 'ms_notify_nonce' ) ); ?>">
					<button type="submit" style="background:#0073aa;color:#fff;padding:8px 12px;border:none;cursor:pointer;"><?php echo esc_html__( 'Send', 'woocommerce' ); ?></button>
				</form>
			</div>
		</div>

		<script>
		document.addEventListener("DOMContentLoaded", function () {
			document.addEventListener("change", function (e) {
				if (e.target && e.target.id.startsWith("flavor-select-")) {
					let selected = e.target.options[e.target.selectedIndex];
					let flavorText = selected.textContent;
					let flavorValue = selected.value;

					let existingBtn = e.target.parentNode.querySelector(".notifyMeBtn");
					if (existingBtn) existingBtn.remove();

					if (flavorText.includes("(Out of stock)")) {
						let btn = document.createElement("button");
						btn.type = "button";
						btn.className = "notifyMeBtn";
						btn.textContent = "Notify Me";
						btn.style.cssText = "margin-top:5px;background:#0073aa;color:#fff;padding:5px 10px;border:none;cursor:pointer;";
						e.target.insertAdjacentElement("afterend", btn);

						btn.addEventListener("click", function () {
							document.getElementById("notifyFlavorName").value = flavorValue || flavorText;
							document.getElementById("notifyProductId").value = "<?php echo esc_js( get_the_ID() ); ?>";
							document.getElementById("notifyProductInfo").textContent = "Notify for " + flavorText;
							document.getElementById("notifyModal").style.display = "flex";
						});
					}
				}
			});

			document.getElementById('notifyForm').addEventListener('submit', function(e) {
				e.preventDefault();

				let formData = new FormData(this);
				formData.append('action', 'notify_me_email');

				fetch('<?php echo esc_url( admin_url( "admin-ajax.php" ) ); ?>', {
					method: 'POST',
					body: formData
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						alert('Notification request sent successfully!');
					} else {
						alert(data.data || 'Failed to send notification. Please try again.');
					}
					document.getElementById("notifyModal").style.display = "none";
				})
				.catch(err => {
					console.error(err);
					alert('Error sending notification.');
				});
			});
		});
		</script>

		<style>
		.notifyMeBtn {
			height:35px;width:auto;display:table;margin:15px 0!important;background-color:#f50133!important;color:#fff!important;font-weight:500;text-transform:uppercase;padding:0 25px!important;border-radius:50px;position:relative;
		}
		.notifyMeBtn::before {
			content:"";width:15px;height:15px;border-radius:100px;position:absolute;background-color:#fff;left:6px;top:30%;
		}
		.notify-modal-content {
			width:40%;padding:20px;position:relative;border-radius:15px;
		}
		.notify-modal-content button.notify-close {
			margin:0;position:absolute;z-index:10;right:-5px;top:-5px;height:30px;width:30px;font-size:16px;background:#f50133;border:none;color:#fff;font-weight:bold;border-radius:50px;padding:0!important;box-shadow:0 0 3px #000;
		}
		#notifyForm input[type="text"], #notifyForm input[type="email"]{
			height:40px;width:100%;padding:0 15px;color:#333;font-size:14px;line-height:40px;border-radius:50px;box-shadow:none;
		}
		#notifyForm textarea {height:50px;width:100%;padding:0 15px;color:#333;font-size:15px;line-height:40px;border-radius:50px;box-shadow:none;}
		#notifyForm button {border:none;cursor:pointer;height:35px;width:auto;display:table;margin:0!important;background-color:#f50133!important;color:#fff!important;font-weight:500;text-transform:uppercase;padding:0 25px!important;border-radius:50px;position:relative;transition:all .3s;}
		#notifyForm button:hover{background-color:#000!important;color:#fff!important;transition:all .3s;}
		@media screen and (max-width:480px){ .notify-modal-content { width:93%; padding:20px 15px; } }
		</style>
		<?php
	endif;
} );

/**
 * DB table creation (kept from original)
 */
function ms_create_notify_table() {
	global $wpdb;
	$table_name      = $wpdb->prefix . 'ms_notify_requests';
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS $table_name (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(255) NOT NULL,
		email varchar(255) NOT NULL,
		product_id bigint(20) unsigned NOT NULL,
		flavor varchar(255) NOT NULL,
		status varchar(20) DEFAULT 'pending',
		submitted_at datetime DEFAULT CURRENT_TIMESTAMP,
		notified_at datetime DEFAULT NULL,
		PRIMARY KEY (id)
	) $charset_collate;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

function ms_check_and_update_notify_table() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'ms_notify_requests';

	$columns      = $wpdb->get_results( "SHOW COLUMNS FROM $table_name", ARRAY_A );
	$column_names = wp_list_pluck( $columns, 'Field' );

	if ( ! in_array( 'status', $column_names, true ) ) {
		$wpdb->query( "ALTER TABLE $table_name ADD COLUMN status varchar(20) DEFAULT 'pending'" ); // phpcs:ignore WordPress.DB
	}
	if ( ! in_array( 'notified_at', $column_names, true ) ) {
		$wpdb->query( "ALTER TABLE $table_name ADD COLUMN notified_at datetime DEFAULT NULL" ); // phpcs:ignore WordPress.DB
	}
}
add_action( 'plugins_loaded', 'ms_check_and_update_notify_table' );

/**
 * AJAX: store notify request (secured with nonce)
 */
add_action( 'wp_ajax_notify_me_email', 'ms_notify_me_email' );
add_action( 'wp_ajax_nopriv_notify_me_email', 'ms_notify_me_email' );

function ms_notify_me_email() {
	check_ajax_referer( 'ms_notify_nonce', 'security' );

	global $wpdb;
	$table_name = $wpdb->prefix . 'ms_notify_requests';

	$name        = sanitize_text_field( $_POST['name'] ?? '' );
	$email       = sanitize_email( $_POST['email'] ?? '' );
	$flavor      = sanitize_text_field( $_POST['flavor_name'] ?? '' );
	$product_id  = intval( $_POST['product_id'] ?? 0 );
	if ( empty( $name ) || empty( $email ) || empty( $flavor ) || empty( $product_id ) ) {
		wp_send_json_error( 'Invalid form data.' );
	}
	$product_title = get_the_title( $product_id );

	$exists = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM $table_name WHERE email = %s AND product_id = %d AND flavor = %s",
			$email,
			$product_id,
			$flavor
		)
	);

	if ( ! $exists ) {
		$wpdb->insert(
			$table_name,
			array(
				'name'       => $name,
				'email'      => $email,
				'product_id' => $product_id,
				'flavor'     => $flavor,
			),
			array( '%s', '%s', '%d', '%s' )
		);
	}

	$admin_email = get_option( 'admin_email' );
	$subject     = "Notify Me Request - {$product_title}";
	$body        = wp_kses_post(
		"
		<h2>Notify Me Request</h2>
		<p><strong>Name:</strong> {$name}</p>
		<p><strong>Email:</strong> {$email}</p>
		<p><strong>Flavor:</strong> {$flavor}</p>
		<p><strong>Product:</strong> {$product_title}</p>"
	);
	$headers     = array(
		'Content-Type: text/html; charset=UTF-8',
		'From: ' . get_bloginfo('name') . ' <' . trim($admin_email) . '>',
	);

	$sent = wp_mail( $admin_email, $subject, $body, $headers );
	if ( ! $sent ) {
		wp_send_json_error( 'Failed to send email. Please check mail settings.' );
	} else {
		wp_send_json_success( 'Notification request sent to admin.' );
	}
}

/**
 * Remove notify duplicates (kept)
 */
function ms_remove_notify_duplicates() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'ms_notify_requests';
	$wpdb->query( "
		DELETE t1 FROM $table_name t1
		INNER JOIN $table_name t2 
		WHERE t1.id < t2.id 
		  AND t1.email = t2.email 
		  AND t1.product_id = t2.product_id 
		  AND t1.flavor = t2.flavor
	" ); // phpcs:ignore WordPress.DB
}

/**
 * Auto-trigger Notify Me emails when flavor stock is updated
 */
add_filter( 'update_post_metadata', function ( $check, $object_id, $meta_key, $meta_value ) {
	if ( '_custom_flavor_data' !== $meta_key ) {
		return $check;
	}

	$old_flavors = get_post_meta( $object_id, '_custom_flavor_data', true );
	$new_flavors = is_array( $meta_value ) ? $meta_value : array();

	$old_stock_map = array();
	if ( is_array( $old_flavors ) ) {
		foreach ( $old_flavors as $old ) {
			$old_stock_map[ $old['flavor'] ] = intval( $old['stock'] );
		}
	}

	foreach ( $new_flavors as $flavor ) {
		$slug             = $flavor['flavor'];
		$new_stock        = intval( $flavor['stock'] );
		$old_stock        = isset( $old_stock_map[ $slug ] ) ? $old_stock_map[ $slug ] : 0;
		$buy_back_enabled = ( $flavor['buy_back_order'] ?? 'no' ) === 'yes';

		if ( ( $old_stock <= 0 && $new_stock > 0 ) || $buy_back_enabled ) {
			error_log( "Notify Triggered for Flavor: $slug (was $old_stock, now $new_stock)" );
			ms_send_notify_emails_for_flavor( $object_id, $slug );
		}
	}

	return $check;
}, 10, 4 );

function ms_send_notify_emails_for_flavor( $product_id, $flavor_slug ) {
	global $wpdb;

	$table_name    = $wpdb->prefix . 'ms_notify_requests';
	$product_title = get_the_title( $product_id );

	// Build a product URL with helpful params (you can read these in JS to preselect the flavor)
	$base_url = get_permalink( $product_id );
	$buy_url  = add_query_arg(
		array(
			'ms_flavor' => rawurlencode( $flavor_slug ),
			'utm_source' => 'restock',
			'utm_medium' => 'email',
			'utm_campaign' => 'ms-flavor-restock',
		),
		$base_url
	);

	$pending_requests = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM $table_name WHERE product_id = %d AND flavor = %s AND status = 'pending'",
			$product_id,
			$flavor_slug
		)
	);

	foreach ( $pending_requests as $req ) {

		$subject = sprintf( 'Restock Notification: %s', $product_title );

		// Simple, email-client-friendly button with inline styles
		$message = '
			<div style="font-family:Arial,Helvetica,sans-serif;line-height:1.5;color:#222;">
				<h2 style="margin:0 0 10px 0;">Good news!</h2>
				<p style="margin:0 0 12px 0;">
					The flavor <strong>' . esc_html( $flavor_slug ) . '</strong> for
					<strong>' . esc_html( $product_title ) . '</strong> is now available.
				</p>
				<p style="margin:0 0 18px 0;">You can order it now:</p>
				<p style="margin:0 0 18px 0;">
					<a href="' . esc_url( $buy_url ) . '" target="_blank"
					   style="display:inline-block;padding:10px 18px;text-decoration:none;
							  background:#2271b1;border-radius:4px;color:#fff;font-weight:bold;">
						Buy Now
					</a>
				</p>
			</div>';

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		wp_mail( $req->email, $subject, $message, $headers );

		// Mark this request as notified
		$wpdb->update(
			$table_name,
			array(
				'status'      => 'notified',
				'notified_at' => current_time( 'mysql' ),
			),
			array( 'id' => $req->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}
}

/**
 * Admin JS product-type toggle (kept)
 */
add_action( 'admin_footer', function() {
	global $post_type;
	if ( 'product' === $post_type ) : ?>
		<script>
		jQuery(function($){
			$('#product-type').on('change', function() {
				if ($(this).val() === 'multiple_selection') {
					$('.show_if_multiple_selection').show();
				} else {
					$('.show_if_multiple_selection').hide();
				}
			}).trigger('change');
		});
		</script>
	<?php
	endif;
} );

/**
 * Enable public archives for all pa_* taxonomies (kept)
 */
add_action( 'init', function() {
	if ( ! ms_wc_is_active() ) {
		return;
	}
	global $wp_taxonomies;
	foreach ( $wp_taxonomies as $taxonomy => $object ) {
		if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
			$wp_taxonomies[ $taxonomy ]->public  = true;
			$wp_taxonomies[ $taxonomy ]->rewrite = array(
				'slug'       => str_replace( 'pa_', '', $taxonomy ),
				'with_front' => false,
			);
		}
	}
}, 20 );


// Pattern A: Signed payload in URL (enable if MS_CART_RESTORE_MODE === 'signed')
function ms_build_restore_url(array $lines){
    $json = wp_json_encode($lines);
    $data = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    $sig  = hash_hmac('sha256', $data, AUTH_SALT);
    return add_query_arg(['ms_restore'=>'1','ms_data'=>$data,'ms_sig'=>$sig], wc_get_cart_url());
}
add_action('template_redirect', function(){
    if (MS_CART_RESTORE_MODE !== 'signed') return;
    if (empty($_GET['ms_restore']) || empty($_GET['ms_data']) || empty($_GET['ms_sig'])) return;

    $data = sanitize_text_field($_GET['ms_data']);
    $sig  = sanitize_text_field($_GET['ms_sig']);
    if (!hash_equals(hash_hmac('sha256', $data, AUTH_SALT), $sig)) {
        wc_add_notice(__('Invalid restore link.', 'woocommerce'), 'error');
        wp_safe_redirect(wc_get_cart_url()); exit;
    }
    $json  = base64_decode(strtr($data, '-_', '+/'));
    $lines = json_decode($json, true);
    if (!is_array($lines)) { wc_add_notice(__('Could not restore cart.', 'woocommerce'), 'error'); wp_safe_redirect(wc_get_cart_url()); exit; }

    WC()->cart->empty_cart();
    foreach($lines as $line){ ms_restore_add_line($line); }

    if (WC()->cart->is_empty()) wc_add_notice(__('Please reconfigure your item.', 'woocommerce'), 'notice');
    wp_safe_redirect(wc_get_cart_url()); exit;
});

// Pattern B: Tokenized lookup (enable if MS_CART_RESTORE_MODE === 'token')
function ms_save_cart_snapshot(array $lines){
    $token = wp_generate_uuid4();
    set_transient('ms_restore_'.$token, $lines, WEEK_IN_SECONDS);
    return add_query_arg(['ms_restore_token'=>$token], wc_get_cart_url());
}

add_action('template_redirect', function(){
    if (MS_CART_RESTORE_MODE !== 'token') return;
    if (empty($_GET['ms_restore_token'])) return;

    $token = sanitize_text_field($_GET['ms_restore_token']);
    $lines = get_transient('ms_restore_'.$token);
    delete_transient('ms_restore_'.$token);

    if (!is_array($lines)) { wc_add_notice(__('Restore link expired.', 'woocommerce'), 'error'); wp_safe_redirect(wc_get_cart_url()); exit; }

    WC()->cart->empty_cart();
    foreach($lines as $line){ ms_restore_add_line($line); }

    if (WC()->cart->is_empty()) wc_add_notice(__('Please reconfigure your item.', 'woocommerce'), 'notice');
    wp_safe_redirect(wc_get_cart_url()); exit;
});



/**
 * External admin pages & alerts (kept)
 */
require_once __DIR__ . '/ms-flavor-stock-report.php';
require_once __DIR__ . '/ms-flavor-sales-report.php';
require_once plugin_dir_path( __FILE__ ) . 'ms-low-stock-alert.php';
require_once plugin_dir_path( __FILE__ ) . 'ms-notify-requests-page.php';
// require_once plugin_dir_path( __FILE__ ) . 'ms-invoice.php';
// require_once plugin_dir_path( __FILE__ ) . 'ms-discount.php';
// require_once plugin_dir_path( __FILE__ ) . 'ms-buy-x-get-y-addon.php';
require_once plugin_dir_path( __FILE__ ) . 'ms-bundle-products.php';
require_once plugin_dir_path(__FILE__) . 'te-product-cost-price.php';  // for cost price handling


