<?php
/** =====================================================================
 *  Bundle Combos (Admin + Frontend) — names shown, images on PDP, price fix
 *  ===================================================================== */
if ( ! defined('ABSPATH') ) exit;

if ( ! defined('MS_BUNDLE_COMBOS_OPTION') ) {
	define('MS_BUNDLE_COMBOS_OPTION', 'ms_bundle_combos'); // persisted rows
}

/** -------------------------
 * Admin Submenu
 * -------------------------- */
add_action('admin_menu', function () {
	$parent_slug = 'wmsp-type'; // adjust if your main plugin page differs
	add_submenu_page(
		$parent_slug,
		__('Bundle Combos','woocommerce'),
		__('Bundle Combos','woocommerce'),
		'manage_woocommerce',
		'ms-bundles',
		'msb_render_bundles_page'
	);
});

/** Enqueue Woo’s Select2 on our bundles page */
add_action('admin_enqueue_scripts', function ($hook) {
	if ( isset($_GET['page']) && $_GET['page'] === 'ms-bundles' ) {
		// WooCommerce registers these
		wp_enqueue_script('selectWoo');
		wp_enqueue_style('select2');
		wp_enqueue_style('woocommerce_admin_styles');
	}
});

/** Helpers */
function msb_get_saved_rows() : array {
	$rows = get_option(MS_BUNDLE_COMBOS_OPTION, []);
	return is_array($rows) ? $rows : [];
}

function msb_get_saved_rows_for_js() : array {
	$rows = msb_get_saved_rows();
	$out = [];
	foreach ($rows as $r) {
		$out[] = [
			'product_1' => (int) ($r['p1'] ?? $r['product_1'] ?? 0),
			'product_2' => (int) ($r['p2'] ?? $r['product_2'] ?? 0),
			'product_3' => (int) ($r['p3'] ?? $r['product_3'] ?? 0),
			'active'    => ! empty($r['active']),
		];
	}
	return $out;
}

/** Build a map of { id: "Title (#id)" } for any IDs present in saved rows, so the admin table shows names on load. */
function msb_build_name_map_from_saved() : array {
	$rows = msb_get_saved_rows_for_js();
	$ids  = [];
	foreach ($rows as $r) {
		if (!empty($r['product_1'])) $ids[] = (int) $r['product_1'];
		if (!empty($r['product_2'])) $ids[] = (int) $r['product_2'];
		if (!empty($r['product_3'])) $ids[] = (int) $r['product_3'];
	}
	$ids = array_values(array_unique(array_filter($ids)));
	$map = [];
	foreach ($ids as $pid) {
		$title = get_the_title($pid);
		$map[$pid] = $title ? ($title . ' (#' . $pid . ')') : ('#' . $pid);
	}
	return $map;
}

/** -------------------------
 * Admin Page (inline assets) + Save
 * -------------------------- */
function msb_render_bundles_page() {
	if ( ! current_user_can('manage_woocommerce') ) {
		wp_die( esc_html__('You do not have permission to view this page.','woocommerce') );
	}

	// Save
	if ( isset($_POST['ms_bundles_save']) ) {
		check_admin_referer('ms_bundles_save_action','ms_bundles_save_nonce');
		$rows  = isset($_POST['ms_rows']) ? (array) wp_unslash($_POST['ms_rows']) : [];
		$clean = [];
		foreach ($rows as $r) {
			$p1 = isset($r['product_1']) ? absint($r['product_1']) : 0;
			$p2 = isset($r['product_2']) ? absint($r['product_2']) : 0;
			$p3 = isset($r['product_3']) ? absint($r['product_3']) : 0;
			$active = ! empty($r['active']) ? 1 : 0;
			$clean[] = ['p1'=>$p1,'p2'=>$p2,'p3'=>$p3,'active'=>$active];
		}
		update_option(MS_BUNDLE_COMBOS_OPTION, $clean, false);
		echo '<div class="notice notice-success is-dismissible"><p>' .
		     esc_html__('Bundle combos saved.','woocommerce') . '</p></div>';
	}

	$nonce     = wp_create_nonce('ms_bundles_nonce');
	$ajax_url  = admin_url('admin-ajax.php');
	$saved     = msb_get_saved_rows_for_js();
	$name_map  = msb_build_name_map_from_saved();
	?>
	<div class="wrap">
		<h1><?php echo esc_html__('Bundle Combos','woocommerce'); ?></h1>
		<p><?php echo esc_html__('Create bundle combinations. “Active” rows will appear on Product 1’s page under a “Bundle Combos” tab. Add button will add all selected products to cart.','woocommerce'); ?></p>

		<form method="post">
			<?php wp_nonce_field('ms_bundles_save_action','ms_bundles_save_nonce'); ?>

			<table class="widefat striped msb-table" id="msb-table">
				<thead>
				<tr>
					<th><?php esc_html_e('Select Product 1','woocommerce'); ?></th>
					<th><?php esc_html_e('Select Product 2','woocommerce'); ?></th>
					<th><?php esc_html_e('Select Product 3','woocommerce'); ?></th>
					<th style="width:90px;"><?php esc_html_e('Active','woocommerce'); ?></th>
					<th style="width:160px;"><?php esc_html_e('Action','woocommerce'); ?></th>
				</tr>
				</thead>
				<tbody id="msb-body"><!-- rows injected by JS --></tbody>
			</table>

			<p style="margin-top:12px;">
				<button type="button" class="button button-secondary" id="msb-add"><?php esc_html_e('Add Row','woocommerce'); ?></button>
			</p>

			<p>
				<button type="submit" class="button button-primary" name="ms_bundles_save" value="1"><?php esc_html_e('Save Changes','woocommerce'); ?></button>
			</p>
		</form>
	</div>

	<style>
		.msb-table select { width:100%; max-width:100%; }
		.msb-table td, .msb-table th { vertical-align:middle; }
		.msb-table .button.msb-remove { margin-left:6px; }
	</style>

	<script>
	(function($){
		'use strict';

		const ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
		const nonce   = <?php echo wp_json_encode($nonce); ?>;
		const saved   = <?php echo wp_json_encode($saved); ?>;
		const NAME_MAP = <?php echo wp_json_encode($name_map); ?>; // {id: "Title (#id)"}

		// cache that grows as we search
		const MSB_PRODUCT_NAMES = Object.assign({}, NAME_MAP);

		function productSelect(name, idx, pre) {
			const preVal = pre && Number(pre) ? Number(pre) : '';
			const preLabel = preVal ? (MSB_PRODUCT_NAMES[preVal] || '(#'+preVal+')') : '';
			return `
				<select class="msb-product" data-role="product" name="ms_rows[${idx}][${name}]">
					${preVal ? `<option value="${preVal}" selected>${preLabel}</option>` : ''}
				</select>
			`;
		}

		function rowTemplate(idx, pre) {
			return `
				<tr data-index="${idx}">
					<td>${productSelect('product_1', idx, pre?.product_1)}</td>
					<td>${productSelect('product_2', idx, pre?.product_2)}</td>
					<td>${productSelect('product_3', idx, pre?.product_3)}</td>
					<td style="text-align:center;">
						<input type="checkbox" name="ms_rows[${idx}][active]" value="1" ${pre?.active?'checked':''}>
					</td>
					<td>
						<button type="button" class="button button-secondary msb-add-below">+ Add</button>
						<button type="button" class="button msb-remove">Remove</button>
					</td>
				</tr>
			`;
		}

		// Safe init: prefer selectWoo; fallback to select2; else no-op
		function initSelect2($sel){
			var plugin = null;
			if (typeof jQuery.fn.selectWoo === 'function') {
				plugin = 'selectWoo';
			} else if (typeof jQuery.fn.select2 === 'function') {
				plugin = 'select2';
			}
			if (!plugin) {
				console.warn('selectWoo/select2 not found. Rendering as plain <select>.');
				return;
			}
			$sel[plugin]({
				placeholder: '<?php echo esc_js(__('Search products…','woocommerce')); ?>',
				allowClear: true,
				minimumInputLength: 1,
				ajax: {
					url: ajaxUrl,
					type: 'POST',
					dataType: 'json',
					delay: 200,
					data: function(params){
						return {
							action: 'msb_search_products',
							nonce:  nonce,
							q:      params.term || ''
						};
					},
					processResults: function(resp){
						if (!resp || !resp.success) return { results: [] };
						var items = (resp.data && resp.data.items) ? resp.data.items : [];
						// cache the display text so saved rows show names later
						items.forEach(function(i){ MSB_PRODUCT_NAMES[i.id] = i.text; });
						return { results: items.map(function(i){ return { id:i.id, text:i.text }; }) };
					}
				},
				escapeMarkup: function(m){ return m; }
			});
		}

		const $tbody = $('#msb-body');
		let rowCounter = 0;

		function addRow(prefill, afterTr){
			const html = rowTemplate(rowCounter, prefill || null);
			if (afterTr) {
				$(html).insertAfter(afterTr);
			} else {
				$tbody.append(html);
			}
			const $row = $tbody.find('tr[data-index="'+rowCounter+'"]');
			$row.find('select.msb-product').each(function(){ initSelect2($(this)); });
			rowCounter++;
			return $row;
		}

		// Boot
		if (Array.isArray(saved) && saved.length) {
			saved.forEach(function(r){ addRow(r); });
		} else {
			addRow(null);
		}

		$('#msb-add').on('click', function(e){
			e.preventDefault();
			addRow(null);
		});
		$tbody.on('click', '.msb-add-below', function(){
			const $tr = $(this).closest('tr');
			addRow(null, $tr);
		});
		$tbody.on('click', '.msb-remove', function(){
			const $tr = $(this).closest('tr');
			if ($tbody.find('tr').length === 1) {
				$tr.find('select').val(null).trigger('change');
				$tr.find('input[type=checkbox]').prop('checked', false);
				return;
			}
			$tr.remove();
		});
	})(jQuery);
	</script>
	<?php
}

/** -------------------------
 * Admin AJAX: Select2 product search (published only, returns names)
 * -------------------------- */
add_action('wp_ajax_msb_search_products', function () {
	check_ajax_referer('ms_bundles_nonce','nonce');
	if ( ! current_user_can('manage_woocommerce') ) wp_send_json_error('forbidden',403);

	$q = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';

	$args = [
		'status'  => 'publish',
		'limit'   => 30,
		'return'  => 'ids',
		'orderby' => 'title',
		'order'   => 'ASC',
		's'       => $q,
	];
	$ids = wc_get_products($args);
	$items = [];
	foreach ($ids as $pid) {
		$title = get_the_title($pid);
		$items[] = [
			'id'   => (int) $pid,
			'text' => $title ? esc_html($title) . ' (#'.$pid.')' : ('#'.$pid),
		];
	}
	wp_send_json_success(['items'=>$items]);
});

/** =====================================================================
 * Front End: Tab on Product 1 page + Add Bundle to Cart
 * ===================================================================== */

/** Add a “Bundle Combos” tab on Product 1 (first product of each active row). */
add_filter('woocommerce_product_tabs', function($tabs){
	if ( ! is_product() ) return $tabs;
	global $product;
	if ( ! $product ) return $tabs;

	$pid  = (int) $product->get_id();
	$rows = get_option(MS_BUNDLE_COMBOS_OPTION, []);
	$has  = false;
	if (is_array($rows)) {
		foreach ($rows as $r) {
			if ( ! empty($r['active']) && (int)($r['p1'] ?? 0) === $pid ) {
				$has = true; break;
			}
		}
	}
	if ( ! $has ) return $tabs;

	$tabs['msb_bundles'] = [
		'title'    => __('Bundle Combos','woocommerce'),
		'priority' => 25,
		'callback' => 'msb_render_bundle_tab',
	];
	return $tabs;
});

function msb_render_bundle_tab() {
	global $product;
	if ( ! $product ) return;

	$current = (int) $product->get_id();
	$rows = get_option(MS_BUNDLE_COMBOS_OPTION, []);
	if ( ! is_array($rows) ) $rows = [];

	$active_rows = array_values(array_filter($rows, function($r) use ($current){
		return ! empty($r['active']) && (int)($r['p1'] ?? 0) === $current;
	}));

	if ( empty($active_rows) ) {
		echo '<p>'.esc_html__('No active bundles.','woocommerce').'</p>';
		return;
	}

	$nonce = wp_create_nonce('msb_bundle_add_nonce');
	?>
	<style>
		.msb-bundles { border:1px solid #eee; padding:12px; border-radius:8px; }
		.msb-row { padding:10px; border-bottom:1px solid #eee; }
		.msb-row:last-child { border-bottom:none; }
		.msb-products { display:flex; gap:12px; flex-wrap:wrap; }
		.msb-card { border:1px solid #ddd; padding:12px; border-radius:6px; min-width:220px; flex:1; text-align:center; background:#fff; }
		.msb-card .msb-image img { width:auto; height:100px; object-fit:contain; margin-bottom:8px; }
		.msb-card .msb-title { font-weight:600; margin-bottom:4px; font-size:15px; }
		.msb-card .msb-price { color:#111; font-weight:500; margin-bottom:8px; }
		.msb-flavors .msb-flavor-block { margin:6px 0; }
		.msb-actions { margin-top:10px; }
	</style>

	<div class="msb-bundles">
		<?php foreach ($active_rows as $i => $r): 
			$pids = array_filter([ (int)$r['p1'], (int)$r['p2'], (int)$r['p3'] ]);
			$prods = array_map('wc_get_product', $pids);
			$prods = array_filter($prods);
			if (! $prods) continue;

			// Gather MS (multiple_selection) specifics
			$ms_specs = [];
			foreach ($prods as $p) {
				if ( $p && $p->is_type('multiple_selection') ) {
					$pid = $p->get_id();
					$quantities_raw = get_post_meta($pid, '_custom_quantity_data', true);
					$flavors        = get_post_meta($pid, '_custom_flavor_data', true);
					$flavors        = is_array($flavors) ? array_values($flavors) : [];
					$first_qty_key  = '';
					if ( is_array($quantities_raw) && ! empty($quantities_raw) ) {
						$keys = array_keys($quantities_raw);
						$first_qty_key = $keys ? (string) $keys[0] : '0';
					}
					$ms_specs[$pid] = [
						'qty_key' => $first_qty_key, // “Quantity Options” -> first row enforced
						'flavors' => $flavors,
					];
				}
			}
		?>
		<div class="msb-row" data-row="<?php echo esc_attr($i); ?>">
			<div class="msb-products">
				<?php foreach ($prods as $p): 
					$pid   = $p->get_id();
					$title = $p->get_name();
				?>
				<div class="msb-card" data-product-id="<?php echo esc_attr($pid); ?>" data-is-ms="<?php echo $p->is_type('multiple_selection') ? '1':'0'; ?>">
					<div class="msb-image"><?php echo $p->get_image('woocommerce_thumbnail'); ?></div>
					<h4 class="msb-title"><?php echo esc_html($title); ?></h4>
					<div class="msb-price"><?php echo wp_kses_post($p->get_price_html()); ?></div>
					<small class="msb-id">#<?php echo (int)$pid; ?></small>

					<?php if ( isset($ms_specs[$pid]) ):
						$spec = $ms_specs[$pid];
						$label_base = function_exists('ms_get_flavor_label_base') ? ms_get_flavor_label_base($pid) : __('Flavor','woocommerce');
						$label_base = rtrim($label_base, ':');
					?>
					<div class="msb-flavors" data-qty-key="<?php echo esc_attr($spec['qty_key']); ?>">
						<div class="msb-flavor-block">
							<label><strong><?php echo esc_html($label_base); ?> 1</strong></label>
							<select class="msb-flavor-select">
								<?php
								foreach ($spec['flavors'] as $f) {
									$slug = $f['flavor'] ?? '';
									if (! $slug) continue;
									$stock = intval($f['stock'] ?? 0);
									$bbo   = (string)($f['buy_back_order'] ?? 'no') === 'yes';
									if ($stock > 0 || $bbo) {
										echo '<option value="'.esc_attr($slug).'">'.esc_html($slug).'</option>';
									}
								}
								?>
							</select>
						</div>
					</div>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
			</div>

			<div class="msb-actions">
				<button class="button button-primary msb-add-to-cart"
					data-nonce="<?php echo esc_attr($nonce); ?>"
					data-pids="<?php echo esc_attr( implode(',', $pids) ); ?>">
					<?php esc_html_e('Add Bundle to Cart','woocommerce'); ?>
				</button>
			</div>
		</div>
		<?php endforeach; ?>
	</div>

	<script>
	(function($){
		'use strict';

		function collectBundle($row) {
			const items = [];
			$row.find('.msb-card').each(function(){
				const $c = $(this);
				const pid = parseInt($c.data('product-id'),10);
				if (!pid) return;
				const isMS = String($c.data('is-ms')) === '1';

				if (!isMS) {
					items.push({ product_id: pid, qty: 1 });
					return;
				}
				// Multiple Selection: use first qty key + chosen flavors
				const qtyKey = String($c.find('.msb-flavors').data('qty-key')||'');
				const flavors = [];
				$c.find('.msb-flavor-select').each(function(){
					const v = $(this).val();
					if (v) flavors.push(v);
				});
				if (!flavors.length) return;

				items.push({
					product_id: pid,
					qty: 1,
					custom_selection_data: {
						key: qtyKey,
						flavors: flavors
					}
				});
			});
			return items;
		}

		$(document).on('click','.msb-add-to-cart', function(e){
			e.preventDefault();
			const $btn = $(this).prop('disabled', true);
			const $row = $btn.closest('.msb-row');
			const items = collectBundle($row);
			$.post('<?php echo esc_js( admin_url('admin-ajax.php') ); ?>', {
				action: 'msb_add_bundle_to_cart',
				nonce:  $btn.data('nonce'),
				items:  JSON.stringify(items || [])
			}).done(function(resp){
				if (resp && resp.success) {
					window.location = resp.data?.redirect || '<?php echo esc_js( wc_get_cart_url() ); ?>';
				} else {
					alert((resp && resp.data) ? resp.data : '<?php echo esc_js(__('Could not add bundle to cart.','woocommerce')); ?>');
					$btn.prop('disabled', false);
				}
			}).fail(function(){
				alert('<?php echo esc_js(__('AJAX error.','woocommerce')); ?>');
				$btn.prop('disabled', false);
			});
		});
	})(jQuery);
	</script>
	<?php
}

/** -------------------------
 * Frontend AJAX: Add bundle to cart
 * -------------------------- */
add_action('wp_ajax_msb_add_bundle_to_cart', 'msb_add_bundle_to_cart');
add_action('wp_ajax_nopriv_msb_add_bundle_to_cart', 'msb_add_bundle_to_cart');
function msb_add_bundle_to_cart() {
	check_ajax_referer('msb_bundle_add_nonce','nonce');

	$items_json = isset($_POST['items']) ? wp_unslash($_POST['items']) : '[]';
	$items = json_decode($items_json, true);
	if ( ! is_array($items) || empty($items) ) {
		wp_send_json_error(__('Nothing to add.','woocommerce'));
	}

	if ( ! function_exists('WC') || ! WC()->cart ) {
		wp_send_json_error(__('Cart unavailable.','woocommerce'));
	}

	foreach ($items as $it) {
		$pid = absint($it['product_id'] ?? 0);
		if (! $pid) continue;

		$qty = max(1, absint($it['qty'] ?? 1));
		$args = [];

		// Pass Multiple Selection payload if provided
		if ( ! empty($it['custom_selection_data']) && is_array($it['custom_selection_data']) ) {
			$args['custom_selection_data'] = [
				'key'     => (string) ($it['custom_selection_data']['key'] ?? ''),
				'flavors' => array_values(array_filter((array) ($it['custom_selection_data']['flavors'] ?? []))),
			];
		}

		WC()->cart->add_to_cart($pid, $qty, 0, [], $args);
	}

	wp_send_json_success(['redirect' => wc_get_cart_url()]);
}

/** ---------------------------------------------------------------------
 * CART PRICE FALLBACK (fix $0.00)
 *
 * If for any reason Woo hasn't set the price:
 * - Normal products → use product price.
 * - Multiple Selection products → read the first Quantity row enforced in the tab
 *   (the qty_key we sent) and set that row's price (and weight) as fallback.
 * --------------------------------------------------------------------- */
add_action('woocommerce_before_calculate_totals', function($cart){
	if ( is_admin() && ! defined('DOING_AJAX') ) return;
	if ( ! $cart || ! method_exists($cart, 'get_cart') ) return;

	foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
		if ( empty($cart_item['data']) || ! is_object($cart_item['data']) ) continue;
		/** @var WC_Product $prod */
		$prod = $cart_item['data'];
		$pid  = $prod->get_id();
		$price_now = (float) $prod->get_price('edit');

		// If price is already set (>0), leave it.
		if ( $price_now > 0 ) continue;

		// If Multiple Selection and we have our payload, compute fallback from meta
		$csd = $cart_item['custom_selection_data'] ?? null;
		if ( $prod->is_type('multiple_selection') && is_array($csd) ) {
			$qty_key = (string) ($csd['key'] ?? '');
			if ( $qty_key !== '' ) {
				$quantities = get_post_meta($pid, '_custom_quantity_data', true);
				if ( is_array($quantities) && isset($quantities[$qty_key]) ) {
					$row = $quantities[$qty_key];
					$row_price  = isset($row['price']) ? (float) $row['price'] : 0.0;
					$row_weight = isset($row['weight']) ? (float) $row['weight'] : 0.0;

					if ( $row_price > 0 ) {
						$prod->set_price( $row_price );
					}
					if ( $row_weight > 0 ) {
						$prod->set_weight( $row_weight );
					}
					continue;
				}
			}
		}

		// Generic fallback: use the product's stored price
		$original = wc_get_product( $pid );
		if ( $original ) {
			$prod->set_price( $original->get_price('edit') );
			if ( $original->get_weight('edit') ) {
				$prod->set_weight( $original->get_weight('edit') );
			}
		}
	}
}, 50);
