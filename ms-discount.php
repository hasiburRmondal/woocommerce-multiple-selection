<?php
/**
 * ===============================
 * Buy X Get Y – Submenu + Logic
 * ===============================
 * Drop this code into your existing parent plugin file.
 * 1) Set PARENT_MENU_SLUG to your plugin's top-level menu slug.
 * 2) Visit: Your Plugin → Buy X Get Y
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MSPT_BXGY' ) ) :

class MSPT_BXGY {
	// CHANGE THIS to your plugin's top-level menu slug from add_menu_page(...)
	const PARENT_MENU_SLUG = 'wmsp-type';

	const OPT_KEY    = 'mspt_bxgy_settings';
	const META_FREE  = '_mspt_bxgy_free_item';

	public function __construct() {
		// Admin UI
		add_action( 'admin_menu', [ $this, 'add_submenu_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );

		// Cart/discount logic
		add_action( 'woocommerce_cart_loaded_from_session', [ $this, 'restore_free_flag' ] );
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'maybe_add_remove_free_items' ], 9 );
		add_action( 'woocommerce_before_calculate_totals',  [ $this, 'zero_price_for_free_items' ], 20 );
		add_action( 'woocommerce_cart_calculate_fees',      [ $this, 'apply_percentage_or_fixed' ], 20 );
	}

	/* -----------------------
	 * Admin: submenu + fields
	 * ----------------------- */
	public function add_submenu_page() {
		add_submenu_page(
			self::PARENT_MENU_SLUG,        // parent slug (your plugin)
			'Buy X Get Y',                 // page title
			'Buy X Get Y',                 // menu title
			'manage_options',              // capability
			'mspt-bxgy',                   // submenu slug
			[ $this, 'render_settings_page' ]
		);
	}

	public function register_settings() {
		register_setting( 'mspt_bxgy_group', self::OPT_KEY );

		add_settings_section( 'mspt_bxgy_main', 'Promotion Rule', '__return_false', 'mspt_bxgy' );

		add_settings_field( 'qty_threshold',   'Quantity threshold (X)', [ $this, 'field_qty_threshold'   ], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'categories',      'Eligible Categories',    [ $this, 'field_categories'      ], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'discount_type',   'Discount Type',          [ $this, 'field_discount_type'   ], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'percentage_value','Percentage (%)',         [ $this, 'field_percentage_value'], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'fixed_value',     'Fixed amount',           [ $this, 'field_fixed_value'     ], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'free_products',   'Free product IDs',       [ $this, 'field_free_products'   ], 'mspt_bxgy', 'mspt_bxgy_main' );
		add_settings_field( 'auto_add_free',   'Auto-add free item',     [ $this, 'field_auto_add_free'   ], 'mspt_bxgy', 'mspt_bxgy_main' );
	}

	private function get_settings() {
		$defaults = [
			'qty_threshold'    => 10,
			'categories'       => [],
			'discount_type'    => 'free_product', // free_product | percentage | fixed
			'percentage_value' => '',
			'fixed_value'      => '',
			'free_products'    => '',
			'auto_add_free'    => 'yes',
		];
		$opts = get_option( self::OPT_KEY, [] );
		$opts = wp_parse_args( $opts, $defaults );

		$opts['qty_threshold']    = max( 1, (int) $opts['qty_threshold'] );
		$opts['categories']       = is_array( $opts['categories'] ) ? array_map( 'intval', $opts['categories'] ) : [];
		$opts['discount_type']    = in_array( $opts['discount_type'], [ 'free_product','percentage','fixed' ], true ) ? $opts['discount_type'] : 'free_product';
		$opts['percentage_value'] = $opts['percentage_value'] === '' ? '' : floatval( $opts['percentage_value'] );
		$opts['fixed_value']      = $opts['fixed_value'] === '' ? '' : floatval( $opts['fixed_value'] );
		$opts['free_products']    = trim( (string) $opts['free_products'] );
		$opts['auto_add_free']    = $opts['auto_add_free'] === 'yes' ? 'yes' : 'no';

		return $opts;
	}

	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1>Buy X Get Y</h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'mspt_bxgy_group' );
				do_settings_sections( 'mspt_bxgy' );
				submit_button();
				?>
			</form>
			<p style="opacity:.75;margin-top:8px;">
				Example: set threshold <code>10</code>, pick your “Disposables” category, choose “Free product”, and enter product IDs (e.g., <code>123,456</code>).
				If the customer buys 20, they get 2 freebies (auto-added).
			</p>
		</div>
		<?php
	}

	// Fields
	public function field_qty_threshold() {
		$opts = $this->get_settings();
		printf(
			'<input type="number" min="1" name="%s[qty_threshold]" value="%d" class="small-text"/>',
			esc_attr( self::OPT_KEY ), (int) $opts['qty_threshold']
		);
	}

	public function field_categories() {
		$opts  = $this->get_settings();
		$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
		echo '<select name="'.esc_attr(self::OPT_KEY).'[categories][]" multiple style="min-width:280px;height:200px;">';
		foreach ( $terms as $t ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $t->term_id,
				in_array( (int) $t->term_id, $opts['categories'], true ) ? 'selected' : '',
				esc_html( $t->name )
			);
		}
		echo '</select>';
	}

	public function field_discount_type() {
		$opts = $this->get_settings();
		?>
		<select name="<?php echo esc_attr( self::OPT_KEY ); ?>[discount_type]" id="mspt_bxgy_discount_type">
			<option value="free_product" <?php selected( $opts['discount_type'], 'free_product' ); ?>>Free product</option>
			<option value="percentage"   <?php selected( $opts['discount_type'], 'percentage' ); ?>>Percentage</option>
			<option value="fixed"        <?php selected( $opts['discount_type'], 'fixed' ); ?>>Fixed amount</option>
		</select>
		<?php
	}

	public function field_percentage_value() {
		$opts = $this->get_settings();
		printf(
			'<input type="number" step="0.01" min="0" name="%s[percentage_value]" value="%s" class="small-text"/> %% (per multiple)',
			esc_attr( self::OPT_KEY ),
			$opts['percentage_value'] === '' ? '' : esc_attr( $opts['percentage_value'] )
		);
	}

	public function field_fixed_value() {
		$opts = $this->get_settings();
		printf(
			'<input type="number" step="0.01" min="0" name="%s[fixed_value]" value="%s" class="small-text"/> (per multiple)',
			esc_attr( self::OPT_KEY ),
			$opts['fixed_value'] === '' ? '' : esc_attr( $opts['fixed_value'] )
		);
	}

	public function field_free_products() {
		$opts = $this->get_settings();
		printf(
			'<input type="text" style="min-width:320px" name="%s[free_products]" value="%s" placeholder="e.g., 123,456"/> <small>First purchasable/in-stock ID is used.</small>',
			esc_attr( self::OPT_KEY ),
			esc_attr( $opts['free_products'] )
		);
	}

	public function field_auto_add_free() {
		$opts = $this->get_settings();
		printf(
			'<label><input type="checkbox" name="%s[auto_add_free]" value="yes" %s/> Auto-add/remove free items in cart</label>',
			esc_attr( self::OPT_KEY ),
			checked( $opts['auto_add_free'], 'yes', false )
		);
	}

	/* -----------------------
	 * Helpers
	 * ----------------------- */
	private function parse_free_ids( $opts ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', array_map( 'trim', explode( ',', (string) $opts['free_products'] ) ) ) ) ) );
	}

	private function in_selected_cats( $product, $opts ): bool {
		if ( empty( $opts['categories'] ) ) return true;
		$terms = wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'ids' ] );
		return (bool) array_intersect( $opts['categories'], $terms );
	}

	private function eligible_qty_and_subtotal( $cart, $opts ): array {
		$qty = 0; $subtotal = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::META_FREE ] ) ) continue;
			$product = $item['data'];
			if ( ! $product ) continue;
			if ( ! $this->in_selected_cats( $product, $opts ) ) continue;
			$qty      += (int) $item['quantity'];
			$subtotal += (float) $item['line_subtotal'];
		}
		return [ $qty, $subtotal ];
	}

	private function multiples( $qty, $threshold ): int {
		$threshold = max( 1, (int) $threshold );
		return (int) floor( (int) $qty / $threshold );
	}

	private function pick_free_pid( array $candidates ): ?int {
		foreach ( $candidates as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p && $p->is_purchasable() && $p->is_in_stock() ) return (int) $pid;
		}
		return null;
	}

	/* -----------------------
	 * Cart maintenance
	 * ----------------------- */
	public function restore_free_flag( $cart ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( isset( $item[ self::META_FREE ] ) && $item[ self::META_FREE ] ) {
				$cart->cart_contents[ $key ][ self::META_FREE ] = 1;
			}
		}
	}

	public function maybe_add_remove_free_items( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) return;

		$opts = $this->get_settings();
		if ( $opts['discount_type'] !== 'free_product' || $opts['auto_add_free'] !== 'yes' ) return;

		list( $eligible_qty ) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$needed = $this->multiples( $eligible_qty, $opts['qty_threshold'] );
		if ( $needed < 0 ) $needed = 0;

		$candidate_ids = $this->parse_free_ids( $opts );
		if ( empty( $candidate_ids ) ) return;

		$pid = $this->pick_free_pid( $candidate_ids );
		if ( ! $pid ) return;

		// Count current free items
		$current = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::META_FREE ] ) ) {
				$current += (int) $item['quantity'];
			}
		}

		if ( $needed > $current ) {
			$to_add = $needed - $current;
			for ( $i = 0; $i < $to_add; $i++ ) {
				$key = $cart->add_to_cart( $pid, 1, 0, [], [ self::META_FREE => 1 ] );
				if ( $key ) {
					$cart->cart_contents[ $key ][ self::META_FREE ] = 1;
				}
			}
		} elseif ( $needed < $current ) {
			$to_remove = $current - $needed;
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

	public function zero_price_for_free_items( $cart ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item[ self::META_FREE ] ) ) {
				$item['data']->set_price( 0 );
			}
		}
	}

	public function apply_percentage_or_fixed( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) return;

		$opts = $this->get_settings();
		list( $qty, $subtotal ) = $this->eligible_qty_and_subtotal( $cart, $opts );
		$m = $this->multiples( $qty, $opts['qty_threshold'] );
		if ( $m < 1 ) return;

		if ( $opts['discount_type'] === 'percentage' && $opts['percentage_value'] !== '' ) {
			$rate = max( 0.0, (float) $opts['percentage_value'] );
			if ( $rate > 0 ) {
				$discount = ( $rate / 100.0 ) * (float) $subtotal * $m;
				if ( $discount > 0 ) {
					$cart->add_fee( sprintf( 'Promotion (%s%% × %dx)', $rate, $m ), -1 * $discount, false );
				}
			}
		}

		if ( $opts['discount_type'] === 'fixed' && $opts['fixed_value'] !== '' ) {
			$amt = max( 0.0, (float) $opts['fixed_value'] );
			if ( $amt > 0 ) {
				$cart->add_fee( sprintf( 'Promotion (fixed × %dx)', $m ), -1 * ( $amt * $m ), false );
			}
		}
	}
}

new MSPT_BXGY();

endif; // class_exists
