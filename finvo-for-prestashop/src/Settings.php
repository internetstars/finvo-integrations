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

class FinvoPsSettings
{
    public const DEFAULT_API_URL = 'https://api.finvo.pl';

    public const KEY_API_URL = 'FINVO_API_URL';
    public const KEY_API_KEY = 'FINVO_API_KEY';
    public const KEY_COMPANY_ID = 'FINVO_COMPANY_ID';
    public const KEY_PROFORMA_ORDER_STATE_ID = 'FINVO_PROFORMA_ORDER_STATE_ID';
    public const KEY_VAT_ORDER_STATE_IDS = 'FINVO_VAT_ORDER_STATE_IDS';
    public const KEY_REFUND_ORDER_STATE_ID = 'FINVO_REFUND_ORDER_STATE_ID';
    public const KEY_AUTO_CORRECTION_ON_SLIP = 'FINVO_AUTO_CORRECTION_ON_SLIP';
    public const KEY_AUTO_SEND_KSEF = 'FINVO_AUTO_SEND_KSEF';
    public const KEY_AUTO_SEND_EMAIL = 'FINVO_AUTO_SEND_EMAIL';
    public const KEY_ISSUE_ONLY_IF_NIP = 'FINVO_ISSUE_ONLY_IF_NIP';
    public const KEY_DEFAULT_DOCUMENT_KIND = 'FINVO_DEFAULT_DOCUMENT_KIND';
    public const KEY_B2C_WITHOUT_NIP_AS_FP = 'FINVO_B2C_WITHOUT_NIP_AS_FP';
    public const KEY_AUTO_DETECT_OSS = 'FINVO_AUTO_DETECT_OSS';
    public const KEY_AUTO_CREATE_CLIENT = 'FINVO_AUTO_CREATE_CLIENT';
    public const KEY_AUTO_MATCH_SKU = 'FINVO_AUTO_MATCH_SKU';
    public const KEY_DEDUCT_WAREHOUSE_STOCK = 'FINVO_DEDUCT_WAREHOUSE_STOCK';
    public const KEY_TEMPLATE_ID = 'FINVO_TEMPLATE_ID';
    public const KEY_BANK_ACCOUNT_ID = 'FINVO_BANK_ACCOUNT_ID';
    public const KEY_CUSTOMER_PDF_DOWNLOAD = 'FINVO_CUSTOMER_PDF_DOWNLOAD';
    public const KEY_DEBUG_LOG = 'FINVO_DEBUG_LOG';
    public const KEY_REMOVE_DATA_ON_UNINSTALL = 'FINVO_REMOVE_DATA_ON_UNINSTALL';
    public const KEY_DICTIONARIES = 'FINVO_DICTIONARIES';

    public static function getDefaults(): array
    {
        return [
            self::KEY_API_URL => self::DEFAULT_API_URL,
            self::KEY_API_KEY => '',
            self::KEY_COMPANY_ID => '',
            self::KEY_PROFORMA_ORDER_STATE_ID => '0',
            self::KEY_VAT_ORDER_STATE_IDS => '2,4,5',
            self::KEY_REFUND_ORDER_STATE_ID => '0',
            self::KEY_AUTO_CORRECTION_ON_SLIP => '1',
            self::KEY_AUTO_SEND_KSEF => '0',
            self::KEY_AUTO_SEND_EMAIL => '0',
            self::KEY_ISSUE_ONLY_IF_NIP => '0',
            self::KEY_DEFAULT_DOCUMENT_KIND => 'VAT',
            self::KEY_B2C_WITHOUT_NIP_AS_FP => '1',
            self::KEY_AUTO_DETECT_OSS => '1',
            self::KEY_AUTO_CREATE_CLIENT => '1',
            self::KEY_AUTO_MATCH_SKU => '1',
            self::KEY_DEDUCT_WAREHOUSE_STOCK => '0',
            self::KEY_TEMPLATE_ID => '',
            self::KEY_BANK_ACCOUNT_ID => '',
            self::KEY_CUSTOMER_PDF_DOWNLOAD => '1',
            self::KEY_DEBUG_LOG => '0',
            self::KEY_REMOVE_DATA_ON_UNINSTALL => '0',
            self::KEY_DICTIONARIES => '',
        ];
    }

    public static function installDefaults(): void
    {
        foreach (self::getDefaults() as $key => $default) {
            if (false === Configuration::get($key)) {
                Configuration::updateValue($key, $default);
            }
        }
    }

    public static function deleteAll(): void
    {
        foreach (array_keys(self::getDefaults()) as $key) {
            Configuration::deleteByName($key);
        }
    }

    public static function get(string $key, ?string $fallback = null): string
    {
        $defaults = self::getDefaults();
        $default = null !== $fallback ? $fallback : ($defaults[$key] ?? '');
        $value = Configuration::get($key);

        if (false === $value) {
            return $default;
        }

        return (string) $value;
    }

    public static function set(string $key, string $value): bool
    {
        return (bool) Configuration::updateValue($key, $value);
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $raw = strtolower(trim(self::get($key, $default ? '1' : '0')));

        return in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }

    public static function getInt(string $key, int $default = 0): int
    {
        return (int) self::get($key, (string) $default);
    }

    public static function getVatOrderStateIds(): array
    {
        $raw = trim(self::get(self::KEY_VAT_ORDER_STATE_IDS, ''));
        if ('' === $raw) {
            return [];
        }

        if (str_starts_with($raw, '[')) {
            $decoded = json_decode($raw, true);
            $items = is_array($decoded) ? $decoded : [];
        } else {
            $items = explode(',', $raw);
        }

        $ids = [];
        foreach ($items as $item) {
            $id = (int) trim((string) $item);
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public static function getAll(): array
    {
        $result = [];
        foreach (array_keys(self::getDefaults()) as $key) {
            $result[$key] = self::get($key);
        }

        return $result;
    }

    public static function isValidUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ('' === $trimmed || false === filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        return in_array($scheme, ['http', 'https'], true) && '' !== $host;
    }

    public static function normalizeApiUrl(string $url): string
    {
        $trimmed = rtrim(trim($url), '/');
        if (!self::isValidUrl($trimmed)) {
            return self::DEFAULT_API_URL;
        }

        $lower = strtolower($trimmed);
        if (str_ends_with($lower, '/api/v1')) {
            $trimmed = substr($trimmed, 0, -7);
        }

        return rtrim($trimmed, '/');
    }

    public static function isConfigured(): bool
    {
        $apiKey = trim(self::get(self::KEY_API_KEY, ''));
        $apiUrl = trim(self::get(self::KEY_API_URL, self::DEFAULT_API_URL));

        return '' !== $apiKey && self::isValidUrl($apiUrl);
    }

    public static function maskApiKey(string $apiKey): string
    {
        $trimmed = trim($apiKey);
        if ('' === $trimmed) {
            return '';
        }

        $len = strlen($trimmed);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }

        return substr($trimmed, 0, 4) . '****' . substr($trimmed, -4);
    }

    public static function isMaskedPlaceholder(string $value): bool
    {
        $trimmed = trim($value);
        if ('' === $trimmed) {
            return false;
        }

        $dots = "\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2";

        return str_contains($trimmed, '****') || str_contains($trimmed, $dots);
    }

    public static function getDictionaries(): array
    {
        $empty = [
            'company' => null,
            'templates' => [],
            'bankAccounts' => [],
            'warehouses' => [],
            'numberingPatterns' => [],
            'vatRates' => [],
            'syncedAt' => '',
        ];

        $raw = trim(self::get(self::KEY_DICTIONARIES, ''));
        if ('' === $raw) {
            return $empty;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $empty;
        }

        return [
            'company' => isset($decoded['company']) && is_array($decoded['company']) ? $decoded['company'] : null,
            'templates' => isset($decoded['templates']) && is_array($decoded['templates']) ? $decoded['templates'] : [],
            'bankAccounts' => isset($decoded['bankAccounts']) && is_array($decoded['bankAccounts']) ? $decoded['bankAccounts'] : [],
            'warehouses' => isset($decoded['warehouses']) && is_array($decoded['warehouses']) ? $decoded['warehouses'] : [],
            'numberingPatterns' => isset($decoded['numberingPatterns']) && is_array($decoded['numberingPatterns']) ? $decoded['numberingPatterns'] : [],
            'vatRates' => isset($decoded['vatRates']) && is_array($decoded['vatRates']) ? $decoded['vatRates'] : [],
            'syncedAt' => (string) ($decoded['syncedAt'] ?? ''),
        ];
    }

    public static function saveDictionaries(array $pingData): bool
    {
        $payload = [
            'company' => isset($pingData['company']) && is_array($pingData['company']) ? $pingData['company'] : null,
            'templates' => isset($pingData['templates']) && is_array($pingData['templates']) ? array_values($pingData['templates']) : [],
            'bankAccounts' => isset($pingData['bankAccounts']) && is_array($pingData['bankAccounts']) ? array_values($pingData['bankAccounts']) : [],
            'warehouses' => isset($pingData['warehouses']) && is_array($pingData['warehouses']) ? array_values($pingData['warehouses']) : [],
            'numberingPatterns' => isset($pingData['numberingPatterns']) && is_array($pingData['numberingPatterns']) ? array_values($pingData['numberingPatterns']) : [],
            'vatRates' => isset($pingData['vatRates']) && is_array($pingData['vatRates']) ? array_values($pingData['vatRates']) : [],
            'syncedAt' => gmdate('c'),
        ];

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $encoded) {
            return false;
        }

        return self::set(self::KEY_DICTIONARIES, $encoded);
    }

    public static function updateFromPost(?array $source = null): array
    {
        $errors = [];

        $read = static function (string $key, $default = '') use ($source) {
            if (null !== $source) {
                return $source[$key] ?? $default;
            }

            return Tools::getValue($key, $default);
        };

        $rawApiUrl = trim((string) $read(self::KEY_API_URL, self::DEFAULT_API_URL));
        if ('' === $rawApiUrl) {
            $rawApiUrl = self::DEFAULT_API_URL;
        }
        if (!self::isValidUrl($rawApiUrl)) {
            $errors[] = 'Invalid Finvo API URL (http or https scheme required).';
        } else {
            self::set(self::KEY_API_URL, self::normalizeApiUrl($rawApiUrl));
        }

        $rawApiKey = trim((string) $read(self::KEY_API_KEY, ''));
        $existingApiKey = trim(self::get(self::KEY_API_KEY, ''));
        if ('' !== $rawApiKey) {
            if (!self::isMaskedPlaceholder($rawApiKey) && $rawApiKey !== self::maskApiKey($existingApiKey)) {
                self::set(self::KEY_API_KEY, $rawApiKey);
            }
        } else {
            self::set(self::KEY_API_KEY, '');
        }

        $companyId = trim((string) $read(self::KEY_COMPANY_ID, ''));
        self::set(self::KEY_COMPANY_ID, $companyId);

        $proformaStateId = max(0, (int) $read(self::KEY_PROFORMA_ORDER_STATE_ID, 0));
        self::set(self::KEY_PROFORMA_ORDER_STATE_ID, (string) $proformaStateId);

        $vatStates = self::extractVatStateIdsFromPost($source);
        self::set(self::KEY_VAT_ORDER_STATE_IDS, implode(',', $vatStates));

        $refundStateId = max(0, (int) $read(self::KEY_REFUND_ORDER_STATE_ID, 0));
        self::set(self::KEY_REFUND_ORDER_STATE_ID, (string) $refundStateId);

        $kind = strtoupper(trim((string) $read(self::KEY_DEFAULT_DOCUMENT_KIND, 'VAT')));
        if (!in_array($kind, ['VAT', 'PROFORMA', 'RECEIPT'], true)) {
            $kind = 'VAT';
        }
        self::set(self::KEY_DEFAULT_DOCUMENT_KIND, $kind);

        $boolKeys = [
            self::KEY_AUTO_CORRECTION_ON_SLIP,
            self::KEY_AUTO_SEND_KSEF,
            self::KEY_AUTO_SEND_EMAIL,
            self::KEY_ISSUE_ONLY_IF_NIP,
            self::KEY_B2C_WITHOUT_NIP_AS_FP,
            self::KEY_AUTO_DETECT_OSS,
            self::KEY_AUTO_CREATE_CLIENT,
            self::KEY_AUTO_MATCH_SKU,
            self::KEY_DEDUCT_WAREHOUSE_STOCK,
            self::KEY_CUSTOMER_PDF_DOWNLOAD,
            self::KEY_DEBUG_LOG,
            self::KEY_REMOVE_DATA_ON_UNINSTALL,
        ];

        foreach ($boolKeys as $boolKey) {
            $val = $read($boolKey, '0');
            $boolVal = in_array(strtolower(trim((string) $val)), ['1', 'true', 'yes', 'on'], true);
            self::set($boolKey, $boolVal ? '1' : '0');
        }

        self::set(self::KEY_TEMPLATE_ID, trim((string) $read(self::KEY_TEMPLATE_ID, '')));
        self::set(self::KEY_BANK_ACCOUNT_ID, trim((string) $read(self::KEY_BANK_ACCOUNT_ID, '')));

        return [
            'ok' => 0 === count($errors),
            'errors' => $errors,
        ];
    }

    private static function extractVatStateIdsFromPost(?array $source): array
    {
        $ids = [];

        $rawDirect = null !== $source
            ? ($source[self::KEY_VAT_ORDER_STATE_IDS] ?? null)
            : Tools::getValue(self::KEY_VAT_ORDER_STATE_IDS, null);

        if (is_array($rawDirect)) {
            foreach ($rawDirect as $val) {
                $id = (int) $val;
                if ($id > 0 && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        } elseif (is_string($rawDirect) && '' !== trim($rawDirect)) {
            foreach (explode(',', $rawDirect) as $val) {
                $id = (int) trim($val);
                if ($id > 0 && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }

        $allInput = null !== $source ? $source : Tools::getAllValues();
        if (is_array($allInput)) {
            $prefix = self::KEY_VAT_ORDER_STATE_IDS . '_';
            foreach ($allInput as $k => $v) {
                if (is_string($k) && str_starts_with($k, $prefix) && !empty($v)) {
                    $id = (int) substr($k, strlen($prefix));
                    if ($id > 0 && !in_array($id, $ids, true)) {
                        $ids[] = $id;
                    }
                }
            }
        }

        sort($ids);

        return $ids;
    }
}
