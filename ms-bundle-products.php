<?php
/**
 * ---------------------------------------------------------------------
 * Admin: Bundle Combos subpage (inline JS & CSS)
 * ---------------------------------------------------------------------
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MS_BUNDLE_COMBOS_OPTION' ) ) {
	define( 'MS_BUNDLE_COMBOS_OPTION', 'ms_bundle_combos' ); // array of rows
}

/** Register submenu under your plugin menu (change parent slug if needed). */
add_action( 'admin_menu', function () {
	$parent_slug = 'ms-multi-selection'; // adjust if your main settings page slug differs
	add_submenu_page(
		$parent_slug,
		__( 'Bundle Combos', 'woocommerce' ),
		__( 'Bundle Combos', 'woocommerce' ),
		'manage_woocommerce',
		'ms-bundles',
		'ms_render_bundles_page'
	);
} );

/** Helper: product types for dropdown (includes custom type). */
function msb_get_all_product_types_for_ui() : array {
	$types = wc_get_product_types(); // simple, variable, grouped, external, etc.
	// Ensure your custom product type appears
	if ( ! isset( $types['multiple_selection'] ) ) {
		$types['multiple_selection'] = __( 'Multiple Selection', 'woocommerce' );
	}
	return $types;
}

/** Helper: saved rows for JS boot. */
function msb_get_saved_rows_for_js() : array {
	$rows = get_option( MS_BUNDLE_COMBOS_OPTION, [] );
	if ( ! is_array( $rows ) ) $rows = [];
	$out = [];
	foreach ( $rows as $r ) {
		$out[] = [
			'product_type' => (string) ( $r['product_type'] ?? '' ),
			'product_1'    => (int) ( $r['p1'] ?? $r['product_1'] ?? 0 ),
			'product_2'    => (int) ( $r['p2'] ?? $r['product_2'] ?? 0 ),
			'product_3'    => (int) ( $r['p3'] ?? $r['product_3'] ?? 0 ),
			'active'       => ! empty( $r['active'] ),
		];
	}
	return $out;
}

/** Renderer + inline assets + save handler. */
function ms_render_bundles_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'woocommerce' ) );
	}

	// Handle save
	if ( isset( $_POST['ms_bundles_save'] ) ) {
		check_admin_referer( 'ms_bundles_save_action', 'ms_bundles_save_nonce' );

		$rows  = isset( $_POST['ms_rows'] ) ? (array) wp_unslash( $_POST['ms_rows'] ) : [];
		$clean = [];
		foreach ( $rows as $row ) {
			$product_type = sanitize_text_field( $row['product_type'] ?? '' );
			$p1 = isset( $row['product_1'] ) ? absint( $row['product_1'] ) : 0;
			$p2 = isset( $row['product_2'] ) ? absint( $row['product_2'] ) : 0;
			$p3 = isset( $row['product_3'] ) ? absint( $row['product_3'] ) : 0;
			$active = ! empty( $row['active'] ) ? 1 : 0;
			$clean[] = compact( 'product_type', 'p1', 'p2', 'p3', 'active' );
		}
		update_option( MS_BUNDLE_COMBOS_OPTION, $clean, false );

		echo '<div class="notice notice-success is-dismissible"><p>' .
			esc_html__( 'Bundle combos saved.', 'woocommerce' ) . '</p></div>';
	}

	// Data for inline JS
	$product_types = msb_get_all_product_types_for_ui();
	$saved_rows    = msb_get_saved_rows_for_js();
	$nonce         = wp_create_nonce( 'ms_bundles_nonce' );
	$ajax_url      = admin_url( 'admin-ajax.php' );

	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Bundle Combos', 'woocommerce' ); ?></h1>
		<p><?php echo esc_html__( 'Create bundle product combinations by selecting a product type, then choosing up to three products from that type. Toggle “Active” to enable the combo.', 'woocommerce' ); ?></p>

		<form method="post">
			<?php wp_nonce_field( 'ms_bundles_save_action', 'ms_bundles_save_nonce' ); ?>

			<table class="widefat striped ms-bundles-table" id="ms-bundles-table">
				<thead>
					<tr>
						<th style="width:220px;"><?php esc_html_e( 'Product Type', 'woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Select Product 1', 'woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Select Product 2', 'woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Select Product 3', 'woocommerce' ); ?></th>
						<th style="width:90px;"><?php esc_html_e( 'Active', 'woocommerce' ); ?></th>
						<th style="width:160px;"><?php esc_html_e( 'Action', 'woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody id="ms-bundles-body"><!-- rows injected by JS --></tbody>
			</table>

			<p style="margin-top:12px;">
				<button type="button" class="button button-secondary" id="ms-add-row"><?php esc_html_e( 'Add Row', 'woocommerce' ); ?></button>
			</p>

			<p>
				<button type="submit" class="button button-primary" name="ms_bundles_save" value="1"><?php esc_html_e( 'Save Changes', 'woocommerce' ); ?></button>
			</p>
		</form>
	</div>

	<!-- Inline CSS -->
	<style>
		.ms-bundles-table select{width:100%;max-width:100%}
		.ms-bundles-table td,.ms-bundles-table th{vertical-align:middle}
		.ms-bundles-table .button.ms-remove-row{margin-left:6px}
	</style>

	<!-- Inline JS -->
	<script>
	(function($){
		'use strict';

		const MSBundles = {
			ajax: <?php echo wp_json_encode( $ajax_url ); ?>,
			nonce: <?php echo wp_json_encode( $nonce ); ?>,
			productTypes: <?php echo wp_json_encode( $product_types ); ?>,
			savedRows: <?php echo wp_json_encode( $saved_rows ); ?>,
			i18n: {
				selectType: <?php echo wp_json_encode( __( 'Select a product type…', 'woocommerce' ) ); ?>,
				selectProd: <?php echo wp_json_encode( __( 'Select a product…', 'woocommerce' ) ); ?>
			}
		};

		function rowTemplate(rowIndex, typesObj, prefill) {
			const types = Object.entries(typesObj || {});
			const selectedType = prefill && prefill.product_type ? prefill.product_type : '';

			let typeOptions = `<option value="">${MSBundles.i18n.selectType}</option>`;
			for (const [val, label] of types) {
				typeOptions += `<option value="${val}" ${val===selectedType?'selected':''}>${label}</option>`;
			}

			function productSelect(name, selected) {
				const sel = selected && Number(selected) ? Number(selected) : '';
				return `
					<select class="ms-prod-select" name="ms_rows[${rowIndex}][${name}]">
						<option value="">${MSBundles.i18n.selectProd}</option>
						${sel ? `<option value="${sel}" selected>(#${sel})</option>` : ''}
					</select>
				`;
			}

			return `
				<tr class="ms-row" data-index="${rowIndex}">
					<td>
						<select class="ms-type-select" name="ms_rows[${rowIndex}][product_type]">
							${typeOptions}
						</select>
					</td>
					<td>${productSelect('product_1', prefill && prefill.product_1)}</td>
					<td>${productSelect('product_2', prefill && prefill.product_2)}</td>
					<td>${productSelect('product_3', prefill && prefill.product_3)}</td>
					<td style="text-align:center;">
						<label>
							<input type="checkbox" name="ms_rows[${rowIndex}][active]" value="1" ${(prefill && prefill.active)?'checked':''} />
						</label>
					</td>
					<td>
						<button type="button" class="button button-secondary ms-add-below">+ Add</button>
						<button type="button" class="button ms-remove-row">Remove</button>
					</td>
				</tr>
			`;
		}

		function loadProductsIntoRow($row, productType, preselectedIds) {
			if (!productType) {
				$row.find('select.ms-prod-select').each(function(){
					$(this).html(`<option value="">${MSBundles.i18n.selectProd}</option>`);
				});
				return;
			}
			$.post(MSBundles.ajax, {
				action: 'msb_get_products_by_type',
				nonce: MSBundles.nonce,
				product_type: productType
			}).done(function(resp){
				if (!resp || !resp.success) return;
				const opts = (resp.data && resp.data.products) ? resp.data.products : [];
				const optionsHtml = ['<option value="">'+MSBundles.i18n.selectProd+'</option>']
					.concat(opts.map(o => `<option value="${o.id}">${o.text}</option>`))
					.join('');
				$row.find('select.ms-prod-select').each(function(i){
					const $sel = $(this);
					const pre = Array.isArray(preselectedIds) ? preselectedIds[i] : null;
					$sel.html(optionsHtml);
					if (pre && Number(pre)) $sel.val(String(pre));
				});
			});
		}

		$(function(){
			const $tbody = $('#ms-bundles-body');
			let rowCounter = 0;

			// Boot existing rows or a blank row
			const saved = Array.isArray(MSBundles.savedRows) ? MSBundles.savedRows : [];
			if (saved.length) {
				saved.forEach(function(r){
					const html = rowTemplate(rowCounter, MSBundles.productTypes, r);
					$tbody.append(html);
					const $row = $tbody.find('tr[data-index="'+rowCounter+'"]');
					if (r && r.product_type) {
						loadProductsIntoRow($row, r.product_type, [r.product_1, r.product_2, r.product_3]);
					}
					rowCounter++;
				});
			} else {
				$tbody.append(rowTemplate(rowCounter++, MSBundles.productTypes));
			}

			// Add blank row (bottom)
			$('#ms-add-row').on('click', function(e){
				e.preventDefault();
				$tbody.append(rowTemplate(rowCounter++, MSBundles.productTypes));
			});

			// Add below clicked row
			$tbody.on('click', '.ms-add-below', function(){
				const $tr = $(this).closest('tr');
				$(rowTemplate(rowCounter++, MSBundles.productTypes)).insertAfter($tr);
			});

			// Remove row (keep at least one)
			$tbody.on('click', '.ms-remove-row', function(){
				const $row = $(this).closest('tr');
				if ($tbody.find('tr').length === 1) {
					$row.find('select').val('');
					$row.find('input[type=checkbox]').prop('checked', false);
					$row.find('.ms-type-select').val('');
					$row.trigger('change');
					return;
				}
				$row.remove();
			});

			// On type change, load its products for all three selects in that row
			$tbody.on('change', '.ms-type-select', function(){
				const $row = $(this).closest('tr');
				const type  = $(this).val();
				loadProductsIntoRow($row, type, null);
			});
		});
	})(jQuery);
	</script>
	<?php
}

/** AJAX: fetch products by type for dropdowns. */
add_action( 'wp_ajax_msb_get_products_by_type', function () {
	check_ajax_referer( 'ms_bundles_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( 'forbidden', 403 );
	}

	$type = isset( $_POST['product_type'] ) ? sanitize_text_field( wp_unslash( $_POST['product_type'] ) ) : '';
	if ( $type === '' ) {
		wp_send_json_success( [ 'products' => [] ] );
	}

	$args = [
		'type'    => $type,          // supports custom types like "multiple_selection"
		'status'  => 'publish',
		'limit'   => -1,
		'return'  => 'ids',
		'orderby' => 'title',
		'order'   => 'ASC',
	];

	$ids  = wc_get_products( $args );
	$list = [];
	foreach ( $ids as $pid ) {
		$list[] = [
			'id'   => (int) $pid,
			'text' => get_the_title( $pid ) ?: ( '#' . (int) $pid ),
		];
	}

	wp_send_json_success( [ 'products' => $list ] );
} );
