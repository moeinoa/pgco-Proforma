<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Invoice
 *
 * Handles atomic proforma invoice issuance from the logged-in user's cart
 * and serves the standalone printable HTML/PDF page via `?pgco_proforma=<token>`.
 */
class PGCO_PF_Invoice {

	public const QUERY_VAR = 'pgco_proforma';

	/** @var array{invoice:array<string,mixed>,items:array<int,array<string,mixed>>}|null */
	private static ?array $render_data = null;

	public static function init(): void {
		add_filter( 'query_vars', [ __CLASS__, 'register_query_var' ] );
		add_filter( 'template_include', [ __CLASS__, 'maybe_render_invoice_page' ], 99 );
	}

	/** @param string[] $vars */
	public static function register_query_var( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/** @return array{invoice:array<string,mixed>,items:array<int,array<string,mixed>>}|null */
	public static function get_render_data(): ?array {
		return self::$render_data;
	}

	/* ── Settings getters (configurable in Phase 6 Admin UI) ──────────────── */

	public static function get_vat_rate(): float {
		$raw  = get_option( 'pgco_pf_vat_rate', 0.10 );
		$rate = is_numeric( $raw ) ? (float) $raw : 0.10;
		$rate = max( 0.0, min( 0.5, $rate ) );
		return (float) apply_filters( 'pgco_pf_vat_rate', $rate );
	}

	public static function get_validity_hours(): int {
		$hours = (int) get_option( 'pgco_pf_validity_hours', 24 );
		return max( 0, $hours );
	}

	public static function get_notice_text(): string {
		$default = __( 'این سند صرفاً پیش‌فاکتور بوده و به منزله فاکتور رسمی فروش نیست. اعتبار قیمت‌ها تا پایان تاریخ اعتبار درج‌شده است.', 'pgco-proforma' );
		$text    = (string) get_option( 'pgco_pf_invoice_notice', $default );
		return trim( $text );
	}

	public static function get_footer_text(): string {
		return trim( (string) get_option( 'pgco_pf_invoice_footer', '' ) );
	}

	/** @return array{name:string,phone:string,address:string,logo_url:string,stamp_url:string} */
	public static function get_seller_info(): array {
		$default_phone = function_exists( 'pgco_phone' ) ? (string) pgco_phone() : '';
		$logo_url      = trim( (string) get_option( 'pgco_pf_invoice_logo', '' ) );

		if ( $logo_url === '' && function_exists( 'get_theme_mod' ) ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id > 0 ) {
				$img = wp_get_attachment_image_url( $logo_id, 'medium' );
				if ( is_string( $img ) ) {
					$logo_url = $img;
				}
			}
		}

		return [
			'name'      => trim( (string) get_option( 'pgco_pf_seller_name', '' ) ) ?: get_bloginfo( 'name' ),
			'phone'     => trim( (string) get_option( 'pgco_pf_store_phone', $default_phone ) ),
			'address'   => trim( (string) get_option( 'pgco_pf_seller_address', '' ) ),
			'logo_url'  => $logo_url,
			'stamp_url' => trim( (string) get_option( 'pgco_pf_invoice_stamp', '' ) ),
		];
	}

	public static function invoice_url( string $access_token ): string {
		return add_query_arg( self::QUERY_VAR, $access_token, home_url( '/' ) );
	}

	/* ── Atomic issuance from cart ────────────────────────────────────────── */

	/** @return array{ok:bool,message?:string,invoice_id?:int,invoice_number?:string,url?:string} */
	public static function issue_from_cart(): array {
		if ( ! is_user_logged_in() ) {
			return [
				'ok'      => false,
				'message' => __( 'برای صدور پیش‌فاکتور ابتدا وارد حساب کاربری خود شوید.', 'pgco-proforma' ),
			];
		}

		// Atomic claim prevents double-click / multi-tab duplicate invoice creation.
		$items = PGCO_PF_Cart::take_items_for_issue();
		if ( $items === null ) {
			return [
				'ok'      => false,
				'message' => __( 'سبد پیش‌فاکتور شما خالی است.', 'pgco-proforma' ),
			];
		}

		$user        = wp_get_current_user();
		$buyer_name  = trim( (string) ( $user->display_name ?: $user->first_name ) );
		if ( $buyer_name === '' ) {
			$buyer_name = (string) $user->user_login;
		}
		$buyer_phone = (string) get_user_meta( $user->ID, PGCO_PF_Auth::mobile_meta_key(), true );
		if ( $buyer_phone === '' && PGCO_PF_Auth::normalize_mobile( (string) $user->user_login ) ) {
			$buyer_phone = (string) $user->user_login;
		}

		[ $jalali_year ] = PGCO_PF_Helpers::today_jalali();
		$seq_number      = PGCO_PF_DB::get_next_seq_number();
		$invoice_number  = PGCO_PF_Helpers::build_invoice_number( $seq_number, $jalali_year );

		$subtotal = 0;
		foreach ( $items as $item ) {
			$subtotal += (int) round( (float) $item['unit_price'] * (float) $item['quantity'] );
		}

		$vat_rate       = self::get_vat_rate();
		$vat_amount     = (int) round( $subtotal * $vat_rate );
		$total          = $subtotal + $vat_amount;
		$validity_hours = self::get_validity_hours();
		$valid_until    = $validity_hours > 0 ? PGCO_PF_DB::site_time_ahead( $validity_hours * HOUR_IN_SECONDS ) : null;
		$access_token   = wp_generate_password( 40, false, false );

		$invoice_id = PGCO_PF_DB::insert_invoice(
			[
				'invoice_number' => $invoice_number,
				'seq_number'     => $seq_number,
				'jalali_year'    => $jalali_year,
				'user_id'        => $user->ID,
				'buyer_name'     => $buyer_name,
				'buyer_phone'    => $buyer_phone,
				'subtotal'       => $subtotal,
				'vat_rate'       => $vat_rate,
				'vat_amount'     => $vat_amount,
				'total'          => $total,
				'status'         => 'pending',
				'access_token'   => $access_token,
				'valid_until'    => $valid_until,
			]
		);

		if ( ! $invoice_id ) {
			PGCO_PF_Cart::restore_items( $items );
			return [
				'ok'      => false,
				'message' => __( 'خطا در ثبت پیش‌فاکتور؛ لطفاً دوباره تلاش کنید.', 'pgco-proforma' ),
			];
		}

		$sort = 0;
		foreach ( $items as $item ) {
			$qty        = (float) $item['quantity'];
			$unit_price = (int) round( (float) $item['unit_price'] );
			$item_id    = PGCO_PF_DB::insert_item(
				[
					'invoice_id'      => $invoice_id,
					'source_table_id' => ! empty( $item['table_id'] ) ? (int) $item['table_id'] : null,
					'source_row_hash' => (string) ( $item['row_hash'] ?? '' ) ?: null,
					'product_code'    => (string) ( $item['code'] ?? '' ) ?: null,
					'description'     => (string) $item['description'],
					'unit'            => (string) $item['unit'],
					'quantity'        => $qty,
					'unit_price'      => $unit_price,
					'line_total'      => (int) round( $unit_price * $qty ),
					'sort_order'      => $sort++,
				]
			);

			if ( ! $item_id ) {
				PGCO_PF_DB::delete_invoice( $invoice_id );
				PGCO_PF_Cart::restore_items( $items );
				return [
					'ok'      => false,
					'message' => __( 'خطا در ثبت اقلام پیش‌فاکتور؛ لطفاً دوباره تلاش کنید.', 'pgco-proforma' ),
				];
			}
		}

		$invoice = PGCO_PF_DB::get_invoice( $invoice_id );
		if ( $invoice ) {
			self::notify_admin_new_invoice( $invoice );
		}

		return [
			'ok'             => true,
			'invoice_id'     => $invoice_id,
			'invoice_number' => $invoice_number,
			'url'            => self::invoice_url( $access_token ),
		];
	}

	/**
	 * Non-blocking SMS notification to admin(s) when a new invoice is issued.
	 *
	 * @param array<string,mixed> $invoice
	 */
	private static function notify_admin_new_invoice( array $invoice ): void {
		$mobiles_raw = trim( (string) get_option( 'pgco_pf_admin_notify_mobile', '' ) );
		if ( $mobiles_raw === '' ) {
			return;
		}

		$text = sprintf(
			"پیش‌فاکتور جدید ثبت شد\nشماره: %s\nخریدار: %s\nموبایل: %s\nمبلغ کل: %s تومان",
			(string) ( $invoice['invoice_number'] ?? '' ),
			(string) ( $invoice['buyer_name'] ?? '' ),
			(string) ( $invoice['buyer_phone'] ?? '' ),
			PGCO_PF_Helpers::format_toman( (float) ( $invoice['total'] ?? 0 ) )
		);

		$parts = preg_split( '/[\s,،;]+/u', $mobiles_raw ) ?: [];
		foreach ( $parts as $raw_mobile ) {
			$mobile = PGCO_PF_Auth::normalize_mobile( $raw_mobile );
			if ( $mobile ) {
				PGCO_PF_SMS_Gateway::send_text( $mobile, $text );
			}
		}
	}

	/* ── Standalone HTML page router ──────────────────────────────────────── */

	public static function maybe_render_invoice_page( string $template ): string {
		$raw_token = (string) get_query_var( self::QUERY_VAR, '' );
		if ( $raw_token === '' ) {
			return $template;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! defined( 'LSCACHE_NO_CACHE' ) ) {
			define( 'LSCACHE_NO_CACHE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}

		$token   = (string) preg_replace( '/[^A-Za-z0-9]/', '', $raw_token );
		$invoice = $token !== '' ? PGCO_PF_DB::get_invoice_by_token( $token ) : null;

		if ( ! $invoice ) {
			status_header( 404 );
			wp_die(
				esc_html__( 'پیش‌فاکتور موردنظر یافت نشد یا لینک آن نامعتبر است.', 'pgco-proforma' ),
				esc_html__( 'پیش‌فاکتور یافت نشد', 'pgco-proforma' ),
				[ 'response' => 404 ]
			);
		}

		self::$render_data = [
			'invoice' => $invoice,
			'items'   => PGCO_PF_DB::get_items_for_invoice( (int) $invoice['id'] ),
		];

		return PGCO_PF_DIR . 'templates/invoice-output.php';
	}
}
