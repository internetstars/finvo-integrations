import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const pkgRoot = path.resolve(__dirname, '..');
const require = createRequire(import.meta.url);

const { FinvoApi } = require(path.join(pkgRoot, 'dist/credentials/FinvoApi.credentials.js'));
const { Finvo } = require(path.join(pkgRoot, 'dist/nodes/Finvo/Finvo.node.js'));
const { FinvoTrigger } = require(path.join(pkgRoot, 'dist/nodes/Finvo/FinvoTrigger.node.js'));

const VALID_API_KEY = 'api_local_synthetic_test_key_001';
const VALID_COMPANY_ID = 'comp_local_01';

const state = {
	clients: [],
	products: [],
	invoices: Array.from({ length: 105 }, (_, idx) => ({
		id: `inv_seed_${idx + 1}`,
		number: `FV/2026/11/${String(idx + 1).padStart(3, '0')}`,
		kind: 'VAT',
		status: idx % 2 === 0 ? 'ISSUED' : 'PAID',
		priceGross: 123,
		currency: 'PLN',
	})),
	warehouseDocs: [],
	payments: [],
	orders: [],
	webhooks: [],
	ecommerceOrderInvoices: new Map(),
	ecommerceRefunds: new Map(),
	requests: [],
};

let seq = 1;
const nextId = (prefix) => `${prefix}_${seq++}`;

function readJsonBody(req) {
	return new Promise((resolve, reject) => {
		const chunks = [];
		req.on('data', (chunk) => chunks.push(chunk));
		req.on('end', () => {
			const raw = Buffer.concat(chunks).toString('utf8');
			if (!raw) return resolve({});
			try {
				resolve(JSON.parse(raw));
			} catch (err) {
				reject(err);
			}
		});
		req.on('error', reject);
	});
}

function sendJson(res, statusCode, payload) {
	const body = JSON.stringify(payload);
	res.writeHead(statusCode, {
		'Content-Type': 'application/json; charset=utf-8',
		'Content-Length': Buffer.byteLength(body),
	});
	res.end(body);
}

const server = http.createServer(async (req, res) => {
	try {
		const urlObj = new URL(req.url, 'http://127.0.0.1');
		const pathname = urlObj.pathname;
		const method = (req.method || 'GET').toUpperCase();
		const apiKey = req.headers['x-api-key'];
		const companyId = req.headers['x-company-id'];

		if (apiKey !== VALID_API_KEY) {
			return sendJson(res, 401, { statusCode: 401, message: 'Unauthorized: Invalid X-API-Key' });
		}
		if (companyId && companyId !== VALID_COMPANY_ID) {
			return sendJson(res, 401, { statusCode: 401, message: 'API token does not have access to this company' });
		}

		const body = method !== 'GET' && method !== 'HEAD' ? await readJsonBody(req) : {};
		state.requests.push({ method, pathname, query: Object.fromEntries(urlObj.searchParams), headers: req.headers, body });

		if (method === 'GET' && pathname === '/api/v1/integrations/ping') {
			return sendJson(res, 200, {
				ok: true,
				serverTime: new Date().toISOString(),
				company: {
					id: VALID_COMPANY_ID,
					name: 'Finvo Local Test Sp. z o.o.',
					taxNo: '5252445767',
					country: 'PL',
					vatSettlement: 'MONTHLY',
					ksefEnabled: true,
					ksefEnvironment: 'test',
					defaultCurrency: 'PLN',
				},
				numberingPatterns: [
					{ id: 'pat_1', invoiceKind: 'VAT', pattern: 'FV/{YYYY}/{MM}/{NNN}', prefix: 'FV', isActive: true },
				],
				templates: [{ id: 'tpl_1', name: 'Klasyczny PL', isDefault: true }],
				warehouses: [{ id: 'wh_1', name: 'Magazyn Główny', kind: 'default' }],
				bankAccounts: [
					{ id: 'ba_1', name: 'Konto PLN', accountNumber: 'PL61109010140000071219812874', currency: 'PLN', isPrimary: true },
				],
				vatRates: [{ code: '23', rate: 23, name: '23%' }],
			});
		}

		if (method === 'POST' && pathname === '/api/v1/integrations/orders/invoice') {
			assert.ok(body.externalSource && body.externalId && body.buyer && Array.isArray(body.items));
			const key = `${body.externalSource}:${body.externalId}:${body.kind || 'VAT'}`;
			if (state.ecommerceOrderInvoices.has(key)) {
				const existing = state.ecommerceOrderInvoices.get(key);
				return sendJson(res, 201, {
					...existing,
					invoice: existing,
					idempotent: true,
					idempotentReplay: true,
					downloadPdfUrl: `/api/v1/invoices/${existing.id}.pdf`,
				});
			}
			const id = nextId('inv_ecom');
			const created = {
				id,
				number: `FV/2026/11/${100 + state.invoices.length}`,
				kind: body.kind || 'VAT',
				status: body.status || 'PAID',
				currency: body.currency || 'PLN',
				priceNet: 220.0,
				priceGross: 270.6,
				buyerName: body.buyer.name,
				buyerEmail: body.buyer.email,
				externalSource: body.externalSource,
				externalId: body.externalId,
				oid: body.externalOrderNumber || body.externalId,
			};
			state.invoices.push(created);
			state.ecommerceOrderInvoices.set(key, created);
			return sendJson(res, 201, {
				...created,
				invoice: created,
				idempotent: false,
				idempotentReplay: false,
				downloadPdfUrl: `/api/v1/invoices/${created.id}.pdf`,
			});
		}

		if (method === 'POST' && pathname === '/api/v1/integrations/orders/refund') {
			const key = `${body.externalSource}:${body.externalOrderId}:${body.externalRefundId}`;
			if (state.ecommerceRefunds.has(key)) {
				const existing = state.ecommerceRefunds.get(key);
				return sendJson(res, 201, {
					...existing,
					correctionInvoice: existing,
					idempotent: true,
					idempotentReplay: true,
				});
			}
			const corr = {
				id: nextId('inv_kor'),
				number: `KOR/2026/11/${state.invoices.length + 1}`,
				kind: 'CORRECTION',
				status: 'ISSUED',
				reason: body.reason,
			};
			state.invoices.push(corr);
			state.ecommerceRefunds.set(key, corr);
			return sendJson(res, 201, {
				...corr,
				correctionInvoice: corr,
				idempotent: false,
				idempotentReplay: false,
			});
		}

		if (method === 'GET' && pathname === '/api/v1/invoices') {
			const page = Math.max(1, Number(urlObj.searchParams.get('page') || 1));
			const perPage = Math.min(100, Math.max(1, Number(urlObj.searchParams.get('per_page') || 20)));
			const statusFilter = urlObj.searchParams.get('status');
			const filtered = statusFilter
				? state.invoices.filter((inv) => inv.status === statusFilter)
				: state.invoices;
			const start = (page - 1) * perPage;
			const items = filtered.slice(start, start + perPage);
			return sendJson(res, 200, {
				page,
				per_page: perPage,
				total: filtered.length,
				items,
				invoices: items,
				data: items,
			});
		}

		if (method === 'POST' && pathname === '/api/v1/invoices') {
			const inv = {
				id: nextId('inv'),
				number: `FV/2026/11/${200 + state.invoices.length}`,
				kind: body.kind || 'VAT',
				status: body.status || 'ISSUED',
				buyerName: body.buyerName,
				buyerTaxNo: body.buyerTaxNo,
				buyerEmail: body.buyerEmail,
				priceNet: 300,
				priceGross: 369,
				currency: body.currency || 'PLN',
				income: true,
			};
			state.invoices.push(inv);
			return sendJson(res, 201, inv);
		}

		if (method === 'POST' && pathname === '/api/v1/invoices/expense') {
			const exp = {
				id: nextId('exp'),
				number: body.number,
				kind: body.kind || 'VAT',
				income: false,
				sellerName: body.sellerName || body.supplierName,
				priceNet: 100,
				priceGross: 123,
			};
			state.invoices.push(exp);
			return sendJson(res, 201, exp);
		}

		const pdfMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\.pdf$/);
		if (method === 'GET' && pdfMatch) {
			const inv = state.invoices.find((x) => x.id === pdfMatch[1]);
			if (!inv) return sendJson(res, 404, { message: 'Invoice not found' });
			assert.ok(['pl', 'en', 'de', 'fr', 'ua'].includes(urlObj.searchParams.get('lang') || 'pl'));
			const pdfBytes = Buffer.from(`%PDF-1.4\n% Finvo Synthetic PDF for ${inv.id}\n%%EOF\n`, 'utf8');
			res.writeHead(200, {
				'Content-Type': 'application/pdf',
				'Content-Disposition': `attachment; filename="invoice-${inv.id}.pdf"`,
				'Content-Length': pdfBytes.length,
			});
			return res.end(pdfBytes);
		}

		const changeStatusMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\/change_status$/);
		if (method === 'POST' && changeStatusMatch) {
			const inv = state.invoices.find((x) => x.id === changeStatusMatch[1]);
			if (!inv) return sendJson(res, 404, { message: 'Invoice not found' });
			inv.status = body.status;
			if (body.paidAmount !== undefined) inv.paidAmount = body.paidAmount;
			return sendJson(res, 201, inv);
		}

		const ksefSendMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\/ksef\/send$/);
		if (method === 'POST' && ksefSendMatch) {
			const inv = state.invoices.find((x) => x.id === ksefSendMatch[1]);
			if (!inv) return sendJson(res, 404, { message: 'Invoice not found' });
			return sendJson(res, 200, {
				success: true,
				ksefNumber: `5252445767-20261116-${inv.id.toUpperCase()}`,
				ksefStatus: 'ACCEPTED',
				offlineMode: Boolean(body.offlineMode),
				message: 'Invoice sent to KSeF',
			});
		}

		const sendEmailMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)\/send_by_email$/);
		if (method === 'POST' && sendEmailMatch) {
			const inv = state.invoices.find((x) => x.id === sendEmailMatch[1]);
			if (!inv) return sendJson(res, 404, { message: 'Invoice not found' });
			assert.ok(body.email_to, 'Expected email_to in SendByEmailDto payload');
			assert.equal('email' in body, false, 'Did not expect non-DTO "email" field');
			return sendJson(res, 201, { ok: true, to: body.email_to, subject: body.email_subject });
		}

		const getInvMatch = pathname.match(/^\/api\/v1\/invoices\/([^/]+)$/);
		if (method === 'GET' && getInvMatch) {
			const inv = state.invoices.find((x) => x.id === getInvMatch[1]);
			if (!inv) return sendJson(res, 404, { message: 'Invoice not found' });
			return sendJson(res, 200, inv);
		}

		if (method === 'GET' && pathname === '/api/v1/clients') {
			const taxNo = urlObj.searchParams.get('tax_no');
			const filtered = taxNo ? state.clients.filter((c) => c.taxNo === taxNo) : state.clients;
			return sendJson(res, 200, {
				page: 1,
				per_page: Number(urlObj.searchParams.get('per_page') || 20),
				total: filtered.length,
				items: filtered,
				clients: filtered,
				data: filtered,
			});
		}
		if (method === 'POST' && pathname === '/api/v1/clients') {
			const client = { id: nextId('cli'), ...body };
			state.clients.push(client);
			return sendJson(res, 201, client);
		}
		const lookupNipMatch = pathname.match(/^\/api\/v1\/clients\/lookup\/nip\/([^/]+)$/);
		if (method === 'GET' && lookupNipMatch) {
			return sendJson(res, 200, {
				nip: decodeURIComponent(lookupNipMatch[1]),
				name: 'Synthetic GUS Lookup Sp. z o.o.',
				statusVat: 'Czynny',
				autoCreated: urlObj.searchParams.get('auto_create') === 'true',
			});
		}
		const clientIdMatch = pathname.match(/^\/api\/v1\/clients\/([^/]+)$/);
		if (clientIdMatch && method === 'GET') {
			const client = state.clients.find((c) => c.id === clientIdMatch[1]);
			if (!client) return sendJson(res, 404, { message: 'Client not found' });
			return sendJson(res, 200, client);
		}
		if (clientIdMatch && method === 'PUT') {
			const client = state.clients.find((c) => c.id === clientIdMatch[1]);
			if (!client) return sendJson(res, 404, { message: 'Client not found' });
			Object.assign(client, body);
			return sendJson(res, 200, client);
		}

		if (method === 'GET' && pathname === '/api/v1/products') {
			const code = urlObj.searchParams.get('code');
			const filtered = code ? state.products.filter((p) => p.code === code) : state.products;
			return sendJson(res, 200, {
				page: 1,
				per_page: Number(urlObj.searchParams.get('per_page') || 20),
				total: filtered.length,
				items: filtered,
			});
		}
		if (method === 'POST' && pathname === '/api/v1/products') {
			const prod = { id: nextId('prod'), ...body };
			state.products.push(prod);
			return sendJson(res, 201, prod);
		}
		const prodIdMatch = pathname.match(/^\/api\/v1\/products\/([^/]+)$/);
		if (prodIdMatch && method === 'GET') {
			const prod = state.products.find((p) => p.id === prodIdMatch[1]);
			if (!prod) return sendJson(res, 404, { message: 'Product not found' });
			return sendJson(res, 200, prod);
		}
		if (prodIdMatch && method === 'PUT') {
			const prod = state.products.find((p) => p.id === prodIdMatch[1]);
			if (!prod) return sendJson(res, 404, { message: 'Product not found' });
			Object.assign(prod, body);
			return sendJson(res, 200, prod);
		}
		if (method === 'POST' && pathname === '/api/v1/warehouse-documents') {
			assert.ok(body.kind && body.warehouseId && Array.isArray(body.warehouseActions));
			assert.equal('productId' in body, false, 'Did not expect non-DTO top-level productId');
			const doc = { id: nextId('wdoc'), number: `${body.kind}/2026/001`, ...body };
			state.warehouseDocs.push(doc);
			return sendJson(res, 201, doc);
		}

		if (method === 'GET' && pathname === '/api/v1/banking/payments') {
			return sendJson(res, 200, {
				page: 1,
				per_page: Number(urlObj.searchParams.get('per_page') || 20),
				total: state.payments.length,
				items: state.payments,
			});
		}
		if (method === 'POST' && pathname === '/api/v1/banking/payments') {
			assert.equal('invoiceId' in body, false, 'Did not expect non-DTO singular invoiceId');
			const pay = { id: nextId('pay'), ...body };
			state.payments.push(pay);
			return sendJson(res, 201, pay);
		}

		if (method === 'POST' && pathname === '/api/v1/orders') {
			const ord = { id: nextId('ord'), number: `ZAM/2026/${state.orders.length + 1}`, ...body };
			state.orders.push(ord);
			return sendJson(res, 201, ord);
		}
		const convertOrderMatch = pathname.match(/^\/api\/v1\/orders\/([^/]+)\/convert-to-invoice$/);
		if (method === 'POST' && convertOrderMatch) {
			const kind = urlObj.searchParams.get('kind') || 'VAT';
			const inv = {
				id: nextId('inv_ord'),
				number: `FV/2026/ORD/${state.invoices.length + 1}`,
				kind,
				orderId: convertOrderMatch[1],
			};
			state.invoices.push(inv);
			return sendJson(res, 201, inv);
		}

		if (method === 'GET' && pathname === '/api/v1/kpir/summary') {
			return sendJson(res, 200, {
				year: Number(urlObj.searchParams.get('year')),
				month: Number(urlObj.searchParams.get('month')),
				sums: { col8_revenue: '500.00', col13_otherExpenses: '100.00' },
			});
		}
		if (method === 'POST' && pathname === '/api/v1/jpk-v7/generate') {
			assert.ok(body.year && body.month);
			assert.ok(body.celZlozenia === 1 || body.celZlozenia === 2, 'Expected celZlozenia (1 or 2) in JpkV7GenerateDto');
			const xml = `<?xml version="1.0" encoding="UTF-8"?><JPK><Naglowek><CelZlozenia>${body.celZlozenia}</CelZlozenia></Naglowek></JPK>`;
			res.writeHead(200, {
				'Content-Type': 'application/xml; charset=utf-8',
				'Content-Length': Buffer.byteLength(xml),
			});
			return res.end(xml);
		}

		if (method === 'GET' && pathname === '/api/v1/webhooks') {
			const stripped = state.webhooks.map(({ secret: _s, ...rest }) => ({
				...rest,
				hasSecret: Boolean(_s),
			}));
			return sendJson(res, 200, stripped);
		}
		if (method === 'POST' && pathname === '/api/v1/webhooks') {
			assert.equal(typeof body.events, 'string');
			const rawSecret = body.secret || `whsec_generated_${crypto.randomBytes(8).toString('hex')}`;
			const created = {
				id: nextId('wh'),
				url: body.url,
				events: body.events,
				isActive: body.isActive ?? true,
				companyId: VALID_COMPANY_ID,
				secret: rawSecret,
				hasSecret: true,
			};
			state.webhooks.push(created);
			return sendJson(res, 201, created);
		}
		const delWhMatch = pathname.match(/^\/api\/v1\/webhooks\/([^/]+)$/);
		if (method === 'DELETE' && delWhMatch) {
			const idx = state.webhooks.findIndex((w) => w.id === delWhMatch[1]);
			if (idx === -1) return sendJson(res, 404, { message: 'Webhook not found' });
			state.webhooks.splice(idx, 1);
			return sendJson(res, 200, { ok: true });
		}

		return sendJson(res, 404, { statusCode: 404, message: `Unhandled route: ${method} ${pathname}` });
	} catch (err) {
		return sendJson(res, 500, { statusCode: 500, message: err?.message || String(err) });
	}
});

function createRealHttpHelper() {
	return async function httpRequest(options) {
		const method = (options.method || 'GET').toUpperCase();
		const urlObj = new URL(options.url);
		if (options.qs && typeof options.qs === 'object') {
			for (const [k, v] of Object.entries(options.qs)) {
				if (v !== undefined && v !== null && v !== '') {
					urlObj.searchParams.set(k, String(v));
				}
			}
		}
		const headers = { ...(options.headers || {}) };
		let bodyPayload;
		if (options.body !== undefined && method !== 'GET' && method !== 'HEAD') {
			headers['Content-Type'] = headers['Content-Type'] || 'application/json';
			bodyPayload =
				typeof options.body === 'string' || Buffer.isBuffer(options.body)
					? options.body
					: JSON.stringify(options.body);
		}
		const response = await fetch(urlObj.toString(), {
			method,
			headers,
			body: bodyPayload,
		});
		if (!response.ok) {
			const text = await response.text();
			const err = new Error(`HTTP ${response.status}: ${text}`);
			err.statusCode = response.status;
			throw err;
		}
		if (options.encoding === 'arraybuffer') {
			return Buffer.from(await response.arrayBuffer());
		}
		const ct = response.headers.get('content-type') || '';
		if (ct.includes('application/json')) {
			return response.json();
		}
		return response.text();
	};
}

await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const { port } = server.address();
const BASE_URL = `http://127.0.0.1:${port}`;
console.log(`=== Running local-e2e-n8n.mjs against 127.0.0.1:${port} ===\n`);

try {
	const finvoNode = new Finvo();
	const triggerNode = new FinvoTrigger();
	const httpHelper = createRealHttpHelper();

	const createCtx = (params, credOverrides = {}) => ({
		getInputData: () => [{ json: {} }],
		getNodeParameter: (name, _index, fallback) => {
			if (name in params) return params[name];
			if (fallback === undefined) {
				throw new Error(`Could not get parameter "${name}"`);
			}
			return fallback;
		},
		getCredentials: async () => ({
			baseUrl: BASE_URL,
			apiKey: VALID_API_KEY,
			companyId: VALID_COMPANY_ID,
			...credOverrides,
		}),
		continueOnFail: () => false,
		getNode: () => ({ name: 'Finvo', type: 'n8n-nodes-finvo.finvo', typeVersion: 1 }),
		helpers: {
			httpRequest: httpHelper,
			prepareBinaryData: async (buf, fileName, mimeType) => ({
				data: Buffer.from(buf).toString('base64'),
				fileName,
				mimeType,
			}),
			returnJsonArray: (d) => (Array.isArray(d) ? d : [d]).map((json) => ({ json })),
			constructExecutionMetaData: (arr, meta) => arr.map((item) => ({ ...item, pairedItem: meta.itemData })),
		},
	});

	const cred = new FinvoApi();
	const pingUrl = `${BASE_URL}${cred.test.request.url}`;
	const pingRes = await httpHelper({
		method: cred.test.request.method,
		url: pingUrl,
		headers: {
			'X-API-Key': VALID_API_KEY,
			'x-company-id': VALID_COMPANY_ID,
		},
	});
	assert.equal(pingRes.ok, true);
	assert.equal(pingRes.company.id, VALID_COMPANY_ID);
	console.log('  [PASS] Credential test (/api/v1/integrations/ping) + X-API-Key & x-company-id headers');

	const loadCtx = {
		getCredentials: async () => ({ baseUrl: BASE_URL, apiKey: VALID_API_KEY, companyId: VALID_COMPANY_ID }),
		getNode: () => ({ name: 'Finvo' }),
		helpers: { httpRequest: httpHelper },
	};
	assert.equal((await finvoNode.methods.loadOptions.getTemplates.call(loadCtx))[0].value, 'tpl_1');
	assert.equal((await finvoNode.methods.loadOptions.getNumberingPatterns.call(loadCtx))[0].value, 'pat_1');
	assert.equal((await finvoNode.methods.loadOptions.getWarehouses.call(loadCtx))[0].value, 'wh_1');
	assert.equal((await finvoNode.methods.loadOptions.getBankAccounts.call(loadCtx))[0].value, 'ba_1');
	console.log('  [PASS] loadOptions (templates, numberingPatterns, warehouses, bankAccounts)');

	const cliRes = await finvoNode.execute.call(
		createCtx({
			resource: 'client',
			operation: 'create',
			name: 'Local Synthetic Client Sp. z o.o.',
			taxNo: '5252445767',
			email: 'client@synthetic.local',
			country: 'PL',
			isCompany: true,
		}),
	);
	const clientId = cliRes[0][0].json.id;
	assert.ok(clientId);

	await finvoNode.execute.call(
		createCtx({
			resource: 'client',
			operation: 'update',
			clientId,
			updateFields: { city: 'Gdańsk' },
		}),
	);
	const cliGet = await finvoNode.execute.call(createCtx({ resource: 'client', operation: 'get', clientId }));
	assert.equal(cliGet[0][0].json.city, 'Gdańsk');

	const cliList = await finvoNode.execute.call(
		createCtx({ resource: 'client', operation: 'getAll', returnAll: false, limit: 10, filters: { taxNo: '5252445767' } }),
	);
	assert.equal(cliList[0].length, 1);

	const nipLookup = await finvoNode.execute.call(
		createCtx({ resource: 'client', operation: 'lookupByNip', nip: '525-244-57-67', autoCreate: true }),
	);
	assert.equal(nipLookup[0][0].json.nip, '5252445767');
	assert.equal(nipLookup[0][0].json.autoCreated, true);
	console.log('  [PASS] Client create/update/get/getAll/lookupByNip');

	const prodRes = await finvoNode.execute.call(
		createCtx({
			resource: 'product',
			operation: 'create',
			name: 'Synthetic Product',
			code: 'SYN-01',
			priceNet: 100,
			tax: 23,
		}),
	);
	const productId = prodRes[0][0].json.id;
	const stockRes = await finvoNode.execute.call(
		createCtx({
			resource: 'product',
			operation: 'adjustStock',
			warehouseId: 'wh_1',
			productId,
			documentKind: 'PZ',
			quantity: 5,
			purchasePriceNet: 60,
			purchaseTax: 23,
		}),
	);
	assert.equal(stockRes[0][0].json.kind, 'PZ');
	console.log('  [PASS] Product create & adjustStock (POST /api/v1/warehouse-documents)');

	const ecomParams = {
		resource: 'invoice',
		operation: 'createEcommerceOrderInvoice',
		externalSource: 'n8n',
		externalId: 'ORD-LOCAL-1',
		externalOrderNumber: '#LOCAL-1',
		kind: 'VAT',
		status: 'PAID',
		currency: 'PLN',
		paidAmount: 270.6,
		buyerName: 'Local Synthetic Client Sp. z o.o.',
		buyerTaxNo: '5252445767',
		buyerEmail: 'client@synthetic.local',
		items: { item: [{ name: 'Synthetic Product', sku: 'SYN-01', quantity: 1, priceGross: 270.6, tax: 23 }] },
	};
	const ecom1 = await finvoNode.execute.call(createCtx(ecomParams));
	assert.equal(ecom1[0][0].json.idempotent, false);
	const ecom2 = await finvoNode.execute.call(createCtx(ecomParams));
	assert.equal(ecom2[0][0].json.idempotent, true);
	assert.equal(ecom2[0][0].json.id, ecom1[0][0].json.id);

	const refundRes = await finvoNode.execute.call(
		createCtx({
			resource: 'invoice',
			operation: 'createEcommerceOrderRefund',
			externalSource: 'n8n',
			externalOrderId: 'ORD-LOCAL-1',
			externalRefundId: 'REF-LOCAL-1',
			isFullRefund: true,
			reason: 'Zwrot lokalny E2E',
		}),
	);
	assert.equal(refundRes[0][0].json.kind, 'CORRECTION');

	const stdInvRes = await finvoNode.execute.call(
		createCtx({
			resource: 'invoice',
			operation: 'create',
			buyerName: 'Local Buyer',
			buyerEmail: 'buyer@synthetic.local',
			positions: { position: [{ name: 'Usługa', quantity: 1, tax: 23, priceNet: 300 }] },
		}),
	);
	const invoiceId = stdInvRes[0][0].json.id;

	const listAllInv = await finvoNode.execute.call(
		createCtx({ resource: 'invoice', operation: 'getAll', returnAll: true, filters: {} }),
	);
	assert.ok(listAllInv[0].length >= 108, `Expected >= 108 invoices across 2+ pages, got ${listAllInv[0].length}`);

	const listLimited105 = await finvoNode.execute.call(
		createCtx({ resource: 'invoice', operation: 'getAll', returnAll: false, limit: 105, filters: {} }),
	);
	assert.equal(listLimited105[0].length, 105, 'Expected limit: 105 to paginate and return exactly 105 items');

	const pdfRes = await finvoNode.execute.call(
		createCtx({ resource: 'invoice', operation: 'downloadPdf', invoiceId, binaryPropertyName: 'data', language: 'pl' }),
	);
	assert.ok(Buffer.from(pdfRes[0][0].binary.data.data, 'base64').toString('utf8').startsWith('%PDF-'));

	const statusRes = await finvoNode.execute.call(
		createCtx({ resource: 'invoice', operation: 'changeStatus', invoiceId, status: 'PAID', paidAmount: 369 }),
	);
	assert.equal(statusRes[0][0].json.status, 'PAID');

	const ksefRes = await finvoNode.execute.call(
		createCtx({ resource: 'invoice', operation: 'sendToKsef', invoiceId, offlineMode: false }),
	);
	assert.equal(ksefRes[0][0].json.success, true);

	const emailRes = await finvoNode.execute.call(
		createCtx({
			resource: 'invoice',
			operation: 'sendEmail',
			invoiceId,
			email: 'buyer@synthetic.local',
			subject: 'Faktura testowa',
			message: 'Treść testowa',
		}),
	);
	assert.equal(emailRes[0][0].json.ok, true);
	console.log('  [PASS] Invoice e-commerce/refund/create/getAll/downloadPdf/changeStatus/sendToKsef/sendEmail');

	const payRes = await finvoNode.execute.call(
		createCtx({ resource: 'payment', operation: 'create', name: 'Wpłata testowa', price: 369, currency: 'PLN', paid: true, invoiceId }),
	);
	assert.deepEqual(payRes[0][0].json.invoiceIds, [invoiceId]);

	const ordRes = await finvoNode.execute.call(
		createCtx({
			resource: 'order',
			operation: 'create',
			buyerName: 'Order Buyer',
			positions: { position: [{ name: 'Pozycja', quantity: 1, tax: 23, priceNet: 100 }] },
		}),
	);
	const convRes = await finvoNode.execute.call(
		createCtx({ resource: 'order', operation: 'convertToInvoice', orderId: ordRes[0][0].json.id, kind: 'VAT' }),
	);
	assert.equal(convRes[0][0].json.kind, 'VAT');

	const kpirRes = await finvoNode.execute.call(
		createCtx({ resource: 'accounting', operation: 'getKpirSummary', year: 2026, month: 11 }),
	);
	assert.equal(kpirRes[0][0].json.year, 2026);

	const jpkRes = await finvoNode.execute.call(
		createCtx({ resource: 'accounting', operation: 'generateJpkV7', year: 2026, month: 11, purpose: 2 }),
	);
	assert.ok(jpkRes[0][0].json.xml.includes('<CelZlozenia>2</CelZlozenia>'));
	console.log('  [PASS] Payment, Order, and Accounting (KPiR + JPK_V7 celZlozenia=2 XML)');

	const triggerStaticData = {};
	const hookCtx = {
		getWorkflowStaticData: () => triggerStaticData,
		getNodeWebhookUrl: () => 'http://127.0.0.1:5678/webhook/finvo-local',
		getNodeParameter: (name, fallback) => {
			if (name === 'events') return ['invoice.paid', 'invoice.ksef_accepted'];
			if (name === 'verifySignature') return true;
			if (name === 'secret') return '';
			return fallback;
		},
		getCredentials: async () => ({ baseUrl: BASE_URL, apiKey: VALID_API_KEY, companyId: VALID_COMPANY_ID }),
		getNode: () => ({ name: 'Finvo Trigger' }),
		helpers: { httpRequest: httpHelper },
	};

	assert.equal(await triggerNode.webhookMethods.default.checkExists.call(hookCtx), false);
	assert.equal(await triggerNode.webhookMethods.default.create.call(hookCtx), true);
	assert.ok(triggerStaticData.webhookId, 'Expected webhookId in staticData');
	assert.ok(triggerStaticData.webhookSecret.startsWith('whsec_generated_'), 'Expected one-time secret saved from POST /webhooks');
	assert.equal(await triggerNode.webhookMethods.default.checkExists.call(hookCtx), true);

	const whPayload = { event: 'invoice.paid', payload: { id: invoiceId, status: 'PAID' } };
	const whRaw = JSON.stringify(whPayload);
	const nowTs = Math.floor(Date.now() / 1000);
	const v1 = crypto.createHmac('sha256', triggerStaticData.webhookSecret).update(`${nowTs}.${whRaw}`, 'utf8').digest('hex');
	const legacy = crypto.createHmac('sha256', triggerStaticData.webhookSecret).update(whRaw, 'utf8').digest('hex');

	const makeWebhookCtx = (headers, overrides = {}) => {
		let responseStatus = 200;
		return {
			getResponseStatus: () => responseStatus,
			ctx: {
				getRequestObject: () => ({ rawBody: whRaw }),
				getResponseObject: () => ({
					status: (code) => {
						responseStatus = code;
						return { json: () => {} };
					},
				}),
				getBodyData: () => whPayload,
				getHeaderData: () => headers,
				getWorkflowStaticData: () => overrides.staticData ?? triggerStaticData,
				getNodeParameter: (name, fallback) => {
					if (name === 'verifySignature') return overrides.verifySignature ?? true;
					if (name === 'secret') return overrides.secret ?? '';
					return fallback;
				},
				getCredentials: async () => overrides.credentials ?? { baseUrl: BASE_URL, apiKey: VALID_API_KEY },
				helpers: { returnJsonArray: (d) => [{ json: d }] },
			},
		};
	};

	const validTriggerOut = await triggerNode.webhook.call(
		makeWebhookCtx({
			'X-Webhook-Signature': `t=${nowTs},v1=${v1}`,
			'X-Webhook-Signature-Legacy': legacy,
		}).ctx,
	);
	assert.equal(validTriggerOut.workflowData[0][0].json.event, 'invoice.paid');

	const validLegacyOut = await triggerNode.webhook.call(
		makeWebhookCtx({ 'X-Webhook-Signature-Legacy': legacy }).ctx,
	);
	assert.equal(validLegacyOut.workflowData[0][0].json.event, 'invoice.paid');

	const badSig = makeWebhookCtx({ 'X-Webhook-Signature': `t=${nowTs},v1=${'a'.repeat(64)}`, 'X-Webhook-Signature-Legacy': legacy });
	const badSigOut = await triggerNode.webhook.call(badSig.ctx);
	assert.equal(badSig.getResponseStatus(), 401);
	assert.equal(badSigOut.noWebhookResponse, true);

	const oldTs = nowTs - 600;
	const oldV1 = crypto.createHmac('sha256', triggerStaticData.webhookSecret).update(`${oldTs}.${whRaw}`, 'utf8').digest('hex');
	const expiredSig = makeWebhookCtx({ 'X-Webhook-Signature': `t=${oldTs},v1=${oldV1}` });
	const expiredOut = await triggerNode.webhook.call(expiredSig.ctx);
	assert.equal(expiredSig.getResponseStatus(), 401);
	assert.equal(expiredOut.noWebhookResponse, true);

	const emptySec = makeWebhookCtx(
		{ 'X-Webhook-Signature': `t=${nowTs},v1=${v1}` },
		{ staticData: {}, secret: '', credentials: {}, verifySignature: true },
	);
	const emptySecOut = await triggerNode.webhook.call(emptySec.ctx);
	assert.equal(emptySec.getResponseStatus(), 401);
	assert.equal(emptySecOut.noWebhookResponse, true);

	assert.equal(await triggerNode.webhookMethods.default.delete.call(hookCtx), true);
	assert.equal(state.webhooks.length, 0);
	console.log('  [PASS] FinvoTrigger REST Hook lifecycle + HMAC pass/reject (401 fail-closed)');

	console.log('\nAll local E2E checks passed!');
} finally {
	server.close();
}
