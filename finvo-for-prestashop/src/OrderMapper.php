<?php
/**
 * Copyright since 2026 Finvo
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the GNU General Public License (GPL 2.0)
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author    Finvo <support@finvo.pl>
 * @copyright Since 2026 Finvo
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License (GPL 2.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FinvoPsOrderMapper
{
    private const EU_COUNTRIES_EXCEPT_PL = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'GR', 'ES',
        'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL',
        'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    private const PL_STANDARD_RATES = [23, 8, 5, 0];

    public static function extractNip(object $invoiceAddress, string $countryIso = 'PL'): string
    {
        $vatNumber = trim((string) ($invoiceAddress->vat_number ?? ''));
        if ('' !== $vatNumber && FinvoPsNipValidator::isValid($vatNumber, $countryIso)) {
            $normalized = FinvoPsNipValidator::normalize($vatNumber);
            if ('PL' === strtoupper($countryIso) && str_starts_with($normalized, 'PL')) {
                return substr($normalized, 2);
            }

            return $normalized;
        }

        $dni = trim((string) ($invoiceAddress->dni ?? ''));
        if ('' !== $dni && FinvoPsNipValidator::isValidPolishNip($dni)) {
            $normalizedDni = FinvoPsNipValidator::normalize($dni);
            if (str_starts_with($normalizedDni, 'PL')) {
                return substr($normalizedDni, 2);
            }

            return $normalizedDni;
        }

        return '';
    }

    public function mapOrderToInvoicePayload(
        object $order,
        object $invoiceAddress,
        ?object $deliveryAddress,
        object $customer,
        object $currency,
        ?object $carrier,
        array $orderDetails,
        string $kind = 'VAT',
        array $extraOptions = [],
    ): array {
        $targetKind = strtoupper(trim($kind));
        if (!in_array($targetKind, ['VAT', 'PROFORMA', 'RECEIPT'], true)) {
            $targetKind = 'VAT';
        }

        $buyerCountry = $this->resolveCountryIso($invoiceAddress, 'PL');
        $taxNo = self::extractNip($invoiceAddress, $buyerCountry);

        $buyerFirst = $this->cleanString($invoiceAddress->firstname ?? ($customer->firstname ?? ''));
        $buyerLast = $this->cleanString($invoiceAddress->lastname ?? ($customer->lastname ?? ''));
        $buyerCompany = $this->cleanString($invoiceAddress->company ?? ($customer->company ?? ''));
        $buyerName = '' !== $buyerCompany
            ? $buyerCompany
            : ('' !== trim($buyerFirst . ' ' . $buyerLast) ? trim($buyerFirst . ' ' . $buyerLast) : 'Retail customer');

        $buyerStreet = trim($this->cleanString($invoiceAddress->address1 ?? '') . ' ' . $this->cleanString($invoiceAddress->address2 ?? ''));
        $buyerPhone = $this->cleanString($invoiceAddress->phone ?? '');
        if ('' === $buyerPhone) {
            $buyerPhone = $this->cleanString($invoiceAddress->phone_mobile ?? '');
        }

        $buyer = [
            'name' => $buyerName,
            'country' => $buyerCountry,
            'isCompany' => '' !== $taxNo || '' !== $buyerCompany,
        ];

        if ('' !== $buyerFirst) {
            $buyer['firstName'] = $buyerFirst;
        }
        if ('' !== $buyerLast) {
            $buyer['lastName'] = $buyerLast;
        }
        if ('' !== $taxNo) {
            $buyer['taxNo'] = $taxNo;
        }

        $rawEmail = trim((string) ($customer->email ?? ''));
        if ('' !== $rawEmail && false !== filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
            $buyer['email'] = $rawEmail;
        }

        if ('' !== $buyerPhone) {
            $buyer['phone'] = $buyerPhone;
        }
        if ('' !== $buyerStreet) {
            $buyer['street'] = $buyerStreet;
        }
        $buyerCity = $this->cleanString($invoiceAddress->city ?? '');
        if ('' !== $buyerCity) {
            $buyer['city'] = $buyerCity;
        }
        $buyerPost = $this->cleanString($invoiceAddress->postcode ?? '');
        if ('' !== $buyerPost) {
            $buyer['postCode'] = $buyerPost;
        }
        $customerId = (int) ($order->id_customer ?? ($customer->id ?? 0));
        if ($customerId > 0) {
            $buyer['externalCustomerId'] = (string) $customerId;
        }

        $recipient = null;
        $deliveryCountry = $buyerCountry;
        if (null !== $deliveryAddress) {
            $deliveryCountry = $this->resolveCountryIso($deliveryAddress, $buyerCountry);
            $delStreet = trim($this->cleanString($deliveryAddress->address1 ?? '') . ' ' . $this->cleanString($deliveryAddress->address2 ?? ''));
            $delCity = $this->cleanString($deliveryAddress->city ?? '');
            $delPost = $this->cleanString($deliveryAddress->postcode ?? '');
            $delFirst = $this->cleanString($deliveryAddress->firstname ?? '');
            $delLast = $this->cleanString($deliveryAddress->lastname ?? '');
            $delCompany = $this->cleanString($deliveryAddress->company ?? '');
            $delName = '' !== $delCompany
                ? $delCompany
                : ('' !== trim($delFirst . ' ' . $delLast) ? trim($delFirst . ' ' . $delLast) : $buyerName);

            if ('' !== $delStreet && '' !== $delCity) {
                $differs = $delStreet !== $buyerStreet
                    || $delCity !== $buyerCity
                    || $delPost !== $buyerPost
                    || $deliveryCountry !== $buyerCountry
                    || $delName !== $buyerName;

                if ($differs) {
                    $recipient = [
                        'name' => $delName,
                        'street' => $delStreet,
                        'city' => $delCity,
                        'country' => $deliveryCountry,
                    ];
                    if ('' !== $delFirst) {
                        $recipient['firstName'] = $delFirst;
                    }
                    if ('' !== $delLast) {
                        $recipient['lastName'] = $delLast;
                    }
                    if ('' !== $delPost) {
                        $recipient['postCode'] = $delPost;
                    }
                }
            }
        }

        $destCountry = strtoupper($recipient['country'] ?? $deliveryCountry ?: $buyerCountry);
        $autoDetectOss = FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_DETECT_OSS, true);
        $isEuB2c = in_array($destCountry, self::EU_COUNTRIES_EXCEPT_PL, true) && '' === $taxNo;

        $items = [];
        foreach ($orderDetails as $row) {
            $items[] = $this->mapOrderDetailRow($row, $isEuB2c);
        }

        $shipExcl = $this->round2((float) ($order->total_shipping_tax_excl ?? 0));
        $shipIncl = $this->round2((float) ($order->total_shipping_tax_incl ?? ($order->total_shipping ?? 0)));
        $shipping = null;
        if ($shipIncl > 0 || $shipExcl > 0) {
            $shipRate = $shipExcl > 0 ? $this->resolveVatRate($shipExcl, $shipIncl, $isEuB2c) : 23;
            $priceGross = $shipIncl > 0 ? $shipIncl : $this->round2($shipExcl * (1 + $shipRate / 100));
            $priceNet = $shipExcl > 0 ? $shipExcl : $this->round2($priceGross / (1 + $shipRate / 100));
            $carrierName = null !== $carrier ? $this->cleanString($carrier->name ?? '') : '';
            $shipping = [
                'name' => '' !== $carrierName ? $carrierName : 'Shipping cost',
                'priceGross' => $priceGross,
                'priceNet' => $priceNet,
                'tax' => $shipRate,
            ];
        }

        $discountIncl = $this->round2(max(0.0, (float) ($order->total_discounts_tax_incl ?? ($order->total_discounts ?? 0))));
        $totalPaid = $this->round2((float) ($order->total_paid_tax_incl ?? ($order->total_paid ?? 0)));
        $totalProductsWt = $this->round2((float) ($order->total_products_wt ?? 0));
        $this->applyOrderLevelDiscount($items, $discountIncl, $shipping['priceGross'] ?? 0.0, $totalPaid, $totalProductsWt);

        $issueDate = $this->extractDate((string) ($order->date_add ?? ''), gmdate('Y-m-d'));
        $rawInvoiceDate = (string) ($order->invoice_date ?? '');
        $sellDateSource = ('' !== $rawInvoiceDate && !str_starts_with($rawInvoiceDate, '0000'))
            ? $rawInvoiceDate
            : (string) ($order->date_upd ?? ($order->date_add ?? ''));
        $sellDate = $this->extractDate($sellDateSource, $issueDate);

        $status = 'PROFORMA' === $targetKind ? 'ISSUED' : ($totalPaid > 0 ? 'PAID' : 'ISSUED');
        $currencyIso = strtoupper(trim((string) ($currency->iso_code ?? 'PLN')));
        if ('' === $currencyIso) {
            $currencyIso = 'PLN';
        }

        $options = [
            'autoCreateClient' => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_CREATE_CLIENT, true),
            'autoMatchProductsBySku' => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_MATCH_SKU, true),
            'b2cWithoutNipAsFp' => FinvoPsSettings::getBool(FinvoPsSettings::KEY_B2C_WITHOUT_NIP_AS_FP, true),
            'deductWarehouseStock' => FinvoPsSettings::getBool(FinvoPsSettings::KEY_DEDUCT_WAREHOUSE_STOCK, false),
        ];

        $templateId = trim(FinvoPsSettings::get(FinvoPsSettings::KEY_TEMPLATE_ID, ''));
        if ('' !== $templateId) {
            $options['templateId'] = $templateId;
        }
        $bankAccountId = trim(FinvoPsSettings::get(FinvoPsSettings::KEY_BANK_ACCOUNT_ID, ''));
        if ('' !== $bankAccountId) {
            $options['bankAccountId'] = $bankAccountId;
        }

        $orderRef = trim((string) ($order->reference ?? ''));
        $orderId = (int) ($order->id ?? 0);

        $payload = [
            'externalSource' => 'prestashop',
            'externalId' => (string) $orderId,
            'externalOrderNumber' => '' !== $orderRef ? $orderRef : '#' . $orderId,
            'kind' => $targetKind,
            'status' => $status,
            'issueDate' => $issueDate,
            'sellDate' => $sellDate,
            'paymentMethod' => $this->mapPaymentMethod((string) ($order->payment ?? ''), (string) ($order->module ?? '')),
            'currency' => $currencyIso,
            'paidAmount' => 'PAID' === $status ? $totalPaid : 0.0,
            'autoDetectOss' => $autoDetectOss,
            'buyer' => $buyer,
            'items' => $items,
            'options' => $options,
        ];

        if ('PROFORMA' === $targetKind) {
            $ts = strtotime($issueDate . ' +7 days');
            $payload['paymentTo'] = false !== $ts ? gmdate('Y-m-d', $ts) : $issueDate;
        } else {
            $payload['paymentTo'] = $sellDate;
        }

        if ($autoDetectOss && $isEuB2c) {
            $payload['useOss'] = true;
        }

        $fromInvoiceId = trim((string) ($extraOptions['fromInvoiceId'] ?? ''));
        if ('' !== $fromInvoiceId && 'PROFORMA' !== $targetKind) {
            $payload['fromInvoiceId'] = $fromInvoiceId;
        }

        if (null !== $recipient) {
            $payload['recipient'] = $recipient;
        }

        if (null !== $shipping) {
            $payload['shipping'] = $shipping;
        }

        $note = $this->cleanString($order->note ?? '');
        if ('' !== $note) {
            $payload['notes'] = $note;
        }

        return $payload;
    }

    public function mapRefundToCorrectionPayload(
        object $order,
        object $orderSlip,
        array $slipDetails,
        array $orderDetails,
        ?string $originalInvoiceId = null,
    ): array {
        $rowsByDetailId = [];
        foreach ($orderDetails as $row) {
            $rowArr = is_object($row) ? get_object_vars($row) : (array) $row;
            $detailId = (int) ($rowArr['id_order_detail'] ?? ($rowArr['id'] ?? 0));
            if ($detailId > 0) {
                $rowsByDetailId[$detailId] = $rowArr;
            }
        }

        $refundedItems = [];
        $itemsGross = 0.0;

        foreach ($slipDetails as $detail) {
            $d = is_object($detail) ? get_object_vars($detail) : (array) $detail;
            $detailId = (int) ($d['id_order_detail'] ?? 0);
            $origRow = $detailId > 0 && isset($rowsByDetailId[$detailId]) ? $rowsByDetailId[$detailId] : [];

            $qty = max(1.0, abs((float) ($d['product_quantity'] ?? 1)));
            $gross = $this->round2(abs((float) (
                $d['amount_tax_incl']
                ?? $d['total_price_tax_incl']
                ?? (((float) ($d['unit_price_tax_incl'] ?? ($origRow['unit_price_tax_incl'] ?? 0))) * $qty)
            )));
            $net = $this->round2(abs((float) (
                $d['amount_tax_excl']
                ?? $d['total_price_tax_excl']
                ?? (((float) ($d['unit_price_tax_excl'] ?? ($origRow['unit_price_tax_excl'] ?? 0))) * $qty)
            )));

            if ($gross <= 0.0 && 0.0 === (float) ($d['product_quantity'] ?? 0)) {
                continue;
            }

            $tax = isset($origRow['tax_rate'])
                ? (int) round((float) $origRow['tax_rate'])
                : ($net > 0 ? $this->resolveVatRate($net, $gross, false) : 23);

            $name = $this->cleanString($origRow['product_name'] ?? ($d['product_name'] ?? ''));
            if ('' === $name) {
                $name = 'Product';
            }
            $sku = $this->cleanString($origRow['product_reference'] ?? ($d['product_reference'] ?? ''));

            $item = [
                'name' => $name,
                'refundedQuantity' => $qty,
                'quantity' => $qty,
                'refundedGrossAmount' => $gross,
                'priceGross' => $gross,
                'tax' => $tax,
            ];
            if ('' !== $sku) {
                $item['sku'] = $sku;
            }

            $itemsGross = $this->round2($itemsGross + $gross);
            $refundedItems[] = $item;
        }

        $refundShippingGross = $this->round2(abs((float) (
            $orderSlip->total_shipping_tax_incl
            ?? $orderSlip->shipping_cost_amount
            ?? 0
        )));

        $slipAmount = $this->round2(abs((float) ($orderSlip->amount ?? 0)));
        if ($slipAmount <= 0.0) {
            $slipAmount = $this->round2(abs((float) ($orderSlip->total_products_tax_incl ?? 0)) + $refundShippingGross);
        }
        $refundAmount = $this->round2(max($itemsGross + $refundShippingGross, $slipAmount));
        $orderTotal = $this->round2((float) ($order->total_paid_tax_incl ?? ($order->total_paid ?? 0)));

        $isFullRefund = ($orderTotal > 0.0 && $refundAmount >= max(0.01, $orderTotal - 0.01))
            || (0 === count($refundedItems) && 0.0 === $refundShippingGross && '0' === (string) ($orderSlip->partial ?? '1'));

        $orderId = (int) ($order->id ?? 0);
        $slipId = (int) ($orderSlip->id ?? 0);
        $orderRef = trim((string) ($order->reference ?? ''));
        $label = '' !== $orderRef ? $orderRef : '#' . $orderId;

        $payload = [
            'externalSource' => 'prestashop',
            'externalOrderId' => (string) $orderId,
            'externalRefundId' => (string) $slipId,
            'isFullRefund' => $isFullRefund,
            'reason' => 'Order refund ' . $label . ' (PrestaShop #' . $slipId . ')',
            'issueDate' => $this->extractDate((string) ($orderSlip->date_add ?? ''), gmdate('Y-m-d')),
            'refundShippingGross' => $refundShippingGross,
            'refundedItems' => $refundedItems,
        ];

        if (null !== $originalInvoiceId && '' !== trim($originalInvoiceId)) {
            $payload['originalInvoiceId'] = trim($originalInvoiceId);
        }

        return $payload;
    }

    private function mapOrderDetailRow($row, bool $isEuB2c): array
    {
        $r = is_object($row) ? get_object_vars($row) : (array) $row;
        $qty = max(1.0, (float) ($r['product_quantity'] ?? 1));
        $unitExcl = (float) ($r['unit_price_tax_excl'] ?? ($r['product_price'] ?? 0));
        $unitIncl = (float) ($r['unit_price_tax_incl'] ?? $unitExcl);

        $totalNet = $this->round2(
            isset($r['total_price_tax_excl']) ? (float) $r['total_price_tax_excl'] : $unitExcl * $qty,
        );
        $totalGross = $this->round2(
            isset($r['total_price_tax_incl']) ? (float) $r['total_price_tax_incl'] : $unitIncl * $qty,
        );

        $explicitRate = isset($r['tax_rate']) && is_numeric($r['tax_rate']) ? (int) round((float) $r['tax_rate']) : null;
        if (null !== $explicitRate && $explicitRate >= 0) {
            $taxRate = $explicitRate;
        } elseif ($totalNet > 0) {
            $taxRate = $this->resolveVatRate($totalNet, $totalGross, $isEuB2c);
        } else {
            $taxRate = $this->resolveVatRate($unitExcl, $unitIncl, $isEuB2c);
        }

        $unitGross = $this->round2($totalGross / $qty);
        $unitNet = $this->round2($totalNet / $qty);

        $name = $this->cleanString($r['product_name'] ?? '');
        if ('' === $name) {
            $name = 'Product';
        }

        $item = [
            'name' => $name,
            'quantity' => $qty,
            'unit' => 'szt.',
            'tax' => $taxRate,
            'unitPriceGross' => $unitGross,
            'priceGross' => $unitGross,
            'totalPriceGross' => $totalGross,
            'priceNet' => $unitNet,
        ];

        $taxType = strtoupper(trim((string) ($r['tax_type'] ?? '')));
        $taxName = strtolower(trim((string) ($r['tax_name'] ?? '')));
        if ('ZW' === $taxType || (0 === $taxRate && (str_contains($taxName, 'zw') || 0 === (int) ($r['id_tax_rules_group'] ?? -1)))) {
            $item['tax'] = 0;
            $item['taxType'] = 'ZW';
        } elseif (in_array($taxType, ['NP', 'OO', 'WDT', 'EX'], true)) {
            $item['taxType'] = $taxType;
        }

        $sku = $this->cleanString($r['product_reference'] ?? '');
        if ('' !== $sku) {
            $item['sku'] = $sku;
        }
        $ean = $this->cleanString($r['product_ean13'] ?? '');
        if ('' !== $ean) {
            $item['ean'] = $ean;
        }

        return $item;
    }

    private function applyOrderLevelDiscount(
        array &$items,
        float $discountIncl,
        float $shipIncl,
        float $totalPaid,
        float $totalProductsWt,
    ): void {
        if ($discountIncl <= 0.0 || 0 === count($items)) {
            return;
        }

        $itemsGrossSum = 0.0;
        foreach ($items as $item) {
            $itemsGrossSum = $this->round2($itemsGrossSum + (float) ($item['totalPriceGross'] ?? 0));
        }
        if ($itemsGrossSum <= 0.0) {
            return;
        }

        if ($totalPaid > 0.0 && abs($itemsGrossSum + $shipIncl - $totalPaid) <= 0.05) {
            return;
        }

        if (
            $totalPaid > 0.0
            && abs($this->round2($itemsGrossSum + $shipIncl - $discountIncl) - $totalPaid) > 0.1
            && abs($itemsGrossSum - $totalProductsWt) > 0.1
        ) {
            return;
        }

        $remaining = min($discountIncl, $itemsGrossSum);
        $totalDisc = $remaining;
        $lastIdx = count($items) - 1;

        foreach ($items as $idx => &$item) {
            $cur = (float) ($item['totalPriceGross'] ?? 0);
            $share = $idx === $lastIdx
                ? $this->round2(min($remaining, $cur))
                : $this->round2(min($cur, ($cur / $itemsGrossSum) * $totalDisc));
            $remaining = $this->round2(max(0.0, $remaining - $share));
            $newGross = $this->round2(max(0.0, $cur - $share));
            $qty = max(1.0, (float) ($item['quantity'] ?? 1));
            $tax = (int) ($item['tax'] ?? 23);

            $item['totalPriceGross'] = $newGross;
            $item['unitPriceGross'] = $this->round2($newGross / $qty);
            $item['priceGross'] = $item['unitPriceGross'];
            $item['priceNet'] = $this->round2($newGross / $qty / (1 + $tax / 100));
            $item['discountAmountGross'] = $this->round2((float) ($item['discountAmountGross'] ?? 0) + $share);
        }
        unset($item);
    }

    private function resolveCountryIso(object $address, string $fallback = 'PL'): string
    {
        if (isset($address->country_iso) && is_string($address->country_iso) && '' !== trim($address->country_iso)) {
            return strtoupper(trim($address->country_iso));
        }

        $countryId = (int) ($address->id_country ?? 0);
        if ($countryId > 0 && class_exists('Country')) {
            $iso = Country::getIsoById($countryId);
            if (is_string($iso) && '' !== trim($iso)) {
                return strtoupper(trim($iso));
            }
        }

        return strtoupper($fallback);
    }

    private function resolveVatRate(float $net, float $gross, bool $isEuB2c): int
    {
        if ($net <= 0.0 || $gross <= 0.0) {
            return 0;
        }

        $rawRate = (($gross / $net) - 1.0) * 100.0;
        if ($rawRate < 0.5) {
            return 0;
        }

        if ($isEuB2c) {
            return (int) round($rawRate);
        }

        $closest = self::PL_STANDARD_RATES[0];
        $minDiff = abs($rawRate - $closest);
        foreach (self::PL_STANDARD_RATES as $candidate) {
            $diff = abs($rawRate - $candidate);
            if ($diff < $minDiff) {
                $minDiff = $diff;
                $closest = $candidate;
            }
        }

        return $closest;
    }

    private function mapPaymentMethod(string $payment, string $module): string
    {
        $combined = strtolower($payment . ' ' . $module);
        if (str_contains($combined, 'blik')) {
            return 'BLIK';
        }
        if (str_contains($combined, 'przelewy24') || str_contains($combined, 'p24') || str_contains($combined, 'tpay') || str_contains($combined, 'payu') || str_contains($combined, 'imoje') || str_contains($combined, 'autopay') || str_contains($combined, 'dotpay') || str_contains($combined, 'paypal')) {
            return 'ONLINE';
        }
        if (str_contains($combined, 'card') || str_contains($combined, 'karta') || str_contains($combined, 'stripe')) {
            return 'CARD';
        }
        if (str_contains($combined, 'cashondelivery') || str_contains($combined, 'pobran') || str_contains($combined, 'cod') || str_contains($combined, 'gotowk')) {
            return 'CASH';
        }

        return 'TRANSFER';
    }

    private function extractDate(string $rawDate, string $fallback): string
    {
        $trimmed = trim($rawDate);
        if ('' === $trimmed || str_starts_with($trimmed, '0000')) {
            return $fallback;
        }

        if (1 === preg_match('~^\d{4}-\d{2}-\d{2}~', $trimmed)) {
            return substr($trimmed, 0, 10);
        }

        $ts = strtotime($trimmed);

        return false !== $ts ? gmdate('Y-m-d', $ts) : $fallback;
    }

    private function cleanString($value): string
    {
        return trim((string) $value);
    }

    private function round2(float $value): float
    {
        return round($value, 2);
    }
}
