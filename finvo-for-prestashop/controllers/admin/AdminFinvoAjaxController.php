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
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'Active PrestaShop administrator session required.',
            ];
        }

        if (!$this->access('edit')) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'Insufficient permissions to manage the Finvo module.',
            ];
        }

        $providedToken = trim((string) Tools::getValue('token', ''));
        $expectedToken = trim((string) Tools::getAdminTokenLite('AdminFinvoAjax'));

        if ('' === $providedToken || '' === $expectedToken || !hash_equals($expectedToken, $providedToken)) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'Invalid CSRF security token.',
            ];
        }

        return ['ok' => true, 'status' => 200];
    }

    public function handleAction(
        string $action,
        ?FinvoPsInvoiceService $invoiceService = null,
        ?callable $clientFactory = null,
    ): array {
        $auth = $this->authorizeRequest();
        if (!$auth['ok']) {
            return $auth;
        }

        $cleanAction = trim($action);
        if ('' === $cleanAction) {
            return ['ok' => false, 'status' => 400, 'error' => 'Action parameter is missing.'];
        }

        $service = $invoiceService ?? new FinvoPsInvoiceService();

        if ('testConnection' === $cleanAction) {
            return $this->processTestConnection($clientFactory);
        }

        $orderId = (int) Tools::getValue('id_order', 0);
        if ($orderId <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid order identifier.'];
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

        return ['ok' => false, 'status' => 400, 'error' => 'Unknown Finvo action.'];
    }

    private function processTestConnection(?callable $clientFactory): array
    {
        $rawUrl = trim((string) Tools::getValue('api_url', ''));
        if ('' === $rawUrl) {
            $rawUrl = FinvoPsSettings::get(FinvoPsSettings::KEY_API_URL, FinvoPsSettings::DEFAULT_API_URL);
        }

        if (!FinvoPsSettings::isValidUrl($rawUrl)) {
            return [
                'ok' => false,
                'status' => 400,
                'error' => 'Invalid Finvo API URL.',
            ];
        }

        $apiUrl = FinvoPsSettings::normalizeApiUrl($rawUrl);
        $rawKey = trim((string) Tools::getValue('api_key', ''));
        if ('' === $rawKey || FinvoPsSettings::isMaskedPlaceholder($rawKey)) {
            $apiKey = trim(FinvoPsSettings::get(FinvoPsSettings::KEY_API_KEY, ''));
        } else {
            $apiKey = $rawKey;
        }

        if ('' === $apiKey) {
            return [
                'ok' => false,
                'status' => 400,
                'error' => 'Please provide a Finvo API key before testing the connection.',
            ];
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
            return [
                'ok' => false,
                'status' => (int) ($ping['status'] ?? 502) ?: 502,
                'error' => (string) ($ping['error'] ?? 'Could not connect to the Finvo API.'),
            ];
        }

        $data = is_array($ping['data'] ?? null) ? $ping['data'] : [];
        FinvoPsSettings::saveDictionaries($data);

        $dictionaries = FinvoPsSettings::getDictionaries();

        return [
            'ok' => true,
            'status' => 200,
            'company' => $dictionaries['company'],
            'templates' => $dictionaries['templates'],
            'bankAccounts' => $dictionaries['bankAccounts'],
            'warehouses' => $dictionaries['warehouses'],
            'syncedAt' => $dictionaries['syncedAt'],
        ];
    }

    private function processDownloadPdf(int $orderId, FinvoPsInvoiceService $service): array
    {
        $invoiceId = trim((string) Tools::getValue('invoice_id', ''));
        if ('' === $invoiceId) {
            $doc = FinvoPsRepository::findByOrderId($orderId);
            $invoiceId = trim((string) ($doc['invoice_id'] ?? ($doc['proforma_id'] ?? '')));
        }

        if ('' === $invoiceId) {
            return [
                'ok' => false,
                'status' => 404,
                'error' => 'No Finvo document has been issued for this order.',
            ];
        }

        if (!FinvoPsRepository::orderOwnsInvoiceId($orderId, $invoiceId)) {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'The requested document does not belong to this order.',
            ];
        }

        $pdf = $service->getApiClient()->downloadInvoicePdf($invoiceId);
        if (!$pdf['ok']) {
            return [
                'ok' => false,
                'status' => (int) ($pdf['status'] ?? 502) ?: 502,
                'error' => (string) ($pdf['error'] ?? 'Failed to download the PDF file.'),
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'pdf' => true,
            'body' => $pdf['body'],
            'filename' => $pdf['filename'],
            'content_type' => 'application/pdf',
        ];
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
            $filename = str_replace(['"', "\r", "\n"], '', (string) ($result['filename'] ?? 'invoice.pdf'));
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
