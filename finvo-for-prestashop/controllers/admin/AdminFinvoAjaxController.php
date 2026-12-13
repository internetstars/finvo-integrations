<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminFinvoAjaxController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->ajax = true;
        parent::__construct();
    }

    public function initContent(): void
    {
        $action = trim((string) Tools::getValue('action', ''));
        $result = $this->handleAction($action);
        $this->emitResponse($result);
    }

    public function postProcess(): void
    {
        if (Tools::isSubmit('action') || '' !== trim((string) Tools::getValue('action', ''))) {
            $action = trim((string) Tools::getValue('action', ''));
            $result = $this->handleAction($action);
            $this->emitResponse($result);
        }

        parent::postProcess();
    }

    public function authorizeRequest(): array
    {
        $employee = $this->context->employee ?? null;
        if (!is_object($employee) || !Validate::isLoadedObject($employee) || !$employee->isLoggedBack()) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Brak aktywnej sesji administratora PrestaShop.',
            );
        }

        if (!$this->access('edit')) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Brak uprawnien do zarzadzania modulem Finvo.',
            );
        }

        $providedToken = trim((string) Tools::getValue('token', ''));
        $expectedToken = trim((string) Tools::getAdminTokenLite('AdminFinvoAjax'));

        if ('' === $providedToken || '' === $expectedToken || !hash_equals($expectedToken, $providedToken)) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Nieprawidlowy token bezpieczenstwa CSRF.',
            );
        }

        return array('ok' => true, 'status' => 200);
    }

    public function handleAction(
        string $action,
        ?FinvoPsInvoiceService $invoiceService = null,
        ?callable $clientFactory = null
    ): array {
        $auth = $this->authorizeRequest();
        if (!$auth['ok']) {
            return $auth;
        }

        $cleanAction = trim($action);
        if ('' === $cleanAction) {
            return array('ok' => false, 'status' => 400, 'error' => 'Nie okreslono akcji.');
        }

        $service = $invoiceService ?? new FinvoPsInvoiceService();

        if ('testConnection' === $cleanAction) {
            return $this->processTestConnection($clientFactory);
        }

        $orderId = (int) Tools::getValue('id_order', 0);
        if ($orderId <= 0) {
            return array('ok' => false, 'status' => 400, 'error' => 'Nieprawidlowy identyfikator zamowienia.');
        }

        if ('issueInvoice' === $cleanAction) {
            $kind = strtoupper(trim((string) Tools::getValue('kind', FinvoPsSettings::get(FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND, 'VAT'))));
            $force = 1 === (int) Tools::getValue('force', 0);
            $res = $service->issueInvoiceForOrder($orderId, $kind, $force);

            return $this->normalizeServiceResult($res);
        }

        if ('sendKsef' === $cleanAction) {
            $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
            $res = $service->sendOrderToKsef($orderId, '' !== $invoiceId ? $invoiceId : null);

            return $this->normalizeServiceResult($res);
        }

        if ('refreshKsef' === $cleanAction) {
            $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
            $res = $service->refreshKsefStatus($orderId, '' !== $invoiceId ? $invoiceId : null);

            return $this->normalizeServiceResult($res);
        }

        if ('sendEmail' === $cleanAction) {
            $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
            $res = $service->sendOrderEmail($orderId, '' !== $invoiceId ? $invoiceId : null);

            return $this->normalizeServiceResult($res);
        }

        if ('downloadPdf' === $cleanAction) {
            return $this->processDownloadPdf($orderId, $service);
        }

        return array('ok' => false, 'status' => 400, 'error' => 'Nieznana akcja Finvo.');
    }

    private function processTestConnection(?callable $clientFactory): array
    {
        $rawUrl = trim((string) Tools::getValue('api_url', ''));
        if ('' === $rawUrl) {
            $rawUrl = FinvoPsSettings::get(FinvoPsSettings::KEY_API_URL, FinvoPsSettings::DEFAULT_API_URL);
        }

        if (!FinvoPsSettings::isValidUrl($rawUrl)) {
            return array(
                'ok' => false,
                'status' => 400,
                'error' => 'Nieprawidlowy adres URL API Finvo.',
            );
        }

        $apiUrl = FinvoPsSettings::normalizeApiUrl($rawUrl);
        $rawKey = trim((string) Tools::getValue('api_key', ''));
        if ('' === $rawKey || FinvoPsSettings::isMaskedPlaceholder($rawKey)) {
            $apiKey = trim(FinvoPsSettings::get(FinvoPsSettings::KEY_API_KEY, ''));
        } else {
            $apiKey = $rawKey;
        }

        if ('' === $apiKey) {
            return array(
                'ok' => false,
                'status' => 400,
                'error' => 'Podaj klucz API Finvo przed testem polaczenia.',
            );
        }

        $rawCompanyId = Tools::getValue('company_id', null);
        $companyId = null !== $rawCompanyId
            ? trim((string) $rawCompanyId)
            : trim(FinvoPsSettings::get(FinvoPsSettings::KEY_COMPANY_ID, ''));

        $client = null !== $clientFactory
            ? call_user_func($clientFactory, $apiUrl, $apiKey, $companyId)
            : new FinvoPsApiClient($apiUrl, $apiKey, $companyId);

        $ping = $client->ping();
        if (!$ping['ok']) {
            return array(
                'ok' => false,
                'status' => (int) ($ping['status'] ?? 502) ?: 502,
                'error' => (string) ($ping['error'] ?? 'Nie udalo sie polaczyc z API Finvo.'),
            );
        }

        $data = is_array($ping['data'] ?? null) ? $ping['data'] : array();
        FinvoPsSettings::saveDictionaries($data);

        $dictionaries = FinvoPsSettings::getDictionaries();

        return array(
            'ok' => true,
            'status' => 200,
            'company' => $dictionaries['company'],
            'templates' => $dictionaries['templates'],
            'bankAccounts' => $dictionaries['bankAccounts'],
            'warehouses' => $dictionaries['warehouses'],
            'syncedAt' => $dictionaries['syncedAt'],
        );
    }

    private function processDownloadPdf(int $orderId, FinvoPsInvoiceService $service): array
    {
        $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
        if ('' === $invoiceId) {
            $doc = FinvoPsRepository::findByOrderId($orderId);
            $invoiceId = trim((string) ($doc['invoice_id'] ?? ($doc['proforma_id'] ?? '')));
        }

        if ('' === $invoiceId) {
            return array(
                'ok' => false,
                'status' => 404,
                'error' => 'Brak wystawionego dokumentu Finvo dla tego zamowienia.',
            );
        }

        if (!FinvoPsRepository::orderOwnsInvoiceId($orderId, $invoiceId)) {
            return array(
                'ok' => false,
                'status' => 403,
                'error' => 'Podany dokument nie nalezy do tego zamowienia.',
            );
        }

        $pdf = $service->getApiClient()->downloadInvoicePdf($invoiceId);
        if (!$pdf['ok']) {
            return array(
                'ok' => false,
                'status' => (int) ($pdf['status'] ?? 502) ?: 502,
                'error' => (string) ($pdf['error'] ?? 'Nie udalo sie pobrac pliku PDF.'),
            );
        }

        return array(
            'ok' => true,
            'status' => 200,
            'pdf' => true,
            'body' => $pdf['body'],
            'filename' => $pdf['filename'],
            'content_type' => 'application/pdf',
        );
    }

    private function normalizeServiceResult(array $res): array
    {
        if (!empty($res['ok'])) {
            $res['status'] = 200;

            return $res;
        }

        $status = (int) ($res['status'] ?? 400);
        if ($status < 400) {
            $status = 'finvo_forbidden_invoice' === ($res['code'] ?? '') ? 403 : 400;
        }
        $res['status'] = $status;

        return $res;
    }

    private function emitResponse(array $result): void
    {
        $status = (int) ($result['status'] ?? (!empty($result['ok']) ? 200 : 400));
        if (!headers_sent()) {
            http_response_code($status);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
        }

        if (!empty($result['pdf'])) {
            $filename = str_replace(array('"', "\r", "\n"), '', (string) ($result['filename'] ?? 'faktura.pdf'));
            if (!headers_sent()) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . strlen((string) $result['body']));
            }
            echo (string) $result['body'];
            exit;
        }

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
