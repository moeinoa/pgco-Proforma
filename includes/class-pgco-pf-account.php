<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Account
 *
 * Customer account page (`[pgco_proforma_account]`):
 *   - Tab `invoices` (default): list of own proforma invoices + view/print + reorder.
 *   - Tab `edit`: update combined name (`نام و نام خانوادگی / نام شرکت`) and OTP-verified mobile change.
 *
 * Assets are registered globally and enqueued ONLY when the shortcode renders,
 * keeping Core Web Vitals clean on all other pages.
 */
class PGCO_PF_Account {

	private const NONCE_ACTION = 'pgco_pf_account_action';
	private const CODE_LENGTH  = 5;
	private const CODE_TTL     = 120;

	public static function init(): void {
		add_shortcode( 'pgco_proforma_account', [ __CLASS__, 'render_account_shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_assets' ] );

		add_action( 'wp_ajax_pgco_pf_account_update_name', [ __CLASS__, 'ajax_update_name' ] );
		add_action( 'wp_ajax_pgco_pf_account_request_mobile_change', [ __CLASS__, 'ajax_request_mobile_change' ] );
		add_action( 'wp_ajax_pgco_pf_account_confirm_mobile_change', [ __CLASS__, 'ajax_confirm_mobile_change' ] );
		add_action( 'wp_ajax_pgco_pf_account_reorder', [ __CLASS__, 'ajax_reorder' ] );
	}

	public static function register_assets(): void {
		wp_register_style(
			'pgco-pf-account',
			PGCO_PF_URL . 'assets/css/pgco-pf-account.css',
			[ 'pgco-pf-auth' ],
			PGCO_PF_VERSION
		);

		wp_register_script(
			'pgco-pf-account',
			PGCO_PF_URL . 'assets/js/pgco-pf-account.js',
			[],
			PGCO_PF_VERSION,
			true
		);

		wp_localize_script(
			'pgco-pf-account',
			'PGCO_PF_ACCOUNT',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'i18n'    => [
					'saving'       => __( 'در حال ذخیره…', 'pgco-proforma' ),
					'saved'        => __( 'تغییرات با موفقیت ذخیره شد.', 'pgco-proforma' ),
					'nameRequired' => __( 'نام و نام خانوادگی / نام شرکت نمی‌تواند خالی باشد.', 'pgco-proforma' ),
					'invalidPhone' => __( 'شماره موبایل واردشده معتبر نیست.', 'pgco-proforma' ),
					'invalidCode'  => __( 'کد تأیید ۵ رقمی را کامل وارد کنید.', 'pgco-proforma' ),
					'reordering'   => __( 'در حال افزودن…', 'pgco-proforma' ),
					'error'        => __( 'خطایی رخ داد؛ لطفاً دوباره تلاش کنید.', 'pgco-proforma' ),
				],
			]
		);
	}

	public static function render_account_shortcode(): string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! defined( 'LSCACHE_NO_CACHE' ) ) {
			define( 'LSCACHE_NO_CACHE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}

		wp_enqueue_style( 'pgco-pf-account' );
		wp_enqueue_script( 'pgco-pf-account' );

		if ( ! is_user_logged_in() ) {
			return '<div class="pgco-pf-account-guest" data-pgco-pf-account-guest-login>'
				. PGCO_PF_Auth::render_login_shortcode()
				. '</div>';
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'invoices';
		if ( ! in_array( $tab, [ 'invoices', 'edit' ], true ) ) {
			$tab = 'invoices';
		}

		$user        = wp_get_current_user();
		$mobile      = (string) get_user_meta( $user->ID, PGCO_PF_Auth::mobile_meta_key(), true );
		$invoices    = PGCO_PF_DB::get_invoices_for_user( $user->ID );
		$account_url = (string) apply_filters( 'pgco_pf_account_page_url', get_permalink() ?: home_url( '/account/' ) );
		$cart_url    = (string) apply_filters( 'pgco_pf_cart_page_url', home_url( '/proforma-cart/' ) );
		$logout_url  = wp_logout_url( home_url( '/' ) );

		ob_start();
		include PGCO_PF_DIR . 'templates/account-page.php';
		return (string) ob_get_clean();
	}

	/* ── AJAX: Update combined name ───────────────────────────────────────── */

	public static function ajax_update_name(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::require_login();

		$name = sanitize_text_field( wp_unslash( (string) ( $_POST['full_name'] ?? '' ) ) );
		if ( $name === '' ) {
			wp_send_json_error( [ 'message' => __( 'نام و نام خانوادگی / نام شرکت نمی‌تواند خالی باشد.', 'pgco-proforma' ) ], 400 );
		}

		$user_id = get_current_user_id();
		wp_update_user(
			[
				'ID'           => $user_id,
				'first_name'   => $name,
				'last_name'    => '',
				'display_name' => $name,
				'nickname'     => $name,
			]
		);

		wp_send_json_success(
			[
				'message'     => __( 'نام با موفقیت به‌روزرسانی شد.', 'pgco-proforma' ),
				'displayName' => $name,
			]
		);
	}

	/* ── AJAX: Request mobile change OTP ──────────────────────────────────── */

	public static function ajax_request_mobile_change(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::require_login();

		$mobile = PGCO_PF_Auth::normalize_mobile( sanitize_text_field( wp_unslash( (string) ( $_POST['mobile'] ?? '' ) ) ) );
		if ( ! $mobile ) {
			wp_send_json_error( [ 'message' => __( 'شماره موبایل واردشده معتبر نیست.', 'pgco-proforma' ) ], 400 );
		}

		$user_id = get_current_user_id();
		$current = (string) get_user_meta( $user_id, PGCO_PF_Auth::mobile_meta_key(), true );
		if ( $mobile === $current ) {
			wp_send_json_error( [ 'message' => __( 'این شماره همین الان روی حساب شما ثبت شده است.', 'pgco-proforma' ) ], 400 );
		}

		$existing = PGCO_PF_Auth::find_user_by_mobile( $mobile );
		if ( $existing && (int) $existing->ID !== $user_id ) {
			wp_send_json_error( [ 'message' => __( 'این شماره موبایل قبلاً برای حساب دیگری ثبت شده است.', 'pgco-proforma' ) ], 409 );
		}

		if ( PGCO_PF_DB::count_recent_otp_requests( $mobile, 10 ) >= 5 ) {
			wp_send_json_error( [ 'message' => __( 'تعداد درخواست‌های شما زیاد بوده است؛ لطفاً چند دقیقه دیگر تلاش کنید.', 'pgco-proforma' ) ], 429 );
		}

		$code      = (string) random_int( 10 ** ( self::CODE_LENGTH - 1 ), ( 10 ** self::CODE_LENGTH ) - 1 );
		$code_hash = wp_hash_password( $code );
		$otp_id    = PGCO_PF_DB::insert_otp(
			[
				'mobile'       => $mobile,
				'code_hash'    => $code_hash,
				'pending_name' => null,
				'expires_at'   => PGCO_PF_DB::site_time_ahead( self::CODE_TTL ),
				'ip_address'   => isset( $_SERVER['REMOTE_ADDR'] ) ? substr( sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ), 0, 45 ) : '',
			]
		);

		$send = PGCO_PF_SMS_Gateway::send_otp( $mobile, $code );
		if ( empty( $send['ok'] ) ) {
			PGCO_PF_DB::delete_otp( $otp_id );
			wp_send_json_error( [ 'message' => __( 'ارسال پیامک با خطا مواجه شد؛ لطفاً کمی بعد دوباره تلاش کنید.', 'pgco-proforma' ) ], 502 );
		}

		wp_send_json_success(
			[
				'message'    => __( 'کد تأیید به شماره جدید پیامک شد.', 'pgco-proforma' ),
				'mobile'     => $mobile,
				'ttlSeconds' => self::CODE_TTL,
			]
		);
	}

	/* ── AJAX: Confirm mobile change OTP ──────────────────────────────────── */

	public static function ajax_confirm_mobile_change(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::require_login();

		$mobile = PGCO_PF_Auth::normalize_mobile( sanitize_text_field( wp_unslash( (string) ( $_POST['mobile'] ?? '' ) ) ) );
		$code   = (string) preg_replace( '/\D/', '', PGCO_PF_Helpers::to_english_digits( sanitize_text_field( wp_unslash( (string) ( $_POST['code'] ?? '' ) ) ) ) );

		if ( ! $mobile || strlen( $code ) < self::CODE_LENGTH ) {
			wp_send_json_error( [ 'message' => __( 'اطلاعات ارسال‌شده نامعتبر است.', 'pgco-proforma' ) ], 400 );
		}

		$otp = PGCO_PF_DB::get_latest_active_otp( $mobile );
		if ( ! $otp ) {
			wp_send_json_error( [ 'message' => __( 'کد فعالی برای این شماره یافت نشد.', 'pgco-proforma' ) ], 404 );
		}
		if ( (int) $otp['attempts'] >= 5 ) {
			wp_send_json_error( [ 'message' => __( 'تعداد تلاش‌های اشتباه بیش از حد مجاز بوده است.', 'pgco-proforma' ) ], 429 );
		}
		if ( PGCO_PF_DB::site_time_now() > (string) $otp['expires_at'] ) {
			wp_send_json_error( [ 'message' => __( 'اعتبار کد به پایان رسیده است.', 'pgco-proforma' ) ], 410 );
		}
		if ( ! wp_check_password( $code, (string) $otp['code_hash'] ) ) {
			PGCO_PF_DB::increment_otp_attempts( (int) $otp['id'] );
			wp_send_json_error( [ 'message' => __( 'کد واردشده صحیح نیست.', 'pgco-proforma' ) ], 401 );
		}

		$user_id  = get_current_user_id();
		$existing = PGCO_PF_Auth::find_user_by_mobile( $mobile );
		if ( $existing && (int) $existing->ID !== $user_id ) {
			wp_send_json_error( [ 'message' => __( 'این شماره موبایل قبلاً برای حساب دیگری ثبت شده است.', 'pgco-proforma' ) ], 409 );
		}

		PGCO_PF_DB::mark_otp_consumed( (int) $otp['id'] );
		update_user_meta( $user_id, PGCO_PF_Auth::mobile_meta_key(), $mobile );

		wp_send_json_success(
			[
				'message' => __( 'شماره موبایل شما با موفقیت تغییر کرد.', 'pgco-proforma' ),
				'mobile'  => $mobile,
			]
		);
	}

	/* ── AJAX: Reorder past invoice into cart ─────────────────────────────── */

	public static function ajax_reorder(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::require_login();

		$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
		$invoice    = $invoice_id > 0 ? PGCO_PF_DB::get_invoice( $invoice_id ) : null;

		if ( ! $invoice || (int) $invoice['user_id'] !== get_current_user_id() ) {
			wp_send_json_error( [ 'message' => __( 'پیش‌فاکتور موردنظر یافت نشد.', 'pgco-proforma' ) ], 404 );
		}

		$raw_items = PGCO_PF_DB::get_items_for_invoice( $invoice_id );
		if ( empty( $raw_items ) ) {
			wp_send_json_error( [ 'message' => __( 'این پیش‌فاکتور هیچ قلمی ندارد.', 'pgco-proforma' ) ], 400 );
		}

		$cart_items = array_map(
			static fn( array $row ): array => [
				'table_id'    => (int) ( $row['source_table_id'] ?? 0 ),
				'row_hash'    => (string) ( $row['source_row_hash'] ?? '' ),
				'description' => (string) ( $row['description'] ?? '' ),
				'code'        => (string) ( $row['product_code'] ?? '' ),
				'unit'        => (string) ( $row['unit'] ?? 'adad' ),
				'unit_price'  => (int) ( $row['unit_price'] ?? 0 ),
				'quantity'    => (float) ( $row['quantity'] ?? 1 ),
			],
			$raw_items
		);

		$result = PGCO_PF_Cart::add_many( $cart_items );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( [ 'message' => __( 'افزودن اقلام به سبد با خطا مواجه شد.', 'pgco-proforma' ) ], 400 );
		}

		wp_send_json_success( PGCO_PF_Cart::build_payload( $result['items'] ) );
	}

	private static function require_login(): void {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'لطفاً ابتدا وارد حساب کاربری شوید.', 'pgco-proforma' ) ], 401 );
		}
	}
}
