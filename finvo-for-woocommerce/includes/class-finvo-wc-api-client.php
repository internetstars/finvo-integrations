<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Api_Client {

	private ?string $override_api_url;

	private ?string $override_api_key;

	private ?string $override_company_id;

	public function __construct( ?string $api_url = null, ?string $api_key = null, ?string $company_id = null ) {
		$this->override_api_url    = null !== $api_url ? trim( $api_url ) : null;
		$this->override_api_key    = null !== $api_key ? trim( $api_key ) : null;
		$this->override_company_id = null !== $company_id ? trim( $company_id ) : null;
	}

	public function ping(): array|\WP_Error {
		return $this->request_json( 'GET', 'integrations/ping' );
	}

	public function create_order_invoice( array $payload ): array|\WP_Error {
		return $this->request_json( 'POST', 'integrations/orders/invoice', $payload, 30 );
	}

	public function create_order_refund( array $payload ): array|\WP_Error {
		return $this->request_json( 'POST', 'integrations/orders/refund', $payload, 30 );
	}

	public function send_to_ksef( string $invoice_id, bool $offline_mode = false ): array|\WP_Error {
		$clean_id = trim( $invoice_id );
		if ( '' === $clean_id ) {
			return new \WP_Error( 'finvo_invalid_invoice_id', __( 'Brak identyfikatora faktury Finvo.', 'finvo-for-woocommerce' ) );
		}

		return $this->request_json(
			'POST',
			'invoices/' . rawurlencode( $clean_id ) . '/ksef/send',
			array( 'offlineMode' => $offline_mode ),
			30
		);
	}

	public function get_ksef_status( string $invoice_id ): array|\WP_Error {
		$clean_id = trim( $invoice_id );
		if ( '' === $clean_id ) {
			return new \WP_Error( 'finvo_invalid_invoice_id', __( 'Brak identyfikatora faktury Finvo.', 'finvo-for-woocommerce' ) );
		}

		return $this->request_json( 'GET', 'ksef/invoices/' . rawurlencode( $clean_id ) . '/status' );
	}

	public function send_by_email( string $invoice_id ): array|\WP_Error {
		$clean_id = trim( $invoice_id );
		if ( '' === $clean_id ) {
			return new \WP_Error( 'finvo_invalid_invoice_id', __( 'Brak identyfikatora faktury Finvo.', 'finvo-for-woocommerce' ) );
		}

		return $this->request_json(
			'POST',
			'invoices/' . rawurlencode( $clean_id ) . '/send_by_email',
			new \stdClass(),
			30
		);
	}

	public function download_invoice_pdf( string $invoice_id ): array|\WP_Error {
		$clean_id = trim( $invoice_id );
		if ( '' === $clean_id ) {
			return new \WP_Error( 'finvo_invalid_invoice_id', __( 'Brak identyfikatora faktury Finvo.', 'finvo-for-woocommerce' ) );
		}

		$credentials = $this->resolve_credentials();
		if ( is_wp_error( $credentials ) ) {
			return $credentials;
		}

		$path     = 'invoices/' . rawurlencode( $clean_id ) . '.pdf';
		$url      = $this->build_url( $credentials['api_url'], $path );
		$headers  = $this->build_headers( $credentials['api_key'], $credentials['company_id'], 'application/pdf' );
		$response = wp_remote_request(
			$url,
			array(
				'method'      => 'GET',
				'timeout'     => 30,
				'redirection' => 3,
				'headers'     => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log( 'error', 'PDF request failed: ' . $response->get_error_message(), array( 'path' => $path ) );
			return new \WP_Error( 'finvo_http_error', $response->get_error_message() );
		}

		$status_code  = (int) wp_remote_retrieve_response_code( $response );
		$body         = (string) wp_remote_retrieve_body( $response );
		$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );

		if ( $status_code < 200 || $status_code >= 300 ) {
			$message = $this->extract_error_message( $body, $status_code );
			$this->log( 'error', 'PDF download error: ' . $message, array( 'path' => $path, 'status' => $status_code ) );
			return new \WP_Error( 'finvo_api_error_' . $status_code, $message, array( 'status' => $status_code ) );
		}

		$is_pdf_magic = str_starts_with( $body, '%PDF' );
		$is_pdf_mime  = false !== stripos( $content_type, 'application/pdf' );

		if ( '' === $body || ( ! $is_pdf_magic && ! $is_pdf_mime ) ) {
			$this->log( 'error', 'Invalid PDF response payload', array( 'path' => $path, 'content_type' => $content_type ) );
			return new \WP_Error( 'finvo_invalid_pdf', __( 'API Finvo nie zwrocilo prawidlowego pliku PDF.', 'finvo-for-woocommerce' ) );
		}

		$disposition = (string) wp_remote_retrieve_header( $response, 'content-disposition' );
		$filename    = $this->extract_pdf_filename( $disposition, $clean_id );

		return array(
			'body'         => $body,
			'filename'     => $filename,
			'content_type' => 'application/pdf',
		);
	}

	private function request_json( string $method, string $path, $body = null, int $timeout = 25 ): array|\WP_Error {
		$credentials = $this->resolve_credentials();
		if ( is_wp_error( $credentials ) ) {
			return $credentials;
		}

		$url     = $this->build_url( $credentials['api_url'], $path );
		$headers = $this->build_headers( $credentials['api_key'], $credentials['company_id'], 'application/json' );

		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => $timeout,
			'redirection' => 3,
			'headers'     => $headers,
		);

		if ( null !== $body && ! in_array( $args['method'], array( 'GET', 'HEAD' ), true ) ) {
			$encoded = wp_json_encode( $body );
			if ( false === $encoded ) {
				return new \WP_Error( 'finvo_json_encode_error', __( 'Nie udalo sie zakodowac danych zadania JSON.', 'finvo-for-woocommerce' ) );
			}
			$args['headers']['Content-Type'] = 'application/json; charset=utf-8';
			$args['body']                    = $encoded;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->log( 'error', 'HTTP request failed: ' . $response->get_error_message(), array( 'method' => $args['method'], 'path' => $path ) );
			return new \WP_Error( 'finvo_http_error', $response->get_error_message() );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$decoded     = '' !== trim( $raw_body ) ? json_decode( $raw_body, true ) : array();

		if ( $status_code < 200 || $status_code >= 300 ) {
			$message = $this->extract_error_message( $raw_body, $status_code, is_array( $decoded ) ? $decoded : null );
			$this->log( 'error', 'API error: ' . $message, array( 'method' => $args['method'], 'path' => $path, 'status' => $status_code ) );
			return new \WP_Error(
				'finvo_api_error_' . $status_code,
				$message,
				array(
					'status' => $status_code,
					'body'   => is_array( $decoded ) ? $decoded : null,
				)
			);
		}

		if ( '' === trim( $raw_body ) ) {
			return array();
		}

		if ( ! is_array( $decoded ) ) {
			$this->log( 'error', 'Invalid JSON response from Finvo API', array( 'method' => $args['method'], 'path' => $path, 'status' => $status_code ) );
			return new \WP_Error( 'finvo_invalid_json', __( 'Nieprawidlowa odpowiedz JSON z API Finvo.', 'finvo-for-woocommerce' ) );
		}

		if ( array_key_exists( 'data', $decoded ) && is_array( $decoded['data'] ) && ( array_key_exists( 'success', $decoded ) || 1 === count( $decoded ) ) ) {
			return $decoded['data'];
		}

		return $decoded;
	}

	private function resolve_credentials(): array|\WP_Error {
		$api_url    = null !== $this->override_api_url ? $this->override_api_url : trim( (string) Finvo_WC_Settings::get( 'api_url', 'https://api.finvo.pl' ) );
		$api_key    = null !== $this->override_api_key ? $this->override_api_key : trim( (string) Finvo_WC_Settings::get( 'api_key', '' ) );
		$company_id = null !== $this->override_company_id ? $this->override_company_id : trim( (string) Finvo_WC_Settings::get( 'company_id', '' ) );

		if ( '' === $api_key ) {
			return new \WP_Error( 'finvo_missing_api_key', __( 'Brak skonfigurowanego klucza API Finvo.', 'finvo-for-woocommerce' ) );
		}

		$scheme = strtolower( (string) wp_parse_url( $api_url, PHP_URL_SCHEME ) );
		$host   = (string) wp_parse_url( $api_url, PHP_URL_HOST );

		if ( '' === $api_url || '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new \WP_Error( 'finvo_invalid_api_url', __( 'Nieprawidlowy adres URL API Finvo.', 'finvo-for-woocommerce' ) );
		}

		return array(
			'api_url'    => $api_url,
			'api_key'    => $api_key,
			'company_id' => $company_id,
		);
	}

	private function build_url( string $base_url, string $path ): string {
		$normalized = rtrim( trim( $base_url ), '/' );
		$stripped   = preg_replace( '#/api/v1$#i', '', $normalized );
		$root       = rtrim( is_string( $stripped ) ? $stripped : $normalized, '/' );

		return $root . '/api/v1/' . ltrim( $path, '/' );
	}

	private function build_headers( string $api_key, string $company_id, string $accept ): array {
		$version = defined( 'FINVO_WC_VERSION' ) ? FINVO_WC_VERSION : '1.0.0';
		$headers = array(
			'X-API-Key'  => $api_key,
			'User-Agent' => 'FinvoWooCommerce/' . $version,
			'Accept'     => $accept,
		);

		if ( '' !== $company_id ) {
			$headers['X-Company-Id'] = $company_id;
		}

		return $headers;
	}

	private function extract_error_message( string $raw_body, int $status_code, ?array $decoded = null ): string {
		if ( null === $decoded && '' !== trim( $raw_body ) ) {
			$parsed  = json_decode( $raw_body, true );
			$decoded = is_array( $parsed ) ? $parsed : null;
		}

		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['message'] ) ) {
				if ( is_array( $decoded['message'] ) ) {
					$parts = array_filter( array_map( 'strval', $decoded['message'] ) );
					if ( ! empty( $parts ) ) {
						return implode( '; ', $parts );
					}
				} elseif ( is_string( $decoded['message'] ) && '' !== trim( $decoded['message'] ) ) {
					return trim( $decoded['message'] );
				}
			}

			if ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) && '' !== trim( $decoded['error'] ) ) {
				return trim( $decoded['error'] );
			}
		}

		return sprintf( __( 'Blad API Finvo (HTTP %d).', 'finvo-for-woocommerce' ), $status_code );
	}

	private function extract_pdf_filename( string $content_disposition, string $invoice_id ): string {
		if ( '' !== $content_disposition && 1 === preg_match( '/filename="?([^";\r\n]+)"?/i', $content_disposition, $matches ) ) {
			$candidate = sanitize_file_name( trim( $matches[1] ) );
			if ( '' !== $candidate ) {
				return str_ends_with( strtolower( $candidate ), '.pdf' ) ? $candidate : $candidate . '.pdf';
			}
		}

		$safe_id = sanitize_file_name( $invoice_id );
		return 'invoice-' . ( '' !== $safe_id ? $safe_id : 'document' ) . '.pdf';
	}

	private function log( string $level, string $message, array $context = array() ): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'debug_log', 'no' ) || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$sanitized = array();
		foreach ( $context as $key => $value ) {
			$lower_key = strtolower( (string) $key );
			if ( str_contains( $lower_key, 'key' ) || str_contains( $lower_key, 'token' ) || str_contains( $lower_key, 'secret' ) || str_contains( $lower_key, 'auth' ) ) {
				continue;
			}
			$sanitized[ $key ] = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
		}

		$line = $message;
		if ( ! empty( $sanitized ) ) {
			$line .= ' ' . wp_json_encode( $sanitized );
		}

		wc_get_logger()->log( $level, $line, array( 'source' => 'finvo-for-woocommerce' ) );
	}
}
