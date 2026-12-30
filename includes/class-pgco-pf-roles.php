<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Roles
 *
 * Dedicated roles and capabilities for PGCO Proforma:
 *  - pgco_customer        : front-end customer only (no wp-admin access).
 *  - pgco_invoice_manager : restricted admin manager (only read + pgco_pf_manage_invoices).
 */
class PGCO_PF_Roles {

	public const CUSTOMER_ROLE = 'pgco_customer';
	public const MANAGER_ROLE  = 'pgco_invoice_manager';

	public const CAP_VIEW_OWN_INVOICES = 'pgco_pf_view_own_invoices';
	public const CAP_MANAGE_INVOICES   = 'pgco_pf_manage_invoices';
	public const CAP_INBOX_LEADS       = 'pgco_manage_leads';

	public static function install(): void {
		self::install_customer_role();
		self::install_manager_role();
	}

	private static function install_customer_role(): void {
		remove_role( self::CUSTOMER_ROLE );
		add_role(
			self::CUSTOMER_ROLE,
			__( 'مشتری پتروگرایش', 'pgco-proforma' ),
			[
				// Intentionally omit 'read' so customers cannot access wp-admin.
				self::CAP_VIEW_OWN_INVOICES => true,
			]
		);
	}

	private static function install_manager_role(): void {
		remove_role( self::MANAGER_ROLE );
		add_role(
			self::MANAGER_ROLE,
			__( 'مدیر پیش‌فاکتور پتروگرایش', 'pgco-proforma' ),
			[
				'read'                    => true,
				self::CAP_MANAGE_INVOICES => true,
			]
		);
	}

	public static function current_user_can_manage(): bool {
		return current_user_can( self::CAP_MANAGE_INVOICES )
			|| current_user_can( self::CAP_INBOX_LEADS )
			|| current_user_can( 'manage_options' );
	}

	public static function current_user_is_customer(): bool {
		return current_user_can( self::CAP_VIEW_OWN_INVOICES );
	}

	public static function register_admin_restrictions(): void {
		add_filter( 'user_has_cap', [ __CLASS__, 'bridge_inbox_and_proforma_caps' ] );
		add_action( 'admin_init', [ __CLASS__, 'block_customer_from_admin' ] );
		add_filter( 'show_admin_bar', [ __CLASS__, 'hide_admin_bar_for_customer' ] );
		add_filter( 'logout_redirect', [ __CLASS__, 'redirect_customer_on_logout' ], 10, 3 );
	}

	/**
	 * Bi-directionally merge the theme's «صندوق ورودی» (`pgco_manage_leads`) and
	 * «مدیر پیش‌فاکتور» (`pgco_pf_manage_invoices`) capabilities in memory.
	 *
	 * @param array<string,bool> $caps
	 * @return array<string,bool>
	 */
	public static function bridge_inbox_and_proforma_caps( array $caps ): array {
		if ( ! empty( $caps[ self::CAP_INBOX_LEADS ] ) ) {
			$caps[ self::CAP_MANAGE_INVOICES ] = true;
		}
		if ( ! empty( $caps[ self::CAP_MANAGE_INVOICES ] ) ) {
			$caps[ self::CAP_INBOX_LEADS ] = true;
		}
		return $caps;
	}

	public static function block_customer_from_admin(): void {
		if ( wp_doing_ajax() ) {
			return;
		}

		global $pagenow;
		if ( isset( $pagenow ) && $pagenow === 'admin-post.php' ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( self::current_user_can_manage() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( in_array( self::CUSTOMER_ROLE, (array) $user->roles, true ) ) {
			$redirect = (string) apply_filters( 'pgco_pf_customer_admin_redirect_url', home_url( '/' ), $user );
			wp_safe_redirect( $redirect );
			exit;
		}
	}

	public static function hide_admin_bar_for_customer( bool $show ): bool {
		if ( is_user_logged_in() && self::current_user_is_customer() && ! self::current_user_can_manage() ) {
			return false;
		}
		return $show;
	}

	/**
	 * Ensure customers logging out return to the home page instead of hitting
	 * the theme's secret login URL / 404 redirect (inc/login-url.php).
	 *
	 * @param string           $redirect_to
	 * @param string           $requested_redirect_to
	 * @param WP_User|WP_Error $user
	 */
	public static function redirect_customer_on_logout( string $redirect_to, string $requested_redirect_to, $user ): string {
		if ( $user instanceof WP_User ) {
			$is_admin_or_manager = user_can( $user, 'manage_options' ) || user_can( $user, self::CAP_MANAGE_INVOICES );
			if ( ! $is_admin_or_manager && in_array( self::CUSTOMER_ROLE, (array) $user->roles, true ) ) {
				return (string) apply_filters( 'pgco_pf_customer_admin_redirect_url', home_url( '/' ), $user );
			}
		}
		return $redirect_to;
	}
}
