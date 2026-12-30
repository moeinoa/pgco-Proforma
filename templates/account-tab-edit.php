<?php
/**
 * Account tab: edit combined name and OTP-verified mobile number change.
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="pgco-pf-edit-grid">

	<section class="pgco-pf-edit-card">
		<h3><?php esc_html_e( 'ویرایش نام و نام خانوادگی / نام شرکت', 'pgco-proforma' ); ?></h3>
		<form class="pgco-pf-edit-form" data-pgco-pf-edit-name-form novalidate>
			<div class="pgco-pf-auth-field">
				<label for="pgco-pf-edit-full-name"><?php esc_html_e( 'نام و نام خانوادگی / نام شرکت', 'pgco-proforma' ); ?></label>
				<input type="text" id="pgco-pf-edit-full-name" name="full_name"
					value="<?php echo esc_attr( (string) $user->display_name ); ?>" required>
			</div>
			<p class="pgco-pf-acc-msg" data-pgco-pf-name-msg role="status" aria-live="polite" hidden></p>
			<button type="submit" class="pgco-pf-auth-submit"><?php esc_html_e( 'ذخیره تغییرات', 'pgco-proforma' ); ?></button>
		</form>
	</section>

	<section class="pgco-pf-edit-card">
		<h3><?php esc_html_e( 'تغییر شماره موبایل', 'pgco-proforma' ); ?></h3>
		<form class="pgco-pf-edit-form" data-pgco-pf-edit-mobile-form novalidate>
			<div class="pgco-pf-auth-field">
				<label for="pgco-pf-new-mobile"><?php esc_html_e( 'شماره موبایل جدید', 'pgco-proforma' ); ?></label>
				<input type="tel" id="pgco-pf-new-mobile" name="mobile" inputmode="numeric" dir="ltr"
					placeholder="0912xxxxxxx" required data-pgco-pf-new-mobile>
			</div>

			<div class="pgco-pf-auth-field" data-pgco-pf-mobile-code-wrap hidden>
				<label for="pgco-pf-mobile-code"><?php esc_html_e( 'کد تأیید ۵ رقمی', 'pgco-proforma' ); ?></label>
				<input type="text" id="pgco-pf-mobile-code" name="code" inputmode="numeric" dir="ltr"
					maxlength="5" placeholder="•••••" class="pgco-pf-auth-code-input" data-pgco-pf-mobile-code>
			</div>

			<p class="pgco-pf-acc-msg" data-pgco-pf-mobile-msg role="status" aria-live="polite" hidden></p>

			<button type="submit" class="pgco-pf-auth-submit" data-pgco-pf-mobile-submit>
				<?php esc_html_e( 'ارسال کد تأیید', 'pgco-proforma' ); ?>
			</button>
		</form>
	</section>

</div>
