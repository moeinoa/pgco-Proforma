<?php
/**
 * Admin screen: modern PGCO proforma invoices list with KPIs, status pills,
 * search, Jalali date range filter, inline status updates, delete & CSV export.
 */
defined( 'ABSPATH' ) || exit;

$pgco_pf_msgs = [
	'status_updated'  => __( 'وضعیت پیش‌فاکتور با موفقیت به‌روزرسانی شد.', 'pgco-proforma' ),
	'note_saved'      => __( 'یادداشت داخلی ذخیره شد.', 'pgco-proforma' ),
	'invoice_deleted' => __( 'پیش‌فاکتور با موفقیت حذف شد.', 'pgco-proforma' ),
];
$pgco_pf_msg_key    = isset( $_GET['pgco_pf_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['pgco_pf_msg'] ) ) : '';
$pgco_pf_base_url   = admin_url( 'admin.php?page=' . PGCO_PF_Admin::MENU_SLUG );
$pgco_pf_today_fa   = PGCO_PF_Helpers::to_english_digits( PGCO_PF_Helpers::today_jalali_display() );
$pgco_pf_export_url = wp_nonce_url(
	add_query_arg(
		[
			'action'    => 'pgco_pf_export_csv',
			'status'    => $status_filter,
			's'         => $search,
			'date_from' => $date_from,
			'date_to'   => $date_to,
		],
		admin_url( 'admin-post.php' )
	),
	'pgco_pf_export_csv'
);
$pgco_pf_stats = isset( $stats ) && is_array( $stats ) ? $stats : [
	'all'          => (int) $total_items,
	'pending'      => 0,
	'approved'     => 0,
	'rejected'     => 0,
	'expired'      => 0,
	'total_amount' => 0,
];
?>
<div class="wrap pgco-pf-admin" dir="rtl">

	<div class="pgco-pf-admin-header">
		<div>
			<h1 class="pgco-pf-admin-title"><?php esc_html_e( 'مدیریت پیش‌فاکتورهای پتروگرایش', 'pgco-proforma' ); ?></h1>
			<p class="pgco-pf-admin-subtitle"><?php esc_html_e( 'بررسی وضعیت، ویرایش اقلام، فیلتر بر اساس تاریخ شمسی و دریافت خروجی اکسل', 'pgco-proforma' ); ?></p>
		</div>
		<div class="pgco-pf-admin-actions">
			<a href="<?php echo esc_url( $pgco_pf_export_url ); ?>" class="pgco-pf-btn">
				<span class="dashicons dashicons-media-spreadsheet"></span>
				<?php esc_html_e( 'خروجی اکسل (CSV)', 'pgco-proforma' ); ?>
			</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PGCO_PF_Admin::SETTINGS_SLUG ) ); ?>" class="pgco-pf-btn pgco-pf-btn--primary">
					<span class="dashicons dashicons-admin-generic"></span>
					<?php esc_html_e( 'تنظیمات', 'pgco-proforma' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $pgco_pf_msg_key && isset( $pgco_pf_msgs[ $pgco_pf_msg_key ] ) ) : ?>
		<div class="pgco-pf-notice"><?php echo esc_html( $pgco_pf_msgs[ $pgco_pf_msg_key ] ); ?></div>
	<?php endif; ?>

	<div class="pgco-pf-kpi-grid">
		<div class="pgco-pf-kpi-card">
			<span class="pgco-pf-kpi-label"><?php esc_html_e( 'کل پیش‌فاکتورها', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-kpi-value"><?php echo esc_html( PGCO_PF_Helpers::to_persian_digits( (string) $pgco_pf_stats['all'] ) ); ?></span>
		</div>
		<div class="pgco-pf-kpi-card pgco-pf-kpi-card--pending">
			<span class="pgco-pf-kpi-label"><?php esc_html_e( 'در انتظار بررسی', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-kpi-value"><?php echo esc_html( PGCO_PF_Helpers::to_persian_digits( (string) $pgco_pf_stats['pending'] ) ); ?></span>
		</div>
		<div class="pgco-pf-kpi-card pgco-pf-kpi-card--approved">
			<span class="pgco-pf-kpi-label"><?php esc_html_e( 'تأیید شده', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-kpi-value"><?php echo esc_html( PGCO_PF_Helpers::to_persian_digits( (string) $pgco_pf_stats['approved'] ) ); ?></span>
		</div>
		<div class="pgco-pf-kpi-card pgco-pf-kpi-card--total">
			<span class="pgco-pf-kpi-label"><?php esc_html_e( 'مجموع کل مبالغ', 'pgco-proforma' ); ?></span>
			<span class="pgco-pf-kpi-value"><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $pgco_pf_stats['total_amount'], true ) ); ?></span>
		</div>
	</div>

	<div class="pgco-pf-status-pills">
		<a href="<?php echo esc_url( $pgco_pf_base_url ); ?>" class="pgco-pf-pill<?php echo $status_filter === '' ? ' is-active' : ''; ?>">
			<?php esc_html_e( 'همه', 'pgco-proforma' ); ?>
			<span class="pgco-pf-pill-count"><?php echo esc_html( PGCO_PF_Helpers::to_persian_digits( (string) $pgco_pf_stats['all'] ) ); ?></span>
		</a>
		<?php foreach ( PGCO_PF_Helpers::allowed_statuses() as $st ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'status', $st, $pgco_pf_base_url ) ); ?>"
				class="pgco-pf-pill<?php echo $status_filter === $st ? ' is-active' : ''; ?>">
				<?php echo esc_html( PGCO_PF_Helpers::invoice_status_label( $st ) ); ?>
				<span class="pgco-pf-pill-count"><?php echo esc_html( PGCO_PF_Helpers::to_persian_digits( (string) ( $pgco_pf_stats[ $st ] ?? 0 ) ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</div>

	<div class="pgco-pf-card">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="pgco-pf-filter-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( PGCO_PF_Admin::MENU_SLUG ); ?>">
			<?php if ( $status_filter !== '' ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
			<?php endif; ?>
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" class="pgco-pf-input pgco-pf-filter-search"
				placeholder="<?php esc_attr_e( 'جستجوی شماره سند، نام خریدار یا موبایل…', 'pgco-proforma' ); ?>">
			<label class="pgco-pf-date-group">
				<span><?php esc_html_e( 'از تاریخ (شمسی):', 'pgco-proforma' ); ?></span>
				<input type="text" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" class="pgco-pf-input" dir="ltr" inputmode="numeric" placeholder="1405/10/01" style="width:124px;">
			</label>
			<label class="pgco-pf-date-group">
				<span><?php esc_html_e( 'تا تاریخ (شمسی):', 'pgco-proforma' ); ?></span>
				<input type="text" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" class="pgco-pf-input" dir="ltr" inputmode="numeric" placeholder="<?php echo esc_attr( $pgco_pf_today_fa ); ?>" style="width:124px;">
			</label>
			<button type="submit" class="pgco-pf-btn pgco-pf-btn--primary"><?php esc_html_e( 'اعمال فیلتر', 'pgco-proforma' ); ?></button>
			<a href="<?php echo esc_url( $pgco_pf_base_url ); ?>" class="pgco-pf-btn"><?php esc_html_e( 'پاک کردن', 'pgco-proforma' ); ?></a>
		</form>
	</div>

	<div class="pgco-pf-card pgco-pf-table-card">
		<div class="pgco-pf-table-scroll">
			<table class="pgco-pf-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'شماره سند', 'pgco-proforma' ); ?></th>
						<th class="is-right"><?php esc_html_e( 'خریدار / موبایل', 'pgco-proforma' ); ?></th>
						<th><?php esc_html_e( 'تاریخ صدور', 'pgco-proforma' ); ?></th>
						<th><?php esc_html_e( 'مبلغ کل (تومان)', 'pgco-proforma' ); ?></th>
						<th><?php esc_html_e( 'وضعیت', 'pgco-proforma' ); ?></th>
						<th><?php esc_html_e( 'تغییر وضعیت', 'pgco-proforma' ); ?></th>
						<th><?php esc_html_e( 'عملیات', 'pgco-proforma' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $invoices ) ) : ?>
						<tr><td colspan="7" class="pgco-pf-empty-cell"><?php esc_html_e( 'هیچ پیش‌فاکتوری با این فیلتر یافت نشد.', 'pgco-proforma' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $invoices as $inv ) :
							$inv_id     = (int) $inv['id'];
							$status     = (string) ( $inv['status'] ?? 'pending' );
							$detail_url = add_query_arg(
								[
									'page'       => PGCO_PF_Admin::MENU_SLUG,
									'view'       => 'detail',
									'invoice_id' => $inv_id,
								],
								admin_url( 'admin.php' )
							);
							$view_url   = PGCO_PF_Invoice::invoice_url( (string) ( $inv['access_token'] ?? '' ) );
							?>
							<tr>
								<td><strong dir="ltr"><?php echo esc_html( (string) $inv['invoice_number'] ); ?></strong></td>
								<td class="is-right">
									<strong><?php echo esc_html( (string) $inv['buyer_name'] ); ?></strong>
									<span class="pgco-pf-sub"><span dir="ltr"><?php echo esc_html( (string) $inv['buyer_phone'] ); ?></span></span>
								</td>
								<td>
									<?php echo esc_html( PGCO_PF_Helpers::format_jalali_date( (string) $inv['created_at'] ) ); ?>
									<span class="pgco-pf-sub"><?php echo esc_html( PGCO_PF_Helpers::format_time( (string) $inv['created_at'] ) ); ?></span>
								</td>
								<td><strong><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $inv['total'] ) ); ?></strong></td>
								<td>
									<span class="pgco-pf-badge pgco-pf-badge--<?php echo esc_attr( $status ); ?>">
										<?php echo esc_html( PGCO_PF_Helpers::invoice_status_label( $status ) ); ?>
									</span>
								</td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pgco-pf-inline-status">
										<input type="hidden" name="action" value="pgco_pf_update_status">
										<input type="hidden" name="invoice_id" value="<?php echo $inv_id; ?>">
										<?php wp_nonce_field( 'pgco_pf_update_status_' . $inv_id ); ?>
										<select name="status" class="pgco-pf-select" style="min-height:30px;padding:2px 8px;font-size:12px;">
											<?php foreach ( PGCO_PF_Helpers::allowed_statuses() as $st ) : ?>
												<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $status, $st ); ?>>
													<?php echo esc_html( PGCO_PF_Helpers::invoice_status_label( $st ) ); ?>
												</option>
											<?php endforeach; ?>
										</select>
										<button type="submit" class="pgco-pf-btn pgco-pf-btn--sm"><?php esc_html_e( 'ثبت', 'pgco-proforma' ); ?></button>
									</form>
								</td>
								<td>
									<div class="pgco-pf-row-actions">
										<a href="<?php echo esc_url( $detail_url ); ?>" class="pgco-pf-btn pgco-pf-btn--sm pgco-pf-btn--primary"><?php esc_html_e( 'جزئیات', 'pgco-proforma' ); ?></a>
										<a href="<?php echo esc_url( $view_url ); ?>" class="pgco-pf-btn pgco-pf-btn--sm" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'چاپ', 'pgco-proforma' ); ?></a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('آیا از حذف دائمی این پیش‌فاکتور مطمئن هستید؟');" style="margin:0;">
											<input type="hidden" name="action" value="pgco_pf_delete_invoice">
											<input type="hidden" name="invoice_id" value="<?php echo $inv_id; ?>">
											<?php wp_nonce_field( 'pgco_pf_delete_invoice_' . $inv_id ); ?>
											<button type="submit" class="pgco-pf-btn pgco-pf-btn--danger pgco-pf-btn--icon" title="<?php esc_attr_e( 'حذف', 'pgco-proforma' ); ?>" aria-label="<?php esc_attr_e( 'حذف', 'pgco-proforma' ); ?>">
												<span class="dashicons dashicons-trash"></span>
											</button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="pgco-pf-pagination">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						[
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $paged,
							'total'     => $total_pages,
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						]
					)
				);
				?>
			</div>
		<?php endif; ?>
	</div>

</div>
