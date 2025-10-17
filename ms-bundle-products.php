<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the submenu page for Bundle Products
 */
function register_bundle_products_page() {
    add_submenu_page(
        'wmsp-type',
        __('Bundle Products', 'woocommerce-multiple-selection'),
        __('Bundle Products', 'woocommerce-multiple-selection'),
        'manage_options',
        'bundle-products',
        'ms_bundle_products_page_screen'
    );
}
add_action('admin_menu', 'register_bundle_products_page', 14);

/**
 * Render the Bundle Products page
 */
function ms_bundle_products_page_screen() {
    if (!current_user_can('manage_options')) return;
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Bundle Products', 'woocommerce-multiple-selection'); ?></h1>
        <form method="post" id="bundle-form">
            <?php wp_nonce_field('ms_bundle_nonce', 'ms_nonce'); ?>
            <table id="bundle-table" class="widefat">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Product Type', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Select Product 1', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Select Product 2', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Select Product 3', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Active', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Action', 'woocommerce-multiple-selection'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $bundles = get_option('ms_bundle_products', []);
                    foreach ($bundles as $index => $bundle) {
                        ms_render_bundle_row($index, $bundle);
                    }
                    ?>
                </tbody>
            </table>
            <button type="button" class="button add-bundle"><?php esc_html_e('Add Bundle', 'woocommerce-multiple-selection'); ?></button>
            <?php submit_button(__('Save Bundles', 'woocommerce-multiple-selection')); ?>
        </form>
    </div>
    <script>
    jQuery(function($) {
        const $table = $('#bundle-table');
        const $tbody = $table.find('tbody');

        function renderBundleRow(index, bundle) {
            const rowTemplate = `
                <tr data-index="${index}">
                    <td>
                        <select class="product-type" name="bundle[${index}][product_type]">
                            <option value="simple" ${bundle.product_type === 'simple' ? 'selected' : ''}>Simple</option>
                            <option value="variable" ${bundle.product_type === 'variable' ? 'selected' : ''}>Variable</option>
                            <option value="multiple_selection" ${bundle.product_type === 'multiple_selection' ? 'selected' : ''}>Multiple Selection</option>
                            <!-- Add more product types as needed -->
                        </select>
                    </td>
                    <td>
                        <select class="product-select" name="bundle[${index}][product_1]">
                            <option value="">Select Product</option>
                            <!-- Products will be populated dynamically based on product type -->
                        </select>
                    </td>
                    <td>
                        <select class="product-select" name="bundle[${index}][product_2]">
                            <option value="">Select Product</option>
                            <!-- Products will be populated dynamically based on product type -->
                        </select>
                    </td>
                    <td>
                        <select class="product-select" name="bundle[${index}][product_3]">
                            <option value="">Select Product</option>
                            <!-- Products will be populated dynamically based on product type -->
                        </select>
                    </td>
                    <td>
                        <input type="checkbox" name="bundle[${index}][active]" ${bundle.active ? 'checked' : ''}>
                    </td>
                    <td>
                        <button type="button" class="button remove-bundle"><?php esc_html_e('Remove', 'woocommerce-multiple-selection'); ?></button>
                    </td>
                </tr>
            `;
            $tbody.append(rowTemplate);
            populateProducts($tbody.find(`tr[data-index="${index}"]`), bundle.product_type);
        }

        function populateProducts($row, productType) {
            const $selects = $row.find('.product-select');
            $selects.empty().append('<option value="">Select Product</option>');
            $.ajax({
                url: ajaxurl,
                method: 'POST',
                dataType: 'json',
                data: {
                    action: 'get_products_by_type',
                    product_type: productType,
                    security: '<?php echo esc_js(wp_create_nonce('ms_bundle_nonce')); ?>'
                },
                success: function(response) {
                    if (response.success && Array.isArray(response.data)) {
                        response.data.forEach(product => {
                            $selects.each(function() {
                                const $select = $(this);
                                const selected = $select.attr('name') === `bundle[${$row.data('index')}][product_1]` ? product.value === '<?php echo esc_js($bundles[$index]['product_1'] ?? ''); ?>' : false;
                                $select.append(`<option value="${product.value}" ${selected ? 'selected' : ''}>${product.text}</option>`);
                            });
                        });
                    }
                }
            });
        }

        $table.on('change', '.product-type', function() {
            const $row = $(this).closest('tr');
            const productType = $(this).val();
            populateProducts($row, productType);
        });

        $table.on('click', '.add-bundle', function() {
            const newIndex = $tbody.find('tr').length;
            renderBundleRow(newIndex, { product_type: 'simple', product_1: '', product_2: '', product_3: '', active: true });
        });

        $table.on('click', '.remove-bundle', function() {
            $(this).closest('tr').remove();
        });

        $('#bundle-form').on('submit', function(event) {
            event.preventDefault();
            const bundles = [];
            $tbody.find('tr').each(function() {
                const $row = $(this);
                bundles.push({
                    product_type: $row.find('.product-type').val(),
                    product_1: $row.find('[name$="[product_1]"]').val(),
                    product_2: $row.find('[name$="[product_2]"]').val(),
                    product_3: $row.find('[name$="[product_3]"]').val(),
                    active: $row.find('[name$="[active]"]').is(':checked')
                });
            });
            $.ajax({
                url: ajaxurl,
                method: 'POST',
                dataType: 'json',
                data: {
                    action: 'save_bundle_products',
                    bundles: JSON.stringify(bundles),
                    security: '<?php echo esc_js(wp_create_nonce('ms_bundle_nonce')); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        alert('Bundles saved successfully.');
                    } else {
                        alert('Failed to save bundles.');
                    }
                }
            });
        });

        // Initial render for existing bundles
        <?php
        foreach ($bundles as $index => $bundle) {
            echo "renderBundleRow($index, " . json_encode($bundle) . ");\n";
        }
        ?>
    });
    </script>
    <?php
}

/**
 * Function to render a bundle row
 */
function ms_render_bundle_row($index, $bundle) {
    ?>
    <tr data-index="<?php echo esc_attr($index); ?>">
        <td>
            <select class="product-type" name="bundle[<?php echo esc_attr($index); ?>][product_type]">
                <option value="simple" <?php selected($bundle['product_type'], 'simple'); ?>>Simple</option>
                <option value="variable" <?php selected($bundle['product_type'], 'variable'); ?>>Variable</option>
                <option value="multiple_selection" <?php selected($bundle['product_type'], 'multiple_selection'); ?>>Multiple Selection</option>
                <!-- Add more product types as needed -->
            </select>
        </td>
        <td>
            <select class="product-select" name="bundle[<?php echo esc_attr($index); ?>][product_1]">
                <option value="">Select Product</option>
                <!-- Products will be populated dynamically based on product type -->
            </select>
        </td>
        <td>
            <select class="product-select" name="bundle[<?php echo esc_attr($index); ?>][product_2]">
                <option value="">Select Product</option>
                <!-- Products will be populated dynamically based on product type -->
            </select>
        </td>
        <td>
            <select class="product-select" name="bundle[<?php echo esc_attr($index); ?>][product_3]">
                <option value="">Select Product</option>
                <!-- Products will be populated dynamically based on product type -->
            </select>
        </td>
        <td>
            <input type="checkbox" name="bundle[<?php echo esc_attr($index); ?>][active]" <?php checked($bundle['active'], true); ?>>
        </td>
        <td>
            <button type="button" class="button remove-bundle"><?php esc_html_e('Remove', 'woocommerce-multiple-selection'); ?></button>
        </td>
    </tr>
    <?php
}

/**
 * AJAX handler to get products by type
 */
add_action('wp_ajax_get_products_by_type', function() {
    check_ajax_referer('ms_bundle_nonce', 'security');
    $productType = isset($_POST['product_type']) ? sanitize_text_field($_POST['product_type']) : '';
    $args = [
        'post_type' => 'product',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'tax_query' => [
            [
                'taxonomy' => 'product_type',
                'field' => 'slug',
                'terms' => $productType
            ]
        ]
    ];
    $products = get_posts($args);
    $response = [];
    foreach ($products as $product_id) {
        $product = wc_get_product($product_id);
        if ($product) {
            $response[] = [
                'value' => $product_id,
                'text' => $product->get_name()
            ];
        }
    }
    wp_send_json_success($response);
});

/**
 * AJAX handler to save bundle products
 */
add_action('wp_ajax_save_bundle_products', function() {
    check_ajax_referer('ms_bundle_nonce', 'security');
    $bundles = isset($_POST['bundles']) ? json_decode(stripslashes($_POST['bundles']), true) : [];
    if (is_array($bundles)) {
        update_option('ms_bundle_products', $bundles);
        wp_send_json_success();
    } else {
        wp_send_json_error();
    }
});