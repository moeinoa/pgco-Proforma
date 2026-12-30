<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_DB
 *
 * All database schema management and CRUD queries for PGCO Proforma.
 * Uses dedicated wp_pgco_pf_* tables so it never conflicts with pgco-tables
 * or WordPress core tables.
 */
class PGCO_PF_DB {

	public static function table_invoices(): string {
		global $wpdb;
		return $wpdb->prefix . 'pgco_pf_invoices';
	}

	public static function table_items(): string {
		global $wpdb;
		return $wpdb->prefix . 'pgco_pf_invoice_items';
	}

	public static function table_otp(): string {
		global $wpdb;
		return $wpdb->prefix . 'pgco_pf_otp_requests';
	}

	/* ── Schema install & idempotent column guarantee ─────────────────────── */

	public static function install(): void {
		global $wpdb;
		$charset  = $wpdb->get_charset_collate();
		$invoices = self::table_invoices();
		$items    = self::table_items();
		$otp      = self::table_otp();

		$sql_invoices = "CREATE TABLE IF NOT EXISTS {$invoices} (
			id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			invoice_number VARCHAR(50)     NOT NULL,
			seq_number     BIGINT UNSIGNED NOT NULL,
			jalali_year    SMALLINT UNSIGNED NOT NULL,
			user_id        BIGINT UNSIGNED NOT NULL,
			buyer_name     VARCHAR(190)    NOT NULL,
			buyer_phone    VARCHAR(20)     NOT NULL,
			subtotal       BIGINT UNSIGNED NOT NULL DEFAULT 0,
			vat_rate       DECIMAL(5,4)    NOT NULL DEFAULT 0.1000,
			vat_amount     BIGINT UNSIGNED NOT NULL DEFAULT 0,
			total          BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status         VARCHAR(20)     NOT NULL DEFAULT 'pending',
			access_token   VARCHAR(64)     NULL,
			valid_until    DATETIME        NULL,
			admin_note     TEXT            NULL,
			created_at     DATETIME        NOT NULL,
			reviewed_at    DATETIME        NULL,
			reviewed_by    BIGINT UNSIGNED NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uniq_invoice_number (invoice_number),
			UNIQUE KEY uniq_access_token (access_token),
			KEY idx_user_id (user_id),
			KEY idx_status (status),
			KEY idx_created (created_at)
		) $charset;";

		$sql_items = "CREATE TABLE IF NOT EXISTS {$items} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			invoice_id      BIGINT UNSIGNED NOT NULL,
			source_table_id BIGINT UNSIGNED NULL,
			source_row_hash VARCHAR(64)     NULL,
			product_code    VARCHAR(100)    NULL,
			description     VARCHAR(500)    NOT NULL,
			unit            VARCHAR(20)     NOT NULL,
			quantity        DECIMAL(14,3)   NOT NULL,
			unit_price      BIGINT UNSIGNED NOT NULL,
			line_total      BIGINT UNSIGNED NOT NULL,
			sort_order      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			created_at      DATETIME        NOT NULL,
			PRIMARY KEY (id),
			KEY idx_invoice_id (invoice_id),
			KEY idx_source_table_id (source_table_id)
		) $charset;";

		$sql_otp = "CREATE TABLE IF NOT EXISTS {$otp} (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			mobile       VARCHAR(20)     NOT NULL,
			code_hash    VARCHAR(255)    NOT NULL,
			pending_name VARCHAR(190)    NULL,
			attempts     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			expires_at   DATETIME        NOT NULL,
			consumed_at  DATETIME        NULL,
			ip_address   VARCHAR(45)     NULL,
			created_at   DATETIME        NOT NULL,
			PRIMARY KEY (id),
			KEY idx_mobile (mobile),
			KEY idx_created (created_at)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_invoices );
		dbDelta( $sql_items );
		dbDelta( $sql_otp );

		self::ensure_schema_columns();
	}

	/**
	 * Explicit idempotent ALTER TABLE checks for columns that dbDelta() may
	 * silently skip on already-existing tables.
	 */
	private static function ensure_schema_columns(): void {
		global $wpdb;
		$invoices = self::table_invoices();

		$columns = [
			'vat_rate'     => "ADD COLUMN vat_rate DECIMAL(5,4) NOT NULL DEFAULT 0.1000 AFTER subtotal",
			'vat_amount'   => "ADD COLUMN vat_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER vat_rate",
			'access_token' => "ADD COLUMN access_token VARCHAR(64) NULL AFTER status",
			'valid_until'  => "ADD COLUMN valid_until DATETIME NULL AFTER access_token",
		];

		foreach ( $columns as $col_name => $alter_clause ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s',
					DB_NAME,
					$invoices,
					$col_name
				)
			);

			if ( (int) $exists === 0 ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and static DDL clause
				$wpdb->query( "ALTER TABLE {$invoices} {$alter_clause}" );
			}
		}

		$key_exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND INDEX_NAME = 'uniq_access_token'",
				DB_NAME,
				$invoices
			)
		);

		if ( (int) $key_exists === 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$invoices} ADD UNIQUE KEY uniq_access_token (access_token)" );
		}
	}

	/* ── Timezone-safe Gregorian timestamps (immune to jdate filters) ─────── */

	public static function site_time_now(): string {
		return ( new DateTime( 'now', wp_timezone() ) )->format( 'Y-m-d H:i:s' );
	}

	public static function site_time_ago( int $seconds ): string {
		$dt = new DateTime( 'now', wp_timezone() );
		$dt->setTimestamp( time() - $seconds );
		return $dt->format( 'Y-m-d H:i:s' );
	}

	public static function site_time_ahead( int $seconds ): string {
		$dt = new DateTime( 'now', wp_timezone() );
		$dt->setTimestamp( time() + $seconds );
		return $dt->format( 'Y-m-d H:i:s' );
	}

	/* ── Atomic global invoice sequence counter ───────────────────────────── */

	public static function get_next_seq_number(): int {
		global $wpdb;
		$option_name = 'pgco_pf_invoice_seq';

		$exists = $wpdb->get_var(
			$wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $option_name )
		);

		if ( ! $exists ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')",
					$option_name
				)
			);
		}

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( option_value + 1 ) WHERE option_name = %s",
				$option_name
			)
		);

		return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
	}

	/* ── Invoice CRUD ─────────────────────────────────────────────────────── */

	public static function insert_invoice( array $data ): int {
		global $wpdb;

		$subtotal   = isset( $data['subtotal'] ) ? (int) $data['subtotal'] : 0;
		$vat_rate   = isset( $data['vat_rate'] ) ? (float) $data['vat_rate'] : 0.10;
		$vat_amount = isset( $data['vat_amount'] ) ? (int) $data['vat_amount'] : (int) round( $subtotal * $vat_rate );
		$total      = isset( $data['total'] ) ? (int) $data['total'] : ( $subtotal + $vat_amount );

		$wpdb->insert(
			self::table_invoices(),
			[
				'invoice_number' => (string) $data['invoice_number'],
				'seq_number'     => (int) $data['seq_number'],
				'jalali_year'    => (int) $data['jalali_year'],
				'user_id'        => (int) $data['user_id'],
				'buyer_name'     => (string) $data['buyer_name'],
				'buyer_phone'    => (string) $data['buyer_phone'],
				'subtotal'       => $subtotal,
				'vat_rate'       => $vat_rate,
				'vat_amount'     => $vat_amount,
				'total'          => $total,
				'status'         => (string) ( $data['status'] ?? 'pending' ),
				'access_token'   => $data['access_token'] ?? null,
				'valid_until'    => $data['valid_until'] ?? null,
				'admin_note'     => $data['admin_note'] ?? null,
				'created_at'     => self::site_time_now(),
			],
			[ '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%f', '%d', '%d', '%s', '%s', '%s', '%s', '%s' ]
		);

		return (int) $wpdb->insert_id;
	}

	public static function get_invoice( int $id ): ?array {
		global $wpdb;
		$table = self::table_invoices();
		$row   = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		);
		return $row ?: null;
	}

	public static function get_invoices_for_user( int $user_id ): array {
		global $wpdb;
		$table = self::table_invoices();
		return (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC", $user_id ),
			ARRAY_A
		);
	}

	public static function get_invoice_by_token( string $token ): ?array {
		global $wpdb;
		$table = self::table_invoices();
		$row   = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE access_token = %s", $token ),
			ARRAY_A
		);
		return $row ?: null;
	}

	/**
	 * Summary KPI counts and total amount for the admin dashboard header.
	 *
	 * @return array{all:int,pending:int,approved:int,rejected:int,expired:int,total_amount:int}
	 */
	public static function get_invoice_stats(): array {
		global $wpdb;
		$table = self::table_invoices();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS amt FROM {$table} GROUP BY status", ARRAY_A );

		$stats = [
			'all'          => 0,
			'pending'      => 0,
			'approved'     => 0,
			'rejected'     => 0,
			'expired'      => 0,
			'total_amount' => 0,
		];

		foreach ( $rows as $row ) {
			$st  = (string) ( $row['status'] ?? '' );
			$cnt = (int) ( $row['cnt'] ?? 0 );
			$amt = (int) ( $row['amt'] ?? 0 );
			$stats['all']          += $cnt;
			$stats['total_amount'] += $amt;
			if ( isset( $stats[ $st ] ) ) {
				$stats[ $st ] = $cnt;
			}
		}

		return $stats;
	}

	/**
	 * Fetch invoices for admin listing with filtering, search, date range and pagination.
	 *
	 * @param array{status?:string,search?:string,date_from?:string,date_to?:string,per_page?:int,paged?:int} $args
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function get_all_invoices( array $args = [] ): array {
		global $wpdb;

		$status    = trim( (string) ( $args['status'] ?? '' ) );
		$search    = trim( (string) ( $args['search'] ?? '' ) );
		$date_from = trim( (string) ( $args['date_from'] ?? '' ) );
		$date_to   = trim( (string) ( $args['date_to'] ?? '' ) );
		$per_page  = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$paged     = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$offset    = ( $paged - 1 ) * $per_page;

		$table      = self::table_invoices();
		$conditions = [];
		$params     = [];

		if ( $status !== '' ) {
			$conditions[] = 'status = %s';
			$params[]     = $status;
		}

		if ( $search !== '' ) {
			$like         = '%' . $wpdb->esc_like( $search ) . '%';
			$conditions[] = '(invoice_number LIKE %s OR buyer_name LIKE %s OR buyer_phone LIKE %s)';
			$params[]     = $like;
			$params[]     = $like;
			$params[]     = $like;
		}

		if ( $date_from !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
			$conditions[] = 'created_at >= %s';
			$params[]     = $date_from . ' 00:00:00';
		}

		if ( $date_to !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
			$conditions[] = 'created_at <= %s';
			$params[]     = $date_to . ' 23:59:59';
		}

		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_sql = "SELECT COUNT(*) FROM {$table} {$where}";
		$total     = (int) ( $params
			? $wpdb->get_var( $wpdb->prepare( $total_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_var( $total_sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$list_sql    = "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, [ $per_page, $offset ] );
		$items       = (array) $wpdb->get_results(
			$wpdb->prepare( $list_sql, $list_params ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);

		return [
			'items' => $items,
			'total' => $total,
		];
	}

	public static function update_invoice_status( int $id, string $status, int $reviewer_user_id, ?string $admin_note = null ): bool {
		global $wpdb;

		$data = [
			'status'      => $status,
			'reviewed_at' => self::site_time_now(),
			'reviewed_by' => $reviewer_user_id,
		];
		$formats = [ '%s', '%s', '%d' ];

		if ( $admin_note !== null ) {
			$data['admin_note'] = $admin_note;
			$formats[]          = '%s';
		}

		$result = $wpdb->update( self::table_invoices(), $data, [ 'id' => $id ], $formats, [ '%d' ] );
		return $result !== false;
	}

	public static function update_invoice_note( int $id, string $admin_note ): bool {
		global $wpdb;
		$result = $wpdb->update(
			self::table_invoices(),
			[ 'admin_note' => $admin_note ],
			[ 'id' => $id ],
			[ '%s' ],
			[ '%d' ]
		);
		return $result !== false;
	}

	public static function delete_invoice( int $invoice_id ): bool {
		global $wpdb;
		$wpdb->delete( self::table_items(), [ 'invoice_id' => $invoice_id ], [ '%d' ] );
		$result = $wpdb->delete( self::table_invoices(), [ 'id' => $invoice_id ], [ '%d' ] );
		return $result !== false;
	}

	/**
	 * Recompute subtotal, vat_amount, and total using the invoice's own stored vat_rate
	 * so historical invoices keep the exact VAT rate they were issued with.
	 */
	public static function recalculate_invoice_totals( int $invoice_id ): void {
		global $wpdb;
		$invoices = self::table_invoices();
		$items    = self::table_items();

		$invoice = self::get_invoice( $invoice_id );
		if ( ! $invoice ) {
			return;
		}

		$subtotal = (float) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT COALESCE(SUM(line_total), 0) FROM {$items} WHERE invoice_id = %d", $invoice_id )
		);

		$vat_rate   = isset( $invoice['vat_rate'] ) ? (float) $invoice['vat_rate'] : 0.10;
		$vat_amount = (int) round( $subtotal * $vat_rate );
		$total      = (int) round( $subtotal ) + $vat_amount;

		$wpdb->update(
			$invoices,
			[
				'subtotal'   => (int) round( $subtotal ),
				'vat_amount' => $vat_amount,
				'total'      => $total,
			],
			[ 'id' => $invoice_id ],
			[ '%d', '%d', '%d' ],
			[ '%d' ]
		);
	}

	/* ── Invoice item CRUD ────────────────────────────────────────────────── */

	public static function insert_item( array $data ): int {
		global $wpdb;

		$wpdb->insert(
			self::table_items(),
			[
				'invoice_id'      => (int) $data['invoice_id'],
				'source_table_id' => isset( $data['source_table_id'] ) && $data['source_table_id'] ? (int) $data['source_table_id'] : null,
				'source_row_hash' => $data['source_row_hash'] ?? null,
				'product_code'    => $data['product_code'] ?? null,
				'description'     => (string) $data['description'],
				'unit'            => (string) $data['unit'],
				'quantity'        => (float) $data['quantity'],
				'unit_price'      => (int) $data['unit_price'],
				'line_total'      => (int) $data['line_total'],
				'sort_order'      => (int) ( $data['sort_order'] ?? 0 ),
				'created_at'      => self::site_time_now(),
			],
			[ '%d', '%d', '%s', '%s', '%s', '%s', '%f', '%d', '%d', '%d', '%s' ]
		);

		return (int) $wpdb->insert_id;
	}

	public static function get_item( int $item_id ): ?array {
		global $wpdb;
		$table = self::table_items();
		$row   = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $item_id ),
			ARRAY_A
		);
		return $row ?: null;
	}

	public static function get_items_for_invoice( int $invoice_id ): array {
		global $wpdb;
		$table = self::table_items();
		return (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE invoice_id = %d ORDER BY sort_order ASC, id ASC", $invoice_id ),
			ARRAY_A
		);
	}

	public static function update_item( int $item_id, array $data ): bool {
		global $wpdb;

		$quantity   = (float) $data['quantity'];
		$unit_price = (int) $data['unit_price'];
		$line_total = (int) round( $quantity * $unit_price );

		$result = $wpdb->update(
			self::table_items(),
			[
				'description' => (string) $data['description'],
				'unit'        => (string) $data['unit'],
				'quantity'    => $quantity,
				'unit_price'  => $unit_price,
				'line_total'  => $line_total,
			],
			[ 'id' => $item_id ],
			[ '%s', '%s', '%f', '%d', '%d' ],
			[ '%d' ]
		);

		return $result !== false;
	}

	public static function delete_item( int $item_id ): bool {
		global $wpdb;
		$result = $wpdb->delete( self::table_items(), [ 'id' => $item_id ], [ '%d' ] );
		return $result !== false;
	}

	/* ── OTP request CRUD ─────────────────────────────────────────────────── */

	public static function insert_otp( array $data ): int {
		global $wpdb;

		$wpdb->insert(
			self::table_otp(),
			[
				'mobile'       => (string) $data['mobile'],
				'code_hash'    => (string) $data['code_hash'],
				'pending_name' => $data['pending_name'] ?? null,
				'attempts'     => 0,
				'expires_at'   => (string) $data['expires_at'],
				'ip_address'   => $data['ip_address'] ?? null,
				'created_at'   => self::site_time_now(),
			],
			[ '%s', '%s', '%s', '%d', '%s', '%s', '%s' ]
		);

		return (int) $wpdb->insert_id;
	}

	public static function get_latest_active_otp( string $mobile ): ?array {
		global $wpdb;
		$table = self::table_otp();
		$row   = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE mobile = %s AND consumed_at IS NULL ORDER BY id DESC LIMIT 1", $mobile ),
			ARRAY_A
		);
		return $row ?: null;
	}

	public static function count_recent_otp_requests( string $mobile, int $minutes ): int {
		global $wpdb;
		$table  = self::table_otp();
		$cutoff = self::site_time_ago( $minutes * MINUTE_IN_SECONDS );
		return (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE mobile = %s AND created_at >= %s", $mobile, $cutoff )
		);
	}

	public static function delete_otp( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table_otp(), [ 'id' => $id ], [ '%d' ] );
	}

	public static function increment_otp_attempts( int $id ): void {
		global $wpdb;
		$table = self::table_otp();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET attempts = attempts + 1 WHERE id = %d", $id ) );
	}

	public static function mark_otp_consumed( int $id ): void {
		global $wpdb;
		$wpdb->update(
			self::table_otp(),
			[ 'consumed_at' => self::site_time_now() ],
			[ 'id' => $id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/* ── Daily housekeeping ───────────────────────────────────────────────── */

	public static function cleanup_expired(): void {
		global $wpdb;
		$otp    = self::table_otp();
		$cutoff = self::site_time_ago( 7 * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$otp} WHERE created_at < %s", $cutoff ) );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value = %s",
				$wpdb->esc_like( 'pgco_pf_cart_guest_' ) . '%',
				'a:0:{}'
			)
		);
	}
}
