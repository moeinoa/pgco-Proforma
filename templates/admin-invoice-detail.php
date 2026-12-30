<?php
/**
 * Admin screen: modern single invoice detail with editable line items, status, and internal note.
 */
defined( 'ABSPATH' ) || exit;

$inv_id     = (int) $invoice['id'];
$status     = (string) ( $invoice['status'] ?? 'pending' );
$view_url   = PGCO_PF_Invoice::invoice_url( (string) ( $invoice['access_token'] ?? '' ) );
$list_url   = admin_url( 'admin.php?page=' . PGCO_PF_Admin::MENU_SLUG );
$msg_key    = isset( $_GET['pgco_pf_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['pgco_pf_msg'] ) ) : '';
$msg_labels = [
	'status_updated' => __( 'وضعیت پیش‌فاکتور به‌روزرسانی شد.', 'pgco-proforma' ),
	'note_saved'     => __( 'یادداشت داخلی ذخیره شد.', 'pgco-proforma' ),
	'item_updated'   => __( 'ردیف با موفقیت ویرایش و جمع کل مجدداً محاسبه شد.', 'pgco-proforma' ),
	'item_deleted'   => __( 'ردیف حذف و جمع کل مجدداً محاسبه شد.', 'pgco-proforma' ),
];
?>
<div class="wrap pgco-pf-admin" dir="rtl">

	<div class="pgco-pf-admin-header">
		<div>
			<h1 class="pgco-pf-admin-title">
				<?php echo esc_html( sprintf( __( 'جزئیات پیش‌فاکتور %s', 'pgco-proforma' ), (string) $invoice['invoice_number'] ) ); ?>
			</h1>
			<p class="pgco-pf-admin-subtitle">
				<span class="pgco-pf-badge pgco-pf-badge--<?php echo esc_attr( $status ); ?>">
					<?php echo esc_html( PGCO_PF_Helpers::invoice_status_label( $status ) ); ?>
				</span>
			</p>
		</div>
		<div class="pgco-pf-admin-actions">
			<a href="<?php echo esc_url( $list_url ); ?>" class="pgco-pf-btn"><?php esc_html_e( 'بازگشت به لیست', 'pgco-proforma' ); ?></a>
			<a href="<?php echo esc_url( $view_url ); ?>" class="pgco-pf-btn pgco-pf-btn--primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'مشاهده / چاپ پیش‌فاکتور', 'pgco-proforma' ); ?></a>
		</div>
	</div>

	<?php if ( $msg_key && isset( $msg_labels[ $msg_key ] ) ) : ?>
		<div class="pgco-pf-notice"><?php echo esc_html( $msg_labels[ $msg_key ] ); ?></div>
	<?php endif; ?>

	<div class="pgco-pf-detail-grid">
		<div class="pgco-pf-card" style="margin-bottom:0;">
			<h2 class="pgco-pf-card-title"><?php esc_html_e( 'خلاصه سند', 'pgco-proforma' ); ?></h2>
			<dl class="pgco-pf-meta-list">
				<dt><?php esc_html_e( 'خریدار', 'pgco-proforma' ); ?></dt>
				<dd><?php echo esc_html( (string) $invoice['buyer_name'] ); ?></dd>
				<dt><?php esc_html_e( 'شماره موبایل', 'pgco-proforma' ); ?></dt>
				<dd><span dir="ltr"><?php echo esc_html( (string) $invoice['buyer_phone'] ); ?></span></dd>
				<dt><?php esc_html_e( 'تاریخ صدور', 'pgco-proforma' ); ?></dt>
				<dd><?php echo esc_html( PGCO_PF_Helpers::format_jalali_date( (string) $invoice['created_at'] ) . ' — ' . PGCO_PF_Helpers::format_time( (string) $invoice['created_at'] ) ); ?></dd>
				<dt><?php esc_html_e( 'جمع اقلام', 'pgco-proforma' ); ?></dt>
				<dd><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $invoice['subtotal'], true ) ); ?></dd>
				<dt><?php esc_html_e( 'ارزش افزوده', 'pgco-proforma' ); ?></dt>
				<dd><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $invoice['vat_amount'], true ) ); ?></dd>
				<dt><?php esc_html_e( 'مبلغ کل', 'pgco-proforma' ); ?></dt>
				<dd style="color:#d71a20;font-size:15px;"><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $invoice['total'], true ) ); ?></dd>
			</dl>
		</div>

		<div class="pgco-pf-card" style="margin-bottom:0;">
			<h2 class="pgco-pf-card-title"><?php esc_html_e( 'وضعیت و یادداشت داخلی', 'pgco-proforma' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pgco-pf-inline-status" style="margin-bottom:14px;width:100%;">
				<input type="hidden" name="action" value="pgco_pf_update_status">
				<input type="hidden" name="invoice_id" value="<?php echo $inv_id; ?>">
				<?php wp_nonce_field( 'pgco_pf_update_status_' . $inv_id ); ?>
				<select name="status" class="pgco-pf-select" style="flex:1 1 auto;">
					<?php foreach ( PGCO_PF_Helpers::allowed_statuses() as $st ) : ?>
						<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $status, $st ); ?>>
							<?php echo esc_html( PGCO_PF_Helpers::invoice_status_label( $st ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="pgco-pf-btn pgco-pf-btn--primary"><?php esc_html_e( 'ثبت وضعیت', 'pgco-proforma' ); ?></button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pgco_pf_update_note">
				<input type="hidden" name="invoice_id" value="<?php echo $inv_id; ?>">
				<?php wp_nonce_field( 'pgco_pf_update_note_' . $inv_id ); ?>
				<textarea name="admin_note" rows="4" class="pgco-pf-textarea" style="width:100%;margin-bottom:10px;" placeholder="<?php esc_attr_e( 'یادداشت داخلی (فقط برای مدیران قابل مشاهده است)…', 'pgco-proforma' ); ?>"><?php echo esc_textarea( (string) ( $invoice['admin_note'] ?? '' ) ); ?></textarea>
				<button type="submit" class="pgco-pf-btn"><?php esc_html_e( 'ذخیره یادداشت', 'pgco-proforma' ); ?></button>
			</form>
		</div>
	</div>

	<div class="pgco-pf-card pgco-pf-table-card">
		<div style="padding:16px 20px 0;">
			<h2 class="pgco-pf-card-title" style="margin-bottom:0;border-bottom:0;"><?php esc_html_e( 'اقلام پیش‌فاکتور (قابل ویرایش)', 'pgco-proforma' ); ?></h2>
		</div>
		<div class="pgco-pf-table-scroll">
			<table class="pgco-pf-table">
				<thead>
					<tr>
						<th class="is-right"><?php esc_html_e( 'شرح کالا', 'pgco-proforma' ); ?></th>
						<th style="width:120px;"><?php esc_html_e( 'واحد', 'pgco-proforma' ); ?></th>
						<th style="width:110px;"><?php esc_html_e( 'مقدار', 'pgco-proforma' ); ?></th>
						<th style="width:140px;"><?php esc_html_e( 'فی (تومان)', 'pgco-proforma' ); ?></th>
						<th style="width:140px;"><?php esc_html_e( 'جمع ردیف', 'pgco-proforma' ); ?></th>
						<th style="width:120px;"><?php esc_html_e( 'عملیات', 'pgco-proforma' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $item ) :
						$item_id = (int) $item['id'];
						$form_id = 'pgco-pf-item-' . $item_id;
						?>
						<tr>
							<td class="is-right">
								<form id="<?php echo esc_attr( $form_id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="pgco_pf_update_item">
									<input type="hidden" name="invoice_id" value="<?php echo $inv_id; ?>">
									<input type="hidden" name="item_id" value="<?php echo $item_id; ?>">
									<?php wp_nonce_field( 'pgco_pf_update_item_' . $item_id ); ?>
								</form>
								<input type="text" form="<?php echo esc_attr( $form_id ); ?>" name="description" value="<?php echo esc_attr( (string) $item['description'] ); ?>" class="pgco-pf-input" style="width:100%;">
							</td>
							<td>
								<select form="<?php echo esc_attr( $form_id ); ?>" name="unit" class="pgco-pf-select" style="width:100%;">
									<?php foreach ( PGCO_PF_Helpers::allowed_units() as $u ) : ?>
										<option value="<?php echo esc_attr( $u ); ?>" <?php selected( (string) $item['unit'], $u ); ?>>
											<?php echo esc_html( PGCO_PF_Helpers::unit_label( $u ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
							<td><input type="text" form="<?php echo esc_attr( $form_id ); ?>" name="quantity" value="<?php echo esc_attr( (string) (float) $item['quantity'] ); ?>" class="pgco-pf-input" style="width:100%;text-align:center;" dir="ltr"></td>
							<td><input type="text" form="<?php echo esc_attr( $form_id ); ?>" name="unit_price" value="<?php echo esc_attr( (string) (int) $item['unit_price'] ); ?>" class="pgco-pf-input" style="width:100%;text-align:center;" dir="ltr"></td>
							<td><strong><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $item['line_total'] ) ); ?></strong></td>
							<td>
								<div class="pgco-pf-row-actions">
									<button type="submit" form="<?php echo esc_attr( $form_id ); ?>" class="pgco-pf-btn pgco-pf-btn--sm pgco-pf-btn--primary"><?php esc_html_e( 'ذخیره', 'pgco-proforma' ); ?></button>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('این ردیف حذف شود؟');" style="margin:0;">
										<input type="hidden" name="action" value="pgco_pf_delete_item">
										<input type="hidden" name="invoice_id" value="<?php echo $inv_id; ?>">
										<input type="hidden" name="item_id" value="<?php echo $item_id; ?>">
										<?php wp_nonce_field( 'pgco_pf_delete_item_' . $item_id ); ?>
										<button type="submit" class="pgco-pf-btn pgco-pf-btn--danger pgco-pf-btn--icon" title="<?php esc_attr_e( 'حذف ردیف', 'pgco-proforma' ); ?>">
											<span class="dashicons dashicons-trash"></span>
										</button>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

</div>
