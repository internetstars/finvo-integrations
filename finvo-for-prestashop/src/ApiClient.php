<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class FinvoPsApiClient
{
    private ?string $overrideApiUrl;
    private ?string $overrideApiKey;
    private ?string $overrideCompanyId;
    private $transport;

    public function __construct(
        ?string $apiUrl = null,
        ?string $apiKey = null,
        ?string $companyId = null,
        ?callable $transport = null
    ) {
        $this->overrideApiUrl = null !== $apiUrl ? trim($apiUrl) : null;
        $this->overrideApiKey = null !== $apiKey ? trim($apiKey) : null;
        $this->overrideCompanyId = null !== $companyId ? trim($companyId) : null;
        $this->transport = $transport;
    }

    public function ping(): array
    {
        return $this->requestJson('GET', 'integrations/ping');
    }

    public function createOrderInvoice(array $payload): array
    {
        return $this->requestJson('POST', 'integrations/orders/invoice', $payload, 30);
    }

    public function createOrderRefund(array $payload): array
    {
        return $this->requestJson('POST', 'integrations/orders/refund', $payload, 30);
    }

    public function sendToKsef(string $invoiceId, bool $offlineMode = false): array
    {
        $cleanId = trim($invoiceId);
        if ('' === $cleanId) {
            return $this->errorResult('finvo_invalid_invoice_id', 'Brak identyfikatora faktury Finvo.', 400);
        }

        return $this->requestJson(
            'POST',
            'invoices/' . rawurlencode($cleanId) . '/ksef/send',
            array('offlineMode' => $offlineMode),
            30
        );
    }

    public function getKsefStatus(string $invoiceId): array
    {
        $cleanId = trim($invoiceId);
        if ('' === $cleanId) {
            return $this->errorResult('finvo_invalid_invoice_id', 'Brak identyfikatora faktury Finvo.', 400);
        }

        return $this->requestJson('GET', 'ksef/invoices/' . rawurlencode($cleanId) . '/status');
    }

    public function sendByEmail(string $invoiceId): array
    {
        $cleanId = trim($invoiceId);
        if ('' === $cleanId) {
            return $this->errorResult('finvo_invalid_invoice_id', 'Brak identyfikatora faktury Finvo.', 400);
        }

        return $this->requestJson(
            'POST',
            'invoices/' . rawurlencode($cleanId) . '/send_by_email',
            new \stdClass(),
            30
        );
    }

    public function downloadInvoicePdf(string $invoiceId): array
    {
        $cleanId = trim($invoiceId);
        if ('' === $cleanId) {
            return $this->errorResult('finvo_invalid_invoice_id', 'Brak identyfikatora faktury Finvo.', 400);
        }

        $credentials = $this->resolveCredentials();
        if (!$credentials['ok']) {
            return $credentials;
        }

        $path = 'invoices/' . rawurlencode($cleanId) . '.pdf';
        $url = $this->buildUrl($credentials['api_url'], $path);
        $headers = $this->buildHeaders($credentials['api_key'], $credentials['company_id'], 'application/pdf');

        $response = $this->executeHttp('GET', $url, $headers, null, 30);
        if (!empty($response['error'])) {
            $this->logError('PDF request failed: ' . $response['error'], $credentials['api_key']);

            return $this->errorResult('finvo_http_error', (string) $response['error'], 0);
        }

        $statusCode = (int) ($response['status'] ?? 0);
        $body = (string) ($response['body'] ?? '');
        $respHeaders = is_array($response['headers'] ?? null) ? $response['headers'] : array();
        $contentType = (string) ($respHeaders['content-type'] ?? '');

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $this->extractErrorMessage($body, $statusCode, null);
            $this->logError('PDF download error (' . $statusCode . '): ' . $message, $credentials['api_key']);

            return $this->errorResult('finvo_api_error_' . $statusCode, $message, $statusCode);
        }

        $isPdfMagic = str_starts_with($body, '%PDF');
        $isPdfMime = false !== stripos($contentType, 'application/pdf');

        if ('' === $body || (!$isPdfMagic && !$isPdfMime)) {
            $this->logError('Invalid PDF payload from Finvo API', $credentials['api_key']);

            return $this->errorResult('finvo_invalid_pdf', 'API Finvo nie zwrocilo prawidlowego pliku PDF.', 502);
        }

        $disposition = (string) ($respHeaders['content-disposition'] ?? '');
        $filename = $this->extractPdfFilename($disposition, $cleanId);

        return array(
            'ok' => true,
            'status' => $statusCode,
            'body' => $body,
            'filename' => $filename,
            'content_type' => 'application/pdf',
        );
    }

    public static function normalizeBaseUrl(string $apiUrl): string
    {
        $trimmed = rtrim(trim($apiUrl), '/');
        if (str_ends_with(strtolower($trimmed), '/api/v1')) {
            $trimmed = substr($trimmed, 0, -7);
        }

        return rtrim($trimmed, '/');
    }

    private function requestJson(string $method, string $path, $body = null, int $timeout = 25): array
    {
        $credentials = $this->resolveCredentials();
        if (!$credentials['ok']) {
            return $credentials;
        }

        $upperMethod = strtoupper($method);
        $url = $this->buildUrl($credentials['api_url'], $path);
        $headers = $this->buildHeaders($credentials['api_key'], $credentials['company_id'], 'application/json');
        $encodedBody = null;

        if (null !== $body && !in_array($upperMethod, array('GET', 'HEAD'), true)) {
            $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (false === $encoded) {
                return $this->errorResult('finvo_json_encode_error', 'Nie udalo sie zakodowac danych zadania JSON.', 400);
            }
            $headers[] = 'Content-Type: application/json; charset=utf-8';
            $encodedBody = $encoded;
        }

        $response = $this->executeHttp($upperMethod, $url, $headers, $encodedBody, $timeout);
        if (!empty($response['error'])) {
            $this->logError('HTTP request failed (' . $upperMethod . ' ' . $path . '): ' . $response['error'], $credentials['api_key']);

            return $this->errorResult('finvo_http_error', (string) $response['error'], 0);
        }

        $statusCode = (int) ($response['status'] ?? 0);
        $rawBody = (string) ($response['body'] ?? '');
        $decoded = '' !== trim($rawBody) ? json_decode($rawBody, true) : array();

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $this->extractErrorMessage($rawBody, $statusCode, is_array($decoded) ? $decoded : null);
            $this->logError('API error (' . $statusCode . ' ' . $upperMethod . ' ' . $path . '): ' . $message, $credentials['api_key']);

            return $this->errorResult(
                'finvo_api_error_' . $statusCode,
                $message,
                $statusCode,
                is_array($decoded) ? $decoded : null
            );
        }

        if ('' === trim($rawBody)) {
            return array(
                'ok' => true,
                'status' => $statusCode,
                'data' => array(),
            );
        }

        if (!is_array($decoded)) {
            $this->logError('Invalid JSON response from Finvo API (' . $upperMethod . ' ' . $path . ')', $credentials['api_key']);

            return $this->errorResult('finvo_invalid_json', 'Nieprawidlowa odpowiedz JSON z API Finvo.', $statusCode);
        }

        $data = $decoded;
        if (array_key_exists('data', $decoded) && is_array($decoded['data']) && (array_key_exists('success', $decoded) || 1 === count($decoded))) {
            $data = $decoded['data'];
        }

        return array(
            'ok' => true,
            'status' => $statusCode,
            'data' => $data,
        );
    }

    private function resolveCredentials(): array
    {
        $rawUrl = null !== $this->overrideApiUrl
            ? $this->overrideApiUrl
            : FinvoPsSettings::get(FinvoPsSettings::KEY_API_URL, FinvoPsSettings::DEFAULT_API_URL);
        $apiKey = null !== $this->overrideApiKey
            ? $this->overrideApiKey
            : trim(FinvoPsSettings::get(FinvoPsSettings::KEY_API_KEY, ''));
        $companyId = null !== $this->overrideCompanyId
            ? $this->overrideCompanyId
            : trim(FinvoPsSettings::get(FinvoPsSettings::KEY_COMPANY_ID, ''));

        if ('' === $apiKey) {
            return $this->errorResult('finvo_missing_api_key', 'Brak skonfigurowanego klucza API Finvo.', 400);
        }

        if (!FinvoPsSettings::isValidUrl($rawUrl)) {
            return $this->errorResult('finvo_invalid_api_url', 'Nieprawidlowy adres URL API Finvo.', 400);
        }

        return array(
            'ok' => true,
            'api_url' => self::normalizeBaseUrl($rawUrl),
            'api_key' => $apiKey,
            'company_id' => $companyId,
        );
    }

    private function buildUrl(string $baseUrl, string $path): string
    {
        return self::normalizeBaseUrl($baseUrl) . '/api/v1/' . ltrim($path, '/');
    }

    private function buildHeaders(string $apiKey, string $companyId, string $accept): array
    {
        $headers = array(
            'X-API-Key: ' . $apiKey,
            'Accept: ' . $accept,
            'User-Agent: FinvoPrestaShop/1.0.0',
        );

        if ('' !== $companyId) {
            $headers[] = 'X-Company-Id: ' . $companyId;
        }

        return $headers;
    }

    private function executeHttp(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        if (null !== $this->transport) {
            return (array) call_user_func($this->transport, $method, $url, $headers, $body, $timeout);
        }

        if (!function_exists('curl_init')) {
            return array('status' => 0, 'headers' => array(), 'body' => '', 'error' => 'Brak rozszerzenia cURL w PHP.');
        }

        $ch = curl_init($url);
        if (false === $ch) {
            return array('status' => 0, 'headers' => array(), 'body' => '', 'error' => 'Nie udalo sie zainicjalizowac polaczenia cURL.');
        }

        $responseHeaders = array();
        $options = array(
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => max(5, $timeout),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (2 === count($parts)) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return $len;
            },
        );

        if (null !== $body && !in_array($method, array('GET', 'HEAD'), true)) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);
        $rawBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (false === $rawBody) {
            return array(
                'status' => $statusCode,
                'headers' => $responseHeaders,
                'body' => '',
                'error' => '' !== $curlErr ? $curlErr : 'Nieznany blad polaczenia cURL.',
            );
        }

        return array(
            'status' => $statusCode,
            'headers' => $responseHeaders,
            'body' => (string) $rawBody,
            'error' => null,
        );
    }

    private function extractErrorMessage(string $rawBody, int $statusCode, ?array $decoded): string
    {
        if (is_array($decoded)) {
            if (isset($decoded['message'])) {
                if (is_array($decoded['message'])) {
                    return implode('; ', array_map('strval', $decoded['message']));
                }

                return (string) $decoded['message'];
            }
            if (isset($decoded['error']) && is_string($decoded['error'])) {
                return $decoded['error'];
            }
        }

        $trimmed = trim(strip_tags($rawBody));
        if ('' !== $trimmed) {
            return substr($trimmed, 0, 300);
        }

        return 'Blad komunikacji z API Finvo (HTTP ' . $statusCode . ').';
    }

    private function extractPdfFilename(string $disposition, string $fallbackId): string
    {
        if ('' !== $disposition && 1 === preg_match('~filename\*?=(?:UTF-8\'\')?"?([^";\r\n]+)"?~i', $disposition, $matches)) {
            $candidate = basename(trim($matches[1]));
            $sanitized = preg_replace('~[^A-Za-z0-9._\-]+~', '_', $candidate);
            if (is_string($sanitized) && '' !== $sanitized) {
                return $sanitized;
            }
        }

        $safeId = preg_replace('~[^A-Za-z0-9._\-]+~', '_', $fallbackId);

        return 'faktura-' . (is_string($safeId) && '' !== $safeId ? $safeId : 'finvo') . '.pdf';
    }

    private function errorResult(string $code, string $message, int $status, ?array $body = null): array
    {
        return array(
            'ok' => false,
            'code' => $code,
            'error' => $message,
            'status' => $status,
            'body' => $body,
        );
    }

    private function logError(string $message, string $apiKey): void
    {
        if (!FinvoPsSettings::getBool(FinvoPsSettings::KEY_DEBUG_LOG, false)) {
            return;
        }

        $safeMessage = $message;
        if ('' !== $apiKey) {
            $safeMessage = str_replace($apiKey, '***REDACTED***', $safeMessage);
        }

        if (class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog('[Finvo] ' . $safeMessage, 3);
        }
    }
}
