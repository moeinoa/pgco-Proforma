<?php
defined( 'ABSPATH' ) || exit;

/**
 * PGCO_PF_SMS_Gateway
 *
 * Farapayamak REST gateway abstraction.
 * Uses plugin-specific credentials when configured (with optional PGCO_PF_SMS_*
 * wp-config.php overrides); otherwise falls back automatically to the PGCO
 * theme's existing `pgco_sms_send_otp()` / `pgco_forms_sms()` helpers so
 * credentials never have to be entered twice.
 */
class PGCO_PF_SMS_Gateway {

	private const API_URL_OTP  = 'https://rest.payamak-panel.com/api/SendSMS/SendOTP';
	private const API_URL_TEXT = 'https://rest.payamak-panel.com/api/SendSMS/SendSMS';

	/** @return array{username:string,password:string,from:string} */
	public static function get_settings(): array {
		$settings = [
			'username' => defined( 'PGCO_PF_SMS_USERNAME' ) ? (string) PGCO_PF_SMS_USERNAME : (string) get_option( 'pgco_pf_sms_username', '' ),
			'password' => defined( 'PGCO_PF_SMS_PASSWORD' ) ? (string) PGCO_PF_SMS_PASSWORD : (string) get_option( 'pgco_pf_sms_password', '' ),
			'from'     => defined( 'PGCO_PF_SMS_FROM' ) ? (string) PGCO_PF_SMS_FROM : (string) get_option( 'pgco_pf_sms_from', '' ),
		];
		return (array) apply_filters( 'pgco_pf_sms_settings', $settings );
	}

	/**
	 * True when either plugin credentials or PGCO theme SMS credentials are configured.
	 */
	public static function is_configured(): bool {
		$settings = self::get_settings();
		if ( $settings['username'] !== '' && $settings['password'] !== '' ) {
			return true;
		}
		if ( function_exists( 'pgco_forms_setting' ) ) {
			$u = (string) pgco_forms_setting( 'sms_username' );
			$p = (string) pgco_forms_setting( 'sms_password' );
			return $u !== '' && $p !== '';
		}
		return false;
	}

	/**
	 * Send a one-time verification code SMS.
	 *
	 * @return array{ok:bool,error?:string,raw?:mixed}
	 */
	public static function send_otp( string $mobile, string $code ): array {
		$handled = apply_filters( 'pgco_pf_sms_send_otp', null, $mobile, $code );
		if ( $handled !== null ) {
			return [ 'ok' => (bool) $handled ];
		}

		$settings = self::get_settings();
		if ( $settings['username'] !== '' && $settings['password'] !== '' ) {
			$body = apply_filters(
				'pgco_pf_sms_otp_request_body',
				[
					'username' => $settings['username'],
					'password' => $settings['password'],
					'to'       => $mobile,
					'from'     => $settings['from'],
					'code'     => $code,
				],
				$mobile,
				$code
			);

			return self::post_json( self::API_URL_OTP, $body, 'OTP' );
		}

		if ( function_exists( 'pgco_sms_send_otp' ) ) {
			return (array) pgco_sms_send_otp( $mobile, $code );
		}

		return [
			'ok'    => false,
			'error' => 'gateway_not_configured',
		];
	}

	/**
	 * Send a free-form text SMS notification (admin/customer notifications).
	 *
	 * @return array{ok:bool,error?:string,raw?:mixed}
	 */
	public static function send_text( string $mobile, string $text ): array {
		$handled = apply_filters( 'pgco_pf_sms_send_text', null, $mobile, $text );
		if ( $handled !== null ) {
			return [ 'ok' => (bool) $handled ];
		}

		$settings = self::get_settings();
		if ( $settings['username'] !== '' && $settings['password'] !== '' ) {
			$body = apply_filters(
				'pgco_pf_sms_text_request_body',
				[
					'username' => $settings['username'],
					'password' => $settings['password'],
					'to'       => $mobile,
					'from'     => $settings['from'],
					'text'     => $text,
					'isflash'  => false,
				],
				$mobile,
				$text
			);

			return self::post_json( self::API_URL_TEXT, $body, 'SMS' );
		}

		if ( function_exists( 'pgco_forms_sms' ) ) {
			$ok = (bool) pgco_forms_sms( $mobile, $text );
			return [ 'ok' => $ok ];
		}

		return [
			'ok'    => false,
			'error' => 'gateway_not_configured',
		];
	}

	/**
	 * @param array<string,mixed> $body
	 * @return array{ok:bool,error?:string,raw?:mixed}
	 */
	private static function post_json( string $url, array $body, string $label ): array {
		$response = wp_remote_post(
			$url,
			[
				'headers' => [ 'Content-Type' => 'application/json; charset=utf-8' ],
				'body'    => wp_json_encode( $body ),
				'timeout' => 15,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'ok'    => false,
				'error' => 'http_error',
			];
		}

		$status     = (int) wp_remote_retrieve_response_code( $response );
		$raw        = (string) wp_remote_retrieve_body( $response );
		$data       = json_decode( $raw, true );
		$ret_status = is_array( $data ) ? ( $data['RetStatus'] ?? null ) : null;

		// Farapayamak returns HTTP 200 even on business errors; only RetStatus === 1 is success.
		if ( $status >= 200 && $status < 300 && (int) $ret_status === 1 ) {
			return [
				'ok'  => true,
				'raw' => $data,
			];
		}

		$str_status = is_array( $data ) ? (string) ( $data['StrRetStatus'] ?? '' ) : '';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- never logs credentials or OTP code
		error_log( sprintf( '[PGCO Proforma] %s rejected (RetStatus=%s, %s)', $label, (string) $ret_status, $str_status ) );

		return [
			'ok'    => false,
			'error' => 'gateway_rejected',
			'raw'   => $data ?? $raw,
		];
	}
}
