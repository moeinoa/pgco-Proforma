<?php
/**
 * Full proforma cart page template ([pgco_proforma_cart]).
 * Body content is always hydrated via AJAX so page caches never store stale carts.
 */
defined( 'ABSPATH' ) || exit;
$pgco_pf_count = (int) self::count_items();
?>
<div class="pgco-pf-cart-wrap" data-pgco-pf-cart-root="page" data-price-processed="1">
	<div class="pgco-pf-cart-head">
		<div class="pgco-pf-drawer-title-wrap">
			<h2 class="pgco-pf-cart-title"><?php esc_html_e( 'اقلام انتخاب‌شده', 'pgco-proforma' ); ?></h2>
			<span class="pgco-pf-drawer-count" data-pgco-pf-cart-count="<?php echo $pgco_pf_count; ?>"><?php echo $pgco_pf_count; ?></span>
		</div>
		<button type="button" class="pgco-pf-clear-btn" data-pgco-pf-clear-cart hidden>
			<?php esc_html_e( 'پاک کردن سبد', 'pgco-proforma' ); ?>
		</button>
	</div>

	<div class="pgco-pf-cart-body" data-pgco-pf-cart-body>
		<p class="pgco-pf-cart-loading"><?php esc_html_e( 'در حال بارگذاری…', 'pgco-proforma' ); ?></p>
	</div>

	<div class="pgco-pf-cart-footer" data-pgco-pf-cart-footer data-price-processed="1" hidden>
		<p class="pgco-pf-cart-vat-note pgco-pf-cart-footer-note" data-price-processed="1">
			<?php esc_html_e( 'مبالغ فوق بدون احتساب مالیات بر ارزش افزوده است و در سند پیش‌فاکتور نهایی محاسبه می‌شود.', 'pgco-proforma' ); ?>
		</p>
		<div class="pgco-pf-cart-footer-box">
			<div class="pgco-pf-cart-total-inline">
				<span class="pgco-pf-cart-total-label"><?php esc_html_e( 'جمع کل اقلام', 'pgco-proforma' ); ?></span>
				<span class="pgco-pf-cart-total-value"><span data-pgco-pf-cart-total></span> <?php esc_html_e( 'تومان', 'pgco-proforma' ); ?></span>
			</div>
			<button type="button" class="pgco-pf-checkout-btn" data-pgco-pf-issue-invoice>
				<?php esc_html_e( 'صدور پیش‌فاکتور', 'pgco-proforma' ); ?>
			</button>
		</div>
		<p class="pgco-pf-cart-issue-msg" data-pgco-pf-issue-msg role="status" aria-live="polite"></p>
	</div>
</div>
