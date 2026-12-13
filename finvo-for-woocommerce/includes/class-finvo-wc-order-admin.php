<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Order_Admin {

	private Finvo_WC_Invoice_Service $invoice_service;

	public function __construct( Finvo_WC_Invoice_Service $invoice_service ) {
		$this->invoice_service = $invoice_service;
	}

	public function register_hooks(): void {
		add_action( 'add_meta_boxes', array( $this, 'register_order_metabox' ) );

		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_order_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_order_column' ), 20, 2 );

		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_order_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_order_column' ), 20, 2 );

		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'register_bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk_action' ), 10, 3 );

		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'register_bulk_action' ) );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk_action' ), 10, 3 );

		add_action( 'admin_notices', array( $this, 'render_bulk_action_notice' ) );

		add_action( 'wp_ajax_finvo_wc_issue_invoice', array( $this, 'ajax_issue_invoice' ) );
		add_action( 'wp_ajax_finvo_wc_send_ksef', array( $this, 'ajax_send_ksef' ) );
		add_action( 'wp_ajax_finvo_wc_refresh_ksef', array( $this, 'ajax_refresh_ksef' ) );
		add_action( 'wp_ajax_finvo_wc_send_email', array( $this, 'ajax_send_email' ) );
	}

	public function register_order_metabox(): void {
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop-order' );
			if ( is_string( $hpos_screen ) && '' !== $hpos_screen ) {
				$screens[] = $hpos_screen;
			}
		}
		$screens = array_values( array_unique( $screens ) );

		foreach ( $screens as $screen ) {
			add_meta_box(
				'finvo_wc_order_metabox',
				__( 'Finvo - Faktury i KSeF', 'finvo-for-woocommerce' ),
				array( $this, 'render_order_metabox' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	public function render_order_metabox( $post_or_order ): void {
		$order = $this->resolve_order( $post_or_order );
		if ( ! $order ) {
			return;
		}

		$order_id   = $order->get_id();
		$summary    = $this->invoice_service->get_order_documents_summary( $order );
		$buyer_nip  = Finvo_WC_Order_Mapper::get_order_nip( $order );
		$wants_inv  = Finvo_WC_Order_Mapper::order_wants_invoice( $order );
		$invoice_id = (string) ( $summary['invoice_id'] ?? '' );
		$inv_number = (string) ( $summary['invoice_number'] ?? '' );
		$inv_kind   = (string) ( $summary['invoice_kind'] ?? '' );
		$prof_id    = (string) ( $summary['proforma_id'] ?? '' );
		$prof_num   = (string) ( $summary['proforma_number'] ?? '' );
		$ksef_num   = (string) ( $summary['ksef_number'] ?? '' );
		$ksef_stat  = strtoupper( (string) ( $summary['ksef_status'] ?? '' ) );
		$corrections = isset( $summary['corrections'] ) && is_array( $summary['corrections'] ) ? $summary['corrections'] : array();
		$last_error = (string) ( $summary['last_error'] ?? '' );
		?>
		<div class="finvo-metabox" data-order-id="<?php echo esc_attr( (string) $order_id ); ?>">
			<?php if ( ! Finvo_WC_Settings::is_configured() ) : ?>
				<div class="finvo-notice-warning">
					<?php esc_html_e( 'Wtyczka Finvo nie jest jeszcze skonfigurowana.', 'finvo-for-woocommerce' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=finvo' ) ); ?>">
						<?php esc_html_e( 'Przejdz do ustawien', 'finvo-for-woocommerce' ); ?>
					</a>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $buyer_nip || $wants_inv ) : ?>
				<div class="finvo-metabox-row">
					<span class="finvo-metabox-label"><?php esc_html_e( 'Dane klienta:', 'finvo-for-woocommerce' ); ?></span>
					<span class="finvo-metabox-value">
						<?php
						if ( '' !== $buyer_nip ) {
							echo esc_html__( 'NIP:', 'finvo-for-woocommerce' ) . ' ' . esc_html( $buyer_nip );
						}
						if ( $wants_inv ) {
							echo ( '' !== $buyer_nip ? ' - ' : '' ) . esc_html__( 'Zyczenie faktury VAT', 'finvo-for-woocommerce' );
						}
						?>
					</span>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $invoice_id ) : ?>
				<div class="finvo-metabox-row">
					<span class="finvo-metabox-label"><?php esc_html_e( 'Dokument:', 'finvo-for-woocommerce' ); ?></span>
					<span class="finvo-metabox-value">
						<strong><?php echo esc_html( '' !== $inv_number ? $inv_number : $invoice_id ); ?></strong>
						<?php if ( '' !== $inv_kind ) : ?>
							<span class="finvo-badge finvo-badge-kind"><?php echo esc_html( $inv_kind ); ?></span>
						<?php endif; ?>
					</span>
				</div>

				<div class="finvo-metabox-row">
					<span class="finvo-metabox-label"><?php esc_html_e( 'Status KSeF:', 'finvo-for-woocommerce' ); ?></span>
					<span class="finvo-metabox-value">
						<?php echo wp_kses_post( $this->render_ksef_badge_html( $ksef_stat ) ); ?>
					</span>
				</div>

				<?php if ( '' !== $ksef_num ) : ?>
					<div class="finvo-metabox-row">
						<span class="finvo-metabox-label"><?php esc_html_e( 'Numer KSeF:', 'finvo-for-woocommerce' ); ?></span>
						<span class="finvo-metabox-value"><code><?php echo esc_html( $ksef_num ); ?></code></span>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( '' !== $prof_id ) : ?>
				<div class="finvo-metabox-row">
					<span class="finvo-metabox-label"><?php esc_html_e( 'Proforma:', 'finvo-for-woocommerce' ); ?></span>
					<span class="finvo-metabox-value">
						<span><?php echo esc_html( '' !== $prof_num ? $prof_num : $prof_id ); ?></span>
						<a
							href="<?php echo esc_url( $this->build_admin_pdf_url( $order_id, $prof_id ) ); ?>"
							class="finvo-inline-link"
							target="_blank"
							rel="noopener noreferrer"
						><?php esc_html_e( 'PDF', 'finvo-for-woocommerce' ); ?></a>
					</span>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $corrections ) ) : ?>
				<div class="finvo-metabox-row">
					<span class="finvo-metabox-label"><?php esc_html_e( 'Korekty:', 'finvo-for-woocommerce' ); ?></span>
					<ul class="finvo-metabox-list">
						<?php foreach ( $corrections as $correction ) : ?>
							<?php
							if ( ! is_array( $correction ) ) {
								continue;
							}
							$corr_id  = sanitize_text_field( (string) ( $correction['id'] ?? '' ) );
							$corr_num = sanitize_text_field( (string) ( $correction['number'] ?? $corr_id ) );
							?>
							<li>
								<span><?php echo esc_html( $corr_num ); ?></span>
								<?php if ( '' !== $corr_id ) : ?>
									<a
										href="<?php echo esc_url( $this->build_admin_pdf_url( $order_id, $corr_id ) ); ?>"
										class="finvo-inline-link"
										target="_blank"
										rel="noopener noreferrer"
									><?php esc_html_e( 'PDF', 'finvo-for-woocommerce' ); ?></a>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $last_error ) : ?>
				<div class="finvo-notice-error">
					<?php echo esc_html( $last_error ); ?>
				</div>
			<?php endif; ?>

			<div class="finvo-actions">
				<?php if ( '' === $invoice_id ) : ?>
					<button
						type="button"
						class="button button-primary finvo-js-action"
						data-action="finvo_wc_issue_invoice"
						data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
						data-kind="VAT"
					>
						<?php esc_html_e( 'Wystaw fakture VAT', 'finvo-for-woocommerce' ); ?>
					</button>
					<?php if ( '' === $prof_id ) : ?>
						<button
							type="button"
							class="button finvo-js-action"
							data-action="finvo_wc_issue_invoice"
							data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
							data-kind="PROFORMA"
						>
							<?php esc_html_e( 'Wystaw proforme', 'finvo-for-woocommerce' ); ?>
						</button>
					<?php endif; ?>
				<?php else : ?>
					<?php if ( 'ACCEPTED' !== $ksef_stat ) : ?>
						<button
							type="button"
							class="button button-primary finvo-js-action"
							data-action="finvo_wc_send_ksef"
							data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
							data-invoice-id="<?php echo esc_attr( $invoice_id ); ?>"
						>
							<?php esc_html_e( 'Wyslij do KSeF', 'finvo-for-woocommerce' ); ?>
						</button>
					<?php endif; ?>

					<?php if ( '' !== $ksef_stat ) : ?>
						<button
							type="button"
							class="button finvo-js-action"
							data-action="finvo_wc_refresh_ksef"
							data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
							data-invoice-id="<?php echo esc_attr( $invoice_id ); ?>"
						>
							<?php esc_html_e( 'Odswiez status KSeF', 'finvo-for-woocommerce' ); ?>
						</button>
					<?php endif; ?>

					<button
						type="button"
						class="button finvo-js-action"
						data-action="finvo_wc_send_email"
						data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
						data-invoice-id="<?php echo esc_attr( $invoice_id ); ?>"
					>
						<?php esc_html_e( 'Wyslij e-mail', 'finvo-for-woocommerce' ); ?>
					</button>

					<a
						href="<?php echo esc_url( $this->build_admin_pdf_url( $order_id, $invoice_id ) ); ?>"
						class="button"
						target="_blank"
						rel="noopener noreferrer"
					>
						<?php esc_html_e( 'Pobierz PDF', 'finvo-for-woocommerce' ); ?>
					</a>
				<?php endif; ?>
			</div>

			<div class="finvo-metabox-feedback" aria-live="polite"></div>
		</div>
		<?php
	}

	public function add_order_column( array $columns ): array {
		$updated = array();
		$added   = false;

		foreach ( $columns as $key => $label ) {
			$updated[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$updated['finvo_invoice'] = __( 'Finvo / KSeF', 'finvo-for-woocommerce' );
				$added                    = true;
			}
		}

		if ( ! $added ) {
			$updated['finvo_invoice'] = __( 'Finvo / KSeF', 'finvo-for-woocommerce' );
		}

		return $updated;
	}

	public function render_legacy_order_column( string $column, int $post_id ): void {
		if ( 'finvo_invoice' !== $column ) {
			return;
		}

		$order = wc_get_order( $post_id );
		if ( $order instanceof \WC_Order ) {
			$this->render_order_column_content( $order );
		}
	}

	public function render_hpos_order_column( string $column, $order ): void {
		if ( 'finvo_invoice' !== $column ) {
			return;
		}

		$resolved = $this->resolve_order( $order );
		if ( $resolved ) {
			$this->render_order_column_content( $resolved );
		}
	}

	public function render_order_column_content( \WC_Order $order ): void {
		$summary     = $this->invoice_service->get_order_documents_summary( $order );
		$inv_number  = (string) ( $summary['invoice_number'] ?? '' );
		$prof_number = (string) ( $summary['proforma_number'] ?? '' );
		$ksef_status = strtoupper( (string) ( $summary['ksef_status'] ?? '' ) );
		$corrections = isset( $summary['corrections'] ) && is_array( $summary['corrections'] ) ? $summary['corrections'] : array();
		$last_error  = (string) ( $summary['last_error'] ?? '' );

		echo '<div class="finvo-col-wrap">';

		if ( '' !== $inv_number ) {
			echo '<div class="finvo-col-number">' . esc_html( $inv_number ) . '</div>';
			echo '<div class="finvo-col-meta">' . wp_kses_post( $this->render_ksef_badge_html( $ksef_status ) ) . '</div>';
		} elseif ( '' !== $prof_number ) {
			echo '<div class="finvo-col-number">' . esc_html( $prof_number ) . '</div>';
			echo '<div class="finvo-col-meta"><span class="finvo-badge finvo-badge-neutral">' . esc_html__( 'PROFORMA', 'finvo-for-woocommerce' ) . '</span></div>';
		} elseif ( '' !== $last_error ) {
			echo '<span class="finvo-badge finvo-badge-error" title="' . esc_attr( $last_error ) . '">' . esc_html__( 'Blad Finvo', 'finvo-for-woocommerce' ) . '</span>';
		} else {
			echo '<span class="finvo-col-empty">-</span>';
		}

		if ( ! empty( $corrections ) ) {
			echo '<div class="finvo-col-meta"><span class="finvo-badge finvo-badge-neutral">';
			printf(
				esc_html__( 'Korekty: %d', 'finvo-for-woocommerce' ),
				count( $corrections )
			);
			echo '</span></div>';
		}

		echo '</div>';
	}

	public function register_bulk_action( array $actions ): array {
		$actions['finvo_wc_bulk_issue_vat'] = __( 'Wystaw faktury VAT w Finvo', 'finvo-for-woocommerce' );
		return $actions;
	}

	public function handle_bulk_action( string $redirect_to, string $action, array $order_ids ): string {
		if ( 'finvo_wc_bulk_issue_vat' !== $action ) {
			return $redirect_to;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect_to;
		}

		$issued = 0;
		$failed = 0;

		foreach ( $order_ids as $raw_id ) {
			$order = wc_get_order( absint( $raw_id ) );
			if ( ! $order instanceof \WC_Order ) {
				++$failed;
				continue;
			}

			$result = $this->invoice_service->issue_invoice_for_order( $order, 'VAT', true );
			if ( is_wp_error( $result ) ) {
				++$failed;
			} else {
				++$issued;
			}
		}

		return add_query_arg(
			array(
				'finvo_bulk_done'     => 1,
				'finvo_bulk_issued'   => $issued,
				'finvo_bulk_failed'   => $failed,
				'_finvo_notice_nonce' => wp_create_nonce( 'finvo_wc_bulk_notice' ),
			),
			$redirect_to
		);
	}

	public function render_bulk_action_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( empty( $_GET['finvo_bulk_done'] ) || empty( $_GET['_finvo_notice_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_GET['_finvo_notice_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'finvo_wc_bulk_notice' ) ) {
			return;
		}

		$issued = isset( $_GET['finvo_bulk_issued'] ) ? absint( wp_unslash( $_GET['finvo_bulk_issued'] ) ) : 0;
		$failed = isset( $_GET['finvo_bulk_failed'] ) ? absint( wp_unslash( $_GET['finvo_bulk_failed'] ) ) : 0;
		$class  = $failed > 0 ? 'notice-warning' : 'notice-success';
		?>
		<div class="notice <?php echo esc_attr( $class ); ?> is-dismissible">
			<p>
				<?php
				printf(
					esc_html__( 'Finvo: wystawiono faktur VAT: %1$d, bledow: %2$d.', 'finvo-for-woocommerce' ),
					(int) $issued,
					(int) $failed
				);
				?>
			</p>
		</div>
		<?php
	}

	public function ajax_issue_invoice(): void {
		$order = $this->verify_ajax_order_request();
		if ( ! $order ) {
			return;
		}

		$raw_kind = isset( $_POST['kind'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['kind'] ) ) ) : 'VAT';
		$allowed  = array( 'VAT', 'PROFORMA', 'RECEIPT' );
		$kind     = in_array( $raw_kind, $allowed, true ) ? $raw_kind : 'VAT';

		$result = $this->invoice_service->issue_invoice_for_order( $order, $kind, true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			return;
		}

		$summary = $this->invoice_service->get_order_documents_summary( $order );
		$number  = 'PROFORMA' === $kind
			? (string) ( $summary['proforma_number'] ?? '' )
			: (string) ( $summary['invoice_number'] ?? '' );

		wp_send_json_success(
			array(
				'message' => '' !== $number
					? sprintf( __( 'Wystawiono dokument %s.', 'finvo-for-woocommerce' ), $number )
					: __( 'Dokument zostal wystawiony w Finvo.', 'finvo-for-woocommerce' ),
				'summary' => $summary,
			)
		);
	}

	public function ajax_send_ksef(): void {
		$order = $this->verify_ajax_order_request();
		if ( ! $order ) {
			return;
		}

		$invoice_id = isset( $_POST['invoice_id'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_id'] ) ) : '';
		$result     = $this->invoice_service->send_order_invoice_to_ksef( $order, '' !== $invoice_id ? $invoice_id : null );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			return;
		}

		wp_send_json_success(
			array(
				'message' => __( 'Faktura zostala wyslana do KSeF.', 'finvo-for-woocommerce' ),
				'summary' => $this->invoice_service->get_order_documents_summary( $order ),
			)
		);
	}

	public function ajax_refresh_ksef(): void {
		$order = $this->verify_ajax_order_request();
		if ( ! $order ) {
			return;
		}

		$invoice_id = isset( $_POST['invoice_id'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_id'] ) ) : '';
		$target_id  = '' !== $invoice_id ? $invoice_id : null;
		$result     = method_exists( $this->invoice_service, 'refresh_order_ksef_status' )
			? $this->invoice_service->refresh_order_ksef_status( $order, $target_id )
			: $this->invoice_service->sync_order_ksef_status( $order, $target_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			return;
		}

		wp_send_json_success(
			array(
				'message' => __( 'Zaktualizowano status KSeF.', 'finvo-for-woocommerce' ),
				'summary' => $this->invoice_service->get_order_documents_summary( $order ),
			)
		);
	}

	public function ajax_send_email(): void {
		$order = $this->verify_ajax_order_request();
		if ( ! $order ) {
			return;
		}

		$invoice_id = isset( $_POST['invoice_id'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_id'] ) ) : '';
		$result     = $this->invoice_service->send_order_invoice_email( $order, '' !== $invoice_id ? $invoice_id : null );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			return;
		}

		wp_send_json_success(
			array(
				'message' => __( 'Wyslano fakture e-mailem do klienta.', 'finvo-for-woocommerce' ),
				'summary' => $this->invoice_service->get_order_documents_summary( $order ),
			)
		);
	}

	private function verify_ajax_order_request(): ?\WC_Order {
		check_ajax_referer( 'finvo_wc_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Brak uprawnien do wykonania tej operacji.', 'finvo-for-woocommerce' ) ),
				403
			);
			return null;
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;

		if ( ! $order instanceof \WC_Order ) {
			wp_send_json_error(
				array( 'message' => __( 'Nie znaleziono zamowienia.', 'finvo-for-woocommerce' ) ),
				404
			);
			return null;
		}

		return $order;
	}

	private function resolve_order( $post_or_order ): ?\WC_Order {
		if ( $post_or_order instanceof \WC_Order ) {
			return $post_or_order;
		}

		if ( is_object( $post_or_order ) && isset( $post_or_order->ID ) ) {
			$order = wc_get_order( absint( $post_or_order->ID ) );
			return $order instanceof \WC_Order ? $order : null;
		}

		if ( is_numeric( $post_or_order ) ) {
			$order = wc_get_order( absint( $post_or_order ) );
			return $order instanceof \WC_Order ? $order : null;
		}

		return null;
	}

	private function build_admin_pdf_url( int $order_id, string $invoice_id ): string {
		return add_query_arg(
			array(
				'action'     => 'finvo_wc_download_pdf',
				'order_id'   => $order_id,
				'invoice_id' => $invoice_id,
				'_wpnonce'   => wp_create_nonce( 'finvo_wc_download_pdf_' . $order_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	private function render_ksef_badge_html( string $status ): string {
		$map = array(
			'ACCEPTED'   => array( 'finvo-badge-accepted', __( 'KSeF: Zaakceptowana', 'finvo-for-woocommerce' ) ),
			'SENT'       => array( 'finvo-badge-sent', __( 'KSeF: Wyslana', 'finvo-for-woocommerce' ) ),
			'PROCESSING' => array( 'finvo-badge-processing', __( 'KSeF: Przetwarzana', 'finvo-for-woocommerce' ) ),
			'ERROR'      => array( 'finvo-badge-error', __( 'KSeF: Blad', 'finvo-for-woocommerce' ) ),
			'REJECTED'   => array( 'finvo-badge-error', __( 'KSeF: Odrzucona', 'finvo-for-woocommerce' ) ),
		);

		if ( isset( $map[ $status ] ) ) {
			$class = $map[ $status ][0];
			$label = $map[ $status ][1];
		} elseif ( '' !== $status ) {
			$class = 'finvo-badge-neutral';
			$label = sprintf( __( 'KSeF: %s', 'finvo-for-woocommerce' ), $status );
		} else {
			$class = 'finvo-badge-neutral';
			$label = __( 'KSeF: Nie wyslano', 'finvo-for-woocommerce' );
		}

		return '<span class="finvo-badge ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}
}
