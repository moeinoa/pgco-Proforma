<?php
/**
 * Customer account page shell ([pgco_proforma_account]).
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="pgco-pf-account-wrap" data-pgco-pf-account-root data-price-processed="1">
	<header class="pgco-pf-account-head">
		<div>
			<h2 class="pgco-pf-account-title" data-pgco-pf-account-name><?php echo esc_html( (string) $user->display_name ); ?></h2>
			<?php if ( $mobile !== '' ) : ?>
				<p class="pgco-pf-account-mobile" data-pgco-pf-account-mobile><span dir="ltr"><?php echo esc_html( $mobile ); ?></span></p>
			<?php endif; ?>
		</div>
		<a href="<?php echo esc_url( $logout_url ); ?>" class="pgco-pf-account-logout"><?php esc_html_e( 'خروج از حساب', 'pgco-proforma' ); ?></a>
	</header>

	<nav class="pgco-pf-account-tabs" aria-label="<?php esc_attr_e( 'منوی حساب کاربری', 'pgco-proforma' ); ?>">
		<a href="<?php echo esc_url( remove_query_arg( 'tab', $account_url ) ); ?>"
			class="pgco-pf-account-tab<?php echo $tab === 'invoices' ? ' is-active' : ''; ?>">
			<?php esc_html_e( 'پیش‌فاکتورهای من', 'pgco-proforma' ); ?>
		</a>
		<a href="<?php echo esc_url( $cart_url ); ?>" class="pgco-pf-account-tab" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'سبد پیش‌فاکتور', 'pgco-proforma' ); ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'edit', $account_url ) ); ?>"
			class="pgco-pf-account-tab<?php echo $tab === 'edit' ? ' is-active' : ''; ?>">
			<?php esc_html_e( 'ویرایش اطلاعات', 'pgco-proforma' ); ?>
		</a>
	</nav>

	<div class="pgco-pf-account-panel">
		<?php
		if ( $tab === 'edit' ) {
			include PGCO_PF_DIR . 'templates/account-tab-edit.php';
		} else {
			include PGCO_PF_DIR . 'templates/account-tab-invoices.php';
		}
		?>
	</div>
</div>
