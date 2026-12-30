<?php
/**
 * Account tab: customer's own proforma invoices list + view/print + reorder.
 */
defined( 'ABSPATH' ) || exit;
?>
<?php if ( empty( $invoices ) ) : ?>
	<div class="pgco-pf-account-empty">
		<p class="pgco-pf-account-empty-title"><?php esc_html_e( 'هنوز پیش‌فاکتوری ثبت نکرده‌اید.', 'pgco-proforma' ); ?></p>
		<p class="pgco-pf-account-empty-hint"><?php esc_html_e( 'از جداول قیمت، اقلام موردنظر خود را به سبد اضافه کرده و پیش‌فاکتور صادر کنید.', 'pgco-proforma' ); ?></p>
	</div>
<?php else : ?>
	<div class="pgco-pf-account-table-wrap">
		<table class="pgco-pf-account-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'شماره پیش‌فاکتور', 'pgco-proforma' ); ?></th>
					<th><?php esc_html_e( 'تاریخ صدور', 'pgco-proforma' ); ?></th>
					<th><?php esc_html_e( 'مبلغ کل (تومان)', 'pgco-proforma' ); ?></th>
					<th><?php esc_html_e( 'وضعیت', 'pgco-proforma' ); ?></th>
					<th><?php esc_html_e( 'عملیات', 'pgco-proforma' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $invoices as $inv ) :
					$status       = (string) ( $inv['status'] ?? 'pending' );
					$status_label = PGCO_PF_Helpers::invoice_status_label( $status );
					$view_url     = PGCO_PF_Invoice::invoice_url( (string) ( $inv['access_token'] ?? '' ) );
					?>
					<tr>
						<td data-label="<?php esc_attr_e( 'شماره پیش‌فاکتور', 'pgco-proforma' ); ?>" data-price-processed="1"><strong dir="ltr"><?php echo esc_html( (string) $inv['invoice_number'] ); ?></strong></td>
						<td data-label="<?php esc_attr_e( 'تاریخ صدور', 'pgco-proforma' ); ?>" data-price-processed="1"><?php echo esc_html( PGCO_PF_Helpers::format_jalali_date( (string) $inv['created_at'] ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'مبلغ کل (تومان)', 'pgco-proforma' ); ?>" data-price-processed="1" class="pgco-pf-acc-total"><?php echo esc_html( PGCO_PF_Helpers::format_toman( (float) $inv['total'] ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'وضعیت', 'pgco-proforma' ); ?>" data-price-processed="1">
							<span class="pgco-pf-status-badge pgco-pf-status-badge--<?php echo esc_attr( $status ); ?>">
								<?php echo esc_html( $status_label ); ?>
							</span>
						</td>
						<td data-label="<?php esc_attr_e( 'عملیات', 'pgco-proforma' ); ?>" data-price-processed="1">
							<div class="pgco-pf-acc-actions">
								<a href="<?php echo esc_url( $view_url ); ?>" class="pgco-pf-acc-btn pgco-pf-acc-btn--primary" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( 'مشاهده / چاپ', 'pgco-proforma' ); ?>
								</a>
								<button type="button" class="pgco-pf-acc-btn" data-pgco-pf-reorder="<?php echo (int) $inv['id']; ?>">
									<?php esc_html_e( 'تکرار سفارش', 'pgco-proforma' ); ?>
								</button>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<p class="pgco-pf-acc-msg" data-pgco-pf-reorder-msg role="status" aria-live="polite" hidden></p>
<?php endif; ?>
