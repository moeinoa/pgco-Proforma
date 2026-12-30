<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_Table_Integration
 *
 * Soft integration with pgco-tables through its action hooks:
 *   - pgco_tables_render_head_cells
 *   - pgco_tables_render_body_cells
 *   - pgco_tables_render_foot_cells
 *
 * Never calls any PGCO_Tables\* class directly. If pgco-tables is inactive,
 * this plugin still loads without errors.
 */
class PGCO_PF_Table_Integration {

	/** Cart-with-plus icon for the "افزودن به پیش‌فاکتور" button */
	public const ADD_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><path d="M3 4h1.8l1.2 2M7 6h13l-1.6 8.2a2 2 0 0 1-2 1.6H8.9a2 2 0 0 1-2-1.65L5 6Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9.5" cy="20" r="1.3" fill="currentColor"/><circle cx="16.5" cy="20" r="1.3" fill="currentColor"/><path d="M15 2v5M12.5 4.5h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';

	/** Checkmark icon for Phase 2 client-side add confirmation feedback */
	public const CHECK_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	/** Phone icon for the "تماس بگیرید" button */
	public const CONTACT_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><path d="M6.6 10.8c1.4 2.8 3.8 5.1 6.6 6.6l2.2-2.2c.3-.3.7-.4 1.1-.3 1.2.4 2.5.6 3.8.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1C10.9 21 3 13.1 3 3.7c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.6.6 3.8.1.4 0 .8-.3 1.1L6.6 10.8Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	/** @var array<string,array<string,mixed>> Per-request cache of analyzed header maps */
	private static array $header_map_cache = [];

	public static function init(): void {
		add_action( 'pgco_tables_render_head_cells', [ __CLASS__, 'render_head_cell' ], 10, 4 );
		add_action( 'pgco_tables_render_body_cells', [ __CLASS__, 'render_body_cell' ], 10, 7 );
		add_action( 'pgco_tables_render_foot_cells', [ __CLASS__, 'render_foot_cell' ], 10, 4 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
	}

	public static function enqueue_assets(): void {
		if ( ! class_exists( 'PGCO_Tables' ) ) {
			return;
		}
		wp_enqueue_style(
			'pgco-pf-table',
			PGCO_PF_URL . 'assets/css/pgco-pf-table.css',
			[],
			PGCO_PF_VERSION
		);
	}

	/**
	 * Determine whether the «خرید» action column should be rendered for this table.
	 */
	public static function is_table_enabled( int $post_id, array $table, array $options ): bool {
		if ( empty( $table['body'] ) || ! is_array( $table['body'] ) ) {
			return false;
		}
		$col_count = count( (array) ( $table['head'][0] ?? $table['body'][0] ?? [] ) );
		if ( $col_count === 0 ) {
			return false;
		}
		return (bool) apply_filters( 'pgco_pf_table_enabled', true, $post_id, $table, $options );
	}

	/**
	 * Render <th> for the «خرید» column in table header.
	 */
	public static function render_head_cell( int $post_id, array $table, array $options, array $row ): void {
		if ( ! self::is_table_enabled( $post_id, $table, $options ) ) {
			return;
		}
		echo '<th class="pgco-pf-col-header" data-pgco-action-col="1">' . esc_html__( 'خرید', 'pgco-proforma' ) . '</th>';
	}

	/**
	 * Render empty <th> placeholder in table footer.
	 */
	public static function render_foot_cell( int $post_id, array $table, array $options, array $row ): void {
		if ( ! self::is_table_enabled( $post_id, $table, $options ) ) {
			return;
		}
		echo '<th class="pgco-pf-col-foot" data-pgco-action-col="1"></th>';
	}

	/**
	 * Render <td> action cell («افزودن به پیش‌فاکتور» or «تماس بگیرید») for one body row.
	 *
	 * @param int[] $price_cols 1-based price column indexes configured in pgco-tables.
	 */
	public static function render_body_cell(
		int $post_id,
		array $table,
		array $options,
		array $row,
		int $row_index,
		array $shown_row,
		array $price_cols
	): void {
		if ( ! self::is_table_enabled( $post_id, $table, $options ) ) {
			return;
		}

		$map        = self::get_header_map( $post_id, $table, $price_cols );
		$price_idx  = $map['price'];
		$price_raw  = $shown_row[ $price_idx ] ?? ( $row[ $price_idx ] ?? '' );
		$price      = PGCO_PF_Helpers::parse_number( (string) $price_raw );

		echo '<td class="pgco-pf-col-action" data-pgco-action-col="1">';

		if ( $price === null || $price <= 0.0 ) {
			self::render_contact_button();
			echo '</td>';
			return;
		}

		$table_title = $post_id > 0 && function_exists( 'get_the_title' ) ? trim( (string) get_the_title( $post_id ) ) : '';
		$desc_data   = self::build_description( $row, $map );
		$description = $desc_data['description'];
		$code        = self::build_code( $row, $map );
		$unit        = self::detect_unit( $row, $map );
		$row_hash    = substr( hash( 'sha256', $table_title . '|' . $description . '|' . $price ), 0, 32 );
		$label       = __( 'افزودن به پیش‌فاکتور', 'pgco-proforma' );

		printf(
			'<button type="button" class="pgco-pf-add-btn" data-pgco-pf-action="add" data-pgco-pf-table-id="%d" data-pgco-pf-row-hash="%s" data-pgco-pf-description="%s" data-pgco-pf-table-title="%s"%s data-pgco-pf-code="%s" data-pgco-pf-price="%s" data-pgco-pf-unit="%s" aria-label="%s">',
			$post_id,
			esc_attr( $row_hash ),
			esc_attr( $description ),
			esc_attr( $table_title ),
			$desc_data['needs_fallback'] ? ' data-pgco-pf-desc-fallback="1"' : '',
			esc_attr( $code ),
			esc_attr( (string) $price ),
			esc_attr( $unit ),
			esc_attr( $label )
		);
		echo '<span class="pgco-pf-btn-icon">' . self::ADD_ICON_SVG . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG constant
		echo '<span class="pgco-pf-btn-tooltip">' . esc_html( $label ) . '</span>';
		echo '</button>';
		echo '</td>';
	}

	/**
	 * Render «تماس بگیرید» button for non-numeric / zero / missing prices.
	 */
	private static function render_contact_button(): void {
		$default_phone = function_exists( 'pgco_phone' ) ? (string) pgco_phone() : '';
		$phone         = (string) apply_filters( 'pgco_pf_store_phone', get_option( 'pgco_pf_store_phone', $default_phone ) );
		$label         = __( 'تماس بگیرید', 'pgco-proforma' );
		$href_phone    = (string) preg_replace( '/[^0-9+]/u', '', PGCO_PF_Helpers::to_english_digits( $phone ) );

		if ( $href_phone !== '' ) {
			printf(
				'<a class="pgco-pf-contact-btn" href="%s" aria-label="%s"><span class="pgco-pf-btn-icon">%s</span><span class="pgco-pf-btn-tooltip">%s</span></a>',
				esc_url( 'tel:' . $href_phone ),
				esc_attr( $label ),
				self::CONTACT_ICON_SVG, // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG constant
				esc_html( $label )
			);
			return;
		}

		printf(
			'<span class="pgco-pf-contact-btn pgco-pf-contact-btn--disabled" aria-label="%s"><span class="pgco-pf-btn-icon">%s</span><span class="pgco-pf-btn-tooltip">%s</span></span>',
			esc_attr( $label ),
			self::CONTACT_ICON_SVG, // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG constant
			esc_html( $label )
		);
	}

	/**
	 * Normalize Persian text for consistent header/unit matching.
	 */
	private static function normalize_text( string $text ): string {
		$text = str_replace( [ 'ي', 'ك', "\u{200C}", "\u{00A0}" ], [ 'ی', 'ک', ' ', ' ' ], $text );
		$text = (string) preg_replace( '/\s+/u', ' ', trim( $text ) );
		return $text;
	}

	/**
	 * Retrieve cached header map for a table.
	 *
	 * @param int[] $price_cols
	 * @return array{price:int,unit:int|null,desc:int|null,size:int|null,thick:int|null,brand:int|null,header_unit:string|null}
	 */
	private static function get_header_map( int $post_id, array $table, array $price_cols ): array {
		$cache_key = $post_id . ':' . implode( ',', $price_cols );
		if ( isset( self::$header_map_cache[ $cache_key ] ) ) {
			return self::$header_map_cache[ $cache_key ];
		}
		$map                                  = self::analyze_headers( $table, $price_cols );
		self::$header_map_cache[ $cache_key ] = $map;
		return $map;
	}

	/**
	 * Detect semantic column indexes from table headers and configured price columns.
	 *
	 * @param int[] $price_cols 1-based price column indexes.
	 * @return array{price:int,unit:int|null,desc:int|null,size:int|null,thick:int|null,brand:int|null,header_unit:string|null}
	 */
	public static function analyze_headers( array $table, array $price_cols = [] ): array {
		$raw_headers = (array) ( $table['head'][0] ?? [] );
		$headers     = [];
		foreach ( array_values( $raw_headers ) as $i => $h ) {
			$headers[ $i ] = self::normalize_text( (string) $h );
		}

		$col_count = count( $headers );
		if ( $col_count === 0 ) {
			$col_count = count( (array) ( $table['body'][0] ?? [] ) );
		}

		// Determine price column index
		$price_idx = null;
		foreach ( $price_cols as $col_num ) {
			$idx = (int) $col_num - 1;
			if ( $idx >= 0 && $idx < $col_count ) {
				$price_idx = $idx;
				break;
			}
		}

		if ( $price_idx === null ) {
			foreach ( $headers as $i => $h ) {
				if ( str_contains( $h, 'قیمت' ) ) {
					$price_idx = $i;
				}
			}
		}

		if ( $price_idx === null ) {
			$price_idx = max( 0, $col_count - 1 );
		}

		$unit_idx  = self::find_header( $headers, [ 'واحد' ] );
		$desc_idx  = self::find_header( $headers, [ 'شرح', 'نام', 'محصول', 'کالا', 'عنوان', 'نوع', 'مدل' ] );
		$size_idx  = self::find_header( $headers, [ 'سایز', 'ابعاد', 'قطر', 'عرض', 'نمره', 'طول' ] );
		$thick_idx = self::find_header( $headers, [ 'ضخامت', 'گوشت' ] );
		$brand_idx = self::find_header( $headers, [ 'کارخانه', 'برند', 'تولیدکننده', 'تولید کننده', 'سازنده', 'شرکت' ] );

		$header_unit = isset( $headers[ $price_idx ] ) ? self::map_unit_text( $headers[ $price_idx ], true ) : null;

		return [
			'price'       => $price_idx,
			'unit'        => $unit_idx,
			'desc'        => $desc_idx,
			'size'        => $size_idx,
			'thick'       => $thick_idx,
			'brand'       => $brand_idx,
			'header_unit' => $header_unit,
		];
	}

	/**
	 * Find the first header index containing any of the given Persian keywords.
	 *
	 * @param array<int,string> $headers
	 * @param string[]          $keywords
	 */
	private static function find_header( array $headers, array $keywords ): ?int {
		foreach ( $headers as $i => $h ) {
			foreach ( $keywords as $kw ) {
				if ( str_contains( $h, $kw ) ) {
					return $i;
				}
			}
		}
		return null;
	}

	/**
	 * Map a Persian unit string (or header text) to one of PGCO_PF_Helpers::allowed_units().
	 */
	private static function map_unit_text( string $raw, bool $return_null_on_miss = false ): ?string {
		$text = self::normalize_text( $raw );
		if ( $text === '' ) {
			return $return_null_on_miss ? null : 'adad';
		}

		if ( str_contains( $text, 'کیلوگرم' ) || str_contains( $text, 'کیلو' ) || preg_match( '/(?:^|[\s(])kg(?:[\s)]|$)/iu', $text ) ) {
			return 'kg';
		}
		if ( str_contains( $text, 'شاخه' ) ) {
			return 'shakhe';
		}
		if ( str_contains( $text, 'متر' ) ) {
			return 'meter';
		}
		if ( str_contains( $text, 'ورق' ) || str_contains( $text, 'برگ' ) ) {
			return 'sheet';
		}
		if ( str_contains( $text, 'بسته' ) ) {
			return 'pack';
		}
		// Match standalone "تن" carefully so words like "سانتی" never match.
		if ( preg_match( '/(?:^|[\s(])تن(?:[\s)]|$)/u', $text ) ) {
			return 'ton';
		}
		if ( str_contains( $text, 'عدد' ) ) {
			return 'adad';
		}

		return $return_null_on_miss ? null : 'adad';
	}

	/**
	 * Detect measurement unit for a row (unit column -> price header -> 'adad').
	 *
	 * @param array<int,mixed>     $row
	 * @param array<string,mixed>  $map
	 */
	public static function detect_unit( array $row, array $map ): string {
		$row = array_values( $row );
		if ( $map['unit'] !== null && isset( $row[ $map['unit'] ] ) ) {
			$mapped = self::map_unit_text( (string) $row[ $map['unit'] ], true );
			if ( $mapped !== null ) {
				return $mapped;
			}
		}

		if ( ! empty( $map['header_unit'] ) ) {
			return (string) $map['header_unit'];
		}

		return 'adad';
	}

	/**
	 * Build a readable product snapshot description from semantic columns.
	 *
	 * @param array<int,mixed>    $row
	 * @param array<string,mixed> $map
	 * @return array{description:string,needs_fallback:bool}
	 */
	public static function build_description( array $row, array $map ): array {
		$row   = array_values( $row );
		$parts = [];

		$desc_text = ( $map['desc'] !== null && isset( $row[ $map['desc'] ] ) ) ? trim( (string) $row[ $map['desc'] ] ) : '';
		if ( $desc_text !== '' ) {
			$parts[] = $desc_text;
		}

		$size_text = ( $map['size'] !== null && isset( $row[ $map['size'] ] ) ) ? trim( (string) $row[ $map['size'] ] ) : '';
		if ( $size_text !== '' && $map['size'] !== $map['desc'] ) {
			$parts[] = sprintf( 'سایز: %s', $size_text );
		}

		$thick_text = ( $map['thick'] !== null && isset( $row[ $map['thick'] ] ) ) ? trim( (string) $row[ $map['thick'] ] ) : '';
		if ( $thick_text !== '' && $map['thick'] !== $map['desc'] ) {
			$parts[] = sprintf( 'ضخامت: %s', $thick_text );
		}

		$brand_text = ( $map['brand'] !== null && isset( $row[ $map['brand'] ] ) ) ? trim( (string) $row[ $map['brand'] ] ) : '';
		if ( $brand_text !== '' && $map['brand'] !== $map['desc'] ) {
			$parts[] = sprintf( 'برند: %s', $brand_text );
		}

		return [
			'description'    => implode( ' — ', $parts ),
			'needs_fallback' => ( $desc_text === '' ),
		];
	}

	/**
	 * Build compact product code from size and thickness when present.
	 *
	 * @param array<int,mixed>    $row
	 * @param array<string,mixed> $map
	 */
	public static function build_code( array $row, array $map ): string {
		$row   = array_values( $row );
		$size  = ( $map['size'] !== null && isset( $row[ $map['size'] ] ) ) ? trim( (string) $row[ $map['size'] ] ) : '';
		$thick = ( $map['thick'] !== null && isset( $row[ $map['thick'] ] ) ) ? trim( (string) $row[ $map['thick'] ] ) : '';

		if ( $size !== '' && $thick !== '' ) {
			return $size . '×' . $thick;
		}
		return $size !== '' ? $size : $thick;
	}
}
