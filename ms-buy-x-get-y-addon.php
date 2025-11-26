<?php
/**
 * Buy X Get Y Promotion Add-on for Category-based Discount System
 * Extends the discount system with BOGO (Buy One Get One) style promotions
 * 
 * @package WooCommerce_Multiple_Selection
 * @version 1.0.0
 */

if (!defined('ABSPATH')) exit;

/**
 * Check if current user is allowed to receive a promo
 * Uses "blocked_roles": if user's role is in this list, they cannot get the promo.
 */
function ms_bxgy_current_user_allowed_for_promo($promo) {
    // If no blocked roles -> everyone allowed
    if ( ! isset($promo['blocked_roles']) || empty($promo['blocked_roles']) || ! is_array($promo['blocked_roles']) ) {
        return true;
    }

    $user = wp_get_current_user();
    if (!$user || empty($user->roles)) {
        return true; // guests or no-role users allowed
    }

    // If any of the user's roles are in blocked list -> deny
    $block = array_intersect($promo['blocked_roles'], (array) $user->roles);
    return empty($block); // empty = allowed
}

/**
 * Add admin menu for Buy X Get Y promotions
 */
add_action('admin_menu', 'ms_bxgy_promotion_menu', 61);
function ms_bxgy_promotion_menu() {
    add_submenu_page(
        'wmsp-type',
        __('Buy X Get Y Promotions', 'woocommerce-multiple-selection'),
        __('Buy X Get Y', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-bxgy-promotions',
        'ms_bxgy_promotion_page'
    );
}

/**
 * Render the admin page
 */
function ms_bxgy_promotion_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(__('You do not have sufficient permissions to access this page.'));
    }

    // Handle form submission
    if (isset($_POST['ms_save_bxgy_promotion']) && check_admin_referer('ms_bxgy_promotion_nonce', 'ms_bxgy_promotion_nonce')) {
        ms_save_bxgy_promotion($_POST);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Buy X Get Y promotion saved successfully!', 'woocommerce-multiple-selection') . '</p></div>';
    }

    // Handle delete action
    if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['promo_id']) && check_admin_referer('ms_delete_bxgy_' . $_GET['promo_id'], 'nonce')) {
        ms_delete_bxgy_promotion($_GET['promo_id']);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Promotion deleted successfully!', 'woocommerce-multiple-selection') . '</p></div>';
    }

    $promotions = get_option('ms_bxgy_promotions', []);
    $categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
    $products = wc_get_products(['limit' => -1, 'status' => 'publish']);
    ?>
    
    <div class="wrap ms-bxgy-promotions-wrap">
        <h1><?php esc_html_e('Buy X Get Y Promotions', 'woocommerce-multiple-selection'); ?></h1>
        <p class="description">
            <?php esc_html_e('Create "Buy X Get Y" style promotions. Customers who purchase qualifying items will automatically receive free or discounted products.', 'woocommerce-multiple-selection'); ?>
        </p>

        <div class="notice notice-info">
            <p><strong><?php esc_html_e('Discount Priority Rules:', 'woocommerce-multiple-selection'); ?></strong></p>
            <ul style="margin-left: 20px; list-style: disc;">
                <li><?php esc_html_e('BOGO promotions have highest priority', 'woocommerce-multiple-selection'); ?></li>
                <li><?php esc_html_e('BOGO promotions CANNOT be combined with WooCommerce coupons', 'woocommerce-multiple-selection'); ?></li>
                <li><?php esc_html_e('If a coupon is applied, BOGO will not activate', 'woocommerce-multiple-selection'); ?></li>
                <li><?php esc_html_e('Category discounts can be excluded per promotion (see "Exclude Category Discounts" option)', 'woocommerce-multiple-selection'); ?></li>
            </ul>
        </div>

        <!-- Existing Promotions -->
        <?php if (!empty($promotions)) : ?>
            <h2><?php esc_html_e('Active Promotions', 'woocommerce-multiple-selection'); ?></h2>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th><?php esc_html_e('Promotion Name', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Buy Requirement', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Get Reward', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Type', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Exclusive', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Status', 'woocommerce-multiple-selection'); ?></th>
                        <th><?php esc_html_e('Actions', 'woocommerce-multiple-selection'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($promotions as $index => $promo) : ?>
                        <tr>
                            <td><?php echo esc_html($index + 1); ?></td>
                            <td><strong><?php echo esc_html($promo['name']); ?></strong></td>
                            <td>
                                <?php 
                                echo esc_html__('Buy', 'woocommerce-multiple-selection') . ' ';
                                echo '<strong>' . esc_html($promo['buy_quantity']) . '</strong> ';
                                
                                if ($promo['buy_type'] === 'category') {
                                    $cat = get_term($promo['buy_category_id'], 'product_cat');
                                    echo esc_html__('from', 'woocommerce-multiple-selection') . ' ';
                                    echo '<em>' . ($cat && !is_wp_error($cat) ? esc_html($cat->name) : esc_html__('(Deleted Category)', 'woocommerce-multiple-selection')) . '</em>';
                                } else {
                                    $product = wc_get_product($promo['buy_product_id']);
                                    echo esc_html__('of', 'woocommerce-multiple-selection') . ' ';
                                    echo '<em>' . ($product ? esc_html($product->get_name()) : esc_html__('(Deleted Product)', 'woocommerce-multiple-selection')) . '</em>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php 
                                echo esc_html__('Get', 'woocommerce-multiple-selection') . ' ';
                                echo '<strong>' . esc_html($promo['get_quantity']) . '</strong> ';
                                
                                if ($promo['get_type'] === 'category') {
                                    $cat = get_term($promo['get_category_id'], 'product_cat');
                                    echo esc_html__('from', 'woocommerce-multiple-selection') . ' ';
                                    echo '<em>' . ($cat && !is_wp_error($cat) ? esc_html($cat->name) : esc_html__('(Deleted Category)', 'woocommerce-multiple-selection')) . '</em>';
                                } else {
                                    $product = wc_get_product($promo['get_product_id']);
                                    echo '<em>' . ($product ? esc_html($product->get_name()) : esc_html__('(Deleted Product)', 'woocommerce-multiple-selection')) . '</em>';
                                }
                                
                                if ($promo['discount_type'] === 'percentage' && $promo['discount_value'] < 100) {
                                    echo ' ' . esc_html__('at', 'woocommerce-multiple-selection') . ' ';
                                    echo '<strong>' . esc_html($promo['discount_value']) . '%</strong> ' . esc_html__('off', 'woocommerce-multiple-selection');
                                } else {
                                    echo ' <strong>' . esc_html__('FREE', 'woocommerce-multiple-selection') . '</strong>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php 
                                $types = [
                                    'free' => __('100% Free', 'woocommerce-multiple-selection'),
                                    'percentage' => __('Percentage Discount', 'woocommerce-multiple-selection'),
                                ];
                                echo '<span class="ms-badge ms-badge-' . esc_attr($promo['discount_type']) . '">';
                                echo esc_html($types[$promo['discount_type']] ?? $promo['discount_type']);
                                echo '</span>';
                                ?>
                            </td>
                            <td>
                                <?php if (!empty($promo['exclude_category_discount'])) : ?>
                                    <span class="ms-badge-exclusive">🚫 Exclusive</span>
                                <?php else : ?>
                                    <span style="color: #666;">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($promo['enabled'])) : ?>
                                    <span class="ms-status-badge ms-status-active"><?php esc_html_e('Active', 'woocommerce-multiple-selection'); ?></span>
                                <?php else : ?>
                                    <span class="ms-status-badge ms-status-inactive"><?php esc_html_e('Inactive', 'woocommerce-multiple-selection'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="#" class="button button-small ms-edit-bxgy" data-index="<?php echo esc_attr($index); ?>">
                                    <?php esc_html_e('Edit', 'woocommerce-multiple-selection'); ?>
                                </a>
                                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'delete', 'promo_id' => $index]), 'ms_delete_bxgy_' . $index, 'nonce')); ?>" 
                                   class="button button-small button-link-delete" 
                                   onclick="return confirm('<?php esc_attr_e('Are you sure you want to delete this promotion?', 'woocommerce-multiple-selection'); ?>')">
                                    <?php esc_html_e('Delete', 'woocommerce-multiple-selection'); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <br>
        <?php endif; ?>

        <!-- Add/Edit Promotion Form -->
        <div class="ms-promotion-form-container">
            <h2 id="ms-form-title"><?php esc_html_e('Add New Promotion', 'woocommerce-multiple-selection'); ?></h2>
            
            <form method="post" id="ms-bxgy-promotion-form">
                <?php wp_nonce_field('ms_bxgy_promotion_nonce', 'ms_bxgy_promotion_nonce'); ?>
                <input type="hidden" name="ms_save_bxgy_promotion" value="1">
                <input type="hidden" name="edit_index" id="edit_index" value="">

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="promo_name"><?php esc_html_e('Promotion Name', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <input type="text" name="promo_name" id="promo_name" required style="width: 400px;" placeholder="<?php esc_attr_e('e.g., Buy 2 Get 1 Free', 'woocommerce-multiple-selection'); ?>">
                            <p class="description"><?php esc_html_e('Internal name for this promotion (not shown to customers).', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <!-- BUY Section -->
                    <tr>
                        <th colspan="2" style="background: #f0f0f1; padding: 10px;">
                            <h3 style="margin: 0;"><?php esc_html_e('🛒 Buy Requirements', 'woocommerce-multiple-selection'); ?></h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="buy_type"><?php esc_html_e('Buy From', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="buy_type" id="buy_type" required style="min-width: 300px;">
                                <option value="category"><?php esc_html_e('Any product from category', 'woocommerce-multiple-selection'); ?></option>
                                <option value="product"><?php esc_html_e('Specific product', 'woocommerce-multiple-selection'); ?></option>
                            </select>
                        </td>
                    </tr>

                    <tr class="buy-category-row">
                        <th scope="row">
                            <label for="buy_category_id"><?php esc_html_e('Buy Category', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="buy_category_id" id="buy_category_id" style="min-width: 300px;">
                                <option value=""><?php esc_html_e('— Select Category —', 'woocommerce-multiple-selection'); ?></option>
                                <?php foreach ($categories as $cat) : ?>
                                    <option value="<?php echo esc_attr($cat->term_id); ?>">
                                        <?php echo esc_html($cat->name); ?> (<?php echo esc_html($cat->count); ?> <?php esc_html_e('products', 'woocommerce-multiple-selection'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr class="buy-product-row" style="display: none;">
                        <th scope="row">
                            <label for="buy_product_id"><?php esc_html_e('Buy Product', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="buy_product_id" id="buy_product_id" style="min-width: 300px;">
                                <option value=""><?php esc_html_e('— Select Product —', 'woocommerce-multiple-selection'); ?></option>
                                <?php foreach ($products as $product) : ?>
                                    <option value="<?php echo esc_attr($product->get_id()); ?>">
                                        <?php echo esc_html($product->get_name()); ?> (<?php echo wc_price($product->get_price()); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="buy_quantity"><?php esc_html_e('Buy Quantity', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <input type="number" name="buy_quantity" id="buy_quantity" value="1" min="1" required style="width: 150px;">
                            <p class="description"><?php esc_html_e('Number of items customer must buy to qualify for this promotion.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <!-- GET Section -->
                    <tr>
                        <th colspan="2" style="background: #f0f0f1; padding: 10px;">
                            <h3 style="margin: 0;"><?php esc_html_e('🎁 Get Rewards', 'woocommerce-multiple-selection'); ?></h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="get_type"><?php esc_html_e('Get From', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="get_type" id="get_type" required style="min-width: 300px;">
                                <option value="category"><?php esc_html_e('Any product from category', 'woocommerce-multiple-selection'); ?></option>
                                <option value="product"><?php esc_html_e('Specific product', 'woocommerce-multiple-selection'); ?></option>
                                <option value="same"><?php esc_html_e('Same as purchased product', 'woocommerce-multiple-selection'); ?></option>
                                <option value="cheapest"><?php esc_html_e('Cheapest item in cart (from buy selection)', 'woocommerce-multiple-selection'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Choose what the customer gets as a reward.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr class="get-category-row">
                        <th scope="row">
                            <label for="get_category_id"><?php esc_html_e('Get Category', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="get_category_id" id="get_category_id" style="min-width: 300px;">
                                <option value=""><?php esc_html_e('— Select Category —', 'woocommerce-multiple-selection'); ?></option>
                                <?php foreach ($categories as $cat) : ?>
                                    <option value="<?php echo esc_attr($cat->term_id); ?>">
                                        <?php echo esc_html($cat->name); ?> (<?php echo esc_html($cat->count); ?> <?php esc_html_e('products', 'woocommerce-multiple-selection'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr class="get-product-row" style="display: none;">
                        <th scope="row">
                            <label for="get_product_id"><?php esc_html_e('Get Product', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="get_product_id" id="get_product_id" style="min-width: 300px;">
                                <option value=""><?php esc_html_e('— Select Product —', 'woocommerce-multiple-selection'); ?></option>
                                <?php foreach ($products as $product) : ?>
                                    <option value="<?php echo esc_attr($product->get_id()); ?>">
                                        <?php echo esc_html($product->get_name()); ?> (<?php echo wc_price($product->get_price()); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="get_quantity"><?php esc_html_e('Get Quantity', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <input type="number" name="get_quantity" id="get_quantity" value="1" min="1" required style="width: 150px;">
                            <p class="description"><?php esc_html_e('Number of items customer will receive as reward.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="discount_type"><?php esc_html_e('Discount Type', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <select name="discount_type" id="discount_type" required style="min-width: 300px;">
                                <option value="free"><?php esc_html_e('100% Free (Get items completely free)', 'woocommerce-multiple-selection'); ?></option>
                                <option value="percentage"><?php esc_html_e('Percentage Discount (Get items at discount)', 'woocommerce-multiple-selection'); ?></option>
                            </select>
                        </td>
                    </tr>

                    <tr class="discount-value-row" style="display: none;">
                        <th scope="row">
                            <label for="discount_value"><?php esc_html_e('Discount Percentage', 'woocommerce-multiple-selection'); ?> <span class="required">*</span></label>
                        </th>
                        <td>
                            <input type="number" name="discount_value" id="discount_value" value="50" min="1" max="99" step="1" style="width: 150px;">
                            <span>%</span>
                            <p class="description"><?php esc_html_e('Percentage discount on reward items (1-99%). For 100% free, select "100% Free" option above.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="apply_per_line"><?php esc_html_e('Application Method', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <select name="apply_per_line" id="apply_per_line" style="min-width: 300px;">
                                <option value="0"><?php esc_html_e('Apply across entire cart (combined)', 'woocommerce-multiple-selection'); ?></option>
                                <option value="1"><?php esc_html_e('Apply per cart line item (separate)', 'woocommerce-multiple-selection'); ?></option>
                            </select>
                            <p class="description">
                                <strong><?php esc_html_e('Combined:', 'woocommerce-multiple-selection'); ?></strong> <?php esc_html_e('Counts all qualifying items together. Best for "Buy X from any product"', 'woocommerce-multiple-selection'); ?><br>
                                <strong><?php esc_html_e('Separate:', 'woocommerce-multiple-selection'); ?></strong> <?php esc_html_e('Each cart line gets its own BOGO. Best for "Buy 2 of same product, get 1 free"', 'woocommerce-multiple-selection'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="priority"><?php esc_html_e('Priority', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <input type="number" name="priority" id="priority" value="10" min="1" style="width: 150px;">
                            <p class="description"><?php esc_html_e('Lower numbers = higher priority. If multiple promotions apply, highest priority wins.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="exclude_category_discount"><?php esc_html_e('Exclude Category Discounts', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="exclude_category_discount" id="exclude_category_discount" value="1" checked>
                                <?php esc_html_e('Do not combine with category discounts', 'woocommerce-multiple-selection'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('When checked, category discounts will be disabled when this BXGY promotion applies.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>

                    <?php $editable_roles = get_editable_roles(); ?>
                    <tr>
                        <th scope="row">
                            <label><?php esc_html_e('Blocked Roles (cannot use this BOGO)', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <fieldset>
                                <legend class="screen-reader-text">
                                    <?php esc_html_e('Role Restriction', 'woocommerce-multiple-selection'); ?>
                                </legend>

                                <label style="display:block;margin-bottom:6px;">
                                    <input type="checkbox" id="no_role_limit" />
                                    <?php esc_html_e('Allow all roles (no restriction)', 'woocommerce-multiple-selection'); ?>
                                </label>

                                <div id="role_checklist" style="padding:10px 10px 5px;border:1px solid #ccd0d4;background:#fff;">
                                    <?php foreach ($editable_roles as $role_key => $role_obj): ?>
                                        <label style="display:inline-block;margin:0 15px 8px 0;">
                                            <input type="checkbox" name="allowed_roles[]" value="<?php echo esc_attr($role_key); ?>">
                                            <?php echo esc_html($role_obj['name']); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <p class="description">
                                    <?php esc_html_e('Selected roles are NOT allowed to receive this BOGO promotion. Leave all unchecked to allow all roles.', 'woocommerce-multiple-selection'); ?>
                                </p>
                            </fieldset>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="enabled"><?php esc_html_e('Enable Promotion', 'woocommerce-multiple-selection'); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="enabled" id="enabled" value="1" checked>
                                <?php esc_html_e('Active', 'woocommerce-multiple-selection'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Uncheck to temporarily disable this promotion without deleting it.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save Promotion', 'woocommerce-multiple-selection'), 'primary', 'submit', false); ?>
                <button type="button" class="button" id="cancel-edit" style="display: none; margin-left: 10px;"><?php esc_html_e('Cancel', 'woocommerce-multiple-selection'); ?></button>
            </form>
        </div>
    </div>

    <style>
        .ms-bxgy-promotions-wrap {
            max-width: 1200px;
        }
        .ms-promotion-form-container {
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
        .ms-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
        }
        .ms-badge-free {
            background: #00a32a;
            color: #fff;
        }
        .ms-badge-percentage {
            background: #2271b1;
            color: #fff;
        }
        .ms-badge-exclusive {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
            background: #d63638;
            color: #fff;
        }
        .required {
            color: #d63638;
        }
    </style>

    <script>
    jQuery(document).ready(function($) {
        const promotionsData = <?php echo wp_json_encode($promotions); ?>;

        // Toggle buy type fields
        $('#buy_type').on('change', function() {
            const type = $(this).val();
            if (type === 'category') {
                $('.buy-category-row').show();
                $('.buy-product-row').hide();
                $('#buy_category_id').attr('required', 'required');
                $('#buy_product_id').removeAttr('required');
            } else {
                $('.buy-category-row').hide();
                $('.buy-product-row').show();
                $('#buy_product_id').attr('required', 'required');
                $('#buy_category_id').removeAttr('required');
            }
        });

        // Toggle get type fields
        $('#get_type').on('change', function() {
            const type = $(this).val();
            if (type === 'category') {
                $('.get-category-row').show();
                $('.get-product-row').hide();
                $('#get_category_id').attr('required', 'required');
                $('#get_product_id').removeAttr('required');
            } else if (type === 'product') {
                $('.get-category-row').hide();
                $('.get-product-row').show();
                $('#get_product_id').attr('required', 'required');
                $('#get_category_id').removeAttr('required');
            } else {
                $('.get-category-row').hide();
                $('.get-product-row').hide();
                $('#get_category_id').removeAttr('required');
                $('#get_product_id').removeAttr('required');
            }
        });

        // Toggle discount value field
        $('#discount_type').on('change', function() {
            const type = $(this).val();
            if (type === 'percentage') {
                $('.discount-value-row').show();
                $('#discount_value').attr('required', 'required');
            } else {
                $('.discount-value-row').hide();
                $('#discount_value').removeAttr('required');
            }
        });

        // Toggle "Allow all roles" (disables checklist when checked)
        $('#no_role_limit').on('change', function(){
            const off = $(this).is(':checked');
            $('#role_checklist input[type="checkbox"][name="allowed_roles[]"]').prop('disabled', off);
        }).trigger('change');

        // EDIT promotion
        $('.ms-edit-bxgy').on('click', function(e) {
            e.preventDefault();
            const index = $(this).data('index');
            const promo = promotionsData[index];
            if (!promo) return;

            // Populate form (existing fields)
            $('#edit_index').val(index);
            $('#promo_name').val(promo.name);
            $('#buy_type').val(promo.buy_type).trigger('change');
            $('#buy_category_id').val(promo.buy_category_id || '');
            $('#buy_product_id').val(promo.buy_product_id || '');
            $('#buy_quantity').val(promo.buy_quantity);
            $('#get_type').val(promo.get_type).trigger('change');
            $('#get_category_id').val(promo.get_category_id || '');
            $('#get_product_id').val(promo.get_product_id || '');
            $('#get_quantity').val(promo.get_quantity);
            $('#discount_type').val(promo.discount_type).trigger('change');
            $('#discount_value').val(promo.discount_value || 50);
            $('#apply_per_line').val(promo.apply_per_line || 0);
            $('#priority').val(promo.priority || 10);
            $('#exclude_category_discount').prop('checked', !!promo.exclude_category_discount);
            $('#enabled').prop('checked', !!promo.enabled);

            // Populate Blocked Roles (NEW safe placement)
            $('#role_checklist input[type="checkbox"][name="allowed_roles[]"]').prop('checked', false);
            $('#no_role_limit').prop('checked', false);

            let rolesArr = [];
            if (promo && Array.isArray(promo.blocked_roles)) {
                rolesArr = promo.blocked_roles;
            } else if (promo && Array.isArray(promo.allowed_roles)) {
                // legacy data support
                rolesArr = promo.allowed_roles;
            }

            if (rolesArr.length > 0) {
                rolesArr.forEach(function(role){
                    $('#role_checklist input[type="checkbox"][name="allowed_roles[]"][value="'+role+'"]').prop('checked', true);
                });
                $('#no_role_limit').prop('checked', false);
            } else {
                $('#no_role_limit').prop('checked', true);
            }

            $('#no_role_limit').trigger('change');

            // Update UI
            $('#ms-form-title').text('<?php esc_html_e('Edit Promotion', 'woocommerce-multiple-selection'); ?>');
            $('#cancel-edit').show();
            
            // Scroll to form
            $('html, body').animate({
                scrollTop: $('#ms-bxgy-promotion-form').offset().top - 50
            }, 500);
        });

        // Cancel edit
        $('#cancel-edit').on('click', function() {
            $('#ms-bxgy-promotion-form')[0].reset();
            $('#edit_index').val('');
            $('#no_role_limit').prop('checked', true).trigger('change'); // default to allow all
            $('#ms-form-title').text('<?php esc_html_e('Add New Promotion', 'woocommerce-multiple-selection'); ?>');
            $(this).hide();
            $('#buy_type').trigger('change');
            $('#get_type').trigger('change');
            $('#discount_type').trigger('change');
        });

        // Initialize
        $('#buy_type').trigger('change');
        $('#get_type').trigger('change');
        $('#discount_type').trigger('change');
    });
    </script>

    <?php
}

/**
 * Save Buy X Get Y promotion
 */
function ms_save_bxgy_promotion($post_data) {

    $editable_roles = array_keys( get_editable_roles() );
    $allowed_roles = [];
    if ( isset($post_data['allowed_roles']) && is_array($post_data['allowed_roles']) ) {
        // keep only valid role keys
        $allowed_roles = array_values( array_intersect( $editable_roles, array_map('sanitize_text_field', $post_data['allowed_roles']) ) );
    }

    $promotions = get_option('ms_bxgy_promotions', []);
    $edit_index = isset($post_data['edit_index']) && $post_data['edit_index'] !== '' ? (int)$post_data['edit_index'] : -1;
    
    $new_promotion = [
        'name' => sanitize_text_field($post_data['promo_name']),
        'buy_type' => sanitize_text_field($post_data['buy_type']),
        'buy_category_id' => isset($post_data['buy_category_id']) ? (int)$post_data['buy_category_id'] : 0,
        'buy_product_id' => isset($post_data['buy_product_id']) ? (int)$post_data['buy_product_id'] : 0,
        'buy_quantity' => (int)$post_data['buy_quantity'],
        'get_type' => sanitize_text_field($post_data['get_type']),
        'get_category_id' => isset($post_data['get_category_id']) ? (int)$post_data['get_category_id'] : 0,
        'get_product_id' => isset($post_data['get_product_id']) ? (int)$post_data['get_product_id'] : 0,
        'get_quantity' => (int)$post_data['get_quantity'],
        'discount_type' => sanitize_text_field($post_data['discount_type']),
        'discount_value' => isset($post_data['discount_value']) ? (float)$post_data['discount_value'] : 100,
        'apply_per_line' => isset($post_data['apply_per_line']) ? (int)$post_data['apply_per_line'] : 0,
        'priority' => isset($post_data['priority']) ? (int)$post_data['priority'] : 10,
        'exclude_category_discount' => isset($post_data['exclude_category_discount']) && $post_data['exclude_category_discount'] === '1',
        'blocked_roles' => $allowed_roles, // selected roles are blocked
        'enabled' => isset($post_data['enabled']) && $post_data['enabled'] === '1',
    ];

    if ($edit_index >= 0 && isset($promotions[$edit_index])) {
        $promotions[$edit_index] = $new_promotion;
    } else {
        $promotions[] = $new_promotion;
    }

    // Sort by priority
    usort($promotions, function($a, $b) {
        return $a['priority'] - $b['priority'];
    });

    update_option('ms_bxgy_promotions', $promotions);
}

/**
 * Delete a Buy X Get Y promotion
 */
function ms_delete_bxgy_promotion($index) {
    $promotions = get_option('ms_bxgy_promotions', []);
    if (isset($promotions[$index])) {
        unset($promotions[$index]);
        $promotions = array_values($promotions); // Reindex
        update_option('ms_bxgy_promotions', $promotions);
    }
}

/**
 * Apply Buy X Get Y promotions to cart
 */
add_action('woocommerce_cart_calculate_fees', 'ms_apply_bxgy_promotions', 20);
function ms_apply_bxgy_promotions($cart) {
    if (is_admin() && !defined('DOING_AJAX')) return;

    // Prevent multiple executions
    static $already_applied = false;
    if ($already_applied) return;
    $already_applied = true;

    /*
    |--------------------------------------------------------------------------
    |   CRITICAL: MUTUAL EXCLUSION WITH COUPONS
    |--------------------------------------------------------------------------
    |   BOGO promotions cannot be combined with WooCommerce coupons
    |   If ANY coupon is applied, skip BOGO entirely
    |--------------------------------------------------------------------------
    */

    // Check if any WooCommerce coupons are applied
    if (!empty($cart->get_applied_coupons())) {
        if (current_user_can('manage_options')) {
            error_log('MS BXGY: Skipped - WooCommerce coupon is active');
        }
        return;
    }

    $promotions = get_option('ms_bxgy_promotions', []);
    if (empty($promotions)) return;

    // Sort by priority
    usort($promotions, function($a, $b) {
        return $a['priority'] - $b['priority'];
    });

    $bxgy_applied = false;
    $exclude_category_discounts = false;

    foreach ($promotions as $promo) {
        if (empty($promo['enabled'])) continue;

        // Role gate: if current user is not allowed for this promo, skip
        if (!ms_bxgy_current_user_allowed_for_promo($promo)) {
            continue;
        }

        // Check if this should apply per line item or across cart
        if (!empty($promo['apply_per_line'])) {
            // Apply separately to each cart line item
            $total_discount = ms_apply_bxgy_per_line($cart, $promo);
        } else {
            // Apply across entire cart (original behavior)
            $total_discount = ms_apply_bxgy_combined($cart, $promo);
        }

        if ($total_discount > 0) {
            $bxgy_applied = true;
            
            // Check if this promotion excludes category discounts
            if (!empty($promo['exclude_category_discount'])) {
                $exclude_category_discounts = true;
            }

            if (current_user_can('manage_options')) {
                error_log("MS BXGY: Applied {$promo['name']} - Total Discount: \${$total_discount}");
                if (!empty($promo['exclude_category_discount'])) {
                    error_log("MS BXGY: Category discounts will be excluded");
                }
            }
        }
    }

    // Store flag to disable category discounts if needed
    if ($exclude_category_discounts) {
        WC()->session->set('ms_bxgy_excludes_category_discount', true);
    } else {
        WC()->session->set('ms_bxgy_excludes_category_discount', false);
    }
}

/**
 * Apply BXGY across entire cart (combined method)
 */
function ms_apply_bxgy_combined($cart, $promo) {
    // Check if buy requirements are met
    $qualifying_items = ms_get_qualifying_items($cart, $promo, 'buy');
    $total_buy_quantity = array_sum(array_column($qualifying_items, 'quantity'));

    if ($total_buy_quantity < $promo['buy_quantity']) {
        return 0; // Not enough items to qualify
    }

    // Calculate how many times promotion can be applied
    // Divide by TOTAL items per cycle (buy + get)
    $items_per_application = $promo['buy_quantity'] + $promo['get_quantity'];
    $times_to_apply = floor($total_buy_quantity / $items_per_application);

    if ($times_to_apply < 1) return 0;

    // Get reward items
    $reward_items = ms_get_reward_items($cart, $promo, $qualifying_items);
    if (empty($reward_items)) return 0;

    // Calculate discount
    $total_reward_quantity = $promo['get_quantity'] * $times_to_apply;
    $discount_amount = ms_calculate_bxgy_discount($reward_items, $total_reward_quantity, $promo);

    if ($discount_amount > 0) {
        $label = ms_get_bxgy_label($promo, $times_to_apply);
        $cart->add_fee($label, -abs($discount_amount), true);
    }

    return $discount_amount;
}

/**
 * Apply BXGY per cart line item (separate method)
 */
function ms_apply_bxgy_per_line($cart, $promo) {
    $total_discount = 0;
    $applications = 0;

    // Get qualifying items grouped by cart line
    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        $product_id = $cart_item['product_id'];
        $quantity = $cart_item['quantity'];

        // Count pieces for Multiple Selection products
        $pieces_count = 1;
        $hold_qty = 1;
        
        if (isset($cart_item['custom_selection_data'])) {
            $custom_data = $cart_item['custom_selection_data'];
            
            // Get number of flavors
            if (isset($custom_data['flavors']) && is_array($custom_data['flavors'])) {
                $pieces_count = count($custom_data['flavors']);
            }
            
            // Get hold_qty from the selected quantity option
            if (isset($custom_data['key'])) {
                $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
                if (is_array($quantities) && isset($quantities[$custom_data['key']]['hold_qty'])) {
                    $hold_qty = max(1, (int) $quantities[$custom_data['key']]['hold_qty']);
                }
            }
        }
        
        // COMPLETE FORMULA: pieces × cart_qty × hold_qty
        $total_quantity = $pieces_count * $quantity * $hold_qty;

        // Check if this line qualifies
        $qualifies = false;
        if ($promo['buy_type'] === 'category') {
            $product_categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
            if (in_array($promo['buy_category_id'], $product_categories)) {
                $qualifies = true;
            }
        } elseif ($promo['buy_type'] === 'product') {
            if ($product_id == $promo['buy_product_id']) {
                $qualifies = true;
            }
        }

        if (!$qualifies || $total_quantity < $promo['buy_quantity']) {
            continue; // This line doesn't qualify
        }

        // Calculate applications for this line (buy + get)
        $items_per_application = $promo['buy_quantity'] + $promo['get_quantity'];
        $line_applications = floor($total_quantity / $items_per_application);

        if ($line_applications < 1) continue;

        // Calculate per-item price (divided by TOTAL including hold_qty)
        $line_total = $cart_item['line_total'];
        $per_item_price = ($pieces_count * $quantity * $hold_qty) > 0 
            ? ($line_total / ($pieces_count * $quantity * $hold_qty)) 
            : 0;

        // Calculate discount for this line
        $line_reward_quantity = $promo['get_quantity'] * $line_applications;
        $line_discount = $per_item_price * $line_reward_quantity;

        // Apply discount percentage
        if ($promo['discount_type'] === 'percentage') {
            $line_discount = ($line_discount * $promo['discount_value']) / 100;
        }

        $total_discount += $line_discount;
        $applications += $line_applications;

        if (current_user_can('manage_options')) {
            error_log(sprintf(
                "MS BXGY Per-Line: %s | Items: %d | Applications: %d | Discount: $%.2f",
                $cart_item['data']->get_name(),
                $total_quantity,
                $line_applications,
                $line_discount
            ));
        }
    }

    if ($total_discount > 0 && $applications > 0) {
        $label = ms_get_bxgy_label($promo, $applications);
        $cart->add_fee($label, -abs($total_discount), true);
    }

    return $total_discount;
}

/**
 * Get qualifying items from cart for buy/get requirements
 */
function ms_get_qualifying_items($cart, $promo, $context = 'buy') {
    $qualifying_items = [];
    $type_key = $context . '_type';
    $category_key = $context . '_category_id';
    $product_key = $context . '_product_id';

    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        $product_id = $cart_item['product_id'];
        $quantity = $cart_item['quantity'];

        // Count pieces for Multiple Selection products
        $pieces_count = 1;
        $hold_qty = 1;
        
        if (isset($cart_item['custom_selection_data'])) {
            $custom_data = $cart_item['custom_selection_data'];
            
            // Get number of flavors
            if (isset($custom_data['flavors']) && is_array($custom_data['flavors'])) {
                $pieces_count = count($custom_data['flavors']);
            }
            
            // Get hold_qty from the selected quantity option
            if (isset($custom_data['key'])) {
                $quantities = get_post_meta($product_id, '_custom_quantity_data', true);
                if (is_array($quantities) && isset($quantities[$custom_data['key']]['hold_qty'])) {
                    $hold_qty = max(1, (int) $quantities[$custom_data['key']]['hold_qty']);
                }
            }
        }
        
        // COMPLETE FORMULA: pieces × cart_qty × hold_qty
        $total_quantity = $pieces_count * $quantity * $hold_qty;

        // Calculate per-item price (divided by TOTAL including hold_qty)
        $line_total = $cart_item['line_total'];
        $per_item_price = ($pieces_count * $quantity * $hold_qty) > 0 
            ? ($line_total / ($pieces_count * $quantity * $hold_qty)) 
            : 0;

        $qualifies = false;

        if ($promo[$type_key] === 'category') {
            $product_categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
            if (in_array($promo[$category_key], $product_categories)) {
                $qualifies = true;
            }
        } elseif ($promo[$type_key] === 'product') {
            if ($product_id == $promo[$product_key]) {
                $qualifies = true;
            }
        }

        if ($qualifies) {
            $qualifying_items[] = [
                'cart_item_key' => $cart_item_key,
                'product_id' => $product_id,
                'product_name' => $cart_item['data']->get_name(),
                'quantity' => $total_quantity,
                'pieces_count' => $pieces_count,
                'cart_quantity' => $quantity,
                'price' => $per_item_price, // Price per single flavor/piece
                'line_total' => $line_total,
                'original_price' => $cart_item['data']->get_price(),
            ];
        }
    }

    return $qualifying_items;
}

/**
 * Get reward items based on promotion settings
 */
function ms_get_reward_items($cart, $promo, $qualifying_items) {
    $reward_items = [];

    switch ($promo['get_type']) {
        case 'same':
            // Reward is the same as purchased items
            $reward_items = $qualifying_items;
            break;

        case 'cheapest':
            // Get cheapest item from qualifying items
            if (!empty($qualifying_items)) {
                usort($qualifying_items, function($a, $b) {
                    return $a['price'] - $b['price'];
                });
                $reward_items = [reset($qualifying_items)];
            }
            break;

        case 'category':
        case 'product':
            // Get items from cart that match the reward criteria
            $reward_items = ms_get_qualifying_items($cart, $promo, 'get');
            break;
    }

    return $reward_items;
}

/**
 * Calculate BXGY discount amount
 */
function ms_calculate_bxgy_discount($reward_items, $total_reward_quantity, $promo) {
    if (empty($reward_items)) return 0;

    // Sort by PER-ITEM PRICE ascending (cheapest per-item first)
    usort($reward_items, function($a, $b) {
        return $a['price'] <=> $b['price'];
    });

    $discount_amount = 0;
    $remaining_quantity = $total_reward_quantity;

    if (current_user_can('manage_options')) {
        error_log("MS BXGY Discount Calculation:");
        error_log("- Total reward quantity needed: {$remaining_quantity}");
        error_log("- Discount type: {$promo['discount_type']}");
        error_log("- Discount value: " . ($promo['discount_value'] ?? 100));
        error_log("- Items sorted by: PER-ITEM PRICE (cheapest per-item first)");
    }

    // Distribute discount across items fairly (cheapest per-item first)
    foreach ($reward_items as $item) {
        if ($remaining_quantity <= 0) break;

        $qty_to_discount = min($item['quantity'], $remaining_quantity);
        $item_discount = ($item['price'] * $qty_to_discount);

        if (current_user_can('manage_options')) {
            error_log(sprintf(
                "  - Product: %s | Line Total: $%.2f | Qty available: %d | Qty to discount: %d | Per-item price: $%.2f | Item discount: $%.2f",
                $item['product_name'] ?? 'Unknown',
                $item['line_total'],
                $item['quantity'],
                $qty_to_discount,
                $item['price'],
                $item_discount
            ));
        }

        // Apply discount percentage
        if ($promo['discount_type'] === 'percentage') {
            $item_discount = ($item_discount * $promo['discount_value']) / 100;
            if (current_user_can('manage_options')) {
                error_log("    Applied {$promo['discount_value']}% discount: \${$item_discount}");
            }
        }
        // For 'free' type, 100% discount is already applied by taking full per-item price

        $discount_amount += $item_discount;
        $remaining_quantity -= $qty_to_discount;
    }

    if (current_user_can('manage_options')) {
        error_log("- Total discount amount: \${$discount_amount}");
        error_log("- Remaining quantity not discounted: {$remaining_quantity}");
    }

    return $discount_amount;
}

/**
 * Generate label for BXGY promotion
 */
function ms_get_bxgy_label($promo, $times_applied) {
    if ($promo['discount_type'] === 'free') {
        if ($times_applied > 1) {
            return sprintf(
                __('%s (×%d)', 'woocommerce-multiple-selection'),
                $promo['name'],
                $times_applied
            );
        }
        return $promo['name'];
    } else {
        return sprintf(
            __('%s - %s%% off', 'woocommerce-multiple-selection'),
            $promo['name'],
            $promo['discount_value']
        );
    }
}

/**
 * Display BXGY promotions on cart page
 */
add_action('woocommerce_before_cart_table', 'ms_display_bxgy_info', 5);
function ms_display_bxgy_info() {

    $promotions = get_option('ms_bxgy_promotions', []);
    if (empty($promotions)) return;

    $active_promotions = array_filter($promotions, function($p) {
        return !empty($p['enabled']);
    });
    if (empty($active_promotions)) return;

    // If coupons are applied, BOGO not available
    $coupons_applied = !empty(WC()->cart->get_applied_coupons());
    if ($coupons_applied) {
        echo '<div class="woocommerce-info" style="border-left-color: #d63638;">';
        echo '<strong>⚠️ ' . esc_html__('Note:', 'woocommerce-multiple-selection') . '</strong> ';
        echo esc_html__('BOGO promotions are not available when using coupons. Remove coupons to activate BOGO deals.', 'woocommerce-multiple-selection');
        echo '</div>';
        return;
    }

    // Only show promos currently valid for the cart AND allowed for the user's role
    $qualifying_promos = [];
    foreach ($active_promotions as $promo) {

        if (!ms_bxgy_current_user_allowed_for_promo($promo)) {
            continue;
        }

        $qualifying_items = ms_get_qualifying_items(WC()->cart, $promo, 'buy');
        $total_qty = array_sum(array_column($qualifying_items, 'quantity'));
        if ($total_qty < (int)$promo['buy_quantity']) {
            continue;
        }

        // Use same formula used by application (buy + get)
        $items_per_app = ((int)$promo['buy_quantity']) + ((int)$promo['get_quantity']);
        $possible_apps = ($items_per_app > 0) ? floor($total_qty / $items_per_app) : 0;

        if ($possible_apps > 0) {
            $qualifying_promos[] = $promo;
        }
    }

    if (empty($qualifying_promos)) return;

    echo '<div class="woocommerce-info ms-bxgy-info">';
    echo '<strong>' . esc_html__('🎁 Active Promotions:', 'woocommerce-multiple-selection') . '</strong>';
    echo '<ul style="margin: 10px 0 0 20px; list-style: disc;">';

    foreach ($qualifying_promos as $promo) {
        echo '<li><strong>' . esc_html($promo['name']) . '</strong>: ';

        // Buy requirement
        echo esc_html__('Buy', 'woocommerce-multiple-selection') . ' ' . esc_html($promo['buy_quantity']) . ' ';

        if ($promo['buy_type'] === 'category') {
            $cat = get_term($promo['buy_category_id'], 'product_cat');
            if ($cat && !is_wp_error($cat)) {
                echo esc_html__('from', 'woocommerce-multiple-selection') . ' <em>' . esc_html($cat->name) . '</em>';
            }
        } else {
            $product = wc_get_product($promo['buy_product_id']);
            if ($product) {
                echo '<em>' . esc_html($product->get_name()) . '</em>';
            }
        }

        echo ', ' . esc_html__('Get', 'woocommerce-multiple-selection') . ' ' . esc_html($promo['get_quantity']) . ' ';

        // Reward
        if ($promo['get_type'] === 'same') {
            echo esc_html__('of the same item', 'woocommerce-multiple-selection');
        } elseif ($promo['get_type'] === 'cheapest') {
            echo esc_html__('cheapest item', 'woocommerce-multiple-selection');
        } elseif ($promo['get_type'] === 'category') {
            $cat = get_term($promo['get_category_id'], 'product_cat');
            if ($cat && !is_wp_error($cat)) {
                echo esc_html__('from', 'woocommerce-multiple-selection') . ' <em>' . esc_html($cat->name) . '</em>';
            }
        } else {
            $product = wc_get_product($promo['get_product_id']);
            if ($product) {
                echo '<em>' . esc_html($product->get_name()) . '</em>';
            }
        }

        // Discount
        if ($promo['discount_type'] === 'free') {
            echo ' <strong style="color: #00a32a;">' . esc_html__('FREE', 'woocommerce-multiple-selection') . '</strong>';
        } else {
            echo ' ' . esc_html__('at', 'woocommerce-multiple-selection') . ' <strong>' . esc_html($promo['discount_value']) . '%</strong> ' . esc_html__('off', 'woocommerce-multiple-selection');
        }

        echo '</li>';
    }

    echo '</ul>';
    echo '</div>';
}

/**
 * Add BXGY CSS
 */
add_action('wp_head', 'ms_bxgy_frontend_styles');
function ms_bxgy_frontend_styles() {
    ?>
    <style>
        .ms-bxgy-info {
            margin-bottom: 20px;
            padding: 15px;
            border-left: 4px solid #00a32a;
            background: #f0f9ff;
        }
    </style>
    <?php
}

/**
 * Save BXGY promotions to order meta
 */
add_action('woocommerce_checkout_create_order', 'ms_save_bxgy_to_order', 10, 2);
function ms_save_bxgy_to_order($order, $data) {
    $applied_promotions = [];
    
    foreach (WC()->cart->get_fees() as $fee) {
        if ($fee->amount < 0 && strpos($fee->name, 'Buy') !== false) {
            $applied_promotions[] = [
                'name' => $fee->name,
                'amount' => abs($fee->amount)
            ];
        }
    }

    if (!empty($applied_promotions)) {
        $order->update_meta_data('_ms_bxgy_promotions_applied', $applied_promotions);
    }
}

/**
 * Display BXGY in admin order
 */
add_action('woocommerce_admin_order_data_after_order_details', 'ms_display_bxgy_in_admin_order');
function ms_display_bxgy_in_admin_order($order) {
    $applied_promotions = $order->get_meta('_ms_bxgy_promotions_applied');
    
    if (empty($applied_promotions) || !is_array($applied_promotions)) return;

    echo '<div class="order_data_column" style="clear:both; padding-top: 13px;">';
    echo '<h3>' . esc_html__('Buy X Get Y Promotions Applied', 'woocommerce-multiple-selection') . '</h3>';
    echo '<ul style="list-style: disc; margin-left: 20px;">';
    
    foreach ($applied_promotions as $promo) {
        echo '<li>';
        echo '<strong>' . esc_html($promo['name']) . '</strong>: ';
        echo wc_price($promo['amount']);
        echo '</li>';
    }
    
    echo '</ul>';
    echo '</div>';
}

/**
 * Debug BXGY calculation on cart page (Admin only)
 */
// add_action('woocommerce_after_cart_table', 'ms_debug_bxgy_calculation');
function ms_debug_bxgy_calculation() {
    if (!current_user_can('manage_options')) return;
    
    $promotions = get_option('ms_bxgy_promotions', []);
    if (empty($promotions)) return;

    echo '<div style="background:#fff3cd;padding:15px;margin:20px 0;border:2px solid #ffc107;">';
    echo '<h4 style="margin-top:0;">🔍 Debug: BXGY Promotion Info (Admin Only)</h4>';
    
    // Show configured promotions
    echo '<strong>Configured BXGY Promotions:</strong><br>';
    foreach ($promotions as $i => $promo) {
        if (!$promo['enabled']) continue;
        
        echo sprintf(
            '#%d: <strong>%s</strong> - Buy %d, Get %d at %s | Priority: %d<br>',
            $i + 1,
            $promo['name'],
            $promo['buy_quantity'],
            $promo['get_quantity'],
            $promo['discount_type'] === 'free' ? '100% FREE' : $promo['discount_value'] . '%',
            $promo['priority']
        );
    }
    
    // Analyze cart items
    echo '<br><strong>Cart Analysis:</strong><br>';
    echo '<table border="1" cellpadding="5" style="border-collapse:collapse;background:#fff;">';
    echo '<tr><th>Product</th><th>Categories</th><th>Flavors</th><th>Hold Qty</th><th>Cart Qty</th><th>Total Items</th><th>Line Total</th><th>Per-Item Price</th></tr>';
    
    foreach (WC()->cart->get_cart() as $item) {
        $pieces = 1;
        $hold_qty = 1;
        
        if (isset($item['custom_selection_data'])) {
            $custom = $item['custom_selection_data'];
            
            // Get pieces (flavors)
            if (isset($custom['flavors']) && is_array($custom['flavors'])) {
                $pieces = count($custom['flavors']);
            }
            
            // Get hold_qty
            if (isset($custom['key'])) {
                $qs = get_post_meta($item['product_id'], '_custom_quantity_data', true);
                if (is_array($qs) && isset($qs[$custom['key']]['hold_qty'])) {
                    $hold_qty = max(1, (int) $qs[$custom['key']]['hold_qty']);
                }
            }
        }
        
        // Complete formula: flavors × cart_qty × hold_qty
        $total_items = $pieces * $item['quantity'] * $hold_qty;
        
        // Per-item price includes hold_qty in division
        $per_item_price = ($pieces * $item['quantity'] * $hold_qty) > 0 
            ? ($item['line_total'] / ($pieces * $item['quantity'] * $hold_qty)) 
            : 0;
        
        $cats = wp_get_post_terms($item['product_id'], 'product_cat');
        $cat_display = [];
        foreach ($cats as $cat) {
            $cat_display[] = $cat->name . ' (ID: ' . $cat->term_id . ')';
        }
        
        echo '<tr>';
        echo '<td>' . esc_html($item['data']->get_name()) . '</td>';
        echo '<td>' . implode('<br>', $cat_display) . '</td>';
        echo '<td style="text-align:center;">' . $pieces . '</td>';
        echo '<td style="background:#ffffcc;text-align:center;"><strong>' . $hold_qty . '</strong></td>';
        echo '<td style="text-align:center;">' . $item['quantity'] . '</td>';
        echo '<td style="background:#ccffcc;text-align:center;"><strong>' . $total_items . '</strong></td>';
        echo '<td>$' . number_format($item['line_total'], 2) . '</td>';
        echo '<td style="background:#e0f0ff;"><strong>$' . number_format($per_item_price, 2) . '</strong></td>';
        echo '</tr>';
    }
    echo '</table>';
    
    echo '<p style="margin-top:10px;">';
    echo '<strong>Formula:</strong><br>';
    echo '• Total Items = Flavors × Cart Qty × Hold Qty<br>';
    echo '• Per-Item Price = Line Total ÷ Total Items<br>';
    echo '• <u>Cheapest determined by PER-ITEM PRICE</u> (lowest per-item price gets discount first)<br>';
    echo '<em>Example: Item A ($9/each) vs Item B ($10/each) → Item A is cheapest, discount applies there first</em>';
    echo '</p>';
    
    // Check which promotions would apply
    echo '<br><strong>Promotion Check:</strong><br>';
    foreach ($promotions as $promo) {
        if (!$promo['enabled']) continue;
        
        $qualifying = ms_get_qualifying_items(WC()->cart, $promo, 'buy');
        $total_qty = array_sum(array_column($qualifying, 'quantity'));
        
        $items_per_app = $promo['buy_quantity'] + $promo['get_quantity'];
        $possible_apps = floor($total_qty / $items_per_app);
        
        echo sprintf(
            '📋 <strong>%s</strong>: Found %d qualifying items (need %d)<br>',
            $promo['name'],
            $total_qty,
            $promo['buy_quantity']
        );
        
        echo sprintf(
            '   └─ Items per application: %d (Buy %d + Get %d)<br>',
            $items_per_app,
            $promo['buy_quantity'],
            $promo['get_quantity']
        );
        
        echo sprintf(
            '   └─ Possible applications: %d | Max allowed: <strong>∞ UNLIMITED</strong> | Actual: %d<br>',
            $possible_apps,
            $possible_apps
        );
        
        if ($total_qty >= $promo['buy_quantity']) {
            if ($possible_apps > 0) {
                echo '   └─ <strong style="color: #00a32a;">✅ QUALIFIES - Will apply ' . $possible_apps . ' time(s)</strong><br>';
                
                $items_used = $possible_apps * $items_per_app;
                $items_remaining = $total_qty - $items_used;
                echo sprintf(
                    '   └─ Will use %d items, %d items will remain without discount<br>',
                    $items_used,
                    $items_remaining
                );
            } else {
                echo '   └─ <strong style="color: #d63638;">❌ Not enough items for complete application</strong><br>';
            }
        } else {
            echo '   └─ <strong style="color: #d63638;">❌ Not enough items to qualify</strong><br>';
        }
        
        echo '<br>';
    }
    
    // Show how hold_qty is being calculated
    echo '<br><strong>Hold Qty Extraction Test:</strong><br>';
    foreach (WC()->cart->get_cart() as $ci) {
        if (!isset($ci['custom_selection_data'])) continue;
        $pid = $ci['product_id'];
        $sel = $ci['custom_selection_data'];
        $qs = get_post_meta($pid, '_custom_quantity_data', true);
        $qs = is_array($qs) ? $qs : [];
        
        $key = $sel['key'] ?? null;
        if ($key === null || !isset($qs[$key])) continue;
        
        $row = $qs[$key];
        $title = $row['title'] ?? 'N/A';
        $hold_qty_raw = $row['hold_qty'] ?? 'missing';
        $hold_qty_int = isset($row['hold_qty']) ? (int) $row['hold_qty'] : 0;
        
        echo sprintf(
            '   • Product ID %d: Title="%s" | hold_qty(raw)=%s | hold_qty(int)=%d<br>',
            $pid,
            esc_html($title),
            esc_html($hold_qty_raw),
            $hold_qty_int
        );
    }
    
    echo '</div>';
}
