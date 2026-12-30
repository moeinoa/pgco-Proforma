<?php
/**
 * Admin screen: modern tabbed PGCO Proforma settings + 1-click SMS test tool.
 */
defined( 'ABSPATH' ) || exit;

$pgco_pf_vat_pct = rtrim( rtrim( number_format( PGCO_PF_Invoice::get_vat_rate() * 100, 2, '.', '' ), '0' ), '.' );
?>
<div class="wrap pgco-pf-admin" dir="rtl">

	<div class="pgco-pf-admin-header">
		<div>
			<h1 class="pgco-pf-admin-title"><?php esc_html_e( 'تنظیمات پیش‌فاکتور پتروگرایش', 'pgco-proforma' ); ?></h1>
			<p class="pgco-pf-admin-subtitle"><?php esc_html_e( 'پیکربندی مشخصات فروشنده، سند چاپی، مالیات، پیامک و آدرس برگه‌ها', 'pgco-proforma' ); ?></p>
		</div>
		<div class="pgco-pf-admin-actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PGCO_PF_Admin::MENU_SLUG ) ); ?>" class="pgco-pf-btn"><?php esc_html_e( 'بازگشت به لیست پیش‌فاکتورها', 'pgco-proforma' ); ?></a>
		</div>
	</div>

	<div class="pgco-pf-card">
		<div class="pgco-pf-settings-tabs" role="tablist">
			<button type="button" class="pgco-pf-settings-tab is-active" data-pf-tab="seller"><?php esc_html_e( 'فروشنده و سند پیش‌فاکتور', 'pgco-proforma' ); ?></button>
			<button type="button" class="pgco-pf-settings-tab" data-pf-tab="sms"><?php esc_html_e( 'پیامک و اطلاع‌رسانی', 'pgco-proforma' ); ?></button>
			<button type="button" class="pgco-pf-settings-tab" data-pf-tab="pages"><?php esc_html_e( 'برگه‌ها و نگهداری', 'pgco-proforma' ); ?></button>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( PGCO_PF_Admin::SETTINGS_GROUP ); ?>

			<!-- Tab 1: Seller & Document -->
			<div class="pgco-pf-settings-panel" data-pf-panel="seller">
				<div class="pgco-pf-form-grid">
					<div class="pgco-pf-field">
						<label for="pgco_pf_seller_name"><?php esc_html_e( 'نام فروشنده', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_seller_name" name="pgco_pf_seller_name" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_seller_name', '' ) ); ?>" class="pgco-pf-input" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_store_phone"><?php esc_html_e( 'شماره تماس (دکمه تماس و سند)', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_store_phone" name="pgco_pf_store_phone" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_store_phone', '' ) ); ?>" class="pgco-pf-input" dir="ltr">
					</div>
					<div class="pgco-pf-field pgco-pf-field--full">
						<label for="pgco_pf_seller_address"><?php esc_html_e( 'آدرس فروشنده', 'pgco-proforma' ); ?></label>
						<textarea id="pgco_pf_seller_address" name="pgco_pf_seller_address" rows="2" class="pgco-pf-textarea"><?php echo esc_textarea( (string) get_option( 'pgco_pf_seller_address', '' ) ); ?></textarea>
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_invoice_logo"><?php esc_html_e( 'آدرس تصویر لوگو (اختیاری)', 'pgco-proforma' ); ?></label>
						<input type="url" id="pgco_pf_invoice_logo" name="pgco_pf_invoice_logo" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_invoice_logo', '' ) ); ?>" class="pgco-pf-input" dir="ltr">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_invoice_stamp"><?php esc_html_e( 'آدرس تصویر مهر و امضا (اختیاری)', 'pgco-proforma' ); ?></label>
						<input type="url" id="pgco_pf_invoice_stamp" name="pgco_pf_invoice_stamp" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_invoice_stamp', '' ) ); ?>" class="pgco-pf-input" dir="ltr">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_vat_rate"><?php esc_html_e( 'درصد مالیات بر ارزش افزوده (%)', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_vat_rate" name="pgco_pf_vat_rate" value="<?php echo esc_attr( $pgco_pf_vat_pct ); ?>" class="pgco-pf-input" dir="ltr">
						<p class="pgco-pf-help"><?php esc_html_e( 'مثلاً 10 برای ۱۰ درصد. تغییر این مقدار فقط روی پیش‌فاکتورهای جدید اثر می‌گذارد.', 'pgco-proforma' ); ?></p>
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_validity_hours"><?php esc_html_e( 'مدت اعتبار پیش‌فاکتور (ساعت)', 'pgco-proforma' ); ?></label>
						<input type="number" id="pgco_pf_validity_hours" name="pgco_pf_validity_hours" value="<?php echo esc_attr( (string) PGCO_PF_Invoice::get_validity_hours() ); ?>" class="pgco-pf-input" min="0" dir="ltr">
					</div>
					<div class="pgco-pf-field pgco-pf-field--full">
						<label for="pgco_pf_invoice_notice"><?php esc_html_e( 'متن هشدار بالای پیش‌فاکتور', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_invoice_notice" name="pgco_pf_invoice_notice" value="<?php echo esc_attr( PGCO_PF_Invoice::get_notice_text() ); ?>" class="pgco-pf-input">
					</div>
					<div class="pgco-pf-field pgco-pf-field--full">
						<label for="pgco_pf_invoice_footer"><?php esc_html_e( 'توضیحات پایانی پیش‌فاکتور', 'pgco-proforma' ); ?></label>
						<textarea id="pgco_pf_invoice_footer" name="pgco_pf_invoice_footer" rows="4" class="pgco-pf-textarea"><?php echo esc_textarea( PGCO_PF_Invoice::get_footer_text() ); ?></textarea>
					</div>
				</div>
			</div>

			<!-- Tab 2: SMS -->
			<div class="pgco-pf-settings-panel" data-pf-panel="sms" hidden>
				<p class="pgco-pf-help" style="margin-bottom:14px;"><?php esc_html_e( 'اگر فیلدهای فراپیامک خالی باشند، پلاگین به‌طور خودکار از تنظیمات پیامک قالب پتروگرایش استفاده می‌کند.', 'pgco-proforma' ); ?></p>
				<div class="pgco-pf-form-grid">
					<div class="pgco-pf-field">
						<label for="pgco_pf_sms_username"><?php esc_html_e( 'نام کاربری فراپیامک', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_sms_username" name="pgco_pf_sms_username" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_sms_username', '' ) ); ?>" class="pgco-pf-input" dir="ltr">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_sms_password"><?php esc_html_e( 'کلید API / رمز فراپیامک', 'pgco-proforma' ); ?></label>
						<input type="password" id="pgco_pf_sms_password" name="pgco_pf_sms_password" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_sms_password', '' ) ); ?>" class="pgco-pf-input" dir="ltr" autocomplete="new-password">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_sms_from"><?php esc_html_e( 'شماره خط فرستنده', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_sms_from" name="pgco_pf_sms_from" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_sms_from', '' ) ); ?>" class="pgco-pf-input" dir="ltr">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_admin_notify_mobile"><?php esc_html_e( 'موبایل ادمین برای پیامک پیش‌فاکتور جدید', 'pgco-proforma' ); ?></label>
						<input type="text" id="pgco_pf_admin_notify_mobile" name="pgco_pf_admin_notify_mobile" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_admin_notify_mobile', '' ) ); ?>" class="pgco-pf-input" dir="ltr" placeholder="0912xxxxxxx,0912yyyyyyy">
						<p class="pgco-pf-help"><?php esc_html_e( 'برای چند شماره با کاما جدا کنید.', 'pgco-proforma' ); ?></p>
					</div>
					<div class="pgco-pf-field pgco-pf-field--full">
						<label class="pgco-pf-switch-row">
							<input type="checkbox" name="pgco_pf_notify_customer_status" value="1" <?php checked( (int) get_option( 'pgco_pf_notify_customer_status', 0 ), 1 ); ?>>
							<span><?php esc_html_e( 'هنگام تأیید، رد یا ارجاع به تیم فروش، برای مشتری پیامک اطلاع‌رسانی ارسال شود.', 'pgco-proforma' ); ?></span>
						</label>
					</div>
				</div>

				<div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;">
					<h3 style="margin:0 0 10px;font-size:14px;"><?php esc_html_e( 'تست ارسال پیامک', 'pgco-proforma' ); ?></h3>
					<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
						<input type="tel" id="pgco-pf-test-sms-mobile" dir="ltr" placeholder="0912xxxxxxx" class="pgco-pf-input" style="min-width:220px;">
						<button type="button" id="pgco-pf-test-sms-btn" class="pgco-pf-btn"><?php esc_html_e( 'ارسال پیامک تست', 'pgco-proforma' ); ?></button>
						<span id="pgco-pf-test-sms-result" style="font-weight:600;font-size:13px;"></span>
					</div>
				</div>
			</div>

			<!-- Tab 3: Pages & Maintenance -->
			<div class="pgco-pf-settings-panel" data-pf-panel="pages" hidden>
				<div class="pgco-pf-form-grid">
					<div class="pgco-pf-field">
						<label for="pgco_pf_cart_page_url"><?php esc_html_e( 'آدرس برگه سبد پیش‌فاکتور', 'pgco-proforma' ); ?></label>
						<input type="url" id="pgco_pf_cart_page_url" name="pgco_pf_cart_page_url" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_cart_page_url', '' ) ); ?>" class="pgco-pf-input" dir="ltr" placeholder="<?php echo esc_attr( home_url( '/proforma-cart/' ) ); ?>">
					</div>
					<div class="pgco-pf-field">
						<label for="pgco_pf_account_page_url"><?php esc_html_e( 'آدرس برگه حساب کاربری', 'pgco-proforma' ); ?></label>
						<input type="url" id="pgco_pf_account_page_url" name="pgco_pf_account_page_url" value="<?php echo esc_attr( (string) get_option( 'pgco_pf_account_page_url', '' ) ); ?>" class="pgco-pf-input" dir="ltr" placeholder="<?php echo esc_attr( home_url( '/account/' ) ); ?>">
					</div>
					<div class="pgco-pf-field pgco-pf-field--full">
						<label class="pgco-pf-switch-row" style="border-color:#fecaca;background:#fef2f2;color:#991b1b;">
							<input type="checkbox" name="pgco_pf_delete_data_on_uninstall" value="1" <?php checked( (int) get_option( 'pgco_pf_delete_data_on_uninstall', 0 ), 1 ); ?>>
							<span><?php esc_html_e( 'هنگام حذف کامل افزونه از وردپرس، تمام جداول و پیش‌فاکتورها حذف شوند (خطرناک).', 'pgco-proforma' ); ?></span>
						</label>
					</div>
				</div>
			</div>

			<div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;display:flex;justify-content:flex-start;">
				<button type="submit" class="pgco-pf-btn pgco-pf-btn--primary" style="min-height:42px;padding:0 24px;">
					<?php esc_html_e( 'ذخیره تنظیمات', 'pgco-proforma' ); ?>
				</button>
			</div>
		</form>
	</div>

</div>

<script>
(function () {
	var tabs = document.querySelectorAll('.pgco-pf-settings-tab');
	var panels = document.querySelectorAll('.pgco-pf-settings-panel');
	tabs.forEach(function (tab) {
		tab.addEventListener('click', function () {
			var target = tab.getAttribute('data-pf-tab');
			tabs.forEach(function (t) { t.classList.toggle('is-active', t === tab); });
			panels.forEach(function (p) { p.hidden = p.getAttribute('data-pf-panel') !== target; });
		});
	});

	var btn = document.getElementById('pgco-pf-test-sms-btn');
	var inp = document.getElementById('pgco-pf-test-sms-mobile');
	var out = document.getElementById('pgco-pf-test-sms-result');
	if (!btn || !inp || !out) return;
	btn.addEventListener('click', function () {
		btn.disabled = true;
		out.textContent = 'در حال ارسال...';
		out.style.color = '#64748b';
		var body = new URLSearchParams({
			action: 'pgco_pf_admin_test_sms',
			nonce: '<?php echo esc_js( wp_create_nonce( 'pgco_pf_test_sms' ) ); ?>',
			mobile: inp.value.trim()
		});
		fetch('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (r) { return r.json(); }).then(function (res) {
			btn.disabled = false;
			out.textContent = (res && res.data && res.data.message) ? res.data.message : 'خطا در ارسال';
			out.style.color = (res && res.success) ? '#15803d' : '#d71a20';
		}).catch(function () {
			btn.disabled = false;
			out.textContent = 'خطا در ارتباط با سرور';
			out.style.color = '#d71a20';
		});
	});
})();
</script>
