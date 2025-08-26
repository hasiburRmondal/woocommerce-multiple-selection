<?php
/**
 * Plugin Name: WooCommerce Multiple Selection Product Type (Dynamic Attribute)
 * Description: Adds a custom product type with repeatable quantity and dynamic attribute (flavor/option) selection, per-flavor stock/backorder logic, and "Notify Me" workflow.
 * Version: 2.7.9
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
define( 'MS_WC_MULTI_SELECTION_VERSION', '2.7.9' );
define( 'MS_WC_MULTI_SELECTION_FILE', __FILE__ );
define( 'MS_WC_MULTI_SELECTION_DIR', plugin_dir_path( __FILE__ ) );
define( 'MS_WC_MULTI_SELECTION_URL', plugin_dir_url( __FILE__ ) );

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
add_action('plugins_loaded', function () {
  if (!is_admin()) return;

  if (!class_exists('\YahnisElsts\PluginUpdateChecker\v5\PucFactory')) {
    require_once __DIR__ . '/inc/ms-plugin-update-checker/plugin-update-checker.php';
  }

  $checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
    'https://github.com/hasiburRmondal/woocommerce-multiple-selection',   // <-- put your real repo URL
    __FILE__,
    'multiple-selection-product-type'  // your plugin slug/folder name
  );

  // If your repo uses "main":
  $checker->setBranch('main');

  if ($api = $checker->getVcsApi()) {
    $api->enableReleaseAssets();
    if (function_exists('ms_get_github_token') && ($t = ms_get_github_token())) {
      $api->setAuthentication($t);    // token optional for public, required for private
    }
  }
});


add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    if (ms_get_github_token()) return;

    $url = admin_url('admin.php?page=wms-licence');
    echo '<div class="notice notice-warning"><p>'
        . esc_html__('WMSP updates are disabled until you add a GitHub token.', 'woocommerce-multiple-selection')
        . ' <a href="' . esc_url($url) . '">' . esc_html__('Add token now', 'woocommerce-multiple-selection') . '</a>'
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

add_action( 'woocommerce_product_data_panels', function() {
	global $post;
	$product_id       = $post->ID;
	$taxonomies       = wc_get_attribute_taxonomies();
	$selected         = get_post_meta( $product_id, '_custom_flavor_taxonomy', true );
	$taxonomy         = $selected ?: 'pa_flavors';
	$flavors          = $taxonomy ? get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	) : array();
	$saved_quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
	if ( ! is_array( $saved_quantities ) ) {
		$saved_quantities = array();
	}
	$saved_flavors = get_post_meta( $product_id, '_custom_flavor_data', true );
	if ( ! is_array( $saved_flavors ) ) {
		$saved_flavors = array();
	}
	$admin_terms_nonce = wp_create_nonce( 'ms_admin_terms_nonce' );
	?>
	<div id="custom_variations_data" class="panel woocommerce_options_panel">
		<div class="options_group">
			<p class="form-field custom_flavor_taxonomy_field show_if_multiple_selection">
				<label for="custom_flavor_taxonomy"><?php esc_html_e( 'Flavor Attribute', 'woocommerce' ); ?></label>
				<select id="custom_flavor_taxonomy" name="custom_flavor_taxonomy" style="min-width:180px;">
					<option value=""><?php esc_html_e( 'Select an attribute taxonomy', 'woocommerce' ); ?></option>
					<?php foreach ( $taxonomies as $tax ) : ?>
						<option value="pa_<?php echo esc_attr( $tax->attribute_name ); ?>" <?php selected( $selected, 'pa_' . $tax->attribute_name ); ?>>
							<?php echo esc_html( $tax->attribute_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>

			<script>
			jQuery(function($){
				$('#product-type').on('change', function() {
					$('.custom_flavor_taxonomy_field').toggle($(this).val() === 'multiple_selection');
				}).trigger('change');
				$('#custom_flavor_taxonomy').on('change', function() {
					if ($('#flavor-repeater tbody tr').length > 0) {
						if (!confirm('Changing the Flavor Attribute will remove all current Flavor Options. Do you want to proceed?')) {
							this.value = this.defaultValue || '';
							return false;
						}
					}
					$('#flavor-repeater tbody').empty();
					$('#custom_flavor_data').val('');
					$('#bulk-flavor-select').val(null).trigger('change');
					$('#bulk-flavor-select-stock').val('');
					this.defaultValue = this.value;
				});
			});
			</script>

			<p><strong><?php esc_html_e( 'Quantity Options', 'woocommerce' ); ?></strong></p>
			<table id="quantity-repeater" class="widefat">
				<thead>
					<tr><th style="width:28px;">↕</th><th>Title</th><th>Display Flavor</th><th>Qty/Flavor</th><th>Price</th><th>Action</th></tr>
				</thead>
				<tbody>
					<?php foreach ( $saved_quantities as $quantity ) : ?>
						<tr>
							<td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
							<td><input type="text" class="title" value="<?php echo esc_attr( $quantity['title'] ?? '' ); ?>" /></td>
							<td><input type="number" class="pieces" value="<?php echo esc_attr( $quantity['pieces'] ?? '' ); ?>" /></td>
							<td><input type="number" class="hold_qty" value="<?php echo esc_attr( $quantity['hold_qty'] ?? '' ); ?>" /></td>
							<td><input type="number" step="any" class="price" value="<?php echo esc_attr( $quantity['price'] ?? '' ); ?>" /></td>
							<td><button type="button" class="button remove_row"><?php esc_html_e( 'Remove', 'woocommerce' ); ?></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<button type="button" class="button add_quantity_row"><?php esc_html_e( 'Add Quantity', 'woocommerce' ); ?></button>

			<p><strong><?php esc_html_e( 'Flavor Options', 'woocommerce' ); ?></strong></p>

			<!-- <button type="button" class="button" id="bulk-add-btn"><?php //esc_html_e( 'Bulk Add', 'woocommerce' ); ?></button> -->

			<div style="display:flex; gap:8px; align-items:center; margin:8px 0 14px;">
				<button type="button" class="button" id="bulk-add-btn"><?php esc_html_e( 'Bulk Add', 'woocommerce' ); ?></button>
				<button type="button" class="button" id="ms-export-attr-terms"><?php esc_html_e( 'Export', 'woocommerce' ); ?></button>
				<button type="button" class="button" id="ms-import-attr-terms"><?php esc_html_e( 'Import', 'woocommerce' ); ?></button>
			</div>

			<?php /* === Import Modal (hidden) === */ ?>
			<div id="ms-import-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:100000; align-items:center; justify-content:center;">
				<div style="background:#fff; width:640px; max-width:95vw; padding:18px 18px 14px; border-radius:10px; position:relative;">
					<button type="button" id="ms-import-close" class="button" style="position:absolute; right:10px; top:10px;">×</button>
					<h3 style="margin:0 0 10px;"><?php esc_html_e('Import Flavors to Selected Attribute', 'woocommerce'); ?></h3>
					<p style="margin:6px 0 10px;"><?php esc_html_e('Paste one or more flavor names separated by "|" or new lines. Case-insensitive. Missing flavors will be created inside the selected Flavor Attribute.', 'woocommerce'); ?></p>
					<textarea id="ms-import-textarea" rows="8" style="width:100%;"></textarea>
					<div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
						<button type="button" class="button button-primary" id="ms-import-submit"><?php esc_html_e('Import Now', 'woocommerce'); ?></button>
					</div>
				</div>
			</div>

			<p class="form-field show_if_multiple_selection">
				<label for="split_flavor_mode">
					<input type="checkbox" name="split_flavor_mode" id="split_flavor_mode" value="yes" <?php checked( get_post_meta( $product_id, '_split_flavor_enabled', true ), 'yes' ); ?> />
					<?php esc_html_e( 'Enable Split Flavor Mode', 'woocommerce' ); ?>
				</label>
			</p>

			<div id="bulk-add-flavors" style="display:none;margin-top:10px;padding:10px;border:1px solid #ccc;">
				<p><strong><?php esc_html_e( 'Bulk Add Flavors (Search & Select)', 'woocommerce' ); ?></strong></p>
				<div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;">
					<select id="bulk-flavor-select" multiple="multiple" style="width:350px;"></select>
					<div style="display:flex;gap:10px;align-items:center;margin-top:8px;">
						<input type="number" id="bulk-flavor-select-stock" placeholder="Stock Qty" min="0" style="width:100px;padding:5px;" />
						<button type="button" class="button" id="process-flavor-select"><?php esc_html_e( 'Add Bulk Flavors', 'woocommerce' ); ?></button>
					</div>
				</div>
			</div>

			<table id="flavor-repeater" class="widefat">
				<thead>
					<tr>
						<th style="width:28px;">↕</th> <!-- drag handle -->
						<th><?php esc_html_e( 'Flavor', 'woocommerce' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Stock Qty', 'woocommerce' ); ?></th>
						<th><input type="checkbox" id="buy_back_order_all" /> <?php esc_html_e( 'Buy Back', 'woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Action', 'woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $saved_flavors as $flavor ) : ?>
						<tr>
							<td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
							<td>
								<select class="flavor">
									<?php foreach ( $flavors as $flavor_term ) : ?>
										<option value="<?php echo esc_attr( $flavor_term->slug ); ?>" <?php selected( $flavor['flavor'] ?? '', $flavor_term->slug ); ?>>
											<?php echo esc_html( $flavor_term->name ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><input type="text" class="sku" value="<?php echo esc_attr( $flavor['sku'] ?? '' ); ?>" /></td>
							<td><input type="number" class="stock" value="<?php echo esc_attr( $flavor['stock'] ?? '' ); ?>" /></td>
							<td><input type="checkbox" class="buy_back_order" <?php checked( ( $flavor['buy_back_order'] ?? 'no' ) === 'yes' ); ?> /></td>
							<td><button type="button" class="button remove_row"><?php esc_html_e( 'Remove', 'woocommerce' ); ?></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<button type="button" class="button add_flavor_row"><?php esc_html_e( 'Add Flavor', 'woocommerce' ); ?></button>
			<input type="hidden" id="custom_quantity_data" name="custom_quantity_data" value="">
			<input type="hidden" id="custom_flavor_data" name="custom_flavor_data" value="">
			<input type="hidden" id="current_flavor_taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />
			<input type="hidden" id="ms_product_id" value="<?php echo (int) $product_id; ?>">
			<input type="hidden" id="ms_admin_terms_nonce" value="<?php echo esc_attr( $admin_terms_nonce ); ?>" />
		</div>
	</div>

	<script>
	jQuery(document).ready(function($){
		function addQuantityRow(title = '', pieces = '', hold_qty = '', price = '') {
			const row = `<tr>
				<td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
				<td><input type="text" class="title" value="${title}" /></td>
				<td><input type="number" class="pieces" value="${pieces}" /></td>
				<td><input type="number" class="hold_qty" value="${hold_qty}" /></td>
				<td><input type="number" step="any" class="price" value="${price}" /></td>
				<td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
			</tr>`;
			$('#quantity-repeater tbody').append(row);
			msInitQuantitySortable(); // ensure sortable after add
		}
		function addFlavorRow(flavor = '', sku = '', stock = '', buyBack = false) {
			const flavorOptions = <?php echo wp_json_encode( array_map( function( $flavor_term ) {
				return array( 'value' => $flavor_term->slug, 'name' => $flavor_term->name );
			}, $flavors ) ); ?>;
			let optionsHtml = '';
			flavorOptions.forEach(option => {
				optionsHtml += `<option value="${option.value}" ${flavor === option.value ? 'selected' : ''}>${option.name}</option>`;
			});
			const row = `<tr>
				<td class="ms-drag"><span class="ms-row-handle" title="Drag to reorder">⋮⋮</span></td>
				<td><select class="flavor">${optionsHtml}</select></td>
				<td><input type="text" class="sku" value="${sku}" /></td>
				<td><input type="number" class="stock" value="${stock}" /></td>
				<td><input type="checkbox" class="buy_back_order" ${buyBack ? 'checked' : ''} /></td>
				<td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
			</tr>`;
			$('#flavor-repeater tbody').append(row);
		}

		$(document).on('click', '.add_quantity_row', function() { addQuantityRow(); });
		$(document).on('click', '.add_flavor_row', function() { addFlavorRow(); });
		$(document).on('click', '.remove_row', function() { $(this).closest('tr').remove(); });

		// Make flavor rows sortable by drag handle
		function msInitFlavorSortable() {
		const $tb = jQuery('#flavor-repeater tbody');

		// helper keeps column widths while dragging
		function fixHelper(e, ui) {
			ui.children().each(function() { jQuery(this).width(jQuery(this).width()); });
			return ui;
		}

		if ($tb.data('ui-sortable')) {
			$tb.sortable('refresh');
		} else {
			$tb.sortable({
			handle: '.ms-row-handle',
			helper: fixHelper,
			containment: 'parent',
			axis: 'y',
			tolerance: 'pointer'
			});
		}
		}
		msInitFlavorSortable();

		// Refresh sortable after dynamic row adds/import
		jQuery(document).on('click', '.add_flavor_row', msInitFlavorSortable);
		jQuery(document).on('click', '#process-flavor-select', msInitFlavorSortable);

		// Make quantity rows sortable by drag handle
		function msInitQuantitySortable() {
		const $tb = jQuery('#quantity-repeater tbody');

		function fixHelper(e, ui) {
			ui.children().each(function(){ jQuery(this).width(jQuery(this).width()); });
			return ui;
		}

		if ($tb.data('ui-sortable')) {
			$tb.sortable('refresh');
		} else {
			$tb.sortable({
			handle: '.ms-row-handle',
			helper: fixHelper,
			containment: 'parent',
			axis: 'y',
			tolerance: 'pointer'
			});
		}
		}
		msInitQuantitySortable();

		// Re-init on dynamic changes if you add rows elsewhere, e.g.:
		jQuery(document).on('click', '.add_quantity_row', msInitQuantitySortable);



		$('form').on('submit', function(){
			let quantityData = [];
			$('#quantity-repeater tbody tr').each(function(){
				quantityData.push({
					title: $(this).find('.title').val(),
					pieces: $(this).find('.pieces').val(),
					hold_qty: $(this).find('.hold_qty').val(),
					price: $(this).find('.price').val()
				});
			});
			$('#custom_quantity_data').val(JSON.stringify(quantityData));

			let flavorData = [];
			$('#flavor-repeater tbody tr').each(function(){
				flavorData.push({
					flavor: $(this).find('.flavor').val(),
					sku: $(this).find('.sku').val(),
					stock: $(this).find('.stock').val(),
					buy_back_order: $(this).find('.buy_back_order').is(':checked') ? 'yes' : 'no'
				});
			});
			$('#custom_flavor_data').val(JSON.stringify(flavorData));
		});

		// --- Bulk Add (Select2) ---
        // Helper: use selectWoo if present, else select2, else no-op
			function initEnhancedSelect($el, opts) {
			if ($.fn.selectWoo) return $el.selectWoo(opts);
			if ($.fn.select2) return $el.select2(opts);
			console.warn('SelectWoo/Select2 not found; skipping enhancement');
			return $el;
			}

			initEnhancedSelect($('#bulk-flavor-select'), {
			ajax: {
				url: ajaxurl,
				dataType: 'json',
				delay: 250,
				data: function (params) {
				return {
					action: 'search_pa_flavors_terms',
					q: params.term,
					taxonomy: $('#current_flavor_taxonomy').val(),
					security: $('#ms_admin_terms_nonce').val() // <-- send nonce
				};
				},
				processResults: function (data) {
				return { results: data.data };
				},
				cache: true
			},
			minimumInputLength: 1,
			placeholder: 'Search flavors...',
			width: 'resolve'
			});

		$('#bulk-add-btn').on('click', function() {
			$('#bulk-add-flavors').toggle();
			$('#bulk-flavor-select').select2('open');
		});

		$(document).on('click', '#process-flavor-select', function() {
			var selected = $('#bulk-flavor-select').select2('data');
			var stockQty = parseInt($('#bulk-flavor-select-stock').val(), 10) || 0;
			if (!selected.length) { alert('Please select at least one flavor.'); return; }
			selected.forEach(function(flavor) {
				var exists = false;
				$('#flavor-repeater select.flavor').each(function() {
					if ($(this).val() === flavor.id) exists = true;
				});
				if (!exists) {
					var newRow = `
					<tr>
						<td>
							<select class="flavor"><option value="${flavor.id}" selected>${flavor.text}</option></select>
						</td>
						<td><input type="text" class="sku" value="" /></td>
						<td><input type="number" class="stock" value="${stockQty}" /></td>
						<td><input type="checkbox" class="buy_back_order" /></td>
						<td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
					</tr>`;
					$('#flavor-repeater tbody').append(newRow);
				}
			});
			$('#bulk-flavor-select').val(null).trigger('change');
			$('#bulk-flavor-select-stock').val('');
		});

		// Master toggle for Buy Back Order
		$('#buy_back_order_all').on('change', function() {
			const isChecked = $(this).is(':checked');
			$('#flavor-repeater .buy_back_order').prop('checked', isChecked);
		});
	});
	</script>

<style>
#flavor-repeater .ms-drag { width:28px; text-align:center; }
.ms-row-handle { cursor:move; display:inline-block; font-size:18px; line-height:1; opacity:.6; }
.ms-row-handle:hover { opacity:1; }
#flavor-repeater tbody tr.ui-sortable-helper { background:#fffbe6; }

#quantity-repeater .ms-drag { width:28px; text-align:center; }
.ms-row-handle { cursor:move; display:inline-block; font-size:18px; line-height:1; opacity:.6; }
.ms-row-handle:hover { opacity:1; }
#quantity-repeater tbody tr.ui-sortable-helper { background:#fffbe6; }

</style>

	<script>
		jQuery(function($){

			/* ========= EXPORT ========= */
			$('#ms-export-attr-terms').on('click', function(e){
				e.preventDefault();
				const taxonomy   = $('#custom_flavor_taxonomy').val() || '';
				const product_id = parseInt($('#ms_product_id').val(), 10) || 0; // <-- add

				if (!taxonomy) { 
					alert('<?php echo esc_js(__('Please select a Flavor Attribute first.', 'woocommerce')); ?>'); 
					return; 
				}

				$.ajax({
					url: ajaxurl,
					method: 'POST',
					dataType: 'json',
					data: {
						action: 'ms_export_attr_terms',
						taxonomy: taxonomy,
						product_id: product_id, // <-- add
						security: $('#ms_admin_terms_nonce').val()
					},
					success: function(resp){
						if (!resp || !resp.success || !resp.data || !resp.data.content) {
							alert(resp && resp.data ? resp.data : 'Export failed.');
							return;
						}
						const fname = resp.data.filename || ('flavors-' + (product_id || 'product') + '.txt');
						const blob  = new Blob([resp.data.content], {type: 'text/plain'});
						const a     = document.createElement('a');
						a.href = URL.createObjectURL(blob);
						a.download = fname;
						document.body.appendChild(a);
						a.click();
						a.remove();
						URL.revokeObjectURL(a.href);
					},
					error: function(){
						alert('Export failed (AJAX).');
					}
				});
			});


			/* ========= IMPORT UI ========= */
			$('#ms-import-attr-terms').on('click', function(e){
				e.preventDefault();
				const taxonomy = $('#custom_flavor_taxonomy').val() || '';
				if (!taxonomy) { alert('<?php echo esc_js(__('Please select a Flavor Attribute first.', 'woocommerce')); ?>'); return; }
				$('#ms-import-textarea').val('');
				$('#ms-import-modal').css('display','flex');
			});
			$('#ms-import-close').on('click', function(){ $('#ms-import-modal').hide(); });

			/* ========= IMPORT SUBMIT ========= */
			$('#ms-import-submit').on('click', function(){
				const taxonomy = $('#custom_flavor_taxonomy').val() || '';
				let raw = ($('#ms-import-textarea').val() || '').trim();
				if (!raw) { alert('<?php echo esc_js(__('Please paste one or more flavors.', 'woocommerce')); ?>'); return; }

				// Split by "|" or newlines
				let parts = raw.split(/[|\n\r]+/).map(s => s.trim()).filter(Boolean);
				if (!parts.length) { alert('<?php echo esc_js(__('No valid flavors found.', 'woocommerce')); ?>'); return; }

				$(this).prop('disabled', true);

				$.ajax({
					url: ajaxurl,
					method: 'POST',
					dataType: 'json',
					data: {
						action: 'ms_import_attr_terms',
						taxonomy: taxonomy,
						names: JSON.stringify(parts),
						security: $('#ms_admin_terms_nonce').val()
					},
					success: function(resp){
						$('#ms-import-submit').prop('disabled', false);
						if (!resp || !resp.success || !resp.data || !Array.isArray(resp.data.terms)) {
							alert(resp && resp.data ? resp.data : 'Import failed.');
							return;
						}

						// Append to flavor repeater any terms that are not already there
						const existingSlugs = new Set();
						$('#flavor-repeater tbody select.flavor').each(function(){
							existingSlugs.add($(this).val());
						});

						resp.data.terms.forEach(function(t){
							if (!t || !t.slug || existingSlugs.has(t.slug)) return;

							// build row consistent with your addFlavorRow() format
							let row = `<tr>
								<td><select class="flavor"><option value="${t.slug}" selected>${t.name}</option></select></td>
								<td><input type="text" class="sku" value="" /></td>
								<td><input type="number" class="stock" value="0" /></td>
								<td><input type="checkbox" class="buy_back_order" /></td>
								<td><button type="button" class="button remove_row"><?php echo esc_js( __( 'Remove', 'woocommerce' ) ); ?></button></td>
							</tr>`;
							$('#flavor-repeater tbody').append(row);
							existingSlugs.add(t.slug);
						});

						$('#ms-import-modal').hide();
					},
					error: function(){
						$('#ms-import-submit').prop('disabled', false);
						alert('Import failed (AJAX).');
					}
				});
			});

		});
	</script>

	<?php
} );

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
        wp_send_json_error('Invalid or missing flavor attribute taxonomy.', 400);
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

    // Safely detect current screen & post type
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $is_product = false;

    if ($screen && isset($screen->post_type)) {
        $is_product = ($screen->post_type === 'product');
    } elseif (isset($_GET['post'])) {
        $pt = get_post_type(absint($_GET['post']));
        $is_product = ($pt === 'product');
    }

    if ($is_product) {
        // WooCommerce registers these; style handle is still 'select2'
        wp_enqueue_script('selectWoo');
        wp_enqueue_style('select2');
    }

	// Also need sortable for drag & drop
	wp_enqueue_script('jquery-ui-sortable');

});

/**
 * Save panel data (taxonomy and custom data)
 */
add_action( 'woocommerce_process_product_meta', function( $post_id ) {
	if ( isset( $_POST['custom_flavor_taxonomy'] ) ) {
		update_post_meta( $post_id, '_custom_flavor_taxonomy', sanitize_text_field( wp_unslash( $_POST['custom_flavor_taxonomy'] ) ) );
	}

	if ( isset( $_POST['custom_quantity_data'] ) ) {
		$data = json_decode( stripslashes( $_POST['custom_quantity_data'] ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		update_post_meta( $post_id, '_custom_quantity_data', wc_clean( $data ) );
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
				<button type="button" class="qty-tab" data-key="<?php echo esc_attr( $key ); ?>" data-pieces="<?php echo esc_attr( $qty['pieces'] ?? '' ); ?>" data-price="<?php echo esc_attr( $qty['price'] ?? '' ); ?>" style="margin-right:10px;padding:8px 16px;background:#f1f1f1;border:1px solid #ccc;cursor:pointer;"><?php echo esc_html( $qty['title'] ?? '' ); ?></button>
			<?php endforeach; ?>
		</div>

		<div id="flavor-dropdowns" style="margin-bottom:20px;">
			<p><?php esc_html_e( 'Please select a quantity option above.', 'woocommerce' ); ?></p>
		</div>

		<div id="price-display" style="margin-bottom:20px;">
			<strong><?php esc_html_e( 'Price:', 'woocommerce' ); ?> <?php echo wp_kses_post( get_woocommerce_currency_symbol() ); ?><span id="price-value">0.00</span></strong>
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
	jQuery(document).ready(function($) {
		const quantities = <?php echo wp_json_encode( $quantities ); ?>;
		const flavors = <?php echo wp_json_encode( $flavor_terms ); ?>;
		const splitEnabled = <?php echo $split_enabled ? 'true' : 'false'; ?>;
		let selectedQuantityKey = null;

		function populateFlavors(pieces) {
			$('#flavor-dropdowns').empty();

			if (splitEnabled) {
				const suffixes = [...new Set(flavors.map(f => String(f.suffix || '').toLowerCase()))];

				const suffixSelect = $('<select id="suffix-select" style="width:100%;padding:5px;"></select>');
				suffixSelect.append('<option value=""><?php echo esc_js( 'Select Nic Strength' ); ?></option>');
				suffixes.forEach(suf => {
					suffixSelect.append(`<option value="${suf}">${suf}</option>`);
				});

				$('#flavor-dropdowns').append('<p><strong><?php echo esc_js( 'Select Nic Strength:' ); ?></strong></p>');
				$('#flavor-dropdowns').append(suffixSelect);
				$('#flavor-dropdowns').append('<div id="prefix-dropdowns"></div>');

				suffixSelect.on('change', function() {
					const selectedSuffix = String($(this).val() || '').toLowerCase();
					$('#prefix-dropdowns').empty();
					if (!selectedSuffix) return;

					const matchingFlavors = flavors.filter(f => String(f.suffix || '').toLowerCase() === selectedSuffix);

					for (let i = 0; i < pieces; i++) {
						const selectId = `flavor-select-${i}`;
						let options = '<option value=""><?php echo esc_js( 'Select Flavor' ); ?></option>';
						matchingFlavors.forEach(f => {
							if (parseInt(f.stock,10) <= 0 && String(f.buy_back_order) !== 'yes') {
								options += `<option value="${f.flavor}" style="color:#6e6e6e;">${f.prefix} (Out of stock)</option>`;
							} else {
								options += `<option value="${f.flavor}">${f.prefix}</option>`;
							}
						});

						$('#prefix-dropdowns').append(`
							<div style="margin:10px 0;">
								<label>Flavor ${i + 1}:</label>
								<select id="${selectId}" name="flavor-select[]" style="width:100%;padding:5px;" required>${options}</select>
							</div>
						`);
					}
				});
			} else {
				$('#flavor-dropdowns').append('<p><strong><?php echo esc_js( 'Select Flavor:' ); ?></strong></p>');
				for (let i = 0; i < pieces; i++) {
					const selectId = `flavor-select-${i}`;
					let options = '<option value=""><?php echo esc_js( 'Select a flavor' ); ?></option>';
					flavors.forEach(f => {
						if (parseInt(f.stock,10) <= 0 && String(f.buy_back_order) !== 'yes') {
							options += `<option value="${f.flavor}" style="color:#6e6e6e;">${f.name} (Out of stock)</option>`;
						} else {
							options += `<option value="${f.flavor}">${f.name}</option>`;
						}
					});
					$('#flavor-dropdowns').append(`
						<div style="margin-bottom:10px;">
							<label>Flavor ${i + 1}:</label>
							<select id="${selectId}" name="flavor-select[]" style="width:100%;padding:5px;" required>${options}</select>
						</div>
					`);
				}
			}
		}

		function updateActiveTab(activeTab) {
			$('.qty-tab').removeClass('active-tab').css({'background':'#f1f1f1','color':'#333'});
			activeTab.addClass('active-tab').css({'background':'#0073aa','color':'#fff'});
		}

		$('.qty-tab').on('click', function(e){
			e.preventDefault();
			updateActiveTab($(this));
			const key = $(this).data('key');
			const pieces = parseInt($(this).data('pieces'));
			const price = parseFloat($(this).data('price'));
			selectedQuantityKey = key;
			populateFlavors(pieces);
			$('#price-value').text(price.toFixed(2));
			$('#custom_selection_data').val(JSON.stringify({ key: key, flavors: [] }));
		});

		$(document).on('change', '[id^="flavor-select-"]', function() {
			if (selectedQuantityKey === null) return;
			const selected = [];
			$('[id^="flavor-select-"]').each(function(){
				const val = $(this).val();
				if (val) selected.push(val);
			});
			$('#custom_selection_data').val(JSON.stringify({ key: selectedQuantityKey, flavors: selected }));
		});

		$('form.cart').on('submit', function(event) {
			if (selectedQuantityKey === null) {
				alert('<?php echo esc_js( 'Please select a quantity option.' ); ?>');
				event.preventDefault();
				return false;
			}
			const quantity = parseInt($('#quantity').val());
			const requiredSelections = parseInt(quantities[selectedQuantityKey].pieces);
			const holdQty = parseInt(quantities[selectedQuantityKey].hold_qty);
			const selectedFlavors = [];
			$('[id^="flavor-select-"]').each(function() {
				const v = $(this).val();
				if (v) selectedFlavors.push(v);
			});
			if (selectedFlavors.length < requiredSelections) {
				alert(`<?php echo esc_js( 'Please select a flavor for all' ); ?> ${requiredSelections} <?php echo esc_js( 'pieces.' ); ?>`);
				event.preventDefault();
				return false;
			}
			// Local line stock validation (respects buy_back_order)
			const flavorCountMap = {};
			selectedFlavors.forEach(f => flavorCountMap[f] = (flavorCountMap[f] || 0) + 1);
			let valid = true;
			const errors = [];
			for (const [slug, count] of Object.entries(flavorCountMap)) {
				const info = flavors.find(f => f.flavor === slug);
				const required = count * holdQty * quantity;
				if (!info) continue;
				if (String(info.buy_back_order) !== 'yes' && parseInt(info.stock,10) < required) {
					errors.push(`${(info.name || info.prefix || slug)}: Need ${required}, only ${info.stock} available`);
					valid = false;
				}
			}
			if (!valid) {
				alert('Stock limit exceeded:\n' + errors.join('\n'));
				event.preventDefault();
				return false;
			}
			$('#custom_selection_data').val(JSON.stringify({ key: selectedQuantityKey, flavors: selectedFlavors }));
			return true;
		});

		$('.qty-tab:first').trigger('click');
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
add_action( 'woocommerce_before_calculate_totals', function( $cart ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}
	foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
		if ( isset( $cart_item['data'] ) && 'multiple_selection' === $cart_item['data']->get_type() ) {
			if ( isset( $cart_item['custom_selection_data'] ) ) {
				$product_id = $cart_item['product_id'];
				$quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
				if ( ! is_array( $quantities ) ) {
					$quantities = array();
				}
				$key = $cart_item['custom_selection_data']['key'] ?? null;
				if ( isset( $quantities[ $key ] ) ) {
					$price = floatval( $quantities[ $key ]['price'] );
					$cart_item['data']->set_price( $price );
				}
			}
		}
	}
} );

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
	if ( ! isset( $cart_item['custom_selection_data'] ) ) {
		return $name;
	}

	$custom_data = $cart_item['custom_selection_data'];
	$quantities  = get_post_meta( $cart_item['product_id'], '_custom_quantity_data', true );
	$quantity_title = ( isset( $custom_data['key'], $quantities[ $custom_data['key'] ] ) ) ? esc_html( $quantities[ $custom_data['key'] ]['title'] ) : '';

	$first_flavor_parts = ms_split_flavor_name( $cart_item['product_id'], $custom_data['flavors'][0] );
	$strength = ! empty( $first_flavor_parts['suffix'] ) ? esc_html( $first_flavor_parts['suffix'] ) : '';

	$labels = array( 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth' );
	$flavors_html = '';
	foreach ( $custom_data['flavors'] as $i => $slug ) {
		$parts = ms_split_flavor_name( $cart_item['product_id'], $slug );
		$label = $labels[ $i ] ?? ( $i + 1 );
		$flavors_html .= '<div><strong>' . esc_html( $label . ' Flavor' ) . ':</strong> ' . esc_html( $parts['prefix'] ) . '</div>';
	}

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
// add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values, $order ) {
// 	if ( isset( $values['custom_selection_data'] ) ) {
// 		$item->add_meta_data( '_custom_selection_data', $values['custom_selection_data'], true );
// 	}
// }, 10, 4 );

// SINGLE callback to: (1) store raw meta, (2) add human-readable meta,
// and (3) reduce flavor stock. This will be rendered by wc_display_item_meta()
// in admin, emails, and PDF plugins.
add_action('woocommerce_checkout_create_order_line_item', 'ms_on_create_order_line_item', 10, 4);
function ms_on_create_order_line_item( $item, $cart_item_key, $values, $order ) {

    // 1) Raw custom data (keep underscore so it does NOT display)
    if ( ! empty( $values['custom_selection_data'] ) && is_array( $values['custom_selection_data'] ) ) {
        if ( ! $item->get_meta('_custom_selection_data', true) ) {
            $item->add_meta_data('_custom_selection_data', $values['custom_selection_data'], true);
        }
    } else {
        return; // nothing to do for this line
    }

    $custom      = $values['custom_selection_data'];
    $product_id  = (int) ($values['product_id'] ?? $item->get_product_id());
    $order_qty   = (int) ($values['quantity'] ?? $item->get_quantity());

    // Get quantity tiers & flavor table
    $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
    if ( ! is_array($quantities) ) $quantities = array();

    $flavors_table = get_post_meta($product_id, '_custom_flavor_data', true);
    if ( ! is_array($flavors_table) ) $flavors_table = array();

    // 2) Human-readable meta (displayed everywhere by wc_display_item_meta)
    if ( isset($custom['key'], $quantities[$custom['key']]['title']) && ! $item->get_meta('Quantity', true) ) {
        $item->add_meta_data('Quantity', (string) $quantities[$custom['key']]['title'], true);
    }

    if ( ! empty($custom['flavors'][0]) ) {
        $first = ms_split_flavor_name($product_id, $custom['flavors'][0]);
        if ( ! empty($first['suffix']) && ! $item->get_meta('Nic Strength', true) ) {
            $item->add_meta_data('Nic Strength', $first['suffix'], true);
        }
    }

    $labels = array('First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth');
    if ( ! empty($custom['flavors']) && is_array($custom['flavors']) ) {
        foreach ($custom['flavors'] as $i => $slug) {
            $parts = ms_split_flavor_name($product_id, $slug);
            $label = ($labels[$i] ?? ($i+1).'th') . ' Flavor';
            if ( ! $item->get_meta($label, true) ) {
                $item->add_meta_data($label, $parts['prefix'], true);
            }
        }
    }

    // 3) Reduce flavor stock (respects buy_back_order)
    $hold_qty = 1;
    if ( isset($custom['key'], $quantities[$custom['key']]['hold_qty']) ) {
        $hold_qty = (int) $quantities[$custom['key']]['hold_qty'];
    }

    if ( ! empty($custom['flavors']) ) {
        $counts = array_count_values( (array) $custom['flavors'] );

        // Build index: slug => row index
        $index = array();
        foreach ($flavors_table as $k => $row) {
            if ( ! empty($row['flavor']) ) $index[$row['flavor']] = $k;
        }

        foreach ($counts as $slug => $count) {
            if ( ! isset($index[$slug]) ) continue;

            $k      = $index[$slug];
            $row    = $flavors_table[$k];
            $need   = $count * $hold_qty * $order_qty;
            $stock  = isset($row['stock']) ? (int) $row['stock'] : 0;
            $bbo    = ($row['buy_back_order'] ?? 'no') === 'yes';

            $flavors_table[$k]['stock'] = $bbo ? ($stock - $need) : max(0, $stock - $need);
        }

        update_post_meta($product_id, '_custom_flavor_data', $flavors_table);
    }
}


/**
 * Show selection data in order details (frontend/backoffice)
 */
// add_action('woocommerce_order_item_meta_start', function($item_id, $item) {
//     // Skip on admin edit screens to prevent duplicate output
//     if ( is_admin() && function_exists('get_current_screen') ) {
//         $screen = get_current_screen();
//         if ( $screen && in_array($screen->id, array(
//             'shop_order',
//             'woocommerce_page_wc-orders',
//             'woocommerce_page_wc-orders--edit',
//         ), true) ) {
//             return;
//         }
//     }

//     $custom_data = $item->get_meta('_custom_selection_data');
//     if (!$custom_data) return;

//     echo '<div class="custom-cart-data" style="font-size:14px;margin-top:4px;">';

//     // Quantity
//     if (isset($custom_data['key'])) {
//         $quantities = get_post_meta($item->get_product_id(), '_custom_quantity_data', true);
//         if (!is_array($quantities)) $quantities = [];
//         if (isset($quantities[$custom_data['key']])) {
//             $quantity = $quantities[$custom_data['key']];
//             echo '<div><strong>' . __('Quantity', 'woocommerce') . ':</strong> ' . esc_html($quantity['title']) . '</div>';
//         }
//     }

//     // Nic Strength + flavors
//     if (isset($custom_data['flavors']) && is_array($custom_data['flavors'])) {
//         $first = ms_split_flavor_name($item->get_product_id(), $custom_data['flavors'][0]);
//         if (!empty($first['suffix'])) {
//             echo '<div><strong>' . __('Nic Strength', 'woocommerce') . ':</strong> ' . esc_html($first['suffix']) . '</div>';
//         }
//         $labels = ['First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth'];
//         foreach ($custom_data['flavors'] as $i => $slug) {
//             $parts = ms_split_flavor_name($item->get_product_id(), $slug);
//             $label = $labels[$i] ?? ($i + 1) . 'th';
//             echo '<div><strong>' . esc_html($label . ' Flavor:') . '</strong> ' . esc_html($parts['prefix']) . '</div>';
//         }
//     }

//     echo '</div>';
// }, 10, 2);

/**
 * Reduce flavor stock on order creation (respects buy_back_order)
 */
// add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values, $order ) {
// 	if ( isset( $values['custom_selection_data'] ) ) {
// 		$custom_data    = $values['custom_selection_data'];
// 		$product_id     = $values['product_id'];
// 		$order_quantity = $values['quantity'];

// 		$quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
// 		if ( ! is_array( $quantities ) ) {
// 			$quantities = array();
// 		}

// 		$hold_qty = 1;
// 		if ( isset( $custom_data['key'], $quantities[ $custom_data['key'] ] ) ) {
// 			$hold_qty = intval( $quantities[ $custom_data['key'] ]['hold_qty'] );
// 		}

// 		if ( isset( $custom_data['flavors'] ) && is_array( $custom_data['flavors'] ) ) {
// 			$flavors = get_post_meta( $product_id, '_custom_flavor_data', true );
// 			if ( ! is_array( $flavors ) ) {
// 				$flavors = array();
// 			}

// 			$flavor_counts = array_count_values( $custom_data['flavors'] );
// 			foreach ( $flavors as $key => $flavor ) {
// 				if ( isset( $flavor['flavor'] ) && isset( $flavor_counts[ $flavor['flavor'] ] ) ) {
// 					$total_hold_qty = $flavor_counts[ $flavor['flavor'] ] * $hold_qty;
// 					if ( 'yes' === ( $flavor['buy_back_order'] ?? 'no' ) ) {
// 						$flavors[ $key ]['stock'] = intval( $flavor['stock'] ) - ( $total_hold_qty * $order_quantity );
// 					} else {
// 						$flavors[ $key ]['stock'] = max( 0, intval( $flavor['stock'] ) - ( $total_hold_qty * $order_quantity ) );
// 					}
// 				}
// 			}

// 			update_post_meta( $product_id, '_custom_flavor_data', $flavors );
// 		}
// 	}
// }, 20, 4 );

// Save human-visible meta so Woo app & 3rd-party dashboards show the details.
// Save human-visible meta so PDFs / emails / My Account show details.
// add_action('woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values ) {
//     if ( empty($values['custom_selection_data']) || ! is_array($values['custom_selection_data']) ) return;

//     $custom      = $values['custom_selection_data'];
//     $product_id  = $values['product_id'];
//     $quantities  = get_post_meta($product_id, '_custom_quantity_data', true);
//     if ( ! is_array($quantities) ) $quantities = array();

//     // Quantity title
//     if ( isset($custom['key'], $quantities[$custom['key']]['title']) && ! $item->get_meta('Quantity', true) ) {
//         $item->add_meta_data('Quantity', (string) $quantities[$custom['key']]['title'], true);
//     }

//     // Nic Strength (from first flavor suffix when split mode)
//     if ( ! empty($custom['flavors'][0]) ) {
//         $first = ms_split_flavor_name($product_id, $custom['flavors'][0]);
//         if ( ! empty($first['suffix']) && ! $item->get_meta('Nic Strength', true) ) {
//             $item->add_meta_data('Nic Strength', $first['suffix'], true);
//         }
//     }

//     // First..Tenth Flavor (prefix names)
//     $labels = array('First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth');
//     if ( ! empty($custom['flavors']) && is_array($custom['flavors']) ) {
//         foreach ($custom['flavors'] as $i => $slug) {
//             $parts = ms_split_flavor_name($product_id, $slug);
//             $label = ($labels[$i] ?? ($i+1).'th') . ' Flavor';
//             if ( ! $item->get_meta($label, true) ) {
//                 $item->add_meta_data($label, $parts['prefix'], true);
//             }
//         }
//     }
// }, 12, 3);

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

        $product = $item->get_product();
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

        // Flavor rows (prefix part)
        $labels = ['First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth'];
        $flavor_names = [];
        foreach ( (array) ($custom['flavors'] ?? []) as $n => $slug ) {
            $parts = ms_split_flavor_name($product_id, $slug);
            $label = ($labels[$n] ?? ($n + 1) . 'th') . ' Flavor';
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
 * Show flavors with SKU under order items (kept from original)
 */
// add_action('woocommerce_after_order_itemmeta', function($item_id, $item){
//     // Admin order pages only
//     if ( ! is_admin() || ! function_exists('get_current_screen') ) return;
//     $screen = get_current_screen();
//     $allowed = array('shop_order','woocommerce_page_wc-orders','woocommerce_page_wc-orders--edit');
//     if ( ! $screen || ! in_array($screen->id, $allowed, true) ) return;

//     // Only for our custom product type
//     $product = $item->get_product();
//     if ( ! $product || $product->get_type() !== 'multiple_selection' ) return;

//     // If Woo will already show our public meta, don't print our custom table.
//     $known_labels = array(
//         'Quantity','Nic Strength',
//         'First Flavor','Second Flavor','Third Flavor','Fourth Flavor','Fifth Flavor',
//         'Sixth Flavor','Seventh Flavor','Eighth Flavor','Ninth Flavor','Tenth Flavor',
//     );
//     foreach ( $item->get_meta_data() as $m ) {
//         $k = $m->key ?? '';
//         if ( $k !== '' && $k[0] !== '_' && in_array($k, $known_labels, true) ) {
//             return; // public keys exist → let Woo render them once
//         }
//     }

//     // Otherwise render one clean block (derived from _custom_selection_data)
//     $custom_data = $item->get_meta('_custom_selection_data');
//     if ( ! $custom_data ) return;

//     $product_id = $item->get_product_id();
//     $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
//     if ( ! is_array($quantities) ) $quantities = [];

//     $rows = [];

//     if ( isset($custom_data['key'], $quantities[$custom_data['key']]['title']) ) {
//         $rows[] = ['label' => __('Quantity','woocommerce'), 'value' => $quantities[$custom_data['key']]['title']];
//     }

//     if ( ! empty($custom_data['flavors'][0]) ) {
//         $first = ms_split_flavor_name($product_id, $custom_data['flavors'][0]);
//         if ( ! empty($first['suffix']) ) {
//             $rows[] = ['label' => __('Nic Strength','woocommerce'), 'value' => $first['suffix']];
//         }
//     }

//     $labels = ['First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth'];
//     foreach ( (array) ($custom_data['flavors'] ?? []) as $i => $slug ) {
//         $parts = ms_split_flavor_name($product_id, $slug);
//         $label_text = ($labels[$i] ?? ($i+1).'th') . ' ' . __('Flavor','woocommerce');
//         $rows[] = ['label' => $label_text, 'value' => $parts['prefix']];
//     }

//     if ( empty($rows) ) return;

//     echo '<table class="display_meta"><tbody>';
//     foreach ($rows as $r) {
//         echo '<tr><th>' . esc_html(rtrim($r['label'], ':')) . ':</th><td>' . esc_html($r['value']) . '</td></tr>';
//     }
//     echo '</tbody></table>';
// }, 9, 2);



// 
/**
 * PDF output: WPO + WebToffee + fallback
 * - De‑dupes across all hooks/templates
 */

// if ( ! function_exists('ms_build_public_meta_rows') ) {
// 	function ms_build_public_meta_rows( WC_Order_Item $item ): array {
// 		$out = [];

// 		// Prefer the public keys you already save
// 		$known_labels = array(
// 			'Quantity','Nic Strength',
// 			'First Flavor','Second Flavor','Third Flavor','Fourth Flavor','Fifth Flavor',
// 			'Sixth Flavor','Seventh Flavor','Eighth Flavor','Ninth Flavor','Tenth Flavor',
// 		);

// 		foreach ( $item->get_meta_data() as $meta ) {
// 			$key = $meta->key;
// 			if ( ! $key || $key[0] === '_' ) continue;
// 			if ( in_array( $key, $known_labels, true ) ) {
// 				$val   = wc_clean( wp_strip_all_tags( (string) $meta->value ) );
// 				$out[] = array( 'label' => $key, 'value' => $val );
// 			}
// 		}

// 		// If those keys are missing, derive from _custom_selection_data
// 		if ( empty( $out ) ) {
// 			$custom     = $item->get_meta( '_custom_selection_data' );
// 			$product_id = $item->get_product_id();
// 			if ( is_array( $custom ) ) {
// 				$quantities = get_post_meta( $product_id, '_custom_quantity_data', true );
// 				if ( is_array( $quantities ) && isset( $custom['key'], $quantities[ $custom['key'] ]['title'] ) ) {
// 					$out[] = array( 'label' => 'Quantity', 'value' => (string) $quantities[ $custom['key'] ]['title'] );
// 				}
// 				if ( ! empty( $custom['flavors'][0] ) && function_exists('ms_split_flavor_name') ) {
// 					$first = ms_split_flavor_name( $product_id, $custom['flavors'][0] );
// 					if ( ! empty( $first['suffix'] ) ) $out[] = array( 'label' => 'Nic Strength', 'value' => (string) $first['suffix'] );
// 				}
// 				$labels = array('First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth');
// 				foreach ( (array) ($custom['flavors'] ?? []) as $i => $slug ) {
// 					if ( ! function_exists('ms_split_flavor_name') ) break;
// 					$parts = ms_split_flavor_name( $product_id, $slug );
// 					$out[] = array(
// 						'label' => ( $labels[$i] ?? (($i+1).'th') ) . ' Flavor',
// 						'value' => (string) $parts['prefix'],
// 					);
// 				}
// 			}
// 		}
// 		return $out;
// 	}
// }

// /** simple per-request registry so we never print twice for the same item */
// if ( ! function_exists('ms_pdf_registry_mark') ) {
// 	function ms_pdf_registry_mark( $item_id ) {
// 		static $printed = [];
// 		$already = ! empty( $printed[ $item_id ] );
// 		$printed[ $item_id ] = true;
// 		return $already; // true => we already printed somewhere
// 	}
// }

// /* ===================== WP Overnight (WPO) ===================== */
// /* Use only the filter (not the action) and append nothing if it’s already there */

// add_filter( 'wpo_wcpdf_item_meta', function( $html, $item, $order = null ) {
//     if ( ms_pdf_registry_mark( $item->get_id() ) ) return $html;

//     $product = $item->get_product();
//     if ( ! $product || $product->get_type() !== 'multiple_selection' ) return $html;

//     ob_start();
//     if ( function_exists('wc_display_item_meta') ) wc_display_item_meta( $item );
//     $woo = trim( ob_get_clean() );

//     if ( $woo !== '' ) {
//         return $html . $woo; // let Woo output once
//     }

//     $rows = ms_build_public_meta_rows( $item );
//     if ( empty( $rows ) ) return $html;

//     ob_start();
//     echo '<table class="item-meta"><tbody>';
//     foreach ( $rows as $r ) {
//         echo '<tr><th style="text-align:left;">' . esc_html( rtrim( $r['label'], ':' ) ) . ':</th><td>' . esc_html( $r['value'] ) . '</td></tr>';
//     }
//     echo '</tbody></table>';
//     return $html + ob_get_clean();
// }, 10, 3 );


// /* ===================== WebToffee (WT/WF) ===================== */
// /* Inject only the labels that are NOT already present */

// $ms_wt_filter = static function( $meta_rows, $item, $product, $order ) {
//     if ( ! $product || $product->get_type() !== 'multiple_selection' ) return $meta_rows;

//     $have = [];
//     foreach ( (array) $meta_rows as $r ) {
//         if ( isset( $r['label'] ) ) $have[ mb_strtolower( trim( rtrim( (string) $r['label'], ':' ) ) ) ] = true;
//     }

//     $new = ms_build_public_meta_rows( $item );
//     foreach ( $new as $r ) {
//         $label_key = mb_strtolower( trim( rtrim( $r['label'], ':' ) ) );
//         if ( isset( $have[ $label_key ] ) ) continue;
//         $meta_rows[] = array( 'label' => $r['label'], 'value' => $r['value'] );
//         $have[ $label_key ] = true;
//     }

//     ms_pdf_registry_mark( $item->get_id() );
//     return $meta_rows;
// };

// add_filter( 'wt_pklist_alter_line_item_meta', $ms_wt_filter, 10, 4 ); // WebToffee (new)
// add_filter( 'wf_pklist_alter_line_item_meta', $ms_wt_filter, 10, 4 ); // WebToffee (legacy)

// /* As a last fallback (rare WT templates), print once via their action only if nothing printed */
// $ms_wt_action = static function( $item, $product = null, $order = null ) {
// 	if ( ms_pdf_registry_mark( $item->get_id() ) ) return; // already handled
// 	if ( function_exists('wc_display_item_meta') ) wc_display_item_meta( $item );
// };
// add_action( 'wt_pklist_after_item_meta', $ms_wt_action, 10, 3 );
// add_action( 'wf_pklist_after_item_meta', $ms_wt_action, 10, 3 );

/* ===================== Final fallback: append under item name ONLY in PDFs ===================== */
/* ===================== Final fallback: append under item name ONLY in PDFs (multiple_selection only) ===================== */
// add_filter( 'woocommerce_order_item_get_name', function( $name, $order_item ) {
// 	if ( ! $order_item instanceof WC_Order_Item_Product ) return $name;

// 	// Only run inside PDFs (WPO / WebToffee)
// 	$in_pdf = (
// 		defined( 'WPO_WCPDF_VERSION' ) ||
// 		class_exists( 'WPO\WC\PDF_Invoices\Documents\Invoice' ) ||
// 		function_exists( 'wt_pklist' ) ||
// 		function_exists( 'wf_pklist' )
// 	);
// 	if ( ! $in_pdf ) return $name;

// 	// Only for our custom product type
// 	$product = $order_item->get_product();
// 	if ( ! $product || $product->get_type() !== 'multiple_selection' ) {
// 		return $name;
// 	}

// 	// If any PDF hook already printed for this item, skip
// 	if ( ms_pdf_registry_mark( $order_item->get_id() ) ) return $name;

// 	$rows = ms_build_public_meta_rows( $order_item );
// 	if ( empty( $rows ) ) return $name;

// 	$block = '<div class="ms-after-name" style="font-size:11px;line-height:1.35;margin-top:2px;">';
// 	foreach ( $rows as $r ) {
// 		$block .= '<div><strong>' . esc_html( rtrim( $r['label'], ':' ) ) . ':</strong> ' . esc_html( $r['value'] ) . '</div>';
// 	}
// 	$block .= '</div>';

// 	// Mark once and append
// 	ms_pdf_registry_mark( $order_item->get_id() );
// 	return $name . $block;
// }, 20, 2 );







/**
 * Append our custom flavors block directly AFTER the product name
 * for any WC_Order_Item (works in WebToffee PDFs, emails, My Account, etc.).
 */
// add_filter( 'woocommerce_order_item_get_name', function( $name, $order_item ) {

//     // 1) Skip ONLY on admin order edit screens (so admin page doesn't get duplicate lines),
//     //    but still allow when a PDF is generated from admin.
//     if ( is_admin() && function_exists( 'get_current_screen' ) ) {
//         $screen = get_current_screen();
//         if ( $screen && in_array( $screen->id, array(
//             'shop_order',
//             'woocommerce_page_wc-orders',
//             'woocommerce_page_wc-orders--edit',
//         ), true ) ) {
//             return $name;
//         }
//     }

//     if ( ! $order_item instanceof WC_Order_Item_Product ) {
//         return $name;
//     }

//     // 2) If we've already appended for this item in this request, don't append again
//     static $ms_name_appended = array();
//     $iid = $order_item->get_id();
//     if ( isset( $ms_name_appended[ $iid ] ) && $ms_name_appended[ $iid ] ) {
//         return $name;
//     }

//     // 3) If our block/class already exists in the name (some templates reuse), skip
//     if ( stripos( $name, 'ms-after-name' ) !== false ) {
//         return $name;
//     }

//     $custom = $order_item->get_meta( '_custom_selection_data' );
//     if ( empty( $custom ) || ! is_array( $custom ) ) {
//         return $name;
//     }

//     $lines = array();

//     // Quantity title
//     if ( isset( $custom['key'] ) ) {
//         $quantities = get_post_meta( $order_item->get_product_id(), '_custom_quantity_data', true );
//         if ( is_array( $quantities ) && isset( $quantities[ $custom['key'] ]['title'] ) ) {
//             $lines[] = '<span><strong>' . esc_html__( 'Quantity:', 'woocommerce' ) . '</strong> ' . esc_html( $quantities[ $custom['key'] ]['title'] ) . '</span>';
//         }
//     }

//     // Flavors, nic strength, SKU
//     if ( ! empty( $custom['flavors'] ) && is_array( $custom['flavors'] ) ) {
//         $product_id  = $order_item->get_product_id();
//         $taxonomy    = ms_get_flavor_taxonomy( $product_id );
//         $flavor_meta = get_post_meta( $product_id, '_custom_flavor_data', true );
//         if ( ! is_array( $flavor_meta ) ) $flavor_meta = array();

//         $sku_map = array();
//         foreach ( $flavor_meta as $f ) {
//             if ( ! empty( $f['flavor'] ) ) {
//                 $sku_map[ $f['flavor'] ] = $f['sku'] ?? '';
//             }
//         }

//         $first_parts = ms_split_flavor_name( $product_id, $custom['flavors'][0] );
//         if ( ! empty( $first_parts['suffix'] ) ) {
//             $lines[] = '<span><strong>' . esc_html__( 'Nic Strength:', 'woocommerce' ) . '</strong> ' . esc_html( $first_parts['suffix'] ) . '</span>';
//         }

//         $labels = array( 'First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth' );
//         foreach ( $custom['flavors'] as $i => $slug ) {
//             $term = get_term_by( 'slug', $slug, $taxonomy );
//             if ( $term ) {
//                 $parts = ms_split_flavor_name( $product_id, $slug );
//                 $label = $labels[ $i ] ?? ( $i + 1 ) . 'th';
//                 $sku   = $sku_map[ $slug ] ?? '';
//                 $line  = '<span><strong>' . esc_html( $label . ' Flavor:' ) . '</strong> ' . esc_html( $parts['prefix'] ) . '</span>';
//                 if ( $sku ) {
//                     $line .= ' <small>[<strong>SKU:</strong> ' . esc_html( $sku ) . ']</small>';
//                 }
//                 $lines[] = $line;
//             }
//         }
//     }

//     if ( empty( $lines ) ) {
//         return $name;
//     }

//     $block = '<div class="ms-after-name" style="font-size:11px; line-height:1.35; margin-top:2px;">'
//            . implode( '<br/>', $lines )
//            . '</div>';

//     // mark appended for this item so subsequent calls in the same render don’t duplicate
//     $ms_name_appended[ $iid ] = true;

//     return $name . wp_kses_post( $block );
// }, 20, 2 );


/**
 * Price HTML on loops/single (min price display kept)
 */
add_filter( 'woocommerce_get_price_html', function( $price, $product ) {
	if ( 'multiple_selection' === $product->get_type() ) {
		$quantities = get_post_meta( $product->get_id(), '_custom_quantity_data', true );
		if ( is_array( $quantities ) && ! empty( $quantities ) ) {
			$prices = array_map(
				function( $q ) {
					return isset( $q['price'] ) ? floatval( $q['price'] ) : 0;
				},
				$quantities
			);
			$min = min( $prices );
			$max = max( $prices );
			if ( $min !== $max ) {
				$price = sprintf( __( '%s', 'woocommerce' ), wc_price( $min ) );
			} else {
				$price = wc_price( $min );
			}
		} else {
			$price = wc_price( $product->get_regular_price() );
		}
	}
	return $price;
}, 10, 2 );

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
				<p style="font-size:12px;color:#666;margin-top:24px;">
					If the button doesn&rsquo;t work, copy and paste this link:<br>
					<span style="word-break:break-all;">' . esc_html( $buy_url ) . '</span>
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



/**
 * External admin pages & alerts (kept)
 */
require_once __DIR__ . '/ms-flavor-stock-report.php';
require_once __DIR__ . '/ms-flavor-sales-report.php';
require_once plugin_dir_path( __FILE__ ) . 'ms-low-stock-alert.php';
require_once plugin_dir_path( __FILE__ ) . 'ms-notify-requests-page.php';
// require_once plugin_dir_path( __FILE__ ) . 'ms-invoice.php';


