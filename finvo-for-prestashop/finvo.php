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
        $this->ps_versions_compliancy = [
            'min' => '1.7.8.0',
            'max' => '9.99.99',
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Finvo - Invoicing & KSeF');
        $this->description = $this->l('Automated VAT invoices, Proforma invoices, receipts, credit notes, and Polish KSeF e-invoicing integration for PrestaShop powered by Finvo.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall the Finvo module?');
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
                $output .= $this->displayError($this->l('Invalid form security token.'));
            } else {
                $result = FinvoPsSettings::updateFromPost();
                if ($result['ok']) {
                    $output .= $this->displayConfirmation($this->l('Finvo module settings have been saved.'));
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

        $this->context->smarty->assign([
            'finvo_order_id' => $orderId,
            'finvo_configured' => FinvoPsSettings::isConfigured(),
            'finvo_default_kind' => FinvoPsSettings::get(FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND, 'VAT'),
            'finvo_doc' => $doc,
            'finvo_corrections' => is_array($doc['corrections'] ?? null) ? $doc['corrections'] : [],
            'finvo_ajax_url' => $ajaxUrl,
            'finvo_ajax_token' => $ajaxToken,
            'finvo_pdf_url' => $pdfDownloadUrl,
            'finvo_settings_url' => $this->context->link->getAdminLink('AdminModules', true) . '&configure=' . $this->name,
        ]);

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

        $documents = [];
        $secureKey = (string) ($order->secure_key ?? '');

        if (!empty($doc['invoice_id'])) {
            $documents[] = [
                'label' => 'Invoice ' . (!empty($doc['invoice_number']) ? (string) $doc['invoice_number'] : (string) $doc['invoice_id']),
                'kind' => (string) ($doc['invoice_kind'] ?? 'VAT'),
                'url' => $this->buildFrontPdfUrl($orderId, (string) $doc['invoice_id'], $secureKey),
            ];
        }

        if (!empty($doc['proforma_id'])) {
            $documents[] = [
                'label' => 'Proforma ' . (!empty($doc['proforma_number']) ? (string) $doc['proforma_number'] : (string) $doc['proforma_id']),
                'kind' => 'PROFORMA',
                'url' => $this->buildFrontPdfUrl($orderId, (string) $doc['proforma_id'], $secureKey),
            ];
        }

        foreach ($doc['corrections'] ?? [] as $corr) {
            $corrId = trim((string) ($corr['correctionId'] ?? ($corr['id'] ?? '')));
            if ('' === $corrId) {
                continue;
            }
            $corrNum = trim((string) ($corr['number'] ?? ''));
            $documents[] = [
                'label' => 'Correction ' . ('' !== $corrNum ? $corrNum : $corrId),
                'kind' => 'CORRECTION',
                'url' => $this->buildFrontPdfUrl($orderId, $corrId, $secureKey),
            ];
        }

        if (0 === count($documents)) {
            return '';
        }

        $this->context->smarty->assign([
            'finvo_documents' => $documents,
            'finvo_ksef_number' => (string) ($doc['ksef_number'] ?? ''),
        ]);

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

        $this->context->smarty->assign([
            'finvo_configured' => FinvoPsSettings::isConfigured(),
            'finvo_company' => $dictionaries['company'],
            'finvo_synced_at' => $dictionaries['syncedAt'],
            'finvo_templates_count' => count($dictionaries['templates']),
            'finvo_bank_accounts_count' => count($dictionaries['bankAccounts']),
            'finvo_ajax_url' => $ajaxUrl,
            'finvo_ajax_token' => $ajaxToken,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure_status.tpl');
    }

    private function renderConfigForm(): string
    {
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $orderStates = OrderState::getOrderStates($defaultLang);

        $stateOptionsWithDisabled = [
            ['id_order_state' => 0, 'name' => $this->l('-- Disabled --')],
        ];
        foreach ($orderStates as $state) {
            $stateOptionsWithDisabled[] = [
                'id_order_state' => (int) $state['id_order_state'],
                'name' => $state['id_order_state'] . ' - ' . $state['name'],
            ];
        }

        $vatStateCheckboxes = [];
        foreach ($orderStates as $state) {
            $vatStateCheckboxes[] = [
                'id_order_state' => (int) $state['id_order_state'],
                'name' => $state['id_order_state'] . ' - ' . $state['name'],
            ];
        }

        $dictionaries = FinvoPsSettings::getDictionaries();
        $templateOptions = [
            ['id' => '', 'name' => $this->l('-- Default Finvo template --')],
        ];
        foreach ($dictionaries['templates'] as $tpl) {
            if (!is_array($tpl) || empty($tpl['id'])) {
                continue;
            }
            $templateOptions[] = [
                'id' => (string) $tpl['id'],
                'name' => (string) ($tpl['name'] ?? $tpl['id']),
            ];
        }

        $bankOptions = [
            ['id' => '', 'name' => $this->l('-- Default Finvo bank account --')],
        ];
        foreach ($dictionaries['bankAccounts'] as $bank) {
            if (!is_array($bank) || empty($bank['id'])) {
                continue;
            }
            $label = trim((string) ($bank['name'] ?? ''));
            $accNo = trim((string) ($bank['accountNumber'] ?? ''));
            $bankOptions[] = [
                'id' => (string) $bank['id'],
                'name' => '' !== $accNo ? ($label . ' (' . $accNo . ')') : $label,
            ];
        }

        $fieldsForm = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Finvo Module Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->l('Finvo API URL'),
                        'name' => FinvoPsSettings::KEY_API_URL,
                        'required' => true,
                        'desc' => $this->l('Default production URL: https://api.finvo.pl'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Finvo API Key (X-API-Key)'),
                        'name' => FinvoPsSettings::KEY_API_KEY,
                        'required' => true,
                        'desc' => $this->l('Generate an API key in your Finvo dashboard. Leaving the masked placeholder keeps the existing key.'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Finvo Company ID (X-Company-Id)'),
                        'name' => FinvoPsSettings::KEY_COMPANY_ID,
                        'desc' => $this->l('Optional for single-company keys, required when your account has multiple companies.'),
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Default sales document type'),
                        'name' => FinvoPsSettings::KEY_DEFAULT_DOCUMENT_KIND,
                        'options' => [
                            'query' => [
                                ['id' => 'VAT', 'name' => $this->l('VAT Invoice')],
                                ['id' => 'PROFORMA', 'name' => $this->l('Proforma Invoice')],
                                ['id' => 'RECEIPT', 'name' => $this->l('Receipt')],
                            ],
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Order state for automatic Proforma'),
                        'name' => FinvoPsSettings::KEY_PROFORMA_ORDER_STATE_ID,
                        'options' => [
                            'query' => $stateOptionsWithDisabled,
                            'id' => 'id_order_state',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'checkbox',
                        'label' => $this->l('Order states for automatic VAT invoice'),
                        'name' => FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS,
                        'values' => [
                            'query' => $vatStateCheckboxes,
                            'id' => 'id_order_state',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Order state for full refund credit note'),
                        'name' => FinvoPsSettings::KEY_REFUND_ORDER_STATE_ID,
                        'options' => [
                            'query' => $stateOptionsWithDisabled,
                            'id' => 'id_order_state',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Automatic credit note on credit slips (OrderSlip)'),
                        'name' => FinvoPsSettings::KEY_AUTO_CORRECTION_ON_SLIP,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Automatically send invoices to KSeF'),
                        'name' => FinvoPsSettings::KEY_AUTO_SEND_KSEF,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Automatically e-mail invoices to customers'),
                        'name' => FinvoPsSettings::KEY_AUTO_SEND_EMAIL,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Auto-issue only when customer VAT/NIP is provided'),
                        'name' => FinvoPsSettings::KEY_ISSUE_ONLY_IF_NIP,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Mark B2C invoices without NIP as receipt-linked (FP)'),
                        'name' => FinvoPsSettings::KEY_B2C_WITHOUT_NIP_AS_FP,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Auto-detect EU VAT OSS (WSTO_EE)'),
                        'name' => FinvoPsSettings::KEY_AUTO_DETECT_OSS,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Auto-create or update customer in Finvo CRM'),
                        'name' => FinvoPsSettings::KEY_AUTO_CREATE_CLIENT,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Match Finvo inventory products by SKU'),
                        'name' => FinvoPsSettings::KEY_AUTO_MATCH_SKU,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Deduct Finvo warehouse stock on issue'),
                        'name' => FinvoPsSettings::KEY_DEDUCT_WAREHOUSE_STOCK,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Invoice PDF template'),
                        'name' => FinvoPsSettings::KEY_TEMPLATE_ID,
                        'options' => [
                            'query' => $templateOptions,
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Bank account shown on invoice'),
                        'name' => FinvoPsSettings::KEY_BANK_ACCOUNT_ID,
                        'options' => [
                            'query' => $bankOptions,
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Allow customers to download PDF in order history'),
                        'name' => FinvoPsSettings::KEY_CUSTOMER_PDF_DOWNLOAD,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Diagnostic logging (with masked API key)'),
                        'name' => FinvoPsSettings::KEY_DEBUG_LOG,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Remove database table and settings on uninstall'),
                        'name' => FinvoPsSettings::KEY_REMOVE_DATA_ON_UNINSTALL,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save settings'),
                ],
            ],
        ];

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
        $fieldsValue = [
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
        ];

        $selectedVatStates = FinvoPsSettings::getVatOrderStateIds();
        foreach ($vatStateCheckboxes as $state) {
            $stateId = (int) $state['id_order_state'];
            $fieldsValue[FinvoPsSettings::KEY_VAT_ORDER_STATE_IDS . '_' . $stateId] = in_array($stateId, $selectedVatStates, true);
        }

        $helper->fields_value = $fieldsValue;

        return $helper->generateForm([$fieldsForm]);
    }

    private function buildFrontPdfUrl(int $orderId, string $invoiceId, string $secureKey): string
    {
        $params = [
            'id_order' => $orderId,
            'invoice_id' => $invoiceId,
        ];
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
        $tab->active = true;
        $tab->class_name = 'AdminFinvoAjax';
        $tab->id_parent = -1;
        $tab->module = $this->name;
        $tab->name = [];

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
