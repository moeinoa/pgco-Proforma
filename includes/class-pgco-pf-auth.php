<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Auth
 *
 * Passwordless customer login/sign-up using Iranian mobile number + 5-digit OTP SMS.
 * Uses a single combined name field (`نام و نام خانوادگی / نام شرکت`) for new users.
 * Fully compatible with jdate (Gregorian DateTime comparisons) and WP Rocket cache.
 */
class PGCO_PF_Auth {

	private const CODE_LENGTH             = 5;
	private const CODE_TTL_SECONDS        = 120;
	private const MAX_REQUESTS_WINDOW_MIN = 10;
	private const MAX_REQUESTS_PER_WINDOW = 5;
	private const MAX_VERIFY_ATTEMPTS     = 5;
	private const NONCE_ACTION            = 'pgco_pf_auth_action';
	private const USERMETA_MOBILE         = 'pgco_pf_mobile';
	private const LOGIN_COOKIE            = 'pgco_pf_logged_in';

	public static function mobile_meta_key(): string {
		return self::USERMETA_MOBILE;
	}

	public static function init(): void {
		add_action( 'wp_ajax_nopriv_pgco_pf_request_code', [ __CLASS__, 'ajax_request_code' ] );
		add_action( 'wp_ajax_nopriv_pgco_pf_verify_code', [ __CLASS__, 'ajax_verify_code' ] );
		add_action( 'wp_ajax_nopriv_pgco_pf_auth_refresh_nonce', [ __CLASS__, 'ajax_refresh_nonce' ] );
		add_action( 'wp_ajax_pgco_pf_auth_refresh_nonce', [ __CLASS__, 'ajax_refresh_nonce' ] );

		add_action( 'wp_logout', [ __CLASS__, 'clear_client_login_cookie' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'wp_footer', [ __CLASS__, 'render_auth_modal_in_footer' ] );

		add_shortcode( 'pgco_proforma_login', [ __CLASS__, 'render_login_shortcode' ] );
		add_shortcode( 'pgco_proforma_auth_icon', [ __CLASS__, 'render_auth_icon_shortcode' ] );
	}

	/* ── Mobile normalization ─────────────────────────────────────────────── */

	/**
	 * Normalize Iranian mobile number to 09xxxxxxxxx format; returns null if invalid.
	 */
	public static function normalize_mobile( string $raw ): ?string {
		$raw = PGCO_PF_Helpers::to_english_digits( trim( $raw ) );
		$raw = (string) preg_replace( '/[^0-9+]/', '', $raw );

		if ( str_starts_with( $raw, '0098' ) ) {
			$raw = substr( $raw, 4 );
		} elseif ( str_starts_with( $raw, '+98' ) ) {
			$raw = substr( $raw, 3 );
		} elseif ( str_starts_with( $raw, '98' ) && strlen( $raw ) === 12 ) {
			$raw = substr( $raw, 2 );
		}

		if ( str_starts_with( $raw, '0' ) ) {
			$raw = substr( $raw, 1 );
		}

		if ( ! preg_match( '/^9\d{9}$/', $raw ) ) {
			return null;
		}

		return '0' . $raw;
	}

	public static function find_user_by_mobile( string $mobile ): ?WP_User {
		$users = get_users(
			[
				'meta_key'   => self::USERMETA_MOBILE,
				'meta_value' => $mobile,
				'number'     => 1,
			]
		);
		if ( ! empty( $users ) && $users[0] instanceof WP_User ) {
			return $users[0];
		}
		$by_login = get_user_by( 'login', $mobile );
		return $by_login instanceof WP_User ? $by_login : null;
	}

	/* ── Step 1: Request OTP code ─────────────────────────────────────────── */

	public static function ajax_request_code(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$mobile = self::normalize_mobile( sanitize_text_field( wp_unslash( (string) ( $_POST['mobile'] ?? '' ) ) ) );
		if ( ! $mobile ) {
			wp_send_json_error( [ 'message' => __( 'شماره موبایل واردشده معتبر نیست.', 'pgco-proforma' ) ], 400 );
		}

		$recent = PGCO_PF_DB::count_recent_otp_requests( $mobile, self::MAX_REQUESTS_WINDOW_MIN );
		if ( $recent >= self::MAX_REQUESTS_PER_WINDOW ) {
			wp_send_json_error(
				[
					'message' => __( 'تعداد درخواست‌های شما زیاد بوده است؛ لطفاً چند دقیقه دیگر دوباره تلاش کنید.', 'pgco-proforma' ),
					'reason'  => 'number_limit',
				],
				429
			);
		}

		if ( ! self::ip_within_request_limit() ) {
			wp_send_json_error(
				[
					'message' => __( 'تعداد درخواست‌ها از این آدرس زیاد بوده است؛ لطفاً چند دقیقه دیگر تلاش کنید.', 'pgco-proforma' ),
					'reason'  => 'ip_limit',
				],
				429
			);
		}

		$existing_user = self::find_user_by_mobile( $mobile );
		$pending_name  = null;

		if ( ! $existing_user ) {
			$pending_name = sanitize_text_field( wp_unslash( (string) ( $_POST['full_name'] ?? '' ) ) );
			if ( $pending_name === '' ) {
				wp_send_json_error(
					[
						'message'   => __( 'برای ثبت‌نام، وارد کردن نام و نام خانوادگی / نام شرکت الزامی است.', 'pgco-proforma' ),
						'needsName' => true,
					],
					400
				);
			}
		}

		$code      = (string) random_int( 10 ** ( self::CODE_LENGTH - 1 ), ( 10 ** self::CODE_LENGTH ) - 1 );
		$code_hash = wp_hash_password( $code );

		$otp_id = PGCO_PF_DB::insert_otp(
			[
				'mobile'       => $mobile,
				'code_hash'    => $code_hash,
				'pending_name' => $pending_name,
				'expires_at'   => PGCO_PF_DB::site_time_ahead( self::CODE_TTL_SECONDS ),
				'ip_address'   => self::client_ip(),
			]
		);

		$send_result = PGCO_PF_SMS_Gateway::send_otp( $mobile, $code );
		if ( empty( $send_result['ok'] ) ) {
			// Failed SMS send must not count against the user's quota.
			PGCO_PF_DB::delete_otp( $otp_id );
			wp_send_json_error(
				[
					'message' => __( 'ارسال پیامک با خطا مواجه شد؛ لطفاً کمی بعد دوباره تلاش کنید.', 'pgco-proforma' ),
					'reason'  => 'sms_failed',
				],
				502
			);
		}

		wp_send_json_success(
			[
				'message'    => __( 'کد تأیید برای شماره موبایل شما پیامک شد.', 'pgco-proforma' ),
				'isNewUser'  => ! $existing_user,
				'ttlSeconds' => self::CODE_TTL_SECONDS,
				'mobile'     => $mobile,
			]
		);
	}

	/* ── Step 2: Verify OTP code & log in / sign up ───────────────────────── */

	public static function ajax_verify_code(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$mobile = self::normalize_mobile( sanitize_text_field( wp_unslash( (string) ( $_POST['mobile'] ?? '' ) ) ) );
		$code   = PGCO_PF_Helpers::to_english_digits( sanitize_text_field( wp_unslash( (string) ( $_POST['code'] ?? '' ) ) ) );
		$code   = (string) preg_replace( '/\D/', '', $code );

		if ( ! $mobile || $code === '' ) {
			wp_send_json_error( [ 'message' => __( 'اطلاعات ارسال‌شده نامعتبر است.', 'pgco-proforma' ) ], 400 );
		}

		$otp = PGCO_PF_DB::get_latest_active_otp( $mobile );
		if ( ! $otp ) {
			wp_send_json_error( [ 'message' => __( 'کد فعالی برای این شماره یافت نشد؛ لطفاً دوباره کد درخواست دهید.', 'pgco-proforma' ) ], 404 );
		}

		if ( (int) $otp['attempts'] >= self::MAX_VERIFY_ATTEMPTS ) {
			wp_send_json_error( [ 'message' => __( 'تعداد تلاش‌های اشتباه بیش از حد مجاز بوده است؛ لطفاً کد جدید درخواست دهید.', 'pgco-proforma' ) ], 429 );
		}

		if ( PGCO_PF_DB::site_time_now() > (string) $otp['expires_at'] ) {
			wp_send_json_error( [ 'message' => __( 'اعتبار کد به پایان رسیده است؛ لطفاً کد جدید دریافت کنید.', 'pgco-proforma' ) ], 410 );
		}

		if ( ! wp_check_password( $code, (string) $otp['code_hash'] ) ) {
			PGCO_PF_DB::increment_otp_attempts( (int) $otp['id'] );
			wp_send_json_error( [ 'message' => __( 'کد واردشده صحیح نیست.', 'pgco-proforma' ) ], 401 );
		}

		PGCO_PF_DB::mark_otp_consumed( (int) $otp['id'] );

		$user = self::find_user_by_mobile( $mobile );
		if ( ! $user ) {
			$display_name = trim( (string) ( $otp['pending_name'] ?? '' ) );
			if ( $display_name === '' ) {
				$display_name = $mobile;
			}

			$user_id = wp_insert_user(
				[
					'user_login'   => $mobile,
					'user_pass'    => wp_generate_password( 24, true, true ),
					'role'         => PGCO_PF_Roles::CUSTOMER_ROLE,
					'first_name'   => $display_name,
					'display_name' => $display_name,
					'nickname'     => $display_name,
				]
			);

			if ( is_wp_error( $user_id ) ) {
				wp_send_json_error( [ 'message' => __( 'خطا در ایجاد حساب کاربری؛ لطفاً دوباره تلاش کنید.', 'pgco-proforma' ) ], 500 );
			}

			update_user_meta( (int) $user_id, self::USERMETA_MOBILE, $mobile );
			$user = get_user_by( 'id', (int) $user_id );
		}

		if ( ! $user instanceof WP_User ) {
			wp_send_json_error( [ 'message' => __( 'خطا در ورود به حساب کاربری.', 'pgco-proforma' ) ], 500 );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		self::set_client_login_cookie();
		do_action( 'wp_login', $user->user_login, $user );

		wp_send_json_success(
			[
				'message'     => __( 'ورود با موفقیت انجام شد.', 'pgco-proforma' ),
				'displayName' => (string) $user->display_name,
				'logoutUrl'   => wp_logout_url( home_url( '/' ) ),
			]
		);
	}

	public static function ajax_refresh_nonce(): void {
		wp_send_json_success( [ 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ] );
	}

	/* ── Client login cookie (cache-friendly icon state) ──────────────────── */

	private static function set_client_login_cookie(): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::LOGIN_COOKIE,
			'1',
			[
				'expires'  => time() + ( 14 * DAY_IN_SECONDS ),
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN ?: '',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			]
		);
	}

	public static function clear_client_login_cookie(): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::LOGIN_COOKIE,
			'',
			[
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN ?: '',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			]
		);
	}

	/* ── Rate limiting helpers ────────────────────────────────────────────── */

	private static function ip_within_request_limit(): bool {
		$limit = (array) apply_filters( 'pgco_pf_otp_ip_limit', [ 10, 600 ] );
		$max   = (int) ( $limit[0] ?? 10 );
		$win   = max( 60, (int) ( $limit[1] ?? 600 ) );
		if ( $max <= 0 ) {
			return true;
		}

		$key   = 'pgco_pf_otp_ip_' . md5( self::client_ip() );
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, $win );
		return true;
	}

	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		return substr( sanitize_text_field( wp_unslash( $ip ) ), 0, 45 );
	}

	/* ── Cache prevention for standalone login page ───────────────────────── */

	private static function prevent_page_caching(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! defined( 'LSCACHE_NO_CACHE' ) ) {
			define( 'LSCACHE_NO_CACHE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/* ── Rendering & shortcodes ───────────────────────────────────────────── */

	public static function render_auth_form(): void {
		include PGCO_PF_DIR . 'templates/auth-form.php';
	}

	public static function render_login_shortcode(): string {
		self::prevent_page_caching();
		ob_start();
		self::render_auth_form();
		return (string) ob_get_clean();
	}

	public static function render_auth_icon_shortcode(): string {
		ob_start();
		include PGCO_PF_DIR . 'templates/auth-icon.php';
		return (string) ob_get_clean();
	}

	public static function render_auth_modal_in_footer(): void {
		if ( is_admin() ) {
			return;
		}
		include PGCO_PF_DIR . 'templates/auth-modal.php';
	}

	/* ── Assets ───────────────────────────────────────────────────────────── */

	public static function enqueue_assets(): void {
		wp_enqueue_style(
			'pgco-pf-auth',
			PGCO_PF_URL . 'assets/css/pgco-pf-auth.css',
			[],
			PGCO_PF_VERSION
		);

		wp_enqueue_script(
			'pgco-pf-auth',
			PGCO_PF_URL . 'assets/js/pgco-pf-auth.js',
			[],
			PGCO_PF_VERSION,
			true
		);

		wp_localize_script(
			'pgco-pf-auth',
			'PGCO_PF_AUTH',
			[
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE_ACTION ),
				'isLoggedIn' => is_user_logged_in(),
				'i18n'       => [
					'invalidMobile' => __( 'شماره موبایل واردشده معتبر نیست.', 'pgco-proforma' ),
					'nameRequired'  => __( 'لطفاً نام و نام خانوادگی / نام شرکت را وارد کنید.', 'pgco-proforma' ),
					'invalidCode'   => __( 'کد تأیید ۵ رقمی را کامل وارد کنید.', 'pgco-proforma' ),
					'error'         => __( 'خطایی رخ داد؛ لطفاً دوباره تلاش کنید.', 'pgco-proforma' ),
					'loginTitle'    => __( 'ورود به حساب کاربری', 'pgco-proforma' ),
					'signupTitle'   => __( 'تکمیل ثبت‌نام', 'pgco-proforma' ),
					'resendReady'   => __( 'ارسال مجدد کد', 'pgco-proforma' ),
				],
			]
		);
	}
}
