#!/usr/bin/env node

import http from 'node:http';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const APP_ROOT = path.resolve(__dirname, '..');

const STRIP_UNDEFINED = Symbol('IML_UNDEFINED');
let passed = 0;
let failed = 0;

function assert(condition, name, details = '') {
  if (condition) {
    passed++;
    console.log(`  [PASS] ${name}${details ? ` (${details})` : ''}`);
  } else {
    failed++;
    console.error(`  [FAIL] ${name}${details ? ` - ${details}` : ''}`);
  }
}

function loadIml(relPath) {
  return JSON.parse(fs.readFileSync(path.join(APP_ROOT, relPath), 'utf8'));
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
  const parts = [];
  const tokenRe = /([^.[\]]+)|\[(?:'([^']*)'|"([^"]*)"|(\d+))\]/g;
  let match;
  while ((match = tokenRe.exec(trimmed)) !== null) {
    parts.push(match[1] ?? match[2] ?? match[3] ?? match[4]);
  }
  let cur = ctx;
  for (const part of parts) {
    if (cur == null) return undefined;
    if (Array.isArray(cur) && /^\d+$/.test(part)) {
      cur = cur[Number(part)];
    } else {
      cur = cur[part];
    }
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
    if (ch === "'" && argString[i - 1] !== '\\' && !inDouble) inSingle = !inSingle;
    else if (ch === '"' && argString[i - 1] !== '\\' && !inSingle) inDouble = !inDouble;
    else if (!inSingle && !inDouble) {
      if (ch === '(' || ch === '[') depth++;
      else if (ch === ')' || ch === ']') depth--;
      else if (ch === ',' && depth === 0) {
        args.push(current.trim());
        current = '';
        continue;
      }
    }
    current += ch;
  }
  if (current.trim().length > 0) args.push(current.trim());
  return args;
}

function splitTopLevelOp(str, op) {
  const parts = [];
  let current = '';
  let depth = 0;
  let inSingle = false;
  let inDouble = false;
  for (let i = 0; i < str.length; i++) {
    const ch = str[i];
    if (ch === "'" && str[i - 1] !== '\\' && !inDouble) inSingle = !inSingle;
    else if (ch === '"' && str[i - 1] !== '\\' && !inSingle) inDouble = !inDouble;
    else if (!inSingle && !inDouble) {
      if (ch === '(' || ch === '[') depth++;
      else if (ch === ')' || ch === ']') depth--;
      else if (depth === 0 && str.slice(i, i + op.length) === op) {
        parts.push(current.trim());
        current = '';
        i += op.length - 1;
        continue;
      }
    }
    current += ch;
  }
  if (parts.length > 0) {
    parts.push(current.trim());
    return parts;
  }
  return null;
}

function evalCond(condStr, ctx) {
  const trimmed = condStr.trim();
  const orParts = splitTopLevelOp(trimmed, '||');
  if (orParts) return orParts.some((p) => evalCond(p, ctx));
  const andParts = splitTopLevelOp(trimmed, '&&');
  if (andParts) return andParts.every((p) => evalCond(p, ctx));

  for (const op of ['!==', '===', '!=', '==', '=']) {
    const parts = splitTopLevelOp(trimmed, op);
    if (parts && parts.length === 2) {
      const l = evalImlExpr(parts[0], ctx);
      const r = evalImlExpr(parts[1], ctx);
      if (op === '!==') return l !== r;
      if (op === '===') return l === r;
      if (op === '!=') return l != r;
      return l == r;
    }
  }
  const evaluated = evalImlExpr(trimmed, ctx);
  return Boolean(evaluated && evaluated !== STRIP_UNDEFINED);
}

function unwrapParens(str) {
  let s = str.trim();
  while (s.startsWith('(') && s.endsWith(')')) {
    let depth = 0;
    let inSingle = false;
    let inDouble = false;
    let balanced = true;
    for (let i = 0; i < s.length; i++) {
      const ch = s[i];
      if (ch === "'" && s[i - 1] !== '\\' && !inDouble) inSingle = !inSingle;
      else if (ch === '"' && s[i - 1] !== '\\' && !inSingle) inDouble = !inDouble;
      else if (!inSingle && !inDouble) {
        if (ch === '(') depth++;
        else if (ch === ')') depth--;
        if (depth === 0 && i < s.length - 1) {
          balanced = false;
          break;
        }
      }
    }
    if (!balanced) break;
    s = s.slice(1, -1).trim();
  }
  return s;
}

function evalImlExpr(expr, ctx) {
  const trimmed = unwrapParens(expr);
  if (trimmed.startsWith('!') && !trimmed.startsWith('!=')) {
    return !evalCond(trimmed.slice(1), ctx);
  }

  for (const op of ['||', '&&', '!==', '===', '!=', '==']) {
    if (splitTopLevelOp(trimmed, op)) {
      return evalCond(trimmed, ctx);
    }
  }

  const concatParts = splitTopLevelOp(trimmed, '+');
  if (concatParts) {
    const vals = concatParts.map((p) => evalImlExpr(p, ctx));
    if (vals.every((v) => typeof v === 'number')) {
      return vals.reduce((a, b) => a + b, 0);
    }
    return vals.map((v) => (v === STRIP_UNDEFINED || v == null ? '' : String(v))).join('');
  }

  const fnMatch = trimmed.match(/^([a-zA-Z0-9_]+)\(([\s\S]*)\)$/);
  if (fnMatch) {
    const fnName = fnMatch[1];
    const rawArgs = splitTopLevelArgs(fnMatch[2]);

    if (fnName === 'ifempty') {
      const val = evalImlExpr(rawArgs[0], ctx);
      if (val !== undefined && val !== null && val !== '' && val !== STRIP_UNDEFINED) return val;
      return evalImlExpr(rawArgs[1], ctx);
    }
    if (fnName === 'if') {
      const condResult = evalCond(rawArgs[0], ctx);
      return condResult ? evalImlExpr(rawArgs[1], ctx) : evalImlExpr(rawArgs[2], ctx);
    }
    if (fnName === 'and') {
      return rawArgs.every((a) => evalCond(a, ctx));
    }
    if (fnName === 'or') {
      return rawArgs.some((a) => evalCond(a, ctx));
    }
    if (fnName === 'not') {
      return !evalCond(rawArgs[0], ctx);
    }
    if (fnName === 'equal') {
      return evalImlExpr(rawArgs[0], ctx) == evalImlExpr(rawArgs[1], ctx);
    }
    if (fnName === 'isArray') return Array.isArray(evalImlExpr(rawArgs[0], ctx));
    if (fnName === 'upper') {
      const val = evalImlExpr(rawArgs[0], ctx);
      return val === STRIP_UNDEFINED || val == null ? val : String(val).toUpperCase();
    }
    if (fnName === 'lower') {
      const val = evalImlExpr(rawArgs[0], ctx);
      return val === STRIP_UNDEFINED || val == null ? val : String(val).toLowerCase();
    }
    if (fnName === 'trim') {
      const val = evalImlExpr(rawArgs[0], ctx);
      return val === STRIP_UNDEFINED || val == null ? val : String(val).trim();
    }
    if (fnName === 'length') {
      const val = evalImlExpr(rawArgs[0], ctx);
      if (Array.isArray(val) || typeof val === 'string') return val.length;
      if (val && typeof val === 'object') return Object.keys(val).length;
      return 0;
    }
    if (fnName === 'formatDate') {
      const d = evalImlExpr(rawArgs[0], ctx);
      return (d instanceof Date ? d : new Date()).toISOString().slice(0, 10);
    }
    if (fnName === 'replace') {
      const str = String(evalImlExpr(rawArgs[0], ctx) ?? '');
      const pat = String(evalImlExpr(rawArgs[1], ctx) ?? '');
      const repl = String(evalImlExpr(rawArgs[2], ctx) ?? '');
      const regexLit = pat.match(/^\/([\s\S]+)\/([gimsuy]*)$/);
      if (regexLit) {
        return str.replace(new RegExp(regexLit[1], regexLit[2]), repl);
      }
      return str.replace(pat, repl);
    }
    if (fnName === 'split') {
      const str = String(evalImlExpr(rawArgs[0], ctx) ?? '');
      const sep = String(evalImlExpr(rawArgs[1], ctx) ?? '');
      return str.split(sep);
    }
    if (fnName === 'join') {
      const arr = evalImlExpr(rawArgs[0], ctx);
      const sep = rawArgs[1] !== undefined ? String(evalImlExpr(rawArgs[1], ctx) ?? '') : ',';
      return Array.isArray(arr) ? arr.join(sep) : '';
    }
    if (fnName === 'first') {
      const arr = evalImlExpr(rawArgs[0], ctx);
      return Array.isArray(arr) ? arr[0] : undefined;
    }
    if (fnName === 'last') {
      const arr = evalImlExpr(rawArgs[0], ctx);
      return Array.isArray(arr) ? arr[arr.length - 1] : undefined;
    }
    if (fnName === 'get') {
      const target = evalImlExpr(rawArgs[0], ctx);
      const key = evalImlExpr(rawArgs[1], ctx);
      if (Array.isArray(target) && /^\d+$/.test(String(key))) {
        const idx = Number(key);
        return idx >= 1 ? target[idx - 1] : target[0];
      }
      if (target && typeof target === 'object') {
        return getByPath(target, String(key));
      }
      return undefined;
    }
    if (fnName === 'sha256') {
      const data = String(evalImlExpr(rawArgs[0], ctx) ?? '');
      const enc = rawArgs[1] !== undefined ? String(evalImlExpr(rawArgs[1], ctx) || 'hex') : 'hex';
      const key = rawArgs[2] !== undefined ? evalImlExpr(rawArgs[2], ctx) : undefined;
      if (key !== undefined && key !== null && key !== '' && key !== STRIP_UNDEFINED) {
        return crypto.createHmac('sha256', String(key)).update(data).digest(enc);
      }
      return crypto.createHash('sha256').update(data).digest(enc);
    }
    if (fnName === 'toCollection') {
      const arr = evalImlExpr(rawArgs[0], ctx);
      const k = String(evalImlExpr(rawArgs[1], ctx) ?? 'key');
      const v = String(evalImlExpr(rawArgs[2], ctx) ?? 'value');
      if (!Array.isArray(arr)) return {};
      const out = {};
      for (const entry of arr) if (entry && entry[k]) out[entry[k]] = entry[v];
      return out;
    }
  }
  return getByPath(ctx, trimmed);
}

function resolveIml(template, ctx) {
  if (template === null || template === undefined) return template;
  if (typeof template === 'string') {
    const exactMatch = template.match(/^\{\{([\s\S]+?)\}\}$/);
    if (exactMatch && !template.slice(2, -2).includes('{{')) {
      return evalImlExpr(exactMatch[1], ctx);
    }
    return template.replace(/\{\{([\s\S]+?)\}\}/g, (_, expr) => {
      const v = evalImlExpr(expr, ctx);
      return v === STRIP_UNDEFINED || v === undefined || v === null ? '' : String(v);
    });
  }
  if (Array.isArray(template)) {
    return template
      .map((item) => resolveIml(item, ctx))
      .filter((item) => item !== STRIP_UNDEFINED && item !== undefined);
  }
  if (typeof template === 'object') {
    const out = {};
    for (const [k, v] of Object.entries(template)) {
      const resolved = resolveIml(v, ctx);
      if (resolved !== STRIP_UNDEFINED && resolved !== undefined) out[k] = resolved;
    }
    return out;
  }
  return template;
}

const baseIml = loadIml('base.imljson');

async function executeIml(comm, context) {
  const baseUrl = resolveIml(baseIml.baseUrl, context);
  const baseHeaders = resolveIml(baseIml.headers, context);
  const rawUrl = resolveIml(comm.url, context);
  const fullUrl = rawUrl.startsWith('http')
    ? new URL(rawUrl)
    : new URL(`${baseUrl}${rawUrl.startsWith('/') ? '' : '/'}${rawUrl}`);

  const qs = resolveIml(comm.qs || {}, context);
  for (const [k, v] of Object.entries(qs || {})) {
    if (v !== undefined && v !== null && v !== '' && v !== STRIP_UNDEFINED) {
      fullUrl.searchParams.set(k, String(v));
    }
  }

  const modHeaders = resolveIml(comm.headers || {}, context);
  const headers = { ...baseHeaders, ...modHeaders };
  const method = String(resolveIml(comm.method || 'GET', context)).toUpperCase();

  let fetchBody;
  if (comm.body !== undefined && !['GET', 'HEAD'].includes(method)) {
    const resolvedBody = resolveIml(comm.body, context);
    if (resolvedBody !== undefined && resolvedBody !== STRIP_UNDEFINED) {
      headers['Content-Type'] = 'application/json';
      fetchBody = JSON.stringify(resolvedBody);
    }
  }

  const res = await fetch(fullUrl.toString(), { method, headers, body: fetchBody });
  const isBuffer = comm.response?.type === 'buffer';
  let body;
  if (isBuffer) {
    body = Buffer.from(await res.arrayBuffer());
  } else {
    const txt = await res.text();
    try {
      body = txt ? JSON.parse(txt) : {};
    } catch {
      body = txt;
    }
  }

  const respHeaders = {};
  res.headers.forEach((v, k) => {
    respHeaders[k] = v;
  });

  const respCtx = { ...context, body, statusCode: res.status, headers: respHeaders };

  if (!res.ok) {
    const errSpec = comm.response?.error || baseIml.response?.error || {};
    const statusErr = errSpec[String(res.status)];
    const mappedError = statusErr
      ? {
          type: statusErr.type || 'RuntimeError',
          message: resolveIml(statusErr.message, respCtx),
        }
      : {
          type: 'RuntimeError',
          message: resolveIml(errSpec.message || '{{statusCode}}', respCtx),
        };
    return { status: res.status, ok: false, rawBody: body, error: mappedError, respCtx, requestUrl: fullUrl.toString() };
  }

  let output = body;
  const respSpec = comm.response || baseIml.response;
  if (respSpec) {
    if (respSpec.iterate) {
      const arr = resolveIml(respSpec.iterate, respCtx);
      output = (Array.isArray(arr) ? arr : []).map((item) =>
        resolveIml(respSpec.output || '{{item}}', { ...respCtx, item })
      );
    } else if (respSpec.output) {
      output = resolveIml(respSpec.output, respCtx);
    }
  }
  return { status: res.status, ok: true, rawBody: body, output, respCtx, requestUrl: fullUrl.toString() };
}

const SYNTH_API_KEY = 'api_test_make_local_e2e_key';
const SYNTH_COMPANY_ID = 'comp_make_local_001';
const SYNTH_NIP = '5261040828';
const SUPPORTED_EVENTS = [
  'invoice.created',
  'invoice.paid',
  'invoice.status_changed',
  'invoice.overdue',
  'invoice.ksef_sent',
  'invoice.ksef_accepted',
  'invoice.ksef_error',
  'invoice.ksef_status_updated',
  'payment.created',
  'order.created',
  'order.status_changed',
  'client.created',
  'client.updated',
  'product.stock_low',
  'warehouse.stock_changed',
];

function createStrictNestServer() {
  const state = {
    webhooks: new Map(),
    clients: [],
    products: [
      {
        id: 'prod_001',
        name: 'Make Automation Pro',
        code: 'SKU-MAKE-01',
        eanCode: '5901234567890',
        unit: 'szt.',
        priceNet: 200,
        priceGross: 246,
        tax: 23,
        taxCode: null,
        currency: 'PLN',
        service: false,
        stockLevel: 15,
      },
    ],
    invoices: [],
    idempotencyMap: new Map(),
    lastRequest: null,
  };

  function containsForbiddenLiteral(val) {
    if (typeof val === 'string') {
      return val === 'omit' || val === 'undefined';
    }
    if (Array.isArray(val)) {
      return val.some((item) => containsForbiddenLiteral(item));
    }
    if (val && typeof val === 'object') {
      return Object.values(val).some((v) => containsForbiddenLiteral(v));
    }
    return false;
  }

  function sendJson(res, status, data) {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(data));
  }

  function readJson(req) {
    return new Promise((resolve, reject) => {
      let raw = '';
      req.on('data', (chunk) => (raw += chunk));
      req.on('end', () => {
        try {
          resolve(raw ? JSON.parse(raw) : {});
        } catch (err) {
          reject(err);
        }
      });
    });
  }

  const server = http.createServer(async (req, res) => {
    const url = new URL(req.url, 'http://127.0.0.1');
    const pathname = url.pathname;
    const method = req.method;

    if (pathname.includes('/api/v1/api/v1')) {
      return sendJson(res, 400, { message: `Double /api/v1 prefix detected: ${pathname}` });
    }

    for (const [k, v] of url.searchParams.entries()) {
      if (containsForbiddenLiteral(v)) {
        return sendJson(res, 400, { message: `Forbidden literal in query param ${k}: ${v}` });
      }
    }
    if (containsForbiddenLiteral(req.headers['x-company-id'])) {
      return sendJson(res, 400, {
        message: `Forbidden literal in x-company-id header: ${req.headers['x-company-id']}`,
      });
    }

    let parsedReqBody;
    if (!['GET', 'HEAD', 'DELETE'].includes(method)) {
      parsedReqBody = await readJson(req);
      if (containsForbiddenLiteral(parsedReqBody)) {
        return sendJson(res, 400, { message: 'Forbidden literal "omit" or "undefined" in request body' });
      }
    }
    state.lastRequest = {
      method,
      pathname,
      searchParams: Object.fromEntries(url.searchParams.entries()),
      headers: { ...req.headers },
      body: parsedReqBody,
    };

    if (pathname === '/api/v1/test-error/429') {
      return sendJson(res, 429, { message: 'Rate limit exceeded' });
    }
    if (pathname === '/api/v1/test-error/503') {
      return sendJson(res, 503, { message: 'Maintenance window' });
    }

    const apiKey = req.headers['x-api-key'];
    const companyId = req.headers['x-company-id'] || SYNTH_COMPANY_ID;
    if (apiKey !== SYNTH_API_KEY) {
      return sendJson(res, 401, { statusCode: 401, message: 'Invalid API token' });
    }
    if (req.headers['user-agent'] !== 'FinvoMakeApp/1.0') {
      return sendJson(res, 400, { message: 'Missing FinvoMakeApp/1.0 User-Agent' });
    }

    if (method === 'GET' && pathname === '/api/v1/integrations/ping') {
      return sendJson(res, 200, {
        ok: true,
        serverTime: new Date().toISOString(),
        company: {
          id: companyId,
          name: 'Finvo Local Test Sp. z o.o.',
          taxNo: SYNTH_NIP,
          country: 'PL',
          vatSettlement: 'MONTHLY',
          ksefEnabled: true,
          ksefEnvironment: 'test',
          defaultCurrency: 'PLN',
        },
        numberingPatterns: [
          {
            id: 'pat_001',
            invoiceKind: 'VAT',
            pattern: 'FV/{YYYY}/{MM}/{NNN}',
            prefix: 'FV',
            isActive: true,
          },
        ],
        templates: [{ id: 'tpl_001', name: 'Modern Blue', isDefault: true }],
        warehouses: [{ id: 'wh_001', name: 'Magazyn Główny', kind: 'main' }],
        bankAccounts: [
          {
            id: 'ba_001',
            name: 'mBank PLN',
            accountNumber: 'PL61109010140000071219812874',
            currency: 'PLN',
            isPrimary: true,
          },
        ],
        vatRates: [{ code: '23', rate: 23, name: '23%' }],
      });
    }

    if (method === 'GET' && pathname === '/api/v1/webhooks/events/supported') {
      return sendJson(res, 200, { events: SUPPORTED_EVENTS });
    }

    if (method === 'POST' && pathname === '/api/v1/webhooks') {
      const body = parsedReqBody || {};
      if (!body.url || !body.events) {
        return sendJson(res, 400, { message: 'url and events are required' });
      }
      const eventsStr = Array.isArray(body.events) ? body.events.join(',') : String(body.events);
      const id = `wh_${state.webhooks.size + 1}`;
      const record = {
        id,
        companyId,
        url: body.url,
        events: eventsStr,
        isActive: body.isActive ?? true,
        hasSecret: true,
        secret: body.secret || 'whsec_generated_123',
        createdAt: new Date().toISOString(),
        updatedAt: new Date().toISOString(),
      };
      state.webhooks.set(id, record);
      return sendJson(res, 201, record);
    }

    const whDeleteMatch = pathname.match(/^\/api\/v1\/webhooks\/([^/]+)$/);
    if (method === 'DELETE' && whDeleteMatch) {
      const id = whDeleteMatch[1];
      if (!state.webhooks.has(id)) {
        return sendJson(res, 404, { message: 'Webhook not found' });
      }
      state.webhooks.delete(id);
      return sendJson(res, 200, { ok: true });
    }

    if (method === 'POST' && pathname === '/api/v1/clients') {
      const body = parsedReqBody || {};
      if ('bankAccount' in body || 'notes' in body) {
        return sendJson(res, 400, { message: 'Unsupported client DTO field (bankAccount/notes)' });
      }
      if (!body.name) {
        return sendJson(res, 400, { message: 'name is required' });
      }
      const client = {
        id: `cli_${state.clients.length + 1}`,
        name: body.name,
        shortcut: body.shortcut || null,
        taxNo: body.taxNo || null,
        regon: body.regon || null,
        krs: body.krs || null,
        email: body.email || null,
        phone: body.phone || null,
        street: body.street || null,
        postCode: body.postCode || null,
        city: body.city || null,
        country: body.country || 'PL',
        isCompany: body.isCompany ?? true,
        company: body.isCompany ?? true,
        entityType: body.entityType || 'COMPANY',
        externalId: body.externalId || null,
      };
      state.clients.push(client);
      return sendJson(res, 201, client);
    }

    if (method === 'GET' && pathname === '/api/v1/clients') {
      const nameFilter = url.searchParams.get('name')?.toLowerCase();
      const taxNoFilter = url.searchParams.get('tax_no');
      const emailFilter = url.searchParams.get('email')?.toLowerCase();
      const shortcutFilter = url.searchParams.get('shortcut')?.toLowerCase();
      const items = state.clients.filter((c) => {
        if (nameFilter && !c.name.toLowerCase().includes(nameFilter)) return false;
        if (taxNoFilter && c.taxNo !== taxNoFilter) return false;
        if (emailFilter && c.email?.toLowerCase() !== emailFilter) return false;
        if (shortcutFilter && !c.shortcut?.toLowerCase().includes(shortcutFilter)) return false;
        return true;
      });
      return sendJson(res, 200, {
        page: 1,
        per_page: Number(url.searchParams.get('per_page') || 20),
        total: items.length,
        items,
        clients: items,
        data: items,
      });
    }

    const nipMatch = pathname.match(/^\/api\/v1\/clients\/lookup\/nip\/([0-9]{10})$/);
    if (method === 'GET' && nipMatch) {
      const nip = nipMatch[1];
      return sendJson(res, 200, {
        found: true,
        isValid: true,
        created: false,
        client: null,
        data: {
          name: 'GUS Verified Corp Sp. z o.o.',
          taxNo: nip,
          nip,
          regon: '012100784',
          krs: '0000028860',
          legalForm: 'SP_Z_OO',
          street: 'ul. Świętokrzyska 12',
          postCode: '00-916',
          postalCode: '00-916',
          city: 'Warszawa',
          country: 'PL',
          fullAddress: 'ul. Świętokrzyska 12, 00-916 Warszawa',
          statusVat: 'Czynny',
          vatStatus: 'Czynny',
          accountNumbers: ['61109010140000071219812874'],
          sources: ['KRS', 'MF', 'GUS'],
        },
      });
    }

    if (method === 'GET' && pathname === '/api/v1/products') {
      const code = url.searchParams.get('code');
      const name = url.searchParams.get('name')?.toLowerCase();
      const isService = url.searchParams.get('isService');
      const items = state.products.filter((p) => {
        if (code && p.code !== code) return false;
        if (name && !p.name.toLowerCase().includes(name)) return false;
        if (isService === 'true' && !p.service) return false;
        if (isService === 'false' && p.service) return false;
        return true;
      });
      return sendJson(res, 200, {
        page: 1,
        per_page: Number(url.searchParams.get('per_page') || 20),
        total: items.length,
        items,
      });
    }

    if (method === 'POST' && pathname === '/api/v1/integrations/orders/invoice') {
      const body = parsedReqBody || {};
      if (body.options) {
        const forbidden = ['syncClient', 'deductStock', 'numberingPatternId', 'warehouseId', 'autoSendEmail', 'autoSendKsef'];
        for (const key of forbidden) {
          if (key in body.options) {
            return sendJson(res, 400, { message: `Forbidden/unknown EcommerceInvoiceOptionsDto key: ${key}` });
          }
        }
      }
      const key = `${body.externalSource}:${body.externalId}:${body.kind || 'VAT'}`;
      if (state.idempotencyMap.has(key)) {
        const existing = state.idempotencyMap.get(key);
        return sendJson(res, 201, {
          ...existing,
          invoice: existing,
          idempotent: true,
          idempotentReplay: true,
          downloadPdfUrl: `/api/v1/invoices/${existing.id}.pdf`,
          publicPdfUrl: `/api/v1/invoice/${existing.token}.pdf`,
        });
      }
      const inv = {
        id: `inv_${state.invoices.length + 1}`,
        number: `FV/2026/12/00${state.invoices.length + 1}`,
        kind: body.kind || 'VAT',
        status: body.status || 'ISSUED',
        issueDate: body.issueDate || '2026-12-06',
        sellDate: body.sellDate || '2026-12-06',
        paymentTo: body.paymentTo || '2026-12-13',
        priceNet: 200,
        priceTax: 46,
        priceGross: 246,
        paidAmount: body.status === 'PAID' ? 246 : 0,
        amountDue: body.status === 'PAID' ? 0 : 246,
        currency: body.currency || 'PLN',
        buyerName: body.buyer?.name || 'Klient detaliczny',
        buyerTaxNo: body.buyer?.taxNo || null,
        oid: body.externalOrderNumber || body.externalId,
        externalSource: body.externalSource,
        externalId: body.externalId,
        fromInvoiceId: body.fromInvoiceId || null,
        ksefStatus: null,
        token: `tok_${state.invoices.length + 1}`,
      };
      state.invoices.unshift(inv);
      state.idempotencyMap.set(key, inv);
      return sendJson(res, 201, {
        ...inv,
        invoice: inv,
        idempotent: false,
        idempotentReplay: false,
        downloadPdfUrl: `/api/v1/invoices/${inv.id}.pdf`,
        publicPdfUrl: `/api/v1/invoice/${inv.token}.pdf`,
      });
    }

    if (method === 'POST' && pathname === '/api/v1/integrations/orders/refund') {
      const body = parsedReqBody || {};
      if ('options' in body) {
        return sendJson(res, 400, { message: 'CreateEcommerceRefundDto does not accept options' });
      }
      if (Array.isArray(body.refundedItems)) {
        for (const item of body.refundedItems) {
          if ('unitPriceGross' in item) {
            return sendJson(res, 400, { message: 'EcommerceRefundItemDto uses refundedGrossAmount, not unitPriceGross' });
          }
        }
      }
      const key = `${body.externalSource}:refund_${body.externalRefundId}:CORRECTION`;
      if (state.idempotencyMap.has(key)) {
        const existing = state.idempotencyMap.get(key);
        return sendJson(res, 201, {
          ...existing,
          invoice: existing,
          idempotent: true,
          idempotentReplay: true,
          downloadPdfUrl: `/api/v1/invoices/${existing.id}.pdf`,
          publicPdfUrl: `/api/v1/invoice/${existing.token}.pdf`,
        });
      }
      const orig = state.invoices.find(
        (i) => i.externalSource === body.externalSource && i.externalId === body.externalOrderId
      );
      const corr = {
        id: `inv_${state.invoices.length + 1}`,
        number: `KOR/2026/12/00${state.invoices.length + 1}`,
        kind: 'CORRECTION',
        status: 'ISSUED',
        issueDate: body.issueDate || '2026-12-06',
        fromInvoiceId: orig?.id || body.originalInvoiceId || 'inv_1',
        correctedInvoiceNumber: orig?.number || 'FV/2026/12/001',
        priceNet: 0,
        priceTax: 0,
        priceGross: 0,
        correctionDiffNet: -200,
        correctionDiffTax: -46,
        correctionDiffGross: -246,
        currency: 'PLN',
        token: `tok_kor_${state.invoices.length + 1}`,
      };
      state.invoices.unshift(corr);
      state.idempotencyMap.set(key, corr);
      return sendJson(res, 201, {
        ...corr,
        invoice: corr,
        idempotent: false,
        idempotentReplay: false,
        downloadPdfUrl: `/api/v1/invoices/${corr.id}.pdf`,
        publicPdfUrl: `/api/v1/invoice/${corr.token}.pdf`,
      });
    }

    if (method === 'POST' && pathname === '/api/v1/invoices') {
      const body = parsedReqBody || {};
      if ('numberingPatternId' in body) {
        return sendJson(res, 400, { message: 'CreateInvoiceDto does not have numberingPatternId' });
      }
      if (!Array.isArray(body.positions) || typeof body.positions[0]?.tax !== 'number') {
        return sendJson(res, 400, { message: 'positions[].tax must be numeric' });
      }
      const inv = {
        id: `inv_${state.invoices.length + 1}`,
        number: `FV/2026/12/00${state.invoices.length + 1}`,
        kind: body.kind || 'VAT',
        status: body.status || 'ISSUED',
        issueDate: body.issueDate || '2026-12-06',
        sellDate: body.sellDate || '2026-12-06',
        paymentTo: body.paymentTo || '2026-12-20',
        priceNet: 1000,
        priceTax: 230,
        priceGross: 1230,
        paidAmount: 0,
        amountDue: 1230,
        currency: body.currency || 'PLN',
        buyerName: body.buyerName,
        buyerTaxNo: body.buyerTaxNo || null,
        token: `tok_std_${state.invoices.length + 1}`,
      };
      state.invoices.unshift(inv);
      return sendJson(res, 201, inv);
    }

    if (method === 'GET' && pathname === '/api/v1/invoices') {
      const status = url.searchParams.get('status');
      const kinds = url.searchParams.get('kinds');
      const search = url.searchParams.get('search')?.toLowerCase();
      const items = state.invoices.filter((i) => {
        if (status && i.status !== status) return false;
        if (kinds && i.kind !== kinds) return false;
        if (
          search &&
          !i.number?.toLowerCase().includes(search) &&
          !i.buyerName?.toLowerCase().includes(search)
        ) {
          return false;
        }
        return true;
      });
      return sendJson(res, 200, {
        page: 1,
        per_page: Number(url.searchParams.get('per_page') || 20),
        total: items.length,
        items,
        invoices: items,
        data: items,
      });
    }

    const pdfMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\.pdf$/);
    if (method === 'GET' && pdfMatch) {
      const pdfBytes = Buffer.from(
        '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n',
        'ascii'
      );
      res.writeHead(200, {
        'Content-Type': 'application/pdf',
        'Content-Disposition': `attachment; filename="invoice-${pdfMatch[1]}.pdf"`,
      });
      return res.end(pdfBytes);
    }

    const statusMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\/change_status$/);
    if (method === 'POST' && statusMatch) {
      const body = parsedReqBody || {};
      const inv = state.invoices.find((i) => i.id === statusMatch[1]);
      if (!inv) return sendJson(res, 404, { message: 'Invoice not found' });
      inv.status = body.status;
      if (body.paidAmount !== undefined) inv.paidAmount = body.paidAmount;
      if (body.paidAt !== undefined) inv.paidAt = body.paidAt;
      inv.amountDue = Math.max(0, (inv.priceGross || 0) - (inv.paidAmount || 0));
      return sendJson(res, 201, inv);
    }

    const ksefMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\/ksef\/send$/);
    if (method === 'POST' && ksefMatch) {
      const body = parsedReqBody || {};
      return sendJson(res, 200, {
        success: true,
        referenceNumber: `KSEF-REF-${ksefMatch[1]}`,
        sessionReference: body.offlineMode ? 'OFFLINE' : 'SESS-2026-001',
        ksefStatus: 'SENT',
        message: 'Invoice sent to KSeF successfully',
      });
    }

    const emailMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\/send_by_email$/);
    if (method === 'POST' && emailMatch) {
      const body = parsedReqBody || {};
      if (!body.email_to) {
        return sendJson(res, 201, { ok: false, error: 'Missing buyer email' });
      }
      return sendJson(res, 201, { ok: true });
    }

    if (method === 'GET' && pathname === '/api/v1/company') {
      return sendJson(res, 200, {
        id: companyId,
        name: 'Finvo Local Test Sp. z o.o.',
        taxNo: SYNTH_NIP,
      });
    }

    return sendJson(res, 404, { message: `Unhandled route: ${method} ${pathname}` });
  });
  server.getLastRequest = () => state.lastRequest;
  return server;
}

async function main() {
  console.log('========================================================================');
  console.log(' Make.com Finvo App - Local 127.0.0.1:0 E2E Suite (1:1 Backend Check)');
  console.log('========================================================================\n');

  const server = createStrictNestServer();
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const addr = server.address();
  const baseHost = `http://127.0.0.1:${addr.port}`;
  console.log(`Local mock NestJS server listening at ${baseHost}\n`);

  const ctx = {
    connection: {
      apiKey: SYNTH_API_KEY,
      companyId: SYNTH_COMPANY_ID,
      baseUrl: baseHost,
    },
  };

  try {
    console.log('1. [Connection, baseUrl Normalization & Error Mapping]');
    const connIml = loadIml('connections/finvo-api-key.imljson');
    for (const candidateBaseUrl of [baseHost, `${baseHost}/`, `${baseHost}/api/v1`, `${baseHost}/api/v1/`]) {
      const connExec = await executeIml(connIml.communication, {
        connection: { apiKey: SYNTH_API_KEY, companyId: SYNTH_COMPANY_ID, baseUrl: candidateBaseUrl },
        parameters: { apiKey: SYNTH_API_KEY, companyId: SYNTH_COMPANY_ID, baseUrl: candidateBaseUrl },
      });
      assert(
        connExec.status === 200 &&
          connExec.requestUrl === `${baseHost}/api/v1/integrations/ping` &&
          !connExec.requestUrl.includes('/api/v1/api/v1'),
        `Connection baseUrl normalized for "${candidateBaseUrl}"`,
        connExec.requestUrl
      );
    }

    const pingViaBaseWithApiV1 = await executeIml(
      { url: '/company', method: 'GET' },
      { connection: { apiKey: SYNTH_API_KEY, companyId: SYNTH_COMPANY_ID, baseUrl: `${baseHost}/api/v1` } }
    );
    assert(
      pingViaBaseWithApiV1.status === 200 &&
        pingViaBaseWithApiV1.requestUrl === `${baseHost}/api/v1/company`,
      'base.imljson normalizes connection.baseUrl with trailing /api/v1 (zero double /api/v1/api/v1)',
      pingViaBaseWithApiV1.requestUrl
    );

    const connExec = await executeIml(connIml.communication, {
      ...ctx,
      parameters: { apiKey: SYNTH_API_KEY, companyId: SYNTH_COMPANY_ID, baseUrl: baseHost },
    });
    const isValid = resolveIml(connIml.communication.response.valid, connExec.respCtx);
    const uid = resolveIml(connIml.communication.response.uid, connExec.respCtx);
    const metadata = resolveIml(connIml.communication.response.metadata, connExec.respCtx);
    assert(
      connExec.status === 200 && isValid === true && uid === SYNTH_COMPANY_ID,
      'Connection response.valid === true and uid matches',
      `valid=${isValid}, uid=${uid}`
    );
    assert(
      connIml.communication.response.info === undefined &&
        metadata?.type === 'text' &&
        metadata?.value === `Finvo Local Test Sp. z o.o. (NIP: ${SYNTH_NIP})`,
      'Connection response.metadata.value resolves without legacy response.info',
      metadata?.value
    );

    const connNoCompanyExec = await executeIml(connIml.communication, {
      connection: { apiKey: SYNTH_API_KEY, baseUrl: baseHost },
      parameters: { apiKey: SYNTH_API_KEY, baseUrl: baseHost },
    });
    assert(
      connNoCompanyExec.status === 200,
      'Connection without companyId strips optional x-company-id (no "omit" or "undefined" sent)'
    );

    const err401 = await executeIml(
      { url: '/integrations/ping', method: 'GET' },
      { connection: { apiKey: 'api_invalid', baseUrl: baseHost } }
    );
    assert(err401.error?.type === 'InvalidAccessTokenError', 'HTTP 401 maps to InvalidAccessTokenError');
    const err429 = await executeIml({ url: '/test-error/429', method: 'GET' }, ctx);
    assert(err429.error?.type === 'RateLimitError', 'HTTP 429 maps to RateLimitError');
    const err503 = await executeIml({ url: '/test-error/503', method: 'GET' }, ctx);
    assert(err503.error?.type === 'ConnectionError', 'HTTP 503 maps to ConnectionError');

    console.log('\n2. [RPCs]');
    const tplRes = await executeIml(loadIml('rpcs/rpcListTemplates.imljson'), ctx);
    assert(tplRes.output?.[0]?.value === 'tpl_001', 'rpcListTemplates maps template dropdown');
    const patRes = await executeIml(loadIml('rpcs/rpcListNumberingPatterns.imljson'), ctx);
    assert(patRes.output?.[0]?.label === 'VAT (FV/{YYYY}/{MM}/{NNN})', 'rpcListNumberingPatterns maps invoiceKind & pattern');
    const whRes = await executeIml(loadIml('rpcs/rpcListWarehouses.imljson'), ctx);
    assert(whRes.output?.[0]?.label === 'Magazyn Główny (main)', 'rpcListWarehouses maps name & kind');
    const bankRes = await executeIml(loadIml('rpcs/rpcListBankAccounts.imljson'), ctx);
    assert(bankRes.output?.[0]?.value === 'ba_001', 'rpcListBankAccounts maps bank accounts');
    const evRes = await executeIml(loadIml('rpcs/rpcListSupportedEvents.imljson'), ctx);
    assert(evRes.output?.length === 15, 'rpcListSupportedEvents returns 15 events');

    console.log('\n3. [Webhooks, HMAC-SHA256 & Instant Triggers]');
    const hookIml = loadIml('webhooks/finvo-webhook.imljson');
    const attachRes = await executeIml(hookIml.attach, {
      ...ctx,
      webhook: { url: 'https://hook.eu2.make.com/unit-test' },
      parameters: { events: ['invoice.created', 'invoice.ksef_accepted'], secret: 'whsec_test_123' },
    });
    const hookData = resolveIml(hookIml.attach.response.data, attachRes.respCtx);
    assert(
      attachRes.status === 201 &&
        Boolean(hookData.externalHookId) &&
        hookData.secret === 'whsec_test_123',
      'Webhook attach POST /webhooks saves both externalHookId and secret',
      `id=${hookData.externalHookId}, secretPresent=${Boolean(hookData.secret)}`
    );

    const invWebhookBody = {
      event: 'invoice.ksef_accepted',
      delivered_at: '2026-12-06T10:00:00.000Z',
      payload: {
        id: 'inv_1',
        invoiceId: 'inv_1',
        companyId: SYNTH_COMPANY_ID,
        number: 'FV/2026/12/001',
        kind: 'VAT',
        status: 'PAID',
        priceNet: 200,
        priceTax: 46,
        priceGross: 246,
        paidAmount: 246,
        currency: 'PLN',
        buyerName: 'Test Buyer',
        ksefNumber: '5261040828-20261206-AAA111-99',
        ksefStatus: 'ACCEPTED',
      },
    };
    const rawWebhookPayload = JSON.stringify(invWebhookBody);
    const ts = 1796551200;
    const validHmacHex = crypto
      .createHmac('sha256', hookData.secret)
      .update(`${ts}.${rawWebhookPayload}`)
      .digest('hex');
    const validSigHeader = `t=${ts},v1=${validHmacHex}`;
    const tamperedSigHeader = `t=${ts},v1=${'0'.repeat(64)}`;

    const verifyExpr =
      hookIml.communication?.condition ??
      hookIml.communication?.response?.valid ??
      hookIml.communication?.valid;
    assert(verifyExpr !== undefined, 'Webhook communication defines HMAC condition/valid expression');

    const baseHookCtx = {
      ...ctx,
      body: invWebhookBody,
      rawBody: rawWebhookPayload,
      webhook: { externalHookId: hookData.externalHookId, secret: hookData.secret },
      parameters: { secret: hookData.secret },
    };
    const validVerifyResult = resolveIml(verifyExpr, {
      ...baseHookCtx,
      headers: {
        'x-webhook-timestamp': String(ts),
        'x-webhook-signature': validSigHeader,
        'X-Webhook-Signature': validSigHeader,
      },
    });
    assert(
      Boolean(validVerifyResult) === true,
      'Webhook HMAC-SHA256 t=<ts>,v1=<hex> verification PASSES on valid signature'
    );

    const tamperedSigResult = resolveIml(verifyExpr, {
      ...baseHookCtx,
      headers: {
        'x-webhook-timestamp': String(ts),
        'x-webhook-signature': tamperedSigHeader,
        'X-Webhook-Signature': tamperedSigHeader,
      },
    });
    assert(
      Boolean(tamperedSigResult) === false,
      'Webhook HMAC-SHA256 verification FAILS CLOSED on tampered signature'
    );

    const tamperedBodyResult = resolveIml(verifyExpr, {
      ...baseHookCtx,
      rawBody: `${rawWebhookPayload} `,
      headers: {
        'x-webhook-timestamp': String(ts),
        'x-webhook-signature': validSigHeader,
        'X-Webhook-Signature': validSigHeader,
      },
    });
    assert(
      Boolean(tamperedBodyResult) === false,
      'Webhook HMAC-SHA256 verification FAILS CLOSED on tampered rawBody'
    );

    const missingSigResult = resolveIml(verifyExpr, {
      ...baseHookCtx,
      headers: {},
    });
    assert(
      Boolean(missingSigResult) === false,
      'Webhook HMAC-SHA256 verification FAILS CLOSED on missing X-Webhook-Signature header'
    );

    const detachRes = await executeIml(hookIml.detach, {
      ...ctx,
      webhook: { externalHookId: hookData.externalHookId },
    });
    assert(detachRes.status === 200 && detachRes.rawBody?.ok === true, 'Webhook detach DELETE /webhooks/:id');

    const invTrigIml = loadIml('modules/triggers/watchInvoicesInstant.imljson');
    const invTrigOut = resolveIml(invTrigIml.communication.response.output, { body: invWebhookBody });
    assert(
      invTrigOut.event === 'invoice.ksef_accepted' &&
        invTrigOut.companyId === SYNTH_COMPANY_ID &&
        invTrigOut.payload?.priceGross === 246 &&
        invTrigOut.payload?.ksefNumber === '5261040828-20261206-AAA111-99',
      'watchInvoicesInstant maps { event, delivered_at, payload } 1:1'
    );

    const payTrigIml = loadIml('modules/triggers/watchPaymentsInstant.imljson');
    const payTrigOut = resolveIml(payTrigIml.communication.response.output, {
      body: {
        event: 'payment.created',
        delivered_at: '2026-12-06T10:01:00.000Z',
        payload: {
          paymentId: 'pay_1',
          price: 246,
          currency: 'PLN',
          invoiceIds: ['inv_1'],
          companyId: SYNTH_COMPANY_ID,
        },
      },
    });
    assert(
      payTrigOut.payload?.paymentId === 'pay_1' && payTrigOut.payload?.price === 246,
      'watchPaymentsInstant maps payment.created payload 1:1'
    );

    const stockTrigIml = loadIml('modules/triggers/watchStockInstant.imljson');
    const stockTrigOut = resolveIml(stockTrigIml.communication.response.output, {
      body: {
        event: 'product.stock_low',
        delivered_at: '2026-12-06T10:02:00.000Z',
        payload: {
          companyId: SYNTH_COMPANY_ID,
          warehouseId: 'wh_001',
          productId: 'prod_001',
          quantityOnHand: 3,
          threshold: 5,
        },
      },
    });
    assert(
      stockTrigOut.payload?.productId === 'prod_001' && stockTrigOut.payload?.quantityOnHand === 3,
      'watchStockInstant maps product.stock_low payload 1:1'
    );

    console.log('\n4. [Actions]');
    const clientAction = await executeIml(loadIml('modules/actions/createOrUpdateClient.imljson').communication, {
      ...ctx,
      parameters: {
        name: 'Klient Testowy Sp. z o.o.',
        shortcut: 'KLIENT-1',
        taxNo: SYNTH_NIP,
        email: 'klient@example.pl',
        city: 'Warszawa',
        postCode: '00-001',
        country: 'PL',
        isCompany: true,
        entityType: 'COMPANY',
      },
    });
    assert(clientAction.status === 201 && Boolean(clientAction.output?.id), 'createOrUpdateClient POST /clients');

    const minimalClientRes = await executeIml(loadIml('modules/actions/createOrUpdateClient.imljson').communication, {
      ...ctx,
      parameters: { name: 'Minimal Client Sp. z o.o.' },
    });
    const minClientReq = server.getLastRequest();
    assert(
      minimalClientRes.status === 201 &&
        Object.keys(minClientReq.body).length === 2 &&
        minClientReq.body.name === 'Minimal Client Sp. z o.o.' &&
        minClientReq.body.country === 'PL',
      'undefined parameter stripping omits all unset optional fields from JSON body',
      `keys=[${Object.keys(minClientReq.body).join(',')}]`
    );

    const nipRes = await executeIml(loadIml('modules/actions/lookupCompanyByNip.imljson').communication, {
      ...ctx,
      parameters: { nip: SYNTH_NIP, autoCreate: false },
    });
    assert(nipRes.status === 200 && nipRes.output?.taxNo === SYNTH_NIP, 'lookupCompanyByNip GET /clients/lookup/nip/:nip');

    const ecomParams = {
      externalSource: 'shopify',
      externalId: 'shop_ord_101',
      externalOrderNumber: '#101',
      kind: 'VAT',
      status: 'PAID',
      currency: 'PLN',
      paymentMethod: 'ONLINE',
      buyer: { name: 'Klient Testowy Sp. z o.o.', taxNo: SYNTH_NIP, email: 'klient@example.pl', country: 'PL' },
      items: [{ name: 'Make Automation Pro', sku: 'SKU-MAKE-01', quantity: 1, unitPriceGross: 246, tax: 23 }],
      options: { templateId: 'tpl_001', bankAccountId: 'ba_001', autoCreateClient: true, deductWarehouseStock: false },
    };
    const ecomComm = loadIml('modules/actions/createEcommerceOrderInvoice.imljson').communication;
    const ecom1 = await executeIml(ecomComm, { ...ctx, parameters: ecomParams });
    const ecom2 = await executeIml(ecomComm, { ...ctx, parameters: ecomParams });
    assert(
      ecom1.status === 201 && ecom1.output?.idempotent === false && ecom1.output?.priceGross === 246,
      'createEcommerceOrderInvoice [1st call] creates invoice'
    );
    assert(
      ecom2.status === 201 && ecom2.output?.id === ecom1.output?.id && ecom2.output?.idempotentReplay === true,
      'createEcommerceOrderInvoice [2nd call] replays idempotently'
    );

    const refundComm = loadIml('modules/actions/createEcommerceOrderRefund.imljson').communication;
    const refundRes = await executeIml(refundComm, {
      ...ctx,
      parameters: {
        externalSource: 'shopify',
        externalOrderId: 'shop_ord_101',
        externalRefundId: 'shop_ref_101',
        isFullRefund: false,
        refundedItems: [{ sku: 'SKU-MAKE-01', refundedQuantity: 1, refundedGrossAmount: 246, tax: 23 }],
      },
    });
    assert(
      refundRes.status === 201 && refundRes.output?.kind === 'CORRECTION' && refundRes.output?.fromInvoiceId === ecom1.output?.id,
      'createEcommerceOrderRefund creates CORRECTION linked to original invoice'
    );

    const magentoInv = await executeIml(ecomComm, {
      ...ctx,
      parameters: {
        externalSource: 'magento',
        externalId: 'mag_ord_201',
        externalOrderNumber: '000000201',
        buyer: { name: 'Magento Klient Sp. z o.o.', country: 'PL' },
        items: [{ name: 'Magento Product', sku: 'SKU-MAKE-01', quantity: 1, unitPriceGross: 246, tax: 23 }],
      },
    });
    assert(
      magentoInv.status === 201 && magentoInv.output?.externalSource === 'magento',
      'createEcommerceOrderInvoice supports externalSource="magento" and strips undefined optional fields'
    );
    const magentoRefund = await executeIml(refundComm, {
      ...ctx,
      parameters: {
        externalSource: 'magento',
        externalOrderId: 'mag_ord_201',
        externalRefundId: 'mag_cm_201',
        isFullRefund: true,
      },
    });
    assert(
      magentoRefund.status === 201 &&
        magentoRefund.output?.kind === 'CORRECTION' &&
        magentoRefund.output?.fromInvoiceId === magentoInv.output?.id,
      'createEcommerceOrderRefund supports externalSource="magento"'
    );

    const stdInvRes = await executeIml(loadIml('modules/actions/createInvoice.imljson').communication, {
      ...ctx,
      parameters: {
        kind: 'VAT',
        status: 'ISSUED',
        clientId: clientAction.output.id,
        buyerName: 'Klient Testowy Sp. z o.o.',
        buyerTaxNo: SYNTH_NIP,
        bankAccountId: 'ba_001',
        positions: [{ name: 'Usługa wdrożeniowa', quantity: 1, unit: 'usł.', priceNet: 1000, tax: 23 }],
      },
    });
    assert(
      stdInvRes.status === 201 && stdInvRes.output?.priceGross === 1230,
      'createInvoice POST /invoices returns priceGross=1230'
    );

    const statusRes = await executeIml(loadIml('modules/actions/changeInvoiceStatus.imljson').communication, {
      ...ctx,
      parameters: { invoiceId: stdInvRes.output.id, status: 'PAID', paidAmount: 1230, paidAt: '2026-12-06' },
    });
    assert(
      statusRes.status === 201 && statusRes.output?.status === 'PAID' && statusRes.output?.amountDue === 0,
      'changeInvoiceStatus POST /invoices/:id/change_status'
    );

    const pdfRes = await executeIml(loadIml('modules/actions/downloadInvoicePdf.imljson').communication, {
      ...ctx,
      parameters: { invoiceId: stdInvRes.output.id },
    });
    assert(
      pdfRes.status === 200 &&
        Buffer.isBuffer(pdfRes.output?.data) &&
        pdfRes.output.data.subarray(0, 5).toString('ascii') === '%PDF-',
      'downloadInvoicePdf GET /invoices/:id.pdf returns %PDF- buffer'
    );

    const ksefRes = await executeIml(loadIml('modules/actions/sendInvoiceToKsef.imljson').communication, {
      ...ctx,
      parameters: { invoiceId: stdInvRes.output.id, offlineMode: false },
    });
    assert(
      ksefRes.status === 200 && ksefRes.output?.success === true && ksefRes.output?.ksefStatus === 'SENT',
      'sendInvoiceToKsef POST /invoices/:id/ksef/send'
    );

    const emailRes = await executeIml(loadIml('modules/actions/sendInvoiceEmail.imljson').communication, {
      ...ctx,
      parameters: { invoiceId: stdInvRes.output.id, email: 'klient@example.pl', attachPdf: 'true' },
    });
    assert(emailRes.status === 201 && emailRes.output?.ok === true, 'sendInvoiceEmail POST /invoices/:id/send_by_email');

    const apiCallRes = await executeIml(loadIml('modules/actions/makeApiCall.imljson').communication, {
      ...ctx,
      parameters: { url: '/api/v1/company', method: 'GET', headers: [], qs: [] },
    });
    assert(
      apiCallRes.status === 200 && apiCallRes.output?.body?.id === SYNTH_COMPANY_ID,
      'makeApiCall strips /api/v1 prefix and calls GET /company'
    );

    console.log('\n5. [Searches & Polling Trigger]');
    const sInvRes = await executeIml(loadIml('modules/searches/searchInvoices.imljson').communication, {
      ...ctx,
      parameters: { status: 'PAID', limit: 50 },
    });
    assert(
      sInvRes.status === 200 && Array.isArray(sInvRes.output) && sInvRes.output.length >= 2,
      'searchInvoices returns PAID invoices'
    );

    const sInvMinimal = await executeIml(loadIml('modules/searches/searchInvoices.imljson').communication, {
      ...ctx,
      parameters: { limit: 25 },
    });
    const minSearchReq = server.getLastRequest();
    assert(
      sInvMinimal.status === 200 &&
        Object.keys(minSearchReq.searchParams).length === 1 &&
        minSearchReq.searchParams.per_page === '25',
      'undefined parameter stripping omits all unset optional query parameters',
      `qs=${JSON.stringify(minSearchReq.searchParams)}`
    );

    const sCliRes = await executeIml(loadIml('modules/searches/searchClients.imljson').communication, {
      ...ctx,
      parameters: { taxNo: SYNTH_NIP, limit: 50 },
    });
    assert(
      sCliRes.status === 200 && sCliRes.output?.[0]?.id === clientAction.output.id,
      'searchClients finds client by tax_no'
    );

    const sProdRes = await executeIml(loadIml('modules/searches/searchProducts.imljson').communication, {
      ...ctx,
      parameters: { code: 'SKU-MAKE-01', limit: 50 },
    });
    assert(
      sProdRes.status === 200 && sProdRes.output?.[0]?.eanCode === '5901234567890',
      'searchProducts finds product with eanCode'
    );

    const pollIml = loadIml('modules/triggers/watchNewInvoicesPolling.imljson');
    const pollRes = await executeIml(pollIml.communication, { ...ctx, parameters: { limit: 10 } });
    const trigMeta = resolveIml(pollIml.communication.response.trigger, {
      ...pollRes.respCtx,
      item: pollRes.output[0],
    });
    assert(
      pollRes.status === 200 && pollRes.output.length >= 3 && Boolean(trigMeta.id) && Boolean(trigMeta.date),
      'watchNewInvoicesPolling polls & extracts trigger metadata (id, date)'
    );
  } finally {
    await new Promise((resolve) => server.close(resolve));
  }

  console.log('\n========================================================================');
  console.log(` Local E2E Summary: ${passed} PASSED, ${failed} FAILED`);
  console.log('========================================================================');
  if (failed > 0) process.exit(1);
}

main().catch((err) => {
  console.error('Fatal error in local-e2e-make.mjs:', err);
  process.exit(1);
});
