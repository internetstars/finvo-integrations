<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Admin_Settings {

	private ?Finvo_WC_Api_Client $api_client;

	public function __construct( ?Finvo_WC_Api_Client $api_client = null ) {
		$this->api_client = $api_client;
	}

	public function register_hooks(): void {
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_settings_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_finvo', array( $this, 'render_settings_page' ) );
		add_action( 'woocommerce_update_options_finvo', array( $this, 'save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_finvo_wc_test_connection', array( $this, 'ajax_test_connection' ) );

		if ( defined( 'FINVO_WC_FILE' ) ) {
			add_filter(
				'plugin_action_links_' . plugin_basename( FINVO_WC_FILE ),
				array( $this, 'add_plugin_action_links' )
			);
		}
	}

	public function add_settings_tab( array $tabs ): array {
		$tabs['finvo'] = __( 'Finvo', 'finvo-for-woocommerce' );
		return $tabs;
	}

	public function add_plugin_action_links( array $links ): array {
		$settings_url  = admin_url( 'admin.php?page=wc-settings&tab=finvo' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Ustawienia', 'finvo-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	public function enqueue_admin_assets( string $hook_suffix = '' ): void {
		if ( ! $this->should_enqueue_assets( $hook_suffix ) ) {
			return;
		}

		$version = defined( 'FINVO_WC_VERSION' ) ? FINVO_WC_VERSION : '1.0.0';
		$base    = defined( 'FINVO_WC_URL' ) ? FINVO_WC_URL : '';

		wp_enqueue_style(
			'finvo-wc-admin',
			$base . 'assets/css/finvo-admin.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'finvo-wc-admin',
			$base . 'assets/js/finvo-admin.js',
			array(),
			$version,
			true
		);

		wp_localize_script(
			'finvo-wc-admin',
			'finvoWcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'finvo_wc_admin' ),
				'i18n'    => array(
					'testing'           => __( 'Laczenie z Finvo API i pobieranie slownikow...', 'finvo-for-woocommerce' ),
					'processing'        => __( 'Przetwarzanie operacji w Finvo...', 'finvo-for-woocommerce' ),
					'connectionSuccess' => __( 'Polaczenie z Finvo aktywne.', 'finvo-for-woocommerce' ),
					'connectionError'   => __( 'Nie udalo sie polaczyc z Finvo API.', 'finvo-for-woocommerce' ),
					'requestError'      => __( 'Blad komunikacji z serwerem WordPress.', 'finvo-for-woocommerce' ),
					'companyLabel'      => __( 'Firma:', 'finvo-for-woocommerce' ),
					'nipLabel'          => __( 'NIP:', 'finvo-for-woocommerce' ),
					'ksefLabel'         => __( 'KSeF:', 'finvo-for-woocommerce' ),
					'ksefEnabled'       => __( 'wlaczony', 'finvo-for-woocommerce' ),
					'ksefDisabled'      => __( 'wylaczony', 'finvo-for-woocommerce' ),
					'templatesLabel'    => __( 'Szablony PDF:', 'finvo-for-woocommerce' ),
					'bankAccountsLabel' => __( 'Rachunki bankowe:', 'finvo-for-woocommerce' ),
					'warehousesLabel'   => __( 'Magazyny:', 'finvo-for-woocommerce' ),
					'defaultOption'     => __( 'Domyslny z Finvo', 'finvo-for-woocommerce' ),
				),
			)
		);
	}

	private function should_enqueue_assets( string $hook_suffix ): bool {
		if ( 'woocommerce_page_wc-settings' === $hook_suffix ) {
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			if ( 'finvo' === $tab ) {
				return true;
			}
		}

		if ( 'woocommerce_page_wc-orders' === $hook_suffix ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) ) {
			$allowed_screens = array(
				'shop_order',
				'edit-shop_order',
				'woocommerce_page_wc-orders',
			);
			if ( in_array( $screen->id, $allowed_screens, true ) ) {
				return true;
			}
		}

		return false;
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings     = Finvo_WC_Settings::get_all();
		$dictionaries = Finvo_WC_Settings::get_dictionaries();
		$company      = isset( $dictionaries['company'] ) && is_array( $dictionaries['company'] ) ? $dictionaries['company'] : array();
		$templates    = isset( $dictionaries['templates'] ) && is_array( $dictionaries['templates'] ) ? $dictionaries['templates'] : array();
		$banks        = isset( $dictionaries['bankAccounts'] ) && is_array( $dictionaries['bankAccounts'] )
			? $dictionaries['bankAccounts']
			: ( isset( $dictionaries['bankaccounts'] ) && is_array( $dictionaries['bankaccounts'] ) ? $dictionaries['bankaccounts'] : array() );
		$warehouses   = isset( $dictionaries['warehouses'] ) && is_array( $dictionaries['warehouses'] ) ? $dictionaries['warehouses'] : array();
		$saved_key    = (string) ( $settings['api_key'] ?? '' );
		$masked_key   = '' !== $saved_key ? Finvo_WC_Settings::mask_api_key( $saved_key ) : '';

		wp_nonce_field( 'finvo_wc_save_settings', 'finvo_wc_settings_nonce' );
		?>
		<div class="finvo-settings-wrap">
			<h2><?php esc_html_e( 'Polaczenie z Finvo API', 'finvo-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Skonfiguruj klucz API wygenerowany w panelu Finvo (Ustawienia -> Klucze API).', 'finvo-for-woocommerce' ); ?></p>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">
							<label for="finvo_wc_api_url"><?php esc_html_e( 'Adres Finvo API', 'finvo-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="url"
								id="finvo_wc_api_url"
								name="finvo_wc[api_url]"
								value="<?php echo esc_attr( (string) ( $settings['api_url'] ?? '' ) ); ?>"
								class="regular-text"
								placeholder="https://api.finvo.pl"
							/>
							<p class="description"><?php esc_html_e( 'Domyslny adres produkcyjny: https://api.finvo.pl', 'finvo-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="finvo_wc_api_key"><?php esc_html_e( 'Klucz API Finvo', 'finvo-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="password"
								id="finvo_wc_api_key"
								name="finvo_wc[api_key]"
								value=""
								class="regular-text"
								autocomplete="new-password"
								placeholder="<?php echo esc_attr( '' !== $masked_key ? $masked_key : __( 'Wklej klucz API (np. fnv_...)', 'finvo-for-woocommerce' ) ); ?>"
							/>
							<?php if ( '' !== $masked_key ) : ?>
								<p class="description">
									<?php
									printf(
										esc_html__( 'Zapisany klucz: %s. Pozostaw pole puste, aby zachowac obecny klucz.', 'finvo-for-woocommerce' ),
										'<code>' . esc_html( $masked_key ) . '</code>'
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="finvo_wc_company_id"><?php esc_html_e( 'ID firmy (opcjonalnie)', 'finvo-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="finvo_wc_company_id"
								name="finvo_wc[company_id]"
								value="<?php echo esc_attr( (string) ( $settings['company_id'] ?? '' ) ); ?>"
								class="regular-text"
							/>
							<p class="description"><?php esc_html_e( 'Wymagane tylko wtedy, gdy klucz API ma dostep do wielu firm.', 'finvo-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status polaczenia', 'finvo-for-woocommerce' ); ?></th>
						<td>
							<button type="button" id="finvo-wc-test-connection" class="button button-secondary">
								<?php esc_html_e( 'Testuj polaczenie i pobierz slowniki', 'finvo-for-woocommerce' ); ?>
							</button>
							<?php $this->render_connection_status_box( $company, $templates, $banks, $warehouses ); ?>
						</td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Automatyzacja dokumentow', 'finvo-for-woocommerce' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					$this->render_checkbox_row(
						'auto_proforma_on_hold',
						__( 'Proforma przy statusie Wstrzymane', 'finvo-for-woocommerce' ),
						__( 'Automatycznie wystawiaj fakture proforma, gdy zamowienie przejdzie w status on-hold.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_vat_on_processing',
						__( 'Faktura przy statusie W trakcie realizacji', 'finvo-for-woocommerce' ),
						__( 'Automatycznie wystawiaj dokument sprzedazy przy statusie processing.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_vat_on_completed',
						__( 'Faktura przy statusie Zrealizowane', 'finvo-for-woocommerce' ),
						__( 'Automatycznie wystawiaj dokument sprzedazy przy statusie completed.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_correction_on_refund',
						__( 'Korekta przy zwrocie', 'finvo-for-woocommerce' ),
						__( 'Automatycznie wystawiaj fakture korygujaca (KOR) przy zwrocie pelnym lub czesciowym.', 'finvo-for-woocommerce' ),
						$settings
					);
					?>
					<tr>
						<th scope="row">
							<label for="finvo_wc_default_document_kind"><?php esc_html_e( 'Domyslny typ dokumentu', 'finvo-for-woocommerce' ); ?></label>
						</th>
						<td>
							<select id="finvo_wc_default_document_kind" name="finvo_wc[default_document_kind]">
								<?php
								$kinds   = array(
									'VAT'      => __( 'Faktura VAT', 'finvo-for-woocommerce' ),
									'PROFORMA' => __( 'Faktura Proforma', 'finvo-for-woocommerce' ),
									'RECEIPT'  => __( 'Paragon / Rachunek', 'finvo-for-woocommerce' ),
								);
								$current = (string) ( $settings['default_document_kind'] ?? 'VAT' );
								foreach ( $kinds as $value => $label ) {
									printf(
										'<option value="%s"%s>%s</option>',
										esc_attr( $value ),
										selected( $current, $value, false ),
										esc_html( $label )
									);
								}
								?>
							</select>
						</td>
					</tr>
					<?php
					$this->render_checkbox_row(
						'issue_only_if_requested',
						__( 'Wystawiaj tylko na zyczenie klienta', 'finvo-for-woocommerce' ),
						__( 'Automatycznie wystawiaj fakture tylko gdy klient zaznaczyl chec otrzymania faktury lub podal NIP.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_send_ksef',
						__( 'Automatyczna wysylka do KSeF', 'finvo-for-woocommerce' ),
						__( 'Automatycznie wysylaj wystawione faktury VAT oraz korekty do KSeF 2.0.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_send_email',
						__( 'Automatyczna wysylka e-mail z Finvo', 'finvo-for-woocommerce' ),
						__( 'Wysylaj fakture PDF bezposrednio na adres e-mail klienta po jej wystawieniu.', 'finvo-for-woocommerce' ),
						$settings
					);
					?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Podatki, JPK i magazyn', 'finvo-for-woocommerce' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					$this->render_checkbox_row(
						'b2c_without_nip_as_fp',
						__( 'B2C bez NIP jako FP (JPK_V7)', 'finvo-for-woocommerce' ),
						__( 'Oznaczaj faktury dla konsumentow bez numeru NIP atrybutem FP w JPK_V7.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_detect_oss',
						__( 'Automatyczna detekcja VAT OSS', 'finvo-for-woocommerce' ),
						__( 'Wykrywaj sprzedaz B2C do innych krajow UE jako procedure VAT OSS (WSTO_EE).', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_create_client',
						__( 'Automatyczne tworzenie kontrahenta', 'finvo-for-woocommerce' ),
						__( 'Tworz lub aktualizuj kartoteke kontrahenta w CRM Finvo podczas wystawiania faktury.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'auto_match_sku',
						__( 'Dopasowanie produktow po SKU', 'finvo-for-woocommerce' ),
						__( 'Automatycznie lacz pozycje zamowienia z kartoteka produktow Finvo po kodzie SKU.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'deduct_warehouse_stock',
						__( 'Zdejmowanie stanu magazynowego (WZ)', 'finvo-for-woocommerce' ),
						__( 'Generuj dokument WZ i pomniejszaj stany magazynowe w Finvo przy wystawieniu faktury.', 'finvo-for-woocommerce' ),
						$settings
					);
					?>
					<tr>
						<th scope="row">
							<label for="finvo_wc_template_id"><?php esc_html_e( 'Szablon PDF', 'finvo-for-woocommerce' ); ?></label>
						</th>
						<td>
							<select id="finvo_wc_template_id" name="finvo_wc[template_id]">
								<option value=""><?php esc_html_e( 'Domyslny z Finvo', 'finvo-for-woocommerce' ); ?></option>
								<?php
								$selected_tpl = (string) ( $settings['template_id'] ?? '' );
								foreach ( $templates as $tpl ) {
									if ( ! is_array( $tpl ) || empty( $tpl['id'] ) ) {
										continue;
									}
									$tpl_id   = (string) $tpl['id'];
									$tpl_name = (string) ( $tpl['name'] ?? $tpl_id );
									printf(
										'<option value="%s"%s>%s</option>',
										esc_attr( $tpl_id ),
										selected( $selected_tpl, $tpl_id, false ),
										esc_html( $tpl_name )
									);
								}
								?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="finvo_wc_bank_account_id"><?php esc_html_e( 'Rachunek bankowy', 'finvo-for-woocommerce' ); ?></label>
						</th>
						<td>
							<select id="finvo_wc_bank_account_id" name="finvo_wc[bank_account_id]">
								<option value=""><?php esc_html_e( 'Domyslny z Finvo', 'finvo-for-woocommerce' ); ?></option>
								<?php
								$selected_bank = (string) ( $settings['bank_account_id'] ?? '' );
								foreach ( $banks as $bank ) {
									if ( ! is_array( $bank ) || empty( $bank['id'] ) ) {
										continue;
									}
									$bank_id    = (string) $bank['id'];
									$bank_label = $this->format_bank_account_label( $bank );
									printf(
										'<option value="%s"%s>%s</option>',
										esc_attr( $bank_id ),
										selected( $selected_bank, $bank_id, false ),
										esc_html( $bank_label )
									);
								}
								?>
							</select>
						</td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Checkout i PDF dla klienta', 'finvo-for-woocommerce' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					$this->render_checkbox_row(
						'checkout_nip_enabled',
						__( 'Pole NIP na stronie zamowienia', 'finvo-for-woocommerce' ),
						__( 'Wyswietlaj pole NIP / VAT UE z walidacja sumy kontrolnej w formularzu zamowienia.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'checkout_nip_required',
						__( 'Wymagaj NIP przy fakturze', 'finvo-for-woocommerce' ),
						__( 'Wymagaj podania poprawnego numeru NIP lub VAT UE, gdy klient prosi o fakture VAT.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'checkout_want_invoice_checkbox',
						__( 'Checkbox "Chce fakture VAT"', 'finvo-for-woocommerce' ),
						__( 'Wyswietlaj pole wyboru "Chce fakture VAT" w formularzu checkout.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'customer_pdf_download',
						__( 'Pobieranie PDF w Moje konto', 'finvo-for-woocommerce' ),
						__( 'Udostepniaj klientowi przycisk pobierania faktury PDF w Moje konto i na stronie podziekowania.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'email_pdf_link',
						__( 'Link do PDF w e-mailach WooCommerce', 'finvo-for-woocommerce' ),
						__( 'Dodawaj bezpieczny link do pobrania faktury PDF w wiadomosciach e-mail o zamowieniu.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'debug_log',
						__( 'Logowanie diagnostyczne', 'finvo-for-woocommerce' ),
						__( 'Zapisuj szczegolowe zdarzenia integracji w WooCommerce -> Status -> Logi.', 'finvo-for-woocommerce' ),
						$settings
					);
					$this->render_checkbox_row(
						'remove_data_on_uninstall',
						__( 'Usuwanie danych przy odinstalowaniu', 'finvo-for-woocommerce' ),
						__( 'Usun opcje konfiguracyjne i pobrane slowniki Finvo po odinstalowaniu wtyczki.', 'finvo-for-woocommerce' ),
						$settings
					);
					?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function render_connection_status_box( array $company, array $templates, array $banks, array $warehouses ): void {
		if ( empty( $company ) ) {
			?>
			<div id="finvo-wc-connection-status" class="finvo-status-box finvo-status-idle" aria-live="polite">
				<?php esc_html_e( 'Nie zweryfikowano jeszcze polaczenia z Finvo API.', 'finvo-for-woocommerce' ); ?>
			</div>
			<?php
			return;
		}

		$company_name = (string) ( $company['name'] ?? '' );
		$company_nip  = (string) ( $company['taxNo'] ?? $company['taxno'] ?? '' );
		$ksef_enabled = ! empty( $company['ksefEnabled'] ) || ! empty( $company['ksefenabled'] );
		$ksef_env     = (string) ( $company['ksefEnvironment'] ?? $company['ksefenvironment'] ?? 'test' );
		?>
		<div id="finvo-wc-connection-status" class="finvo-status-box finvo-status-success" aria-live="polite">
			<div><strong><?php esc_html_e( 'Polaczenie z Finvo aktywne.', 'finvo-for-woocommerce' ); ?></strong></div>
			<div class="finvo-status-meta">
				<span><?php echo esc_html__( 'Firma:', 'finvo-for-woocommerce' ) . ' ' . esc_html( $company_name ); ?></span>
				<?php if ( '' !== $company_nip ) : ?>
					<span><?php echo esc_html__( 'NIP:', 'finvo-for-woocommerce' ) . ' ' . esc_html( $company_nip ); ?></span>
				<?php endif; ?>
				<span>
					<?php
					echo esc_html__( 'KSeF:', 'finvo-for-woocommerce' ) . ' ' . esc_html(
						$ksef_enabled
							? sprintf( '%s (%s)', __( 'wlaczony', 'finvo-for-woocommerce' ), $ksef_env )
							: __( 'wylaczony', 'finvo-for-woocommerce' )
					);
					?>
				</span>
			</div>
			<div class="finvo-status-meta">
				<span><?php echo esc_html__( 'Szablony PDF:', 'finvo-for-woocommerce' ) . ' ' . esc_html( (string) count( $templates ) ); ?></span>
				<span><?php echo esc_html__( 'Rachunki bankowe:', 'finvo-for-woocommerce' ) . ' ' . esc_html( (string) count( $banks ) ); ?></span>
				<span><?php echo esc_html__( 'Magazyny:', 'finvo-for-woocommerce' ) . ' ' . esc_html( (string) count( $warehouses ) ); ?></span>
			</div>
		</div>
		<?php
	}

	private function render_checkbox_row( string $key, string $title, string $description, array $settings ): void {
		$checked = 'yes' === ( $settings[ $key ] ?? 'no' );
		$id      = 'finvo_wc_' . $key;
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $title ); ?></th>
			<td>
				<label for="<?php echo esc_attr( $id ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $id ); ?>"
						name="finvo_wc[<?php echo esc_attr( $key ); ?>]"
						value="yes"
						<?php checked( $checked ); ?>
					/>
					<?php echo esc_html( $description ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	private function format_bank_account_label( array $bank ): string {
		$name     = (string) ( $bank['name'] ?? '' );
		$number   = (string) ( $bank['accountNumber'] ?? $bank['accountnumber'] ?? '' );
		$currency = (string) ( $bank['currency'] ?? '' );
		$parts    = array();

		if ( '' !== $name ) {
			$parts[] = $name;
		}
		if ( '' !== $number ) {
			$parts[] = $number;
		}
		if ( '' !== $currency ) {
			$parts[] = '(' . $currency . ')';
		}

		return ! empty( $parts ) ? implode( ' - ', $parts ) : (string) ( $bank['id'] ?? '' );
	}

	public function save_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! isset( $_POST['finvo_wc_settings_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['finvo_wc_settings_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'finvo_wc_save_settings' ) ) {
			return;
		}

		$raw_input = array();
		if ( isset( $_POST['finvo_wc'] ) && is_array( $_POST['finvo_wc'] ) ) {
			$raw_input = wp_unslash( $_POST['finvo_wc'] );
		}

		$existing = Finvo_WC_Settings::get_all();
		$defaults = Finvo_WC_Settings::get_defaults();
		$payload  = array();

		$checkbox_keys = array(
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

		foreach ( $checkbox_keys as $checkbox_key ) {
			$payload[ $checkbox_key ] = ( isset( $raw_input[ $checkbox_key ] ) && 'yes' === $raw_input[ $checkbox_key ] ) ? 'yes' : 'no';
		}

		$payload['api_url']               = isset( $raw_input['api_url'] ) ? esc_url_raw( (string) $raw_input['api_url'] ) : (string) ( $defaults['api_url'] ?? '' );
		$payload['company_id']            = isset( $raw_input['company_id'] ) ? sanitize_text_field( (string) $raw_input['company_id'] ) : '';
		$payload['default_document_kind'] = isset( $raw_input['default_document_kind'] ) ? sanitize_text_field( (string) $raw_input['default_document_kind'] ) : 'VAT';
		$payload['template_id']           = isset( $raw_input['template_id'] ) ? sanitize_text_field( (string) $raw_input['template_id'] ) : '';
		$payload['bank_account_id']       = isset( $raw_input['bank_account_id'] ) ? sanitize_text_field( (string) $raw_input['bank_account_id'] ) : '';

		$submitted_key = isset( $raw_input['api_key'] ) ? trim( sanitize_text_field( (string) $raw_input['api_key'] ) ) : '';
		$existing_key  = (string) ( $existing['api_key'] ?? '' );
		$masked_key    = '' !== $existing_key ? Finvo_WC_Settings::mask_api_key( $existing_key ) : '';

		if ( '' === $submitted_key || ( '' !== $masked_key && $submitted_key === $masked_key ) ) {
			$payload['api_key'] = $existing_key;
		} else {
			$payload['api_key'] = $submitted_key;
		}

		$sanitized = Finvo_WC_Settings::sanitize( $payload );
		Finvo_WC_Settings::update( $sanitized );
	}

	public function ajax_test_connection(): void {
		check_ajax_referer( 'finvo_wc_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Brak uprawnien do wykonania tej operacji.', 'finvo-for-woocommerce' ) ),
				403
			);
			return;
		}

		$stored_url     = (string) Finvo_WC_Settings::get( 'api_url', '' );
		$stored_key     = (string) Finvo_WC_Settings::get( 'api_key', '' );
		$stored_company = (string) Finvo_WC_Settings::get( 'company_id', '' );
		$masked_stored  = '' !== $stored_key ? Finvo_WC_Settings::mask_api_key( $stored_key ) : '';

		$posted_url     = isset( $_POST['api_url'] ) ? trim( esc_url_raw( wp_unslash( $_POST['api_url'] ) ) ) : '';
		$posted_key     = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		$posted_company = isset( $_POST['company_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['company_id'] ) ) ) : '';

		$api_url    = '' !== $posted_url ? $posted_url : $stored_url;
		$api_key    = ( '' === $posted_key || ( '' !== $masked_stored && $posted_key === $masked_stored ) ) ? $stored_key : $posted_key;
		$company_id = '' !== $posted_company ? $posted_company : $stored_company;

		if ( '' === $api_key ) {
			wp_send_json_error(
				array( 'message' => __( 'Podaj klucz API Finvo przed przetestowaniem polaczenia.', 'finvo-for-woocommerce' ) ),
				400
			);
			return;
		}

		$client   = $this->api_client && '' === $posted_url && '' === $posted_key && '' === $posted_company
			? $this->api_client
			: new Finvo_WC_Api_Client( $api_url, $api_key, '' !== $company_id ? $company_id : null );
		$response = $client->ping();

		if ( is_wp_error( $response ) ) {
			wp_send_json_error(
				array( 'message' => $response->get_error_message() ),
				400
			);
			return;
		}

		Finvo_WC_Settings::save_dictionaries( $response );

		$company    = isset( $response['company'] ) && is_array( $response['company'] ) ? $response['company'] : array();
		$templates  = isset( $response['templates'] ) && is_array( $response['templates'] ) ? $response['templates'] : array();
		$banks      = isset( $response['bankAccounts'] ) && is_array( $response['bankAccounts'] ) ? $response['bankAccounts'] : array();
		$warehouses = isset( $response['warehouses'] ) && is_array( $response['warehouses'] ) ? $response['warehouses'] : array();

		$normalized_templates = array();
		foreach ( $templates as $tpl ) {
			if ( is_array( $tpl ) && ! empty( $tpl['id'] ) ) {
				$normalized_templates[] = array(
					'id'   => sanitize_text_field( (string) $tpl['id'] ),
					'name' => sanitize_text_field( (string) ( $tpl['name'] ?? $tpl['id'] ) ),
				);
			}
		}

		$normalized_banks = array();
		foreach ( $banks as $bank ) {
			if ( is_array( $bank ) && ! empty( $bank['id'] ) ) {
				$normalized_banks[] = array(
					'id'    => sanitize_text_field( (string) $bank['id'] ),
					'label' => sanitize_text_field( $this->format_bank_account_label( $bank ) ),
				);
			}
		}

		wp_send_json_success(
			array(
				'company_id'          => sanitize_text_field( (string) ( $company['id'] ?? '' ) ),
				'company_name'        => sanitize_text_field( (string) ( $company['name'] ?? '' ) ),
				'company_nip'         => sanitize_text_field( (string) ( $company['taxNo'] ?? '' ) ),
				'ksef_enabled'        => ! empty( $company['ksefEnabled'] ),
				'ksef_environment'    => sanitize_text_field( (string) ( $company['ksefEnvironment'] ?? 'test' ) ),
				'templates_count'     => count( $normalized_templates ),
				'bank_accounts_count' => count( $normalized_banks ),
				'warehouses_count'    => count( $warehouses ),
				'templates'           => $normalized_templates,
				'bank_accounts'       => $normalized_banks,
			)
		);
	}
}
