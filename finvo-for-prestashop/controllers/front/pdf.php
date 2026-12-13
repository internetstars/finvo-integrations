<?php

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
            $filename = str_replace(array('"', "\r", "\n"), '', (string) ($result['filename'] ?? 'faktura.pdf'));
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
        echo (string) ($result['error'] ?? 'Brak dostepu.');
        exit;
    }

    public function handleRequest(?FinvoPsApiClient $apiClient = null): array
    {
        if (!FinvoPsSettings::getBool(FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD, true)) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Pobieranie faktur PDF przez klienta jest wylaczone.',
            );
        }

        if (!FinvoPsSettings::isConfigured()) {
            return array(
                'ok' => false,
                'status' => 503,
                'error' => 'Modul Finvo nie jest skonfigurowany.',
            );
        }

        $orderId = (int) Tools::getValue('id_order', 0);
        $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
        $secureKey = trim((string) Tools::getValue('secure_key', ''));

        if ($orderId <= 0 || '' === $invoiceId) {
            return array(
                'ok' => false,
                'status' => 400,
                'error' => 'Brak wymaganych parametrow dokumentu.',
            );
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return array(
                'ok' => false,
                'status' => 404,
                'error' => 'Nie znaleziono zamowienia.',
            );
        }

        $customer = $this->context->customer ?? null;
        $isLoggedOwner = is_object($customer)
            && method_exists($customer, 'isLogged')
            && $customer->isLogged()
            && (int) $order->id_customer === (int) $customer->id;

        $orderSecureKey = trim((string) ($order->secure_key ?? ''));
        $isGuestOwner = '' !== $secureKey
            && '' !== $orderSecureKey
            && hash_equals($orderSecureKey, $secureKey);

        if (!$isLoggedOwner && !$isGuestOwner) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Brak uprawnien do pobrania faktury dla tego zamowienia.',
            );
        }

        if (!FinvoPsRepository::orderOwnsInvoiceId($orderId, $invoiceId)) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Podany dokument nie nalezy do tego zamowienia.',
            );
        }

        $client = $apiClient ?? new FinvoPsApiClient();
        $pdf = $client->downloadInvoicePdf($invoiceId);
        if (!$pdf['ok']) {
            return array(
                'ok' => false,
                'status' => 502,
                'error' => 'Nie udalo sie pobrac pliku PDF dokumentu.',
            );
        }

        return array(
            'ok' => true,
            'status' => 200,
            'body' => (string) $pdf['body'],
            'filename' => (string) $pdf['filename'],
            'content_type' => 'application/pdf',
        );
    }
}
