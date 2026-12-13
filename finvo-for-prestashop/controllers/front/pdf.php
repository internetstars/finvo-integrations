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

class FinvoPdfModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent(): void
    {
        $result = $this->handleRequest();

        if (!empty($result['ok'])) {
            $filename = str_replace(['"', "\r", "\n"], '', (string) ($result['filename'] ?? 'invoice.pdf'));
            $body = (string) ($result['body'] ?? '');
            if (!headers_sent()) {
                http_response_code(200);
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: private, no-store');
                header('Content-Length: ' . strlen($body));
            }
            echo $body;
            exit;
        }

        $status = (int) ($result['status'] ?? 403);
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
        }
        echo (string) ($result['error'] ?? 'Access denied.');
        exit;
    }

    public function handleRequest(?FinvoPsApiClient $apiClient = null): array
    {
        if (!FinvoPsSettings::getBool(FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD, true)) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'Customer PDF invoice downloads are disabled.',
            ];
        }

        if (!FinvoPsSettings::isConfigured()) {
            return [
                'ok' => false,
                'status' => 503,
                'error' => 'The Finvo module is not configured.',
            ];
        }

        $orderId = (int) Tools::getValue('id_order', 0);
        $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
        $secureKey = trim((string) Tools::getValue('secure_key', ''));

        if ($orderId <= 0 || '' === $invoiceId) {
            return [
                'ok' => false,
                'status' => 400,
                'error' => 'Missing required document parameters.',
            ];
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return [
                'ok' => false,
                'status' => 404,
                'error' => 'Order not found.',
            ];
        }

        $customer = $this->context->customer ?? null;
        $isLoggedOwner = is_object($customer)
            && method_exists($customer, 'isLogged')
            && $customer->isLogged()
            && (int) $order->id_customer === (int) $customer->id;

        $orderSecureKey = trim((string) $order->secure_key);
        $isGuestOwner = '' !== $secureKey
            && '' !== $orderSecureKey
            && hash_equals($orderSecureKey, $secureKey);

        if (!$isLoggedOwner && !$isGuestOwner) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'You are not authorized to download this invoice.',
            ];
        }

        if (!FinvoPsRepository::orderOwnsInvoiceId($orderId, $invoiceId)) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'The requested document does not belong to this order.',
            ];
        }

        $client = $apiClient ?? new FinvoPsApiClient();
        $pdf = $client->downloadInvoicePdf($invoiceId);
        if (!$pdf['ok']) {
            return [
                'ok' => false,
                'status' => 502,
                'error' => 'Failed to retrieve the invoice PDF file.',
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'body' => (string) $pdf['body'],
            'filename' => (string) $pdf['filename'],
            'content_type' => 'application/pdf',
        ];
    }
}
