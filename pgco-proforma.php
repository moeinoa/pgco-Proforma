<?php
/**
 * Plugin Name: PGCO Proforma
 * Plugin URI: https://github.com/moeinoa/pgco-Proforma
 * Description: سیستم پیش‌فاکتور، سبد، ورود پیامکی و حساب کاربری اختصاصی پتروگرایش با اتصال نرم به جداول قیمت pgco-tables.
 * Version: 1.2.0
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Moein Akbari
 * Author URI: https://moein-akbari.ir/
 * Text Domain: pgco-proforma
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'PGCO_PF_VERSION', '1.2.0' );
define( 'PGCO_PF_DB_VERSION', '1.0.0' );
define( 'PGCO_PF_ROLES_VERSION', '1.0.0' );
define( 'PGCO_PF_FILE', __FILE__ );
define( 'PGCO_PF_DIR', plugin_dir_path( __FILE__ ) );
define( 'PGCO_PF_URL', plugin_dir_url( __FILE__ ) );
define( 'PGCO_PF_BASENAME', plugin_basename( __FILE__ ) );

/* ── Load plugin files ─────────────────────────────────────────────────── */

require_once PGCO_PF_DIR . 'includes/class-pgco-pf-db.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-roles.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-helpers.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-table-integration.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-cart.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-sms-gateway.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-auth.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-user-fields.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-invoice.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-account.php';
require_once PGCO_PF_DIR . 'includes/class-pgco-pf-admin.php';

/* ── Activation / Deactivation ─────────────────────────────────────────── */

register_activation_hook( __FILE__, static function (): void {
	PGCO_PF_DB::install();
	PGCO_PF_Roles::install();
	update_option( 'pgco_pf_db_version', PGCO_PF_DB_VERSION );
	update_option( 'pgco_pf_roles_version', PGCO_PF_ROLES_VERSION );
} );

register_deactivation_hook( __FILE__, static function (): void {
	// Tables and roles are intentionally kept on deactivation to prevent data loss.
	// Full removal happens only in uninstall.php when explicitly opted in.
	wp_clear_scheduled_hook( 'pgco_pf_daily_cleanup' );
} );

/* ── Daily housekeeping ────────────────────────────────────────────────── */

add_action( 'pgco_pf_daily_cleanup', [ 'PGCO_PF_DB', 'cleanup_expired' ] );
add_action( 'init', static function (): void {
	if ( ! wp_next_scheduled( 'pgco_pf_daily_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pgco_pf_daily_cleanup' );
	}
} );

/* ── Bootstrap & auto-upgrade ──────────────────────────────────────────── */

add_action( 'plugins_loaded', static function (): void {
	load_plugin_textdomain( 'pgco-proforma', false, dirname( PGCO_PF_BASENAME ) . '/languages' );

	PGCO_PF_Roles::register_admin_restrictions();
	PGCO_PF_Table_Integration::init();
	PGCO_PF_Cart::init();
	PGCO_PF_Auth::init();
	PGCO_PF_User_Fields::init();
	PGCO_PF_Invoice::init();
	PGCO_PF_Account::init();
	PGCO_PF_Admin::init();

	if ( get_option( 'pgco_pf_db_version' ) !== PGCO_PF_DB_VERSION ) {
		PGCO_PF_DB::install();
		update_option( 'pgco_pf_db_version', PGCO_PF_DB_VERSION );
	}

	if ( get_option( 'pgco_pf_roles_version' ) !== PGCO_PF_ROLES_VERSION ) {
		PGCO_PF_Roles::install();
		update_option( 'pgco_pf_roles_version', PGCO_PF_ROLES_VERSION );
	}
} );

/* ── Informational admin notice if PGCO Tables is inactive ─────────────── */

add_action( 'admin_notices', static function (): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( class_exists( 'PGCO_Tables' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>'
		. esc_html__( 'افزونه PGCO Tables یافت نشد یا غیرفعال است. سیستم پیش‌فاکتور بدون خطا کار می‌کند، اما ستون خرید روی جداول قیمت نمایش داده نخواهد شد.', 'pgco-proforma' )
		. '</p></div>';
} );

add_action( 'admin_notices', static function (): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( PGCO_PF_SMS_Gateway::is_configured() ) {
		return;
	}

	$settings_url = admin_url( 'admin.php?page=' . PGCO_PF_Admin::SETTINGS_SLUG );
	echo '<div class="notice notice-warning"><p>'
		. sprintf(
			/* translators: %s: settings page URL */
			esc_html__( 'وب‌سرویس پیامک (فراپیامک) هنوز تنظیم نشده است؛ ورود پیامکی مشتریان کار نمی‌کند. به %s بروید.', 'pgco-proforma' ),
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'پیش‌فاکتورها ← تنظیمات', 'pgco-proforma' ) . '</a>'
		)
		. '</p></div>';
} );

/**
 * Helper to render the proforma cart icon anywhere in the theme.
 */
function pgco_proforma_cart_icon(): void {
	echo PGCO_PF_Cart::render_cart_icon_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput
}

/**
 * Helper to render the proforma login/account icon anywhere in the theme.
 */
function pgco_proforma_auth_icon(): void {
	echo PGCO_PF_Auth::render_auth_icon_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput
}
