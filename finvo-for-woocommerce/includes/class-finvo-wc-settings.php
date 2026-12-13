<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Settings {

	public const OPTION_KEY = 'finvo_wc_settings';

	public const DICTIONARIES_OPTION_KEY = 'finvo_wc_dictionaries';

	private const ALLOWED_DOCUMENT_KINDS = array( 'VAT', 'PROFORMA', 'RECEIPT' );

	private const BOOLEAN_KEYS = array(
		'auto_proforma_on_hold',
		'auto_vat_on_processing',
		'auto_vat_on_completed',
		'auto_correction_on_refund',
		'auto_send_ksef',
		'auto_send_email',
		'issue_only_if_requested',
		'b2c_without_nip_as_fp',
		'auto_detect_oss',
		'auto_create_client',
		'auto_match_sku',
		'deduct_warehouse_stock',
		'checkout_nip_enabled',
		'checkout_nip_required',
		'checkout_want_invoice_checkbox',
		'customer_pdf_download',
		'email_pdf_link',
		'debug_log',
		'remove_data_on_uninstall',
	);

	public static function get_defaults(): array {
		return array(
			'api_url'                        => 'https://api.finvo.pl',
			'api_key'                        => '',
			'company_id'                     => '',
			'auto_proforma_on_hold'          => 'no',
			'auto_vat_on_processing'         => 'yes',
			'auto_vat_on_completed'          => 'yes',
			'auto_correction_on_refund'      => 'yes',
			'auto_send_ksef'                 => 'no',
			'auto_send_email'                => 'no',
			'issue_only_if_requested'        => 'no',
			'default_document_kind'          => 'VAT',
			'b2c_without_nip_as_fp'          => 'no',
			'auto_detect_oss'                => 'yes',
			'auto_create_client'             => 'yes',
			'auto_match_sku'                 => 'yes',
			'deduct_warehouse_stock'         => 'no',
			'template_id'                    => '',
			'bank_account_id'                => '',
			'checkout_nip_enabled'           => 'yes',
			'checkout_nip_required'          => 'no',
			'checkout_want_invoice_checkbox' => 'yes',
			'customer_pdf_download'          => 'yes',
			'email_pdf_link'                 => 'yes',
			'debug_log'                      => 'no',
			'remove_data_on_uninstall'       => 'no',
		);
	}

	public static function get_all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::get_defaults() );
	}

	public static function get( string $key, $default = null ) {
		$all = self::get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}

		return $default;
	}

	public static function update( array $values ): bool {
		$sanitized = self::sanitize( $values );
		return update_option( self::OPTION_KEY, $sanitized, false );
	}

	public static function sanitize( array $input ): array {
		$defaults  = self::get_defaults();
		$existing  = self::get_all();
		$sanitized = array();

		if ( array_key_exists( 'api_url', $input ) ) {
			$raw_url = trim( (string) $input['api_url'] );
			$clean   = esc_url_raw( $raw_url, array( 'https', 'http' ) );
			$scheme  = is_string( $clean ) ? strtolower( (string) wp_parse_url( $clean, PHP_URL_SCHEME ) ) : '';
			$host    = is_string( $clean ) ? (string) wp_parse_url( $clean, PHP_URL_HOST ) : '';
			if ( '' !== $clean && '' !== $host && in_array( $scheme, array( 'http', 'https' ), true ) ) {
				$sanitized['api_url'] = rtrim( $clean, '/' );
			} else {
				$sanitized['api_url'] = $defaults['api_url'];
			}
		} else {
			$sanitized['api_url'] = (string) $existing['api_url'];
		}

		$existing_api_key = (string) $existing['api_key'];
		if ( array_key_exists( 'api_key', $input ) ) {
			$raw_key      = trim( sanitize_text_field( (string) $input['api_key'] ) );
			$masked_exist = self::mask_api_key( $existing_api_key );
			$clear_key    = ! empty( $input['clear_api_key'] );

			if ( '' === $raw_key ) {
				$sanitized['api_key'] = $clear_key ? '' : $existing_api_key;
			} elseif ( ( '' !== $masked_exist && $raw_key === $masked_exist ) || str_contains( $raw_key, '***' ) || 1 === preg_match( '/^\*+$/', $raw_key ) ) {
				$sanitized['api_key'] = $existing_api_key;
			} else {
				$sanitized['api_key'] = $raw_key;
			}
		} else {
			$sanitized['api_key'] = $existing_api_key;
		}

		foreach ( array( 'company_id', 'template_id', 'bank_account_id' ) as $text_key ) {
			if ( array_key_exists( $text_key, $input ) ) {
				$sanitized[ $text_key ] = trim( sanitize_text_field( (string) $input[ $text_key ] ) );
			} else {
				$sanitized[ $text_key ] = (string) $existing[ $text_key ];
			}
		}

		if ( array_key_exists( 'default_document_kind', $input ) ) {
			$kind = strtoupper( trim( sanitize_text_field( (string) $input['default_document_kind'] ) ) );
			$sanitized['default_document_kind'] = in_array( $kind, self::ALLOWED_DOCUMENT_KINDS, true )
				? $kind
				: $defaults['default_document_kind'];
		} else {
			$sanitized['default_document_kind'] = (string) $existing['default_document_kind'];
		}

		foreach ( self::BOOLEAN_KEYS as $bool_key ) {
			$sanitized[ $bool_key ] = self::normalize_checkbox( $input[ $bool_key ] ?? 'no' );
		}

		return $sanitized;
	}

	public static function get_dictionaries(): array {
		$stored = get_option( self::DICTIONARIES_OPTION_KEY, array() );
		return is_array( $stored ) ? $stored : array();
	}

	public static function save_dictionaries( array $data ): bool {
		$clean = self::sanitize_recursive( $data );
		return update_option( self::DICTIONARIES_OPTION_KEY, $clean, false );
	}

	public static function is_configured(): bool {
		$api_key = trim( (string) self::get( 'api_key', '' ) );
		$api_url = trim( (string) self::get( 'api_url', '' ) );

		if ( '' === $api_key || '' === $api_url ) {
			return false;
		}

		$scheme = strtolower( (string) wp_parse_url( $api_url, PHP_URL_SCHEME ) );
		$host   = (string) wp_parse_url( $api_url, PHP_URL_HOST );

		return '' !== $host && in_array( $scheme, array( 'http', 'https' ), true );
	}

	public static function mask_api_key( string $key ): string {
		$trimmed = trim( $key );
		$length  = strlen( $trimmed );

		if ( 0 === $length ) {
			return '';
		}

		if ( $length <= 8 ) {
			return str_repeat( '*', $length );
		}

		return substr( $trimmed, 0, 4 ) . str_repeat( '*', max( 4, $length - 8 ) ) . substr( $trimmed, -4 );
	}

	private static function normalize_checkbox( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'yes' : 'no';
		}

		if ( is_int( $value ) ) {
			return 1 === $value ? 'yes' : 'no';
		}

		$normalized = strtolower( trim( (string) $value ) );
		return in_array( $normalized, array( 'yes', '1', 'true', 'on' ), true ) ? 'yes' : 'no';
	}

	private static function sanitize_recursive( array $data ): array {
		$result = array();

		foreach ( $data as $key => $value ) {
			$clean_key = is_int( $key ) ? $key : preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );
			if ( ! is_int( $clean_key ) && '' === $clean_key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$result[ $clean_key ] = self::sanitize_recursive( $value );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
				$result[ $clean_key ] = $value;
			} else {
				$result[ $clean_key ] = sanitize_text_field( (string) $value );
			}
		}

		return $result;
	}
}
