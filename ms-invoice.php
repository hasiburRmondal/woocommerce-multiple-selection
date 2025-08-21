<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * WMSP Invoice – Settings + Preview + Printable output
 * - Submenu under “WMSP Type”
 * - Saves options in ms_invoice_settings
 * - Admin order action button “WMSP Invoice”
 * - Printable view via admin-post.php?action=ms_print_invoice
 */

add_action('admin_menu', function () {
    add_submenu_page(
        'wmsp-type',
        __('WMSP Invoice', 'woocommerce-multiple-selection'),
        __('WMSP Invoice', 'woocommerce-multiple-selection'),
        'manage_woocommerce',
        'ms-invoice',
        'ms_invoice_screen'
    );
});

/**
 * Default settings
 */
function ms_invoice_default_settings() {
    return array(
        'logo_url'            => '',
        'company_name'        => get_bloginfo('name'),
        'company_address'     => '',
        'company_email'       => get_option('admin_email'),
        'company_phone'       => '',
        'show_sku'            => 'yes',
        'show_price'          => 'yes',
        'show_tax'            => 'no',
        'show_shipping'       => 'yes',
        'show_payment_method' => 'yes',
        'show_billing'        => 'yes',
        'show_shipping_addr'  => 'yes',
        'show_notes'          => 'yes',
        'show_flavor_meta'    => 'yes',
        'footer_note'         => 'Thank you for your business!',
        'paper_width_mm'      => '210', // A4 width for print CSS hints
        'paper_padding_mm'    => '10',
    );
}

/**
 * Settings helper
 */
function ms_invoice_get_settings() {
    $defaults = ms_invoice_default_settings();
    $saved    = get_option('ms_invoice_settings', array());
    return wp_parse_args($saved, $defaults);
}

/**
 * Admin screen (Settings + Preview)
 */
function ms_invoice_screen() {
    if ( ! current_user_can('manage_woocommerce') ) return;

    // Save settings
    if ( isset($_POST['ms_invoice_nonce']) && wp_verify_nonce($_POST['ms_invoice_nonce'], 'ms_invoice_save') ) {
        $new = array(
            'logo_url'            => esc_url_raw( $_POST['logo_url'] ?? '' ),
            'company_name'        => sanitize_text_field( $_POST['company_name'] ?? '' ),
            'company_address'     => wp_kses_post( $_POST['company_address'] ?? '' ),
            'company_email'       => sanitize_text_field( $_POST['company_email'] ?? '' ),
            'company_phone'       => sanitize_text_field( $_POST['company_phone'] ?? '' ),
            'show_sku'            => !empty($_POST['show_sku']) ? 'yes' : 'no',
            'show_price'          => !empty($_POST['show_price']) ? 'yes' : 'no',
            'show_tax'            => !empty($_POST['show_tax']) ? 'yes' : 'no',
            'show_shipping'       => !empty($_POST['show_shipping']) ? 'yes' : 'no',
            'show_payment_method' => !empty($_POST['show_payment_method']) ? 'yes' : 'no',
            'show_billing'        => !empty($_POST['show_billing']) ? 'yes' : 'no',
            'show_shipping_addr'  => !empty($_POST['show_shipping_addr']) ? 'yes' : 'no',
            'show_notes'          => !empty($_POST['show_notes']) ? 'yes' : 'no',
            'show_flavor_meta'    => !empty($_POST['show_flavor_meta']) ? 'yes' : 'no',
            'footer_note'         => sanitize_text_field( $_POST['footer_note'] ?? '' ),
            'paper_width_mm'      => preg_replace('/[^0-9.]/', '', $_POST['paper_width_mm'] ?? '210'),
            'paper_padding_mm'    => preg_replace('/[^0-9.]/', '', $_POST['paper_padding_mm'] ?? '10'),
        );
        update_option('ms_invoice_settings', $new);
        echo '<div class="updated"><p>'.esc_html__('Invoice settings saved.', 'woocommerce-multiple-selection').'</p></div>';
    }

    $s = ms_invoice_get_settings();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('WMSP Invoice', 'woocommerce-multiple-selection'); ?></h1>

        <h2 class="nav-tab-wrapper">
            <a href="#ms-invoice-settings" class="nav-tab nav-tab-active" onclick="msTab(event,'ms-invoice-settings')"><?php esc_html_e('Settings', 'woocommerce-multiple-selection'); ?></a>
            <a href="#ms-invoice-preview"  class="nav-tab" onclick="msTab(event,'ms-invoice-preview')"><?php esc_html_e('Preview', 'woocommerce-multiple-selection'); ?></a>
        </h2>

        <div id="ms-invoice-settings" class="ms-tab active">
            <form method="post">
                <?php wp_nonce_field('ms_invoice_save', 'ms_invoice_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="logo_url"><?php esc_html_e('Logo URL', 'woocommerce-multiple-selection'); ?></label></th>
                        <td>
                            <input type="url" id="logo_url" name="logo_url" class="regular-text" value="<?php echo esc_attr($s['logo_url']); ?>">
                            <button type="button" class="button" id="ms-invoice-logo-upload"><?php esc_html_e('Upload', 'woocommerce-multiple-selection'); ?></button>
                            <p class="description"><?php esc_html_e('Use a transparent PNG for best results.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="company_name"><?php esc_html_e('Company Name', 'woocommerce-multiple-selection'); ?></label></th>
                        <td><input type="text" id="company_name" name="company_name" class="regular-text" value="<?php echo esc_attr($s['company_name']); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="company_address"><?php esc_html_e('Company Address', 'woocommerce-multiple-selection'); ?></label></th>
                        <td><textarea id="company_address" name="company_address" class="large-text" rows="4"><?php echo esc_textarea($s['company_address']); ?></textarea></td>
                    </tr>
                    <tr>
                        <th><label for="company_email"><?php esc_html_e('Company Email', 'woocommerce-multiple-selection'); ?></label></th>
                        <td><input type="text" id="company_email" name="company_email" class="regular-text" value="<?php echo esc_attr($s['company_email']); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="company_phone"><?php esc_html_e('Company Phone', 'woocommerce-multiple-selection'); ?></label></th>
                        <td><input type="text" id="company_phone" name="company_phone" class="regular-text" value="<?php echo esc_attr($s['company_phone']); ?>"></td>
                    </tr>

                    <tr><th><?php esc_html_e('Show/Hide Fields', 'woocommerce-multiple-selection'); ?></th>
                        <td>
                            <label><input type="checkbox" name="show_sku" <?php checked($s['show_sku'],'yes'); ?>> <?php esc_html_e('Show SKU', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_price" <?php checked($s['show_price'],'yes'); ?>> <?php esc_html_e('Show Prices', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_tax" <?php checked($s['show_tax'],'yes'); ?>> <?php esc_html_e('Show Tax Row', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_shipping" <?php checked($s['show_shipping'],'yes'); ?>> <?php esc_html_e('Show Shipping Row', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_payment_method" <?php checked($s['show_payment_method'],'yes'); ?>> <?php esc_html_e('Show Payment Method', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_billing" <?php checked($s['show_billing'],'yes'); ?>> <?php esc_html_e('Show Billing Address', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_shipping_addr" <?php checked($s['show_shipping_addr'],'yes'); ?>> <?php esc_html_e('Show Shipping Address', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_notes" <?php checked($s['show_notes'],'yes'); ?>> <?php esc_html_e('Show Customer Note', 'woocommerce-multiple-selection'); ?></label><br>
                            <label><input type="checkbox" name="show_flavor_meta" <?php checked($s['show_flavor_meta'],'yes'); ?>> <?php esc_html_e('Show Flavor Selections (custom data)', 'woocommerce-multiple-selection'); ?></label>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="footer_note"><?php esc_html_e('Footer Note', 'woocommerce-multiple-selection'); ?></label></th>
                        <td><input type="text" id="footer_note" name="footer_note" class="regular-text" value="<?php echo esc_attr($s['footer_note']); ?>"></td>
                    </tr>

                    <tr>
                        <th><?php esc_html_e('Print Sizing (CSS hints)', 'woocommerce-multiple-selection'); ?></th>
                        <td>
                            <label><?php esc_html_e('Paper Width (mm):', 'woocommerce-multiple-selection'); ?>
                                <input type="number" step="0.1" name="paper_width_mm" value="<?php echo esc_attr($s['paper_width_mm']); ?>" style="width:90px;">
                            </label>
                            &nbsp;&nbsp;
                            <label><?php esc_html_e('Page Padding (mm):', 'woocommerce-multiple-selection'); ?>
                                <input type="number" step="0.1" name="paper_padding_mm" value="<?php echo esc_attr($s['paper_padding_mm']); ?>" style="width:90px;">
                            </label>
                            <p class="description"><?php esc_html_e('A4 is 210mm × 297mm. These values help the print stylesheet.', 'woocommerce-multiple-selection'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Save Settings', 'woocommerce-multiple-selection')); ?>
            </form>
        </div>

        <div id="ms-invoice-preview" class="ms-tab" style="display:none;">
            <form method="get" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
                <input type="hidden" name="action" value="ms_print_invoice">
                <?php wp_nonce_field('ms_print_invoice', 'ms_print_invoice_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="ms_order_id"><?php esc_html_e('Order ID', 'woocommerce-multiple-selection'); ?></label></th>
                        <td>
                            <input type="number" id="ms_order_id" name="order_id" style="width:120px;">
                            <?php submit_button(__('Open Printable Invoice', 'woocommerce-multiple-selection'), 'primary', '', false); ?>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
    </div>

    <script>
    function msTab(e,id){
        e.preventDefault();
        document.querySelectorAll('.nav-tab').forEach(t=>t.classList.remove('nav-tab-active'));
        document.querySelectorAll('.ms-tab').forEach(tab=>tab.style.display='none');
        e.target.classList.add('nav-tab-active');
        document.getElementById(id).style.display='block';
    }
    // Media uploader for logo
    (function($){
        $('#ms-invoice-logo-upload').on('click', function(e){
            e.preventDefault();
            var frame = wp.media({ title: 'Select/Upload Logo', button:{ text: 'Use this logo' }, multiple:false });
            frame.on('select', function(){
                var attachment = frame.state().get('selection').first().toJSON();
                $('#logo_url').val(attachment.url);
            });
            frame.open();
        });
    })(jQuery);
    </script>

    <style>
    .ms-tab.active { display:block; }
    .ms-tab:not(.active) { display:none; }
    </style>
    <?php
}

/**
 * Printable view handler
 */
add_action('admin_post_ms_print_invoice', 'ms_print_invoice_handler');
function ms_print_invoice_handler() {
    if ( ! current_user_can('manage_woocommerce') ) {
        wp_die(__('You do not have permission.', 'woocommerce-multiple-selection'));
    }
    if ( ! isset($_GET['ms_print_invoice_nonce']) || ! wp_verify_nonce($_GET['ms_print_invoice_nonce'], 'ms_print_invoice') ) {
        wp_die(__('Bad nonce.', 'woocommerce-multiple-selection'));
    }
    $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
    if ( ! $order_id ) wp_die(__('Invalid order ID', 'woocommerce-multiple-selection'));

    $order = wc_get_order($order_id);
    if ( ! $order ) wp_die(__('Order not found', 'woocommerce-multiple-selection'));

    $s = ms_invoice_get_settings();

    // Output a minimal printable HTML
    nocache_headers();
    ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<title><?php echo esc_html(sprintf(__('Invoice #%d', 'woocommerce-multiple-selection'), $order->get_id())); ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
:root {
    --paper-w: <?php echo esc_attr($s['paper_width_mm']); ?>mm;
    --pad: <?php echo esc_attr($s['paper_padding_mm']); ?>mm;
}
* { box-sizing: border-box; }
body { background:#f3f3f3; margin:0; padding:20px; font:14px/1.45 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial; color:#222; }
.invoice {
    background:#fff; width: min(100%, 900px);
    margin: 0 auto; padding: 24px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,.08);
}
.header { display:flex; gap:16px; align-items:center; }
.header img { max-height:60px; }
.header .meta { margin-left:auto; text-align:right; }
h1 { font-size:20px; margin:0 0 6px; }
h2 { font-size:16px; margin:18px 0 8px; }
small.muted { color:#666; }
.grid { display:grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.table { width:100%; border-collapse: collapse; }
.table th, .table td { border-bottom:1px solid #eee; padding:10px 8px; vertical-align:top; }
.table th { text-align:left; font-weight:600; background:#fafafa; }
.right { text-align:right; }
.badge { display:inline-block; padding:2px 8px; border-radius: 999px; background:#efefef; font-size:12px; }
.footer { margin-top: 18px; padding-top: 10px; border-top:1px dashed #ddd; color:#444; }
.printbar { position:sticky; top:0; background:#f3f3f3; padding-bottom:10px; margin-bottom:10px; }
.printbar .button { display:inline-block; background:#2271b1; color:#fff; padding:8px 12px; text-decoration:none; border-radius:4px; }
@media print {
  body { background:#fff; padding:0; }
  .printbar { display:none; }
  .invoice { width: auto; box-shadow:none; border-radius: 0; padding: var(--pad); }
  @page { size: A4 portrait; margin: 0; }
}
.flavors { color:#333; font-size:12px; margin-top:6px; }
.flavors div { margin: 2px 0; }
.meta-grid { margin-top:6px; font-size:12px; color:#222; }
.meta-grid .meta-row {
  display:grid;
  grid-template-columns: 140px 1fr;
  gap: 4px 12px;
  padding: 2px 0;
  border-bottom: 1px dotted #eee;
}
.meta-grid .meta-row:last-child { border-bottom: 0; }
.meta-grid .meta-label { color:#666; }
.meta-grid .meta-value { word-break: break-word; }

</style>
</head>
<body>

<div class="printbar">
  <a href="#" class="button" onclick="window.print();return false;"><?php esc_html_e('Print / Save PDF', 'woocommerce-multiple-selection'); ?></a>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function downloadInvoice(orderNumber) {
    const element = document.getElementById('invoice-box'); // Wrap your invoice content
    const fileName = "Invoice #" + orderNumber + ".pdf";   // Dynamic filename

    html2pdf()
        .from(element)
        .set({
            margin: 10,
            filename: fileName,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2 },
            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
        })
        .save();
}
</script>

<!-- Example button inside your order page -->
<button onclick="downloadInvoice('<?php echo esc_js( $order->get_order_number() ); ?>')">
    Download Invoice
</button>


<div class="invoice">
  <div class="header">
    <div class="brand">
      <?php if ($s['logo_url']) : ?>
        <img src="<?php echo esc_url($s['logo_url']); ?>" alt="Logo">
      <?php endif; ?>
      <div><strong><?php echo esc_html($s['company_name']); ?></strong><br>
        <?php if ($s['company_address']) echo wp_kses_post(nl2br($s['company_address'])); ?>
      </div>
    </div>
    <div class="meta">
      <h1><?php printf( esc_html__('Invoice #%d', 'woocommerce-multiple-selection'), $order->get_id() ); ?></h1>
      <div><small class="muted"><?php esc_html_e('Order Date:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option('date_format').' '.get_option('time_format') ) : '' ); ?></div>
      <!-- <div><small class="muted"><?php //esc_html_e('Status:', 'woocommerce-multiple-selection'); ?></small> <span class="badge"><?php //echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span></div> -->
      <?php if ( 'yes' === $s['show_payment_method'] ) : ?>
        <div><small class="muted"><?php esc_html_e('Payment Method:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $order->get_payment_method_title() ); ?></div>
      <?php endif; ?>
      <?php if ( $s['company_email'] ) : ?>
        <div><small class="muted"><?php esc_html_e('Email:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $s['company_email'] ); ?></div>
      <?php endif; ?>
      <?php if ( $s['company_phone'] ) : ?>
        <div><small class="muted"><?php esc_html_e('Phone:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $s['company_phone'] ); ?></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid" style="margin-top:16px;">
    <?php if ( 'yes' === $s['show_billing'] ) : ?>
    <div>
      <h2><?php esc_html_e('Billing Address', 'woocommerce-multiple-selection'); ?></h2>
      <div><?php echo wp_kses_post( $order->get_formatted_billing_address() ?: '-' ); ?></div>
      <div><small class="muted"><?php esc_html_e('Email:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $order->get_billing_email() ); ?></div>
      <div><small class="muted"><?php esc_html_e('Phone:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $order->get_billing_phone() ); ?></div>
    </div>
    <?php endif; ?>

    <?php if ( 'yes' === $s['show_shipping_addr'] ) : ?>
    <div>
      <h2><?php esc_html_e('Shipping Address', 'woocommerce-multiple-selection'); ?></h2>
      <div><?php echo wp_kses_post( $order->get_formatted_shipping_address() ?: '-' ); ?></div>
      <?php if ( 'yes' === $s['show_notes'] && $order->get_customer_note() ) : ?>
        <div style="margin-top:8px;"><small class="muted"><?php esc_html_e('Customer Note:', 'woocommerce-multiple-selection'); ?></small> <?php echo esc_html( $order->get_customer_note() ); ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

<h2 style="margin-top:18px;"><?php esc_html_e('Items', 'woocommerce-multiple-selection'); ?></h2>
<table class="table">
  <thead>
    <tr>
      <th><?php esc_html_e('Product', 'woocommerce-multiple-selection'); ?></th>
      <th class="right"><?php esc_html_e('Qty', 'woocommerce-multiple-selection'); ?></th>
      <?php if ( 'yes' === $s['show_price'] ) : ?>
        <th class="right"><?php esc_html_e('Price', 'woocommerce-multiple-selection'); ?></th>
        <th class="right"><?php esc_html_e('Total', 'woocommerce-multiple-selection'); ?></th>
      <?php endif; ?>
    </tr>
  </thead>
  <tbody>
    <?php foreach ( $order->get_items() as $item_id => $item ) :

          $product   = $item->get_product();
          $name      = $item->get_name();
          $sku       = $product ? $product->get_sku() : '';
          $qty       = $item->get_quantity();
          $subtotal  = (float) $item->get_subtotal(); // before discounts
          $total     = (float) $item->get_total();    // after discounts (pre-refund)
          $currency  = $order->get_currency();

          // ------ Build WMSP flavor block if present ------
          $flavor_html = '';
          if ( 'yes' === $s['show_flavor_meta'] ) {
              $custom_data = $item->get_meta('_custom_selection_data');

              if ( ! empty($custom_data) && is_array($custom_data) ) {
                  // Nic strength from first flavor suffix (using your helper)
                  if ( function_exists('ms_split_flavor_name') && !empty($custom_data['flavors'][0]) ) {
                      $parts = ms_split_flavor_name( $item->get_product_id(), $custom_data['flavors'][0] );
                      if ( ! empty($parts['suffix']) ) {
                          $flavor_html .= '<div><small class="muted">'.esc_html__('Nic Level:', 'woocommerce-multiple-selection').'</small> '.esc_html($parts['suffix']).'</div>';
                      }
                  }

                  // Quantity title
                  $quantities = get_post_meta( $item->get_product_id(), '_custom_quantity_data', true );
                  if ( is_array($quantities) && isset($custom_data['key'], $quantities[$custom_data['key']]) ) {
                      $flavor_html .= '<div><small class="muted">'.esc_html__('Quantity:', 'woocommerce-multiple-selection').'</small> '.esc_html($quantities[$custom_data['key']]['title']).'</div>';
                  }

                  // Each flavor with optional per-flavor SKU
                  $flavor_meta = get_post_meta( $item->get_product_id(), '_custom_flavor_data', true );
                  $sku_map = array();
                  if ( is_array($flavor_meta) ) {
                      foreach ( $flavor_meta as $fm ) {
                          if ( !empty($fm['flavor']) ) $sku_map[$fm['flavor']] = $fm['sku'] ?? '';
                      }
                  }

                  $taxonomy = function_exists('ms_get_flavor_taxonomy') ? ms_get_flavor_taxonomy( $item->get_product_id() ) : '';
                  if ( !empty($custom_data['flavors']) && is_array($custom_data['flavors']) ) {
                      $ord = array( 'First','Second','Third','Fourth','Fifth','Sixth','Seventh','Eighth','Ninth','Tenth' );
                      foreach ( $custom_data['flavors'] as $i => $slug ) {
                          $label   = $ord[$i] ?? ( ($i+1).'th' );
                          $display = $slug;
                          if ( function_exists('ms_split_flavor_name') ) {
                              $p = ms_split_flavor_name( $item->get_product_id(), $slug );
                              $display = $p['prefix'];
                          } elseif ( $taxonomy ) {
                              $term = get_term_by('slug', $slug, $taxonomy);
                              if ( $term ) $display = $term->name;
                          }
                          $ffsku = $sku_map[$slug] ?? '';
                          $flavor_html .= '<div><small class="muted">'.esc_html($label.' Flavor:').'</small> '.esc_html($display);
                          if ( $ffsku && 'yes' === $s['show_sku'] ) {
                              $flavor_html .= ' <small class="muted">[SKU: '.esc_html($ffsku).']</small>';
                          }
                          $flavor_html .= '</div>';
                      }
                  }
              }
          }
    ?>
    <tr>
      <td>
        <div><strong><?php echo esc_html($name); ?></strong>
        <?php if ( 'yes' === $s['show_sku'] && $sku ) : ?>
          <small class="muted"> &nbsp;•&nbsp; <?php echo esc_html__('SKU','woocommerce-multiple-selection'); ?>: <?php echo esc_html($sku); ?></small>
        <?php endif; ?>
        </div>

        <?php
          // WMSP block (if any)
          if ( $flavor_html ) {
              echo '<div class="flavors" style="margin-top:6px;">'.$flavor_html.'</div>';
          }

          // Non‑WMSP item meta formatted nicely (including First/Second/Third Flavor)
          $item_meta = $item->get_formatted_meta_data();
          if ( ! empty( $item_meta ) ) {
              $rows    = array(); // label => value
              $flavors = array(); // orderKey => value

              foreach ( $item_meta as $meta ) {
                  if ( '_custom_selection_data' === $meta->key ) continue;

                  $label = trim( preg_replace( '/\s*:\s*$/', '', wp_strip_all_tags( $meta->display_key, true ) ) );
                  $value = trim( wp_strip_all_tags( $meta->display_value, true ) );
                  if ( $value === '' ) continue;

                  if ( preg_match( '/flavor/i', $label ) ) {
                      $orderKey = 999;
                      if     ( preg_match( '/first/i',  $label ) ) $orderKey = 1;
                      elseif ( preg_match( '/second/i', $label ) ) $orderKey = 2;
                      elseif ( preg_match( '/third/i',  $label ) ) $orderKey = 3;
                      elseif ( preg_match( '/fourth/i', $label ) ) $orderKey = 4;
                      elseif ( preg_match( '/fifth/i',  $label ) ) $orderKey = 5;
                      elseif ( preg_match( '/(\d+)/',   $label, $m ) ) $orderKey = (int) $m[1];
                      $flavors[ $orderKey ] = $value;
                      continue;
                  }

                  $rows[ $label ] = $value;
              }

              if ( ! empty( $rows ) || ! empty( $flavors ) ) {
                  echo '<div class="meta-grid">';
                  foreach ( $rows as $lbl => $val ) {
                      echo '<div class="meta-row"><div class="meta-label">'.esc_html($lbl).':</div><div class="meta-value">'.esc_html($val).'</div></div>';
                  }
                  if ( ! empty( $flavors ) ) {
                      ksort( $flavors, SORT_NUMERIC );
                      $ord = array(1=>'First',2=>'Second',3=>'Third',4=>'Fourth',5=>'Fifth',6=>'Sixth',7=>'Seventh',8=>'Eighth',9=>'Ninth',10=>'Tenth');
                      foreach ( $flavors as $k => $val ) {
                          $lbl = $ord[$k] ?? ( sprintf('%sth',(int)$k) );
                          echo '<div class="meta-row"><div class="meta-label">'.esc_html($lbl.' Flavor').':</div><div class="meta-value">'.esc_html($val).'</div></div>';
                      }
                  }
                  echo '</div>';
              }
          }
        ?>
      </td>

      <td class="right"><?php echo esc_html( wc_format_decimal( $qty, 0 ) ); ?></td>

      <?php if ( 'yes' === $s['show_price'] ) : 
            $qty_safe   = max(1,(int)$qty);
            $unit_sub   = $subtotal / $qty_safe;      // pre-discount
            $unit_tot   = $total    / $qty_safe;      // after discount (pre-refund)
            $diff_unit  = abs($unit_sub - $unit_tot) > 0.009;
            $diff_line  = abs($subtotal - $total) > 0.009;

            // Refunds for this item (excl tax by WC)
            $line_refunded  = (float) $order->get_total_refunded_for_item( $item_id );
            $line_remaining = $total - $line_refunded;
            if ( $line_remaining < 0 ) $line_remaining = 0.0;
      ?>
        <!-- Unit price -->
        <td class="right">
          <?php if ( $diff_unit ) : ?>
            <span style="text-decoration:line-through; opacity:.6; margin-right:6px;">
              <?php echo wp_kses_post( wc_price( $unit_sub, array('currency'=>$currency) ) ); ?>
            </span>
          <?php endif; ?>
          <?php echo wp_kses_post( wc_price( $unit_tot, array('currency'=>$currency) ) ); ?>
        </td>

        <!-- Row total (refund-aware) -->
        <td class="right">
          <?php if ( $line_refunded > 0.009 ) : ?>
            <span style="text-decoration:line-through; opacity:.6; margin-right:6px;">
              <?php echo wp_kses_post( wc_price( $total, array('currency'=>$currency) ) ); ?>
            </span>
            <strong><?php echo wp_kses_post( wc_price( $line_remaining, array('currency'=>$currency) ) ); ?></strong>
            <div><small class="muted"><?php echo esc_html__( 'refunded', 'woocommerce-multiple-selection' ); ?> <?php echo '-' . wp_kses_post( wc_price( $line_refunded, array('currency'=>$currency) ) ); ?></small></div>
          <?php else : ?>
            <?php if ( $diff_line ) : ?>
              <span style="text-decoration:line-through; opacity:.6; margin-right:6px;">
                <?php echo wp_kses_post( wc_price( $subtotal, array('currency'=>$currency) ) ); ?>
              </span>
            <?php endif; ?>
            <?php echo wp_kses_post( wc_price( $total, array('currency'=>$currency) ) ); ?>
          <?php endif; ?>
        </td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<!-- Totals -->
<table class="table" style="margin-top:8px;">
  <tbody>
    <?php if ( 'yes' === $s['show_price'] ) : ?>

      <?php
      // Subtotal original vs discounted (sum of items)
      $items_subtotal = 0.0; $items_total = 0.0;
      foreach ( $order->get_items() as $_it ) {
          $items_subtotal += (float) $_it->get_subtotal();
          $items_total    += (float) $_it->get_total();
      }
      $subtotal_diff = abs( $items_subtotal - $items_total ) > 0.009;
      ?>
      <tr>
        <th class="right" colspan="3"><?php esc_html_e('Subtotal', 'woocommerce-multiple-selection'); ?></th>
        <td class="right">
          <?php if ( $subtotal_diff ) : ?>
            <span style="text-decoration:line-through; opacity:.6; margin-right:6px;">
              <?php echo wp_kses_post( wc_price( $items_subtotal, array('currency'=>$currency) ) ); ?>
            </span>
          <?php endif; ?>
          <?php echo wp_kses_post( wc_price( $items_total, array('currency'=>$currency) ) ); ?>
        </td>
      </tr>

      <!-- Shipping (each method; "via {method}") -->
      <?php if ( 'yes' === $s['show_shipping'] ) : ?>
        <?php foreach ( $order->get_shipping_methods() as $ship_item ) :
          $ship_total = (float) $ship_item->get_total() + (float) $ship_item->get_total_tax();
          $ship_name  = $ship_item->get_name();
        ?>
          <tr>
            <th class="right" colspan="3"><?php esc_html_e('Shipping', 'woocommerce-multiple-selection'); ?></th>
            <td class="right">
              <?php echo wp_kses_post( wc_price( $ship_total, array('currency'=>$currency) ) ); ?>
              <?php if ( $ship_name ) : ?>
                <div><small class="muted"><?php echo esc_html__( 'via', 'woocommerce-multiple-selection' ); ?> <?php echo esc_html( $ship_name ); ?></small></div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>

      <!-- Cart discount + coupon codes -->
      <?php
      $discount_total = (float) $order->get_discount_total();
      if ( $discount_total > 0 ) :
          $codes = method_exists( $order, 'get_coupon_codes' )
              ? $order->get_coupon_codes()
              : array_map( function($i){ return $i->get_code(); }, $order->get_items('coupon') );
          $codes_str = !empty($codes) ? implode(', ', array_map('wc_format_coupon_code', $codes)) : '';
      ?>
        <tr>
          <th class="right" colspan="3"><?php esc_html_e('Cart discount', 'woocommerce-multiple-selection'); ?></th>
          <td class="right">
            -<?php echo wp_kses_post( wc_price( $discount_total, array('currency'=>$currency) ) ); ?>
            <?php if ( $codes_str ) : ?>
              <div><small class="muted"><?php echo esc_html__( 'via', 'woocommerce-multiple-selection' ); ?> <?php echo esc_html( $codes_str ); ?></small></div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endif; ?>

      <!-- Fees -->
      <?php foreach ( $order->get_fees() as $fee_item ) :
        $fee_total = (float) $fee_item->get_total() + (float) $fee_item->get_total_tax();
        $fee_name  = $fee_item->get_name();
      ?>
        <tr>
          <th class="right" colspan="3"><?php esc_html_e('Fee', 'woocommerce-multiple-selection'); ?></th>
          <td class="right">
            <?php echo wp_kses_post( wc_price( $fee_total, array('currency'=>$currency) ) ); ?>
            <?php if ( $fee_name ) : ?>
              <div><small class="muted"><?php echo esc_html__( 'via', 'woocommerce-multiple-selection' ); ?> <?php echo esc_html( $fee_name ); ?></small></div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>

      <!-- Tax (optional) -->
      <?php if ( 'yes' === $s['show_tax'] && $order->get_total_tax() > 0 ) : ?>
        <tr>
          <th class="right" colspan="3"><?php esc_html_e('Tax', 'woocommerce-multiple-selection'); ?></th>
          <td class="right"><?php echo wp_kses_post( wc_price( $order->get_total_tax(), array('currency'=>$currency) ) ); ?></td>
        </tr>
      <?php endif; ?>

      <!-- Grand Total -->
      <tr>
        <th class="right" colspan="3"><?php esc_html_e('Total', 'woocommerce-multiple-selection'); ?></th>
        <td class="right"><strong><?php echo wp_kses_post( wc_price( $order->get_total(), array('currency'=>$currency) ) ); ?></strong></td>
      </tr>

      <!-- Refund & Net after refunds -->
      <?php
      $refunded_abs = (float) wc_round_tax_total( $order->get_total_refunded(), 2 );
      if ( $refunded_abs > 0 ) : ?>
        <tr>
          <th class="right" colspan="3"></th>
          <td class="right">
            <div style="margin-top:4px;">
              <em style="opacity:.85;">
                <?php esc_html_e('Refund', 'woocommerce-multiple-selection'); ?>
                <?php echo ' -' . wp_kses_post( wc_price( $refunded_abs, array('currency'=>$currency) ) ); ?>
              </em>
            </div>
          </td>
        </tr>
        <?php
          $net_after_refunds = (float) $order->get_total() - $refunded_abs;
          if ( $net_after_refunds < 0 ) $net_after_refunds = 0.0;
        ?>
        <tr>
          <th class="right" colspan="3"><?php esc_html_e('Total after refunds', 'woocommerce-multiple-selection'); ?></th>
          <td class="right"><strong><?php echo wp_kses_post( wc_price( $net_after_refunds, array('currency'=>$currency) ) ); ?></strong></td>
        </tr>
      <?php endif; ?>

    <?php endif; ?>
  </tbody>
</table>


  <?php if ( $s['footer_note'] ) : ?>
    <div class="footer">
      <?php echo esc_html( $s['footer_note'] ); ?>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
<?php
    exit;
}

/**
 * Add an Order-row admin action button → opens printable invoice
 */
add_filter('woocommerce_admin_order_actions', function($actions, $order){
    if ( ! current_user_can('manage_woocommerce') ) return $actions;

    $url = wp_nonce_url(
        add_query_arg(array(
            'action'   => 'ms_print_invoice',
            'order_id' => $order->get_id(),
        ), admin_url('admin-post.php')),
        'ms_print_invoice',
        'ms_print_invoice_nonce'
    );

    $actions['ms_print_invoice'] = array(
        'url'    => $url,
        'name'   => __('WMSP Invoice', 'woocommerce-multiple-selection'),
        'action' => 'view', // uses dashicon "view"
    );
    return $actions;
}, 10, 2);

/**
 * Enqueue media on settings page for logo uploader
 */
add_action('admin_enqueue_scripts', function($hook){
    if ( 'wmsp-type_page_ms-invoice' === $hook ) {
        wp_enqueue_media();
    }
});

/**
 * Add "Download Invoice" button on the single Order edit screen
 * – shows in two places:
 *   1) A side metabox
 *   2) Under the Order data header
 */

// 1) Side metabox button
add_action('add_meta_boxes', function () {
    add_meta_box(
        'ms_invoice_download_box',
        __('WMSP Invoice', 'woocommerce-multiple-selection'),
        function () {
            if ( ! current_user_can('manage_woocommerce') ) {
                echo '<p>'.esc_html__('You do not have permission.', 'woocommerce-multiple-selection').'</p>';
                return;
            }
            global $post;
            if ( ! $post ) return;

            $order_id = (int) $post->ID;
            $url = wp_nonce_url(
                add_query_arg(
                    array(
                        'action'   => 'ms_print_invoice',
                        'order_id' => $order_id,
                    ),
                    admin_url('admin-post.php')
                ),
                'ms_print_invoice',
                'ms_print_invoice_nonce'
            );

            echo '<a href="'.esc_url($url).'" target="_blank" class="button button-primary button-large" style="width:100%;text-align:center;">'
                   . esc_html__('Download Invoice', 'woocommerce-multiple-selection') .
                 '</a>';
            echo '<p class="description" style="margin-top:8px;">'
                   . esc_html__('Opens a printable invoice. Use your browser’s “Save as PDF”.', 'woocommerce-multiple-selection')
                 . '</p>';
        },
        'shop_order',
        'side',
        'high'
    );
});

// 2) Inline button under the order header (nice, visible)
// add_action('woocommerce_admin_order_data_after_order_details', function ( $order ) {
//     if ( ! $order || ! current_user_can('manage_woocommerce') ) return;

//     $url = wp_nonce_url(
//         add_query_arg(
//             array(
//                 'action'   => 'ms_print_invoice',
//                 'order_id' => $order->get_id(),
//             ),
//             admin_url('admin-post.php')
//         ),
//         'ms_print_invoice',
//         'ms_print_invoice_nonce'
//     );

//     echo '<p style="margin:10px 0 0;">
//             <a href="'.esc_url($url).'" target="_blank" class="button button-primary">'
//               . esc_html__('Download Invoice', 'woocommerce-multiple-selection') .
//             '</a>
//           </p>';
// }, 10, 1);
/**
 * Inline "Download Invoice" buttons on the Edit Order screen
 * - top-right of the header area
 * - under the Shipping address column
 */
function ms_invoice_btn_url( $order_id ) {
    return wp_nonce_url(
        add_query_arg(
            array( 'action' => 'ms_print_invoice', 'order_id' => (int) $order_id ),
            admin_url( 'admin-post.php' )
        ),
        'ms_print_invoice',
        'ms_print_invoice_nonce'
    );
}

/**
 * 1) TOP-RIGHT header button (uses absolute positioning inside Woo's order data container)
 */
// add_action( 'woocommerce_admin_order_data_after_order_details', function( $order ) {
//     if ( ! $order || ! current_user_can('manage_woocommerce') ) return;

//     $url = ms_invoice_btn_url( $order->get_id() );

//     echo '<div class="ms-invoice-top-btn-wrap">
//             <a href="'.esc_url($url).'" target="_blank" class="button button-primary ms-invoice-top-btn">'
//                 . esc_html__('Download Invoice', 'woocommerce-multiple-selection') .
//             '</a>
//           </div>';

//     // Scoped CSS: position the button where you drew the red box
//     echo '<style>
//         /* ensure we can absolutely position inside this container */
//         .woocommerce .order_data_column_container { position: relative; }
//         .ms-invoice-top-btn-wrap { position: absolute; right: 10px; top: -46px; z-index: 5; }
//         .ms-invoice-top-btn { line-height: 28px; height: 30px; padding: 0 12px; }
//         @media (max-width: 1100px){
//           .ms-invoice-top-btn-wrap { position: static; margin: 8px 0 0; }
//         }
//     </style>';
// }, 5 ); // priority 5 so it renders early and sits above the grid

/**
 * 2) Button under the Shipping column (bottom-right)
 */
add_action( 'woocommerce_admin_order_data_after_shipping_address', function( $order ) {
    if ( ! $order || ! current_user_can('manage_woocommerce') ) return;

    $url = ms_invoice_btn_url( $order->get_id() );

    echo '<p class="ms-invoice-under-ship" style="margin-top:12px; text-align:right;">
            <a href="'.esc_url($url).'" target="_blank" class="button">'
                . esc_html__('Download Invoice', 'woocommerce-multiple-selection') .
            '</a>
          </p>';
} );
