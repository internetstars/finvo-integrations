#!/usr/bin/env node

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const APP_ROOT = path.resolve(__dirname, '..');
const BASE_HOST = process.env.FINVO_BASE_URL || 'http://localhost:8088';
const API_V1 = `${BASE_HOST}/api/v1`;

const STRIP_UNDEFINED = Symbol('IML_UNDEFINED');

let passed = 0;
let failed = 0;
const results = [];

function recordAssertion(condition, stepName, details = '') {
  if (condition) {
    passed++;
    console.log(`  [PASS] ${stepName}${details ? ` (${details})` : ''}`);
    results.push({ status: 'PASS', stepName, details });
  } else {
    failed++;
    console.error(`  [FAIL] ${stepName}${details ? ` - ${details}` : ''}`);
    results.push({ status: 'FAIL', stepName, details });
  }
}

function loadImlJson(relPath) {
  const fullPath = path.join(APP_ROOT, relPath);
  return JSON.parse(fs.readFileSync(fullPath, 'utf8'));
}

function generateValidNip() {
  const weights = [6, 5, 7, 2, 3, 4, 5, 6, 7];
  while (true) {
    const digits = [
      5,
      2,
      Math.floor(Math.random() * 10),
      Math.floor(Math.random() * 10),
      Math.floor(Math.random() * 10),
      Math.floor(Math.random() * 10),
      Math.floor(Math.random() * 10),
      Math.floor(Math.random() * 10),
      Math.floor(Math.random() * 10),
    ];
    const sum = digits.reduce((acc, d, idx) => acc + d * weights[idx], 0);
    const check = sum % 11;
    if (check < 10) {
      digits.push(check);
      return digits.join('');
    }
  }
}

function getByPath(ctx, rawPath) {
  const trimmed = rawPath.trim();
  if (trimmed === 'undefined') return STRIP_UNDEFINED;
  if (trimmed === 'emptyarray') return [];
  if (trimmed === 'true') return true;
  if (trimmed === 'false') return false;
  if (trimmed === 'null') return null;
  if (trimmed === 'now') return new Date();
  if (/^-?\d+(\.\d+)?$/.test(trimmed)) return Number(trimmed);
  if (
    (trimmed.startsWith("'") && trimmed.endsWith("'")) ||
    (trimmed.startsWith('"') && trimmed.endsWith('"'))
  ) {
    return trimmed.slice(1, -1);
  }

  const parts = trimmed.split('.');
  let cur = ctx;
  for (const part of parts) {
    if (cur == null) return undefined;
    cur = cur[part];
  }
  return cur;
}

function splitTopLevelArgs(argString) {
  const args = [];
  let current = '';
  let depth = 0;
  let inSingle = false;
  let inDouble = false;

  for (let i = 0; i < argString.length; i++) {
    const ch = argString[i];
    if (ch === "'" && !inDouble) inSingle = !inSingle;
    else if (ch === '"' && !inSingle) inDouble = !inDouble;
    else if (!inSingle && !inDouble) {
      if (ch === '(') depth++;
      else if (ch === ')') depth--;
      else if (ch === ',' && depth === 0) {
        args.push(current.trim());
        current = '';
        continue;
      }
    }
    current += ch;
  }
  if (current.trim().length > 0) {
    args.push(current.trim());
  }
  return args;
}

function evalImlExpr(expr, ctx) {
  const trimmed = expr.trim();

  const fnMatch = trimmed.match(/^([a-zA-Z0-9_]+)\(([\s\S]*)\)$/);
  if (fnMatch) {
    const fnName = fnMatch[1];
    const rawArgs = splitTopLevelArgs(fnMatch[2]);

    if (fnName === 'ifempty') {
      const val = evalImlExpr(rawArgs[0], ctx);
      if (val !== undefined && val !== null && val !== '' && val !== STRIP_UNDEFINED) {
        return val;
      }
      return evalImlExpr(rawArgs[1], ctx);
    }

    if (fnName === 'if') {
      const condStr = rawArgs[0];
      let condResult = false;
      if (condStr.includes('!=')) {
        const [left, right] = condStr.split('!=').map((s) => evalImlExpr(s, ctx));
        condResult = left != right;
      } else if (condStr.includes('==')) {
        const [left, right] = condStr.split('==').map((s) => evalImlExpr(s, ctx));
        condResult = left == right;
      } else {
        const evaluated = evalImlExpr(condStr, ctx);
        condResult = Boolean(evaluated && evaluated !== STRIP_UNDEFINED);
      }
      return condResult ? evalImlExpr(rawArgs[1], ctx) : evalImlExpr(rawArgs[2], ctx);
    }

    if (fnName === 'isArray') {
      const val = evalImlExpr(rawArgs[0], ctx);
      return Array.isArray(val);
    }

    if (fnName === 'upper') {
      const val = evalImlExpr(rawArgs[0], ctx);
      if (val === STRIP_UNDEFINED || val == null) return val;
      return String(val).toUpperCase();
    }

    if (fnName === 'lower') {
      const val = evalImlExpr(rawArgs[0], ctx);
      if (val === STRIP_UNDEFINED || val == null) return val;
      return String(val).toLowerCase();
    }

    if (fnName === 'formatDate') {
      const d = evalImlExpr(rawArgs[0], ctx);
      const dateObj = d instanceof Date ? d : new Date();
      return dateObj.toISOString().slice(0, 10);
    }

    if (fnName === 'replace') {
      const str = String(evalImlExpr(rawArgs[0], ctx) ?? '');
      const patternRaw = String(evalImlExpr(rawArgs[1], ctx) ?? '');
      const replacement = String(evalImlExpr(rawArgs[2], ctx) ?? '');
      const regexLit = patternRaw.match(/^\/([\s\S]+)\/([gimsuy]*)$/);
      if (regexLit) {
        return str.replace(new RegExp(regexLit[1], regexLit[2]), replacement);
      }
      return str.replace(patternRaw, replacement);
    }

    if (fnName === 'toCollection') {
      const arr = evalImlExpr(rawArgs[0], ctx);
      const keyProp = String(evalImlExpr(rawArgs[1], ctx) ?? 'key');
      const valProp = String(evalImlExpr(rawArgs[2], ctx) ?? 'value');
      if (!Array.isArray(arr)) return {};
      const out = {};
      for (const entry of arr) {
        if (entry && entry[keyProp]) {
          out[entry[keyProp]] = entry[valProp];
        }
      }
      return out;
    }
  }

  return getByPath(ctx, trimmed);
}

function resolveImlTemplate(template, ctx) {
  if (template === null || template === undefined) return template;

  if (typeof template === 'string') {
    const exactMatch = template.match(/^\{\{([\s\S]+?)\}\}$/);
    if (exactMatch && !template.slice(2, -2).includes('{{')) {
      return evalImlExpr(exactMatch[1], ctx);
    }
    return template.replace(/\{\{([\s\S]+?)\}\}/g, (_, expr) => {
      const v = evalImlExpr(expr, ctx);
      if (v === STRIP_UNDEFINED || v === undefined || v === null) return '';
      return String(v);
    });
  }

  if (Array.isArray(template)) {
    return template
      .map((item) => resolveImlTemplate(item, ctx))
      .filter((item) => item !== STRIP_UNDEFINED && item !== undefined);
  }

  if (typeof template === 'object') {
    const out = {};
    for (const [k, v] of Object.entries(template)) {
      const resolved = resolveImlTemplate(v, ctx);
      if (resolved !== STRIP_UNDEFINED && resolved !== undefined) {
        out[k] = resolved;
      }
    }
    return out;
  }

  return template;
}

const baseIml = loadImlJson('base.imljson');

async function executeImlRequest(commBlock, context) {
  const resolvedBaseUrl = resolveImlTemplate(baseIml.baseUrl, context);
  const resolvedBaseHeaders = resolveImlTemplate(baseIml.headers, context);

  const rawUrl = resolveImlTemplate(commBlock.url, context);
  const fullUrl = rawUrl.startsWith('http')
    ? new URL(rawUrl)
    : new URL(`${resolvedBaseUrl}${rawUrl.startsWith('/') ? '' : '/'}${rawUrl}`);

  const qs = resolveImlTemplate(commBlock.qs || {}, context);
  for (const [k, v] of Object.entries(qs || {})) {
    if (v !== undefined && v !== null && v !== '' && v !== STRIP_UNDEFINED) {
      fullUrl.searchParams.set(k, String(v));
    }
  }

  const moduleHeaders = resolveImlTemplate(commBlock.headers || {}, context);
  const headers = {
    ...resolvedBaseHeaders,
    ...moduleHeaders,
  };

  const method = String(resolveImlTemplate(commBlock.method || 'GET', context)).toUpperCase();
  let fetchBody = undefined;
  if (commBlock.body !== undefined && !['GET', 'HEAD'].includes(method)) {
    const resolvedBody = resolveImlTemplate(commBlock.body, context);
    if (resolvedBody !== undefined && resolvedBody !== STRIP_UNDEFINED) {
      headers['Content-Type'] = 'application/json';
      fetchBody = JSON.stringify(resolvedBody);
    }
  }

  const startedAt = Date.now();
  const res = await fetch(fullUrl.toString(), {
    method,
    headers,
    body: fetchBody,
  });
  const elapsedMs = Date.now() - startedAt;

  const isBufferResponse = commBlock.response?.type === 'buffer';
  let body;
  if (isBufferResponse) {
    const arrayBuf = await res.arrayBuffer();
    body = Buffer.from(arrayBuf);
  } else {
    const text = await res.text();
    try {
      body = text ? JSON.parse(text) : {};
    } catch {
      body = text;
    }
  }

  const respHeadersObj = {};
  res.headers.forEach((v, k) => {
    respHeadersObj[k] = v;
  });

  const responseCtx = {
    ...context,
    body,
    statusCode: res.status,
    headers: respHeadersObj,
  };

  let output = body;
  const respSpec = commBlock.response || baseIml.response;
  if (respSpec) {
    if (respSpec.iterate) {
      const list = resolveImlTemplate(respSpec.iterate, responseCtx);
      const arr = Array.isArray(list) ? list : [];
      output = arr.map((item) =>
        resolveImlTemplate(respSpec.output || '{{item}}', { ...responseCtx, item })
      );
    } else if (respSpec.output) {
      output = resolveImlTemplate(respSpec.output, responseCtx);
    }
  }

  return {
    status: res.status,
    ok: res.ok,
    elapsedMs,
    url: fullUrl.toString(),
    method,
    rawBody: body,
    output,
    responseCtx,
  };
}

async function rawApiCall(method, endpoint, token, companyId, body) {
  const headers = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  };
  if (token) headers['Authorization'] = `Bearer ${token}`;
  if (companyId) headers['x-company-id'] = companyId;

  const res = await fetch(`${API_V1}${endpoint}`, {
    method,
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });
  const text = await res.text();
  let json;
  try {
    json = text ? JSON.parse(text) : {};
  } catch {
    json = { raw: text };
  }
  return { status: res.status, ok: res.ok, data: json };
}

async function main() {
  console.log('========================================================================');
  console.log(' Make.com Finvo App - LIVE HTTP E2E RUNNER (http://localhost:8088/api/v1)');
  console.log('========================================================================\n');

  const runSuffix = `${Date.now()}_${crypto.randomBytes(2).toString('hex')}`;
  const email = `make.e2e.${runSuffix}@finvo-test.pl`;
  const password = 'MakeE2ePassword123!';
  const companyNip = generateValidNip();
  const buyerNip = generateValidNip();

  console.log('1. [Setup] Registering user, company, dictionary records & API Key...');

  const regRes = await rawApiCall('POST', '/auth/register', null, null, {
    email,
    password,
  });
  recordAssertion(
    regRes.status === 201 && Boolean(regRes.data.accessToken),
    'POST /api/v1/auth/register',
    `HTTP ${regRes.status}, email=${email}`
  );
  const jwtToken = regRes.data.accessToken;

  const compRes = await rawApiCall('POST', '/company', jwtToken, null, {
    name: `Make.com Live E2E Sp. z o.o. ${runSuffix}`,
    taxNo: companyNip,
    address: 'ul. Prosta 20',
    postCode: '00-850',
    city: 'Warszawa',
    country: 'PL',
  });
  recordAssertion(
    compRes.status === 201 && Boolean(compRes.data.id),
    'POST /api/v1/company',
    `HTTP ${compRes.status}, companyId=${compRes.data.id}, NIP=${companyNip}`
  );
  const companyId = compRes.data.id;
  const companyName = compRes.data.name;

  const numNextRes = await rawApiCall(
    'GET',
    '/invoice-numbering/next?kind=VAT',
    jwtToken,
    companyId
  );
  recordAssertion(
    numNextRes.status === 200,
    'GET /api/v1/invoice-numbering/next?kind=VAT (initialize numbering pattern)',
    `HTTP ${numNextRes.status}, nextNumber=${numNextRes.data?.number}`
  );

  let whRes = await rawApiCall('POST', '/warehouses', jwtToken, companyId, {
    name: 'Magazyn Make E2E',
    kind: 'main',
    description: 'Magazyn testowy dla Make.com E2E',
  });
  if (whRes.status === 404) {
    whRes = await rawApiCall('POST', '/warehouse/warehouses', jwtToken, companyId, {
      name: 'Magazyn Make E2E',
      kind: 'main',
    });
  }
  recordAssertion(
    whRes.status === 201 && Boolean(whRes.data.id),
    'POST /api/v1/warehouses (Create Warehouse)',
    `HTTP ${whRes.status}, warehouseId=${whRes.data.id}`
  );
  const warehouseId = whRes.data.id;

  const bankRes = await rawApiCall('POST', '/bank-accounts', jwtToken, companyId, {
    name: 'Konto Make PLN',
    accountNumber: '61109010140000071219812874',
    bankName: 'Santander Bank Polska',
    currency: 'PLN',
    isPrimary: true,
    isActive: true,
  });
  recordAssertion(
    bankRes.status === 201 && Boolean(bankRes.data.id),
    'POST /api/v1/bank-accounts (Create Bank Account)',
    `HTTP ${bankRes.status}, bankAccountId=${bankRes.data.id}`
  );
  const bankAccountId = bankRes.data.id;

  const tplRes = await rawApiCall('POST', '/invoice-templates', jwtToken, companyId, {
    name: 'Szablon Make E2E',
    description: 'Szablon PDF dla Make.com',
    template: {
      primaryColor: '#2563eb',
      secondaryColor: '#64748b',
      fontFamily: 'Helvetica',
      titleSize: 20,
      showLogo: false,
    },
    isDefault: true,
    isActive: true,
  });
  recordAssertion(
    tplRes.status === 201 && Boolean(tplRes.data.id),
    'POST /api/v1/invoice-templates (Create PDF Template)',
    `HTTP ${tplRes.status}, templateId=${tplRes.data.id}`
  );
  const templateId = tplRes.data.id;

  const skuCode = `MAKE-SKU-${runSuffix.slice(-6)}`;
  const prodRes = await rawApiCall('POST', '/products', jwtToken, companyId, {
    name: 'Subskrypcja Finvo Make Automation Pro',
    code: skuCode,
    unit: 'szt.',
    priceNet: 200,
    tax: 23,
    description: 'Produkt testowy Make.com E2E',
  });
  recordAssertion(
    prodRes.status === 201 && Boolean(prodRes.data.id),
    'POST /api/v1/products (Create Product)',
    `HTTP ${prodRes.status}, productId=${prodRes.data.id}, SKU=${skuCode}`
  );
  const productId = prodRes.data.id;

  const apiKeyRes = await rawApiCall('POST', '/auth/api-tokens', jwtToken, companyId, {
    name: 'Make.com Live E2E Key',
    companyId,
  });
  const apiToken = apiKeyRes.data?.token || apiKeyRes.data?.apiToken;
  recordAssertion(
    apiKeyRes.status === 201 && typeof apiToken === 'string' && apiToken.startsWith('api_'),
    'POST /api/v1/auth/api-tokens (Generate API Key)',
    `HTTP ${apiKeyRes.status}, tokenPrefix=${apiToken ? apiToken.slice(0, 12) + '...' : 'NONE'}`
  );

  const connectionCtx = {
    connection: {
      apiKey: apiToken,
      companyId,
      baseUrl: BASE_HOST,
    },
  };

  console.log('\n2. [Connection] Testing connections/finvo-api-key.imljson + base.imljson...');
  const connIml = loadImlJson('connections/finvo-api-key.imljson');
  const connExec = await executeImlRequest(connIml.communication, {
    ...connectionCtx,
    parameters: {
      apiKey: apiToken,
      companyId,
      baseUrl: BASE_HOST,
    },
  });
  const resolvedValid = resolveImlTemplate(
    connIml.communication.response.valid,
    connExec.responseCtx
  );
  const resolvedUid = resolveImlTemplate(
    connIml.communication.response.uid,
    connExec.responseCtx
  );
  const resolvedMetadata = resolveImlTemplate(
    connIml.communication.response.metadata,
    connExec.responseCtx
  );

  recordAssertion(
    connExec.status === 200 && connExec.rawBody?.ok === true && resolvedValid === true,
    'connections/finvo-api-key.imljson -> GET /integrations/ping returns 200 OK & valid=true',
    `HTTP ${connExec.status} in ${connExec.elapsedMs}ms`
  );
  recordAssertion(
    resolvedUid === companyId &&
      resolvedMetadata?.type === 'text' &&
      resolvedMetadata?.value === `${companyName} (NIP: ${companyNip})`,
    'connections/finvo-api-key.imljson -> uid & metadata.value resolution',
    `uid=${resolvedUid}, metadata.value="${resolvedMetadata?.value}"`
  );

  console.log('\n3. [RPCs] Testing all 5 RPC definitions (rpcs/*.imljson) on live API...');

  const rpcTemplatesIml = loadImlJson('rpcs/rpcListTemplates.imljson');
  const rpcTemplatesRes = await executeImlRequest(rpcTemplatesIml, connectionCtx);
  const matchedTpl = Array.isArray(rpcTemplatesRes.output)
    ? rpcTemplatesRes.output.find((t) => t.value === templateId)
    : null;
  recordAssertion(
    rpcTemplatesRes.status === 200 &&
       Boolean(matchedTpl) &&
      matchedTpl.label === 'Szablon Make E2E',
    'rpcs/rpcListTemplates.imljson -> returns created PDF template',
    `HTTP ${rpcTemplatesRes.status}, count=${rpcTemplatesRes.output?.length}, matched="${matchedTpl?.label}"`
  );

  const rpcNumIml = loadImlJson('rpcs/rpcListNumberingPatterns.imljson');
  const rpcNumRes = await executeImlRequest(rpcNumIml, connectionCtx);
  recordAssertion(
    rpcNumRes.status === 200 &&
      Array.isArray(rpcNumRes.output) &&
      rpcNumRes.output.length >= 1 &&
      Boolean(rpcNumRes.output[0].value) &&
      Boolean(rpcNumRes.output[0].label),
    'rpcs/rpcListNumberingPatterns.imljson -> returns numbering patterns',
    `HTTP ${rpcNumRes.status}, count=${rpcNumRes.output?.length}, first="${rpcNumRes.output?.[0]?.label}"`
  );

  const rpcWhIml = loadImlJson('rpcs/rpcListWarehouses.imljson');
  const rpcWhRes = await executeImlRequest(rpcWhIml, connectionCtx);
  const matchedWh = Array.isArray(rpcWhRes.output)
    ? rpcWhRes.output.find((w) => w.value === warehouseId)
    : null;
  recordAssertion(
    rpcWhRes.status === 200 &&
      Boolean(matchedWh) &&
      matchedWh.label.includes('Magazyn Make E2E'),
    'rpcs/rpcListWarehouses.imljson -> returns created warehouse',
    `HTTP ${rpcWhRes.status}, count=${rpcWhRes.output?.length}, matched="${matchedWh?.label}"`
  );

  const rpcBankIml = loadImlJson('rpcs/rpcListBankAccounts.imljson');
  const rpcBankRes = await executeImlRequest(rpcBankIml, connectionCtx);
  const matchedBank = Array.isArray(rpcBankRes.output)
    ? rpcBankRes.output.find((b) => b.value === bankAccountId)
    : null;
  recordAssertion(
    rpcBankRes.status === 200 &&
      Boolean(matchedBank) &&
      matchedBank.label.includes('Konto Make PLN'),
    'rpcs/rpcListBankAccounts.imljson -> returns created bank account',
    `HTTP ${rpcBankRes.status}, count=${rpcBankRes.output?.length}, matched="${matchedBank?.label}"`
  );

  const rpcEventsIml = loadImlJson('rpcs/rpcListSupportedEvents.imljson');
  const rpcEventsRes = await executeImlRequest(rpcEventsIml, connectionCtx);
  recordAssertion(
    rpcEventsRes.status === 200 &&
      Array.isArray(rpcEventsRes.output) &&
      rpcEventsRes.output.length === 15 &&
      rpcEventsRes.output.some((e) => e.value === 'invoice.created') &&
      rpcEventsRes.output.some((e) => e.value === 'invoice.paid'),
    'rpcs/rpcListSupportedEvents.imljson -> returns 15 supported webhook events',
    `HTTP ${rpcEventsRes.status}, eventsCount=${rpcEventsRes.output?.length}`
  );

  console.log('\n4. [Webhooks] Testing webhooks/finvo-webhook.imljson (attach & detach)...');
  const webhookIml = loadImlJson('webhooks/finvo-webhook.imljson');

  const attachExec = await executeImlRequest(webhookIml.attach, {
    ...connectionCtx,
    webhook: {
      url: 'https://hook.eu2.make.com/test-finvo-hook',
    },
    parameters: {
      events: ['invoice.created', 'invoice.paid'],
      secret: 'make_webhook_secret_12345',
    },
  });
  const attachData = resolveImlTemplate(
    webhookIml.attach.response.data,
    attachExec.responseCtx
  );
  const externalHookId = attachData?.externalHookId;
  recordAssertion(
    attachExec.status === 201 && Boolean(externalHookId),
    'webhooks/finvo-webhook.imljson [attach] -> POST /webhooks creates webhook & extracts externalHookId',
    `HTTP ${attachExec.status}, externalHookId=${externalHookId}`
  );

  const detachExec = await executeImlRequest(webhookIml.detach, {
    ...connectionCtx,
    webhook: {
      externalHookId,
    },
  });
  recordAssertion(
    detachExec.status === 200,
    'webhooks/finvo-webhook.imljson [detach] -> DELETE /webhooks/{{webhook.externalHookId}} removes webhook',
    `HTTP ${detachExec.status}`
  );

  console.log('\n5. [Actions] Testing all 10 Action modules (modules/actions/*.imljson)...');

  const createClientIml = loadImlJson('modules/actions/createOrUpdateClient.imljson');
  const clientExec = await executeImlRequest(createClientIml.communication, {
    ...connectionCtx,
    parameters: {
      name: 'Kontrahent Make B2B Sp. z o.o.',
      taxNo: buyerNip,
      email: 'b2b.klient@make-test.pl',
      phone: '+48500600700',
      street: 'ul. Marszałkowska 100',
      postCode: '00-026',
      city: 'Warszawa',
      country: 'PL',
    },
  });
  const createdClientId = clientExec.output?.id;
  recordAssertion(
    clientExec.status === 201 &&
      Boolean(createdClientId) &&
      clientExec.output?.taxNo === buyerNip,
    'modules/actions/createOrUpdateClient.imljson -> POST /clients (201 Created)',
    `HTTP ${clientExec.status}, clientId=${createdClientId}, NIP=${buyerNip}`
  );

  const lookupNipIml = loadImlJson('modules/actions/lookupCompanyByNip.imljson');
  const lookupExec = await executeImlRequest(lookupNipIml.communication, {
    ...connectionCtx,
    parameters: {
      nip: buyerNip,
    },
  });
  recordAssertion(
    lookupExec.status === 200 && lookupExec.output !== undefined,
    'modules/actions/lookupCompanyByNip.imljson -> GET /clients/lookup/nip/{{parameters.nip}} (200 OK)',
    `HTTP ${lookupExec.status}`
  );

  const orderInvIml = loadImlJson('modules/actions/createEcommerceOrderInvoice.imljson');
  const orderParams = {
    externalSource: 'make',
    externalId: 'make_ord_501',
    externalOrderNumber: '#MAKE-501',
    kind: 'VAT',
    status: 'PAID',
    currency: 'PLN',
    paymentMethod: 'ONLINE',
    buyer: {
      name: 'Kontrahent Make B2B Sp. z o.o.',
      taxNo: buyerNip,
      email: 'b2b.klient@make-test.pl',
      street: 'ul. Marszałkowska 100',
      postCode: '00-026',
      city: 'Warszawa',
      country: 'PL',
      isCompany: true,
    },
    items: [
      {
        name: 'Subskrypcja Finvo Make Automation Pro',
        sku: skuCode,
        quantity: 2,
        unit: 'szt.',
        unitPriceGross: 246,
        tax: 23,
      },
    ],
    shipping: {
      name: 'Kurier InPost Make',
      priceGross: 24.6,
      tax: 23,
    },
    options: {
      templateId,
      bankAccountId,
    },
  };

  const orderInvExec1 = await executeImlRequest(orderInvIml.communication, {
    ...connectionCtx,
    parameters: orderParams,
  });
  const ecomInvoiceId1 = orderInvExec1.output?.id;
  recordAssertion(
    orderInvExec1.status === 201 &&
      Boolean(ecomInvoiceId1) &&
      orderInvExec1.output?.idempotent === false &&
      orderInvExec1.output?.idempotentReplay === false,
    'modules/actions/createEcommerceOrderInvoice.imljson [1st call] -> creates order invoice (idempotent === false)',
    `HTTP ${orderInvExec1.status}, invoiceId=${ecomInvoiceId1}, number=${orderInvExec1.output?.number}, gross=${orderInvExec1.output?.priceGross}`
  );

  const orderInvExec2 = await executeImlRequest(orderInvIml.communication, {
    ...connectionCtx,
    parameters: orderParams,
  });
  const ecomInvoiceId2 = orderInvExec2.output?.id;
  recordAssertion(
    orderInvExec2.status === 201 &&
      ecomInvoiceId2 === ecomInvoiceId1 &&
      orderInvExec2.output?.idempotent === true &&
      orderInvExec2.output?.idempotentReplay === true,
    'modules/actions/createEcommerceOrderInvoice.imljson [2nd call] -> idempotent replay returns same invoice (idempotent === true)',
    `HTTP ${orderInvExec2.status}, invoiceId=${ecomInvoiceId2}`
  );

  const orderRefundIml = loadImlJson('modules/actions/createEcommerceOrderRefund.imljson');
  const refundParams = {
    externalSource: 'make',
    externalOrderId: 'make_ord_501',
    externalRefundId: 'make_ref_501',
    isFullRefund: true,
    reason: 'Zwrot zamówienia e-commerce Make #MAKE-501',
  };

  const refundExec1 = await executeImlRequest(orderRefundIml.communication, {
    ...connectionCtx,
    parameters: refundParams,
  });
  const corrInvoiceId1 = refundExec1.output?.id;
  recordAssertion(
    refundExec1.status === 201 &&
      Boolean(corrInvoiceId1) &&
      refundExec1.output?.kind === 'CORRECTION' &&
      refundExec1.output?.idempotent === false,
    'modules/actions/createEcommerceOrderRefund.imljson [1st call] -> creates CORRECTION invoice (idempotent === false)',
    `HTTP ${refundExec1.status}, correctionId=${corrInvoiceId1}, number=${refundExec1.output?.number}, kind=${refundExec1.output?.kind}`
  );

  const refundExec2 = await executeImlRequest(orderRefundIml.communication, {
    ...connectionCtx,
    parameters: refundParams,
  });
  const corrInvoiceId2 = refundExec2.output?.id;
  recordAssertion(
    refundExec2.status === 201 &&
      corrInvoiceId2 === corrInvoiceId1 &&
      refundExec2.output?.kind === 'CORRECTION' &&
      refundExec2.output?.idempotent === true,
    'modules/actions/createEcommerceOrderRefund.imljson [2nd call] -> idempotent replay returns same CORRECTION (idempotent === true)',
    `HTTP ${refundExec2.status}, correctionId=${corrInvoiceId2}`
  );

  const createInvoiceIml = loadImlJson('modules/actions/createInvoice.imljson');
  const stdInvExec = await executeImlRequest(createInvoiceIml.communication, {
    ...connectionCtx,
    parameters: {
      kind: 'VAT',
      status: 'ISSUED',
      clientId: createdClientId,
      buyerName: 'Kontrahent Make B2B Sp. z o.o.',
      buyerTaxNo: buyerNip,
      buyerEmail: 'b2b.klient@make-test.pl',
      buyerStreet: 'ul. Marszałkowska 100',
      buyerPostCode: '00-026',
      buyerCity: 'Warszawa',
      buyerCountry: 'PL',
      paymentMethod: 'TRANSFER',
      currency: 'PLN',
      templateId,
      notes: 'Standardowa faktura sprzedażowa z Make.com',
      positions: [
        {
          name: 'Wdrożenie integracji Make.com',
          quantity: 1,
          unit: 'usł.',
          priceNet: 1000,
          tax: 23,
        },
      ],
    },
  });
  const stdInvoiceId = stdInvExec.output?.id;
  recordAssertion(
    stdInvExec.status === 201 &&
      Boolean(stdInvoiceId) &&
      stdInvExec.output?.status === 'ISSUED',
    'modules/actions/createInvoice.imljson -> POST /invoices creates ISSUED invoice',
    `HTTP ${stdInvExec.status}, invoiceId=${stdInvoiceId}, number=${stdInvExec.output?.number}`
  );

  const changeStatusIml = loadImlJson('modules/actions/changeInvoiceStatus.imljson');
  const changeStatusExec = await executeImlRequest(changeStatusIml.communication, {
    ...connectionCtx,
    parameters: {
      invoiceId: stdInvoiceId,
      status: 'PAID',
    },
  });
  recordAssertion(
    (changeStatusExec.status === 200 || changeStatusExec.status === 201) &&
      changeStatusExec.output?.status === 'PAID',
    'modules/actions/changeInvoiceStatus.imljson -> POST /invoices/{{id}}/change_status changes status to PAID',
    `HTTP ${changeStatusExec.status}, newStatus=${changeStatusExec.output?.status}`
  );

  const downloadPdfIml = loadImlJson('modules/actions/downloadInvoicePdf.imljson');
  const pdfExec = await executeImlRequest(downloadPdfIml.communication, {
    ...connectionCtx,
    parameters: {
      invoiceId: stdInvoiceId,
    },
  });
  const isPdfBuffer =
    Buffer.isBuffer(pdfExec.rawBody) &&
    pdfExec.rawBody.subarray(0, 5).toString('ascii') === '%PDF-' &&
    pdfExec.rawBody.length > 1000;
  recordAssertion(
    pdfExec.status === 200 && isPdfBuffer,
    'modules/actions/downloadInvoicePdf.imljson -> GET /invoices/{{id}}.pdf returns valid %PDF- binary buffer',
    `HTTP ${pdfExec.status}, bytes=${pdfExec.rawBody?.length}, header="${pdfExec.rawBody?.subarray(0, 5).toString('ascii')}"`
  );

  const sendKsefIml = loadImlJson('modules/actions/sendInvoiceToKsef.imljson');
  const ksefExec = await executeImlRequest(sendKsefIml.communication, {
    ...connectionCtx,
    parameters: {
      invoiceId: stdInvoiceId,
    },
  });
  recordAssertion(
    [200, 201, 202, 400].includes(ksefExec.status) && ksefExec.status !== 404,
    'modules/actions/sendInvoiceToKsef.imljson -> POST /invoices/{{id}}/ksef/send reaches KSeF endpoint',
    `HTTP ${ksefExec.status}, response=${JSON.stringify(ksefExec.output).slice(0, 100)}`
  );

  const sendEmailIml = loadImlJson('modules/actions/sendInvoiceEmail.imljson');
  const emailExec = await executeImlRequest(sendEmailIml.communication, {
    ...connectionCtx,
    parameters: {
      invoiceId: stdInvoiceId,
      email: 'b2b.klient@make-test.pl',
      subject: 'Faktura VAT z Make.com E2E',
      message: 'Przesyłamy fakturę w załączniku.',
    },
  });
  recordAssertion(
    (emailExec.status === 200 || emailExec.status === 201) &&
      emailExec.output !== undefined,
    'modules/actions/sendInvoiceEmail.imljson -> POST /invoices/{{id}}/send_by_email executes email dispatch',
    `HTTP ${emailExec.status}, response=${JSON.stringify(emailExec.output)}`
  );

  const makeApiCallIml = loadImlJson('modules/actions/makeApiCall.imljson');
  const apiCallExec = await executeImlRequest(makeApiCallIml.communication, {
    ...connectionCtx,
    parameters: {
      url: '/company',
      method: 'GET',
      headers: [{ key: 'X-Make-Custom', value: 'MakeE2E' }],
      qs: [],
    },
  });
  recordAssertion(
    apiCallExec.status === 200 &&
      apiCallExec.output?.statusCode === 200 &&
      apiCallExec.output?.body?.id === companyId,
    'modules/actions/makeApiCall.imljson -> GET /company returns 200 OK with company profile',
    `HTTP ${apiCallExec.status}, companyId=${apiCallExec.output?.body?.id}`
  );

  console.log('\n6. [Searches & Triggers] Testing 3 Searches + Polling Trigger on live API...');

  const searchInvIml = loadImlJson('modules/searches/searchInvoices.imljson');
  const searchInvExec = await executeImlRequest(searchInvIml.communication, {
    ...connectionCtx,
    parameters: {
      limit: 50,
    },
  });
  recordAssertion(
    searchInvExec.status === 200 &&
      Array.isArray(searchInvExec.output) &&
      searchInvExec.output.length >= 3 &&
      searchInvExec.output.some((i) => i.id === ecomInvoiceId1) &&
      searchInvExec.output.some((i) => i.id === corrInvoiceId1) &&
      searchInvExec.output.some((i) => i.id === stdInvoiceId),
    'modules/searches/searchInvoices.imljson -> GET /invoices returns issued & correction invoices',
    `HTTP ${searchInvExec.status}, count=${searchInvExec.output?.length}`
  );

  const searchClientsIml = loadImlJson('modules/searches/searchClients.imljson');
  const searchClientsExec = await executeImlRequest(searchClientsIml.communication, {
    ...connectionCtx,
    parameters: {
      taxNo: buyerNip,
      limit: 50,
    },
  });
  recordAssertion(
    searchClientsExec.status === 200 &&
      Array.isArray(searchClientsExec.output) &&
      searchClientsExec.output.some((c) => c.id === createdClientId),
    'modules/searches/searchClients.imljson -> GET /clients returns created B2B client',
    `HTTP ${searchClientsExec.status}, count=${searchClientsExec.output?.length}`
  );

  const searchProdIml = loadImlJson('modules/searches/searchProducts.imljson');
  const searchProdExec = await executeImlRequest(searchProdIml.communication, {
    ...connectionCtx,
    parameters: {
      code: skuCode,
      limit: 50,
    },
  });
  recordAssertion(
    searchProdExec.status === 200 &&
      Array.isArray(searchProdExec.output) &&
      searchProdExec.output.some((p) => p.id === productId && p.code === skuCode),
    'modules/searches/searchProducts.imljson -> GET /products returns created product by SKU',
    `HTTP ${searchProdExec.status}, count=${searchProdExec.output?.length}`
  );

  const watchPollingIml = loadImlJson('modules/triggers/watchNewInvoicesPolling.imljson');
  const watchPollingExec = await executeImlRequest(watchPollingIml.communication, {
    ...connectionCtx,
    parameters: {
      limit: 50,
    },
  });
  const firstItem = watchPollingExec.output?.[0];
  const triggerMeta = firstItem
    ? resolveImlTemplate(watchPollingIml.communication.response.trigger, {
        ...watchPollingExec.responseCtx,
        item: firstItem,
      })
    : null;
  recordAssertion(
    watchPollingExec.status === 200 &&
      Array.isArray(watchPollingExec.output) &&
      watchPollingExec.output.length >= 3 &&
      Boolean(triggerMeta?.id) &&
      Boolean(triggerMeta?.date),
    'modules/triggers/watchNewInvoicesPolling.imljson -> GET /invoices polls & extracts trigger (id, date)',
    `HTTP ${watchPollingExec.status}, items=${watchPollingExec.output?.length}, triggerId=${triggerMeta?.id}`
  );

  console.log('\n========================================================================');
  console.log(` Make.com Live HTTP E2E Summary: ${passed} PASSED, ${failed} FAILED`);
  console.log('========================================================================');

  if (failed > 0) {
    process.exit(1);
  }
}

main().catch((err) => {
  console.error('Fatal error in live-e2e-make.mjs:', err);
  process.exit(1);
});
