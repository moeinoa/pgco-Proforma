<?php
/**
 * Uninstall handler for PGCO Proforma.
 * Data is removed ONLY when the admin explicitly enabled `pgco_pf_delete_data_on_uninstall`.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'pgco_pf_daily_cleanup' );

if ( ! (bool) get_option( 'pgco_pf_delete_data_on_uninstall', false ) ) {
	return;
}

global $wpdb;

$tables = [
	$wpdb->prefix . 'pgco_pf_invoice_items',
	$wpdb->prefix . 'pgco_pf_invoices',
	$wpdb->prefix . 'pgco_pf_otp_requests',
];

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

remove_role( 'pgco_customer' );
remove_role( 'pgco_invoice_manager' );

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'pgco_pf_' ) . '%'
	)
);

delete_metadata( 'user', 0, 'pgco_pf_cart', '', true );
