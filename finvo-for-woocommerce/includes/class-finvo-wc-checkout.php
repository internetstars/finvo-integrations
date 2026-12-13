<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Checkout {

	public const META_BILLING_NIP = '_billing_finvo_nip';

	public const META_WANT_INVOICE = '_billing_finvo_want_invoice';

	public function register_hooks(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'add_classic_checkout_fields' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_scripts' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_classic_checkout_fields' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_classic_checkout_fields' ), 20, 2 );
		add_action( 'woocommerce_init', array( $this, 'register_block_checkout_fields' ) );
		add_action( 'woocommerce_validate_additional_field', array( $this, 'validate_block_checkout_field' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'sync_block_checkout_meta' ), 10, 1 );
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'add_admin_billing_fields' ) );
		add_action( 'woocommerce_email_customer_details', array( $this, 'display_nip_in_emails' ), 25, 4 );
	}

	public function add_classic_checkout_fields( array $fields ): array {
		$want_enabled = 'yes' === Finvo_WC_Settings::get( 'checkout_want_invoice_checkbox', 'yes' );
		$nip_enabled  = 'yes' === Finvo_WC_Settings::get( 'checkout_nip_enabled', 'yes' );
		$nip_required = 'yes' === Finvo_WC_Settings::get( 'checkout_nip_required', 'no' );

		if ( $want_enabled ) {
			$fields['billing']['billing_finvo_want_invoice'] = array(
				'type'     => 'checkbox',
				'label'    => __( 'Chce otrzymac fakture VAT', 'finvo-for-woocommerce' ),
				'required' => false,
				'class'    => array( 'form-row-wide', 'finvo-want-invoice-field' ),
				'priority' => 34,
			);
		}

		if ( $nip_enabled ) {
			$default_nip = '';
			if ( is_user_logged_in() ) {
				$default_nip = (string) get_user_meta( get_current_user_id(), self::META_BILLING_NIP, true );
			}

			$fields['billing']['billing_finvo_nip'] = array(
				'type'        => 'text',
				'label'       => __( 'NIP / VAT UE', 'finvo-for-woocommerce' ),
				'placeholder' => __( 'np. 5252445767 lub DE123456789', 'finvo-for-woocommerce' ),
				'required'    => $nip_required && ! $want_enabled,
				'default'     => $default_nip,
				'class'       => array( 'form-row-wide', 'finvo-nip-field' ),
				'priority'    => 35,
				'maxlength'   => 32,
			);
		}

		return $fields;
	}

	public function enqueue_checkout_scripts(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		$nip_enabled  = 'yes' === Finvo_WC_Settings::get( 'checkout_nip_enabled', 'yes' );
		$want_enabled = 'yes' === Finvo_WC_Settings::get( 'checkout_want_invoice_checkbox', 'yes' );

		if ( ! $nip_enabled && ! $want_enabled ) {
			return;
		}

		$script_path = FINVO_WC_DIR . 'assets/js/finvo-checkout.js';
		if ( ! file_exists( $script_path ) ) {
			return;
		}

		wp_enqueue_script(
			'finvo-wc-checkout',
			FINVO_WC_URL . 'assets/js/finvo-checkout.js',
			array(),
			FINVO_WC_VERSION,
			true
		);

		wp_localize_script(
			'finvo-wc-checkout',
			'finvoWcCheckout',
			array(
				'nipRequired'         => 'yes' === Finvo_WC_Settings::get( 'checkout_nip_required', 'no' ),
				'wantInvoiceCheckbox' => $want_enabled,
			)
		);
	}

	public function validate_classic_checkout_fields(): void {
		if ( 'yes' !== Finvo_WC_Settings::get( 'checkout_nip_enabled', 'yes' ) ) {
			return;
		}

		$raw_nip        = isset( $_POST['billing_finvo_nip'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_finvo_nip'] ) ) : '';
		$country        = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : 'PL';
		$nip_required   = 'yes' === Finvo_WC_Settings::get( 'checkout_nip_required', 'no' );
		$want_enabled   = 'yes' === Finvo_WC_Settings::get( 'checkout_want_invoice_checkbox', 'yes' );
		$want_requested = isset( $_POST['billing_finvo_want_invoice'] ) && ! empty( $_POST['billing_finvo_want_invoice'] );
		$must_have_nip  = $nip_required && ( ! $want_enabled || $want_requested );

		if ( $must_have_nip && '' === trim( $raw_nip ) ) {
			wc_add_notice( __( 'Pole NIP / VAT UE jest wymagane.', 'finvo-for-woocommerce' ), 'error' );
			return;
		}

		if ( '' !== trim( $raw_nip ) && ! Finvo_WC_Nip_Validator::is_valid( $raw_nip, $country ) ) {
			wc_add_notice(
				__( 'Podany numer NIP / VAT UE jest nieprawidlowy. Sprawdz poprawnosc numeru i sprobuj ponownie.', 'finvo-for-woocommerce' ),
				'error'
			);
		}
	}

	public function save_classic_checkout_fields( \WC_Order $order, array $data ): void {
		$raw_nip = '';
		if ( isset( $data['billing_finvo_nip'] ) ) {
			$raw_nip = (string) $data['billing_finvo_nip'];
		} elseif ( isset( $_POST['billing_finvo_nip'] ) ) {
			$raw_nip = sanitize_text_field( wp_unslash( $_POST['billing_finvo_nip'] ) );
		}

		$clean_nip = Finvo_WC_Nip_Validator::normalize( sanitize_text_field( $raw_nip ) );

		$raw_want = null;
		if ( array_key_exists( 'billing_finvo_want_invoice', $data ) ) {
			$raw_want = $data['billing_finvo_want_invoice'];
		} elseif ( isset( $_POST['billing_finvo_want_invoice'] ) ) {
			$raw_want = sanitize_text_field( wp_unslash( $_POST['billing_finvo_want_invoice'] ) );
		}

		$want_invoice = ( ! empty( $raw_want ) || '' !== $clean_nip ) ? 'yes' : 'no';

		if ( '' !== $clean_nip ) {
			$order->update_meta_data( self::META_BILLING_NIP, $clean_nip );
			$customer_id = (int) $order->get_customer_id();
			if ( $customer_id > 0 ) {
				update_user_meta( $customer_id, self::META_BILLING_NIP, $clean_nip );
			}
		}

		if ( 'yes' === Finvo_WC_Settings::get( 'checkout_want_invoice_checkbox', 'yes' ) || 'yes' === $want_invoice ) {
			$order->update_meta_data( self::META_WANT_INVOICE, $want_invoice );
		}
	}

	public function register_block_checkout_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		if ( 'yes' === Finvo_WC_Settings::get( 'checkout_want_invoice_checkbox', 'yes' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'            => 'finvo/want_invoice',
					'label'         => __( 'Chce otrzymac fakture VAT', 'finvo-for-woocommerce' ),
					'optionalLabel' => __( 'Chce otrzymac fakture VAT', 'finvo-for-woocommerce' ),
					'location'      => 'contact',
					'type'          => 'checkbox',
					'required'      => false,
				)
			);
		}

		if ( 'yes' === Finvo_WC_Settings::get( 'checkout_nip_enabled', 'yes' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'            => 'finvo/nip',
					'label'         => __( 'NIP / VAT UE', 'finvo-for-woocommerce' ),
					'optionalLabel' => __( 'NIP / VAT UE (opcjonalnie)', 'finvo-for-woocommerce' ),
					'location'      => 'contact',
					'type'          => 'text',
					'required'      => 'yes' === Finvo_WC_Settings::get( 'checkout_nip_required', 'no' ),
					'attributes'    => array(
						'autocomplete' => 'organization',
						'maxLength'    => 32,
					),
				)
			);
		}
	}

	public function validate_block_checkout_field( \WP_Error $errors, string $field_key, $field_value ): void {
		if ( 'finvo/nip' !== $field_key && ! str_ends_with( $field_key, '/finvo/nip' ) ) {
			return;
		}

		$raw = trim( (string) $field_value );
		if ( '' === $raw ) {
			return;
		}

		$country = 'PL';
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$customer_country = trim( (string) WC()->customer->get_billing_country() );
			if ( '' !== $customer_country ) {
				$country = $customer_country;
			}
		}

		if ( ! Finvo_WC_Nip_Validator::is_valid( $raw, $country ) ) {
			$errors->add(
				'finvo_invalid_nip',
				__( 'Podany numer NIP / VAT UE jest nieprawidlowy.', 'finvo-for-woocommerce' )
			);
		}
	}

	public function sync_block_checkout_meta( \WC_Order $order ): void {
		$nip     = Finvo_WC_Order_Mapper::get_order_nip( $order );
		$changed = false;

		if ( '' !== $nip && '' === trim( (string) $order->get_meta( self::META_BILLING_NIP, true ) ) ) {
			$order->update_meta_data( self::META_BILLING_NIP, $nip );
			$changed     = true;
			$customer_id = (int) $order->get_customer_id();
			if ( $customer_id > 0 ) {
				update_user_meta( $customer_id, self::META_BILLING_NIP, $nip );
			}
		}

		if ( '' === trim( (string) $order->get_meta( self::META_WANT_INVOICE, true ) ) ) {
			$wants = Finvo_WC_Order_Mapper::order_wants_invoice( $order );
			if ( $wants ) {
				$order->update_meta_data( self::META_WANT_INVOICE, 'yes' );
				$changed = true;
			}
		}

		if ( $changed ) {
			$order->save();
		}
	}

	public function add_admin_billing_fields( array $fields ): array {
		$fields['finvo_nip'] = array(
			'label' => __( 'NIP / VAT UE', 'finvo-for-woocommerce' ),
			'show'  => true,
		);

		return $fields;
	}

	public function display_nip_in_emails( \WC_Order $order, bool $sent_to_admin, bool $plain_text, $email ): void {
		$nip = Finvo_WC_Order_Mapper::get_order_nip( $order );
		if ( '' === $nip ) {
			return;
		}

		if ( $plain_text ) {
			echo "\n" . esc_html__( 'NIP / VAT UE:', 'finvo-for-woocommerce' ) . ' ' . esc_html( $nip ) . "\n";
			return;
		}

		echo '<p><strong>' . esc_html__( 'NIP / VAT UE:', 'finvo-for-woocommerce' ) . '</strong> ' . esc_html( $nip ) . '</p>';
	}
}
