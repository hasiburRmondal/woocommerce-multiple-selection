<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'MSPT_BXGY' ) ) :

class MSPT_BXGY {
	const PARENT_MENU_SLUG = 'wmsp-type'; // ← CHANGE ME
	const OPT_KEY   = 'mspt_bxgy_settings';
	const META_FREE = '_mspt_bxgy_free_item';

	private $running = false; // re-entrancy guard

	public function __construct() {
		// Admin UI
		add_action( 'admin_menu', [ $this, 'add_submenu_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );

		// Cart lifecycle / recalculation triggers
		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'on_cart_ready' ], 50 );
		add_action( 'woocommerce_after_calculate_totals',   [ $this, 'on_cart_ready' ], 20 );
		add_action( 'woocommerce_cart_updated',             [ $this, 'on_cart_ready' ], 20 );
		add_action( 'woocommerce_after_cart_item_quantity_update', [ $this, 'on_cart_ready' ], 20, 0 );
		add_action( 'woocommerce_add_to_cart',              [ $this, 'on_cart_ready' ], 20, 0 );

		// Price for free lines
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'zero_price_for_free_items' ], 20 );
	}

	/* ---------------- Admin ---------------- */
	public function add_submenu_page() {
		add_submenu_page(
			self::PARENT_MENU_SLUG,
			'Buy X Get Y',
			'Buy X Get Y',
			'manage_options',
			'mspt-bxgy',
			[ $this, 'render_settings_page' ]
		);
	}

	public function register_settings() {
		register_setting( 'mspt_bxgy_group', self::OPT_KEY );

		add_settings_section( 'mspt_bxgy_main', 'Promotion Rule', '__return_false', 'mspt_bxgy' );
		add_settings_field( 'qty_threshold',    'Quantity threshold (X)', [ $this, 'field_qty_threshold' ],    'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'categories',       'Eligible Categories',    [ $this, 'field_categories' ],       'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'discount_type',    'Discount Type',          [ $this, 'field_discount_type' ],    'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'percentage_value', 'Percentage (%)',         [ $this, 'field_percentage_value' ], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'fixed_value',      'Fixed amount',           [ $this, 'field_fixed_value' ],      'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'free_products',    'Free product IDs',       [ $this, 'field_free_products' ],    'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'auto_add_free',    'Auto-add free item',     [ $this, 'field_auto_add_free' ],    'mspt_bxgy', 'mspt_bxgy_main' );
	}

	private function get_settings() {
		$defaults = [
			'qty_threshold'    => 5,
			'categories'       => [],
			'discount_type'    => 'free_product', // free_product | percentage | fixed
			'percentage_value' => '',
			'fixed_value'      => '',
			'free_products'    => '',
			'auto_add_free'    => 'yes',
		];
		$opts = wp_parse_args( get_option( self::OPT_KEY, [] ), $defaults );
		$opts['qty_threshold']    = max( 1, (int) $opts['qty_threshold'] );
		$opts['categories']       = is_array( $opts['categories'] ) ? array_map( 'intval', $opts['categories'] ) : [];
		$opts['discount_type']    = in_array( $opts['discount_type'], [ 'free_product','percentage','fixed' ], true ) ? $opts['discount_type'] : 'free_product';
		$opts['percentage_value'] = $opts['percentage_value'] === '' ? '' : (float) $opts['percentage_value'];
		$opts['fixed_value']      = $opts['fixed_value'] === '' ? '' : (float) $opts['fixed_value'];
		$opts['free_products']    = trim( (string) $opts['free_products'] );
		$opts['auto_add_free']    = $opts['auto_add_free'] === 'yes' ? 'yes' : 'no';
		return $opts;
	}

	public function render_settings_page() { ?>
		<div class="wrap">
			<h1>Buy X Get Y</h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'mspt_bxgy_group' ); do_settings_sections( 'mspt_bxgy' ); submit_button(); ?>
			</form>
			<p style="opacity:.8;margin-top:8px;">
				<b>Threshold counts:</b> (sum of selected flavors’ <code>hold_qty</code> on the line) × (cart line qty).<br>
				Examples: 3pc ⇒ three flavors (1+1+1)=3; By Box ⇒ one flavor (e.g., 5).
			</p>
		</div>
	<?php }

	/* -------- Settings fields -------- */
	public function field_qty_threshold() {
		$o = $this->get_settings();
		printf('<input type="number" min="1" name="%s[qty_threshold]" value="%d" class="small-text"/>', esc_attr(self::OPT_KEY), (int)$o['qty_threshold']);
	}
	public function field_categories() {
		$o = $this->get_settings();
		$terms = get_terms([ 'taxonomy'=>'product_cat', 'hide_empty'=>false ]);
		echo '<select name="'.esc_attr(self::OPT_KEY).'[categories][]" multiple style="min-width:280px;height:200px;">';
		foreach($terms as $t){
			printf('<option value="%d" %s>%s</option>', (int)$t->term_id, in_array((int)$t->term_id,$o['categories'],true)?'selected':'', esc_html($t->name));
		}
		echo '</select>';
	}
	public function field_discount_type() {
		$o = $this->get_settings(); ?>
		<select name="<?php echo esc_attr(self::OPT_KEY); ?>[discount_type]">
			<option value="free_product" <?php selected($o['discount_type'],'free_product'); ?>>Free product</option>
			<option value="percentage"   <?php selected($o['discount_type'],'percentage'); ?>>Percentage</option>
			<option value="fixed"        <?php selected($o['discount_type'],'fixed'); ?>>Fixed amount</option>
		</select><?php
	}
	public function field_percentage_value() {
		$o = $this->get_settings();
		printf('<input type="number" step="0.01" min="0" name="%s[percentage_value]" value="%s" class="small-text"/> %% (per multiple)', esc_attr(self::OPT_KEY), $o['percentage_value']===''?'':esc_attr($o['percentage_value']));
	}
	public function field_fixed_value() {
		$o = $this->get_settings();
		printf('<input type="number" step="0.01" min="0" name="%s[fixed_value]" value="%s" class="small-text"/> (per multiple)', esc_attr(self::OPT_KEY), $o['fixed_value']===''?'':esc_attr($o['fixed_value']));
	}
	public function field_free_products() {
		$o = $this->get_settings();
		printf('<input type="text" style="min-width:320px" name="%s[free_products]" value="%s" placeholder="e.g., 123,456"/> <small>First valid ID is used; scales with multiples.</small>', esc_attr(self::OPT_KEY), esc_attr($o['free_products']));
	}
	public function field_auto_add_free() {
		$o = $this->get_settings();
		printf('<label><input type="checkbox" name="%s[auto_add_free]" value="yes" %s/> Auto-add/remove free items</label>', esc_attr(self::OPT_KEY), checked($o['auto_add_free'],'yes',false));
	}

	/* ------------- Core ------------- */

	// Central trigger that (re)applies the rule
	public function on_cart_ready() {
		if ( $this->running || is_admin() ) return;
		$cart = WC()->cart;
		if ( ! $cart ) return;

		$this->running = true;

		// Keep free-line flag intact after session restore
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( isset( $item[self::META_FREE] ) && $item[self::META_FREE] ) {
				$cart->cart_contents[$key][self::META_FREE] = 1;
			}
		}

		$this->apply_free_items( $cart );      // add/remove free products
		$this->apply_percentage_or_fixed( $cart ); // add %/fixed fee line if configured

		$this->running = false;
	}

	// Sum the hold_qty for the selected variant/flavors on one cart line
	private function sum_line_hold_qty( array $item ): int {
		// Preferred: array of per-flavor hold qtys
		if ( isset($item['flavor_hold_qtys']) && is_array($item['flavor_hold_qtys']) ) {
			$total = 0; foreach ($item['flavor_hold_qtys'] as $hq) { $total += (int)$hq; }
			if ( $total > 0 ) return $total;
		}

		// Single hold_qty on the item
		$direct_keys = [ 'hold_qty','mspt_hold_qty','variant_qty','pack_qty','bybox_qty' ];
		foreach ( $direct_keys as $k ) {
			if ( isset($item[$k]) && (int)$item[$k] > 0 ) return (int)$item[$k];
		}

		// Fallback: parse a "Quantity: 3pc" label stored on the item
		$label_keys = [ 'Quantity','quantity_label','qty_label','Qty Label','Qty' ];
		foreach ( $label_keys as $lk ) {
			if ( isset($item[$lk]) && is_string($item[$lk]) && preg_match('/(\d+)\s*pc/i', $item[$lk], $m) ) {
				return max(1,(int)$m[1]);
			}
		}

		// Product meta fallback
		if ( isset($item['data']) && is_a($item['data'],'WC_Product') ) {
			$meta_keys = [ '_hold_qty','hold_qty','_variant_qty','_pack_qty' ];
			foreach ( $meta_keys as $mk ) {
				$v = $item['data']->get_meta($mk,true);
				if ( $v !== '' && (int)$v > 0 ) return (int)$v;
			}
		}

		return 1;
	}

	// Compute effective units & subtotal across cart
	private function eligible_qty_and_subtotal( WC_Cart $cart, array $opts ): array {
		$qty = 0; $subtotal = 0.0;

		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty($item[self::META_FREE]) ) continue;

			$product = isset($item['data']) ? $item['data'] : null;
			if ( ! $product ) continue;
			if ( ! $this->in_selected_cats( $product, $opts ) ) continue;

			$line_units = $this->sum_line_hold_qty( $item );
			$cart_qty   = (int) $item['quantity'];

			$qty      += max(0, $line_units * $cart_qty);
			$subtotal += (float) $item['line_subtotal']; // pre-discount
		}

		return [ $qty, $subtotal ];
	}

	private function in_selected_cats( WC_Product $product, array $opts ): bool {
		if ( empty($opts['categories']) ) return true;
		$ids = wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'ids' ] );
		return (bool) array_intersect( $opts['categories'], $ids );
	}

	private function multiples( int $qty, int $threshold ): int {
		return (int) floor( $qty / max(1,$threshold) );
	}

	private function parse_free_ids( array $opts ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', array_map( 'trim', explode( ',', (string) $opts['free_products'] ) ) ) ) ) );
	}
	private function pick_free_pid( array $candidates ): ?int {
		foreach ( $candidates as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p && $p->is_purchasable() && $p->is_in_stock() ) return (int)$pid;
		}
		return null;
	}

	/* ---------- Free product mode ---------- */
	private function apply_free_items( WC_Cart $cart ) {
		$opts = $this->get_settings();
		if ( $opts['discount_type'] !== 'free_product' || $opts['auto_add_free'] !== 'yes' ) return;

		list($eligible_qty) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$need = $this->multiples( (int)$eligible_qty, (int)$opts['qty_threshold'] );

		$candidate_ids = $this->parse_free_ids( $opts );
		if ( empty($candidate_ids) ) return;

		$pid = $this->pick_free_pid( $candidate_ids );
		if ( ! $pid ) return;

		$current = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[self::META_FREE] ) ) $current += (int)$item['quantity'];
		}

		if ( $need > $current ) {
			for ( $i = 0; $i < ($need - $current); $i++ ) {
				$key = $cart->add_to_cart( $pid, 1, 0, [], [ self::META_FREE => 1 ] );
				if ( $key ) $cart->cart_contents[$key][self::META_FREE] = 1;
			}
		} elseif ( $need < $current ) {
			$to_remove = $current - $need;
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( $to_remove <= 0 ) break;
				if ( ! empty( $item[self::META_FREE] ) ) {
					if ( $item['quantity'] > $to_remove ) {
						$cart->set_quantity( $key, $item['quantity'] - $to_remove, false );
						$to_remove = 0;
					} else {
						$to_remove -= (int)$item['quantity'];
						$cart->remove_cart_item( $key );
					}
				}
			}
		}
	}

	// Always zero price for free items
	public function zero_price_for_free_items( WC_Cart $cart ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item[self::META_FREE] ) && isset($item['data']) ) {
				$item['data']->set_price( 0 );
			}
		}
	}

	/* -------- % / Fixed discount modes -------- */
	public function apply_percentage_or_fixed( WC_Cart $cart ) {
		$opts = $this->get_settings();
		if ( $opts['discount_type'] === 'free_product' ) return;

		list($qty, $subtotal) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$multiples = $this->multiples( (int)$qty, (int)$opts['qty_threshold'] );
		if ( $multiples < 1 ) return;

		// Remove any previous promo fee to avoid stacking
		foreach ( $cart->get_fees() as $idx => $fee ) {
			if ( isset($fee->name) && strpos($fee->name, 'Promotion') !== false ) {
				unset($cart->fees_api()->fees[$idx]);
			}
		}

		if ( $opts['discount_type'] === 'percentage' && $opts['percentage_value'] !== '' && $subtotal > 0 ) {
			$rate     = max( 0.0, (float)$opts['percentage_value'] );
			$discount = ( $rate / 100.0 ) * $subtotal * $multiples;
			if ( $discount > 0 ) $cart->add_fee( sprintf('Promotion (%s%% × %dx)',$rate,$multiples), -1 * $discount, false );
		}

		if ( $opts['discount_type'] === 'fixed' && $opts['fixed_value'] !== '' ) {
			$amt = max( 0.0, (float)$opts['fixed_value'] ) * $multiples;
			if ( $amt > 0 ) $cart->add_fee( sprintf('Promotion (fixed × %dx)',$multiples), -1 * $amt, false );
		}
	}
}

new MSPT_BXGY();

endif;
