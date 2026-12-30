<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Admin
 *
 * Restricted admin panel for PGCO Proforma:
 *   - Top-level menu «پیش‌فاکتور پتروگرایش» (accessible to manage_options & pgco_invoice_manager).
 *   - Invoices list with search, status filter, date range filter, status change, delete & CSV export.
 *   - Single invoice detail view with editable line items & internal admin notes.
 *   - Comprehensive settings screen + 1-click SMS test button.
 */
class PGCO_PF_Admin {

	public const MENU_SLUG      = 'pgco-pf-invoices';
	public const SETTINGS_SLUG  = 'pgco-pf-settings';
	public const SETTINGS_GROUP = 'pgco_pf_settings_group';
	private const MENU_CAP      = 'read';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'register_menu' ] );
		add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin_assets' ] );

		add_action( 'admin_post_pgco_pf_update_status', [ __CLASS__, 'handle_update_status' ] );
		add_action( 'admin_post_pgco_pf_update_note', [ __CLASS__, 'handle_update_note' ] );
		add_action( 'admin_post_pgco_pf_update_item', [ __CLASS__, 'handle_update_item' ] );
		add_action( 'admin_post_pgco_pf_delete_item', [ __CLASS__, 'handle_delete_item' ] );
		add_action( 'admin_post_pgco_pf_delete_invoice', [ __CLASS__, 'handle_delete_invoice' ] );
		add_action( 'admin_post_pgco_pf_export_csv', [ __CLASS__, 'handle_export_csv' ] );

		add_action( 'wp_ajax_pgco_pf_admin_test_sms', [ __CLASS__, 'ajax_test_sms' ] );

		add_filter( 'pgco_pf_cart_page_url', [ __CLASS__, 'filter_cart_page_url' ] );
		add_filter( 'pgco_pf_account_page_url', [ __CLASS__, 'filter_account_page_url' ] );
	}

	public static function filter_cart_page_url( string $url ): string {
		$custom = trim( (string) get_option( 'pgco_pf_cart_page_url', '' ) );
		return $custom !== '' ? $custom : $url;
	}

	public static function filter_account_page_url( string $url ): string {
		$custom = trim( (string) get_option( 'pgco_pf_account_page_url', '' ) );
		return $custom !== '' ? $custom : $url;
	}

	/* ── Menu & Guard ─────────────────────────────────────────────────────── */

	public static function register_menu(): void {
		if ( ! PGCO_PF_Roles::current_user_can_manage() ) {
			return;
		}

		add_menu_page(
			__( 'پیش‌فاکتور پتروگرایش', 'pgco-proforma' ),
			__( 'پیش‌فاکتورها', 'pgco-proforma' ),
			self::MENU_CAP,
			self::MENU_SLUG,
			[ __CLASS__, 'render_invoices_page' ],
			'dashicons-media-spreadsheet',
			26
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'لیست پیش‌فاکتورها', 'pgco-proforma' ),
			__( 'پیش‌فاکتورها', 'pgco-proforma' ),
			self::MENU_CAP,
			self::MENU_SLUG,
			[ __CLASS__, 'render_invoices_page' ]
		);

		if ( current_user_can( 'manage_options' ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'تنظیمات پیش‌فاکتور', 'pgco-proforma' ),
				__( 'تنظیمات', 'pgco-proforma' ),
				'manage_options',
				self::SETTINGS_SLUG,
				[ __CLASS__, 'render_settings_page' ]
			);
		}
	}

	private static function guard(): void {
		if ( ! PGCO_PF_Roles::current_user_can_manage() ) {
			wp_die(
				esc_html__( 'شما مجاز به دسترسی به این صفحه نیستید.', 'pgco-proforma' ),
				esc_html__( 'عدم دسترسی', 'pgco-proforma' ),
				[ 'response' => 403 ]
			);
		}
	}

	public static function enqueue_admin_assets( string $hook ): void {
		if ( ! str_contains( $hook, 'pgco-pf-' ) ) {
			return;
		}
		wp_enqueue_style(
			'pgco-pf-admin',
			PGCO_PF_URL . 'assets/css/pgco-pf-admin.css',
			[],
			PGCO_PF_VERSION
		);
	}

	/* ── Settings registration ────────────────────────────────────────────── */

	public static function register_settings(): void {
		$text_opts = [
			'pgco_pf_seller_name',
			'pgco_pf_store_phone',
			'pgco_pf_invoice_notice',
			'pgco_pf_sms_username',
			'pgco_pf_sms_password',
			'pgco_pf_sms_from',
			'pgco_pf_admin_notify_mobile',
		];
		foreach ( $text_opts as $opt ) {
			register_setting( self::SETTINGS_GROUP, $opt, [ 'sanitize_callback' => 'sanitize_text_field' ] );
		}

		register_setting( self::SETTINGS_GROUP, 'pgco_pf_seller_address', [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
		register_setting( self::SETTINGS_GROUP, 'pgco_pf_invoice_footer', [ 'sanitize_callback' => 'wp_kses_post' ] );
		register_setting( self::SETTINGS_GROUP, 'pgco_pf_validity_hours', [ 'sanitize_callback' => 'absint' ] );

		$url_opts = [
			'pgco_pf_invoice_logo',
			'pgco_pf_invoice_stamp',
			'pgco_pf_cart_page_url',
			'pgco_pf_account_page_url',
		];
		foreach ( $url_opts as $opt ) {
			register_setting( self::SETTINGS_GROUP, $opt, [ 'sanitize_callback' => 'esc_url_raw' ] );
		}

		register_setting(
			self::SETTINGS_GROUP,
			'pgco_pf_vat_rate',
			[
				'sanitize_callback' => static function ( $value ): float {
					$num = PGCO_PF_Helpers::parse_number( (string) $value );
					if ( $num === null ) {
						return 0.10;
					}
					// Accept either percentage (10) or decimal (0.10).
					if ( $num > 1.0 ) {
						$num /= 100.0;
					}
					return max( 0.0, min( 0.5, round( $num, 4 ) ) );
				},
			]
		);

		$bool_opts = [
			'pgco_pf_notify_customer_status',
			'pgco_pf_delete_data_on_uninstall',
		];
		foreach ( $bool_opts as $opt ) {
			register_setting(
				self::SETTINGS_GROUP,
				$opt,
				[
					'sanitize_callback' => static fn( $v ): int => ! empty( $v ) ? 1 : 0,
				]
			);
		}
	}

	/* ── Screens ──────────────────────────────────────────────────────────── */

	public static function render_invoices_page(): void {
		self::guard();

		$view       = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : '';
		$invoice_id = isset( $_GET['invoice_id'] ) ? absint( wp_unslash( $_GET['invoice_id'] ) ) : 0;

		if ( $view === 'detail' && $invoice_id > 0 ) {
			$invoice = PGCO_PF_DB::get_invoice( $invoice_id );
			if ( ! $invoice ) {
				wp_die( esc_html__( 'پیش‌فاکتور موردنظر یافت نشد.', 'pgco-proforma' ) );
			}
			$items = PGCO_PF_DB::get_items_for_invoice( $invoice_id );
			include PGCO_PF_DIR . 'templates/admin-invoice-detail.php';
			return;
		}

		$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : '';
		$search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		$date_from     = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['date_from'] ) ) : '';
		$date_to       = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['date_to'] ) ) : '';
		$paged         = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$per_page      = 20;

		$result      = PGCO_PF_DB::get_all_invoices(
			[
				'status'    => $status_filter,
				'search'    => $search,
				'date_from' => PGCO_PF_Helpers::parse_jalali_to_gregorian_date( $date_from ),
				'date_to'   => PGCO_PF_Helpers::parse_jalali_to_gregorian_date( $date_to ),
				'per_page'  => $per_page,
				'paged'     => $paged,
			]
		);
		$invoices    = $result['items'];
		$total_items = $result['total'];
		$total_pages = (int) ceil( $total_items / $per_page );
		$stats       = PGCO_PF_DB::get_invoice_stats();

		include PGCO_PF_DIR . 'templates/admin-invoices-list.php';
	}

	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'شما مجاز به دسترسی به صفحه تنظیمات نیستید.', 'pgco-proforma' ),
				esc_html__( 'عدم دسترسی', 'pgco-proforma' ),
				[ 'response' => 403 ]
			);
		}
		include PGCO_PF_DIR . 'templates/admin-settings.php';
	}

	/* ── Action handlers ──────────────────────────────────────────────────── */

	public static function handle_update_status(): void {
		self::guard();

		$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
		check_admin_referer( 'pgco_pf_update_status_' . $invoice_id );

		$status  = sanitize_key( wp_unslash( (string) ( $_POST['status'] ?? '' ) ) );
		$invoice = $invoice_id > 0 ? PGCO_PF_DB::get_invoice( $invoice_id ) : null;

		if ( $invoice && in_array( $status, PGCO_PF_Helpers::allowed_statuses(), true ) ) {
			$old_status = (string) ( $invoice['status'] ?? '' );
			PGCO_PF_DB::update_invoice_status( $invoice_id, $status, get_current_user_id() );

			if (
				$old_status !== $status
				&& (bool) get_option( 'pgco_pf_notify_customer_status', 0 )
				&& in_array( $status, [ 'approved', 'rejected', 'expired' ], true )
				&& ! empty( $invoice['buyer_phone'] )
			) {
				$msg = sprintf(
					"مشتری گرامی، وضعیت پیش‌فاکتور %s به «%s» تغییر یافت.",
					(string) $invoice['invoice_number'],
					PGCO_PF_Helpers::invoice_status_label( $status )
				);
				PGCO_PF_SMS_Gateway::send_text( (string) $invoice['buyer_phone'], $msg );
			}
		}

		self::redirect_back( 'status_updated' );
	}

	public static function handle_update_note(): void {
		self::guard();

		$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
		check_admin_referer( 'pgco_pf_update_note_' . $invoice_id );

		$note = sanitize_textarea_field( wp_unslash( (string) ( $_POST['admin_note'] ?? '' ) ) );
		if ( $invoice_id > 0 ) {
			PGCO_PF_DB::update_invoice_note( $invoice_id, $note );
		}

		self::redirect_back( 'note_saved' );
	}

	public static function handle_update_item(): void {
		self::guard();

		$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
		$item_id    = absint( wp_unslash( $_POST['item_id'] ?? 0 ) );
		check_admin_referer( 'pgco_pf_update_item_' . $item_id );

		$item = $item_id > 0 ? PGCO_PF_DB::get_item( $item_id ) : null;
		if ( $item && (int) $item['invoice_id'] === $invoice_id ) {
			$desc  = sanitize_text_field( wp_unslash( (string) ( $_POST['description'] ?? '' ) ) );
			$unit  = sanitize_key( wp_unslash( (string) ( $_POST['unit'] ?? 'adad' ) ) );
			$qty   = PGCO_PF_Helpers::parse_number( sanitize_text_field( wp_unslash( (string) ( $_POST['quantity'] ?? '1' ) ) ) );
			$price = PGCO_PF_Helpers::parse_number( sanitize_text_field( wp_unslash( (string) ( $_POST['unit_price'] ?? '0' ) ) ) );

			if ( ! in_array( $unit, PGCO_PF_Helpers::allowed_units(), true ) ) {
				$unit = 'adad';
			}
			if ( $desc !== '' && $qty !== null && $qty > 0 && $price !== null && $price >= 0 ) {
				PGCO_PF_DB::update_item(
					$item_id,
					[
						'description' => $desc,
						'unit'        => $unit,
						'quantity'    => $qty,
						'unit_price'  => (int) round( $price ),
					]
				);
				PGCO_PF_DB::recalculate_invoice_totals( $invoice_id );
			}
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'        => self::MENU_SLUG,
					'view'        => 'detail',
					'invoice_id'  => $invoice_id,
					'pgco_pf_msg' => 'item_updated',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_delete_item(): void {
		self::guard();

		$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
		$item_id    = absint( wp_unslash( $_POST['item_id'] ?? 0 ) );
		check_admin_referer( 'pgco_pf_delete_item_' . $item_id );

		$item = $item_id > 0 ? PGCO_PF_DB::get_item( $item_id ) : null;
		if ( $item && (int) $item['invoice_id'] === $invoice_id ) {
			PGCO_PF_DB::delete_item( $item_id );
			PGCO_PF_DB::recalculate_invoice_totals( $invoice_id );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'        => self::MENU_SLUG,
					'view'        => 'detail',
					'invoice_id'  => $invoice_id,
					'pgco_pf_msg' => 'item_deleted',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_delete_invoice(): void {
		self::guard();

		$invoice_id = absint( wp_unslash( $_POST['invoice_id'] ?? 0 ) );
		check_admin_referer( 'pgco_pf_delete_invoice_' . $invoice_id );

		if ( $invoice_id > 0 ) {
			PGCO_PF_DB::delete_invoice( $invoice_id );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'        => self::MENU_SLUG,
					'pgco_pf_msg' => 'invoice_deleted',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_export_csv(): void {
		self::guard();
		check_admin_referer( 'pgco_pf_export_csv' );

		$result = PGCO_PF_DB::get_all_invoices(
			[
				'status'    => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : '',
				'search'    => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '',
				'date_from' => PGCO_PF_Helpers::parse_jalali_to_gregorian_date( isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['date_from'] ) ) : '' ),
				'date_to'   => PGCO_PF_Helpers::parse_jalali_to_gregorian_date( isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['date_to'] ) ) : '' ),
				'per_page'  => 5000,
				'paged'     => 1,
			]
		);

		$filename = 'pgco-proforma-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( $out === false ) {
			exit;
		}
		// UTF-8 BOM for proper Persian rendering in Microsoft Excel.
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, [ 'شماره پیش‌فاکتور', 'تاریخ صدور', 'خریدار', 'موبایل', 'جمع اقلام (تومان)', 'ارزش افزوده (تومان)', 'مبلغ کل (تومان)', 'وضعیت', 'یادداشت ادمین' ] );

		foreach ( $result['items'] as $inv ) {
			fputcsv(
				$out,
				[
					(string) ( $inv['invoice_number'] ?? '' ),
					PGCO_PF_Helpers::format_jalali_date( (string) ( $inv['created_at'] ?? '' ) ),
					(string) ( $inv['buyer_name'] ?? '' ),
					(string) ( $inv['buyer_phone'] ?? '' ),
					(int) ( $inv['subtotal'] ?? 0 ),
					(int) ( $inv['vat_amount'] ?? 0 ),
					(int) ( $inv['total'] ?? 0 ),
					PGCO_PF_Helpers::invoice_status_label( (string) ( $inv['status'] ?? '' ) ),
					(string) ( $inv['admin_note'] ?? '' ),
				]
			);
		}
		fclose( $out );
		exit;
	}

	public static function ajax_test_sms(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'عدم دسترسی.', 'pgco-proforma' ) ], 403 );
		}
		check_ajax_referer( 'pgco_pf_test_sms', 'nonce' );

		$mobile = PGCO_PF_Auth::normalize_mobile( sanitize_text_field( wp_unslash( (string) ( $_POST['mobile'] ?? '' ) ) ) );
		if ( ! $mobile ) {
			wp_send_json_error( [ 'message' => __( 'شماره موبایل معتبر نیست.', 'pgco-proforma' ) ], 400 );
		}

		$res = PGCO_PF_SMS_Gateway::send_text( $mobile, 'پیامک تست سیستم پیش‌فاکتور پتروگرایش — ارتباط با پنل پیامک برقرار است.' );
		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( [ 'message' => __( 'پیامک تست با موفقیت ارسال شد.', 'pgco-proforma' ) ] );
		}

		wp_send_json_error( [ 'message' => __( 'ارسال پیامک تست ناموفق بود. تنظیمات وب‌سرویس را بررسی کنید.', 'pgco-proforma' ) ], 502 );
	}

	private static function redirect_back( string $msg_code ): void {
		$referer = wp_get_referer();
		$target  = $referer ? add_query_arg( 'pgco_pf_msg', $msg_code, remove_query_arg( 'pgco_pf_msg', $referer ) ) : admin_url( 'admin.php?page=' . self::MENU_SLUG );
		wp_safe_redirect( $target );
		exit;
	}
}
