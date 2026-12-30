<?php
/**
 * Reusable proforma cart icon button ([pgco_proforma_cart_icon]).
 */
defined( 'ABSPATH' ) || exit;
$pgco_pf_count = (int) self::count_items();
?>
<button type="button" class="pgco-pf-cart-icon-btn" data-pgco-pf-open-drawer aria-label="<?php esc_attr_e( 'سبد پیش‌فاکتور', 'pgco-proforma' ); ?>">
	<span class="pgco-pf-cart-icon-svg" aria-hidden="true">
		<svg viewBox="0 0 24 24" width="22" height="22" fill="none" xmlns="http://www.w3.org/2000/svg">
			<path d="M3 4h1.8l1.2 2M7 6h13l-1.6 8.2a2 2 0 0 1-2 1.6H8.9a2 2 0 0 1-2-1.65L5 6Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
			<circle cx="9.5" cy="20" r="1.5" fill="currentColor"/>
			<circle cx="16.5" cy="20" r="1.5" fill="currentColor"/>
		</svg>
	</span>
	<span class="pgco-pf-cart-icon-badge" data-pgco-pf-cart-count="<?php echo $pgco_pf_count; ?>"><?php echo $pgco_pf_count; ?></span>
</button>
