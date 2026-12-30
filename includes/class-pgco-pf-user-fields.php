<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_User_Fields
 *
 * Adds a dedicated «شماره موبایل» column to WP Admin Users list and an editable
 * mobile field on user profile screens.
 */
class PGCO_PF_User_Fields {

	public static function init(): void {
		add_filter( 'manage_users_columns', [ __CLASS__, 'add_mobile_column' ] );
		add_filter( 'manage_users_custom_column', [ __CLASS__, 'render_mobile_column' ], 10, 3 );
		add_action( 'show_user_profile', [ __CLASS__, 'render_profile_field' ] );
		add_action( 'edit_user_profile', [ __CLASS__, 'render_profile_field' ] );
		add_action( 'personal_options_update', [ __CLASS__, 'save_profile_field' ] );
		add_action( 'edit_user_profile_update', [ __CLASS__, 'save_profile_field' ] );
	}

	/** @param array<string,string> $columns */
	public static function add_mobile_column( array $columns ): array {
		$columns['pgco_pf_mobile'] = __( 'شماره موبایل', 'pgco-proforma' );
		return $columns;
	}

	public static function render_mobile_column( string $output, string $column_name, int $user_id ): string {
		if ( $column_name !== 'pgco_pf_mobile' ) {
			return $output;
		}
		$mobile = (string) get_user_meta( $user_id, PGCO_PF_Auth::mobile_meta_key(), true );
		return $mobile !== '' ? '<span dir="ltr">' . esc_html( $mobile ) . '</span>' : '—';
	}

	public static function render_profile_field( WP_User $user ): void {
		$mobile = (string) get_user_meta( $user->ID, PGCO_PF_Auth::mobile_meta_key(), true );
		?>
		<h2><?php esc_html_e( 'اطلاعات پیش‌فاکتور پتروگرایش', 'pgco-proforma' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="pgco_pf_mobile"><?php esc_html_e( 'شماره موبایل (ورود پیامکی)', 'pgco-proforma' ); ?></label></th>
				<td>
					<input type="tel" name="pgco_pf_mobile" id="pgco_pf_mobile" value="<?php echo esc_attr( $mobile ); ?>" class="regular-text" dir="ltr" placeholder="0912xxxxxxx">
					<p class="description"><?php esc_html_e( 'فرمت استاندارد: 0912xxxxxxx', 'pgco-proforma' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function save_profile_field( int $user_id ): void {
		if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['pgco_pf_mobile'] ) ) {
			return;
		}

		$raw = sanitize_text_field( wp_unslash( (string) $_POST['pgco_pf_mobile'] ) );
		if ( $raw === '' ) {
			delete_user_meta( $user_id, PGCO_PF_Auth::mobile_meta_key() );
			return;
		}

		$normalized = PGCO_PF_Auth::normalize_mobile( $raw );
		if ( ! $normalized ) {
			return;
		}

		$existing = PGCO_PF_Auth::find_user_by_mobile( $normalized );
		if ( $existing && (int) $existing->ID !== $user_id ) {
			return;
		}

		update_user_meta( $user_id, PGCO_PF_Auth::mobile_meta_key(), $normalized );
	}
}
