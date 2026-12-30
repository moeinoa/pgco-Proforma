<?php
/**
 * Slide-out proforma cart drawer — injected once into wp_footer.
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="pgco-pf-drawer-overlay" data-pgco-pf-drawer-overlay hidden></div>

<aside class="pgco-pf-drawer" data-pgco-pf-cart-root="drawer" data-pgco-pf-drawer role="dialog" aria-modal="true" aria-hidden="true" aria-label="<?php esc_attr_e( 'سبد پیش‌فاکتور', 'pgco-proforma' ); ?>">
	<div class="pgco-pf-drawer-header">
		<div class="pgco-pf-drawer-title-wrap">
			<h3 class="pgco-pf-drawer-title"><?php esc_html_e( 'سبد پیش‌فاکتور', 'pgco-proforma' ); ?></h3>
			<span class="pgco-pf-drawer-count" data-pgco-pf-cart-count="<?php echo (int) self::count_items(); ?>"><?php echo (int) self::count_items(); ?></span>
		</div>
		<button type="button" class="pgco-pf-drawer-close" data-pgco-pf-close-drawer aria-label="<?php esc_attr_e( 'بستن', 'pgco-proforma' ); ?>">
			<svg viewBox="0 0 24 24" width="18" height="18" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
			</svg>
		</button>
	</div>

	<div class="pgco-pf-drawer-body" data-pgco-pf-cart-body>
		<p class="pgco-pf-cart-loading"><?php esc_html_e( 'در حال بارگذاری…', 'pgco-proforma' ); ?></p>
	</div>

	<div class="pgco-pf-drawer-footer" data-pgco-pf-cart-footer data-price-processed="1" hidden>
		<div class="pgco-pf-cart-total-row">
			<span class="pgco-pf-cart-total-label"><?php esc_html_e( 'جمع کل', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-cart-total-value"><span data-pgco-pf-cart-total></span> <?php esc_html_e( 'تومان', 'pgco-proforma' ); ?></span>
		</div>
		<p class="pgco-pf-cart-vat-note" data-price-processed="1"><?php esc_html_e( 'بدون احتساب مالیات بر ارزش افزوده (در پیش‌فاکتور نهایی محاسبه می‌شود).', 'pgco-proforma' ); ?></p>
		<div class="pgco-pf-drawer-footer-actions">
			<a href="<?php echo esc_url( apply_filters( 'pgco_pf_cart_page_url', home_url( '/proforma-cart/' ) ) ); ?>" class="pgco-pf-view-cart-btn" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'مشاهده سبد کامل', 'pgco-proforma' ); ?>
			</a>
			<button type="button" class="pgco-pf-checkout-btn" data-pgco-pf-issue-invoice>
				<?php esc_html_e( 'صدور پیش‌فاکتور', 'pgco-proforma' ); ?>
			</button>
		</div>
		<p class="pgco-pf-cart-issue-msg" data-pgco-pf-issue-msg role="status" aria-live="polite"></p>
	</div>
</aside>
