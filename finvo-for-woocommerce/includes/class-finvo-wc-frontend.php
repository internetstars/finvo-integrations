<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Frontend {

	private Finvo_WC_Api_Client $api_client;

	private Finvo_WC_Invoice_Service $invoice_service;

	private array $rendered_order_ids = array();

	public function __construct( Finvo_WC_Api_Client $api_client, Finvo_WC_Invoice_Service $invoice_service ) {
		$this->api_client      = $api_client;
		$this->invoice_service = $invoice_service;
	}

	public function register_hooks(): void {
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'add_my_account_order_action' ), 10, 2 );
		add_action( 'woocommerce_thankyou', array( $this, 'render_thankyou_documents' ), 20 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_order_details_documents' ), 20 );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'render_email_documents' ), 20, 4 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_script' ) );

		add_action( 'admin_post_finvo_wc_download_pdf', array( $this, 'handle_pdf_download' ) );
		add_action( 'admin_post_nopriv_finvo_wc_download_pdf', array( $this, 'handle_pdf_download' ) );
	}

	public function enqueue_checkout_script(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		if ( 'yes' !== Finvo_WC_Settings::get( 'checkout_nip_enabled', 'yes' ) ) {
			return;
		}

		if ( function_exists( 'wp_script_is' ) && wp_script_is( 'finvo-wc-checkout', 'enqueued' ) ) {
			return;
		}

		$version = defined( 'FINVO_WC_VERSION' ) ? FINVO_WC_VERSION : '1.0.0';
		$base    = defined( 'FINVO_WC_URL' ) ? FINVO_WC_URL : '';

		wp_enqueue_script(
			'finvo-wc-checkout',
			$base . 'assets/js/finvo-checkout.js',
			array(),
			$version,
			true
		);
	}

	public function add_my_account_order_action( array $actions, \WC_Order $order ): array {
		if ( 'yes' !== Finvo_WC_Settings::get( 'customer_pdf_download', 'yes' ) ) {
			return $actions;
		}

		$doc = $this->get_primary_downloadable_document( $order );
		if ( null === $doc ) {
			return $actions;
		}

		$actions['finvo_pdf'] = array(
			'url'  => $this->build_pdf_download_url( $order, $doc['id'], false ),
			'name' => __( 'Pobierz fakture PDF', 'finvo-for-woocommerce' ),
		);

		return $actions;
	}

	public function render_thankyou_documents( int $order_id ): void {
		if ( $order_id <= 0 ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->render_order_documents_section( $order );
		}
	}

	public function render_order_details_documents( \WC_Order $order ): void {
		$this->render_order_documents_section( $order );
	}

	private function render_order_documents_section( \WC_Order $order ): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'customer_pdf_download', 'yes' ) ) {
			return;
		}

		$order_id = $order->get_id();
		if ( isset( $this->rendered_order_ids[ $order_id ] ) ) {
			return;
		}

		$doc = $this->get_primary_downloadable_document( $order );
		if ( null === $doc ) {
			return;
		}

		$this->rendered_order_ids[ $order_id ] = true;
		$summary                               = $this->invoice_service->get_order_documents_summary( $order );
		$ksef_number                           = (string) ( $summary['ksef_number'] ?? '' );
		$download_url                          = $this->build_pdf_download_url( $order, $doc['id'], false );
		?>
		<section class="woocommerce-finvo-documents">
			<h2><?php esc_html_e( 'Dokumenty sprzedazy', 'finvo-for-woocommerce' ); ?></h2>
			<p>
				<?php
				printf(
					esc_html__( 'Numer dokumentu: %s', 'finvo-for-woocommerce' ),
					'<strong>' . esc_html( $doc['number'] ) . '</strong>'
				);
				?>
			</p>
			<?php if ( '' !== $ksef_number ) : ?>
				<p>
					<?php
					printf(
						esc_html__( 'Numer KSeF: %s', 'finvo-for-woocommerce' ),
						'<code>' . esc_html( $ksef_number ) . '</code>'
					);
					?>
				</p>
			<?php endif; ?>
			<p>
				<a
					class="button wp-element-button"
					href="<?php echo esc_url( $download_url ); ?>"
					target="_blank"
					rel="noopener noreferrer"
				>
					<?php esc_html_e( 'Pobierz fakture PDF', 'finvo-for-woocommerce' ); ?>
				</a>
			</p>
		</section>
		<?php
	}

	public function render_email_documents( $order, bool $sent_to_admin = false, bool $plain_text = false, $email = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		if ( 'yes' !== Finvo_WC_Settings::get( 'email_pdf_link', 'yes' ) ) {
			return;
		}

		$doc = $this->get_primary_downloadable_document( $order );
		if ( null === $doc ) {
			return;
		}

		$summary      = $this->invoice_service->get_order_documents_summary( $order );
		$ksef_number  = (string) ( $summary['ksef_number'] ?? '' );
		$download_url = $this->build_pdf_download_url( $order, $doc['id'], false );

		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Dokument sprzedazy', 'finvo-for-woocommerce' ) . "\n";
			echo esc_html__( 'Numer dokumentu:', 'finvo-for-woocommerce' ) . ' ' . esc_html( $doc['number'] ) . "\n";
			if ( '' !== $ksef_number ) {
				echo esc_html__( 'Numer KSeF:', 'finvo-for-woocommerce' ) . ' ' . esc_html( $ksef_number ) . "\n";
			}
			echo esc_html__( 'Pobierz PDF:', 'finvo-for-woocommerce' ) . ' ' . esc_url_raw( $download_url ) . "\n\n";
			return;
		}
		?>
		<div style="margin: 16px 0;">
			<h2><?php esc_html_e( 'Dokument sprzedazy', 'finvo-for-woocommerce' ); ?></h2>
			<p>
				<?php
				printf(
					esc_html__( 'Numer dokumentu: %s', 'finvo-for-woocommerce' ),
					'<strong>' . esc_html( $doc['number'] ) . '</strong>'
				);
				?>
			</p>
			<?php if ( '' !== $ksef_number ) : ?>
				<p>
					<?php
					printf(
						esc_html__( 'Numer KSeF: %s', 'finvo-for-woocommerce' ),
						esc_html( $ksef_number )
					);
					?>
				</p>
			<?php endif; ?>
			<p>
				<a href="<?php echo esc_url( $download_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Pobierz fakture PDF', 'finvo-for-woocommerce' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	public function build_pdf_download_url( \WC_Order $order, string $invoice_id, bool $for_admin = false ): string {
		$args = array(
			'action'     => 'finvo_wc_download_pdf',
			'order_id'   => $order->get_id(),
			'invoice_id' => $invoice_id,
		);

		if ( $for_admin ) {
			$args['_wpnonce'] = wp_create_nonce( 'finvo_wc_download_pdf_' . $order->get_id() );
		} else {
			$args['order_key'] = $order->get_order_key();
		}

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	public function handle_pdf_download(): void {
		$order_id   = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$invoice_id = isset( $_GET['invoice_id'] ) ? sanitize_text_field( wp_unslash( $_GET['invoice_id'] ) ) : '';
		$nonce      = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$order_key  = isset( $_GET['order_key'] ) ? sanitize_text_field( wp_unslash( $_GET['order_key'] ) ) : '';

		$result = $this->authorize_and_fetch_pdf( $order_id, $invoice_id, $nonce, $order_key );
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 403;
			wp_die(
				esc_html( $result->get_error_message() ),
				esc_html__( 'Pobieranie faktury PDF', 'finvo-for-woocommerce' ),
				array( 'response' => $status )
			);
			return;
		}

		$raw_name  = isset( $result['filename'] ) && is_string( $result['filename'] ) ? $result['filename'] : '';
		$safe_name = sanitize_file_name( $raw_name );
		if ( '' === $safe_name ) {
			$safe_name = 'faktura-' . $order_id . '.pdf';
		}
		if ( ! str_ends_with( strtolower( $safe_name ), '.pdf' ) ) {
			$safe_name .= '.pdf';
		}
		$safe_name = str_replace( array( '"', "\r", "\n" ), '', $safe_name );

		$body = (string) ( $result['body'] ?? '' );

		if ( ! headers_sent() ) {
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: attachment; filename="' . $safe_name . '"' );
			header( 'Content-Length: ' . (string) strlen( $body ) );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Cache-Control: private, no-store, max-age=0' );
		}

		file_put_contents( 'php://output', $body );

		if ( ! defined( 'FINVO_WC_TESTING' ) || ! FINVO_WC_TESTING ) {
			exit;
		}
	}

	public function authorize_and_fetch_pdf( int $order_id, string $invoice_id, string $nonce, string $order_key ) {
		if ( $order_id <= 0 || '' === $invoice_id ) {
			return new \WP_Error(
				'finvo_pdf_invalid_params',
				__( 'Nieprawidlowe parametry pobierania dokumentu.', 'finvo-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error(
				'finvo_pdf_order_not_found',
				__( 'Nie znaleziono zamowienia.', 'finvo-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $this->is_request_authorized( $order, $nonce, $order_key ) ) {
			return new \WP_Error(
				'finvo_pdf_forbidden',
				__( 'Brak uprawnien do pobrania tego dokumentu.', 'finvo-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		if ( ! $this->order_owns_invoice( $order, $invoice_id ) ) {
			return new \WP_Error(
				'finvo_pdf_invoice_mismatch',
				__( 'Wskazany dokument nie nalezy do tego zamowienia.', 'finvo-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		$pdf = $this->api_client->download_invoice_pdf( $invoice_id );
		if ( is_wp_error( $pdf ) ) {
			return new \WP_Error(
				'finvo_pdf_upstream_error',
				$pdf->get_error_message(),
				array( 'status' => 502 )
			);
		}

		return $pdf;
	}

	public function is_request_authorized( \WC_Order $order, string $nonce, string $order_key ): bool {
		$nonce_action = 'finvo_wc_download_pdf_' . $order->get_id();
		$valid_nonce  = '' !== $nonce && (bool) wp_verify_nonce( $nonce, $nonce_action );

		if ( current_user_can( 'manage_woocommerce' ) && $valid_nonce ) {
			return true;
		}

		$expected_key = (string) $order->get_order_key();
		$valid_key    = '' !== $expected_key && '' !== $order_key && hash_equals( $expected_key, $order_key );

		$owner_id   = (int) $order->get_user_id();
		$current_id = (int) get_current_user_id();

		if ( $owner_id > 0 && $current_id === $owner_id && ( $valid_nonce || $valid_key ) ) {
			return true;
		}

		if ( $valid_key ) {
			return true;
		}

		return false;
	}

	public function order_owns_invoice( \WC_Order $order, string $invoice_id ): bool {
		if ( '' === $invoice_id ) {
			return false;
		}

		$summary = $this->invoice_service->get_order_documents_summary( $order );
		$allowed = array();

		if ( ! empty( $summary['invoice_id'] ) && is_string( $summary['invoice_id'] ) ) {
			$allowed[] = $summary['invoice_id'];
		}

		if ( ! empty( $summary['proforma_id'] ) && is_string( $summary['proforma_id'] ) ) {
			$allowed[] = $summary['proforma_id'];
		}

		if ( ! empty( $summary['corrections'] ) && is_array( $summary['corrections'] ) ) {
			foreach ( $summary['corrections'] as $correction ) {
				if ( is_array( $correction ) && ! empty( $correction['id'] ) && is_string( $correction['id'] ) ) {
					$allowed[] = $correction['id'];
				}
			}
		}

		return in_array( $invoice_id, $allowed, true );
	}

	private function get_primary_downloadable_document( \WC_Order $order ): ?array {
		$summary = $this->invoice_service->get_order_documents_summary( $order );

		if ( ! empty( $summary['invoice_id'] ) ) {
			return array(
				'id'     => (string) $summary['invoice_id'],
				'number' => ! empty( $summary['invoice_number'] )
					? (string) $summary['invoice_number']
					: (string) $summary['invoice_id'],
			);
		}

		if ( ! empty( $summary['proforma_id'] ) ) {
			return array(
				'id'     => (string) $summary['proforma_id'],
				'number' => ! empty( $summary['proforma_number'] )
					? (string) $summary['proforma_number']
					: (string) $summary['proforma_id'],
			);
		}

		return null;
	}
}
