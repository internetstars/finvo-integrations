<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Invoice_Service {

	public const META_INVOICE_ID = '_finvo_invoice_id';

	public const META_INVOICE_NUMBER = '_finvo_invoice_number';

	public const META_INVOICE_KIND = '_finvo_invoice_kind';

	public const META_INVOICE_PDF_URL = '_finvo_invoice_pdf_url';

	public const META_PROFORMA_ID = '_finvo_proforma_id';

	public const META_PROFORMA_NUMBER = '_finvo_proforma_number';

	public const META_KSEF_NUMBER = '_finvo_ksef_number';

	public const META_KSEF_STATUS = '_finvo_ksef_status';

	public const META_CORRECTIONS = '_finvo_corrections';

	public const META_LAST_ERROR = '_finvo_last_error';

	private Finvo_WC_Api_Client $api_client;

	private Finvo_WC_Order_Mapper $order_mapper;

	public function __construct( Finvo_WC_Api_Client $api_client, Finvo_WC_Order_Mapper $order_mapper ) {
		$this->api_client   = $api_client;
		$this->order_mapper = $order_mapper;
	}

	public function register_hooks(): void {
		add_action( 'woocommerce_order_status_on-hold', array( $this, 'handle_order_on_hold' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'handle_order_processing' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'handle_order_completed' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( $this, 'handle_order_refunded' ), 20, 2 );
	}

	public function get_api_client(): Finvo_WC_Api_Client {
		return $this->api_client;
	}

	public function handle_order_on_hold( int $order_id ): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'auto_proforma_on_hold', 'no' ) || ! Finvo_WC_Settings::is_configured() ) {
			return;
		}

		$this->issue_invoice_for_order( $order_id, 'PROFORMA', false );
	}

	public function handle_order_processing( int $order_id ): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'auto_vat_on_processing', 'yes' ) || ! Finvo_WC_Settings::is_configured() ) {
			return;
		}

		$kind = (string) Finvo_WC_Settings::get( 'default_document_kind', 'VAT' );
		$this->issue_invoice_for_order( $order_id, $kind, false );
	}

	public function handle_order_completed( int $order_id ): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'auto_vat_on_completed', 'yes' ) || ! Finvo_WC_Settings::is_configured() ) {
			return;
		}

		$kind = (string) Finvo_WC_Settings::get( 'default_document_kind', 'VAT' );
		$this->issue_invoice_for_order( $order_id, $kind, false );
	}

	public function handle_order_refunded( int $order_id, int $refund_id ): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'auto_correction_on_refund', 'yes' ) || ! Finvo_WC_Settings::is_configured() ) {
			return;
		}

		$this->issue_correction_for_refund( $order_id, $refund_id, false );
	}

	public function issue_invoice_for_order( \WC_Order|int $order, ?string $kind = null, bool $force = false ): array|\WP_Error {
		$order_obj = $this->resolve_order( $order );
		if ( ! $order_obj instanceof \WC_Order ) {
			return new \WP_Error( 'finvo_invalid_order', __( 'Nie znaleziono zamowienia WooCommerce.', 'finvo-for-woocommerce' ) );
		}

		if ( ! Finvo_WC_Settings::is_configured() ) {
			return new \WP_Error( 'finvo_not_configured', __( 'Wtyczka Finvo nie jest skonfigurowana.', 'finvo-for-woocommerce' ) );
		}

		$target_kind = strtoupper( trim( $kind ?? (string) Finvo_WC_Settings::get( 'default_document_kind', 'VAT' ) ) );
		if ( ! in_array( $target_kind, array( 'VAT', 'PROFORMA', 'RECEIPT' ), true ) ) {
			$target_kind = 'VAT';
		}

		if ( ! $force && 'yes' === Finvo_WC_Settings::get( 'issue_only_if_requested', 'no' ) && ! Finvo_WC_Order_Mapper::order_wants_invoice( $order_obj ) ) {
			return array(
				'skipped' => true,
				'reason'  => 'not_requested',
			);
		}

		if ( 'PROFORMA' === $target_kind ) {
			$existing_proforma = trim( (string) $order_obj->get_meta( self::META_PROFORMA_ID, true ) );
			if ( ! $force && '' !== $existing_proforma ) {
				return array(
					'skipped'          => true,
					'id'               => $existing_proforma,
					'number'           => (string) $order_obj->get_meta( self::META_PROFORMA_NUMBER, true ),
					'kind'             => 'PROFORMA',
					'idempotentReplay' => true,
				);
			}
		} else {
			$existing_invoice_id = trim( (string) $order_obj->get_meta( self::META_INVOICE_ID, true ) );
			$existing_kind       = trim( (string) $order_obj->get_meta( self::META_INVOICE_KIND, true ) );
			if ( ! $force && '' !== $existing_invoice_id ) {
				return array(
					'skipped'          => true,
					'id'               => $existing_invoice_id,
					'number'           => (string) $order_obj->get_meta( self::META_INVOICE_NUMBER, true ),
					'kind'             => '' !== $existing_kind ? $existing_kind : $target_kind,
					'idempotentReplay' => true,
				);
			}
		}

		$lock_key = 'finvo_wc_lock_' . $order_obj->get_id() . '_' . strtolower( $target_kind );
		if ( false !== get_transient( $lock_key ) ) {
			return new \WP_Error( 'finvo_locked', __( 'Wystawianie dokumentu Finvo dla tego zamowienia jest juz w toku.', 'finvo-for-woocommerce' ) );
		}

		set_transient( $lock_key, 1, 30 );

		try {
			$payload  = $this->order_mapper->map_order_to_invoice_payload( $order_obj, $target_kind );
			$response = $this->api_client->create_order_invoice( $payload );

			if ( is_wp_error( $response ) ) {
				$this->record_order_error( $order_obj, $response->get_error_message() );
				return $response;
			}

			$invoice_data   = isset( $response['invoice'] ) && is_array( $response['invoice'] ) ? $response['invoice'] : $response;
			$invoice_id     = trim( (string) ( $response['id'] ?? $invoice_data['id'] ?? '' ) );
			$invoice_number = trim( (string) ( $response['number'] ?? $invoice_data['number'] ?? '' ) );
			$invoice_kind   = trim( (string) ( $response['kind'] ?? $invoice_data['kind'] ?? $target_kind ) );
			$pdf_url        = trim( (string) ( $response['publicPdfUrl'] ?? $response['downloadPdfUrl'] ?? '' ) );
			$ksef_number    = trim( (string) ( $response['ksefNumber'] ?? $invoice_data['ksefNumber'] ?? '' ) );
			$ksef_status    = trim( (string) ( $response['ksefStatus'] ?? $invoice_data['ksefStatus'] ?? '' ) );
			$is_replay      = ! empty( $response['idempotentReplay'] ) || ! empty( $response['idempotent'] );

			if ( 'PROFORMA' === $target_kind ) {
				$order_obj->update_meta_data( self::META_PROFORMA_ID, $invoice_id );
				$order_obj->update_meta_data( self::META_PROFORMA_NUMBER, $invoice_number );
				$order_obj->delete_meta_data( self::META_LAST_ERROR );
				$order_obj->save();

				$order_obj->add_order_note(
					sprintf(
						__( 'Finvo: wystawiono fakture proforma %s.', 'finvo-for-woocommerce' ),
						'' !== $invoice_number ? $invoice_number : $invoice_id
					)
				);
			} else {
				$order_obj->update_meta_data( self::META_INVOICE_ID, $invoice_id );
				$order_obj->update_meta_data( self::META_INVOICE_NUMBER, $invoice_number );
				$order_obj->update_meta_data( self::META_INVOICE_KIND, $invoice_kind );
				if ( '' !== $pdf_url ) {
					$order_obj->update_meta_data( self::META_INVOICE_PDF_URL, $pdf_url );
				}
				if ( '' !== $ksef_number ) {
					$order_obj->update_meta_data( self::META_KSEF_NUMBER, $ksef_number );
				}
				if ( '' !== $ksef_status ) {
					$order_obj->update_meta_data( self::META_KSEF_STATUS, $ksef_status );
				}
				$order_obj->delete_meta_data( self::META_LAST_ERROR );
				$order_obj->save();

				$order_obj->add_order_note(
					sprintf(
						__( 'Finvo: wystawiono dokument %1$s (%2$s).', 'finvo-for-woocommerce' ),
						'' !== $invoice_number ? $invoice_number : $invoice_id,
						$invoice_kind
					)
				);
			}

			if ( ! $is_replay && '' !== $invoice_id ) {
				if ( 'yes' === Finvo_WC_Settings::get( 'auto_send_ksef', 'no' ) && 'PROFORMA' !== $target_kind ) {
					$this->send_order_invoice_to_ksef( $order_obj, $invoice_id );
				}

				if ( 'yes' === Finvo_WC_Settings::get( 'auto_send_email', 'no' ) ) {
					$this->send_order_invoice_email( $order_obj, $invoice_id );
				}
			}

			return $response;
		} finally {
			delete_transient( $lock_key );
		}
	}

	public function issue_correction_for_refund( \WC_Order|int $order, \WC_Order_Refund|int $refund, bool $force = false ): array|\WP_Error {
		$order_obj = $this->resolve_order( $order );
		if ( ! $order_obj instanceof \WC_Order ) {
			return new \WP_Error( 'finvo_invalid_order', __( 'Nie znaleziono zamowienia WooCommerce.', 'finvo-for-woocommerce' ) );
		}

		$refund_obj = $refund instanceof \WC_Order_Refund ? $refund : wc_get_order( (int) $refund );
		if ( ! $refund_obj instanceof \WC_Order_Refund ) {
			return new \WP_Error( 'finvo_invalid_refund', __( 'Nie znaleziono zwrotu WooCommerce.', 'finvo-for-woocommerce' ) );
		}

		if ( ! Finvo_WC_Settings::is_configured() ) {
			return new \WP_Error( 'finvo_not_configured', __( 'Wtyczka Finvo nie jest skonfigurowana.', 'finvo-for-woocommerce' ) );
		}

		$original_invoice_id = trim( (string) $order_obj->get_meta( self::META_INVOICE_ID, true ) );
		if ( '' === $original_invoice_id ) {
			return new \WP_Error( 'finvo_no_original_invoice', __( 'Brak faktury pierwotnej Finvo dla tego zamowienia.', 'finvo-for-woocommerce' ) );
		}

		$corrections = $this->get_corrections_map( $order_obj );
		$refund_key  = (string) $refund_obj->get_id();

		if ( ! $force && isset( $corrections[ $refund_key ] ) ) {
			return array_merge(
				$corrections[ $refund_key ],
				array(
					'skipped'          => true,
					'idempotentReplay' => true,
				)
			);
		}

		$lock_key = 'finvo_wc_lock_' . $order_obj->get_id() . '_correction_' . $refund_obj->get_id();
		if ( false !== get_transient( $lock_key ) ) {
			return new \WP_Error( 'finvo_locked', __( 'Wystawianie korekty Finvo dla tego zwrotu jest juz w toku.', 'finvo-for-woocommerce' ) );
		}

		set_transient( $lock_key, 1, 30 );

		try {
			$payload  = $this->order_mapper->map_refund_to_correction_payload( $order_obj, $refund_obj, $original_invoice_id );
			$response = $this->api_client->create_order_refund( $payload );

			if ( is_wp_error( $response ) ) {
				$this->record_order_error( $order_obj, $response->get_error_message() );
				return $response;
			}

			$invoice_data      = isset( $response['invoice'] ) && is_array( $response['invoice'] ) ? $response['invoice'] : $response;
			$correction_id     = trim( (string) ( $response['id'] ?? $invoice_data['id'] ?? '' ) );
			$correction_number = trim( (string) ( $response['number'] ?? $invoice_data['number'] ?? '' ) );
			$public_pdf_url    = trim( (string) ( $response['publicPdfUrl'] ?? $response['downloadPdfUrl'] ?? '' ) );
			$is_replay         = ! empty( $response['idempotentReplay'] ) || ! empty( $response['idempotent'] );

			$corrections[ $refund_key ] = array(
				'id'             => $correction_id,
				'number'         => $correction_number,
				'refund_id'      => $refund_obj->get_id(),
				'public_pdf_url' => $public_pdf_url,
				'created_at'     => gmdate( 'c' ),
			);

			$order_obj->update_meta_data( self::META_CORRECTIONS, wp_json_encode( $corrections ) );
			$order_obj->delete_meta_data( self::META_LAST_ERROR );
			$order_obj->save();

			$order_obj->add_order_note(
				sprintf(
					__( 'Finvo: wystawiono fakture korygujaca %1$s do zwrotu #%2$d.', 'finvo-for-woocommerce' ),
					'' !== $correction_number ? $correction_number : $correction_id,
					$refund_obj->get_id()
				)
			);

			if ( ! $is_replay && '' !== $correction_id && 'yes' === Finvo_WC_Settings::get( 'auto_send_ksef', 'no' ) ) {
				$this->send_order_invoice_to_ksef( $order_obj, $correction_id );
			}

			return $response;
		} finally {
			delete_transient( $lock_key );
		}
	}

	public function send_order_invoice_to_ksef( \WC_Order|int $order, ?string $invoice_id = null, bool $offline_mode = false ): array|\WP_Error {
		$order_obj = $this->resolve_order( $order );
		if ( ! $order_obj instanceof \WC_Order ) {
			return new \WP_Error( 'finvo_invalid_order', __( 'Nie znaleziono zamowienia WooCommerce.', 'finvo-for-woocommerce' ) );
		}

		$primary_invoice_id = trim( (string) $order_obj->get_meta( self::META_INVOICE_ID, true ) );
		$target_id          = null !== $invoice_id && '' !== trim( $invoice_id ) ? trim( $invoice_id ) : $primary_invoice_id;

		if ( '' === $target_id ) {
			return new \WP_Error( 'finvo_no_invoice', __( 'Brak faktury Finvo do wyslania do KSeF.', 'finvo-for-woocommerce' ) );
		}

		$response = $this->api_client->send_to_ksef( $target_id, $offline_mode );
		if ( is_wp_error( $response ) ) {
			$this->record_order_error( $order_obj, $response->get_error_message() );
			return $response;
		}

		$ksef_number = $this->extract_ksef_number( $response );
		$ksef_status = $this->extract_ksef_status( $response );
		if ( '' === $ksef_status ) {
			$ksef_status = '' !== $ksef_number ? 'ACCEPTED' : 'SENT';
		}

		if ( $target_id === $primary_invoice_id ) {
			if ( '' !== $ksef_number ) {
				$order_obj->update_meta_data( self::META_KSEF_NUMBER, $ksef_number );
			}
			$order_obj->update_meta_data( self::META_KSEF_STATUS, $ksef_status );
			$order_obj->delete_meta_data( self::META_LAST_ERROR );
			$order_obj->save();
		} else {
			$this->update_correction_ksef_meta( $order_obj, $target_id, $ksef_number, $ksef_status );
		}

		if ( '' !== $ksef_number ) {
			$order_obj->add_order_note(
				sprintf(
					__( 'Finvo KSeF: faktura %1$s przyjeta w KSeF (numer: %2$s).', 'finvo-for-woocommerce' ),
					$target_id,
					$ksef_number
				)
			);
		} else {
			$order_obj->add_order_note(
				sprintf(
					__( 'Finvo KSeF: wyslano dokument %1$s do KSeF (status: %2$s).', 'finvo-for-woocommerce' ),
					$target_id,
					$ksef_status
				)
			);
		}

		return $response;
	}

	public function refresh_order_ksef_status( \WC_Order|int $order, ?string $invoice_id = null ): array|\WP_Error {
		return $this->sync_order_ksef_status( $order, $invoice_id );
	}

	public function sync_order_ksef_status( \WC_Order|int $order, ?string $invoice_id = null ): array|\WP_Error {
		$order_obj = $this->resolve_order( $order );
		if ( ! $order_obj instanceof \WC_Order ) {
			return new \WP_Error( 'finvo_invalid_order', __( 'Nie znaleziono zamowienia WooCommerce.', 'finvo-for-woocommerce' ) );
		}

		$primary_invoice_id = trim( (string) $order_obj->get_meta( self::META_INVOICE_ID, true ) );
		$target_id          = null !== $invoice_id && '' !== trim( $invoice_id ) ? trim( $invoice_id ) : $primary_invoice_id;

		if ( '' === $target_id ) {
			return new \WP_Error( 'finvo_no_invoice', __( 'Brak faktury Finvo do sprawdzenia statusu KSeF.', 'finvo-for-woocommerce' ) );
		}

		$response = $this->api_client->get_ksef_status( $target_id );
		if ( is_wp_error( $response ) ) {
			$this->record_order_error( $order_obj, $response->get_error_message() );
			return $response;
		}

		$ksef_number = $this->extract_ksef_number( $response );
		$ksef_status = $this->extract_ksef_status( $response );

		if ( $target_id === $primary_invoice_id ) {
			if ( '' !== $ksef_number ) {
				$order_obj->update_meta_data( self::META_KSEF_NUMBER, $ksef_number );
			}
			if ( '' !== $ksef_status ) {
				$order_obj->update_meta_data( self::META_KSEF_STATUS, $ksef_status );
			}
			$order_obj->delete_meta_data( self::META_LAST_ERROR );
			$order_obj->save();
		} else {
			$this->update_correction_ksef_meta( $order_obj, $target_id, $ksef_number, $ksef_status );
		}

		return $response;
	}

	public function send_order_invoice_email( \WC_Order|int $order, ?string $invoice_id = null ): array|\WP_Error {
		$order_obj = $this->resolve_order( $order );
		if ( ! $order_obj instanceof \WC_Order ) {
			return new \WP_Error( 'finvo_invalid_order', __( 'Nie znaleziono zamowienia WooCommerce.', 'finvo-for-woocommerce' ) );
		}

		$target_id = null !== $invoice_id && '' !== trim( $invoice_id )
			? trim( $invoice_id )
			: trim( (string) $order_obj->get_meta( self::META_INVOICE_ID, true ) );

		if ( '' === $target_id ) {
			return new \WP_Error( 'finvo_no_invoice', __( 'Brak faktury Finvo do wyslania e-mailem.', 'finvo-for-woocommerce' ) );
		}

		$response = $this->api_client->send_by_email( $target_id );
		if ( is_wp_error( $response ) ) {
			$this->record_order_error( $order_obj, $response->get_error_message() );
			return $response;
		}

		$order_obj->add_order_note( __( 'Finvo: wyslano fakture e-mailem do nabywcy.', 'finvo-for-woocommerce' ) );

		return $response;
	}

	public function get_order_documents_summary( \WC_Order $order ): array {
		return array(
			'invoice_id'      => (string) $order->get_meta( self::META_INVOICE_ID, true ),
			'invoice_number'  => (string) $order->get_meta( self::META_INVOICE_NUMBER, true ),
			'invoice_kind'    => (string) $order->get_meta( self::META_INVOICE_KIND, true ),
			'invoice_pdf_url' => (string) $order->get_meta( self::META_INVOICE_PDF_URL, true ),
			'proforma_id'     => (string) $order->get_meta( self::META_PROFORMA_ID, true ),
			'proforma_number' => (string) $order->get_meta( self::META_PROFORMA_NUMBER, true ),
			'ksef_number'     => (string) $order->get_meta( self::META_KSEF_NUMBER, true ),
			'ksef_status'     => (string) $order->get_meta( self::META_KSEF_STATUS, true ),
			'corrections'     => $this->get_corrections_map( $order ),
			'last_error'      => (string) $order->get_meta( self::META_LAST_ERROR, true ),
		);
	}

	private function resolve_order( \WC_Order|int $order ): ?\WC_Order {
		if ( $order instanceof \WC_Order ) {
			return $order;
		}

		$loaded = wc_get_order( (int) $order );
		return $loaded instanceof \WC_Order ? $loaded : null;
	}

	private function get_corrections_map( \WC_Order $order ): array {
		$raw = $order->get_meta( self::META_CORRECTIONS, true );
		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		return array();
	}

	private function update_correction_ksef_meta( \WC_Order $order, string $correction_id, string $ksef_number, string $ksef_status ): void {
		$corrections = $this->get_corrections_map( $order );
		$updated     = false;

		foreach ( $corrections as $refund_key => $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'] ) && (string) $entry['id'] === $correction_id ) {
				if ( '' !== $ksef_number ) {
					$corrections[ $refund_key ]['ksef_number'] = $ksef_number;
				}
				if ( '' !== $ksef_status ) {
					$corrections[ $refund_key ]['ksef_status'] = $ksef_status;
				}
				$updated = true;
				break;
			}
		}

		if ( $updated ) {
			$order->update_meta_data( self::META_CORRECTIONS, wp_json_encode( $corrections ) );
			$order->save();
		}
	}

	private function extract_ksef_number( array $response ): string {
		$candidates = array(
			$response['ksefNumber'] ?? '',
			$response['invoice']['ksefNumber'] ?? '',
			$response['invoiceStatus']['ksefNumber'] ?? '',
		);

		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return trim( $candidate );
			}
		}

		return '';
	}

	private function extract_ksef_status( array $response ): string {
		$candidates = array(
			$response['ksefStatus'] ?? '',
			$response['invoice']['ksefStatus'] ?? '',
			is_string( $response['status'] ?? null ) ? $response['status'] : '',
		);

		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return strtoupper( trim( $candidate ) );
			}
		}

		return '';
	}

	private function record_order_error( \WC_Order $order, string $message ): void {
		$clean = sanitize_text_field( $message );
		$order->update_meta_data( self::META_LAST_ERROR, $clean );
		$order->save();
		$order->add_order_note( sprintf( __( 'Finvo blad: %s', 'finvo-for-woocommerce' ), $clean ) );
	}
}
