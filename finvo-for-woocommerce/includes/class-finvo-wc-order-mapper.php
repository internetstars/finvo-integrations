<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Finvo_WC_Order_Mapper {

	private const STANDARD_VAT_RATES = array( 23, 8, 5, 0, 19, 20, 21, 22, 24, 25, 27 );

	private const NIP_META_KEYS = array(
		'_billing_finvo_nip',
		'_wc_billing/finvo/nip',
		'_wc_other/finvo/nip',
		'_billing_nip',
		'_billing_vat_number',
		'_vat_number',
		'billing_nip',
		'vat_number',
		'_billing_eu_vat_number',
		'_billing_tax_id',
		'_billing_tax_no',
		'_fakturownia_nip',
		'_wfirma_nip',
		'_infakt_nip',
	);

	private const WANT_INVOICE_META_KEYS = array(
		'_billing_finvo_want_invoice',
		'_wc_billing/finvo/want_invoice',
		'_wc_other/finvo/want_invoice',
		'_billing_want_invoice',
		'billing_want_invoice',
		'want_invoice',
		'_fakturownia_faktura',
		'_wfirma_faktura',
		'_infakt_faktura',
	);

	private const GTU_META_KEYS = array(
		'_finvo_gtu_code',
		'finvo_gtu_code',
		'_gtu_code',
		'gtu_code',
	);

	public static function get_order_nip( \WC_Order $order ): string {
		foreach ( self::NIP_META_KEYS as $meta_key ) {
			$raw = $order->get_meta( $meta_key, true );
			if ( is_string( $raw ) || is_numeric( $raw ) ) {
				$normalized = Finvo_WC_Nip_Validator::normalize( (string) $raw );
				if ( '' !== $normalized ) {
					return $normalized;
				}
			}
		}

		return '';
	}

	public static function order_wants_invoice( \WC_Order $order ): bool {
		if ( '' !== self::get_order_nip( $order ) ) {
			return true;
		}

		foreach ( self::WANT_INVOICE_META_KEYS as $meta_key ) {
			$raw = $order->get_meta( $meta_key, true );
			if ( true === $raw || 1 === $raw ) {
				return true;
			}
			if ( is_string( $raw ) ) {
				$lower = strtolower( trim( $raw ) );
				if ( in_array( $lower, array( 'yes', '1', 'true', 'tak', 'on' ), true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	public function map_order_to_invoice_payload( \WC_Order $order, string $kind = 'VAT' ): array {
		$doc_kind = strtoupper( trim( $kind ) );
		if ( ! in_array( $doc_kind, array( 'VAT', 'PROFORMA', 'RECEIPT' ), true ) ) {
			$doc_kind = 'VAT';
		}

		$is_paid    = $order->is_paid();
		$status     = ( $is_paid && 'PROFORMA' !== $doc_kind ) ? 'PAID' : 'ISSUED';
		$issue_date   = wp_date( 'Y-m-d' );
		$date_paid    = $order->get_date_paid();
		$date_created = $order->get_date_created();

		$sell_date = $issue_date;
		if ( $date_paid instanceof \WC_DateTime ) {
			$sell_date = $date_paid->date_i18n( 'Y-m-d' );
		} elseif ( $date_created instanceof \WC_DateTime ) {
			$sell_date = $date_created->date_i18n( 'Y-m-d' );
		}

		if ( $is_paid && $date_paid instanceof \WC_DateTime ) {
			$payment_to = $date_paid->date_i18n( 'Y-m-d' );
		} else {
			$base_date  = new \DateTimeImmutable( $issue_date, wp_timezone() );
			$payment_to = $base_date->modify( '+7 days' )->format( 'Y-m-d' );
		}

		$billing_nip   = self::get_order_nip( $order );
		$tax_rate_map  = $this->build_order_tax_rate_map( $order );
		$buyer         = $this->build_buyer( $order, $billing_nip );
		$recipient     = $this->build_recipient( $order, $buyer );
		$items         = $this->build_items( $order, $tax_rate_map );
		$shipping      = $this->build_shipping( $order, $tax_rate_map );
		$options       = $this->build_options();
		$currency      = strtoupper( trim( (string) $order->get_currency() ) );
		$order_number  = '#' . ltrim( (string) $order->get_order_number(), '#' );
		$edit_url      = trim( (string) $order->get_edit_order_url() );
		$customer_note = trim( (string) $order->get_customer_note() );

		$payload = array(
			'externalSource'      => 'woocommerce',
			'externalId'          => (string) $order->get_id(),
			'externalOrderNumber' => $this->truncate( $order_number, 100 ),
			'externalMetadata'    => array(
				'paymentMethod'      => (string) $order->get_payment_method(),
				'paymentMethodTitle' => (string) $order->get_payment_method_title(),
				'wcStatus'           => (string) $order->get_status(),
				'billingNip'         => $billing_nip,
				'wantInvoice'        => self::order_wants_invoice( $order ),
				'siteUrl'            => home_url(),
			),
			'kind'                => $doc_kind,
			'status'              => $status,
			'issueDate'           => $issue_date,
			'sellDate'            => $sell_date,
			'paymentTo'           => $payment_to,
			'paymentMethod'       => $this->map_payment_method( (string) $order->get_payment_method(), (string) $order->get_payment_method_title() ),
			'currency'            => '' !== $currency ? $currency : 'PLN',
			'paidAmount'          => $is_paid ? round( (float) $order->get_total(), 2 ) : 0.0,
			'autoDetectOss'       => 'yes' === Finvo_WC_Settings::get( 'auto_detect_oss', 'yes' ),
			'buyer'               => $buyer,
			'items'               => $items,
			'options'             => $options,
		);

		if ( '' !== $edit_url ) {
			$payload['externalUrl'] = $this->truncate( $edit_url, 512 );
		}

		if ( 'VAT' === $doc_kind ) {
			$proforma_id = trim( (string) $order->get_meta( '_finvo_proforma_id', true ) );
			if ( '' !== $proforma_id ) {
				$payload['fromInvoiceId'] = $proforma_id;
			}
		}

		if ( null !== $recipient ) {
			$payload['recipient'] = $recipient;
		}

		if ( null !== $shipping ) {
			$payload['shipping'] = $shipping;
		}

		if ( '' !== $customer_note ) {
			$payload['notes'] = $this->truncate( $customer_note, 5000 );
		}

		return $payload;
	}

	public function map_refund_to_correction_payload( \WC_Order $order, \WC_Order_Refund $refund, ?string $original_invoice_id = null ): array {
		$tax_rate_map          = $this->build_order_tax_rate_map( $order );
		$refund_amount         = abs( (float) $refund->get_amount() );
		$order_total           = (float) $order->get_total();
		$refund_shipping_gross = round( abs( (float) $refund->get_shipping_total() + (float) $refund->get_shipping_tax() ), 2 );

		$refunded_items        = array();
		$refunded_qty_by_item  = array();

		foreach ( $refund->get_items( array( 'line_item', 'fee' ) ) as $item ) {
			$qty   = abs( (float) $item->get_quantity() );
			$net   = abs( (float) $item->get_total() );
			$tax   = abs( (float) $item->get_total_tax() );
			$gross = round( $net + $tax, 2 );

			if ( $qty <= 0 && $gross <= 0 ) {
				continue;
			}

			$effective_qty = $qty > 0 ? $qty : 1.0;
			$taxes_data    = method_exists( $item, 'get_taxes' ) ? (array) $item->get_taxes() : array();
			$tax_class     = method_exists( $item, 'get_tax_class' ) ? (string) $item->get_tax_class() : '';
			$tax_status    = method_exists( $item, 'get_tax_status' ) ? (string) $item->get_tax_status() : 'taxable';
			$resolved_tax  = $this->resolve_item_tax( $net, $tax, $tax_class, $tax_status, $taxes_data, $tax_rate_map );

			$sku = '';
			if ( $item instanceof \WC_Order_Item_Product ) {
				$product = $item->get_product();
				if ( $product instanceof \WC_Product ) {
					$sku = trim( (string) $product->get_sku() );
				}
			}

			$entry = array(
				'name'                => $this->truncate( trim( (string) $item->get_name() ) ?: __( 'Produkt', 'finvo-for-woocommerce' ), 255 ),
				'refundedQuantity'    => $effective_qty,
				'refundedGrossAmount' => $gross,
				'tax'                 => $resolved_tax['tax'],
			);

			if ( '' !== $sku ) {
				$entry['sku'] = $this->truncate( $sku, 100 );
			}

			$refunded_items[] = $entry;

			$refunded_item_id = (int) $item->get_meta( '_refunded_item_id', true );
			if ( $refunded_item_id > 0 ) {
				$refunded_qty_by_item[ $refunded_item_id ] = ( $refunded_qty_by_item[ $refunded_item_id ] ?? 0.0 ) + $effective_qty;
			}
		}

		$is_full_refund = $this->detect_full_refund( $order, $refund_amount, $order_total, $refund_shipping_gross, $refunded_qty_by_item );

		$reason = trim( (string) $refund->get_reason() );
		if ( '' === $reason ) {
			$reason = sprintf( __( 'Zwrot do zamowienia #%s', 'finvo-for-woocommerce' ), ltrim( (string) $order->get_order_number(), '#' ) );
		}

		$refund_date = $refund->get_date_created();
		$issue_date  = $refund_date instanceof \WC_DateTime ? $refund_date->date_i18n( 'Y-m-d' ) : wp_date( 'Y-m-d' );

		$payload = array(
			'externalSource'   => 'woocommerce',
			'externalOrderId'  => (string) $order->get_id(),
			'externalRefundId' => (string) $refund->get_id(),
			'isFullRefund'     => $is_full_refund,
			'reason'           => $this->truncate( $reason, 500 ),
			'issueDate'        => $issue_date,
			'externalMetadata' => array(
				'wcOrderId'    => $order->get_id(),
				'wcRefundId'   => $refund->get_id(),
				'refundAmount' => round( $refund_amount, 2 ),
			),
		);

		$clean_original_id = null !== $original_invoice_id ? trim( $original_invoice_id ) : '';
		if ( '' !== $clean_original_id ) {
			$payload['originalInvoiceId'] = $clean_original_id;
		}

		if ( $refund_shipping_gross > 0 ) {
			$payload['refundShippingGross'] = $refund_shipping_gross;
		}

		if ( ! empty( $refunded_items ) ) {
			$payload['refundedItems'] = $refunded_items;
		}

		return $payload;
	}

	private function build_buyer( \WC_Order $order, string $billing_nip ): array {
		$company    = trim( (string) $order->get_billing_company() );
		$first_name = trim( (string) $order->get_billing_first_name() );
		$last_name  = trim( (string) $order->get_billing_last_name() );
		$full_name  = trim( $first_name . ' ' . $last_name );
		$buyer_name = '' !== $company ? $company : ( '' !== $full_name ? $full_name : __( 'Klient detaliczny', 'finvo-for-woocommerce' ) );
		$country    = strtoupper( trim( (string) $order->get_billing_country() ) );
		$country    = '' !== $country ? $country : 'PL';
		$street     = trim( trim( (string) $order->get_billing_address_1() ) . ' ' . trim( (string) $order->get_billing_address_2() ) );
		$city       = trim( (string) $order->get_billing_city() );
		$post_code  = trim( (string) $order->get_billing_postcode() );
		$email      = trim( (string) $order->get_billing_email() );
		$phone      = trim( (string) $order->get_billing_phone() );
		$customer   = (int) $order->get_customer_id();

		$tax_no = $billing_nip;
		if ( 'PL' === $country && str_starts_with( $tax_no, 'PL' ) ) {
			$tax_no = substr( $tax_no, 2 );
		}

		$buyer = array(
			'name'      => $this->truncate( $buyer_name, 255 ),
			'country'   => $this->truncate( $country, 10 ),
			'isCompany' => '' !== $tax_no || '' !== $company,
		);

		if ( '' !== $first_name ) {
			$buyer['firstName'] = $this->truncate( $first_name, 100 );
		}
		if ( '' !== $last_name ) {
			$buyer['lastName'] = $this->truncate( $last_name, 100 );
		}
		if ( '' !== $tax_no ) {
			$buyer['taxNo'] = $this->truncate( $tax_no, 32 );
		}
		if ( '' !== $email && is_email( $email ) ) {
			$buyer['email'] = $this->truncate( $email, 255 );
		}
		if ( '' !== $phone ) {
			$buyer['phone'] = $this->truncate( $phone, 50 );
		}
		if ( '' !== $street ) {
			$buyer['street'] = $this->truncate( $street, 255 );
		}
		if ( '' !== $city ) {
			$buyer['city'] = $this->truncate( $city, 100 );
		}
		if ( '' !== $post_code ) {
			$buyer['postCode'] = $this->truncate( $post_code, 20 );
		}
		if ( $customer > 0 ) {
			$buyer['externalCustomerId'] = (string) $customer;
		}

		return $buyer;
	}

	private function build_recipient( \WC_Order $order, array $buyer ): ?array {
		$addr1 = trim( (string) $order->get_shipping_address_1() );
		$city  = trim( (string) $order->get_shipping_city() );
		if ( '' === $addr1 || '' === $city ) {
			return null;
		}

		$street     = trim( $addr1 . ' ' . trim( (string) $order->get_shipping_address_2() ) );
		$post_code  = trim( (string) $order->get_shipping_postcode() );
		$country    = strtoupper( trim( (string) $order->get_shipping_country() ) );
		$country    = '' !== $country ? $country : (string) $buyer['country'];
		$company    = trim( (string) $order->get_shipping_company() );
		$first_name = trim( (string) $order->get_shipping_first_name() );
		$last_name  = trim( (string) $order->get_shipping_last_name() );
		$full_name  = trim( $first_name . ' ' . $last_name );
		$name       = '' !== $company ? $company : ( '' !== $full_name ? $full_name : (string) $buyer['name'] );

		$differs = $street !== (string) ( $buyer['street'] ?? '' )
			|| $city !== (string) ( $buyer['city'] ?? '' )
			|| $post_code !== (string) ( $buyer['postCode'] ?? '' )
			|| $country !== (string) $buyer['country']
			|| $name !== (string) $buyer['name'];

		if ( ! $differs ) {
			return null;
		}

		$recipient = array(
			'name'    => $this->truncate( $name, 255 ),
			'street'  => $this->truncate( $street, 255 ),
			'city'    => $this->truncate( $city, 100 ),
			'country' => $this->truncate( $country, 10 ),
		);

		if ( '' !== $first_name ) {
			$recipient['firstName'] = $this->truncate( $first_name, 100 );
		}
		if ( '' !== $last_name ) {
			$recipient['lastName'] = $this->truncate( $last_name, 100 );
		}
		if ( '' !== $post_code ) {
			$recipient['postCode'] = $this->truncate( $post_code, 20 );
		}

		return $recipient;
	}

	private function build_items( \WC_Order $order, array $tax_rate_map ): array {
		$items = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$qty = (float) $item->get_quantity();
			if ( $qty <= 0 ) {
				$qty = 1.0;
			}

			$net            = (float) $item->get_total();
			$tax            = (float) $item->get_total_tax();
			$gross          = round( $net + $tax, 2 );
			$unit_gross     = round( $gross / $qty, 2 );
			$subtotal_gross = round( (float) $item->get_subtotal() + (float) $item->get_subtotal_tax(), 2 );
			$discount_gross = $subtotal_gross > $gross ? round( $subtotal_gross - $gross, 2 ) : 0.0;
			$taxes_data     = (array) $item->get_taxes();
			$product        = $item->get_product();
			$tax_status     = $product instanceof \WC_Product ? (string) $product->get_tax_status() : 'taxable';
			$resolved_tax   = $this->resolve_item_tax( $net, $tax, (string) $item->get_tax_class(), $tax_status, $taxes_data, $tax_rate_map );

			$entry = array(
				'name'            => $this->truncate( trim( (string) $item->get_name() ) ?: __( 'Produkt', 'finvo-for-woocommerce' ), 255 ),
				'quantity'        => $qty,
				'unit'            => 'szt.',
				'tax'             => $resolved_tax['tax'],
				'unitPriceGross'  => $unit_gross,
				'totalPriceGross' => $gross,
				'priceNet'        => round( $net / $qty, 2 ),
			);

			if ( null !== $resolved_tax['taxType'] ) {
				$entry['taxType'] = $resolved_tax['taxType'];
			}

			if ( $discount_gross > 0 ) {
				$entry['discountAmountGross'] = $discount_gross;
			}

			if ( $product instanceof \WC_Product ) {
				$sku = trim( (string) $product->get_sku() );
				if ( '' !== $sku ) {
					$entry['sku'] = $this->truncate( $sku, 100 );
				}
			}

			$gtu_code = $this->extract_gtu_code( $item, $product instanceof \WC_Product ? $product : null );
			if ( '' !== $gtu_code ) {
				$entry['gtuCode'] = $gtu_code;
			}

			$items[] = $entry;
		}

		foreach ( $order->get_items( 'fee' ) as $fee ) {
			if ( ! $fee instanceof \WC_Order_Item_Fee ) {
				continue;
			}

			$fee_net   = (float) $fee->get_total();
			$fee_tax   = (float) $fee->get_total_tax();
			$fee_gross = round( $fee_net + $fee_tax, 2 );

			if ( $fee_gross <= 0 ) {
				continue;
			}

			$resolved_tax = $this->resolve_item_tax(
				$fee_net,
				$fee_tax,
				(string) $fee->get_tax_class(),
				(string) $fee->get_tax_status(),
				(array) $fee->get_taxes(),
				$tax_rate_map
			);

			$entry = array(
				'name'            => $this->truncate( trim( (string) $fee->get_name() ) ?: __( 'Oplata dodatkowa', 'finvo-for-woocommerce' ), 255 ),
				'quantity'        => 1,
				'unit'            => 'szt.',
				'tax'             => $resolved_tax['tax'],
				'unitPriceGross'  => $fee_gross,
				'totalPriceGross' => $fee_gross,
				'priceNet'        => round( $fee_net, 2 ),
			);

			if ( null !== $resolved_tax['taxType'] ) {
				$entry['taxType'] = $resolved_tax['taxType'];
			}

			$items[] = $entry;
		}

		return $items;
	}

	private function build_shipping( \WC_Order $order, array $tax_rate_map ): ?array {
		$shipping_net   = (float) $order->get_shipping_total();
		$shipping_tax   = (float) $order->get_shipping_tax();
		$shipping_gross = round( $shipping_net + $shipping_tax, 2 );

		if ( $shipping_gross <= 0 ) {
			return null;
		}

		$shipping_items = $order->get_items( 'shipping' );
		$first_shipping = ! empty( $shipping_items ) ? reset( $shipping_items ) : null;
		$shipping_name  = __( 'Koszt dostawy', 'finvo-for-woocommerce' );
		$taxes_data     = array();
		$tax_class      = '';

		if ( $first_shipping instanceof \WC_Order_Item_Shipping ) {
			$candidate_name = trim( (string) $first_shipping->get_name() );
			if ( '' !== $candidate_name ) {
				$shipping_name = $candidate_name;
			}
			$taxes_data = (array) $first_shipping->get_taxes();
		} else {
			$method_name = trim( (string) $order->get_shipping_method() );
			if ( '' !== $method_name ) {
				$shipping_name = $method_name;
			}
		}

		$resolved_tax = $this->resolve_item_tax( $shipping_net, $shipping_tax, $tax_class, 'taxable', $taxes_data, $tax_rate_map );

		$shipping = array(
			'name'       => $this->truncate( $shipping_name, 255 ),
			'priceGross' => $shipping_gross,
			'priceNet'   => round( $shipping_net, 2 ),
			'tax'        => $resolved_tax['tax'],
		);

		if ( null !== $resolved_tax['taxType'] ) {
			$shipping['taxType'] = $resolved_tax['taxType'];
		}

		return $shipping;
	}

	private function build_options(): array {
		$options = array(
			'autoCreateClient'       => 'yes' === Finvo_WC_Settings::get( 'auto_create_client', 'yes' ),
			'autoMatchProductsBySku' => 'yes' === Finvo_WC_Settings::get( 'auto_match_sku', 'yes' ),
			'b2cWithoutNipAsFp'      => 'yes' === Finvo_WC_Settings::get( 'b2c_without_nip_as_fp', 'no' ),
			'deductWarehouseStock'   => 'yes' === Finvo_WC_Settings::get( 'deduct_warehouse_stock', 'no' ),
		);

		$template_id = trim( (string) Finvo_WC_Settings::get( 'template_id', '' ) );
		if ( '' !== $template_id ) {
			$options['templateId'] = $template_id;
		}

		$bank_account_id = trim( (string) Finvo_WC_Settings::get( 'bank_account_id', '' ) );
		if ( '' !== $bank_account_id ) {
			$options['bankAccountId'] = $bank_account_id;
		}

		return $options;
	}

	private function build_order_tax_rate_map( \WC_Order $order ): array {
		$map = array();
		foreach ( $order->get_items( 'tax' ) as $tax_item ) {
			if ( ! $tax_item instanceof \WC_Order_Item_Tax ) {
				continue;
			}
			$rate_id = (int) $tax_item->get_rate_id();
			if ( $rate_id > 0 ) {
				$map[ $rate_id ] = (float) $tax_item->get_rate_percent();
			}
		}

		return $map;
	}

	private function resolve_item_tax( float $net, float $tax, string $tax_class, string $tax_status, array $taxes_data, array $tax_rate_map ): array {
		$abs_net   = abs( $net );
		$abs_tax   = abs( $tax );
		$clean_cls = strtolower( trim( $tax_class ) );
		$is_exempt = 'none' === strtolower( trim( $tax_status ) )
			|| str_contains( $clean_cls, 'exempt' )
			|| str_contains( $clean_cls, 'zero-rate' )
			|| 'zw' === $clean_cls
			|| str_contains( $clean_cls, 'zwoln' );

		if ( $abs_tax < 0.0001 && $is_exempt ) {
			return array(
				'tax'     => 0,
				'taxType' => 'ZW',
			);
		}

		if ( isset( $taxes_data['total'] ) && is_array( $taxes_data['total'] ) ) {
			foreach ( $taxes_data['total'] as $rate_id => $amount ) {
				if ( '' !== $amount && null !== $amount && isset( $tax_rate_map[ (int) $rate_id ] ) ) {
					$rate = $this->snap_vat_rate( (float) $tax_rate_map[ (int) $rate_id ] );
					if ( $rate > 0 || $abs_tax < 0.0001 ) {
						return array(
							'tax'     => $rate,
							'taxType' => ( 0.0 === (float) $rate && $is_exempt ) ? 'ZW' : null,
						);
					}
				}
			}
		}

		if ( $abs_net > 0 && $abs_tax > 0 ) {
			return array(
				'tax'     => $this->snap_vat_rate( ( $abs_tax / $abs_net ) * 100.0 ),
				'taxType' => null,
			);
		}

		if ( $abs_net > 0 && $abs_tax < 0.0001 ) {
			return array(
				'tax'     => 0,
				'taxType' => $is_exempt ? 'ZW' : null,
			);
		}

		return array(
			'tax'     => $is_exempt ? 0 : 23,
			'taxType' => $is_exempt ? 'ZW' : null,
		);
	}

	private function snap_vat_rate( float $raw_rate ): float|int {
		if ( ! is_finite( $raw_rate ) || $raw_rate < 0 ) {
			return 23;
		}

		$closest  = $raw_rate;
		$min_diff = INF;

		foreach ( self::STANDARD_VAT_RATES as $standard_rate ) {
			$diff = abs( $raw_rate - $standard_rate );
			if ( $diff <= 0.6 && $diff < $min_diff ) {
				$min_diff = $diff;
				$closest  = $standard_rate;
			}
		}

		$rounded = round( $closest, 2 );
		return ( (float) (int) $rounded === $rounded ) ? (int) $rounded : $rounded;
	}

	private function map_payment_method( string $gateway_id, string $gateway_title ): string {
		$id       = strtolower( trim( $gateway_id ) );
		$combined = strtolower( trim( $gateway_id . ' ' . $gateway_title ) );

		if ( 'bacs' === $id ) {
			return 'TRANSFER';
		}
		if ( 'cod' === $id || 'cheque' === $id ) {
			return 'CASH';
		}
		if ( str_contains( $combined, 'blik' ) ) {
			return 'BLIK';
		}
		if ( str_contains( $combined, 'stripe' ) || str_contains( $combined, 'card' ) || str_contains( $combined, 'karta' ) ) {
			return 'CARD';
		}
		if ( str_contains( $combined, 'pobran' ) || str_contains( $combined, 'gotowk' ) || str_contains( $combined, 'cash' ) ) {
			return 'CASH';
		}
		if ( str_contains( $combined, 'przelew' ) && ! str_contains( $combined, 'przelewy24' ) ) {
			return 'TRANSFER';
		}
		if ( str_contains( $combined, 'transfer' ) ) {
			return 'TRANSFER';
		}

		return 'ONLINE';
	}

	private function extract_gtu_code( \WC_Order_Item_Product $item, ?\WC_Product $product ): string {
		foreach ( self::GTU_META_KEYS as $key ) {
			$val = trim( (string) $item->get_meta( $key, true ) );
			if ( '' !== $val ) {
				return strtoupper( $val );
			}
			if ( null !== $product ) {
				$prod_val = trim( (string) $product->get_meta( $key, true ) );
				if ( '' !== $prod_val ) {
					return strtoupper( $prod_val );
				}
			}
		}

		return '';
	}

	private function detect_full_refund( \WC_Order $order, float $refund_amount, float $order_total, float $refund_shipping_gross, array $refunded_qty_by_item ): bool {
		if ( $order_total > 0 && $refund_amount >= max( 0.01, $order_total - 0.01 ) ) {
			return true;
		}

		$order_items = $order->get_items( 'line_item' );
		if ( empty( $order_items ) || empty( $refunded_qty_by_item ) ) {
			return false;
		}

		foreach ( $order_items as $item_id => $order_item ) {
			$ordered_qty  = (float) $order_item->get_quantity();
			$refunded_qty = (float) ( $refunded_qty_by_item[ (int) $item_id ] ?? 0.0 );
			if ( $refunded_qty + 0.0001 < $ordered_qty ) {
				return false;
			}
		}

		$order_shipping_gross = round( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), 2 );
		if ( $order_shipping_gross > 0 && $refund_shipping_gross + 0.01 < $order_shipping_gross ) {
			return false;
		}

		return true;
	}

	private function truncate( string $value, int $max_length ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max_length );
		}

		return substr( $value, 0, $max_length );
	}
}
