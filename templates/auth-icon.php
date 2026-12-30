<?php
/**
 * Login / Account icon button ([pgco_proforma_auth_icon]).
 * Both states (guest / logged-in) are rendered so login updates instantly without page reload.
 */
defined( 'ABSPATH' ) || exit;

$pgco_pf_logged_in = is_user_logged_in();
$pgco_pf_acc_url   = (string) apply_filters( 'pgco_pf_account_page_url', home_url( '/account/' ) );
$pgco_pf_cart_url  = (string) apply_filters( 'pgco_pf_cart_page_url', home_url( '/proforma-cart/' ) );
$pgco_pf_edit_url  = (string) apply_filters( 'pgco_pf_account_edit_url', add_query_arg( 'tab', 'edit', $pgco_pf_acc_url ) );
$pgco_pf_logout    = wp_logout_url( home_url( '/' ) );
?>
<div class="pgco-pf-auth-icon-wrap" data-pgco-pf-auth-icon-wrap data-pgco-pf-auth-state="<?php echo $pgco_pf_logged_in ? 'in' : 'out'; ?>">

	<button type="button" class="pgco-pf-auth-icon-btn" data-pgco-pf-open-auth
		<?php echo $pgco_pf_logged_in ? 'hidden' : ''; ?>
		aria-label="<?php esc_attr_e( 'ورود / ثبت‌نام', 'pgco-proforma' ); ?>">
		<svg viewBox="0 0 24 24" width="21" height="21" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
			<path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" stroke-width="1.8"/>
			<path d="M4.5 20c1.2-3.5 4.2-5.5 7.5-5.5s6.3 2 7.5 5.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
		</svg>
	</button>

	<div class="pgco-pf-account-menu-root" data-pgco-pf-account-menu-root <?php echo $pgco_pf_logged_in ? '' : 'hidden'; ?>>
		<button type="button" class="pgco-pf-auth-icon-btn pgco-pf-auth-icon-btn--active" data-pgco-pf-toggle-account-menu
			aria-label="<?php esc_attr_e( 'حساب کاربری', 'pgco-proforma' ); ?>" aria-haspopup="true" aria-expanded="false">
			<svg viewBox="0 0 24 24" width="21" height="21" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" stroke-width="1.8"/>
				<path d="M4.5 20c1.2-3.5 4.2-5.5 7.5-5.5s6.3 2 7.5 5.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
			</svg>
		</button>

		<div class="pgco-pf-account-menu" data-pgco-pf-account-menu hidden>
			<a href="<?php echo esc_url( $pgco_pf_acc_url ); ?>" class="pgco-pf-account-menu-item">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M6 2.5h9l3 3v15a.5.5 0 0 1-.5.5h-11.5a.5.5 0 0 1-.5-.5v-18a.5.5 0 0 1 .5-.5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M15 2.5v3h3M8 13h8M8 16.5h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
				<?php esc_html_e( 'پیش‌فاکتورهای من', 'pgco-proforma' ); ?>
			</a>
			<a href="<?php echo esc_url( $pgco_pf_cart_url ); ?>" class="pgco-pf-account-menu-item">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M3 4h1.8l1.2 2M7 6h13l-1.6 8.2a2 2 0 0 1-2 1.6H8.9a2 2 0 0 1-2-1.65L5 6Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9.5" cy="20" r="1.4" fill="currentColor"/><circle cx="16.5" cy="20" r="1.4" fill="currentColor"/></svg>
				<?php esc_html_e( 'سبد پیش‌فاکتور', 'pgco-proforma' ); ?>
			</a>
			<a href="<?php echo esc_url( $pgco_pf_edit_url ); ?>" class="pgco-pf-account-menu-item">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<?php esc_html_e( 'ویرایش اطلاعات', 'pgco-proforma' ); ?>
			</a>
			<a href="<?php echo esc_url( $pgco_pf_logout ); ?>" class="pgco-pf-account-menu-item pgco-pf-account-menu-item--danger" data-pgco-pf-logout-link>
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<?php esc_html_e( 'خروج', 'pgco-proforma' ); ?>
			</a>
		</div>
	</div>

</div>
