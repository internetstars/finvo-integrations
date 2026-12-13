<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/src/Settings.php';
require_once __DIR__ . '/src/NipValidator.php';
require_once __DIR__ . '/src/ApiClient.php';
require_once __DIR__ . '/src/Repository.php';
require_once __DIR__ . '/src/OrderMapper.php';
require_once __DIR__ . '/src/InvoiceService.php';

class Finvo extends Module
{
    public function __construct()
    {
        $this->name = 'finvo';
        $this->tab = 'billing_invoicing';
        $this->version = '1.0.0';
        $this->author = 'Finvo';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array(
            'min' => '1.7.8.0',
            'max' => '9.99.99',
        );
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Finvo - Faktury i KSeF');
        $this->description = $this->l('Automatyczne wystawianie faktur VAT, Proforma, paragonow i korekt oraz wysylka do KSeF z poziomu PrestaShop.');
        $this->confirmUninstall = $this->l('Czy na pewno chcesz odinstalowac modul Finvo?');
    }

    public function install(): bool
    {
        if (!parent::install()) {
            return false;
        }

        FinvoPsSettings::installDefaults();

        if (!FinvoPsRepository::createTable()) {
            return false;
        }

        if (!$this->installTab()) {
            return false;
        }

        return $this->registerHook('actionOrderStatusPostUpdate')
            && $this->registerHook('actionOrderSlipAdd')
            && $this->registerHook('displayAdminOrderMain')
            && $this->registerHook('displayOrderDetail')
            && $this->registerHook('actionAdminControllerSetMedia');
    }

    public function uninstall(): bool
    {
        $this->uninstallTab();

        if (FinvoPsSettings::getBool(FinvoPsSettings::KEY_REMOVE_DATA_ON_UNINSTALL, false)) {
            FinvoPsRepository::dropTable();
            FinvoPsSettings::deleteAll();
        }

        return parent::uninstall();
    }

    public function getContent(): string
    {
        $output = '';

        if (Tools::isSubmit('submitFinvoSettings')) {
            $providedToken = trim((string) Tools::getValue('token', ''));
            $expectedToken = trim((string) Tools::getAdminTokenLite('AdminModules'));

            if ('' !== $expectedToken && '' !== $providedToken && !hash_equals($expectedToken, $providedToken)) {
                $output .= $this->displayError($this->l('Nieprawidlowy token bezpieczenstwa formularza.'));
            } else {
                $result = FinvoPsSettings::updateFromPost();
                if ($result['ok']) {
                    $output .= $this->displayConfirmation($this->l('Ustawienia modulu Finvo zostaly zapisane.'));
                } else {
                    $output .= $this->displayError(implode(' ', $result['errors']));
                }
            }
        }

        $output .= $this->renderStatusBanner();
        $output .= $this->renderConfigForm();

        return $output;
    }

    public function hookActionOrderStatusPostUpdate(array $params): void
    {
        $orderId = (int) ($params['id_order'] ?? 0);
        if ($orderId <= 0 && isset($params['order']) && is_object($params['order'])) {
            $orderId = (int) ($params['order']->id ?? 0);
        }

        $newStateId = 0;
        if (isset($params['newOrderStatus']) && is_object($params['newOrderStatus'])) {
            $newStateId = (int) ($params['newOrderStatus']->id ?? 0);
        } elseif (isset($params['id_order_state'])) {
            $newStateId = (int) $params['id_order_state'];
        }

        if ($orderId <= 0 || $newStateId <= 0) {
            return;
        }

        $service = new FinvoPsInvoiceService();
        $service->handleOrderStatusChange($orderId, $newStateId);
    }

    public function hookActionOrderSlipAdd(array $params): void
    {
        $orderId = 0;
        if (isset($params['order']) && is_object($params['order'])) {
            $orderId = (int) ($params['order']->id ?? 0);
        } elseif (isset($params['id_order'])) {
            $orderId = (int) $params['id_order'];
        }

        $orderSlipId = (int) ($params['id_order_slip'] ?? 0);
        if ($orderSlipId <= 0 && isset($params['orderSlip']) && is_object($params['orderSlip'])) {
            $orderSlipId = (int) ($params['orderSlip']->id ?? 0);
        }

        if ($orderId <= 0 && $orderSlipId > 0) {
            $slip = new OrderSlip($orderSlipId);
            if (Validate::isLoadedObject($slip)) {
                $orderId = (int) $slip->id_order;
            }
        }

        if ($orderId <= 0 || $orderSlipId <= 0) {
            return;
        }

        $service = new FinvoPsInvoiceService();
        $service->handleOrderSlipAdd($orderId, $orderSlipId);
    }

    public function hookDisplayAdminOrderMain(array $params): string
    {
        $orderId = (int) ($params['id_order'] ?? 0);
        if ($orderId <= 0 && isset($params['order']) && is_object($params['order'])) {
            $orderId = (int) ($params['order']->id ?? 0);
        }
        if ($orderId <= 0) {
            return '';
        }

        $doc = FinvoPsRepository::findByOrderId($orderId);
        $ajaxToken = (string) Tools::getAdminTokenLite('AdminFinvoAjax');
        $ajaxUrl = $this->context->link->getAdminLink('AdminFinvoAjax', true);
        if (false === strpos($ajaxUrl, 'token=')) {
            $sep = false !== strpos($ajaxUrl, '?') ? '&' : '?';
            $ajaxUrl .= $sep . 'token=' . rawurlencode($ajaxToken);
        }

        $pdfDownloadUrl = $ajaxUrl . '&ajax=1&action=downloadPdf&id_order=' . $orderId;

        $this->context->smarty->assign(array(
            'finvo_order_id' => $orderId,
            'finvo_configured' => FinvoPsSettings::isConfigured(),
            'finvo_default_kind' => FinvoPsSettings::get(FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND, 'VAT'),
            'finvo_doc' => $doc,
            'finvo_corrections' => is_array($doc['corrections'] ?? null) ? $doc['corrections'] : array(),
            'finvo_ajax_url' => $ajaxUrl,
            'finvo_ajax_token' => $ajaxToken,
            'finvo_pdf_url' => $pdfDownloadUrl,
            'finvo_settings_url' => $this->context->link->getAdminLink('AdminModules', true) . '&configure=' . $this->name,
        ));

        return $this->display(__FILE__, 'views/templates/admin/order_panel.tpl');
    }

    public function hookDisplayOrderDetail(array $params): string
    {
        if (!FinvoPsSettings::getBool(FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD, true) || !FinvoPsSettings::isConfigured()) {
            return '';
        }

        $order = $params['order'] ?? null;
        if (!is_object($order) || !Validate::isLoadedObject($order)) {
            return '';
        }

        $orderId = (int) $order->id;
        $doc = FinvoPsRepository::findByOrderId($orderId);
        if (null === $doc) {
            return '';
        }

        $documents = array();
        $secureKey = (string) ($order->secure_key ?? '');

        if (!empty($doc['invoice_id'])) {
            $documents[] = array(
                'label' => 'Faktura ' . (!empty($doc['invoice_number']) ? (string) $doc['invoice_number'] : (string) $doc['invoice_id']),
                'kind' => (string) ($doc['invoice_kind'] ?? 'VAT'),
                'url' => $this->buildFrontPdfUrl($orderId, (string) $doc['invoice_id'], $secureKey),
            );
        }

        if (!empty($doc['proforma_id'])) {
            $documents[] = array(
                'label' => 'Proforma ' . (!empty($doc['proforma_number']) ? (string) $doc['proforma_number'] : (string) $doc['proforma_id']),
                'kind' => 'PROFORMA',
                'url' => $this->buildFrontPdfUrl($orderId, (string) $doc['proforma_id'], $secureKey),
            );
        }

        foreach ($doc['corrections'] ?? array() as $corr) {
            $corrId = trim((string) ($corr['correctionId'] ?? ($corr['id'] ?? '')));
            if ('' === $corrId) {
                continue;
            }
            $corrNum = trim((string) ($corr['number'] ?? ''));
            $documents[] = array(
                'label' => 'Korekta ' . ('' !== $corrNum ? $corrNum : $corrId),
                'kind' => 'CORRECTION',
                'url' => $this->buildFrontPdfUrl($orderId, $corrId, $secureKey),
            );
        }

        if (0 === count($documents)) {
            return '';
        }

        $this->context->smarty->assign(array(
            'finvo_documents' => $documents,
            'finvo_ksef_number' => (string) ($doc['ksef_number'] ?? ''),
        ));

        return $this->display(__FILE__, 'views/templates/hook/order_detail.tpl');
    }

    public function hookActionAdminControllerSetMedia(array $params): void
    {
        $controller = Tools::getValue('controller', '');
        $configure = Tools::getValue('configure', '');
        $isOrders = 'AdminOrders' === $controller;
        $isModuleConfig = 'AdminModules' === $controller && $this->name === $configure;

        if (!$isOrders && !$isModuleConfig) {
            return;
        }

        $this->context->controller->addCSS($this->_path . 'views/css/finvo-admin.css');
        $this->context->controller->addJS($this->_path . 'views/js/finvo-admin.js');
    }

    private function renderStatusBanner(): string
    {
        $dictionaries = FinvoPsSettings::getDictionaries();
        $ajaxToken = (string) Tools::getAdminTokenLite('AdminFinvoAjax');
        $ajaxUrl = $this->context->link->getAdminLink('AdminFinvoAjax', true);
        if (false === strpos($ajaxUrl, 'token=')) {
            $sep = false !== strpos($ajaxUrl, '?') ? '&' : '?';
            $ajaxUrl .= $sep . 'token=' . rawurlencode($ajaxToken);
        }

        $this->context->smarty->assign(array(
            'finvo_configured' => FinvoPsSettings::isConfigured(),
            'finvo_company' => $dictionaries['company'],
            'finvo_synced_at' => $dictionaries['syncedAt'],
            'finvo_templates_count' => count($dictionaries['templates']),
            'finvo_bank_accounts_count' => count($dictionaries['bankAccounts']),
            'finvo_ajax_url' => $ajaxUrl,
            'finvo_ajax_token' => $ajaxToken,
        ));

        return $this->display(__FILE__, 'views/templates/admin/configure_status.tpl');
    }

    private function renderConfigForm(): string
    {
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $orderStates = OrderState::getOrderStates($defaultLang);

        $stateOptionsWithDisabled = array(
            array('id_order_state' => 0, 'name' => $this->l('-- Wylaczone --')),
        );
        foreach ($orderStates as $state) {
            $stateOptionsWithDisabled[] = array(
                'id_order_state' => (int) $state['id_order_state'],
                'name' => $state['id_order_state'] . ' - ' . $state['name'],
            );
        }

        $vatStateCheckboxes = array();
        foreach ($orderStates as $state) {
            $vatStateCheckboxes[] = array(
                'id_order_state' => (int) $state['id_order_state'],
                'name' => $state['id_order_state'] . ' - ' . $state['name'],
            );
        }

        $dictionaries = FinvoPsSettings::getDictionaries();
        $templateOptions = array(
            array('id' => '', 'name' => $this->l('-- Domyslny szablon Finvo --')),
        );
        foreach ($dictionaries['templates'] as $tpl) {
            if (!is_array($tpl) || empty($tpl['id'])) {
                continue;
            }
            $templateOptions[] = array(
                'id' => (string) $tpl['id'],
                'name' => (string) ($tpl['name'] ?? $tpl['id']),
            );
        }

        $bankOptions = array(
            array('id' => '', 'name' => $this->l('-- Domyslny rachunek bankowy Finvo --')),
        );
        foreach ($dictionaries['bankAccounts'] as $bank) {
            if (!is_array($bank) || empty($bank['id'])) {
                continue;
            }
            $label = trim((string) ($bank['name'] ?? ''));
            $accNo = trim((string) ($bank['accountNumber'] ?? ''));
            $bankOptions[] = array(
                'id' => (string) $bank['id'],
                'name' => '' !== $accNo ? ($label . ' (' . $accNo . ')') : $label,
            );
        }

        $fieldsForm = array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('Konfiguracja modulu Finvo'),
                    'icon' => 'icon-cogs',
                ),
                'input' => array(
                    array(
                        'type' => 'text',
                        'label' => $this->l('Adres API Finvo'),
                        'name' => FinvoPsSettings::KEY_API_URL,
                        'required' => true,
                        'desc' => $this->l('Domyslny adres produkcyjny: https://api.finvo.pl'),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Klucz API Finvo (X-API-Key)'),
                        'name' => FinvoPsSettings::KEY_API_KEY,
                        'required' => true,
                        'desc' => $this->l('Wygeneruj klucz API w panelu Finvo. Pozostawienie zamaskowanej wartosci zachowuje obecny klucz.'),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('ID firmy w Finvo (X-Company-Id)'),
                        'name' => FinvoPsSettings::KEY_COMPANY_ID,
                        'desc' => $this->l('Opcjonalne dla kluczy przypisanych do jednej firmy, wymagane przy wielu firmach na koncie.'),
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Domyslny typ dokumentu sprzedazy'),
                        'name' => FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND,
                        'options' => array(
                            'query' => array(
                                array('id' => 'VAT', 'name' => $this->l('Faktura VAT')),
                                array('id' => 'PROFORMA', 'name' => $this->l('Faktura Proforma')),
                                array('id' => 'RECEIPT', 'name' => $this->l('Paragon / Rachunek')),
                            ),
                            'id' => 'id',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Status dla automatycznej Proformy'),
                        'name' => FinvoPsSettings::KEY_PROFORMA_ORDER_STATE_ID,
                        'options' => array(
                            'query' => $stateOptionsWithDisabled,
                            'id' => 'id_order_state',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'checkbox',
                        'label' => $this->l('Statusy dla automatycznej faktury VAT'),
                        'name' => FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS,
                        'values' => array(
                            'query' => $vatStateCheckboxes,
                            'id' => 'id_order_state',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Status dla pelnej korekty zwrotu'),
                        'name' => FinvoPsSettings::KEY_REFUND_ORDER_STATE_ID,
                        'options' => array(
                            'query' => $stateOptionsWithDisabled,
                            'id' => 'id_order_state',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Automatyczna korekta przy dokumentach zwrotu (OrderSlip)'),
                        'name' => FinvoPsSettings::KEY_AUTO_CORRECTION_ON_SLIP,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Automatyczna wysylka faktury do KSeF'),
                        'name' => FinvoPsSettings::KEY_AUTO_SEND_KSEF,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Automatyczna wysylka faktury e-mailem do klienta'),
                        'name' => FinvoPsSettings::KEY_AUTO_SEND_EMAIL,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Wystawiaj automatycznie tylko gdy podano NIP'),
                        'name' => FinvoPsSettings::KEY_ISSUE_ONLY_IF_NIP,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Oznaczaj sprzedaz B2C bez NIP jako Faktura do Paragonu (FP)'),
                        'name' => FinvoPsSettings::KEY_B2C_WITHOUT_NIP_AS_FP,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Automatycznie wykrywaj procedure VAT OSS (WSTO_EE)'),
                        'name' => FinvoPsSettings::KEY_AUTO_DETECT_OSS,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Automatycznie tworz / aktualizuj kontrahenta w Finvo'),
                        'name' => FinvoPsSettings::KEY_AUTO_CREATE_CLIENT,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Dopasowuj produkty z magazynu Finvo po SKU'),
                        'name' => FinvoPsSettings::KEY_AUTO_MATCH_SKU,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Pomniejszaj stany magazynowe Finvo (WZ)'),
                        'name' => FinvoPsSettings::KEY_DEDUCT_WAREHOUSE_STOCK,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Szablon PDF faktury'),
                        'name' => FinvoPsSettings::KEY_TEMPLATE_ID,
                        'options' => array(
                            'query' => $templateOptions,
                            'id' => 'id',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Rachunek bankowy na fakturze'),
                        'name' => FinvoPsSettings::KEY_BANK_ACCOUNT_ID,
                        'options' => array(
                            'query' => $bankOptions,
                            'id' => 'id',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Pobieranie PDF przez klienta w historii zamowien'),
                        'name' => FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Logowanie diagnostyczne (z maskowaniem klucza API)'),
                        'name' => FinvoPsSettings::KEY_DEBUG_LOG,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Usun tabele i konfiguracje przy odinstalowaniu'),
                        'name' => FinvoPsSettings::KEY_REMOVE_DATA_ON_UNINSTALL,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Tak')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Nie')),
                        ),
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Zapisz ustawienia'),
                ),
            ),
        );

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = $defaultLang;
        $helper->allow_employee_form_lang = $defaultLang;
        $helper->title = $this->displayName;
        $helper->show_toolbar = true;
        $helper->toolbar_scroll = true;
        $helper->submit_action = 'submitFinvoSettings';

        $rawApiKey = FinvoPsSettings::get(FinvoPsSettings::KEY_API_KEY, '');
        $fieldsValue = array(
            FinvoPsSettings::KEY_API_URL => FinvoPsSettings::get(FinvoPsSettings::KEY_API_URL, FinvoPsSettings::DEFAULT_API_URL),
            FinvoPsSettings::KEY_API_KEY => FinvoPsSettings::maskApiKey($rawApiKey),
            FinvoPsSettings::KEY_COMPANY_ID => FinvoPsSettings::get(FinvoPsSettings::KEY_COMPANY_ID, ''),
            FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND => FinvoPsSettings::get(FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND, 'VAT'),
            FinvoPsSettings::KEY_PROFORMA_ORDER_STATE_ID => FinvoPsSettings::getInt(FinvoPsSettings::KEY_PROFORMA_ORDER_STATE_ID, 0),
            FinvoPsSettings::KEY_REFUND_ORDER_STATE_ID => FinvoPsSettings::getInt(FinvoPsSettings::KEY_REFUND_ORDER_STATE_ID, 0),
            FinvoPsSettings::KEY_AUTO_CORRECTION_ON_SLIP => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_CORRECTION_ON_SLIP, true) ? 1 : 0,
            FinvoPsSettings::KEY_AUTO_SEND_KSEF => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_SEND_KSEF, false) ? 1 : 0,
            FinvoPsSettings::KEY_AUTO_SEND_EMAIL => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_SEND_EMAIL, false) ? 1 : 0,
            FinvoPsSettings::KEY_ISSUE_ONLY_IF_NIP => FinvoPsSettings::getBool(FinvoPsSettings::KEY_ISSUE_ONLY_IF_NIP, false) ? 1 : 0,
            FinvoPsSettings::KEY_B2C_WITHOUT_NIP_AS_FP => FinvoPsSettings::getBool(FinvoPsSettings::KEY_B2C_WITHOUT_NIP_AS_FP, true) ? 1 : 0,
            FinvoPsSettings::KEY_AUTO_DETECT_OSS => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_DETECT_OSS, true) ? 1 : 0,
            FinvoPsSettings::KEY_AUTO_CREATE_CLIENT => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_CREATE_CLIENT, true) ? 1 : 0,
            FinvoPsSettings::KEY_AUTO_MATCH_SKU => FinvoPsSettings::getBool(FinvoPsSettings::KEY_AUTO_MATCH_SKU, true) ? 1 : 0,
            FinvoPsSettings::KEY_DEDUCT_WAREHOUSE_STOCK => FinvoPsSettings::getBool(FinvoPsSettings::KEY_DEDUCT_WAREHOUSE_STOCK, false) ? 1 : 0,
            FinvoPsSettings::KEY_TEMPLATE_ID => FinvoPsSettings::get(FinvoPsSettings::KEY_TEMPLATE_ID, ''),
            FinvoPsSettings::KEY_BANK_ACCOUNT_ID => FinvoPsSettings::get(FinvoPsSettings::KEY_BANK_ACCOUNT_ID, ''),
            FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD => FinvoPsSettings::getBool(FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD, true) ? 1 : 0,
            FinvoPsSettings::KEY_DEBUG_LOG => FinvoPsSettings::getBool(FinvoPsSettings::KEY_DEBUG_LOG, false) ? 1 : 0,
            FinvoPsSettings::KEY_REMOVE_DATA_ON_UNINSTALL => FinvoPsSettings::getBool(FinvoPsSettings::KEY_REMOVE_DATA_ON_UNINSTALL, false) ? 1 : 0,
        );

        $selectedVatStates = FinvoPsSettings::getVatOrderStateIds();
        foreach ($vatStateCheckboxes as $state) {
            $stateId = (int) $state['id_order_state'];
            $fieldsValue[FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS . '_' . $stateId] = in_array($stateId, $selectedVatStates, true);
        }

        $helper->fields_value = $fieldsValue;

        return $helper->generateForm(array($fieldsForm));
    }

    private function buildFrontPdfUrl(int $orderId, string $invoiceId, string $secureKey): string
    {
        $params = array(
            'id_order' => $orderId,
            'invoice_id' => $invoiceId,
        );
        if ('' !== trim($secureKey)) {
            $params['secure_key'] = $secureKey;
        }

        return $this->context->link->getModuleLink($this->name, 'pdf', $params, true);
    }

    private function installTab(): bool
    {
        $existingId = (int) Tab::getIdFromClassName('AdminFinvoAjax');
        if ($existingId > 0) {
            return true;
        }

        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminFinvoAjax';
        $tab->id_parent = -1;
        $tab->module = $this->name;
        $tab->name = array();

        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Finvo AJAX';
        }

        return (bool) $tab->add();
    }

    private function uninstallTab(): bool
    {
        $tabId = (int) Tab::getIdFromClassName('AdminFinvoAjax');
        if ($tabId <= 0) {
            return true;
        }

        $tab = new Tab($tabId);

        return (bool) $tab->delete();
    }
}
