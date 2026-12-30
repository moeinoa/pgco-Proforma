<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Helpers
 *
 * Shared Jalali date conversion, digit/number formatting, invoice numbering,
 * status labels, and measurement unit helpers. No external dependencies.
 */
class PGCO_PF_Helpers {

	/**
	 * Convert a Gregorian date to Jalali.
	 *
	 * @return array{0:int,1:int,2:int} [year, month, day]
	 */
	public static function gregorian_to_jalali( int $gy, int $gm, int $gd ): array {
		$g_d_m = [ 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 ];

		if ( $gy > 1600 ) {
			$jy  = 979;
			$gy -= 1600;
		} else {
			$jy  = 0;
			$gy -= 621;
		}

		$gy2  = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days = ( 365 * $gy )
			+ intdiv( $gy2 + 3, 4 )
			- intdiv( $gy2 + 99, 100 )
			+ intdiv( $gy2 + 399, 400 )
			- 80 + $gd + $g_d_m[ $gm - 1 ];

		$jy   += 33 * intdiv( $days, 12053 );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;

		if ( $days > 365 ) {
			$jy   += intdiv( $days - 1, 365 );
			$days  = ( $days - 1 ) % 365;
		}

		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}

		return [ $jy, $jm, $jd ];
	}

	/**
	 * Convert a Jalali date to Gregorian (standard pure-PHP algorithm).
	 *
	 * @return array{0:int,1:int,2:int} [year, month, day]
	 */
	public static function jalali_to_gregorian( int $jy, int $jm, int $jd ): array {
		if ( $jy > 979 ) {
			$gy  = 1600;
			$jy -= 979;
		} else {
			$gy  = 621;
		}

		$days = ( 365 * $jy )
			+ ( intdiv( $jy, 33 ) * 8 )
			+ intdiv( ( $jy % 33 ) + 3, 4 )
			+ 78 + $jd
			+ ( ( $jm < 7 ) ? ( ( $jm - 1 ) * 31 ) : ( ( ( $jm - 7 ) * 30 ) + 186 ) );

		$gy   += 400 * intdiv( $days, 146097 );
		$days %= 146097;
		if ( $days > 36524 ) {
			$gy   += 100 * intdiv( --$days, 36524 );
			$days %= 36524;
			if ( $days >= 365 ) {
				$days++;
			}
		}

		$gy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$gy   += intdiv( $days - 1, 365 );
			$days  = ( $days - 1 ) % 365;
		}

		$gd    = $days + 1;
		$sal_a = [
			0,
			31,
			( ( $gy % 4 === 0 && $gy % 100 !== 0 ) || ( $gy % 400 === 0 ) ) ? 29 : 28,
			31,
			30,
			31,
			30,
			31,
			31,
			30,
			31,
			30,
			31,
		];

		for ( $gm = 1; $gm <= 12; $gm++ ) {
			$v = $sal_a[ $gm ];
			if ( $gd <= $v ) {
				break;
			}
			$gd -= $v;
		}

		return [ $gy, $gm, $gd ];
	}

	/**
	 * Parse a Jalali date string (e.g. `1405/10/08` or `۱۴۰۵-۱۰-۰۸`) into Gregorian `YYYY-MM-DD`.
	 * Accepts Gregorian `YYYY-MM-DD` as fallback. Returns '' if invalid.
	 */
	public static function parse_jalali_to_gregorian_date( string $raw ): string {
		$clean = self::to_english_digits( trim( $raw ) );
		if ( ! preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $clean, $m ) ) {
			return '';
		}

		$y = (int) $m[1];
		$mo = (int) $m[2];
		$d = (int) $m[3];

		if ( $mo < 1 || $mo > 12 || $d < 1 || $d > 31 ) {
			return '';
		}

		if ( $y >= 1300 && $y <= 1500 ) {
			[ $gy, $gm, $gd ] = self::jalali_to_gregorian( $y, $mo, $d );
			return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
		}

		if ( $y >= 1900 && $y <= 2100 && checkdate( $mo, $d, $y ) ) {
			return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
		}

		return '';
	}

	/**
	 * Today's Jalali date using DateTime + wp_timezone() (immune to jdate filters).
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	public static function today_jalali(): array {
		$dt = new DateTime( 'now', wp_timezone() );
		return self::gregorian_to_jalali(
			(int) $dt->format( 'Y' ),
			(int) $dt->format( 'n' ),
			(int) $dt->format( 'j' )
		);
	}

	public static function today_jalali_display(): string {
		[ $jy, $jm, $jd ] = self::today_jalali();
		return self::to_persian_digits( sprintf( '%04d/%02d/%02d', $jy, $jm, $jd ) );
	}

	/**
	 * Format a MySQL Gregorian datetime string as a Jalali date (e.g. ۱۴۰۵/۱۰/۰۸).
	 * Parses YYYY-MM-DD directly so timezone conversions cannot shift the day.
	 */
	public static function format_jalali_date( string $mysql_datetime ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', trim( $mysql_datetime ), $m ) ) {
			return '';
		}
		[ $jy, $jm, $jd ] = self::gregorian_to_jalali( (int) $m[1], (int) $m[2], (int) $m[3] );
		return self::to_persian_digits( sprintf( '%04d/%02d/%02d', $jy, $jm, $jd ) );
	}

	/**
	 * Extract HH:MM:SS directly from a MySQL datetime string in Persian digits.
	 */
	public static function format_time( string $mysql_datetime ): string {
		if ( ! preg_match( '/(\d{2}):(\d{2}):(\d{2})/', trim( $mysql_datetime ), $m ) ) {
			return '';
		}
		return self::to_persian_digits( $m[1] . ':' . $m[2] . ':' . $m[3] );
	}

	public static function to_persian_digits( string $str ): string {
		return str_replace(
			[ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ],
			[ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ],
			$str
		);
	}

	public static function to_english_digits( string $str ): string {
		return str_replace(
			[ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ],
			[ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ],
			$str
		);
	}

	/**
	 * Parse Persian/Arabic/English numeric strings (with commas/separators) into float.
	 */
	public static function parse_number( string $raw ): ?float {
		$raw = trim( $raw );
		if ( $raw === '' ) {
			return null;
		}
		$clean = self::to_english_digits( $raw );
		$clean = str_replace( [ ',', '،', "\u{066C}", ' ', "\u{00A0}" ], '', $clean );
		$clean = str_replace( '٫', '.', $clean );
		return is_numeric( $clean ) ? (float) $clean : null;
	}

	/**
	 * Format an amount in Toman with thousands separators and Persian digits.
	 */
	public static function format_toman( float $amount, bool $with_unit = false ): string {
		$formatted = self::to_persian_digits( number_format( $amount, 0, '.', ',' ) );
		return $with_unit ? $formatted . ' تومان' : $formatted;
	}

	/**
	 * Format a quantity up to 3 decimal places, trimming trailing zeros/dot, in Persian digits.
	 */
	public static function format_quantity( float $qty ): string {
		$str = number_format( $qty, 3, '.', '' );
		$str = rtrim( $str, '0' );
		$str = rtrim( $str, '.' );
		if ( $str === '' || $str === '-0' ) {
			$str = '0';
		}
		return self::to_persian_digits( $str );
	}

	/**
	 * Build display invoice number: {Jalali year}/{prefix}/{4-digit zero-padded sequence}.
	 */
	public static function build_invoice_number( int $seq_number, int $jalali_year ): string {
		$prefix = (string) apply_filters( 'pgco_pf_invoice_number_prefix', 'P' );
		$padded = str_pad( (string) $seq_number, 4, '0', STR_PAD_LEFT );
		return sprintf( '%d/%s/%s', $jalali_year, $prefix, $padded );
	}

	/** @return array<int,string> */
	public static function allowed_statuses(): array {
		return [ 'pending', 'approved', 'rejected', 'expired' ];
	}

	public static function invoice_status_label( string $status ): string {
		$labels = [
			'pending'  => __( 'در انتظار بررسی', 'pgco-proforma' ),
			'approved' => __( 'تأیید شده', 'pgco-proforma' ),
			'rejected' => __( 'رد شده', 'pgco-proforma' ),
			'expired'  => __( 'ارجاع به تیم فروش', 'pgco-proforma' ),
		];
		return $labels[ $status ] ?? $status;
	}

	/** @return array<int,string> */
	public static function allowed_units(): array {
		$units = [ 'kg', 'shakhe', 'adad', 'meter', 'sheet', 'pack', 'ton' ];
		return (array) apply_filters( 'pgco_pf_allowed_units', $units );
	}

	public static function unit_label( string $unit ): string {
		$labels = [
			'kg'     => __( 'کیلوگرم', 'pgco-proforma' ),
			'shakhe' => __( 'شاخه', 'pgco-proforma' ),
			'adad'   => __( 'عدد', 'pgco-proforma' ),
			'meter'  => __( 'متر', 'pgco-proforma' ),
			'sheet'  => __( 'ورق', 'pgco-proforma' ),
			'pack'   => __( 'بسته', 'pgco-proforma' ),
			'ton'    => __( 'تن', 'pgco-proforma' ),
		];
		return $labels[ $unit ] ?? $unit;
	}

	public static function unit_allows_decimal( string $unit ): bool {
		return in_array( $unit, [ 'kg', 'meter', 'ton' ], true );
	}
}
