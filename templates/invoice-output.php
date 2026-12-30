<?php
/**
 * Standalone printable / PDF-ready proforma invoice HTML document.
 * Rendered via `?pgco_proforma=<access_token>` without the site theme wrapper.
 */
defined( 'ABSPATH' ) || exit;

$pgco_pf_data = PGCO_PF_Invoice::get_render_data();
if ( ! $pgco_pf_data ) {
	return;
}

$invoice     = $pgco_pf_data['invoice'];
$items       = $pgco_pf_data['items'];
$seller      = PGCO_PF_Invoice::get_seller_info();
$notice_text = PGCO_PF_Invoice::get_notice_text();
$footer_text = PGCO_PF_Invoice::get_footer_text();

$status       = (string) ( $invoice['status'] ?? 'pending' );
$status_label = PGCO_PF_Helpers::invoice_status_label( $status );
$vat_rate     = isset( $invoice['vat_rate'] ) ? (float) $invoice['vat_rate'] : 0.10;
$vat_percent  = PGCO_PF_Helpers::to_persian_digits( rtrim( rtrim( number_format( $vat_rate * 100, 1, '.', '' ), '0' ), '.' ) );
$subtotal     = (float) ( $invoice['subtotal'] ?? 0 );
$vat_amount   = (float) ( $invoice['vat_amount'] ?? round( $subtotal * $vat_rate ) );
$total        = (float) ( $invoice['total'] ?? ( $subtotal + $vat_amount ) );
$issue_date   = PGCO_PF_Helpers::format_jalali_date( (string) ( $invoice['created_at'] ?? '' ) );
$issue_time   = PGCO_PF_Helpers::format_time( (string) ( $invoice['created_at'] ?? '' ) );
$valid_date   = ! empty( $invoice['valid_until'] ) ? PGCO_PF_Helpers::format_jalali_date( (string) $invoice['valid_until'] ) : '';
$valid_time   = ! empty( $invoice['valid_until'] ) ? PGCO_PF_Helpers::format_time( (string) $invoice['valid_until'] ) : '';
$font_url     = get_stylesheet_directory_uri() . '/fonts/IRANSansXV.woff2';
$has_font     = is_readable( get_stylesheet_directory() . '/fonts/IRANSansXV.woff2' );
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( (string) $invoice['invoice_number'] . ' — ' . $seller['name'] ); ?></title>
<style>
<?php if ( $has_font ) : ?>
@font-face {
	font-family: 'PGCO';
	src: url('<?php echo esc_url( $font_url ); ?>') format('woff2');
	font-display: swap;
}
<?php endif; ?>
:root {
	--pgco-inv-primary: #d71a20;
	--pgco-inv-primary-dark: #ac151a;
	--pgco-inv-text: #1f2937;
	--pgco-inv-muted: #5b6472;
	--pgco-inv-border: #e5e7eb;
	--pgco-inv-soft: #f8fafc;
}
* { box-sizing: border-box; }
body {
	font-family: <?php echo $has_font ? "'PGCO', " : ''; ?>Tahoma, system-ui, sans-serif;
	color: var(--pgco-inv-text);
	background: #f1f5f9;
	margin: 0;
	padding: 24px 16px 40px;
}
.pgco-inv-actions {
	max-width: 860px;
	margin: 0 auto 14px;
	display: flex;
	align-items: center;
	gap: 10px;
	flex-wrap: wrap;
}
.pgco-inv-btn {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	min-height: 40px;
	padding: 8px 16px;
	border-radius: 8px;
	border: 1px solid var(--pgco-inv-border);
	background: #fff;
	color: var(--pgco-inv-text);
	font-family: inherit;
	font-size: 13.5px;
	font-weight: 700;
	text-decoration: none;
	cursor: pointer;
}
.pgco-inv-btn--primary {
	background: var(--pgco-inv-primary);
	border-color: var(--pgco-inv-primary);
	color: #fff;
}
.pgco-inv-btn--primary:hover { background: var(--pgco-inv-primary-dark); }
.pgco-inv-btn:hover { opacity: 0.92; }
.pgco-inv-sheet {
	position: relative;
	max-width: 860px;
	margin: 0 auto;
	background: #fff;
	border: 1px solid var(--pgco-inv-border);
	border-radius: 14px;
	padding: 28px 32px;
	box-shadow: 0 10px 30px rgb(15 23 42 / 0.08);
	overflow: hidden;
}
.pgco-inv-watermark {
	position: absolute;
	top: 50%;
	left: 50%;
	transform: translate(-50%, -50%) rotate(-30deg);
	width: 130%;
	text-align: center;
	font-size: clamp(46px, 9.5vw, 92px);
	font-weight: 900;
	letter-spacing: 2px;
	line-height: 1.1;
	white-space: nowrap;
	pointer-events: none;
	user-select: none;
	z-index: 2;
}
.pgco-inv-watermark--pending { color: rgb(180 83 9 / 0.08); }
.pgco-inv-watermark--approved { color: rgb(22 163 74 / 0.08); }
.pgco-inv-watermark--rejected { color: rgb(215 26 32 / 0.09); }
.pgco-inv-watermark--expired { color: rgb(51 65 85 / 0.09); }
.pgco-inv-notice {
	margin-bottom: 18px;
	padding: 10px 14px;
	border: 1px solid #fde68a;
	border-radius: 8px;
	background: #fffbeb;
	color: #92400e;
	font-size: 12.5px;
	line-height: 1.6;
}
.pgco-inv-header {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 20px;
	padding-bottom: 16px;
	margin-bottom: 20px;
	border-bottom: 3px solid var(--pgco-inv-primary);
	flex-wrap: nowrap;
}
.pgco-inv-brand {
	flex: 1 1 auto;
	min-width: 0;
	display: flex;
	align-items: center;
	gap: 12px;
	text-align: right;
}
.pgco-inv-logo { max-height: 48px; max-width: 150px; width: auto; height: auto; }
.pgco-inv-brand h1 { margin: 0; font-size: 20px; font-weight: 800; color: var(--pgco-inv-text); }
.pgco-inv-subtitle { margin: 4px 0 0; font-size: 13.5px; color: var(--pgco-inv-muted); }
.pgco-inv-meta {
	flex: 0 0 auto;
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	text-align: left;
	font-size: 12.5px;
	color: var(--pgco-inv-muted);
	line-height: 1.8;
}
.pgco-inv-meta strong { display: block; font-size: 15.5px; color: var(--pgco-inv-text); }
.pgco-inv-status {
	display: inline-block;
	margin-top: 6px;
	padding: 3px 10px;
	border-radius: 999px;
	font-size: 11.5px;
	font-weight: 700;
}
.pgco-inv-status--pending { background: #fef3c7; color: #92400e; }
.pgco-inv-status--approved { background: #dcfce7; color: #166534; }
.pgco-inv-status--rejected { background: #fee2e2; color: #991b1b; }
.pgco-inv-status--expired { background: #e2e8f0; color: #334155; }
.pgco-inv-parties {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 14px;
	margin-bottom: 20px;
}
.pgco-inv-party {
	padding: 14px 16px;
	border: 1px solid var(--pgco-inv-border);
	border-radius: 10px;
	background: var(--pgco-inv-soft);
}
.pgco-inv-party h3 { margin: 0 0 6px; font-size: 12px; color: var(--pgco-inv-muted); font-weight: 700; }
.pgco-inv-party p { margin: 2px 0; font-size: 13.5px; font-weight: 600; color: var(--pgco-inv-text); text-align: right; }
.pgco-inv-party .pgco-inv-party-sub { font-weight: 400; font-size: 12.5px; color: var(--pgco-inv-muted); text-align: right; }
.pgco-inv-table-wrap { overflow-x: auto; margin-bottom: 20px; }
table.pgco-inv-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
}
.pgco-inv-table th, .pgco-inv-table td {
	border: 1px solid var(--pgco-inv-border);
	padding: 9px 10px;
	text-align: center;
	vertical-align: middle;
}
.pgco-inv-table th {
	background: var(--pgco-inv-soft);
	font-weight: 700;
	white-space: nowrap;
}
.pgco-inv-table th:nth-child(2),
.pgco-inv-table td.pgco-inv-desc { text-align: right; min-width: 220px; }
.pgco-inv-code { display: block; font-size: 11.5px; color: var(--pgco-inv-muted); margin-top: 2px; }
.pgco-inv-bottom {
	display: flex;
	align-items: flex-end;
	justify-content: space-between;
	gap: 20px;
	flex-wrap: wrap;
}
.pgco-inv-stamp-wrap { text-align: center; }
.pgco-inv-stamp { max-height: 110px; max-width: 180px; width: auto; height: auto; opacity: 0.92; }
.pgco-inv-totals {
	margin-inline-start: auto;
	min-width: 290px;
	border: 1px solid var(--pgco-inv-border);
	border-radius: 10px;
	padding: 12px 16px;
	background: var(--pgco-inv-soft);
}
.pgco-inv-totals-row {
	display: flex;
	justify-content: space-between;
	gap: 18px;
	padding: 6px 0;
	font-size: 13.5px;
}
.pgco-inv-totals-row.is-total {
	margin-top: 6px;
	padding-top: 10px;
	border-top: 2px solid var(--pgco-inv-primary);
	font-size: 16px;
	font-weight: 800;
	color: var(--pgco-inv-primary-dark);
}
.pgco-inv-footer {
	margin-top: 20px;
	padding-top: 14px;
	border-top: 1px solid var(--pgco-inv-border);
	font-size: 12.5px;
	line-height: 1.7;
	color: var(--pgco-inv-muted);
}
@media (max-width: 640px) {
	.pgco-inv-actions .pgco-inv-btn { flex: 1 1 auto; justify-content: center; font-size: 12.5px; padding: 8px 12px; }
	.pgco-inv-sheet { padding: 18px 14px; }
	.pgco-inv-header { flex-wrap: wrap; }
	.pgco-inv-logo { max-height: 36px; }
	.pgco-inv-brand h1 { font-size: 16px; }
	.pgco-inv-parties { grid-template-columns: 1fr; }
	.pgco-inv-table th, .pgco-inv-table td { padding: 7px 6px; font-size: 12px; }
	.pgco-inv-totals { width: 100%; min-width: 0; }
	.pgco-inv-meta { align-items: flex-start; text-align: right; }
}
@media print {
	@page { size: A4; margin: 12mm; }
	body {
		background: #fff;
		padding: 0;
		-webkit-print-color-adjust: exact;
		print-color-adjust: exact;
	}
	.pgco-inv-actions { display: none !important; }
	.pgco-inv-sheet { border: none; box-shadow: none; padding: 0; max-width: none; }
	.pgco-inv-header { flex-wrap: nowrap; gap: 14px; }
	.pgco-inv-logo { max-height: 40px; }
	.pgco-inv-brand h1 { font-size: 16px; line-height: 1.4; }
	.pgco-inv-parties { grid-template-columns: 1fr 1fr; }
	.pgco-inv-table { font-size: 12px; }
	.pgco-inv-table tr, .pgco-inv-bottom, .pgco-inv-party { break-inside: avoid; }
	.pgco-inv-watermark { font-size: 84px; }
}
</style>
<?php do_action( 'pgco_pf_invoice_output_head', $invoice ); ?>
</head>
<body>

<div class="pgco-inv-actions">
	<button type="button" class="pgco-inv-btn pgco-inv-btn--primary" onclick="window.print()">چاپ / ذخیره PDF</button>
	<button type="button" class="pgco-inv-btn" id="pgco-inv-copy-btn">کپی لینک پیش‌فاکتور</button>
	<a class="pgco-inv-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>">بازگشت به سایت</a>
</div>

<main class="pgco-inv-sheet">
	<div class="pgco-inv-watermark pgco-inv-watermark--<?php echo esc_attr( $status ); ?>" aria-hidden="true"><?php echo esc_html( $status_label ); ?></div>

	<?php if ( $notice_text !== '' ) : ?>
		<div class="pgco-inv-notice"><?php echo esc_html( $notice_text ); ?></div>
	<?php endif; ?>

	<header class="pgco-inv-header">
		<div class="pgco-inv-brand">
			<?php if ( $seller['logo_url'] !== '' ) : ?>
				<img src="<?php echo esc_url( $seller['logo_url'] ); ?>" alt="<?php echo esc_attr( $seller['name'] ); ?>" class="pgco-inv-logo">
			<?php endif; ?>
			<div>
				<h1><?php echo esc_html( $seller['name'] ); ?></h1>
				<p class="pgco-inv-subtitle">پیش‌فاکتور فروش</p>
			</div>
		</div>

		<div class="pgco-inv-meta">
			<strong dir="ltr"><?php echo esc_html( (string) $invoice['invoice_number'] ); ?></strong>
			<div>تاریخ صدور: <?php echo esc_html( $issue_date ); ?><?php echo $issue_time !== '' ? ' — ' . esc_html( $issue_time ) : ''; ?></div>
			<?php if ( $valid_date !== '' ) : ?>
				<div>اعتبار تا: <?php echo esc_html( $valid_date ); ?><?php echo $valid_time !== '' ? ' — ' . esc_html( $valid_time ) : ''; ?></div>
			<?php endif; ?>
			<span class="pgco-inv-status pgco-inv-status--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_label ); ?></span>
		</div>
	</header>

	<section class="pgco-inv-parties">
		<div class="pgco-inv-party">
			<h3>مشخصات فروشنده</h3>
			<p><?php echo esc_html( $seller['name'] ); ?></p>
			<?php if ( $seller['phone'] !== '' ) : ?>
				<p class="pgco-inv-party-sub"><span dir="ltr"><?php echo esc_html( $seller['phone'] ); ?></span></p>
			<?php endif; ?>
			<?php if ( $seller['address'] !== '' ) : ?>
				<p class="pgco-inv-party-sub"><?php echo esc_html( $seller['address'] ); ?></p>
			<?php endif; ?>
		</div>
		<div class="pgco-inv-party">
			<h3>مشخصات خریدار</h3>
			<p><?php echo esc_html( (string) $invoice['buyer_name'] ); ?></p>
			<?php if ( ! empty( $invoice['buyer_phone'] ) ) : ?>
				<p class="pgco-inv-party-sub"><span dir="ltr"><?php echo esc_html( (string) $invoice['buyer_phone'] ); ?></span></p>
			<?php endif; ?>
		</div>
	</section>

	<div class="pgco-inv-table-wrap">
		<table class="pgco-inv-table">
			<thead>
				<tr>
					<th>ردیف</th>
					<th>شرح کالا</th>
					<th>واحد</th>
					<th>مقدار</th>
					<th>فی (تومان)</th>
					<th>مبلغ کل (تومان)</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $idx => $item ) : ?>
					<tr>
						<td><?php echo esc_html( PGCO_PF_Helpers::to_persian_digits( (string) ( $idx + 1 ) ) ); ?></td>
						<td class="pgco-inv-desc">
							<?php echo esc_html( (string) $item['description'] ); ?>
							<?php if ( ! empty( $item['product_code'] ) ) : ?>
								<span class="pgco-inv-code">کد: <?php echo esc_html( (string) $item['product_code'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( PGCO_PF_Helpers::unit_label( (string) $item['unit'] ) ); ?></td>
						<td><?php echo esc_html( PGCO_PF_Helpers::format_quantity( (float) $item['quantity'] ) ); ?></td>
						<td><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $item['unit_price'] ) ); ?></td>
						<td><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $item['line_total'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<section class="pgco-inv-bottom">
		<?php if ( $seller['stamp_url'] !== '' ) : ?>
			<div class="pgco-inv-stamp-wrap">
				<img src="<?php echo esc_url( $seller['stamp_url'] ); ?>" alt="مهر و امضا" class="pgco-inv-stamp">
			</div>
		<?php endif; ?>

		<div class="pgco-inv-totals">
			<div class="pgco-inv-totals-row">
				<span>جمع کل اقلام</span>
				<span><?php echo esc_html( PGCO_PF_Helpers::format_toman( $subtotal, true ) ); ?></span>
			</div>
			<?php if ( $vat_rate > 0 ) : ?>
				<div class="pgco-inv-totals-row">
					<span>مالیات بر ارزش افزوده (<?php echo esc_html( $vat_percent ); ?>٪)</span>
					<span><?php echo esc_html( PGCO_PF_Helpers::format_toman( $vat_amount, true ) ); ?></span>
				</div>
			<?php endif; ?>
			<div class="pgco-inv-totals-row is-total">
				<span>مبلغ قابل پرداخت</span>
				<span><?php echo esc_html( PGCO_PF_Helpers::format_toman( $total, true ) ); ?></span>
			</div>
		</div>
	</section>

	<?php if ( $footer_text !== '' ) : ?>
		<footer class="pgco-inv-footer"><?php echo wp_kses_post( wpautop( $footer_text ) ); ?></footer>
	<?php endif; ?>
</main>

<script>
(function () {
	var btn = document.getElementById('pgco-inv-copy-btn');
	if (!btn) return;
	var orig = btn.textContent;
	btn.addEventListener('click', function () {
		var url = window.location.href;
		function done() {
			btn.textContent = 'لینک کپی شد!';
			setTimeout(function () { btn.textContent = orig; }, 2000);
		}
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(done);
		} else {
			var inp = document.createElement('input');
			inp.value = url;
			document.body.appendChild(inp);
			inp.select();
			document.execCommand('copy');
			document.body.removeChild(inp);
			done();
		}
	});
})();
</script>
</body>
</html>
