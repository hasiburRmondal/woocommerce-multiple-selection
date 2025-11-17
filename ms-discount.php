<?php
/**
 * Category-based Discount System for Multiple Selection Products
 * Allows setting discounts for specific product categories with flexible discount types
 * 
 * @package WooCommerce_Multiple_Selection
 * @version 1.0.0
 */

if (!defined('ABSPATH')) exit;

/**
 * Add admin menu for category discounts
 */
add_action('admin_menu', 'ms_category_discount_menu', 60);
function ms_category_discount_menu() {
    add_submenu_page(
        'wmsp-type',
        __('Category Discounts', 'woocommerce-multiple-selection'),
        __('Category Discounts', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-category-discounts',
        'ms_category_discount_page'
    );
}

/**
 * Render the admin page
 */
function ms_category_discount_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(__('You do not have sufficient permissions to access this page.'));
    }

    // Handle form submission
    if (isset($_POST['ms_save_category_discounts']) && check_admin_referer('ms_category_discount_nonce', 'ms_category_discount_nonce')) {
        ms_save_category_discounts($_POST);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Category discounts saved successfully!', 'woocommerce-multiple-selection') . '</p></div>';
    }

    // Handle delete action
    if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['rule_id']) && check_admin_referer('ms_delete_discount_' . $_GET['rule_id'], 'nonce')) {
        ms_delete_category_discount($_GET['rule_id']);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Discount rule deleted successfully!', 'woocommerce-multiple-selection') . '</p></div>';
    }

    $discounts = get_option('ms_category_discounts', []);
    $categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
    ?>
    
    <div class="wrap ms-category-discounts-wrap">
        <h1><?php esc_html_e('Category Discounts', 'woocommerce-multiple-selection'); ?></h1>
        <p class="description">
            <?php esc_html_e('Set discounts that apply to cart line items from the same product category. Discounts are calculated based on the total of all items in each category.', 'woocommerce-multiple-selection'); ?>
        </p>

        <!-- Existing Discount Rules -->
        <?php if (!empty($discounts)) : ?>
            <h2><?php esc_html_e('Active Discount Rules', 'woocommerce-multiple-selection'); ?></h2>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th><?php esc_html_e('Category', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Discount Type', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Discount Value', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Min. Quantity', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Min. Amount', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Status', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Actions', 'woocommerce-multiple-selection'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($discounts as $index => $discount) : 
                        $category = get_term($discount['category_id'], 'product_cat');
                        $category_name = $category && !is_wp_error($category) ? $category->name : __('(Deleted Category)', 'woocommerce-multiple-selection');
                    ?>
                        <tr>
                            <td><?php echo esc_html($index + 1); ?></td>
                            <td><strong><?php echo esc_html($category_name); ?></strong></td>
                            <td>
                                <?php 
                                $types = [
                                    'percentage' => __('Percentage', 'woocommerce-multiple-selection'),
                                    'fixed' => __('Fixed Amount', 'woocommerce-multiple-selection'),
                                    'tiered_percentage' => __('Tiered Percentage', 'woocommerce-multiple-selection'),
                                    'tiered_fixed' => __('Tiered Fixed', 'woocommerce-multiple-selection'),
                                ];
                                echo esc_html($types[$discount['discount_type']] ?? $discount['discount_type']);
                                ?>
                            </td>
                            <td>
                                <?php 
                                if (in_array($discount['discount_type'], ['tiered_percentage', 'tiered_fixed'])) {
                                    echo '<em>' . esc_html__('See tiers below', 'woocommerce-multiple-selection') . '</em>';
                                } else {
                                    echo $discount['discount_type'] === 'percentage' 
                                        ? esc_html($discount['discount_value']) . '%' 
                                        : wc_price($discount['discount_value']);
                                }
                                ?>
                            </td>
                            <td><?php echo esc_html($discount['min_quantity'] ?? 0); ?></td>
                            <td><?php echo $discount['min_amount'] ? wc_price($discount['min_amount']) : '—'; ?></td>
                            <td>
                                <?php if ($discount['enabled']) : ?>
                                    <span class="ms-status-badge ms-status-active"><?php esc_html_e('Active', 'woocommerce-multiple-selection'); ?></span>
                                <?php else : ?>
                                    <span class="ms-status-badge ms-status-inactive"><?php esc_html_e('Inactive', 'woocommerce-multiple-selection'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="#" class="button button-small ms-edit-discount" data-index="<?php echo esc_attr($index); ?>">
                                    <?php esc_html_e('Edit', 'woocommerce-multiple-selection'); ?>
                                </a>
                                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'delete', 'rule_id' => $index]), 'ms_delete_discount_' . $index, 'nonce')); ?>" 
                                   class="button button-small button-link-delete" 
                                   onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this discount rule?', 'woocommerce-multiple-selection'); ?>')">
                                    <?php esc_html_e('Delete', 'woocommerce-multiple-selection'); ?>
                                </a>
                            </td>
                        </tr>
                        <?php if (!empty($discount['tiers']) && is_array($discount['tiers'])) : ?>
                            <tr class="ms-tier-details">
                                <td></td>
                                <td colspan="7">
                                    <strong><?php esc_html_e('Discount Tiers:', 'woocommerce-multiple-selection'); ?></strong>
                                    <ul style="margin: 5px 0 5px 20px;">
                                        <?php foreach ($discount['tiers'] as $tier) : ?>
                                            <li>
                                                <?php 
                                                printf(
                                                    esc_html__('From %s items: %s', 'woocommerce-multiple-selection'),
                                                    '<strong>' . esc_html($tier['min_qty']) . '</strong>',
                                                    $discount['discount_type'] === 'tiered_percentage' 
                                                        ? '<strong>' . esc_html($tier['value']) . '%</strong>' 
                                                        : '<strong>' . wc_price($tier['value']) . '</strong>'
                                                );
                                                ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <br>
        <?php endif; ?>

        <!-- Add/Edit Discount Form -->
        <div class="ms-discount-form-container">
            <h2 id="ms-form-title"><?php esc_html_e('Add New Discount Rule', 'woocommerce-multiple-selection'); ?></h2>
            
            <form method="post" id="ms-category-discount-form">
                <?php wp_nonce_field('ms_category_discount_nonce', 'ms_category_discount_nonce'); ?>
                <input type="hidden" name="ms_save_category_discounts" value="1">
                <input type="hidden" name="edit_index" id="edit_index" value="">

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="category_id"><?php esc_html_e('Product Category', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="category_id" id="category_id" required style="min-width: 300px;">
                                <option value=""><?php esc_html_e('— Select Category —', 'woocommerce-multiple-selection'); ?></option>
                                <?php foreach ($categories as $cat) : ?>
                                    <option value="<?php echo esc_attr($cat->term_id); ?>">
                                        <?php echo esc_html($cat->name); ?> (<?php echo esc_html($cat->count); ?> <?php esc_html_e('products', 'woocommerce-multiple-selection'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Select the product category this discount applies to.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="discount_type"><?php esc_html_e('Discount Type', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="discount_type" id="discount_type" required style="min-width: 300px;">
                                <option value="percentage"><?php esc_html_e('Percentage Discount (%)', 'woocommerce-multiple-selection'); ?></option>
                                <option value="fixed"><?php esc_html_e('Fixed Amount Discount', 'woocommerce-multiple-selection'); ?></option>
                                <option value="tiered_percentage"><?php esc_html_e('Tiered Percentage (Quantity-based)', 'woocommerce-multiple-selection'); ?></option>
                                <option value="tiered_fixed"><?php esc_html_e('Tiered Fixed Amount (Quantity-based)', 'woocommerce-multiple-selection'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Choose how the discount should be calculated.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr class="simple-discount-row">
                        <th scope="row">
                            <label for="discount_value"><span class="discount-label"><?php esc_html_e('Discount Value', 'woocommerce-multiple-selection'); ?></span> <span class="required">*</span></label>
                        </th>
                        <td>
                            <input type="number" name="discount_value" id="discount_value" step="0.01" min="0" style="width: 200px;">
                            <span class="discount-unit">%</span>
                            <p class="description discount-description">
                                <?php esc_html_e('Enter the discount percentage (e.g., 10 for 10% off).', 'woocommerce-multiple-selection'); ?>
                            </p>
                        </td>
                    </tr>

                    <!-- Tiered Discount Section -->
                    <tr class="tiered-discount-row" style="display: none;">
                        <th scope="row">
                            <label><?php esc_html_e('Discount Tiers', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <div id="tier-container">
                                <div class="tier-row" data-tier="0">
                                    <input type="number" name="tiers[0][min_qty]" placeholder="<?php esc_attr_e('Min Qty', 'woocommerce-multiple-selection'); ?>" min="1" style="width: 100px;" class="tier-min-qty">
                                    <input type="number" name="tiers[0][value]" placeholder="<?php esc_attr_e('Discount', 'woocommerce-multiple-selection'); ?>" step="0.01" min="0" style="width: 120px;" class="tier-value">
                                    <span class="tier-unit">%</span>
                                    <button type="button" class="button remove-tier" style="display: none;"><?php esc_html_e('Remove', 'woocommerce-multiple-selection'); ?></button>
                                </div>
                            </div>
                            <button type="button" class="button" id="add-tier"><?php esc_html_e('+ Add Tier', 'woocommerce-multiple-selection'); ?></button>
                            <p class="description"><?php esc_html_e('Add quantity tiers with different discount values. Example: 2 items = 5%, 5 items = 10%, 10 items = 15%', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="min_quantity"><?php esc_html_e('Minimum Quantity', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <input type="number" name="min_quantity" id="min_quantity" value="0" min="0" style="width: 200px;">
                            <p class="description"><?php esc_html_e('Minimum total quantity of items in this category required to apply discount (0 = no minimum).', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="min_amount"><?php esc_html_e('Minimum Amount', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <input type="number" name="min_amount" id="min_amount" value="0" step="0.01" min="0" style="width: 200px;">
                            <span><?php echo esc_html(get_woocommerce_currency_symbol()); ?></span>
                            <p class="description"><?php esc_html_e('Minimum cart subtotal for this category required to apply discount (0 = no minimum).', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="enabled"><?php esc_html_e('Enable Discount', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="enabled" id="enabled" value="1" checked>
                                <?php esc_html_e('Active', 'woocommerce-multiple-selection'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Uncheck to temporarily disable this discount without deleting it.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save Discount Rule', 'woocommerce-multiple-selection'), 'primary', 'submit', false); ?>
                <button type="button" class="button" id="cancel-edit" style="display: none; margin-left: 10px;"><?php esc_html_e('Cancel', 'woocommerce-multiple-selection'); ?></button>
            </form>
        </div>
    </div>

    <style>
        .ms-category-discounts-wrap {
            max-width: 1200px;
        }
        .ms-discount-form-container {
            background: #fff;
            border: 1px solid #ccd0d4;
            padding: 20px;
            margin-top: 20px;
        }
        .ms-status-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .ms-status-active {
            background: #00a32a;
            color: #fff;
        }
        .ms-status-inactive {
            background: #dba617;
            color: #fff;
        }
        .required {
            color: #d63638;
        }
        .tier-row {
            margin-bottom: 10px;
            padding: 10px;
            background: #f6f7f7;
            border-radius: 4px;
        }
        .tier-row input {
            margin-right: 5px;
        }
        .tier-unit {
            font-weight: bold;
            margin: 0 10px;
        }
        .ms-tier-details td {
            background: #f9f9f9;
            border-left: 3px solid #2271b1;
        }
        #tier-container {
            margin-bottom: 10px;
        }
    </style>

    <script>
    jQuery(document).ready(function($) {
        let tierCount = 0;
        const discountsData = <?php echo wp_json_encode($discounts); ?>;

        // Toggle discount type fields
        $('#discount_type').on('change', function() {
            const type = $(this).val();
            const isTiered = type === 'tiered_percentage' || type === 'tiered_fixed';
            const isPercentage = type === 'percentage' || type === 'tiered_percentage';
            
            if (isTiered) {
                $('.simple-discount-row').hide();
                $('.tiered-discount-row').show();
                $('#discount_value').removeAttr('required');
            } else {
                $('.simple-discount-row').show();
                $('.tiered-discount-row').hide();
                $('#discount_value').attr('required', 'required');
            }

            // Update unit display
            if (isPercentage) {
                $('.discount-unit').text('%');
                $('.tier-unit').text('%');
                $('.discount-description').text('<?php esc_html_e('Enter the discount percentage (e.g., 10 for 10% off).', 'woocommerce-multiple-selection'); ?>');
            } else if (type === 'fixed') {
                $('.discount-unit').text('<?php echo esc_js(get_woocommerce_currency_symbol()); ?>');
                $('.discount-description').text('<?php esc_html_e('Enter the fixed discount amount.', 'woocommerce-multiple-selection'); ?>');
            } else {
                $('.tier-unit').text('<?php echo esc_js(get_woocommerce_currency_symbol()); ?>');
            }
        });

        // Add tier
        $('#add-tier').on('click', function() {
            tierCount++;
            const unit = $('#discount_type').val() === 'tiered_percentage' ? '%' : '<?php echo esc_js(get_woocommerce_currency_symbol()); ?>';
            const newTier = `
                <div class="tier-row" data-tier="${tierCount}">
                    <input type="number" name="tiers[${tierCount}][min_qty]" placeholder="<?php esc_attr_e('Min Qty', 'woocommerce-multiple-selection'); ?>" min="1" style="width: 100px;" class="tier-min-qty">
                    <input type="number" name="tiers[${tierCount}][value]" placeholder="<?php esc_attr_e('Discount', 'woocommerce-multiple-selection'); ?>" step="0.01" min="0" style="width: 120px;" class="tier-value">
                    <span class="tier-unit">${unit}</span>
                    <button type="button" class="button remove-tier"><?php esc_html_e('Remove', 'woocommerce-multiple-selection'); ?></button>
                </div>
            `;
            $('#tier-container').append(newTier);
            updateRemoveButtons();
        });

        // Remove tier
        $(document).on('click', '.remove-tier', function() {
            $(this).closest('.tier-row').remove();
            updateRemoveButtons();
        });

        function updateRemoveButtons() {
            const tierRows = $('.tier-row');
            if (tierRows.length > 1) {
                $('.remove-tier').show();
            } else {
                $('.remove-tier').hide();
            }
        }

        // Edit discount
        $('.ms-edit-discount').on('click', function(e) {
            e.preventDefault();
            const index = $(this).data('index');
            const discount = discountsData[index];
            
            if (!discount) return;

            // Populate form
            $('#edit_index').val(index);
            $('#category_id').val(discount.category_id);
            $('#discount_type').val(discount.discount_type).trigger('change');
            $('#discount_value').val(discount.discount_value);
            $('#min_quantity').val(discount.min_quantity || 0);
            $('#min_amount').val(discount.min_amount || 0);
            $('#enabled').prop('checked', discount.enabled);

            // Handle tiers if present
            if (discount.tiers && discount.tiers.length > 0) {
                $('#tier-container').empty();
                discount.tiers.forEach((tier, i) => {
                    const unit = discount.discount_type === 'tiered_percentage' ? '%' : '<?php echo esc_js(get_woocommerce_currency_symbol()); ?>';
                    const tierHtml = `
                        <div class="tier-row" data-tier="${i}">
                            <input type="number" name="tiers[${i}][min_qty]" value="${tier.min_qty}" placeholder="<?php esc_attr_e('Min Qty', 'woocommerce-multiple-selection'); ?>" min="1" style="width: 100px;" class="tier-min-qty">
                            <input type="number" name="tiers[${i}][value]" value="${tier.value}" placeholder="<?php esc_attr_e('Discount', 'woocommerce-multiple-selection'); ?>" step="0.01" min="0" style="width: 120px;" class="tier-value">
                            <span class="tier-unit">${unit}</span>
                            <button type="button" class="button remove-tier">${i > 0 ? '<?php esc_html_e('Remove', 'woocommerce-multiple-selection'); ?>' : ''}</button>
                        </div>
                    `;
                    $('#tier-container').append(tierHtml);
                });
                tierCount = discount.tiers.length - 1;
                updateRemoveButtons();
            }

            // Update UI
            $('#ms-form-title').text('<?php esc_html_e('Edit Discount Rule', 'woocommerce-multiple-selection'); ?>');
            $('#cancel-edit').show();
            
            // Scroll to form
            $('html, body').animate({
                scrollTop: $('#ms-category-discount-form').offset().top - 50
            }, 500);
        });

        // Cancel edit
        $('#cancel-edit').on('click', function() {
            $('#ms-category-discount-form')[0].reset();
            $('#edit_index').val('');
            $('#ms-form-title').text('<?php esc_html_e('Add New Discount Rule', 'woocommerce-multiple-selection'); ?>');
            $(this).hide();
            $('#discount_type').trigger('change');
        });

        // Initialize
        $('#discount_type').trigger('change');
    });
    </script>

    <?php
}

/**
 * Save category discounts
 */
function ms_save_category_discounts($post_data) {
    $discounts = get_option('ms_category_discounts', []);
    
    $edit_index = isset($post_data['edit_index']) && $post_data['edit_index'] !== '' ? (int)$post_data['edit_index'] : -1;
    
    $new_discount = [
        'category_id' => (int)$post_data['category_id'],
        'discount_type' => sanitize_text_field($post_data['discount_type']),
        'discount_value' => isset($post_data['discount_value']) ? (float)$post_data['discount_value'] : 0,
        'min_quantity' => isset($post_data['min_quantity']) ? (int)$post_data['min_quantity'] : 0,
        'min_amount' => isset($post_data['min_amount']) ? (float)$post_data['min_amount'] : 0,
        'enabled' => isset($post_data['enabled']) && $post_data['enabled'] === '1',
        'tiers' => []
    ];

    // Handle tiered discounts
    if (in_array($new_discount['discount_type'], ['tiered_percentage', 'tiered_fixed']) && isset($post_data['tiers'])) {
        foreach ($post_data['tiers'] as $tier) {
            if (!empty($tier['min_qty']) && isset($tier['value'])) {
                $new_discount['tiers'][] = [
                    'min_qty' => (int)$tier['min_qty'],
                    'value' => (float)$tier['value']
                ];
            }
        }
        // Sort tiers by min_qty ascending
        usort($new_discount['tiers'], function($a, $b) {
            return $a['min_qty'] - $b['min_qty'];
        });
    }

    if ($edit_index >= 0 && isset($discounts[$edit_index])) {
        $discounts[$edit_index] = $new_discount;
    } else {
        $discounts[] = $new_discount;
    }

    update_option('ms_category_discounts', $discounts);
}

/**
 * Delete a category discount
 */
function ms_delete_category_discount($index) {
    $discounts = get_option('ms_category_discounts', []);
    if (isset($discounts[$index])) {
        unset($discounts[$index]);
        $discounts = array_values($discounts); // Reindex
        update_option('ms_category_discounts', $discounts);
    }
}

/**
 * Apply category discounts to cart
 */
add_action('woocommerce_cart_calculate_fees', 'ms_apply_category_discounts', 20);
function ms_apply_category_discounts($cart) {
    if (is_admin() && !defined('DOING_AJAX')) return;
    if (did_action('woocommerce_cart_calculate_fees') >= 2) return;

    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) return;

    // Group cart items by category
    $category_totals = [];
    $category_quantities = [];
    $category_item_count = [];

    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        $product_id = $cart_item['product_id'];
        $product_categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);

        if (empty($product_categories) || is_wp_error($product_categories)) continue;

        $line_total = $cart_item['line_total'];
        $line_qty = $cart_item['quantity'];

        // Count pieces/flavors for Multiple Selection products
        $pieces_count = 1;
        if (isset($cart_item['custom_selection_data']) && is_array($cart_item['custom_selection_data'])) {
            if (isset($cart_item['custom_selection_data']['flavors']) && is_array($cart_item['custom_selection_data']['flavors'])) {
                $pieces_count = count($cart_item['custom_selection_data']['flavors']);
            }
        }

        // Calculate total items (pieces × cart quantity)
        $total_items = $pieces_count * $line_qty;

        foreach ($product_categories as $cat_id) {
            if (!isset($category_totals[$cat_id])) {
                $category_totals[$cat_id] = 0;
                $category_quantities[$cat_id] = 0;
                $category_item_count[$cat_id] = 0;
            }
            $category_totals[$cat_id] += $line_total;
            $category_quantities[$cat_id] += $line_qty;
            $category_item_count[$cat_id] += $total_items;
        }
    }

    // Debug log for admins
    if (current_user_can('manage_options')) {
        error_log('MS Discount Debug - Category Counts: ' . print_r($category_item_count, true));
        error_log('MS Discount Debug - Category Totals: ' . print_r($category_totals, true));
    }

    // Apply discounts for each category
    $applied_discounts = [];
    
    foreach ($discounts as $index => $discount) {
        if (!$discount['enabled']) continue;

        $cat_id = $discount['category_id'];
        if (!isset($category_totals[$cat_id])) {
            if (current_user_can('manage_options')) {
                error_log("MS Discount: Category {$cat_id} not found in cart");
            }
            continue;
        }

        $total = $category_totals[$cat_id];
        $qty = $category_quantities[$cat_id];
        $item_count = $category_item_count[$cat_id];

        if (current_user_can('manage_options')) {
            $cat = get_term($cat_id, 'product_cat');
            error_log("MS Discount: Checking {$cat->name} - Items: {$item_count}, Min Required: {$discount['min_quantity']}, Total: \${$total}");
        }

        // Check minimum requirements
        if ($discount['min_quantity'] > 0 && $item_count < $discount['min_quantity']) {
            if (current_user_can('manage_options')) {
                error_log("MS Discount: Failed min quantity check ({$item_count} < {$discount['min_quantity']})");
            }
            continue;
        }
        
        if ($discount['min_amount'] > 0 && $total < $discount['min_amount']) {
            if (current_user_can('manage_options')) {
                error_log("MS Discount: Failed min amount check (\${$total} < \${$discount['min_amount']})");
            }
            continue;
        }

        $discount_amount = 0;
        $category = get_term($cat_id, 'product_cat');
        $category_name = $category && !is_wp_error($category) ? $category->name : __('Category', 'woocommerce-multiple-selection');

        // Prevent duplicate discounts for same category
        if (isset($applied_discounts[$cat_id])) continue;

        switch ($discount['discount_type']) {
            case 'percentage':
                $discount_amount = ($total * $discount['discount_value']) / 100;
                $label = sprintf(
                    __('%s Discount (%s%%)', 'woocommerce-multiple-selection'),
                    $category_name,
                    number_format($discount['discount_value'], 2)
                );
                break;

            case 'fixed':
                $discount_amount = min($discount['discount_value'], $total);
                $label = sprintf(
                    __('%s Discount', 'woocommerce-multiple-selection'),
                    $category_name
                );
                break;

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    $applicable_tier = null;
                    foreach ($discount['tiers'] as $tier) {
                        if ($item_count >= $tier['min_qty']) {
                            $applicable_tier = $tier;
                        }
                    }
                    
                    if ($applicable_tier) {
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            $discount_amount = ($total * $applicable_tier['value']) / 100;
                            $label = sprintf(
                                __('%s Discount (%s%% - %s+ items)', 'woocommerce-multiple-selection'),
                                $category_name,
                                number_format($applicable_tier['value'], 2),
                                $applicable_tier['min_qty']
                            );
                        } else {
                            $discount_amount = min($applicable_tier['value'], $total);
                            $label = sprintf(
                                __('%s Discount (%s+ items)', 'woocommerce-multiple-selection'),
                                $category_name,
                                $applicable_tier['min_qty']
                            );
                        }
                    }
                }
                break;
        }

        // Apply the discount
        if ($discount_amount > 0) {
            if (current_user_can('manage_options')) {
                error_log("MS Discount: Applying \${$discount_amount} discount for {$category_name}");
            }
            $cart->add_fee($label, -abs($discount_amount), true);
            $applied_discounts[$cat_id] = true;
        } else {
            if (current_user_can('manage_options')) {
                error_log("MS Discount: No discount calculated for {$category_name}");
            }
        }
    }
}

/**
 * Enhanced debug output for admins
 */
function ms_debug_discount_calculation() {
    if (!current_user_can('manage_options')) return;
    
    $discounts = get_option('ms_category_discounts', []);
    
    echo '<div style="background:#ffffcc;padding:15px;margin:20px 0;border:2px solid #e74c3c;">';
    echo '<h4 style="margin-top:0;">🔍 Debug: Category Discount Info (Admin Only)</h4>';
    
    // Show configured discounts
    echo '<strong>Configured Discounts:</strong><br>';
    if (empty($discounts)) {
        echo '❌ No discounts configured.<br>';
    } else {
        foreach ($discounts as $i => $d) {
            $cat = get_term($d['category_id'], 'product_cat');
            echo sprintf(
                '#%d: <strong>%s</strong> (ID: %d) - Type: %s, Value: %s, Min Qty: %d, Min Amount: $%s, Enabled: %s<br>',
                $i + 1,
                $cat ? $cat->name : 'Unknown',
                $d['category_id'],
                $d['discount_type'],
                $d['discount_value'],
                $d['min_quantity'] ?? 0,
                $d['min_amount'] ?? 0,
                $d['enabled'] ? '✅ Yes' : '❌ No'
            );
        }
    }
    
    // Calculate cart category data
    $category_items = [];
    echo '<br><strong>Cart Items Analysis:</strong><br>';
    echo '<table border="1" cellpadding="5" style="border-collapse:collapse;background:#fff;">';
    echo '<tr><th>Product</th><th>ID</th><th>Categories</th><th>Flavors</th><th>Cart Qty</th><th>Total Items</th><th>Price</th></tr>';
    
    foreach (WC()->cart->get_cart() as $item) {
        $pieces = 1;
        $flavor_names = [];
        
        if (isset($item['custom_selection_data']['flavors']) && is_array($item['custom_selection_data']['flavors'])) {
            $pieces = count($item['custom_selection_data']['flavors']);
            $flavor_names = $item['custom_selection_data']['flavors'];
        }
        
        $total_items = $pieces * $item['quantity'];
        $cats = wp_get_post_terms($item['product_id'], 'product_cat');
        
        $cat_display = [];
        foreach ($cats as $cat) {
            $cat_display[] = $cat->name . ' (ID: ' . $cat->term_id . ')';
            
            if (!isset($category_items[$cat->term_id])) {
                $category_items[$cat->term_id] = ['name' => $cat->name, 'count' => 0, 'total' => 0];
            }
            $category_items[$cat->term_id]['count'] += $total_items;
            $category_items[$cat->term_id]['total'] += $item['line_total'];
        }
        
        echo '<tr>';
        echo '<td>' . esc_html($item['data']->get_name()) . '</td>';
        echo '<td>' . $item['product_id'] . '</td>';
        echo '<td>' . implode('<br>', $cat_display) . '</td>';
        echo '<td>' . $pieces . ' (' . implode(', ', array_slice($flavor_names, 0, 2)) . ($pieces > 2 ? '...' : '') . ')</td>';
        echo '<td>' . $item['quantity'] . '</td>';
        echo '<td><strong>' . $total_items . '</strong></td>';
        echo '<td>' . wc_price($item['line_total']) . '</td>';
        echo '</tr>';
    }
/**
 * Display discount information on cart page
 */
add_action('woocommerce_before_cart_table', 'ms_display_category_discount_info');
function ms_display_category_discount_info() {
    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) return;

    $active_discounts = array_filter($discounts, function($d) {
        return $d['enabled'];
    });

    if (empty($active_discounts)) return;

    echo '<div class="woocommerce-info ms-category-discount-info">';
    echo '<strong>' . esc_html__('Available Category Discounts:', 'woocommerce-multiple-selection') . '</strong>';
    echo '<ul style="margin: 10px 0 0 20px; list-style: disc;">';

    foreach ($active_discounts as $discount) {
        $category = get_term($discount['category_id'], 'product_cat');
        if (!$category || is_wp_error($category)) continue;

        echo '<li>';
        
        switch ($discount['discount_type']) {
            case 'percentage':
                printf(
                    esc_html__('%s: %s%% off', 'woocommerce-multiple-selection'),
                    '<strong>' . esc_html($category->name) . '</strong>',
                    esc_html($discount['discount_value'])
                );
                break;

            case 'fixed':
                printf(
                    esc_html__('%s: %s off', 'woocommerce-multiple-selection'),
                    '<strong>' . esc_html($category->name) . '</strong>',
                    wc_price($discount['discount_value'])
                );
                break;

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    echo '<strong>' . esc_html($category->name) . '</strong>: ';
                    $tier_descriptions = [];
                    foreach ($discount['tiers'] as $tier) {
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            $tier_descriptions[] = sprintf(
                                esc_html__('%s+ items = %s%%', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                esc_html($tier['value'])
                            );
                        } else {
                            $tier_descriptions[] = sprintf(
                                esc_html__('%s+ items = %s', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                wc_price($tier['value'])
                            );
                        }
                    }
                    echo implode(', ', $tier_descriptions);
                }
                break;
        }

        // Show requirements with better formatting
        $requirements = [];
        if ($discount['min_quantity'] > 0) {
            $requirements[] = sprintf(
                esc_html__('Min. %s total items', 'woocommerce-multiple-selection'),
                '<strong>' . esc_html($discount['min_quantity']) . '</strong>'
            );
        }
        if ($discount['min_amount'] > 0) {
            $requirements[] = sprintf(
                esc_html__('Min. %s', 'woocommerce-multiple-selection'),
                wc_price($discount['min_amount'])
            );
        }
        if (!empty($requirements)) {
            echo ' <em>(' . implode(', ', $requirements) . ')</em>';
        }

        echo '</li>';
    }

    echo '</ul>';
    echo '<p style="margin: 10px 0 0 0; font-size: 0.9em; color: #666;">';
    echo '<em>' . esc_html__('Note: For multiple selection products, each flavor/variant counts as 1 item.', 'woocommerce-multiple-selection') . '</em>';
    echo '</p>';
    echo '</div>';
}

// Hook the debug function
add_action('woocommerce_after_cart_table', 'ms_debug_discount_calculation');

/**
 * Add discount details to order meta (for records)
 */
add_action('woocommerce_checkout_create_order', 'ms_save_category_discount_to_order', 10, 2);
function ms_save_category_discount_to_order($order, $data) {
    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) return;

    $applied_discounts = [];
    
    foreach (WC()->cart->get_fees() as $fee) {
        if ($fee->amount < 0) { // It's a discount
            $applied_discounts[] = [
                'name' => $fee->name,
                'amount' => abs($fee->amount)
            ];
        }
    }

    if (!empty($applied_discounts)) {
        $order->update_meta_data('_ms_category_discounts_applied', $applied_discounts);
    }
}

/**
 * Display applied discounts in admin order details
 */
add_action('woocommerce_admin_order_data_after_order_details', 'ms_display_category_discount_in_admin_order');
function ms_display_category_discount_in_admin_order($order) {
    $applied_discounts = $order->get_meta('_ms_category_discounts_applied');
    
    if (empty($applied_discounts) || !is_array($applied_discounts)) return;

    echo '<div class="order_data_column" style="clear:both; padding-top: 13px;">';
    echo '<h3>' . esc_html__('Category Discounts Applied', 'woocommerce-multiple-selection') . '</h3>';
    echo '<ul style="list-style: disc; margin-left: 20px;">';
    
    foreach ($applied_discounts as $discount) {
        echo '<li>';
        echo '<strong>' . esc_html($discount['name']) . '</strong>: ';
        echo wc_price($discount['amount']);
        echo '</li>';
    }
    
    echo '</ul>';
    echo '</div>';
}

/**
 * Add shortcode to display category discount rules
 */
add_shortcode('ms_category_discounts', 'ms_category_discounts_shortcode');
function ms_category_discounts_shortcode($atts) {
    $atts = shortcode_atts([
        'category' => '', // Optional: filter by category slug
        'show_inactive' => 'no'
    ], $atts);

    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) {
        return '<p>' . esc_html__('No discounts available at this time.', 'woocommerce-multiple-selection') . '</p>';
    }

    $output = '<div class="ms-category-discounts-list">';
    $output .= '<h3>' . esc_html__('Category Discounts', 'woocommerce-multiple-selection') . '</h3>';
    $output .= '<ul class="ms-discount-items">';

    foreach ($discounts as $discount) {
        if (!$discount['enabled'] && $atts['show_inactive'] !== 'yes') continue;

        $category = get_term($discount['category_id'], 'product_cat');
        if (!$category || is_wp_error($category)) continue;

        // Filter by category if specified
        if (!empty($atts['category']) && $category->slug !== $atts['category']) continue;

        $output .= '<li class="ms-discount-item">';
        $output .= '<strong>' . esc_html($category->name) . '</strong>: ';

        switch ($discount['discount_type']) {
            case 'percentage':
                $output .= sprintf(
                    esc_html__('Get %s%% off', 'woocommerce-multiple-selection'),
                    esc_html($discount['discount_value'])
                );
                break;

            case 'fixed':
                $output .= sprintf(
                    esc_html__('Get %s off', 'woocommerce-multiple-selection'),
                    wc_price($discount['discount_value'])
                );
                break;

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    $output .= '<ul class="ms-tier-list">';
                    foreach ($discount['tiers'] as $tier) {
                        $output .= '<li>';
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            $output .= sprintf(
                                esc_html__('%s+ items: %s%% off', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                esc_html($tier['value'])
                            );
                        } else {
                            $output .= sprintf(
                                esc_html__('%s+ items: %s off', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                wc_price($tier['value'])
                            );
                        }
                        $output .= '</li>';
                    }
                    $output .= '</ul>';
                }
                break;
        }

        $output .= '</li>';
    }

    $output .= '</ul>';
    $output .= '</div>';

    return $output;
}

/**
 * Add CSS for frontend discount display
 */
add_action('wp_head', 'ms_category_discount_frontend_styles');
function ms_category_discount_frontend_styles() {
    ?>
    <style>
        .ms-category-discount-info {
            margin-bottom: 20px;
            padding: 15px;
            border-left: 4px solid #2271b1;
        }
        .ms-category-discounts-list {
            background: #f7f7f7;
            padding: 20px;
            border-radius: 5px;
            margin: 20px 0;
        }
        .ms-discount-items {
            list-style: none;
            padding: 0;
            margin: 15px 0 0 0;
        }
        .ms-discount-item {
            padding: 10px;
            margin-bottom: 10px;
            background: #fff;
            border-left: 3px solid #2271b1;
        }
        .ms-tier-list {
            list-style: none;
            padding-left: 20px;
            margin-top: 5px;
        }
        .ms-tier-list li {
            padding: 3px 0;
            color: #666;
        }
    </style>
    <?php
}

/**
 * REST API endpoint to get active discounts (for external apps)
 */
add_action('rest_api_init', function() {
    register_rest_route('ms/v1', '/category-discounts', [
        'methods' => 'GET',
        'callback' => 'ms_get_category_discounts_api',
        'permission_callback' => '__return_true'
    ]);
});

function ms_get_category_discounts_api($request) {
    $discounts = get_option('ms_category_discounts', []);
    $active_discounts = [];

    foreach ($discounts as $discount) {
        if (!$discount['enabled']) continue;

        $category = get_term($discount['category_id'], 'product_cat');
        if (!$category || is_wp_error($category)) continue;

        $active_discounts[] = [
            'category_id' => $discount['category_id'],
            'category_name' => $category->name,
            'category_slug' => $category->slug,
            'discount_type' => $discount['discount_type'],
            'discount_value' => $discount['discount_value'],
            'tiers' => $discount['tiers'] ?? [],
            'min_quantity' => $discount['min_quantity'] ?? 0,
            'min_amount' => $discount['min_amount'] ?? 0
        ];
    }

    return rest_ensure_response([
        'success' => true,
        'discounts' => $active_discounts
    ]);
}

/**
 * Add discount calculation helper function for other plugins
 */
function ms_calculate_category_discount($category_id, $total, $quantity) {
    $discounts = get_option('ms_category_discounts', []);
    
    foreach ($discounts as $discount) {
        if (!$discount['enabled']) continue;
        if ($discount['category_id'] != $category_id) continue;

        // Check minimum requirements
        if ($discount['min_quantity'] > 0 && $quantity < $discount['min_quantity']) continue;
        if ($discount['min_amount'] > 0 && $total < $discount['min_amount']) continue;

        switch ($discount['discount_type']) {
            case 'percentage':
                return ($total * $discount['discount_value']) / 100;

            case 'fixed':
                return min($discount['discount_value'], $total);

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    $applicable_tier = null;
                    foreach ($discount['tiers'] as $tier) {
                        if ($quantity >= $tier['min_qty']) {
                            $applicable_tier = $tier;
                        }
                    }
                    
                    if ($applicable_tier) {
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            return ($total * $applicable_tier['value']) / 100;
                        } else {
                            return min($applicable_tier['value'], $total);
                        }
                    }
                }
                break;
        }
    }

    return 0;
}

/**
 * Export category discounts to CSV
 */
add_action('admin_post_ms_export_category_discounts', 'ms_export_category_discounts_csv');
function ms_export_category_discounts_csv() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(__('You do not have permission to export discounts.'));
    }

    check_admin_referer('ms_export_discounts', 'nonce');

    $discounts = get_option('ms_category_discounts', []);
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="category-discounts-' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    fputcsv($output, [
        'Category ID',
        'Category Name',
        'Discount Type',
        'Discount Value',
        'Min Quantity',
        'Min Amount',
        'Status',
        'Tiers'
    ]);

    foreach ($discounts as $discount) {
        $category = get_term($discount['category_id'], 'product_cat');
        $category_name = $category && !is_wp_error($category) ? $category->name : 'N/A';
        
        $tiers_str = '';
        if (!empty($discount['tiers'])) {
            $tier_parts = [];
            foreach ($discount['tiers'] as $tier) {
                $tier_parts[] = $tier['min_qty'] . ':' . $tier['value'];
            }
            $tiers_str = implode('|', $tier_parts);
        }

        fputcsv($output, [
            $discount['category_id'],
            $category_name,
            $discount['discount_type'],
            $discount['discount_value'] ?? '',
            $discount['min_quantity'] ?? 0,
            $discount['min_amount'] ?? 0,
            $discount['enabled'] ? 'Active' : 'Inactive',
            $tiers_str
        ]);
    }

    fclose($output);
    exit;
}

/**
 * Add export button to admin page
 */
add_action('admin_init', function() {
    if (isset($_GET['page']) && $_GET['page'] === 'ms-category-discounts') {
        add_action('admin_notices', function() {
            $export_url = wp_nonce_url(
                admin_url('admin-post.php?action=ms_export_category_discounts'),
                'ms_export_discounts',
                'nonce'
            );
            ?>
            <div class="notice notice-info" style="display: flex; align-items: center; justify-content: space-between;">
                <p><?php esc_html_e('You can export all discount rules to CSV for backup or analysis.', 'woocommerce-multiple-selection'); ?></p>
                <a href="<?php echo esc_url($export_url); ?>" class="button button-secondary">
                    <?php esc_html_e('Export to CSV', 'woocommerce-multiple-selection'); ?>
                </a>
            </div>
            <?php
        });
    }
}); . number_format($item['line_total'], 2) . '</td>';
        echo '</tr>';
    }
    echo '</table>';
    
    // Summary by category
    echo '<br><strong>Category Totals:</strong><br>';
    foreach ($category_items as $cat_id => $data) {
        echo sprintf(
            '📦 <strong>%s</strong> (ID: %d): <strong>%d items</strong>, $%.2f total<br>',
            $data['name'],
            $cat_id,
            $data['count'],
            $data['total']
        );
    }
    
    // Applied fees
    echo '<br><strong>Applied Cart Fees:</strong><br>';
    $fees = WC()->cart->get_fees();
    if (empty($fees)) {
        echo '❌ No fees/discounts applied<br>';
    } else {
        foreach ($fees as $fee) {
            echo sprintf(
                '%s: $%.2f<br>',
                $fee->name,
                $fee->amount
            );
        }
    }
    
    echo '</div>';
}

/**
 * Display discount information on cart page
 */
add_action('woocommerce_before_cart_table', 'ms_display_category_discount_info');
function ms_display_category_discount_info() {
    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) return;

    $active_discounts = array_filter($discounts, function($d) {
        return $d['enabled'];
    });

    if (empty($active_discounts)) return;

    echo '<div class="woocommerce-info ms-category-discount-info">';
    echo '<strong>' . esc_html__('Available Category Discounts:', 'woocommerce-multiple-selection') . '</strong>';
    echo '<ul style="margin: 10px 0 0 20px; list-style: disc;">';

    foreach ($active_discounts as $discount) {
        $category = get_term($discount['category_id'], 'product_cat');
        if (!$category || is_wp_error($category)) continue;

        echo '<li>';
        
        switch ($discount['discount_type']) {
            case 'percentage':
                printf(
                    esc_html__('%s: %s%% off', 'woocommerce-multiple-selection'),
                    '<strong>' . esc_html($category->name) . '</strong>',
                    esc_html($discount['discount_value'])
                );
                break;

            case 'fixed':
                printf(
                    esc_html__('%s: %s off', 'woocommerce-multiple-selection'),
                    '<strong>' . esc_html($category->name) . '</strong>',
                    wc_price($discount['discount_value'])
                );
                break;

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    echo '<strong>' . esc_html($category->name) . '</strong>: ';
                    $tier_descriptions = [];
                    foreach ($discount['tiers'] as $tier) {
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            $tier_descriptions[] = sprintf(
                                esc_html__('%s+ items = %s%%', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                esc_html($tier['value'])
                            );
                        } else {
                            $tier_descriptions[] = sprintf(
                                esc_html__('%s+ items = %s', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                wc_price($tier['value'])
                            );
                        }
                    }
                    echo implode(', ', $tier_descriptions);
                }
                break;
        }

        // Show requirements with better formatting
        $requirements = [];
        if ($discount['min_quantity'] > 0) {
            $requirements[] = sprintf(
                esc_html__('Min. %s total items', 'woocommerce-multiple-selection'),
                '<strong>' . esc_html($discount['min_quantity']) . '</strong>'
            );
        }
        if ($discount['min_amount'] > 0) {
            $requirements[] = sprintf(
                esc_html__('Min. %s', 'woocommerce-multiple-selection'),
                wc_price($discount['min_amount'])
            );
        }
        if (!empty($requirements)) {
            echo ' <em>(' . implode(', ', $requirements) . ')</em>';
        }

        echo '</li>';
    }

    echo '</ul>';
    echo '<p style="margin: 10px 0 0 0; font-size: 0.9em; color: #666;">';
    echo '<em>' . esc_html__('Note: For multiple selection products, each flavor/variant counts as 1 item.', 'woocommerce-multiple-selection') . '</em>';
    echo '</p>';
    echo '</div>';
}

/**
 * Add discount details to order meta (for records)
 */
add_action('woocommerce_checkout_create_order', 'ms_save_category_discount_to_order', 10, 2);
function ms_save_category_discount_to_order($order, $data) {
    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) return;

    $applied_discounts = [];
    
    foreach (WC()->cart->get_fees() as $fee) {
        if ($fee->amount < 0) { // It's a discount
            $applied_discounts[] = [
                'name' => $fee->name,
                'amount' => abs($fee->amount)
            ];
        }
    }

    if (!empty($applied_discounts)) {
        $order->update_meta_data('_ms_category_discounts_applied', $applied_discounts);
    }
}

/**
 * Display applied discounts in admin order details
 */
add_action('woocommerce_admin_order_data_after_order_details', 'ms_display_category_discount_in_admin_order');
function ms_display_category_discount_in_admin_order($order) {
    $applied_discounts = $order->get_meta('_ms_category_discounts_applied');
    
    if (empty($applied_discounts) || !is_array($applied_discounts)) return;

    echo '<div class="order_data_column" style="clear:both; padding-top: 13px;">';
    echo '<h3>' . esc_html__('Category Discounts Applied', 'woocommerce-multiple-selection') . '</h3>';
    echo '<ul style="list-style: disc; margin-left: 20px;">';
    
    foreach ($applied_discounts as $discount) {
        echo '<li>';
        echo '<strong>' . esc_html($discount['name']) . '</strong>: ';
        echo wc_price($discount['amount']);
        echo '</li>';
    }
    
    echo '</ul>';
    echo '</div>';
}

/**
 * Add shortcode to display category discount rules
 */
add_shortcode('ms_category_discounts', 'ms_category_discounts_shortcode');
function ms_category_discounts_shortcode($atts) {
    $atts = shortcode_atts([
        'category' => '', // Optional: filter by category slug
        'show_inactive' => 'no'
    ], $atts);

    $discounts = get_option('ms_category_discounts', []);
    if (empty($discounts)) {
        return '<p>' . esc_html__('No discounts available at this time.', 'woocommerce-multiple-selection') . '</p>';
    }

    $output = '<div class="ms-category-discounts-list">';
    $output .= '<h3>' . esc_html__('Category Discounts', 'woocommerce-multiple-selection') . '</h3>';
    $output .= '<ul class="ms-discount-items">';

    foreach ($discounts as $discount) {
        if (!$discount['enabled'] && $atts['show_inactive'] !== 'yes') continue;

        $category = get_term($discount['category_id'], 'product_cat');
        if (!$category || is_wp_error($category)) continue;

        // Filter by category if specified
        if (!empty($atts['category']) && $category->slug !== $atts['category']) continue;

        $output .= '<li class="ms-discount-item">';
        $output .= '<strong>' . esc_html($category->name) . '</strong>: ';

        switch ($discount['discount_type']) {
            case 'percentage':
                $output .= sprintf(
                    esc_html__('Get %s%% off', 'woocommerce-multiple-selection'),
                    esc_html($discount['discount_value'])
                );
                break;

            case 'fixed':
                $output .= sprintf(
                    esc_html__('Get %s off', 'woocommerce-multiple-selection'),
                    wc_price($discount['discount_value'])
                );
                break;

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    $output .= '<ul class="ms-tier-list">';
                    foreach ($discount['tiers'] as $tier) {
                        $output .= '<li>';
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            $output .= sprintf(
                                esc_html__('%s+ items: %s%% off', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                esc_html($tier['value'])
                            );
                        } else {
                            $output .= sprintf(
                                esc_html__('%s+ items: %s off', 'woocommerce-multiple-selection'),
                                esc_html($tier['min_qty']),
                                wc_price($tier['value'])
                            );
                        }
                        $output .= '</li>';
                    }
                    $output .= '</ul>';
                }
                break;
        }

        $output .= '</li>';
    }

    $output .= '</ul>';
    $output .= '</div>';

    return $output;
}

/**
 * Add CSS for frontend discount display
 */
add_action('wp_head', 'ms_category_discount_frontend_styles');
function ms_category_discount_frontend_styles() {
    ?>
    <style>
        .ms-category-discount-info {
            margin-bottom: 20px;
            padding: 15px;
            border-left: 4px solid #2271b1;
        }
        .ms-category-discounts-list {
            background: #f7f7f7;
            padding: 20px;
            border-radius: 5px;
            margin: 20px 0;
        }
        .ms-discount-items {
            list-style: none;
            padding: 0;
            margin: 15px 0 0 0;
        }
        .ms-discount-item {
            padding: 10px;
            margin-bottom: 10px;
            background: #fff;
            border-left: 3px solid #2271b1;
        }
        .ms-tier-list {
            list-style: none;
            padding-left: 20px;
            margin-top: 5px;
        }
        .ms-tier-list li {
            padding: 3px 0;
            color: #666;
        }
    </style>
    <?php
}

/**
 * REST API endpoint to get active discounts (for external apps)
 */
add_action('rest_api_init', function() {
    register_rest_route('ms/v1', '/category-discounts', [
        'methods' => 'GET',
        'callback' => 'ms_get_category_discounts_api',
        'permission_callback' => '__return_true'
    ]);
});

function ms_get_category_discounts_api($request) {
    $discounts = get_option('ms_category_discounts', []);
    $active_discounts = [];

    foreach ($discounts as $discount) {
        if (!$discount['enabled']) continue;

        $category = get_term($discount['category_id'], 'product_cat');
        if (!$category || is_wp_error($category)) continue;

        $active_discounts[] = [
            'category_id' => $discount['category_id'],
            'category_name' => $category->name,
            'category_slug' => $category->slug,
            'discount_type' => $discount['discount_type'],
            'discount_value' => $discount['discount_value'],
            'tiers' => $discount['tiers'] ?? [],
            'min_quantity' => $discount['min_quantity'] ?? 0,
            'min_amount' => $discount['min_amount'] ?? 0
        ];
    }

    return rest_ensure_response([
        'success' => true,
        'discounts' => $active_discounts
    ]);
}

/**
 * Add discount calculation helper function for other plugins
 */
function ms_calculate_category_discount($category_id, $total, $quantity) {
    $discounts = get_option('ms_category_discounts', []);
    
    foreach ($discounts as $discount) {
        if (!$discount['enabled']) continue;
        if ($discount['category_id'] != $category_id) continue;

        // Check minimum requirements
        if ($discount['min_quantity'] > 0 && $quantity < $discount['min_quantity']) continue;
        if ($discount['min_amount'] > 0 && $total < $discount['min_amount']) continue;

        switch ($discount['discount_type']) {
            case 'percentage':
                return ($total * $discount['discount_value']) / 100;

            case 'fixed':
                return min($discount['discount_value'], $total);

            case 'tiered_percentage':
            case 'tiered_fixed':
                if (!empty($discount['tiers'])) {
                    $applicable_tier = null;
                    foreach ($discount['tiers'] as $tier) {
                        if ($quantity >= $tier['min_qty']) {
                            $applicable_tier = $tier;
                        }
                    }
                    
                    if ($applicable_tier) {
                        if ($discount['discount_type'] === 'tiered_percentage') {
                            return ($total * $applicable_tier['value']) / 100;
                        } else {
                            return min($applicable_tier['value'], $total);
                        }
                    }
                }
                break;
        }
    }

    return 0;
}

/**
 * Export category discounts to CSV
 */
add_action('admin_post_ms_export_category_discounts', 'ms_export_category_discounts_csv');
function ms_export_category_discounts_csv() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(__('You do not have permission to export discounts.'));
    }

    check_admin_referer('ms_export_discounts', 'nonce');

    $discounts = get_option('ms_category_discounts', []);
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="category-discounts-' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    fputcsv($output, [
        'Category ID',
        'Category Name',
        'Discount Type',
        'Discount Value',
        'Min Quantity',
        'Min Amount',
        'Status',
        'Tiers'
    ]);

    foreach ($discounts as $discount) {
        $category = get_term($discount['category_id'], 'product_cat');
        $category_name = $category && !is_wp_error($category) ? $category->name : 'N/A';
        
        $tiers_str = '';
        if (!empty($discount['tiers'])) {
            $tier_parts = [];
            foreach ($discount['tiers'] as $tier) {
                $tier_parts[] = $tier['min_qty'] . ':' . $tier['value'];
            }
            $tiers_str = implode('|', $tier_parts);
        }

        fputcsv($output, [
            $discount['category_id'],
            $category_name,
            $discount['discount_type'],
            $discount['discount_value'] ?? '',
            $discount['min_quantity'] ?? 0,
            $discount['min_amount'] ?? 0,
            $discount['enabled'] ? 'Active' : 'Inactive',
            $tiers_str
        ]);
    }

    fclose($output);
    exit;
}

/**
 * Add export button to admin page
 */
add_action('admin_init', function() {
    if (isset($_GET['page']) && $_GET['page'] === 'ms-category-discounts') {
        add_action('admin_notices', function() {
            $export_url = wp_nonce_url(
                admin_url('admin-post.php?action=ms_export_category_discounts'),
                'ms_export_discounts',
                'nonce'
            );
            ?>
            <div class="notice notice-info" style="display: flex; align-items: center; justify-content: space-between;">
                <p><?php esc_html_e('You can export all discount rules to CSV for backup or analysis.', 'woocommerce-multiple-selection'); ?></p>
                <a href="<?php echo esc_url($export_url); ?>" class="button button-secondary">
                    <?php esc_html_e('Export to CSV', 'woocommerce-multiple-selection'); ?>
                </a>
            </div>
            <?php
        });
    }
});