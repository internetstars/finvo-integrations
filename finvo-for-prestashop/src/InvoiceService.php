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

class FinvoPsInvoiceService
{
    private FinvoPsApiClient $apiClient;
    private FinvoPsOrderMapper $mapper;

    public function __construct(?FinvoPsApiClient $apiClient = null, ?FinvoPsOrderMapper $mapper = null)
    {
        $this->apiClient = $apiClient ?? new FinvoPsApiClient();
        $this->mapper = $mapper ?? new FinvoPsOrderMapper();
    }

    public function getApiClient(): FinvoPsApiClient
    {
        return $this->apiClient;
    }

    public function handleOrderStatusChange(int $orderId, int $newOrderStateId): ?array
    {
        if ($orderId <= 0 || $newOrderStateId <= 0 || !FinvoPsSettings::isConfigured()) {
            return null;
        }

        $refundStateId = FinvoPsSettings::getInt(FinvoPsSettings::KEY_REFUND_ORDER_STATE_ID, 0);
        if ($refundStateId > 0 && $newOrderStateId === $refundStateId) {
            return $this->issueFullCorrectionForOrder($orderId, false);
        }

        $vatStateIds = FinvoPsSettings::getVatOrderStateIds();
        if (in_array($newOrderStateId, $vatStateIds, true)) {
            $kind = FinvoPsSettings::get(FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND, 'VAT');

            return $this->issueInvoiceForOrder($orderId, $kind, false);
        }

        $proformaStateId = FinvoPsSettings::getInt(FinvoPsSettings::KEY_PROFORMA_ORDER_STATE_ID, 0);
        if ($proformaStateId > 0 && $newOrderStateId === $proformaStateId) {
            return $this->issueInvoiceForOrder($orderId, 'PROFORMA', false);
        }

        return null;
    }

    public function handleOrderSlipAdd(int $orderId, int $orderSlipId): ?array
    {
        if ($orderId <= 0 || $orderSlipId <= 0 || !FinvoPsSettings::isConfigured()) {
            return null;
        }

        if (!FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_CORRECTION_ON_SLIP, true)) {
            return null;
        }

        return $this->issueCorrectionForSlip($orderId, $orderSlipId, false);
    }

    public function issueInvoiceForOrder(int $orderId, ?string $kind = null, bool $force = false): array
    {
        if ($orderId <= 0) {
            return $this->error('finvo_invalid_order', 'Invalid order identifier.');
        }

        if (!FinvoPsSettings::isConfigured()) {
            return $this->error('finvo_not_configured', 'The Finvo module is not configured.');
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return $this->error('finvo_order_not_found', 'PrestaShop order not found.');
        }

        $targetKind = strtoupper(trim($kind ?? FinvoPsSettings::get(FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND, 'VAT')));
        if (!in_array($targetKind, ['VAT', 'PROFORMA', 'RECEIPT'], true)) {
            $targetKind = 'VAT';
        }

        $invoiceAddress = new Address((int) $order->id_address_invoice);
        if (!Validate::isLoadedObject($invoiceAddress)) {
            return $this->error('finvo_missing_address', 'Missing billing address for the order.');
        }

        if (!$force && FinvoPsSettings::getBool(FinvoPsSettings::KEY_ISSUE_ONLY_IF_NIP, false)) {
            $countryIso = class_exists('Country') ? (string) Country::getIsoById((int) $invoiceAddress->id_country) : 'PL';
            $nip = FinvoPsOrderMapper::extractNip($invoiceAddress, $countryIso ?: 'PL');
            if ('' === $nip) {
                return [
                    'ok' => true,
                    'skipped' => true,
                    'reason' => 'missing_nip',
                ];
            }
        }

        $existing = FinvoPsRepository::findByOrderId($orderId);
        if ('PROFORMA' === $targetKind) {
            $existingProformaId = trim((string) ($existing['proforma_id'] ?? ''));
            if (!$force && '' !== $existingProformaId) {
                return [
                    'ok' => true,
                    'skipped' => true,
                    'idempotentReplay' => true,
                    'id' => $existingProformaId,
                    'number' => (string) ($existing['proforma_number'] ?? ''),
                    'kind' => 'PROFORMA',
                ];
            }
        } else {
            $existingInvoiceId = trim((string) ($existing['invoice_id'] ?? ''));
            if (!$force && '' !== $existingInvoiceId) {
                return [
                    'ok' => true,
                    'skipped' => true,
                    'idempotentReplay' => true,
                    'id' => $existingInvoiceId,
                    'number' => (string) ($existing['invoice_number'] ?? ''),
                    'kind' => (string) ($existing['invoice_kind'] ?? $targetKind),
                ];
            }
        }

        $deliveryAddress = null;
        $deliveryAddressId = (int) $order->id_address_delivery;
        if ($deliveryAddressId > 0) {
            $candidate = new Address($deliveryAddressId);
            if (Validate::isLoadedObject($candidate)) {
                $deliveryAddress = $candidate;
            }
        }

        $customer = new Customer((int) $order->id_customer);
        $currency = new Currency((int) $order->id_currency);
        $carrier = null;
        $carrierId = (int) $order->id_carrier;
        if ($carrierId > 0) {
            $candidateCarrier = new Carrier($carrierId);
            if (Validate::isLoadedObject($candidateCarrier)) {
                $carrier = $candidateCarrier;
            }
        }

        $orderDetails = method_exists($order, 'getOrderDetailList')
            ? (array) $order->getOrderDetailList()
            : (method_exists($order, 'getProducts') ? (array) $order->getProducts() : []);

        $extraOptions = [];
        if ('PROFORMA' !== $targetKind && !empty($existing['proforma_id'])) {
            $extraOptions['fromInvoiceId'] = (string) $existing['proforma_id'];
        }

        $payload = $this->mapper->mapOrderToInvoicePayload(
            $order,
            $invoiceAddress,
            $deliveryAddress,
            $customer,
            $currency,
            $carrier,
            $orderDetails,
            $targetKind,
            $extraOptions,
        );

        $response = $this->apiClient->createOrderInvoice($payload);
        if (!$response['ok']) {
            FinvoPsRepository::upsert($orderId, [
                'id_shop' => (int) ($order->id_shop ?? 1),
                'last_error' => (string) ($response['error'] ?? 'Unknown Finvo API error.'),
            ]);

            return $response;
        }

        $data = $response['data'];
        $invoiceNode = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : $data;
        $invoiceId = trim((string) ($data['id'] ?? ($invoiceNode['id'] ?? '')));
        $invoiceNumber = trim((string) ($data['number'] ?? ($invoiceNode['number'] ?? '')));
        $invoiceKind = trim((string) ($data['kind'] ?? ($invoiceNode['kind'] ?? $targetKind)));
        $publicPdfUrl = trim((string) ($data['publicPdfUrl'] ?? ($data['downloadPdfUrl'] ?? '')));
        $ksefNumber = trim((string) ($data['ksefNumber'] ?? ($invoiceNode['ksefNumber'] ?? '')));
        $ksefStatus = trim((string) ($data['ksefStatus'] ?? ($invoiceNode['ksefStatus'] ?? '')));
        $isReplay = !empty($data['idempotentReplay']) || !empty($data['idempotent']);

        $fields = [
            'id_shop' => (int) ($order->id_shop ?? 1),
            'last_error' => null,
        ];

        if ('PROFORMA' === $targetKind) {
            $fields['proforma_id'] = $invoiceId;
            $fields['proforma_number'] = $invoiceNumber;
        } else {
            $fields['invoice_id'] = $invoiceId;
            $fields['invoice_number'] = $invoiceNumber;
            $fields['invoice_kind'] = $invoiceKind;
            if ('' !== $publicPdfUrl) {
                $fields['public_pdf_url'] = $publicPdfUrl;
            }
            if ('' !== $ksefNumber) {
                $fields['ksef_number'] = $ksefNumber;
            }
            if ('' !== $ksefStatus) {
                $fields['ksef_status'] = $ksefStatus;
            }
        }

        FinvoPsRepository::upsert($orderId, $fields);

        $ksefResult = null;
        $emailResult = null;
        if (!$isReplay && '' !== $invoiceId) {
            if ('PROFORMA' !== $targetKind && FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_SEND_KSEF, false)) {
                $ksefResult = $this->sendOrderToKsef($orderId, $invoiceId);
            }
            if (FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_SEND_EMAIL, false)) {
                $emailResult = $this->sendOrderEmail($orderId, $invoiceId);
            }
        }

        return [
            'ok' => true,
            'id' => $invoiceId,
            'number' => $invoiceNumber,
            'kind' => $invoiceKind,
            'publicPdfUrl' => $publicPdfUrl,
            'ksefNumber' => $ksefNumber,
            'ksefStatus' => $ksefStatus,
            'idempotentReplay' => $isReplay,
            'ksefResult' => $ksefResult,
            'emailResult' => $emailResult,
        ];
    }

    public function issueCorrectionForSlip(int $orderId, int $orderSlipId, bool $force = false): array
    {
        if ($orderId <= 0 || $orderSlipId <= 0) {
            return $this->error('finvo_invalid_slip', 'Invalid order or credit slip identifier.');
        }

        if (!FinvoPsSettings::isConfigured()) {
            return $this->error('finvo_not_configured', 'The Finvo module is not configured.');
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return $this->error('finvo_order_not_found', 'PrestaShop order not found.');
        }

        $orderSlip = new OrderSlip($orderSlipId);
        if (!Validate::isLoadedObject($orderSlip) || (int) $orderSlip->id_order !== $orderId) {
            return $this->error('finvo_slip_not_found', 'PrestaShop credit slip not found for this order.');
        }

        $existingCorrections = FinvoPsRepository::getCorrections($orderId);
        if (!$force) {
            foreach ($existingCorrections as $existing) {
                if ((int) ($existing['slipId'] ?? 0) === $orderSlipId && '' !== trim((string) ($existing['correctionId'] ?? ''))) {
                    return [
                        'ok' => true,
                        'skipped' => true,
                        'idempotentReplay' => true,
                        'id' => (string) $existing['correctionId'],
                        'number' => (string) ($existing['number'] ?? ''),
                    ];
                }
            }
        }

        $slipDetails = method_exists($orderSlip, 'getOrderSlipDetails')
            ? (array) $orderSlip->getOrderSlipDetails((int) $orderSlip->id)
            : [];
        $orderDetails = method_exists($order, 'getOrderDetailList')
            ? (array) $order->getOrderDetailList()
            : (method_exists($order, 'getProducts') ? (array) $order->getProducts() : []);

        $doc = FinvoPsRepository::findByOrderId($orderId);
        $originalInvoiceId = null !== $doc && !empty($doc['invoice_id']) ? (string) $doc['invoice_id'] : null;

        $payload = $this->mapper->mapRefundToCorrectionPayload(
            $order,
            $orderSlip,
            $slipDetails,
            $orderDetails,
            $originalInvoiceId,
        );

        $response = $this->apiClient->createOrderRefund($payload);
        if (!$response['ok']) {
            FinvoPsRepository::upsert($orderId, [
                'id_shop' => (int) ($order->id_shop ?? 1),
                'last_error' => (string) ($response['error'] ?? 'Unknown Finvo correction error.'),
            ]);

            return $response;
        }

        $data = $response['data'];
        $invoiceNode = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : $data;
        $correctionId = trim((string) ($data['id'] ?? ($invoiceNode['id'] ?? '')));
        $correctionNumber = trim((string) ($data['number'] ?? ($invoiceNode['number'] ?? '')));
        $isReplay = !empty($data['idempotentReplay']) || !empty($data['idempotent']);

        FinvoPsRepository::addCorrection($orderId, [
            'slipId' => $orderSlipId,
            'externalRefundId' => (string) $orderSlipId,
            'correctionId' => $correctionId,
            'number' => $correctionNumber,
            'createdAt' => gmdate('c'),
        ]);

        if (!$isReplay && '' !== $correctionId && FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_SEND_KSEF, false)) {
            $this->apiClient->sendToKsef($correctionId);
        }

        return [
            'ok' => true,
            'id' => $correctionId,
            'number' => $correctionNumber,
            'idempotentReplay' => $isReplay,
        ];
    }

    public function issueFullCorrectionForOrder(int $orderId, bool $force = false): array
    {
        if ($orderId <= 0) {
            return $this->error('finvo_invalid_order', 'Invalid order identifier.');
        }

        if (!FinvoPsSettings::isConfigured()) {
            return $this->error('finvo_not_configured', 'The Finvo module is not configured.');
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return $this->error('finvo_order_not_found', 'PrestaShop order not found.');
        }

        $externalRefundId = 'order-state-' . $orderId;
        if (!$force) {
            foreach (FinvoPsRepository::getCorrections($orderId) as $existing) {
                if ((string) ($existing['externalRefundId'] ?? '') === $externalRefundId && '' !== trim((string) ($existing['correctionId'] ?? ''))) {
                    return [
                        'ok' => true,
                        'skipped' => true,
                        'idempotentReplay' => true,
                        'id' => (string) $existing['correctionId'],
                        'number' => (string) ($existing['number'] ?? ''),
                    ];
                }
            }
        }

        $doc = FinvoPsRepository::findByOrderId($orderId);
        $originalInvoiceId = null !== $doc && !empty($doc['invoice_id']) ? (string) $doc['invoice_id'] : null;
        if (null === $originalInvoiceId) {
            return [
                'ok' => true,
                'skipped' => true,
                'reason' => 'missing_original_invoice',
            ];
        }

        $orderRef = trim((string) $order->reference);
        $label = '' !== $orderRef ? $orderRef : '#' . $orderId;

        $payload = [
            'externalSource' => 'prestashop',
            'externalOrderId' => (string) $orderId,
            'externalRefundId' => $externalRefundId,
            'originalInvoiceId' => $originalInvoiceId,
            'isFullRefund' => true,
            'reason' => 'Full order refund ' . $label . ' (PrestaShop order status change)',
            'issueDate' => gmdate('Y-m-d'),
            'refundedItems' => [],
        ];

        $response = $this->apiClient->createOrderRefund($payload);
        if (!$response['ok']) {
            FinvoPsRepository::upsert($orderId, [
                'id_shop' => (int) ($order->id_shop ?? 1),
                'last_error' => (string) ($response['error'] ?? 'Unknown Finvo correction error.'),
            ]);

            return $response;
        }

        $data = $response['data'];
        $invoiceNode = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : $data;
        $correctionId = trim((string) ($data['id'] ?? ($invoiceNode['id'] ?? '')));
        $correctionNumber = trim((string) ($data['number'] ?? ($invoiceNode['number'] ?? '')));
        $isReplay = !empty($data['idempotentReplay']) || !empty($data['idempotent']);

        FinvoPsRepository::addCorrection($orderId, [
            'slipId' => 0,
            'externalRefundId' => $externalRefundId,
            'correctionId' => $correctionId,
            'number' => $correctionNumber,
            'createdAt' => gmdate('c'),
        ]);

        if (!$isReplay && '' !== $correctionId && FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_SEND_KSEF, false)) {
            $this->apiClient->sendToKsef($correctionId);
        }

        return [
            'ok' => true,
            'id' => $correctionId,
            'number' => $correctionNumber,
            'idempotentReplay' => $isReplay,
        ];
    }

    public function sendOrderToKsef(int $orderId, ?string $invoiceId = null): array
    {
        $resolvedId = $this->resolveOwnedInvoiceId($orderId, $invoiceId);
        if (!$resolvedId['ok']) {
            return $resolvedId;
        }

        $targetId = $resolvedId['invoice_id'];
        $response = $this->apiClient->sendToKsef($targetId, false);
        if (!$response['ok']) {
            FinvoPsRepository::upsert($orderId, [
                'last_error' => (string) ($response['error'] ?? 'Failed to send invoice to KSeF.'),
            ]);

            return $response;
        }

        $data = $response['data'];
        $ksefNumber = trim((string) ($data['ksefNumber'] ?? ($data['ksef_number'] ?? '')));
        $ksefStatus = trim((string) ($data['status'] ?? ($data['ksefStatus'] ?? 'SENT')));

        $update = [
            'ksef_status' => '' !== $ksefStatus ? $ksefStatus : 'SENT',
            'last_error' => null,
        ];
        if ('' !== $ksefNumber) {
            $update['ksef_number'] = $ksefNumber;
        }
        FinvoPsRepository::upsert($orderId, $update);

        return [
            'ok' => true,
            'invoiceId' => $targetId,
            'ksefNumber' => $ksefNumber,
            'ksefStatus' => $update['ksef_status'],
        ];
    }

    public function refreshKsefStatus(int $orderId, ?string $invoiceId = null): array
    {
        $resolvedId = $this->resolveOwnedInvoiceId($orderId, $invoiceId);
        if (!$resolvedId['ok']) {
            return $resolvedId;
        }

        $targetId = $resolvedId['invoice_id'];
        $response = $this->apiClient->getKsefStatus($targetId);
        if (!$response['ok']) {
            return $response;
        }

        $data = $response['data'];
        $ksefNumber = trim((string) ($data['ksefNumber'] ?? ($data['ksef_number'] ?? '')));
        $ksefStatus = trim((string) ($data['status'] ?? ($data['ksefStatus'] ?? '')));

        $update = ['last_error' => null];
        if ('' !== $ksefNumber) {
            $update['ksef_number'] = $ksefNumber;
        }
        if ('' !== $ksefStatus) {
            $update['ksef_status'] = $ksefStatus;
        }
        FinvoPsRepository::upsert($orderId, $update);

        return [
            'ok' => true,
            'invoiceId' => $targetId,
            'ksefNumber' => $ksefNumber,
            'ksefStatus' => $ksefStatus,
        ];
    }

    public function sendOrderEmail(int $orderId, ?string $invoiceId = null): array
    {
        $resolvedId = $this->resolveOwnedInvoiceId($orderId, $invoiceId);
        if (!$resolvedId['ok']) {
            return $resolvedId;
        }

        $targetId = $resolvedId['invoice_id'];
        $response = $this->apiClient->sendByEmail($targetId);
        if (!$response['ok']) {
            FinvoPsRepository::upsert($orderId, [
                'last_error' => (string) ($response['error'] ?? 'Failed to send invoice e-mail.'),
            ]);

            return $response;
        }

        FinvoPsRepository::upsert($orderId, ['last_error' => null]);

        return [
            'ok' => true,
            'invoiceId' => $targetId,
            'data' => $response['data'],
        ];
    }

    private function resolveOwnedInvoiceId(int $orderId, ?string $invoiceId): array
    {
        if ($orderId <= 0) {
            return $this->error('finvo_invalid_order', 'Invalid order identifier.');
        }

        $doc = FinvoPsRepository::findByOrderId($orderId);
        $candidate = null !== $invoiceId ? trim($invoiceId) : '';

        if ('' === $candidate) {
            $candidate = trim((string) ($doc['invoice_id'] ?? ($doc['proforma_id'] ?? '')));
        }

        if ('' === $candidate) {
            return $this->error('finvo_missing_invoice', 'No Finvo invoice has been issued for this order.');
        }

        if (!FinvoPsRepository::orderOwnsInvoiceId($orderId, $candidate)) {
            return $this->error('finvo_forbidden_invoice', 'The requested invoice does not belong to this order.');
        }

        return [
            'ok' => true,
            'invoice_id' => $candidate,
        ];
    }

    private function error(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'error' => $message,
        ];
    }
}
