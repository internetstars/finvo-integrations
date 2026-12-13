#!/usr/bin/env node

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const APP_ROOT = path.resolve(__dirname, '..');

let passed = 0;
let failed = 0;
const failures = [];

function assert(condition, testName, details = '') {
  if (condition) {
    passed++;
    console.log(`  [PASS] ${testName}`);
  } else {
    failed++;
    const msg = details ? `${testName} - ${details}` : testName;
    failures.push(msg);
    console.error(`  [FAIL] ${msg}`);
  }
}

function collectFiles(dir, result = []) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      if (entry.name !== 'node_modules' && entry.name !== 'test') {
        collectFiles(fullPath, result);
      }
    } else if (entry.name.endsWith('.json') || entry.name.endsWith('.imljson')) {
      result.push(fullPath);
    }
  }
  return result;
}

function hasField(interfaceArr, name) {
  return Array.isArray(interfaceArr) && interfaceArr.some((f) => f.name === name);
}

function findParam(paramsArr, name) {
  return Array.isArray(paramsArr) ? paramsArr.find((p) => p.name === name) : undefined;
}

console.log('==============================================================');
console.log(' Make.com Finvo Verified App Validator (IMLJSON / Apps SDK)');
console.log('==============================================================\n');

console.log('1. Validating JSON / IMLJSON syntax across all files...');
const allFiles = collectFiles(APP_ROOT);
assert(allFiles.length >= 28, `Found ${allFiles.length} JSON/IMLJSON files (expected >= 28 including blueprints)`);

const parsedByRelPath = new Map();
const rawByRelPath = new Map();
for (const filePath of allFiles) {
  const rel = path.relative(APP_ROOT, filePath).replace(/\\/g, '/');
  try {
    const raw = fs.readFileSync(filePath, 'utf8');
    rawByRelPath.set(rel, raw);
    const data = JSON.parse(raw);
    parsedByRelPath.set(rel, data);
    assert(true, `Valid syntax: ${rel}`);
  } catch (err) {
    assert(false, `Valid syntax: ${rel}`, err.message);
  }
}

console.log('\n1b. Enforcing Make Apps SDK v2 compliance rules...');
for (const [rel, raw] of rawByRelPath.entries()) {
  if (rel.endsWith('.imljson')) {
    assert(
      !/\bomit\b/.test(raw),
      `SDK v2: zero standalone "omit" keyword in ${rel}`
    );
  }
  if (rel.startsWith('modules/')) {
    const modData = parsedByRelPath.get(rel);
    assert(
      !('mappableParameters' in (modData || {})) && !/"mappableParameters"/.test(raw),
      `SDK v2: zero "mappableParameters" key in ${rel}`
    );
    if (rel.startsWith('modules/actions/') || rel.startsWith('modules/searches/')) {
      assert(
        Array.isArray(modData?.expect),
        `SDK v2: ${rel} uses "expect" array`
      );
    }
  }
}

console.log('\n2. Validating app.json manifest & component references...');
const appJson = parsedByRelPath.get('app.json');
assert(Boolean(appJson), 'app.json exists and is parsed');
if (appJson) {
  assert(appJson.name === 'finvo', 'app.json name === "finvo"');
  assert(
    appJson.label === 'Finvo - Faktury, KSeF i Księgowość',
    'app.json label matches "Finvo - Faktury, KSeF i Księgowość"'
  );
  assert(appJson.version === '1.0.0', 'app.json version === "1.0.0"');
  assert(appJson.theme === '#2563eb', 'app.json theme === "#2563eb"');
  assert(
    Array.isArray(appJson.countries) && appJson.countries.includes('pl'),
    'app.json countries includes "pl"'
  );
  assert(Array.isArray(appJson.connections) && appJson.connections.length === 1, '1 connection registered');
  assert(Array.isArray(appJson.webhooks) && appJson.webhooks.length === 1, '1 webhook registered');
  assert(Array.isArray(appJson.rpcs) && appJson.rpcs.length === 5, '5 RPCs registered');
  assert(Array.isArray(appJson.modules) && appJson.modules.length === 17, '17 modules registered (4 triggers + 10 actions + 3 searches)');

  for (const conn of appJson.connections || []) {
    assert(parsedByRelPath.has(conn.path), `Connection path exists: ${conn.path}`);
  }
  for (const wh of appJson.webhooks || []) {
    assert(parsedByRelPath.has(wh.path), `Webhook path exists: ${wh.path}`);
  }
  for (const rpc of appJson.rpcs || []) {
    assert(parsedByRelPath.has(rpc.path), `RPC path exists: ${rpc.path}`);
  }
  for (const mod of appJson.modules || []) {
    const modData = parsedByRelPath.get(mod.path);
    assert(Boolean(modData), `Module path exists: ${mod.path}`);
    if (modData) {
      assert(modData.name === mod.name, `Module name matches manifest: ${mod.name}`);
      assert(modData.type === mod.type, `Module type matches manifest (${mod.type}): ${mod.name}`);
    }
  }
}

console.log('\n3. Validating base.imljson security (sanitize) & error handling...');
const baseIml = parsedByRelPath.get('base.imljson');
assert(Boolean(baseIml), 'base.imljson exists');
if (baseIml) {
  assert(
    typeof baseIml.baseUrl === 'string' &&
      baseIml.baseUrl.includes('connection.baseUrl') &&
      baseIml.baseUrl.includes('https://api.finvo.pl') &&
      baseIml.baseUrl.includes('/api/v1') &&
      baseIml.baseUrl.includes('replace('),
    'base.imljson baseUrl normalizes trailing /api/v1 with https://api.finvo.pl/api/v1 fallback'
  );
  assert(
    baseIml.headers?.['X-API-Key'] === '{{connection.apiKey}}',
    'base.imljson injects X-API-Key header'
  );
  assert(
    baseIml.headers?.['x-company-id'] === '{{ifempty(connection.companyId, undefined)}}',
    'base.imljson injects optional x-company-id header using undefined'
  );
  assert(
    baseIml.headers?.['User-Agent'] === 'FinvoMakeApp/1.0',
    'base.imljson sets User-Agent: FinvoMakeApp/1.0'
  );
  const sanitize = baseIml.log?.sanitize || [];
  assert(
    sanitize.includes('request.headers.X-API-Key') &&
      sanitize.includes('request.headers.Authorization') &&
      sanitize.includes('request.body.secret'),
    'base.imljson log.sanitize masks X-API-Key, Authorization, and request.body.secret'
  );
  assert(
    baseIml.response?.error?.['429']?.type === 'RateLimitError',
    'base.imljson maps HTTP 429 to RateLimitError'
  );
  assert(
    baseIml.response?.error?.['500']?.type === 'ConnectionError' &&
      baseIml.response?.error?.['502']?.type === 'ConnectionError' &&
      baseIml.response?.error?.['503']?.type === 'ConnectionError' &&
      baseIml.response?.error?.['504']?.type === 'ConnectionError',
    'base.imljson maps HTTP 500/502/503/504 to ConnectionError'
  );
  assert(
    baseIml.response?.error?.['401']?.type === 'InvalidAccessTokenError',
    'base.imljson maps HTTP 401 to InvalidAccessTokenError'
  );
}

console.log('\n4. Validating Connection, REST Hook & RPC endpoints...');
const connIml = parsedByRelPath.get('connections/finvo-api-key.imljson');
assert(
  connIml?.communication?.url?.endsWith('/integrations/ping'),
  'Connection tests against GET /integrations/ping'
);
assert(
  Boolean(connIml?.communication?.response?.valid),
  'Connection defines response.valid'
);
assert(
  connIml?.communication?.response?.uid === '{{body.company.id}}',
  'Connection extracts uid from {{body.company.id}}'
);
assert(
  connIml?.communication?.response?.metadata &&
    typeof connIml.communication.response.metadata === 'object' &&
    ['text', 'email'].includes(connIml.communication.response.metadata.type) &&
    typeof connIml.communication.response.metadata.value === 'string' &&
    connIml.communication.response.metadata.value.includes('{{body.company.name}}') &&
    connIml.communication.response.metadata.value.includes('{{body.company.taxNo}}'),
  'Connection response.metadata has type + value identifying "{{body.company.name}} (NIP: {{body.company.taxNo}})"'
);
assert(
  connIml?.communication?.response?.info === undefined,
  'Connection does NOT have legacy response.info'
);
assert(
  findParam(connIml?.parameters, 'apiKey')?.help?.includes('api_'),
  'Connection apiKey help references actual Finvo "api_..." token prefix'
);

const webhookIml = parsedByRelPath.get('webhooks/finvo-webhook.imljson');
assert(webhookIml?.type === 'web', 'Webhook is of type "web" (REST Hook)');
assert(
  webhookIml?.attach?.url === '/webhooks' && webhookIml?.attach?.method === 'POST',
  'Webhook attach calls POST /webhooks'
);
assert(
  webhookIml?.attach?.response?.data?.externalHookId === '{{ifempty(body.data.id, body.id)}}',
  'Webhook attach stores externalHookId'
);
assert(
  Boolean(webhookIml?.attach?.response?.data?.secret),
  'Webhook attach stores secret in attach.response.data'
);
const webhookRaw = rawByRelPath.get('webhooks/finvo-webhook.imljson') || '';
assert(
  webhookRaw.includes('sha256') && webhookRaw.includes('rawBody'),
  'Webhook contains HMAC verification (sha256 + rawBody)'
);
assert(
  webhookIml?.detach?.url === '/webhooks/{{webhook.externalHookId}}' &&
    webhookIml?.detach?.method === 'DELETE',
  'Webhook detach calls DELETE /webhooks/{{webhook.externalHookId}}'
);
assert(
  Array.isArray(webhookIml?.log?.sanitize) &&
    webhookIml.log.sanitize.includes('request.body.secret'),
  'Webhook log.sanitize masks secret'
);

const rpcPingFiles = [
  'rpcs/rpcListTemplates.imljson',
  'rpcs/rpcListNumberingPatterns.imljson',
  'rpcs/rpcListWarehouses.imljson',
  'rpcs/rpcListBankAccounts.imljson',
];
for (const rpcFile of rpcPingFiles) {
  const rpc = parsedByRelPath.get(rpcFile);
  assert(rpc?.url === '/integrations/ping', `${rpcFile} queries /integrations/ping`);
}
const rpcEvents = parsedByRelPath.get('rpcs/rpcListSupportedEvents.imljson');
assert(
  rpcEvents?.url === '/webhooks/events/supported',
  'rpcListSupportedEvents.imljson queries /webhooks/events/supported'
);

console.log('\n5. Validating 1:1 Action, Trigger & Search contracts against NestJS backend...');

const orderInvoiceMod = parsedByRelPath.get('modules/actions/createEcommerceOrderInvoice.imljson');
assert(
  orderInvoiceMod?.communication?.url === '/integrations/orders/invoice' &&
    orderInvoiceMod?.communication?.method === 'POST',
  'createEcommerceOrderInvoice calls POST /integrations/orders/invoice'
);
const orderInvoiceSources = findParam(orderInvoiceMod?.expect, 'externalSource')?.options || [];
assert(
  orderInvoiceSources.some((opt) => opt.value === 'magento'),
  'createEcommerceOrderInvoice externalSource supports "magento"'
);
const orderOptionsSpec = findParam(orderInvoiceMod?.expect, 'options')?.spec || [];
const orderOptionNames = new Set(orderOptionsSpec.map((f) => f.name));
assert(
  orderOptionNames.has('autoCreateClient') &&
    orderOptionNames.has('autoMatchProductsBySku') &&
    orderOptionNames.has('b2cWithoutNipAsFp') &&
    orderOptionNames.has('deductWarehouseStock') &&
    orderOptionNames.has('templateId') &&
    orderOptionNames.has('bankAccountId') &&
    !orderOptionNames.has('syncClient') &&
    !orderOptionNames.has('deductStock') &&
    !orderOptionNames.has('numberingPatternId') &&
    !orderOptionNames.has('warehouseId'),
  'createEcommerceOrderInvoice options match EcommerceInvoiceOptionsDto 1:1'
);
assert(
  hasField(orderInvoiceMod?.interface, 'id') &&
    hasField(orderInvoiceMod?.interface, 'number') &&
    hasField(orderInvoiceMod?.interface, 'priceNet') &&
    hasField(orderInvoiceMod?.interface, 'priceTax') &&
    hasField(orderInvoiceMod?.interface, 'priceGross') &&
    hasField(orderInvoiceMod?.interface, 'downloadPdfUrl') &&
    hasField(orderInvoiceMod?.interface, 'publicPdfUrl') &&
    !hasField(orderInvoiceMod?.interface, 'invoiceId') &&
    !hasField(orderInvoiceMod?.interface, 'totalGross'),
  'createEcommerceOrderInvoice interface matches backend response 1:1'
);

const orderRefundMod = parsedByRelPath.get('modules/actions/createEcommerceOrderRefund.imljson');
assert(
  orderRefundMod?.communication?.url === '/integrations/orders/refund' &&
    orderRefundMod?.communication?.method === 'POST',
  'createEcommerceOrderRefund calls POST /integrations/orders/refund'
);
assert(
  orderRefundMod?.communication?.body?.options === undefined,
  'createEcommerceOrderRefund omits unsupported options field'
);
const orderRefundSources = findParam(orderRefundMod?.expect, 'externalSource')?.options || [];
assert(
  orderRefundSources.some((opt) => opt.value === 'magento'),
  'createEcommerceOrderRefund externalSource supports "magento"'
);
const refundItemSpec =
  findParam(orderRefundMod?.expect, 'refundedItems')?.spec?.spec || [];
const refundItemNames = new Set(refundItemSpec.map((f) => f.name));
assert(
  refundItemNames.has('refundedQuantity') &&
    refundItemNames.has('refundedGrossAmount') &&
    !refundItemNames.has('unitPriceGross'),
  'createEcommerceOrderRefund refundedItems match EcommerceRefundItemDto 1:1'
);
assert(
  hasField(orderRefundMod?.interface, 'id') &&
    hasField(orderRefundMod?.interface, 'number') &&
    hasField(orderRefundMod?.interface, 'fromInvoiceId') &&
    hasField(orderRefundMod?.interface, 'correctionDiffGross') &&
    hasField(orderRefundMod?.interface, 'downloadPdfUrl') &&
    !hasField(orderRefundMod?.interface, 'correctionInvoiceId'),
  'createEcommerceOrderRefund interface matches backend response 1:1'
);

const createInvoiceMod = parsedByRelPath.get('modules/actions/createInvoice.imljson');
assert(
  createInvoiceMod?.communication?.url === '/invoices' &&
    createInvoiceMod?.communication?.method === 'POST',
  'createInvoice calls POST /invoices'
);
assert(
  createInvoiceMod?.communication?.body?.numberingPatternId === undefined &&
    createInvoiceMod?.communication?.body?.bankAccountId !== undefined,
  'createInvoice sends bankAccountId instead of non-existent numberingPatternId'
);
assert(
  hasField(createInvoiceMod?.interface, 'priceNet') &&
    hasField(createInvoiceMod?.interface, 'priceTax') &&
    hasField(createInvoiceMod?.interface, 'priceGross') &&
    !hasField(createInvoiceMod?.interface, 'totalNet') &&
    !hasField(createInvoiceMod?.interface, 'totalGross'),
  'createInvoice interface uses priceNet/priceTax/priceGross (InvoiceResponsePresenter)'
);

const pdfMod = parsedByRelPath.get('modules/actions/downloadInvoicePdf.imljson');
assert(
  pdfMod?.communication?.url === '/invoices/{{parameters.invoiceId}}.pdf' &&
    pdfMod?.communication?.response?.type === 'buffer',
  'downloadInvoicePdf fetches /invoices/{{parameters.invoiceId}}.pdf as binary buffer'
);

const ksefMod = parsedByRelPath.get('modules/actions/sendInvoiceToKsef.imljson');
assert(
  ksefMod?.communication?.url === '/invoices/{{parameters.invoiceId}}/ksef/send' &&
    ksefMod?.communication?.method === 'POST',
  'sendInvoiceToKsef calls POST /invoices/{{parameters.invoiceId}}/ksef/send'
);
assert(
  hasField(ksefMod?.interface, 'success') &&
    hasField(ksefMod?.interface, 'ksefStatus') &&
    hasField(ksefMod?.interface, 'referenceNumber') &&
    hasField(ksefMod?.interface, 'sessionReference') &&
    !hasField(ksefMod?.interface, 'ksefReferenceNumber'),
  'sendInvoiceToKsef interface matches executeSendToKsef response 1:1'
);

const emailMod = parsedByRelPath.get('modules/actions/sendInvoiceEmail.imljson');
assert(
  emailMod?.communication?.url === '/invoices/{{parameters.invoiceId}}/send_by_email' &&
    emailMod?.communication?.method === 'POST',
  'sendInvoiceEmail calls POST /invoices/{{parameters.invoiceId}}/send_by_email'
);
assert(
  hasField(emailMod?.interface, 'ok') &&
    !hasField(emailMod?.interface, 'success'),
  'sendInvoiceEmail interface matches dispatchInvoiceEmail ({ ok, simulated, sent, message, error })'
);

const statusMod = parsedByRelPath.get('modules/actions/changeInvoiceStatus.imljson');
assert(
  statusMod?.communication?.url === '/invoices/{{parameters.invoiceId}}/change_status' &&
    statusMod?.communication?.method === 'POST' &&
    statusMod?.communication?.body?.paidAt !== undefined,
  'changeInvoiceStatus calls POST /invoices/{{parameters.invoiceId}}/change_status with status, paidAmount, paidAt'
);

const clientMod = parsedByRelPath.get('modules/actions/createOrUpdateClient.imljson');
assert(
  clientMod?.communication?.url === '/clients' &&
    clientMod?.communication?.method === 'POST' &&
    clientMod?.communication?.body?.bankAccount === undefined &&
    clientMod?.communication?.body?.notes === undefined,
  'createOrUpdateClient calls POST /clients without unsupported bankAccount/notes fields'
);

const nipLookupMod = parsedByRelPath.get('modules/actions/lookupCompanyByNip.imljson');
assert(
  nipLookupMod?.communication?.url === '/clients/lookup/nip/{{parameters.nip}}',
  'lookupCompanyByNip calls GET /clients/lookup/nip/{{parameters.nip}}'
);

const makeApiCallMod = parsedByRelPath.get('modules/actions/makeApiCall.imljson');
const urlParam = findParam(makeApiCallMod?.expect, 'url');
assert(
  Boolean(urlParam?.validate?.pattern),
  'makeApiCall validates relative URL path with regex pattern'
);

const searchInvoicesMod = parsedByRelPath.get('modules/searches/searchInvoices.imljson');
assert(
  searchInvoicesMod?.communication?.url === '/invoices' &&
    hasField(searchInvoicesMod?.interface, 'priceNet') &&
    hasField(searchInvoicesMod?.interface, 'priceGross') &&
    !hasField(searchInvoicesMod?.interface, 'totalGross'),
  'searchInvoices calls GET /invoices and uses priceNet/priceGross'
);

const searchClientsMod = parsedByRelPath.get('modules/searches/searchClients.imljson');
assert(
  searchClientsMod?.communication?.url === '/clients' &&
    searchClientsMod?.communication?.qs?.tax_no !== undefined,
  'searchClients calls GET /clients with tax_no/name/email/shortcut qs'
);

const searchProductsMod = parsedByRelPath.get('modules/searches/searchProducts.imljson');
assert(
  searchProductsMod?.communication?.url === '/products' &&
    hasField(searchProductsMod?.interface, 'eanCode') &&
    !hasField(searchProductsMod?.interface, 'ean'),
  'searchProducts calls GET /products and uses eanCode (Prisma Product field)'
);

const pollingMod = parsedByRelPath.get('modules/triggers/watchNewInvoicesPolling.imljson');
assert(
  pollingMod?.communication?.url === '/invoices' &&
    pollingMod?.communication?.qs?.order === 'issuedate.desc' &&
    hasField(pollingMod?.interface, 'priceGross') &&
    !hasField(pollingMod?.interface, 'totalGross'),
  'watchNewInvoicesPolling polls GET /invoices ordered by issuedate.desc with priceGross'
);
assert(
  pollingMod?.epoch && typeof pollingMod.epoch === 'object' && !Array.isArray(pollingMod.epoch),
  'watchNewInvoicesPolling defines object "epoch" (not a string)'
);

for (const trigFile of [
  'modules/triggers/watchInvoicesInstant.imljson',
  'modules/triggers/watchPaymentsInstant.imljson',
  'modules/triggers/watchStockInstant.imljson',
]) {
  const trig = parsedByRelPath.get(trigFile);
  assert(
    trig?.communication?.response?.output?.event === '{{body.event}}' &&
      hasField(trig?.interface, 'event') &&
      hasField(trig?.interface, 'payload') &&
      !hasField(trig?.interface, 'data'),
    `${trigFile} maps Finvo webhook { event, delivered_at, payload } 1:1`
  );
}

console.log('\n6. Validating Make.com scenario blueprints...');
const expectedBlueprints = [
  'blueprints/ecommerce-order-to-invoice-pdf-email.blueprint.json',
  'blueprints/ecommerce-refund-to-correction.blueprint.json',
  'blueprints/ksef-instant-webhook-notifications.blueprint.json',
];
const registeredModuleNames = new Set((appJson?.modules || []).map((m) => m.name));

function collectBlueprintModules(flow, out = []) {
  for (const step of flow || []) {
    if (step.module) out.push(step);
    if (Array.isArray(step.routes)) {
      for (const route of step.routes) {
        collectBlueprintModules(route.flow, out);
      }
    }
  }
  return out;
}

for (const bpPath of expectedBlueprints) {
  const bp = parsedByRelPath.get(bpPath);
  assert(Boolean(bp) && Array.isArray(bp.flow) && bp.flow.length >= 2, `Blueprint exists with flow: ${bpPath}`);
  if (bp) {
    const steps = collectBlueprintModules(bp.flow);
    const finvoSteps = steps.filter((s) => s.module.startsWith('finvo:'));
    assert(finvoSteps.length >= 1, `${bpPath} uses Finvo modules (${finvoSteps.length})`);
    for (const step of finvoSteps) {
      const modName = step.module.slice('finvo:'.length);
      assert(
        registeredModuleNames.has(modName),
        `${bpPath} references registered module "${step.module}"`
      );
    }
  }
}

console.log('\n==============================================================');
console.log(` Summary: ${passed} PASSED, ${failed} FAILED`);
console.log('==============================================================');

if (failed > 0) {
  process.exit(1);
}
