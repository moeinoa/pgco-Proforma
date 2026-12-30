<?php
/**
 * Two-step OTP login / signup form (mobile + optional combined name -> 5-digit code).
 * Used both inside templates/auth-modal.php and standalone via [pgco_proforma_login].
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="pgco-pf-auth-wrap" data-pgco-pf-auth-root data-price-processed="1">

	<!-- Step 1: mobile number (+ combined name for new users) -->
	<form class="pgco-pf-auth-step" data-pgco-pf-auth-step="mobile" novalidate>
		<p class="pgco-pf-auth-intro">
			<?php esc_html_e( 'برای ورود یا ثبت‌نام، شماره موبایل خود را وارد کنید.', 'pgco-proforma' ); ?>
		</p>

		<div class="pgco-pf-auth-field">
			<label for="pgco-pf-auth-mobile"><?php esc_html_e( 'شماره موبایل', 'pgco-proforma' ); ?></label>
			<input type="tel" id="pgco-pf-auth-mobile" name="mobile" inputmode="numeric" dir="ltr"
				placeholder="0912xxxxxxx" autocomplete="tel" required data-pgco-pf-auth-mobile>
		</div>

		<div class="pgco-pf-auth-name-wrap" data-pgco-pf-auth-name-fields hidden>
			<p class="pgco-pf-auth-hint">
				<?php esc_html_e( 'شماره شما ثبت نشده است؛ برای ساخت حساب، نام خود یا شرکت را وارد کنید.', 'pgco-proforma' ); ?>
			</p>
			<div class="pgco-pf-auth-field">
				<label for="pgco-pf-auth-full-name"><?php esc_html_e( 'نام و نام خانوادگی / نام شرکت', 'pgco-proforma' ); ?></label>
				<input type="text" id="pgco-pf-auth-full-name" name="full_name" autocomplete="name"
					placeholder="<?php esc_attr_e( 'مثلاً: علی رضایی یا شرکت فولاد پارس', 'pgco-proforma' ); ?>"
					data-pgco-pf-auth-full-name>
			</div>
		</div>

		<p class="pgco-pf-auth-error" data-pgco-pf-auth-error-mobile role="alert" hidden></p>

		<button type="submit" class="pgco-pf-auth-submit" data-pgco-pf-auth-send-code>
			<span class="pgco-pf-auth-btn-label"><?php esc_html_e( 'ادامه و دریافت کد', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-auth-spinner" aria-hidden="true"></span>
		</button>
	</form>

	<!-- Step 2: 5-digit OTP verification -->
	<form class="pgco-pf-auth-step" data-pgco-pf-auth-step="code" hidden novalidate>
		<button type="button" class="pgco-pf-auth-back" data-pgco-pf-auth-back>
			<svg viewBox="0 0 24 24" width="16" height="16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M9 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
			<?php esc_html_e( 'ویرایش شماره موبایل', 'pgco-proforma' ); ?>
		</button>

		<p class="pgco-pf-auth-code-hint">
			<?php esc_html_e( 'کد تأیید ۵ رقمی به شماره زیر ارسال شد:', 'pgco-proforma' ); ?>
			<strong dir="ltr" data-pgco-pf-auth-mobile-display></strong>
		</p>

		<div class="pgco-pf-auth-field">
			<label for="pgco-pf-auth-code"><?php esc_html_e( 'کد تأیید', 'pgco-proforma' ); ?></label>
			<input type="text" id="pgco-pf-auth-code" name="code" inputmode="numeric" dir="ltr"
				maxlength="5" autocomplete="one-time-code" placeholder="•••••" required
				class="pgco-pf-auth-code-input" data-pgco-pf-auth-code>
		</div>

		<p class="pgco-pf-auth-error" data-pgco-pf-auth-error-code role="alert" hidden></p>

		<button type="submit" class="pgco-pf-auth-submit" data-pgco-pf-auth-verify-code>
			<span class="pgco-pf-auth-btn-label"><?php esc_html_e( 'تأیید و ورود', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-auth-spinner" aria-hidden="true"></span>
		</button>

		<button type="button" class="pgco-pf-auth-resend" data-pgco-pf-auth-resend disabled>
			<?php esc_html_e( 'ارسال مجدد کد', 'pgco-proforma' ); ?>
			(<span data-pgco-pf-auth-resend-timer>02:00</span>)
		</button>
	</form>

	<!-- Step 3: success -->
	<div class="pgco-pf-auth-step pgco-pf-auth-step-success" data-pgco-pf-auth-step="success" hidden>
		<div class="pgco-pf-auth-success-icon" aria-hidden="true">
			<svg viewBox="0 0 24 24" width="28" height="28" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
		</div>
		<p class="pgco-pf-auth-success-msg" data-pgco-pf-auth-success-message>
			<?php esc_html_e( 'ورود با موفقیت انجام شد.', 'pgco-proforma' ); ?>
		</p>
	</div>

</div>
