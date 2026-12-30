<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Cart
 *
 * Standalone proforma cart with no WooCommerce dependency:
 *  - Logged-in users: usermeta (`pgco_pf_cart`)
 *  - Guests: wp_options (`pgco_pf_cart_guest_{token}`) keyed by an HttpOnly cookie
 *
 * Supports decimal quantities for weight/length units (kg, meter, ton),
 * integer quantities for count units, guest-to-user merge on wp_login,
 * atomic take/restore for invoice issuance (Phase 4), and WP Rocket
 * stale-nonce recovery via `pgco_pf_cart_refresh_nonce`.
 */
class PGCO_PF_Cart {

	private const COOKIE_NAME   = 'pgco_pf_cart_token';
	private const COOKIE_TTL    = 30 * DAY_IN_SECONDS;
	private const OPTION_PREFIX = 'pgco_pf_cart_guest_';
	private const USERMETA_KEY  = 'pgco_pf_cart';
	private const NONCE_ACTION  = 'pgco_pf_cart_action';

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'ensure_guest_token_cookie' ] );
		add_action( 'wp_login', [ __CLASS__, 'merge_guest_cart_into_user' ], 10, 2 );

		$actions = [
			'add'           => 'ajax_add',
			'add_many'      => 'ajax_add_many',
			'remove'        => 'ajax_remove',
			'update_qty'    => 'ajax_update_qty',
			'clear'         => 'ajax_clear',
			'get'           => 'ajax_get',
			'refresh_nonce' => 'ajax_refresh_nonce',
			'issue_invoice' => 'ajax_issue_invoice',
		];

		foreach ( $actions as $slug => $method ) {
			add_action( "wp_ajax_pgco_pf_cart_{$slug}", [ __CLASS__, $method ] );
			add_action( "wp_ajax_nopriv_pgco_pf_cart_{$slug}", [ __CLASS__, $method ] );
		}

		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'wp_footer', [ __CLASS__, 'render_cart_drawer_markup' ] );

		add_shortcode( 'pgco_proforma_cart', [ __CLASS__, 'render_cart_shortcode' ] );
		add_shortcode( 'pgco_proforma_cart_count', [ __CLASS__, 'render_count_shortcode' ] );
		add_shortcode( 'pgco_proforma_cart_icon', [ __CLASS__, 'render_cart_icon_shortcode' ] );
	}

	/* ── Guest token cookie ───────────────────────────────────────────────── */

	public static function ensure_guest_token_cookie(): void {
		if ( is_user_logged_in() ) {
			return;
		}
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) && self::is_valid_token( (string) $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return;
		}
		if ( headers_sent() ) {
			return;
		}

		$token = wp_generate_password( 32, false, false );
		setcookie(
			self::COOKIE_NAME,
			$token,
			[
				'expires'  => time() + self::COOKIE_TTL,
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN ?: '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
		$_COOKIE[ self::COOKIE_NAME ] = $token;
	}

	private static function is_valid_token( string $token ): bool {
		return (bool) preg_match( '/^[A-Za-z0-9]{32}$/', $token );
	}

	private static function current_guest_token(): ?string {
		$token = isset( $_COOKIE[ self::COOKIE_NAME ] ) ? (string) $_COOKIE[ self::COOKIE_NAME ] : '';
		return self::is_valid_token( $token ) ? $token : null;
	}

	/* ── Storage ──────────────────────────────────────────────────────────── */

	/** @return array<int,array<string,mixed>> */
	public static function get_items(): array {
		if ( is_user_logged_in() ) {
			$items = get_user_meta( get_current_user_id(), self::USERMETA_KEY, true );
			return is_array( $items ) ? array_values( $items ) : [];
		}

		$token = self::current_guest_token();
		if ( ! $token ) {
			return [];
		}

		$items = get_option( self::OPTION_PREFIX . $token, [] );
		return is_array( $items ) ? array_values( $items ) : [];
	}

	/** @param array<int,array<string,mixed>> $items */
	private static function save_items( array $items ): void {
		$items = array_values( $items );
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), self::USERMETA_KEY, $items );
			return;
		}

		$token = self::current_guest_token();
		if ( ! $token ) {
			return;
		}

		update_option( self::OPTION_PREFIX . $token, $items, false );
	}

	/* ── Validation & normalization ───────────────────────────────────────── */

	/**
	 * Normalize and validate a raw cart item array.
	 * Returns null when required fields (description or positive unit price) are invalid.
	 *
	 * @param array<string,mixed> $raw
	 * @return array<string,mixed>|null
	 */
	public static function sanitize_item( array $raw ): ?array {
		$description = trim( (string) ( $raw['description'] ?? '' ) );
		if ( function_exists( 'sanitize_text_field' ) ) {
			$description = sanitize_text_field( $description );
		}
		if ( $description === '' ) {
			return null;
		}
		$description = self::limit_chars( $description, 500 );

		$raw_price = $raw['unit_price'] ?? ( $raw['price'] ?? '' );
		$price     = is_numeric( $raw_price ) ? (float) $raw_price : PGCO_PF_Helpers::parse_number( (string) $raw_price );
		if ( $price === null || $price <= 0.0 ) {
			return null;
		}
		$unit_price = (int) round( $price );
		if ( $unit_price <= 0 ) {
			return null;
		}

		$unit = trim( (string) ( $raw['unit'] ?? 'adad' ) );
		if ( ! in_array( $unit, PGCO_PF_Helpers::allowed_units(), true ) ) {
			$unit = 'adad';
		}

		$raw_qty = $raw['quantity'] ?? 1;
		$qty     = is_numeric( $raw_qty ) ? (float) $raw_qty : PGCO_PF_Helpers::parse_number( (string) $raw_qty );
		if ( $qty === null || $qty <= 0.0 ) {
			$qty = 1.0;
		}

		if ( PGCO_PF_Helpers::unit_allows_decimal( $unit ) ) {
			$quantity = max( 0.001, round( $qty, 3 ) );
		} else {
			$quantity = (float) max( 1, (int) round( $qty ) );
		}

		$table_id = max( 0, (int) ( $raw['table_id'] ?? 0 ) );

		$code = trim( (string) ( $raw['code'] ?? '' ) );
		if ( function_exists( 'sanitize_text_field' ) ) {
			$code = sanitize_text_field( $code );
		}
		$code = self::limit_chars( $code, 100 );

		$row_hash = (string) preg_replace( '/[^a-fA-F0-9]/', '', (string) ( $raw['row_hash'] ?? '' ) );
		if ( $row_hash === '' ) {
			$row_hash = substr( hash( 'sha256', $description . '|' . $unit_price . '|' . $unit ), 0, 32 );
		} else {
			$row_hash = substr( $row_hash, 0, 64 );
		}

		return [
			'table_id'    => $table_id,
			'row_hash'    => $row_hash,
			'description' => $description,
			'code'        => $code,
			'unit'        => $unit,
			'unit_price'  => $unit_price,
			'quantity'    => $quantity,
		];
	}

	private static function limit_chars( string $text, int $max_chars ): string {
		if ( strlen( $text ) <= $max_chars ) {
			return $text;
		}
		return substr( $text, 0, $max_chars );
	}

	/* ── Cart mutations ───────────────────────────────────────────────────── */

	/** @param array<string,mixed> $raw */
	public static function add_item( array $raw ): array {
		$item = self::sanitize_item( $raw );
		if ( $item === null ) {
			return [ 'ok' => false, 'error' => 'invalid_item' ];
		}

		$items = self::merge_item_into_list( self::get_items(), $item );
		self::save_items( $items );

		return [ 'ok' => true, 'items' => $items ];
	}

	/** @param array<int,array<string,mixed>> $raw_items */
	public static function add_many( array $raw_items ): array {
		$items = self::get_items();
		$added = 0;

		foreach ( $raw_items as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$item = self::sanitize_item( $raw );
			if ( $item === null ) {
				continue;
			}
			$items = self::merge_item_into_list( $items, $item );
			$added++;
		}

		if ( $added === 0 ) {
			return [ 'ok' => false, 'error' => 'no_valid_items' ];
		}

		self::save_items( $items );
		return [ 'ok' => true, 'items' => $items, 'added' => $added ];
	}

	/**
	 * @param array<int,array<string,mixed>> $items
	 * @param array<string,mixed>            $item
	 * @return array<int,array<string,mixed>>
	 */
	private static function merge_item_into_list( array $items, array $item ): array {
		$dedupe_key = $item['table_id'] . '|' . $item['row_hash'];

		foreach ( $items as &$existing ) {
			$existing_key = (int) ( $existing['table_id'] ?? 0 ) . '|' . (string) ( $existing['row_hash'] ?? '' );
			if ( $existing_key === $dedupe_key ) {
				$sum = (float) $existing['quantity'] + (float) $item['quantity'];
				$existing['quantity'] = PGCO_PF_Helpers::unit_allows_decimal( (string) $existing['unit'] )
					? round( $sum, 3 )
					: (float) max( 1, (int) round( $sum ) );
				unset( $existing );
				return $items;
			}
		}
		unset( $existing );

		$item['item_key'] = $item['item_key'] ?? wp_generate_password( 12, false, false );
		$items[]          = $item;
		return $items;
	}

	public static function remove_item( string $item_key ): array {
		$items = array_values(
			array_filter(
				self::get_items(),
				static fn( array $i ): bool => (string) ( $i['item_key'] ?? '' ) !== $item_key
			)
		);
		self::save_items( $items );
		return [ 'ok' => true, 'items' => $items ];
	}

	public static function update_quantity( string $item_key, float $quantity ): array {
		if ( $quantity <= 0.0 ) {
			return self::remove_item( $item_key );
		}

		$items = self::get_items();
		$found = false;

		foreach ( $items as &$item ) {
			if ( (string) ( $item['item_key'] ?? '' ) === $item_key ) {
				$unit = (string) ( $item['unit'] ?? 'adad' );
				$item['quantity'] = PGCO_PF_Helpers::unit_allows_decimal( $unit )
					? max( 0.001, round( $quantity, 3 ) )
					: (float) max( 1, (int) round( $quantity ) );
				$found = true;
				break;
			}
		}
		unset( $item );

		if ( ! $found ) {
			return [ 'ok' => false, 'error' => 'item_not_found' ];
		}

		self::save_items( $items );
		return [ 'ok' => true, 'items' => $items ];
	}

	public static function clear(): void {
		self::save_items( [] );
	}

	/**
	 * Merge guest cart into logged-in user's cart on wp_login.
	 *
	 * @param string  $user_login
	 * @param WP_User $user
	 */
	public static function merge_guest_cart_into_user( string $user_login, WP_User $user ): void {
		$token = self::current_guest_token();
		if ( ! $token ) {
			return;
		}

		$guest_items = get_option( self::OPTION_PREFIX . $token, [] );
		if ( ! is_array( $guest_items ) || empty( $guest_items ) ) {
			return;
		}

		$user_items = get_user_meta( $user->ID, self::USERMETA_KEY, true );
		$user_items = is_array( $user_items ) ? array_values( $user_items ) : [];

		foreach ( $guest_items as $guest_item ) {
			if ( is_array( $guest_item ) ) {
				$user_items = self::merge_item_into_list( $user_items, $guest_item );
			}
		}

		update_user_meta( $user->ID, self::USERMETA_KEY, array_values( $user_items ) );
		update_option( self::OPTION_PREFIX . $token, [], false );
	}

	/**
	 * Atomically claim the logged-in user's cart for invoice issuance (Phase 4).
	 * Prevents double-click / multi-tab duplicate invoice creation.
	 *
	 * @return array<int,array<string,mixed>>|null
	 */
	public static function take_items_for_issue(): ?array {
		if ( ! is_user_logged_in() ) {
			return null;
		}

		global $wpdb;
		$user_id = get_current_user_id();
		$items   = self::get_items();
		if ( empty( $items ) ) {
			return null;
		}

		$deleted = $wpdb->delete(
			$wpdb->usermeta,
			[
				'user_id'  => $user_id,
				'meta_key' => self::USERMETA_KEY,
			],
			[ '%d', '%s' ]
		);
		wp_cache_delete( $user_id, 'user_meta' );

		return $deleted ? $items : null;
	}

	/** @param array<int,array<string,mixed>> $items */
	public static function restore_items( array $items ): void {
		self::save_items( $items );
	}

	/** @param array<int,array<string,mixed>>|null $items */
	public static function count_items( ?array $items = null ): int {
		$items = $items ?? self::get_items();
		return count( $items );
	}

	/**
	 * Enriched response payload shared by all cart AJAX endpoints.
	 *
	 * @param array<int,array<string,mixed>>|null $items
	 * @return array<string,mixed>
	 */
	public static function build_payload( ?array $items = null ): array {
		$items    = $items ?? self::get_items();
		$enriched = [];
		$subtotal = 0;

		foreach ( $items as $item ) {
			$unit       = (string) ( $item['unit'] ?? 'adad' );
			$unit_price = (int) ( $item['unit_price'] ?? 0 );
			$qty        = (float) ( $item['quantity'] ?? 1 );
			$line_total = (int) round( $unit_price * $qty );
			$subtotal  += $line_total;

			$enriched[] = [
				'item_key'             => (string) ( $item['item_key'] ?? '' ),
				'table_id'             => (int) ( $item['table_id'] ?? 0 ),
				'row_hash'             => (string) ( $item['row_hash'] ?? '' ),
				'description'          => (string) ( $item['description'] ?? '' ),
				'code'                 => (string) ( $item['code'] ?? '' ),
				'unit'                 => $unit,
				'unit_label'           => PGCO_PF_Helpers::unit_label( $unit ),
				'allows_decimal'       => PGCO_PF_Helpers::unit_allows_decimal( $unit ),
				'quantity'             => $qty,
				'quantity_formatted'   => PGCO_PF_Helpers::format_quantity( $qty ),
				'unit_price'           => $unit_price,
				'unit_price_formatted' => PGCO_PF_Helpers::format_toman( $unit_price ),
				'line_total'           => $line_total,
				'line_total_formatted' => PGCO_PF_Helpers::format_toman( $line_total ),
			];
		}

		return [
			'items'              => $enriched,
			'count'              => count( $enriched ),
			'subtotal'           => $subtotal,
			'subtotal_formatted' => PGCO_PF_Helpers::format_toman( $subtotal ),
			'is_logged_in'       => is_user_logged_in(),
		];
	}

	/* ── AJAX handlers ────────────────────────────────────────────────────── */

	public static function ajax_add(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$result = self::add_item(
			[
				'table_id'    => wp_unslash( $_POST['table_id'] ?? 0 ),
				'row_hash'    => wp_unslash( $_POST['row_hash'] ?? '' ),
				'description' => wp_unslash( $_POST['description'] ?? '' ),
				'code'        => wp_unslash( $_POST['code'] ?? '' ),
				'unit'        => wp_unslash( $_POST['unit'] ?? 'adad' ),
				'unit_price'  => wp_unslash( $_POST['price'] ?? '' ),
				'quantity'    => wp_unslash( $_POST['quantity'] ?? 1 ),
			]
		);

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( [ 'message' => __( 'اطلاعات ردیف انتخاب‌شده نامعتبر است.', 'pgco-proforma' ) ], 400 );
		}

		wp_send_json_success( self::build_payload( $result['items'] ) );
	}

	public static function ajax_add_many(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$raw_json = isset( $_POST['items'] ) ? wp_unslash( (string) $_POST['items'] ) : '';
		$decoded  = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			wp_send_json_error( [ 'message' => __( 'لیست اقلام ارسال‌شده نامعتبر است.', 'pgco-proforma' ) ], 400 );
		}

		$result = self::add_many( $decoded );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( [ 'message' => __( 'هیچ قلم معتبری برای افزودن یافت نشد.', 'pgco-proforma' ) ], 400 );
		}

		$payload          = self::build_payload( $result['items'] );
		$payload['added'] = (int) ( $result['added'] ?? 0 );
		wp_send_json_success( $payload );
	}

	public static function ajax_remove(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$item_key = sanitize_text_field( wp_unslash( (string) ( $_POST['item_key'] ?? '' ) ) );
		if ( $item_key === '' ) {
			wp_send_json_error( [ 'message' => __( 'شناسه ردیف نامعتبر است.', 'pgco-proforma' ) ], 400 );
		}

		$result = self::remove_item( $item_key );
		wp_send_json_success( self::build_payload( $result['items'] ) );
	}

	public static function ajax_update_qty(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$item_key = sanitize_text_field( wp_unslash( (string) ( $_POST['item_key'] ?? '' ) ) );
		$raw_qty  = sanitize_text_field( wp_unslash( (string) ( $_POST['quantity'] ?? '' ) ) );
		$qty      = PGCO_PF_Helpers::parse_number( $raw_qty );

		if ( $item_key === '' || $qty === null ) {
			wp_send_json_error( [ 'message' => __( 'مقدار واردشده نامعتبر است.', 'pgco-proforma' ) ], 400 );
		}

		$result = self::update_quantity( $item_key, $qty );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( [ 'message' => __( 'ردیف موردنظر در سبد پیدا نشد.', 'pgco-proforma' ) ], 404 );
		}

		wp_send_json_success( self::build_payload( $result['items'] ) );
	}

	public static function ajax_clear(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::clear();
		wp_send_json_success( self::build_payload( [] ) );
	}

	public static function ajax_get(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		wp_send_json_success( self::build_payload() );
	}

	public static function ajax_refresh_nonce(): void {
		wp_send_json_success( [ 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ] );
	}

	public static function ajax_issue_invoice(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error(
				[
					'message'    => __( 'برای صدور پیش‌فاکتور ابتدا وارد حساب کاربری خود شوید.', 'pgco-proforma' ),
					'needsLogin' => true,
				],
				401
			);
		}

		if ( class_exists( 'PGCO_PF_Invoice' ) && method_exists( 'PGCO_PF_Invoice', 'issue_from_cart' ) ) {
			$result = PGCO_PF_Invoice::issue_from_cart();
			if ( ! empty( $result['ok'] ) ) {
				wp_send_json_success( $result );
			}
			wp_send_json_error( [ 'message' => (string) ( $result['message'] ?? __( 'خطا در صدور پیش‌فاکتور.', 'pgco-proforma' ) ) ], 400 );
		}

		wp_send_json_error( [ 'message' => __( 'ماژول صدور پیش‌فاکتور در فاز ۴ فعال خواهد شد.', 'pgco-proforma' ) ], 501 );
	}

	/* ── Shortcodes & markup ──────────────────────────────────────────────── */

	public static function render_cart_shortcode(): string {
		ob_start();
		include PGCO_PF_DIR . 'templates/cart.php';
		return (string) ob_get_clean();
	}

	public static function render_count_shortcode(): string {
		return '<span class="pgco-pf-cart-count-inline" data-pgco-pf-cart-count="' . (int) self::count_items() . '">' . (int) self::count_items() . '</span>';
	}

	public static function render_cart_icon_shortcode(): string {
		ob_start();
		include PGCO_PF_DIR . 'templates/cart-icon.php';
		return (string) ob_get_clean();
	}

	public static function render_cart_drawer_markup(): void {
		if ( is_admin() ) {
			return;
		}
		include PGCO_PF_DIR . 'templates/cart-drawer.php';
	}

	/* ── Assets ───────────────────────────────────────────────────────────── */

	public static function enqueue_assets(): void {
		wp_enqueue_style(
			'pgco-pf-cart',
			PGCO_PF_URL . 'assets/css/pgco-pf-cart.css',
			[],
			PGCO_PF_VERSION
		);

		wp_enqueue_script(
			'pgco-pf-cart',
			PGCO_PF_URL . 'assets/js/pgco-pf-cart.js',
			[],
			PGCO_PF_VERSION,
			true
		);

		wp_localize_script(
			'pgco-pf-cart',
			'PGCO_PF_CART',
			[
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
				'cartPageUrl'  => (string) apply_filters( 'pgco_pf_cart_page_url', home_url( '/proforma-cart/' ) ),
				'isLoggedIn'   => is_user_logged_in(),
				'unitLabels'   => array_combine(
					PGCO_PF_Helpers::allowed_units(),
					array_map( [ 'PGCO_PF_Helpers', 'unit_label' ], PGCO_PF_Helpers::allowed_units() )
				),
				'decimalUnits' => array_values(
					array_filter( PGCO_PF_Helpers::allowed_units(), [ 'PGCO_PF_Helpers', 'unit_allows_decimal' ] )
				),
				'icons'       => [
					'add'   => PGCO_PF_Table_Integration::ADD_ICON_SVG,
					'check' => PGCO_PF_Table_Integration::CHECK_ICON_SVG,
				],
				'i18n'        => [
					'addToProforma'  => __( 'افزودن به پیش‌فاکتور', 'pgco-proforma' ),
					'added'          => __( 'اضافه شد!', 'pgco-proforma' ),
					'loading'        => __( 'در حال بارگذاری…', 'pgco-proforma' ),
					'emptyTitle'     => __( 'سبد پیش‌فاکتور شما خالی است.', 'pgco-proforma' ),
					'emptyHint'      => __( 'از جداول قیمت، روی دکمه افزودن هر ردیف کلیک کنید.', 'pgco-proforma' ),
					'toman'          => __( 'تومان', 'pgco-proforma' ),
					'code'           => __( 'کد', 'pgco-proforma' ),
					'unitPrice'      => __( 'فی', 'pgco-proforma' ),
					'quantity'       => __( 'مقدار', 'pgco-proforma' ),
					'lineTotal'      => __( 'جمع ردیف', 'pgco-proforma' ),
					'remove'         => __( 'حذف', 'pgco-proforma' ),
					'increase'       => __( 'افزایش مقدار', 'pgco-proforma' ),
					'decrease'       => __( 'کاهش مقدار', 'pgco-proforma' ),
					'confirmClear'   => __( 'آیا از پاک کردن تمام اقلام سبد مطمئن هستید؟', 'pgco-proforma' ),
					'issuing'        => __( 'در حال صدور پیش‌فاکتور…', 'pgco-proforma' ),
					'error'          => __( 'خطایی رخ داد؛ لطفاً دوباره تلاش کنید.', 'pgco-proforma' ),
				],
			]
		);
	}
}
