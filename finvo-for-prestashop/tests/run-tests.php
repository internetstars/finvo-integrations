<?php

declare(strict_types=1);

define('_PS_VERSION_', '8.1.5');
define('_DB_PREFIX_', 'ps_');
define('_MYSQL_ENGINE_', 'InnoDB');

class FinvoTestState
{
    public static array $config = array();
    public static array $post = array();
    public static array $get = array();
    public static array $rows = array();
    public static array $orders = array();
    public static array $addresses = array();
    public static array $customers = array();
    public static array $currencies = array();
    public static array $carriers = array();
    public static array $orderSlips = array();
    public static array $countries = array(14 => 'PL', 1 => 'DE', 8 => 'FR');
    public static array $logs = array();
    public static array $adminTokens = array(
        'AdminFinvoAjax' => 'valid_admin_ajax_csrf_token',
        'AdminModules' => 'valid_admin_modules_csrf_token',
    );
    public static ?object $employee = null;
    public static ?object $customer = null;
    public static bool $employeeAccessEdit = true;

    public static function reset(): void
    {
        self::$config = array();
        self::$post = array();
        self::$get = array();
        self::$rows = array();
        self::$orders = array();
        self::$addresses = array();
        self::$customers = array();
        self::$currencies = array();
        self::$carriers = array();
        self::$orderSlips = array();
        self::$logs = array();
        self::$employee = null;
        self::$customer = null;
        self::$employeeAccessEdit = true;
    }
}

class Configuration
{
    public static function get(string $key)
    {
        return array_key_exists($key, FinvoTestState::$config) ? FinvoTestState::$config[$key] : false;
    }

    public static function updateValue(string $key, $value): bool
    {
        FinvoTestState::$config[$key] = (string) $value;

        return true;
    }

    public static function deleteByName(string $key): bool
    {
        unset(FinvoTestState::$config[$key]);

        return true;
    }
}

class Tools
{
    public static function getValue(string $key, $default = false)
    {
        if (array_key_exists($key, FinvoTestState::$post)) {
            return FinvoTestState::$post[$key];
        }
        if (array_key_exists($key, FinvoTestState::$get)) {
            return FinvoTestState::$get[$key];
        }

        return $default;
    }

    public static function getAllValues(): array
    {
        return array_merge(FinvoTestState::$get, FinvoTestState::$post);
    }

    public static function isSubmit(string $key): bool
    {
        return array_key_exists($key, FinvoTestState::$post) || array_key_exists($key, FinvoTestState::$get);
    }

    public static function getAdminTokenLite(string $controller): string
    {
        return FinvoTestState::$adminTokens[$controller] ?? 'token_' . $controller;
    }
}

function pSQL(string $value, bool $htmlOk = false): string
{
    return addslashes($value);
}

class Db
{
    private static ?Db $instance = null;

    public static function getInstance(): Db
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function execute(string $sql): bool
    {
        if (str_starts_with(trim($sql), 'DROP TABLE')) {
            FinvoTestState::$rows = array();
        }

        return true;
    }

    public function getRow(string $sql)
    {
        if (1 === preg_match('~`id_order`\s*=\s*(\d+)~', $sql, $matches)) {
            $orderId = (int) $matches[1];

            return FinvoTestState::$rows[$orderId] ?? false;
        }

        return false;
    }

    public function insert(string $table, array $data, bool $nullValues = false): bool
    {
        $orderId = (int) ($data['id_order'] ?? 0);
        if ($orderId <= 0) {
            return false;
        }

        $row = array(
            'id_order' => $orderId,
            'id_shop' => (int) ($data['id_shop'] ?? 1),
            'invoice_id' => null,
            'invoice_number' => null,
            'invoice_kind' => null,
            'public_pdf_url' => null,
            'proforma_id' => null,
            'proforma_number' => null,
            'ksef_number' => null,
            'ksef_status' => null,
            'corrections_json' => null,
            'last_error' => null,
            'date_add' => '',
            'date_upd' => '',
        );

        foreach ($data as $k => $v) {
            $row[$k] = is_string($v) ? stripslashes($v) : $v;
        }

        FinvoTestState::$rows[$orderId] = $row;

        return true;
    }

    public function update(string $table, array $data, string $where = '', int $limit = 0, bool $nullValues = false): bool
    {
        if (1 === preg_match('~`id_order`\s*=\s*(\d+)~', $where, $matches)) {
            $orderId = (int) $matches[1];
            if (!isset(FinvoTestState::$rows[$orderId])) {
                return false;
            }
            foreach ($data as $k => $v) {
                FinvoTestState::$rows[$orderId][$k] = is_string($v) ? stripslashes($v) : $v;
            }

            return true;
        }

        return false;
    }
}

class PrestaShopLogger
{
    public static function addLog(string $message, int $severity = 1): void
    {
        FinvoTestState::$logs[] = array('message' => $message, 'severity' => $severity);
    }
}

class Validate
{
    public static function isLoadedObject($object): bool
    {
        return is_object($object) && isset($object->id) && (int) $object->id > 0;
    }
}

class Country
{
    public static function getIsoById(int $countryId): string
    {
        return FinvoTestState::$countries[$countryId] ?? 'PL';
    }
}

class Order
{
    public int $id = 0;
    public int $id_shop = 1;
    public int $id_customer = 0;
    public int $id_address_invoice = 0;
    public int $id_address_delivery = 0;
    public int $id_currency = 1;
    public int $id_carrier = 0;
    public string $reference = '';
    public string $payment = '';
    public string $module = '';
    public float $total_paid_tax_incl = 0.0;
    public float $total_paid = 0.0;
    public float $total_products_wt = 0.0;
    public float $total_shipping_tax_incl = 0.0;
    public float $total_shipping_tax_excl = 0.0;
    public float $total_discounts_tax_incl = 0.0;
    public string $date_add = '';
    public string $date_upd = '';
    public string $invoice_date = '';
    public string $secure_key = '';
    public string $note = '';
    public array $details = array();

    public function __construct(int $id = 0)
    {
        if ($id > 0 && isset(FinvoTestState::$orders[$id])) {
            foreach (get_object_vars(FinvoTestState::$orders[$id]) as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    public function getOrderDetailList(): array
    {
        return $this->details;
    }
}

class Address
{
    public int $id = 0;
    public int $id_country = 14;
    public string $firstname = '';
    public string $lastname = '';
    public string $company = '';
    public string $vat_number = '';
    public string $dni = '';
    public string $address1 = '';
    public string $address2 = '';
    public string $postcode = '';
    public string $city = '';
    public string $phone = '';
    public string $phone_mobile = '';

    public function __construct(int $id = 0)
    {
        if ($id > 0 && isset(FinvoTestState::$addresses[$id])) {
            foreach (get_object_vars(FinvoTestState::$addresses[$id]) as $k => $v) {
                $this->$k = $v;
            }
        }
    }
}

class Customer
{
    public int $id = 0;
    public string $firstname = '';
    public string $lastname = '';
    public string $email = '';
    public string $company = '';
    public bool $logged = false;

    public function __construct(int $id = 0)
    {
        if ($id > 0 && isset(FinvoTestState::$customers[$id])) {
            foreach (get_object_vars(FinvoTestState::$customers[$id]) as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    public function isLogged(): bool
    {
        return $this->logged;
    }
}

class Currency
{
    public int $id = 0;
    public string $iso_code = 'PLN';

    public function __construct(int $id = 0)
    {
        if ($id > 0 && isset(FinvoTestState::$currencies[$id])) {
            foreach (get_object_vars(FinvoTestState::$currencies[$id]) as $k => $v) {
                $this->$k = $v;
            }
        }
    }
}

class Carrier
{
    public int $id = 0;
    public string $name = '';

    public function __construct(int $id = 0)
    {
        if ($id > 0 && isset(FinvoTestState::$carriers[$id])) {
            foreach (get_object_vars(FinvoTestState::$carriers[$id]) as $k => $v) {
                $this->$k = $v;
            }
        }
    }
}

class OrderSlip
{
    public int $id = 0;
    public int $id_order = 0;
    public float $total_shipping_tax_incl = 0.0;
    public float $total_products_tax_incl = 0.0;
    public float $amount = 0.0;
    public int $partial = 1;
    public string $date_add = '';
    public array $slipDetails = array();

    public function __construct(int $id = 0)
    {
        if ($id > 0 && isset(FinvoTestState::$orderSlips[$id])) {
            foreach (get_object_vars(FinvoTestState::$orderSlips[$id]) as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    public function getOrderSlipDetails(int $id): array
    {
        return $this->slipDetails;
    }
}

class Employee
{
    public int $id = 0;
    public bool $loggedBack = false;

    public function isLoggedBack(): bool
    {
        return $this->loggedBack;
    }
}

class ModuleAdminController
{
    public $context;
    public $bootstrap = false;
    public $ajax = false;

    public function __construct()
    {
        $ctx = new stdClass();
        $ctx->employee = FinvoTestState::$employee;
        $ctx->customer = FinvoTestState::$customer;
        $this->context = $ctx;
    }

    public function access(string $action): bool
    {
        return FinvoTestState::$employeeAccessEdit;
    }

    public function postProcess(): void
    {
    }
}

class ModuleFrontController
{
    public $context;
    public $ssl = false;

    public function __construct()
    {
        $ctx = new stdClass();
        $ctx->employee = FinvoTestState::$employee;
        $ctx->customer = FinvoTestState::$customer;
        $this->context = $ctx;
    }
}

$moduleRoot = dirname(__DIR__);
require_once $moduleRoot . '/src/Settings.php';
require_once $moduleRoot . '/src/NipValidator.php';
require_once $moduleRoot . '/src/ApiClient.php';
require_once $moduleRoot . '/src/Repository.php';
require_once $moduleRoot . '/src/OrderMapper.php';
require_once $moduleRoot . '/src/InvoiceService.php';
require_once $moduleRoot . '/controllers/admin/AdminFinvoAjaxController.php';
require_once $moduleRoot . '/controllers/front/pdf.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $message): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
    }
}

function assertSame($expected, $actual, string $message): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, 'FAIL: ' . $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ")\n");
    }
}

function runNipValidatorTests(): void
{
    assertTrue(FinvoPsNipValidator::isValidPolishNip('525-244-57-67'), 'Valid PL NIP with hyphens');
    assertTrue(FinvoPsNipValidator::isValidPolishNip('PL 525 244 57 67'), 'Valid PL NIP with PL prefix and spaces');
    assertTrue(!FinvoPsNipValidator::isValidPolishNip('0000000000'), 'Rejects all-zero NIP');
    assertTrue(!FinvoPsNipValidator::isValidPolishNip('5252445768'), 'Rejects invalid PL NIP checksum');
    assertTrue(!FinvoPsNipValidator::isValidPolishNip('12345'), 'Rejects short NIP');
    assertTrue(FinvoPsNipValidator::isValidEuVat('DE123456789'), 'Valid DE EU VAT');
    assertTrue(FinvoPsNipValidator::isValidEuVat('FRXX123456789'), 'Valid FR EU VAT');
    assertTrue(FinvoPsNipValidator::isValidEuVat('PL5252445767'), 'Valid PL EU VAT via NIP checksum');
    assertTrue(!FinvoPsNipValidator::isValidEuVat('PL5252445768'), 'Invalid PL EU VAT fails NIP checksum');
    assertTrue(!FinvoPsNipValidator::isValidEuVat('XX123456789'), 'Rejects unknown EU country code');
    assertTrue(FinvoPsNipValidator::isValid('123456789', 'DE'), 'Validates DE VAT with country context');
}

function runSettingsTests(): void
{
    FinvoTestState::reset();
    FinvoPsSettings::installDefaults();
    assertSame('https://api.finvo.pl', FinvoPsSettings::get(FinvoPsSettings::KEY_API_URL), 'Default API URL');
    assertTrue(!FinvoPsSettings::isConfigured(), 'Not configured without API key');

    $res = FinvoPsSettings::updateFromPost(array(
        FinvoPsSettings::KEY_API_URL => 'https://api.finvo.pl/api/v1/',
        FinvoPsSettings::KEY_API_KEY => 'fv_live_secret_1234567890',
        FinvoPsSettings::KEY_COMPANY_ID => 'comp_1',
        FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS . '_2' => 'on',
        FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS . '_5' => 'on',
        FinvoPsSettings::KEY_AUTO_SEND_KSEF => '1',
        FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND => 'PROFORMA',
    ));
    assertTrue($res['ok'], 'Valid settings update succeeds');
    assertSame('https://api.finvo.pl', FinvoPsSettings::get(FinvoPsSettings::KEY_API_URL), 'Normalizes /api/v1 trailing path');
    assertTrue(FinvoPsSettings::isConfigured(), 'Configured after saving API key');
    assertSame(array(2, 5), FinvoPsSettings::getVatOrderStateIds(), 'Extracts VAT order state checkbox IDs');

    $masked = FinvoPsSettings::maskApiKey('fv_live_secret_1234567890');
    assertTrue(str_contains($masked, '****'), 'Mask contains placeholder');
    FinvoPsSettings::updateFromPost(array(
        FinvoPsSettings::KEY_API_URL => 'https://api.finvo.pl',
        FinvoPsSettings::KEY_API_KEY => $masked,
        FinvoPsSettings::KEY_COMPANY_ID => 'comp_1',
    ));
    assertSame('fv_live_secret_1234567890', FinvoPsSettings::get(FinvoPsSettings::KEY_API_KEY), 'Preserves existing API key when masked value submitted');

    FinvoPsSettings::updateFromPost(array(
        FinvoPsSettings::KEY_API_URL => 'https://api.finvo.pl',
        FinvoPsSettings::KEY_API_KEY => "\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2\xe2\x80\xa2",
    ));
    assertSame('fv_live_secret_1234567890', FinvoPsSettings::get(FinvoPsSettings::KEY_API_KEY), 'Preserves existing API key for dot bullet placeholder');

    $bad = FinvoPsSettings::updateFromPost(array(
        FinvoPsSettings::KEY_API_URL => 'ftp://invalid.example.com',
        FinvoPsSettings::KEY_API_KEY => $masked,
    ));
    assertTrue(!$bad['ok'], 'Rejects non-http/https URL');

    FinvoPsSettings::saveDictionaries(array(
        'company' => array('id' => 'comp_1', 'name' => 'Acme Sp. z o.o.', 'taxNo' => '5252445767'),
        'templates' => array(array('id' => 'tpl_1', 'name' => 'Domyslny')),
        'bankAccounts' => array(array('id' => 'bank_1', 'name' => 'mBank', 'accountNumber' => '1234')),
    ));
    $dicts = FinvoPsSettings::getDictionaries();
    assertSame('Acme Sp. z o.o.', $dicts['company']['name'] ?? '', 'Persists company dictionary');
    assertSame(1, count($dicts['templates']), 'Persists templates dictionary');
}

function runApiClientTests(): void
{
    FinvoTestState::reset();
    FinvoPsSettings::installDefaults();
    FinvoPsSettings::set(FinvoPsSettings::KEY_API_KEY, 'super_secret_token_999');
    FinvoPsSettings::set(FinvoPsSettings::KEY_COMPANY_ID, 'comp_42');
    FinvoPsSettings::set(FinvoPsSettings::KEY_DEBUG_LOG, '1');

    $captured = array();
    $client = new FinvoPsApiClient(
        'https://api.finvo.pl/api/v1/',
        null,
        null,
        function (string $method, string $url, array $headers, ?string $body, int $timeout) use (&$captured): array {
            $captured[] = compact('method', 'url', 'headers', 'body', 'timeout');
            if (str_ends_with($url, '/integrations/ping')) {
                return array(
                    'status' => 200,
                    'headers' => array('content-type' => 'application/json'),
                    'body' => json_encode(array('success' => true, 'data' => array('company' => array('id' => 'comp_42', 'name' => 'Test')))),
                    'error' => null,
                );
            }
            if (str_ends_with($url, '.pdf')) {
                return array(
                    'status' => 200,
                    'headers' => array(
                        'content-type' => 'application/pdf',
                        'content-disposition' => 'attachment; filename="FV-2026-01.pdf"',
                    ),
                    'body' => '%PDF-1.4 mock-content',
                    'error' => null,
                );
            }
            if (str_contains($url, '/ksef/send')) {
                return array(
                    'status' => 401,
                    'headers' => array('content-type' => 'application/json'),
                    'body' => json_encode(array('message' => 'Bad key super_secret_token_999')),
                    'error' => null,
                );
            }

            return array(
                'status' => 201,
                'headers' => array('content-type' => 'application/json'),
                'body' => json_encode(array('id' => 'inv_1', 'number' => 'FV/1/2026')),
                'error' => null,
            );
        }
    );

    $ping = $client->ping();
    assertTrue($ping['ok'], 'Ping succeeds and unwraps {data}');
    assertSame('https://api.finvo.pl/api/v1/integrations/ping', $captured[0]['url'], 'Builds canonical /api/v1/integrations/ping URL');
    assertTrue(in_array('X-API-Key: super_secret_token_999', $captured[0]['headers'], true), 'Sends X-API-Key header');
    assertTrue(in_array('X-Company-Id: comp_42', $captured[0]['headers'], true), 'Sends X-Company-Id header');
    assertSame('Test', $ping['data']['company']['name'] ?? '', 'Unwraps {success, data} envelope');

    $pdf = $client->downloadInvoicePdf('inv_1');
    assertTrue($pdf['ok'], 'PDF download succeeds on %PDF magic');
    assertSame('FV-2026-01.pdf', $pdf['filename'], 'Extracts sanitized filename from Content-Disposition');

    $ksefErr = $client->sendToKsef('inv_1');
    assertTrue(!$ksefErr['ok'], 'HTTP 401 returns error');
    assertTrue(count(FinvoTestState::$logs) > 0, 'Logs error when debug log enabled');
    assertTrue(!str_contains(FinvoTestState::$logs[0]['message'], 'super_secret_token_999'), 'Redacts API key from PrestaShopLogger');
}

function runRepositoryAndMapperTests(): void
{
    FinvoTestState::reset();
    FinvoPsSettings::installDefaults();
    FinvoPsRepository::createTable();

    FinvoPsRepository::upsert(101, array(
        'id_shop' => 1,
        'proforma_id' => 'pf_101',
        'proforma_number' => 'PF/101/2026',
    ));
    FinvoPsRepository::upsert(101, array(
        'invoice_id' => 'inv_101',
        'invoice_number' => 'FV/101/2026',
        'invoice_kind' => 'VAT',
    ));
    FinvoPsRepository::addCorrection(101, array(
        'slipId' => 9,
        'externalRefundId' => '9',
        'correctionId' => 'kor_101',
        'number' => 'KOR/101/2026',
    ));

    $doc = FinvoPsRepository::findByOrderId(101);
    assertSame('inv_101', $doc['invoice_id'] ?? '', 'Repository stores invoice_id');
    assertSame('pf_101', $doc['proforma_id'] ?? '', 'Repository preserves proforma_id');
    assertSame(1, count($doc['corrections'] ?? array()), 'Repository stores corrections JSON');
    assertTrue(FinvoPsRepository::orderOwnsInvoiceId(101, 'inv_101'), 'Owns VAT invoice');
    assertTrue(FinvoPsRepository::orderOwnsInvoiceId(101, 'pf_101'), 'Owns Proforma');
    assertTrue(FinvoPsRepository::orderOwnsInvoiceId(101, 'kor_101'), 'Owns Correction');
    assertTrue(!FinvoPsRepository::orderOwnsInvoiceId(101, 'inv_999'), 'Rejects foreign invoice ID');

    $addrValidNipInVat = new Address();
    $addrValidNipInVat->id = 1;
    $addrValidNipInVat->id_country = 14;
    $addrValidNipInVat->vat_number = 'PL 525-244-57-67';
    $addrValidNipInVat->dni = '9999999999';
    assertSame('5252445767', FinvoPsOrderMapper::extractNip($addrValidNipInVat, 'PL'), 'Prefers vat_number over dni');

    $addrDniFallback = new Address();
    $addrDniFallback->id = 2;
    $addrDniFallback->id_country = 14;
    $addrDniFallback->vat_number = '';
    $addrDniFallback->dni = '5252445767';
    assertSame('5252445767', FinvoPsOrderMapper::extractNip($addrDniFallback, 'PL'), 'Falls back to dni when valid Polish NIP');

    $addrInvalidDni = new Address();
    $addrInvalidDni->id = 3;
    $addrInvalidDni->id_country = 14;
    $addrInvalidDni->dni = 'ABC123456';
    assertSame('', FinvoPsOrderMapper::extractNip($addrInvalidDni, 'PL'), 'Ignores dni when not valid Polish NIP');

    $order = new Order();
    $order->id = 101;
    $order->id_customer = 55;
    $order->reference = 'PS-101';
    $order->payment = 'Przelewy24';
    $order->module = 'przelewy24';
    $order->total_paid_tax_incl = 220.0;
    $order->total_products_wt = 200.0;
    $order->total_shipping_tax_incl = 20.0;
    $order->total_shipping_tax_excl = 16.26;
    $order->date_add = '2026-11-10 12:00:00';

    $invAddr = new Address();
    $invAddr->id = 10;
    $invAddr->id_country = 1;
    $invAddr->firstname = 'Anna';
    $invAddr->lastname = 'Nowak';
    $invAddr->address1 = 'Hauptstrasse 5';
    $invAddr->postcode = '10115';
    $invAddr->city = 'Berlin';

    $customer = new Customer();
    $customer->id = 55;
    $customer->email = 'not-an-email';

    $currency = new Currency();
    $currency->iso_code = 'EUR';

    $carrier = new Carrier();
    $carrier->name = 'DHL DE';

    $mapper = new FinvoPsOrderMapper();
    $payload = $mapper->mapOrderToInvoicePayload(
        $order,
        $invAddr,
        null,
        $customer,
        $currency,
        $carrier,
        array(
            array(
                'id_order_detail' => 1,
                'product_name' => 'Kurs online',
                'product_reference' => 'KURS-01',
                'product_quantity' => 2,
                'unit_price_tax_excl' => 100.0,
                'unit_price_tax_incl' => 100.0,
                'total_price_tax_excl' => 200.0,
                'total_price_tax_incl' => 200.0,
                'tax_rate' => 0,
                'tax_type' => 'ZW',
            ),
        ),
        'VAT'
    );

    assertSame('prestashop', $payload['externalSource'], 'Payload externalSource is prestashop');
    assertSame('PS-101', $payload['externalOrderNumber'], 'Payload externalOrderNumber');
    assertTrue(!isset($payload['buyer']['email']), 'Omits invalid email from buyer');
    assertTrue(!empty($payload['useOss']), 'Enables OSS for EU B2C order');
    assertSame('ZW', $payload['items'][0]['taxType'] ?? '', 'Preserves ZW taxType');
    assertSame('ONLINE', $payload['paymentMethod'], 'Maps Przelewy24 to ONLINE');
    assertSame('DHL DE', $payload['shipping']['name'] ?? '', 'Maps carrier name to shipping');

    $slip = new OrderSlip();
    $slip->id = 9;
    $slip->id_order = 101;
    $slip->total_shipping_tax_incl = 0.0;
    $slip->amount = 100.0;
    $slip->date_add = '2026-11-12 09:30:00';

    $refundPayload = $mapper->mapRefundToCorrectionPayload(
        $order,
        $slip,
        array(
            array(
                'id_order_detail' => 1,
                'product_quantity' => 1,
                'amount_tax_incl' => 100.0,
                'amount_tax_excl' => 100.0,
            ),
        ),
        array(
            array(
                'id_order_detail' => 1,
                'product_name' => 'Kurs online',
                'product_reference' => 'KURS-01',
                'tax_rate' => 0,
            ),
        ),
        'inv_101'
    );
    assertSame('prestashop', $refundPayload['externalSource'], 'Refund externalSource is prestashop');
    assertSame('inv_101', $refundPayload['originalInvoiceId'] ?? '', 'Refund includes originalInvoiceId');
    assertTrue(!$refundPayload['isFullRefund'], 'Partial refund sets isFullRefund = false');
    assertSame(100.0, $refundPayload['refundedItems'][0]['refundedGrossAmount'], 'Refund maps item gross amount');
}

function runInvoiceServiceTests(): void
{
    FinvoTestState::reset();
    FinvoPsSettings::installDefaults();
    FinvoPsSettings::set(FinvoPsSettings::KEY_API_KEY, 'test_key_123456');
    FinvoPsSettings::set(FinvoPsSettings::KEY_AUTO_SEND_KSEF, '1');
    FinvoPsSettings::set(FinvoPsSettings::KEY_AUTO_SEND_EMAIL, '1');
    FinvoPsSettings::set(FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS, '2');
    FinvoPsSettings::set(FinvoPsSettings::KEY_PROFORMA_ORDER_STATE_ID, '10');

    $addr = new Address();
    $addr->id = 50;
    $addr->id_country = 14;
    $addr->company = 'Test Sp. z o.o.';
    $addr->vat_number = '5252445767';
    $addr->address1 = 'Prosta 1';
    $addr->postcode = '00-001';
    $addr->city = 'Warszawa';
    FinvoTestState::$addresses[50] = $addr;

    $cust = new Customer();
    $cust->id = 60;
    $cust->email = 'buyer@example.com';
    $cust->logged = true;
    FinvoTestState::$customers[60] = $cust;

    $curr = new Currency();
    $curr->id = 1;
    $curr->iso_code = 'PLN';
    FinvoTestState::$currencies[1] = $curr;

    $order = new Order();
    $order->id = 200;
    $order->id_customer = 60;
    $order->id_address_invoice = 50;
    $order->id_currency = 1;
    $order->reference = 'ORD-200';
    $order->total_paid_tax_incl = 123.0;
    $order->secure_key = 'sec_abc_200';
    $order->details = array(
        array(
            'id_order_detail' => 700,
            'product_name' => 'Produkt A',
            'product_reference' => 'SKU-A',
            'product_quantity' => 1,
            'unit_price_tax_excl' => 100.0,
            'unit_price_tax_incl' => 123.0,
            'total_price_tax_excl' => 100.0,
            'total_price_tax_incl' => 123.0,
            'tax_rate' => 23,
        ),
    );
    FinvoTestState::$orders[200] = $order;

    $slip = new OrderSlip();
    $slip->id = 33;
    $slip->id_order = 200;
    $slip->amount = 123.0;
    $slip->slipDetails = array(
        array(
            'id_order_detail' => 700,
            'product_quantity' => 1,
            'amount_tax_incl' => 123.0,
            'amount_tax_excl' => 100.0,
        ),
    );
    FinvoTestState::$orderSlips[33] = $slip;

    $calls = array();
    $client = new FinvoPsApiClient(
        'https://api.finvo.pl',
        null,
        null,
        function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
            $calls[] = array('method' => $method, 'url' => $url, 'body' => $body);
            if (str_ends_with($url, '/integrations/orders/invoice')) {
                $decoded = json_decode((string) $body, true);
                if ('PROFORMA' === ($decoded['kind'] ?? '')) {
                    return array('status' => 201, 'headers' => array(), 'body' => json_encode(array('id' => 'pf_200', 'number' => 'PF/200', 'kind' => 'PROFORMA')), 'error' => null);
                }

                return array('status' => 201, 'headers' => array(), 'body' => json_encode(array('id' => 'inv_200', 'number' => 'FV/200', 'kind' => 'VAT')), 'error' => null);
            }
            if (str_contains($url, '/ksef/send')) {
                return array('status' => 200, 'headers' => array(), 'body' => json_encode(array('ksefNumber' => 'KSEF-200-XYZ', 'status' => 'ACCEPTED')), 'error' => null);
            }
            if (str_ends_with($url, '/send_by_email')) {
                return array('status' => 200, 'headers' => array(), 'body' => json_encode(array('sent' => true)), 'error' => null);
            }
            if (str_ends_with($url, '/integrations/orders/refund')) {
                return array('status' => 201, 'headers' => array(), 'body' => json_encode(array('id' => 'kor_200', 'number' => 'KOR/200')), 'error' => null);
            }

            return array('status' => 404, 'headers' => array(), 'body' => '{}', 'error' => null);
        }
    );

    $service = new FinvoPsInvoiceService($client);
    $pfRes = $service->handleOrderStatusChange(200, 10);
    assertTrue(!empty($pfRes['ok']), 'Issues Proforma on state 10');
    assertSame('pf_200', $pfRes['id'] ?? '', 'Proforma ID recorded');

    $vatRes = $service->handleOrderStatusChange(200, 2);
    assertTrue(!empty($vatRes['ok']), 'Issues VAT on state 2');
    assertSame('inv_200', $vatRes['id'] ?? '', 'VAT ID recorded');

    $doc = FinvoPsRepository::findByOrderId(200);
    assertSame('KSEF-200-XYZ', $doc['ksef_number'] ?? '', 'Auto-sends VAT invoice to KSeF');

    $duplicateVat = $service->handleOrderStatusChange(200, 2);
    assertTrue(!empty($duplicateVat['skipped']), 'Prevents duplicate VAT invoice issuance');

    $slipRes = $service->handleOrderSlipAdd(200, 33);
    assertTrue(!empty($slipRes['ok']), 'Issues correction on OrderSlip');
    assertSame('kor_200', $slipRes['id'] ?? '', 'Correction ID recorded');

    $duplicateSlip = $service->handleOrderSlipAdd(200, 33);
    assertTrue(!empty($duplicateSlip['skipped']), 'Prevents duplicate correction for same slip');
}

function runControllerSecurityTests(): void
{
    FinvoTestState::reset();
    FinvoPsSettings::installDefaults();
    FinvoPsSettings::set(FinvoPsSettings::KEY_API_KEY, 'secret_admin_key_123');
    FinvoPsRepository::upsert(300, array('invoice_id' => 'inv_300', 'invoice_number' => 'FV/300'));
    FinvoPsRepository::upsert(301, array('invoice_id' => 'inv_301', 'invoice_number' => 'FV/301'));

    $order300 = new Order();
    $order300->id = 300;
    $order300->id_customer = 10;
    $order300->secure_key = 'guest_secret_300';
    FinvoTestState::$orders[300] = $order300;

    $ajaxCtrl = new AdminFinvoAjaxController();
    FinvoTestState::$get = array('token' => 'valid_admin_ajax_csrf_token', 'id_order' => '300');
    $unauth = $ajaxCtrl->handleAction('issueInvoice');
    assertSame(403, $unauth['status'], 'Admin AJAX rejects missing employee');

    $emp = new Employee();
    $emp->id = 1;
    $emp->loggedBack = true;
    FinvoTestState::$employee = $emp;
    $ajaxCtrl = new AdminFinvoAjaxController();

    FinvoTestState::$employeeAccessEdit = false;
    $noPerm = $ajaxCtrl->handleAction('issueInvoice');
    assertSame(403, $noPerm['status'], 'Admin AJAX rejects missing edit capability');
    FinvoTestState::$employeeAccessEdit = true;

    FinvoTestState::$get = array('token' => 'wrong_csrf_token', 'id_order' => '300');
    $badCsrf = $ajaxCtrl->handleAction('issueInvoice');
    assertSame(403, $badCsrf['status'], 'Admin AJAX rejects invalid CSRF token');

    FinvoTestState::$get = array('token' => 'valid_admin_ajax_csrf_token', 'id_order' => '300', 'invoice_id' => 'inv_301');
    $idorAdmin = $ajaxCtrl->handleAction('downloadPdf');
    assertSame(403, $idorAdmin['status'], 'Admin PDF download blocks cross-order invoice ID');

    FinvoTestState::$get = array('token' => 'valid_admin_ajax_csrf_token');
    $pingRes = $ajaxCtrl->handleAction('testConnection', null, function (): FinvoPsApiClient {
        return new FinvoPsApiClient('https://api.finvo.pl', 'secret_admin_key_123', '', function (): array {
            return array(
                'status' => 200,
                'headers' => array(),
                'body' => json_encode(array('company' => array('id' => 'c1', 'name' => 'Finvo Demo'), 'templates' => array(), 'bankAccounts' => array())),
                'error' => null,
            );
        });
    });
    assertTrue(!empty($pingRes['ok']), 'Admin testConnection succeeds with valid employee and CSRF token');

    $pdfClient = new FinvoPsApiClient('https://api.finvo.pl', 'secret_admin_key_123', '', function (): array {
        return array(
            'status' => 200,
            'headers' => array('content-type' => 'application/pdf'),
            'body' => '%PDF-1.7 valid',
            'error' => null,
        );
    });

    $frontCtrl = new FinvoPdfModuleFrontController();
    FinvoTestState::$get = array('id_order' => '300', 'invoice_id' => 'inv_300');
    $anon = $frontCtrl->handleRequest($pdfClient);
    assertSame(403, $anon['status'], 'Front PDF denies anonymous access without secure_key');

    $otherCust = new Customer();
    $otherCust->id = 99;
    $otherCust->logged = true;
    FinvoTestState::$customer = $otherCust;
    $frontCtrl = new FinvoPdfModuleFrontController();
    $otherUser = $frontCtrl->handleRequest($pdfClient);
    assertSame(403, $otherUser['status'], 'Front PDF denies logged-in user who does not own order');

    FinvoTestState::$customer = null;
    $frontCtrl = new FinvoPdfModuleFrontController();
    FinvoTestState::$get = array('id_order' => '300', 'invoice_id' => 'inv_301', 'secure_key' => 'guest_secret_300');
    $idorGuest = $frontCtrl->handleRequest($pdfClient);
    assertSame(403, $idorGuest['status'], 'Front PDF blocks IDOR invoice_id belonging to another order');

    FinvoTestState::$get = array('id_order' => '300', 'invoice_id' => 'inv_300', 'secure_key' => 'guest_secret_300');
    $okGuest = $frontCtrl->handleRequest($pdfClient);
    assertTrue(!empty($okGuest['ok']), 'Front PDF allows guest with valid secure_key and owned invoice_id');
    assertSame('%PDF-1.7 valid', $okGuest['body'] ?? '', 'Front PDF returns PDF bytes');

    $ownerCust = new Customer();
    $ownerCust->id = 10;
    $ownerCust->logged = true;
    FinvoTestState::$customer = $ownerCust;
    $frontCtrl = new FinvoPdfModuleFrontController();
    FinvoTestState::$get = array('id_order' => '300', 'invoice_id' => 'inv_300');
    $okLogged = $frontCtrl->handleRequest($pdfClient);
    assertTrue(!empty($okLogged['ok']), 'Front PDF allows logged-in order owner');
}

function runStaticHygieneTests(string $moduleRoot): void
{
    $htaccessPath = $moduleRoot . DIRECTORY_SEPARATOR . '.htaccess';
    assertTrue(file_exists($htaccessPath), 'Root .htaccess file exists');
    $htaccessContent = file_exists($htaccessPath) ? (string) file_get_contents($htaccessPath) : '';
    assertTrue(str_contains($htaccessContent, 'Options -Indexes'), 'Root .htaccess disables directory listing');

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleRoot, RecursiveDirectoryIterator::SKIP_DOTS));
    $emDash = "\xe2\x80\x94";
    $enDash = "\xe2\x80\x93";

    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $path = $file->getPathname();
        $rel = str_replace('\\', '/', substr($path, strlen($moduleRoot) + 1));
        if (str_starts_with($rel, 'dist/') || str_ends_with($rel, '.png') || str_ends_with($rel, '.zip')) {
            continue;
        }

        $content = (string) file_get_contents($path);
        assertTrue(!str_contains($content, $emDash), 'Zero em dashes in ' . $rel);
        assertTrue(!str_contains($content, $enDash), 'Zero en dashes in ' . $rel);

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ('php' === $ext) {
            $tokens = token_get_all($content);
            $comments = [];
            foreach ($tokens as $tok) {
                if (is_array($tok) && in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $comments[] = $tok;
                }
            }
            if ('tests/run-tests.php' === $rel) {
                assertTrue(0 === count($comments), 'Zero PHP comments in ' . $rel);
            } else {
                assertTrue(1 === count($comments), 'Exactly 1 license header docblock in ' . $rel);
                if (1 === count($comments)) {
                    assertTrue(
                        $comments[0][2] <= 3 && str_contains($comments[0][1], 'NOTICE OF LICENSE'),
                        'Valid top-of-file license header in ' . $rel
                    );
                }
            }

            if ('tests/run-tests.php' !== $rel && 'index.php' !== basename($rel)) {
                assertTrue(str_contains($content, "if (!defined('_PS_VERSION_'))"), 'PS_VERSION guard present in ' . $rel);
                assertTrue(1 !== preg_match('~\barray\s*\(~', $content), 'Short array syntax used in ' . $rel);
            }
        } elseif (in_array($ext, ['js', 'css', 'tpl'], true)) {
            assertTrue(
                str_starts_with($content, "/**\n * Copyright since 2026 Finvo") || str_starts_with($content, "{*\n * Copyright since 2026 Finvo"),
                'Valid license header present in ' . $rel
            );
            $withoutHeader = preg_replace('~^(?:/\*\*.*?\*/|\{\*.*?\*\})\s*~s', '', $content, 1);
            assertTrue(!str_contains($withoutHeader, '/*'), 'Zero extra block comments in ' . $rel);
            assertTrue(!str_contains($withoutHeader, '{*'), 'Zero extra Smarty comments in ' . $rel);
            $withoutUrls = str_replace(['https://', 'http://'], '', $withoutHeader);
            assertTrue(!str_contains($withoutUrls, '//'), 'Zero extra line comments in ' . $rel);
        } elseif ('mjs' === $ext) {
            assertTrue(!str_contains($content, '/*'), 'Zero block comments in ' . $rel);
            $withoutUrls = str_replace(['https://', 'http://'], '', $content);
            assertTrue(!str_contains($withoutUrls, '//'), 'Zero line comments in ' . $rel);
        }
    }
}

runNipValidatorTests();
runSettingsTests();
runApiClientTests();
runRepositoryAndMapperTests();
runInvoiceServiceTests();
runControllerSecurityTests();
runStaticHygieneTests($moduleRoot);

echo sprintf("Tests passed: %d, failed: %d\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
