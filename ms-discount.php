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
		// By Box may post hold qty directly
		foreach ( [ 'hold_qty', 'mspt_hold_qty', 'bybox_qty' ] as $k ) {
			if ( isset( $_POST[ $k ] ) && is_numeric( $_POST[ $k ] ) ) {
				$hold_qty = max( 1, (int) $_POST[ $k ] );
				break;
			}
		}
	}

	$hold_sum = $pieces * $hold_qty;

	$cart_item_data['mspt_pieces']      = $pieces;
	$cart_item_data['mspt_hold_qty']    = $hold_qty;
	$cart_item_data['mspt_hold_sum']    = $hold_sum;          // used by promo logic
	$cart_item_data['flavor_hold_qtys'] = array_fill( 0, $pieces, $hold_qty ); // legacy/compat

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
	const PARENT_MENU_SLUG = 'wmsp-type'; // parent menu slug
	const OPT_KEY   = 'mspt_bxgy_settings';
	const META_FREE = '_mspt_bxgy_free_item';

	private $running = false;

	public function __construct() {
		// Admin UI
		add_action( 'admin_menu', [ $this, 'add_submenu_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );

		// Cart events (sync BEFORE totals so it works right away)
		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'sync_promotions' ], 50 );
		add_action( 'woocommerce_add_to_cart',              [ $this, 'sync_promotions' ], 20, 0 );
		add_action( 'woocommerce_after_cart_item_quantity_update', [ $this, 'sync_promotions' ], 20, 0 );
		add_action( 'woocommerce_cart_updated',             [ $this, 'sync_promotions' ], 20 );
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'sync_promotions' ], 1 );

		// Free lines are zero-priced
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'zero_price_for_free_items' ], 20 );

		// % / Fixed discounts belong here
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
				<b>Threshold counts:</b> total across cart of (sum of a line’s hold units) × (that line’s cart qty).<br>
				Examples: 1pc×3 → 3 units; 3pc×1 → 3 units; combined → 6 units.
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
		<select name="<?php echo esc_attr( self::OPT_KEY ); ?>[discount_type]">
			<option value="free_product" <?php selected( $o['discount_type'], 'free_product' ); ?>>Free product</option>
			<option value="percentage"   <?php selected( $o['discount_type'], 'percentage' ); ?>>Percentage</option>
			<option value="fixed"        <?php selected( $o['discount_type'], 'fixed' ); ?>>Fixed amount</option>
		</select>
	<?php }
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

	// Central trigger (runs before totals)
	public function sync_promotions() {
		if ( $this->running || is_admin() ) return;
		$cart = WC()->cart;
		if ( ! $cart ) return;

		$this->running = true;

		// keep the free flag on session restore
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( isset( $item[ self::META_FREE ] ) && $item[ self::META_FREE ] ) {
				$cart->cart_contents[ $key ][ self::META_FREE ] = 1;
			}
		}

		$this->apply_free_items( $cart );

		$this->running = false;
	}

	/**
	 * Sum hold units on a cart line.
	 * Priority:
	 *   1) mspt_hold_sum (pieces × hold_qty) – written by PART 1
	 *   2) flavor_hold_qtys[] sum
	 *   3) count "Flavor" meta keys (First/Second/Third Flavor…)
	 *   4) parse "Quantity: 3pc" (pieces=3, hold_qty=1) or "By Box(5)" (pieces=1, hold=5)
	 *   5) product meta fallbacks
	 */
	private function sum_line_hold_qty( array $item ): int {
		// 1) Preferred
		if ( isset( $item['mspt_hold_sum'] ) && (int) $item['mspt_hold_sum'] > 0 ) {
			return (int) $item['mspt_hold_sum'];
		}

		// 2) Sum array of per-flavor hold_qtys
		if ( isset( $item['flavor_hold_qtys'] ) && is_array( $item['flavor_hold_qtys'] ) ) {
			$total = 0;
			foreach ( $item['flavor_hold_qtys'] as $hq ) { $total += (int) $hq; }
			if ( $total > 0 ) return $total;
		}

		// 3) Count flavor labels on the line
		$pieces_from_flavors = 0;
		foreach ( $item as $k => $v ) {
			if ( is_string( $k ) && preg_match( '/\b(flavor)\b/i', $k ) && ! empty( $v ) ) {
				$pieces_from_flavors++;
			}
		}
		if ( $pieces_from_flavors > 0 ) {
			return $pieces_from_flavors * 1; // each flavor = 1 unit unless By Box is indicated
		}

		// 4) Parse "Quantity" label
		$qty_label = '';
		foreach ( [ 'Quantity', 'quantity_label', 'qty_label', 'Qty Label', 'Qty' ] as $lk ) {
			if ( isset( $item[ $lk ] ) && is_string( $item[ $lk ] ) ) {
				$qty_label = $item[ $lk ];
				break;
			}
		}
		if ( $qty_label !== '' ) {
			// e.g., "3pc"
			if ( preg_match( '/(\d+)\s*pc/i', $qty_label, $m ) ) {
				return max( 1, (int) $m[1] ); // 3pc => 3 units
			}
			// e.g., "By Box(5)"
			if ( preg_match( '/by\s*box\s*\(?\s*(\d+)\s*\)?/i', $qty_label, $m ) ) {
				return max( 1, (int) $m[1] ); // treat as 1 flavor with hold=5 => 5 units
			}
		}

		// 5) Product meta fallback
		if ( isset( $item['data'] ) && is_a( $item['data'], 'WC_Product' ) ) {
			foreach ( [ '_hold_qty', 'hold_qty', '_variant_qty', '_pack_qty' ] as $mk ) {
				$v = $item['data']->get_meta( $mk, true );
				if ( $v !== '' && (int) $v > 0 ) return (int) $v;
			}
		}

		return 1; // safe default
	}

	// Compute effective units & subtotal across cart
	private function eligible_qty_and_subtotal( WC_Cart $cart, array $opts ): array {
		$total_qty = 0; $subtotal = 0.0;

		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::META_FREE ] ) ) continue;

			// Optional category filter
			if ( ! empty( $opts['categories'] ) && isset( $item['data'] ) && is_a( $item['data'], 'WC_Product' ) ) {
				$terms = wp_get_post_terms( $item['data']->get_id(), 'product_cat', [ 'fields' => 'ids' ] );
				if ( empty( array_intersect( $opts['categories'], $terms ) ) ) {
					continue;
				}
			}

			$line_units = $this->sum_line_hold_qty( $item );
			$cart_qty   = (int) $item['quantity'];

			$total_qty += max( 0, $line_units * $cart_qty );
			$subtotal  += (float) $item['line_subtotal'];
		}

		return [ $total_qty, $subtotal ];
	}

	private function multiples( int $qty, int $threshold ): int {
		return (int) floor( $qty / max( 1, $threshold ) );
	}

	private function parse_free_ids( array $opts ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', array_map( 'trim', explode( ',', (string) ( $opts['free_products'] ?? '' ) ) ) ) ) ) );
	}
	private function pick_free_pid( array $candidates ): ?int {
		foreach ( $candidates as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p && $p->is_purchasable() && $p->is_in_stock() ) return (int) $pid;
		}
		return null;
	}

	private function apply_free_items( WC_Cart $cart ) {
		$opts = $this->get_settings();
		if ( $opts['discount_type'] !== 'free_product' || $opts['auto_add_free'] !== 'yes' ) return;

		list( $eligible_qty ) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$need = $this->multiples( (int) $eligible_qty, (int) $opts['qty_threshold'] );

		$candidate_ids = $this->parse_free_ids( $opts );
		if ( empty( $candidate_ids ) ) return;
		$pid = $this->pick_free_pid( $candidate_ids );
		if ( ! $pid ) return;

		$current = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::META_FREE ] ) ) $current += (int) $item['quantity'];
		}

		if ( $need > $current ) {
			for ( $i = 0; $i < ( $need - $current ); $i++ ) {
				$key = $cart->add_to_cart( $pid, 1, 0, [], [ self::META_FREE => 1 ] );
				if ( $key ) $cart->cart_contents[ $key ][ self::META_FREE ] = 1;
			}
		} elseif ( $need < $current ) {
			$to_remove = $current - $need;
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( $to_remove <= 0 ) break;
				if ( ! empty( $item[ self::META_FREE ] ) ) {
					if ( $item['quantity'] > $to_remove ) {
						$cart->set_quantity( $key, $item['quantity'] - $to_remove, false );
						$to_remove = 0;
					} else {
						$to_remove -= (int) $item['quantity'];
						$cart->remove_cart_item( $key );
					}
				}
			}
		}
	}

	public function zero_price_for_free_items( WC_Cart $cart ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item[ self::META_FREE ] ) && isset( $item['data'] ) ) {
				$item['data']->set_price( 0 );
			}
		}
	}

	public function apply_percentage_or_fixed( WC_Cart $cart ) {
		$opts = $this->get_settings();
		if ( $opts['discount_type'] === 'free_product' ) return;

		list( $qty, $subtotal ) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$multiples = $this->multiples( (int) $qty, (int) $opts['qty_threshold'] );
		if ( $multiples < 1 ) return;

		// Clear any previous "Promotion" fee to avoid stacking on refresh
		foreach ( $cart->get_fees() as $idx => $fee ) {
			if ( isset( $fee->name ) && strpos( $fee->name, 'Promotion' ) !== false ) {
				unset( $cart->fees_api()->fees[ $idx ] );
			}
		}

		if ( $opts['discount_type'] === 'percentage' && $opts['percentage_value'] !== '' && $subtotal > 0 ) {
			$rate     = max( 0.0, (float) $opts['percentage_value'] );
			$discount = ( $rate / 100.0 ) * $subtotal * $multiples;
			if ( $discount > 0 ) $cart->add_fee( sprintf( 'Promotion (%s%% × %dx)', $rate, $multiples ), -1 * $discount, false );
		}

		if ( $opts['discount_type'] === 'fixed' && $opts['fixed_value'] !== '' ) {
			$amt = max( 0.0, (float) $opts['fixed_value'] ) * $multiples;
			if ( $amt > 0 ) $cart->add_fee( sprintf( 'Promotion (fixed × %dx)', $multiples ), -1 * $amt, false );
		}
	}
}

new MSPT_BXGY();
endif;
