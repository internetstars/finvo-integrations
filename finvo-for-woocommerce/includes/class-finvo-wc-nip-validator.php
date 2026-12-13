<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Nip_Validator {

	private const EU_VAT_PATTERNS = array(
		'AT' => '/^U[0-9]{8}$/',
		'BE' => '/^[01][0-9]{9}$/',
		'BG' => '/^[0-9]{9,10}$/',
		'CY' => '/^[0-9]{8}[A-Z]$/',
		'CZ' => '/^[0-9]{8,10}$/',
		'DE' => '/^[0-9]{9}$/',
		'DK' => '/^[0-9]{8}$/',
		'EE' => '/^[0-9]{9}$/',
		'EL' => '/^[0-9]{9}$/',
		'ES' => '/^[A-Z0-9][0-9]{7}[A-Z0-9]$/',
		'FI' => '/^[0-9]{8}$/',
		'FR' => '/^[A-Z0-9]{2}[0-9]{9}$/',
		'GR' => '/^[0-9]{9}$/',
		'HR' => '/^[0-9]{11}$/',
		'HU' => '/^[0-9]{8}$/',
		'IE' => '/^([0-9]{7}[A-Z]{1,2}|[0-9][A-Z+*][0-9]{5}[A-Z])$/',
		'IT' => '/^[0-9]{11}$/',
		'LT' => '/^([0-9]{9}|[0-9]{12})$/',
		'LU' => '/^[0-9]{8}$/',
		'LV' => '/^[0-9]{11}$/',
		'MT' => '/^[0-9]{8}$/',
		'NL' => '/^[0-9]{9}B[0-9]{2}$/',
		'PT' => '/^[0-9]{9}$/',
		'RO' => '/^[0-9]{2,10}$/',
		'SE' => '/^[0-9]{12}$/',
		'SI' => '/^[0-9]{8}$/',
		'SK' => '/^[0-9]{10}$/',
		'XI' => '/^([0-9]{9}|[0-9]{12}|GD[0-9]{3}|HA[0-9]{3})$/',
	);

	public static function normalize( string $raw ): string {
		$upper = strtoupper( trim( $raw ) );
		$clean = preg_replace( '/[\s\.\-]+/', '', $upper );
		return is_string( $clean ) ? $clean : '';
	}

	public static function is_valid_polish_nip( string $raw ): bool {
		$clean = self::normalize( $raw );
		if ( str_starts_with( $clean, 'PL' ) ) {
			$clean = substr( $clean, 2 );
		}

		if ( 1 !== preg_match( '/^\d{10}$/', $clean ) || '0000000000' === $clean ) {
			return false;
		}

		$weights = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );
		$sum     = 0;

		for ( $i = 0; $i < 9; $i++ ) {
			$sum += $weights[ $i ] * (int) $clean[ $i ];
		}

		$checksum = $sum % 11;
		return 10 !== $checksum && $checksum === (int) $clean[9];
	}

	public static function is_valid_eu_vat( string $raw ): bool {
		$clean = self::normalize( $raw );
		if ( strlen( $clean ) < 4 ) {
			return false;
		}

		$prefix = substr( $clean, 0, 2 );
		$body   = substr( $clean, 2 );

		if ( 'PL' === $prefix ) {
			return self::is_valid_polish_nip( $body );
		}

		if ( ! isset( self::EU_VAT_PATTERNS[ $prefix ] ) ) {
			return false;
		}

		return 1 === preg_match( self::EU_VAT_PATTERNS[ $prefix ], $body );
	}

	public static function is_valid( string $raw, string $country = 'PL' ): bool {
		$clean = self::normalize( $raw );
		if ( '' === $clean ) {
			return false;
		}

		$country_code = strtoupper( trim( $country ) );
		if ( '' === $country_code ) {
			$country_code = 'PL';
		}

		if ( 1 === preg_match( '/^[A-Z]{2}/', $clean ) ) {
			$prefix = substr( $clean, 0, 2 );
			if ( 'PL' === $prefix ) {
				return self::is_valid_polish_nip( $clean );
			}

			if ( isset( self::EU_VAT_PATTERNS[ $prefix ] ) ) {
				return self::is_valid_eu_vat( $clean );
			}

			if ( 'PL' !== $country_code && 1 === preg_match( '/^[A-Z]{2}[A-Z0-9]{4,16}$/', $clean ) && 1 === preg_match( '/\d/', substr( $clean, 2 ) ) ) {
				return true;
			}

			return false;
		}

		if ( 'PL' === $country_code ) {
			return self::is_valid_polish_nip( $clean );
		}

		if ( isset( self::EU_VAT_PATTERNS[ $country_code ] ) ) {
			return self::is_valid_eu_vat( $country_code . $clean );
		}

		return 1 === preg_match( '/^[A-Z0-9]{4,20}$/', $clean ) && 1 === preg_match( '/\d/', $clean );
	}
}
