<?php
/**
 * Login / sign-up modal — injected once into wp_footer.
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="pgco-pf-modal-overlay" data-pgco-pf-auth-overlay hidden></div>

<div class="pgco-pf-modal pgco-pf-auth-modal" data-pgco-pf-auth-modal role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="pgco-pf-auth-modal-title">
	<div class="pgco-pf-modal-header">
		<h3 class="pgco-pf-modal-title" id="pgco-pf-auth-modal-title" data-pgco-pf-auth-modal-title>
			<?php esc_html_e( 'ورود / ثبت‌نام', 'pgco-proforma' ); ?>
		</h3>
		<button type="button" class="pgco-pf-modal-close" data-pgco-pf-auth-close aria-label="<?php esc_attr_e( 'بستن', 'pgco-proforma' ); ?>">
			<svg viewBox="0 0 24 24" width="18" height="18" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
			</svg>
		</button>
	</div>

	<div class="pgco-pf-modal-body">
		<?php PGCO_PF_Auth::render_auth_form(); ?>
	</div>
</div>
