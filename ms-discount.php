<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * --- PART 1 ---
 * Inject mspt_hold_sum into cart (from your _custom_quantity_data)
 */
add_filter( 'woocommerce_add_cart_item_data', function( $cart_item_data, $product_id, $variation_id ) {
	$rows = get_post_meta( $product_id, '_custom_quantity_data', true );
	$rows = is_array( $rows ) ? $rows : [];

	$selected_row = null;

	// Identify the selected quantity row
	if ( isset( $_POST['ms_qty_index'] ) && $_POST['ms_qty_index'] !== '' ) {
		$i = (int) wp_unslash( $_POST['ms_qty_index'] );
		if ( isset( $rows[ $i ] ) ) {
			$selected_row = $rows[ $i ];
		}
	} elseif ( isset( $_POST['ms_qty_title'] ) ) {
		$title = sanitize_text_field( wp_unslash( $_POST['ms_qty_title'] ) );
		foreach ( $rows as $r ) {
			if ( isset( $r['title'] ) && strcasecmp( (string) $r['title'], $title ) === 0 ) {
				$selected_row = $r;
				break;
			}
		}
	}

	$pieces   = 1;
	$hold_qty = 1;

	if ( $selected_row ) {
		$pieces   = max( 1, (int) ( $selected_row['pieces']    ?? 1 ) );
		$hold_qty = max( 1, (int) ( $selected_row['hold_qty']  ?? 1 ) );
	} else {
		// Fallback: detect number of selected flavors
		foreach ( [ 'wmsp_flavors', 'flavors', 'selected_flavors' ] as $k ) {
			if ( isset( $_POST[ $k ] ) && is_array( $_POST[ $k ] ) ) {
				$pieces = max( 1, count( array_filter( $_POST[ $k ] ) ) );
				break;
			}
		}
		foreach ( [ 'hold_qty', 'mspt_hold_qty', 'bybox_qty' ] as $k ) {
			if ( isset( $_POST[ $k ] ) && is_numeric( $_POST[ $k ] ) ) {
				$hold_qty = max( 1, (int) $_POST[ $k ] );
				break;
			}
		}
	}

	$hold_sum = $pieces * $hold_qty;

	$cart_item_data['mspt_pieces']     = $pieces;
	$cart_item_data['mspt_hold_qty']   = $hold_qty;
	$cart_item_data['mspt_hold_sum']   = $hold_sum;
	$cart_item_data['flavor_hold_qtys'] = array_fill( 0, $pieces, $hold_qty );

	return $cart_item_data;
}, 10, 3 );

// Restore meta from session
add_filter( 'woocommerce_get_cart_item_from_session', function( $item, $values ) {
	foreach ( [ 'mspt_pieces', 'mspt_hold_qty', 'mspt_hold_sum', 'flavor_hold_qtys' ] as $k ) {
		if ( isset( $values[ $k ] ) ) {
			$item[ $k ] = $values[ $k ];
		}
	}
	return $item;
}, 10, 2 );

/**
 * --- PART 2 ---
 * Buy X Get Y Promotion Logic
 */
if ( ! class_exists( 'MSPT_BXGY' ) ) :

class MSPT_BXGY {
	const PARENT_MENU_SLUG = 'wmsp-type';
	const OPT_KEY   = 'mspt_bxgy_settings';
	const META_FREE = '_mspt_bxgy_free_item';
	private $running = false;

	public function __construct() {
		// Admin UI
		add_action( 'admin_menu', [ $this, 'add_submenu_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );

		// Cart events
		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'sync_promotions' ], 50 );
		add_action( 'woocommerce_add_to_cart',              [ $this, 'sync_promotions' ], 20, 0 );
		add_action( 'woocommerce_after_cart_item_quantity_update', [ $this, 'sync_promotions' ], 20, 0 );
		add_action( 'woocommerce_cart_updated',             [ $this, 'sync_promotions' ], 20 );
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'sync_promotions' ], 1 );
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'zero_price_for_free_items' ], 20 );
		add_action( 'woocommerce_cart_calculate_fees',      [ $this, 'apply_percentage_or_fixed' ], 20 );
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
		add_settings_section( 'mspt_bxgy_main', 'Promotion Rule', '__return_false', 'mspt-bxgy' );

		add_settings_field( 'qty_threshold',    'Quantity threshold (X)', [ $this, 'field_qty_threshold' ],    'mspt-bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'categories',       'Eligible Categories',    [ $this, 'field_categories' ],       'mspt-bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'discount_type',    'Discount Type',          [ $this, 'field_discount_type' ],    'mspt-bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'percentage_value', 'Percentage (%)',         [ $this, 'field_percentage_value' ], 'mspt-bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'fixed_value',      'Fixed amount',           [ $this, 'field_fixed_value' ],      'mspt-bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'free_products',    'Free product IDs',       [ $this, 'field_free_products' ],    'mspt-bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'auto_add_free',    'Auto-add free item',     [ $this, 'field_auto_add_free' ],    'mspt-bxgy', 'mspt_bxgy_main' );
	}

	private function get_settings() {
		$defaults = [
			'qty_threshold'    => 5,
			'categories'       => [],
			'discount_type'    => 'free_product',
			'percentage_value' => '',
			'fixed_value'      => '',
			'free_products'    => '',
			'auto_add_free'    => 'yes',
		];
		$opts = wp_parse_args( get_option( self::OPT_KEY, [] ), $defaults );
		$opts['qty_threshold'] = max( 1, (int) $opts['qty_threshold'] );
		return $opts;
	}

	public function render_settings_page() { ?>
		<div class="wrap">
			<h1>Buy X Get Y</h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'mspt_bxgy_group' ); do_settings_sections( 'mspt-bxgy' ); submit_button(); ?>
			</form>
			<p><b>Threshold logic:</b> Sum of all (hold_qty × cart_qty) across the entire cart.</p>
		</div>
	<?php }

	/* ---- Field Outputs ---- */
	public function field_qty_threshold() {
		$o = $this->get_settings();
		printf('<input type="number" min="1" name="%s[qty_threshold]" value="%d" class="small-text"/>', esc_attr(self::OPT_KEY), (int)$o['qty_threshold']);
	}
	public function field_categories() {
		$o = $this->get_settings();
		$terms = get_terms([ 'taxonomy'=>'product_cat', 'hide_empty'=>false ]);
		echo '<select name="'.esc_attr(self::OPT_KEY).'[categories][]" multiple style="min-width:280px;height:200px;">';
		foreach($terms as $t){
			printf('<option value="%d" %s>%s</option>', (int)$t->term_id, in_array((int)$t->term_id,$o['categories']??[],true)?'selected':'', esc_html($t->name));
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
		printf('<input type="number" step="0.01" min="0" name="%s[percentage_value]" value="%s" class="small-text"/> %%', esc_attr(self::OPT_KEY), esc_attr($o['percentage_value']));
	}
	public function field_fixed_value() {
		$o = $this->get_settings();
		printf('<input type="number" step="0.01" min="0" name="%s[fixed_value]" value="%s" class="small-text"/>', esc_attr(self::OPT_KEY), esc_attr($o['fixed_value']));
	}
	public function field_free_products() {
		$o = $this->get_settings();
		printf('<input type="text" style="min-width:320px" name="%s[free_products]" value="%s" placeholder="e.g., 123,456"/>', esc_attr(self::OPT_KEY), esc_attr($o['free_products']));
	}
	public function field_auto_add_free() {
		$o = $this->get_settings();
		printf('<label><input type="checkbox" name="%s[auto_add_free]" value="yes" %s/> Auto-add/remove free items</label>', esc_attr(self::OPT_KEY), checked($o['auto_add_free'],'yes',false));
	}

	/* ---- Core Logic ---- */
	public function sync_promotions() {
		if ( $this->running || is_admin() ) return;
		$cart = WC()->cart; if ( ! $cart ) return;
		$this->running = true;

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( isset( $item[self::META_FREE] ) && $item[self::META_FREE] ) {
				$cart->cart_contents[$key][self::META_FREE] = 1;
			}
		}
		$this->apply_free_items( $cart );
		$this->running = false;
	}

	private function sum_line_hold_qty( array $item ): int {
		if ( isset( $item['mspt_hold_sum'] ) && (int)$item['mspt_hold_sum'] > 0 ) {
			return (int)$item['mspt_hold_sum'];
		}
		// Fallback: calculate based on pieces and hold_qty
		if ( isset( $item['mspt_pieces'] ) && isset( $item['mspt_hold_qty'] ) ) {
			return (int)$item['mspt_pieces'] * (int)$item['mspt_hold_qty'];
		}
		return 1;
	}

	private function eligible_qty_and_subtotal( WC_Cart $cart, array $opts ): array {
		$total_qty = 0; $subtotal = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[self::META_FREE] ) ) continue;
			$cart_qty = (int)$item['quantity'];
			$line_hold = $this->sum_line_hold_qty( $item );
			$total_qty += ( $line_hold * $cart_qty );
			$subtotal  += (float) $item['line_subtotal'];
		}
		return [ $total_qty, $subtotal ];
	}

	private function multiples( int $qty, int $threshold ): int {
		return (int) floor( $qty / max(1, $threshold) );
	}

	private function parse_free_ids( $opts ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $opts['free_products'] ?? '' ) ) ) ));
	}
	private function pick_free_pid( array $ids ): ?int {
		foreach ( $ids as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p && $p->is_purchasable() && $p->is_in_stock() ) return $pid;
		}
		return null;
	}

	private function apply_free_items( WC_Cart $cart ) {
		$opts = $this->get_settings();
		if ( $opts['discount_type'] !== 'free_product' || $opts['auto_add_free'] !== 'yes' ) return;

		list($qty) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$need = $this->multiples( $qty, (int)$opts['qty_threshold'] );
		$ids = $this->parse_free_ids( $opts );
		if ( empty( $ids ) ) return;
		$pid = $this->pick_free_pid( $ids ); if ( ! $pid ) return;

		$current = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[self::META_FREE] ) ) $current += (int)$item['quantity'];
		}

		if ( $need > $current ) {
			for ( $i=0; $i<($need-$current); $i++ ) {
				$key = $cart->add_to_cart( $pid, 1, 0, [], [ self::META_FREE => 1 ] );
				if ( $key ) $cart->cart_contents[$key][self::META_FREE] = 1;
			}
		} elseif ( $need < $current ) {
			$remove = $current - $need;
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( $remove <= 0 ) break;
				if ( ! empty( $item[self::META_FREE] ) ) {
					if ( $item['quantity'] > $remove ) {
						$cart->set_quantity( $key, $item['quantity'] - $remove, false );
						$remove = 0;
					} else {
						$remove -= (int)$item['quantity'];
						$cart->remove_cart_item( $key );
					}
				}
			}
		}
	}

	public function zero_price_for_free_items( WC_Cart $cart ) {
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[self::META_FREE] ) && isset( $item['data'] ) ) {
				$item['data']->set_price( 0 );
			}
		}
	}

	public function apply_percentage_or_fixed( WC_Cart $cart ) {
		$opts = $this->get_settings();
		if ( $opts['discount_type'] === 'free_product' ) return;

		list($qty, $subtotal) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$multiples = $this->multiples( $qty, (int)$opts['qty_threshold'] );
		if ( $multiples < 1 ) return;

		if ( $opts['discount_type'] === 'percentage' && $opts['percentage_value'] ) {
			$rate = (float)$opts['percentage_value'];
			$discount = ( $rate / 100 ) * $subtotal * $multiples;
			$cart->add_fee( sprintf( 'Promotion (%s%%)', $rate ), -$discount, false );
		}
		if ( $opts['discount_type'] === 'fixed' && $opts['fixed_value'] ) {
			$amt = (float)$opts['fixed_value'] * $multiples;
			$cart->add_fee( 'Promotion (Fixed)', -$amt, false );
		}
	}
}

new MSPT_BXGY();

endif;