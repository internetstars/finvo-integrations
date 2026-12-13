import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const pkgRoot = path.resolve(__dirname, '..');
const require = createRequire(import.meta.url);

const BASE_URL = process.env.FINVO_BASE_URL || 'http://localhost:8088';

function generateValidNip() {
	const weights = [6, 5, 7, 2, 3, 4, 5, 6, 7];
	while (true) {
		const digits = [
			Math.floor(Math.random() * 8) + 1,
			Math.floor(Math.random() * 9) + 1,
			Math.floor(Math.random() * 9) + 1,
		];
		for (let i = 3; i < 9; i++) {
			digits.push(Math.floor(Math.random() * 10));
		}
		const sum = digits.reduce((acc, d, idx) => acc + d * weights[idx], 0);
		const control = sum % 11;
		if (control < 10) {
			digits.push(control);
			return digits.join('');
		}
	}
}

async function rawHttp(method, endpoint, body = undefined, headers = {}) {
	const url = endpoint.startsWith('http')
		? endpoint
		: `${BASE_URL}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`;
	const start = performance.now();
	const init = {
		method,
		headers: {
			Accept: 'application/json',
			'User-Agent': 'PostmanRuntime/n8n-Live-E2E-Tester',
			...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
			...headers,
		},
		body: body !== undefined ? JSON.stringify(body) : undefined,
	};
	const res = await fetch(url, init);
	const durationMs = Math.round(performance.now() - start);
	const contentType = res.headers.get('content-type') || '';
	let data;
	if (contentType.includes('application/json')) {
		data = await res.json();
	} else {
		data = await res.text();
	}
	return { status: res.status, ok: res.ok, data, durationMs, headers: res.headers };
}

function createLiveHttpRequestHelper(requestLog) {
	return async function httpRequest(options) {
		const method = (options.method || 'GET').toUpperCase();
		let url = options.url;

		if (options.qs && typeof options.qs === 'object' && Object.keys(options.qs).length > 0) {
			const urlObj = new URL(url);
			for (const [k, v] of Object.entries(options.qs)) {
				if (v !== undefined && v !== null && v !== '') {
					urlObj.searchParams.set(k, String(v));
				}
			}
			url = urlObj.toString();
		}

		const headers = { ...(options.headers || {}) };
		let bodyPayload = undefined;
		if (options.body !== undefined && method !== 'GET' && method !== 'HEAD') {
			headers['Content-Type'] = headers['Content-Type'] || 'application/json';
			bodyPayload =
				typeof options.body === 'string' || Buffer.isBuffer(options.body)
					? options.body
					: JSON.stringify(options.body);
		}

		const start = performance.now();
		const res = await fetch(url, {
			method,
			headers,
			body: bodyPayload,
		});
		const durationMs = Math.round(performance.now() - start);

		requestLog.push({
			method,
			url,
			status: res.status,
			durationMs,
		});

		if (!res.ok) {
			const errText = await res.text();
			const err = new Error(`HTTP ${res.status} on ${method} ${url}: ${errText}`);
			err.statusCode = res.status;
			err.response = { status: res.status, body: errText };
			throw err;
		}

		if (options.encoding === 'arraybuffer') {
			const ab = await res.arrayBuffer();
			return Buffer.from(ab);
		}

		const ct = res.headers.get('content-type') || '';
		if (ct.includes('application/json')) {
			return await res.json();
		}
		const text = await res.text();
		try {
			return JSON.parse(text);
		} catch {
			return text;
		}
	};
}

const results = [];
let passed = 0;
let failed = 0;

async function runStep(category, name, fn) {
	const start = performance.now();
	try {
		const info = await fn();
		const durationMs = Math.round(performance.now() - start);
		passed++;
		results.push({ category, name, status: 'PASS', durationMs, info: info || '' });
		console.log(`  [PASS] (${durationMs}ms) ${category} :: ${name}${info ? ` -> ${info}` : ''}`);
	} catch (err) {
		const durationMs = Math.round(performance.now() - start);
		failed++;
		results.push({
			category,
			name,
			status: 'FAIL',
			durationMs,
			error: err?.message || String(err),
		});
		console.error(`  [FAIL] (${durationMs}ms) ${category} :: ${name}`);
		console.error('         Error:', err?.message || err);
		throw err;
	}
}

console.log('================================================================================');
console.log('  POSTMAN RUNNER 1: n8n-nodes-finvo LIVE HTTP E2E SUITE (http://localhost:8088)');
console.log('================================================================================\n');

await runStep('0. Build', 'Compile integrations/n8n-nodes-finvo (tsc -> dist/)', async () => {
	const backendTsc = path.resolve(pkgRoot, '../../backend/node_modules/typescript/bin/tsc');
	const localTsc = path.resolve(pkgRoot, 'node_modules/typescript/bin/tsc');
	const tscBin = fs.existsSync(localTsc) ? localTsc : backendTsc;

	execFileSync(process.execPath, [tscBin, '-p', path.join(pkgRoot, 'tsconfig.json')], {
		cwd: pkgRoot,
		stdio: 'pipe',
	});
	const srcSvg = path.join(pkgRoot, 'nodes/Finvo/finvo.svg');
	const distSvg = path.join(pkgRoot, 'dist/nodes/Finvo/finvo.svg');
	if (fs.existsSync(srcSvg)) {
		fs.mkdirSync(path.dirname(distSvg), { recursive: true });
		fs.copyFileSync(srcSvg, distSvg);
	}
	return 'dist/ compiled cleanly';
});

const { FinvoApi } = require(path.join(pkgRoot, 'dist/credentials/FinvoApi.credentials.js'));
const { Finvo } = require(path.join(pkgRoot, 'dist/nodes/Finvo/Finvo.node.js'));
const { FinvoTrigger } = require(path.join(pkgRoot, 'dist/nodes/Finvo/FinvoTrigger.node.js'));

const finvoNode = new Finvo();
const finvoTriggerNode = new FinvoTrigger();

let jwtToken = '';
let companyId = '';
let companyNip = '';
let warehouseId = '';
let bankAccountId = '';
let templateId = '';
let apiToken = '';

let createdClientId = '';
let clientNip = '';
let createdProductId = '';
let ecommerceInvoiceId = '';
let ecommerceRefundId = '';
let standardInvoiceId = '';
let expenseInvoiceId = '';
let createdPaymentId = '';
let createdOrderId = '';
let convertedInvoiceId = '';

const n8nHttpLog = [];

await runStep('1. Setup', 'POST /api/v1/auth/register - Register fresh test user', async () => {
	const uniqueEmail = `n8n.e2e.${Date.now()}.${Math.floor(Math.random() * 10000)}@finvo-test.pl`;
	const res = await rawHttp('POST', '/api/v1/auth/register', {
		email: uniqueEmail,
		password: 'N8nLivePassword123!',
	});
	assert.equal(res.status, 201, `Expected 201, got ${res.status}: ${JSON.stringify(res.data)}`);
	jwtToken = res.data?.accessToken || res.data?.data?.accessToken;
	assert.ok(jwtToken, 'Expected JWT accessToken');
	return `HTTP 201 | email=${uniqueEmail}`;
});

await runStep('1. Setup', 'POST /api/v1/company - Create company with valid 10-digit NIP', async () => {
	companyNip = generateValidNip();
	const res = await rawHttp(
		'POST',
		'/api/v1/company',
		{
			name: `Finvo n8n E2E Sp. z o.o. (${companyNip})`,
			taxNo: companyNip,
			address: 'ul. Automatyzacji 10',
			postCode: '00-001',
			city: 'Warszawa',
			country: 'PL',
			email: 'biuro@finvo-e2e.pl',
			taxOfficeCode: '1435',
			vatSettlement: 'MONTHLY',
		},
		{ Authorization: `Bearer ${jwtToken}` },
	);
	assert.equal(res.status, 201, `Expected 201, got ${res.status}: ${JSON.stringify(res.data)}`);
	const comp = res.data?.data || res.data;
	companyId = comp.id;
	assert.ok(companyId, 'Expected companyId');
	return `HTTP 201 | companyId=${companyId} | NIP=${companyNip}`;
});

await runStep('1. Setup', 'POST /api/v1/warehouses - Create warehouse for company', async () => {
	const res = await rawHttp(
		'POST',
		'/api/v1/warehouses',
		{
			name: 'Magazyn Główny n8n',
			kind: 'default',
			description: 'Magazyn testowy dla n8n E2E',
		},
		{
			Authorization: `Bearer ${jwtToken}`,
			'x-company-id': companyId,
		},
	);
	assert.equal(res.status, 201, `Expected 201, got ${res.status}: ${JSON.stringify(res.data)}`);
	const wh = res.data?.data || res.data;
	warehouseId = wh.id;
	assert.ok(warehouseId, 'Expected warehouseId');
	return `HTTP 201 | warehouseId=${warehouseId}`;
});

await runStep('1. Setup', 'POST /api/v1/bank-accounts - Create bank account for company', async () => {
	const res = await rawHttp(
		'POST',
		'/api/v1/bank-accounts',
		{
			name: 'Rachunek PLN n8n',
			accountNumber: '61109010140000071219812874',
			bankName: 'Santander Bank Polska',
			currency: 'PLN',
			isActive: true,
			isPrimary: true,
		},
		{
			Authorization: `Bearer ${jwtToken}`,
			'x-company-id': companyId,
		},
	);
	assert.equal(res.status, 201, `Expected 201, got ${res.status}: ${JSON.stringify(res.data)}`);
	const ba = res.data?.data || res.data;
	bankAccountId = ba.id;
	assert.ok(bankAccountId, 'Expected bankAccountId');
	return `HTTP 201 | bankAccountId=${bankAccountId}`;
});

await runStep('1. Setup', 'POST /api/v1/invoice-templates - Create PDF invoice template', async () => {
	const res = await rawHttp(
		'POST',
		'/api/v1/invoice-templates',
		{
			name: 'Szablon n8n E2E',
			description: 'Szablon testowy n8n',
			template: {
				primaryColor: '#1e293b',
				secondaryColor: '#64748b',
				fontFamily: 'Helvetica',
				titleSize: 20,
				showLogo: false,
			},
			isDefault: true,
			isActive: true,
		},
		{
			Authorization: `Bearer ${jwtToken}`,
			'x-company-id': companyId,
		},
	);
	assert.equal(res.status, 201, `Expected 201, got ${res.status}: ${JSON.stringify(res.data)}`);
	const tpl = res.data?.data || res.data;
	templateId = tpl.id;
	assert.ok(templateId, 'Expected templateId');
	return `HTTP 201 | templateId=${templateId}`;
});

await runStep('1. Setup', 'POST /api/v1/auth/api-tokens - Generate company-scoped API Key (api_...)', async () => {
	const res = await rawHttp(
		'POST',
		'/api/v1/auth/api-tokens',
		{
			name: 'n8n Live E2E Key',
			companyId,
		},
		{
			Authorization: `Bearer ${jwtToken}`,
			'x-company-id': companyId,
		},
	);
	assert.equal(res.status, 201, `Expected 201, got ${res.status}: ${JSON.stringify(res.data)}`);
	const tok = res.data?.data || res.data;
	apiToken = tok.token;
	assert.ok(apiToken && apiToken.startsWith('api_'), `Expected api_... token, got ${apiToken}`);
	return `HTTP 201 | tokenPrefix=${tok.tokenPrefix} | companyId=${tok.companyId}`;
});

function createLiveLoadOptionsContext() {
	return {
		getCredentials: async (type) => {
			assert.equal(type, 'finvoApi');
			return {
				baseUrl: BASE_URL,
				apiKey: apiToken,
				companyId: '',
			};
		},
		getNode: () => ({ name: 'Finvo', type: 'n8n-nodes-finvo.finvo', typeVersion: 1 }),
		helpers: {
			httpRequest: createLiveHttpRequestHelper(n8nHttpLog),
		},
	};
}

function createLiveExecuteContext(params) {
	return {
		getInputData: () => [{ json: {} }],
		getNodeParameter: (name, _index, fallback) =>
			name in params ? params[name] : fallback,
		getCredentials: async (type) => {
			assert.equal(type, 'finvoApi');
			return {
				baseUrl: BASE_URL,
				apiKey: apiToken,
				companyId: '',
			};
		},
		continueOnFail: () => false,
		getNode: () => ({ name: 'Finvo', type: 'n8n-nodes-finvo.finvo', typeVersion: 1 }),
		helpers: {
			httpRequest: createLiveHttpRequestHelper(n8nHttpLog),
			prepareBinaryData: async (buf, fileName, mimeType) => ({
				data: Buffer.from(buf).toString('base64'),
				fileName,
				mimeType,
				fileSize: Buffer.from(buf).length,
			}),
			returnJsonArray: (data) =>
				(Array.isArray(data) ? data : [data]).map((json) => ({ json })),
			constructExecutionMetaData: (arr, meta) =>
				arr.map((item) => ({ ...item, pairedItem: meta.itemData })),
		},
	};
}

await runStep('2. Credentials & loadOptions', 'FinvoApi.credentials.js test request (/api/v1/integrations/ping with X-API-Key only)', async () => {
	const credInstance = new FinvoApi();
	assert.equal(credInstance.test.request.url, '/api/v1/integrations/ping');
	const pingRes = await rawHttp('GET', credInstance.test.request.url, undefined, {
		'X-API-Key': apiToken,
	});
	assert.equal(pingRes.status, 200, `Expected 200, got ${pingRes.status}`);
	const payload = pingRes.data?.data || pingRes.data;
	assert.equal(payload.ok, true);
	assert.equal(payload.company.id, companyId, 'X-API-Key must automatically resolve companyId');
	return `HTTP 200 | resolved company.id=${payload.company.id} (${payload.company.name})`;
});

await runStep('2. Credentials & loadOptions', 'loadOptions.getTemplates() -> returns created PDF template', async () => {
	const ctx = createLiveLoadOptionsContext();
	const options = await finvoNode.methods.loadOptions.getTemplates.call(ctx);
	assert.ok(Array.isArray(options) && options.length >= 1, 'Expected at least 1 template option');
	const found = options.find((o) => o.value === templateId);
	assert.ok(found, `Expected templateId ${templateId} in loadOptions results`);
	return `count=${options.length} | matched="${found.name}" (${found.value})`;
});

await runStep('2. Credentials & loadOptions', 'loadOptions.getNumberingPatterns() -> returns 200 OK', async () => {
	const ctx = createLiveLoadOptionsContext();
	const options = await finvoNode.methods.loadOptions.getNumberingPatterns.call(ctx);
	assert.ok(Array.isArray(options), 'Expected array from getNumberingPatterns');
	return `HTTP 200 | numberingPatterns count=${options.length}`;
});

await runStep('2. Credentials & loadOptions', 'loadOptions.getWarehouses() -> returns created warehouse', async () => {
	const ctx = createLiveLoadOptionsContext();
	const options = await finvoNode.methods.loadOptions.getWarehouses.call(ctx);
	assert.ok(Array.isArray(options) && options.length >= 1, 'Expected at least 1 warehouse option');
	const found = options.find((o) => o.value === warehouseId);
	assert.ok(found, `Expected warehouseId ${warehouseId} in loadOptions results`);
	return `count=${options.length} | matched="${found.name}" (${found.value})`;
});

await runStep('2. Credentials & loadOptions', 'loadOptions.getBankAccounts() -> returns created bank account', async () => {
	const ctx = createLiveLoadOptionsContext();
	const options = await finvoNode.methods.loadOptions.getBankAccounts.call(ctx);
	assert.ok(Array.isArray(options) && options.length >= 1, 'Expected at least 1 bankAccount option');
	const found = options.find((o) => o.value === bankAccountId);
	assert.ok(found, `Expected bankAccountId ${bankAccountId} in loadOptions results`);
	return `count=${options.length} | matched="${found.name}" (${found.value})`;
});

await runStep('3.1. Resource: client', 'client.create -> Create B2B client with valid NIP', async () => {
	clientNip = generateValidNip();
	const ctx = createLiveExecuteContext({
		resource: 'client',
		operation: 'create',
		name: 'Kontrahent n8n B2B Sp. z o.o.',
		taxNo: clientNip,
		email: 'b2b-client@n8n-test.pl',
		phone: '+48500600700',
		street: 'ul. Testowa 15',
		postCode: '00-950',
		city: 'Warszawa',
		country: 'PL',
		isCompany: true,
	});
	const res = await finvoNode.execute.call(ctx);
	const client = res[0][0].json;
	assert.ok(client.id, 'Expected created client ID');
	assert.equal(client.taxNo, clientNip);
	createdClientId = client.id;
	return `clientId=${createdClientId} | NIP=${clientNip}`;
});

await runStep('3.1. Resource: client', 'client.update -> Update client name and city', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'client',
		operation: 'update',
		clientId: createdClientId,
		updateFields: {
			name: 'Kontrahent n8n B2B Updated S.A.',
			city: 'Kraków',
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const updated = res[0][0].json;
	assert.equal(updated.id, createdClientId);
	assert.equal(updated.name, 'Kontrahent n8n B2B Updated S.A.');
	assert.equal(updated.city, 'Kraków');
	return `updated name="${updated.name}", city="${updated.city}"`;
});

await runStep('3.1. Resource: client', 'client.get -> Retrieve client by ID', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'client',
		operation: 'get',
		clientId: createdClientId,
	});
	const res = await finvoNode.execute.call(ctx);
	const client = res[0][0].json;
	assert.equal(client.id, createdClientId);
	assert.equal(client.city, 'Kraków');
	return `fetched clientId=${client.id} (${client.name})`;
});

await runStep('3.1. Resource: client', 'client.getAll -> List clients', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'client',
		operation: 'getAll',
		returnAll: false,
		limit: 20,
		filters: { taxNo: clientNip },
	});
	const res = await finvoNode.execute.call(ctx);
	assert.ok(res[0].length >= 1, 'Expected at least 1 client in list');
	assert.equal(res[0][0].json.id, createdClientId);
	return `returned ${res[0].length} client(s)`;
});

await runStep('3.1. Resource: client', 'client.lookupByNip -> Lookup company data by NIP', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'client',
		operation: 'lookupByNip',
		nip: clientNip,
		autoCreate: false,
	});
	const res = await finvoNode.execute.call(ctx);
	const lookup = res[0][0].json;
	assert.ok(lookup, 'Expected lookup response object');
	return `lookup keys=[${Object.keys(lookup).join(', ')}]`;
});

await runStep('3.2. Resource: product', 'product.create -> Create product SKU "N8N-SKU-01" (200 PLN net, 23% VAT)', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'product',
		operation: 'create',
		name: 'Subskrypcja Finvo Enterprise n8n',
		code: 'N8N-SKU-01',
		priceNet: 200,
		tax: 23,
		unit: 'szt.',
		currency: 'PLN',
		description: 'Produkt testowy utworzony przez węzeł n8n',
	});
	const res = await finvoNode.execute.call(ctx);
	const prod = res[0][0].json;
	assert.ok(prod.id, 'Expected created product ID');
	assert.equal(prod.code, 'N8N-SKU-01');
	assert.equal(Number(prod.priceNet), 200);
	assert.equal(Number(prod.tax), 23);
	createdProductId = prod.id;
	return `productId=${createdProductId} | code=${prod.code} | priceNet=${prod.priceNet}`;
});

await runStep('3.2. Resource: product', 'product.update -> Update product description', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'product',
		operation: 'update',
		productId: createdProductId,
		updateFields: {
			description: 'Zaktualizowany opis produktu n8n E2E',
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const prod = res[0][0].json;
	assert.equal(prod.id, createdProductId);
	assert.equal(prod.description, 'Zaktualizowany opis produktu n8n E2E');
	return `updated productId=${prod.id}`;
});

await runStep('3.2. Resource: product', 'product.get & product.getAll -> Retrieve product and list products', async () => {
	const getCtx = createLiveExecuteContext({
		resource: 'product',
		operation: 'get',
		productId: createdProductId,
	});
	const getRes = await finvoNode.execute.call(getCtx);
	assert.equal(getRes[0][0].json.id, createdProductId);

	const listCtx = createLiveExecuteContext({
		resource: 'product',
		operation: 'getAll',
		returnAll: false,
		limit: 20,
		filters: { code: 'N8N-SKU-01' },
	});
	const listRes = await finvoNode.execute.call(listCtx);
	assert.ok(listRes[0].length >= 1, 'Expected at least 1 product in list');
	assert.equal(listRes[0][0].json.id, createdProductId);
	return `get=OK | getAll count=${listRes[0].length}`;
});

await runStep('3.2. Resource: product', 'product.adjustStock -> Issue PZ warehouse document (+10 szt.)', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'product',
		operation: 'adjustStock',
		warehouseId,
		productId: createdProductId,
		documentKind: 'PZ',
		quantity: 10,
		purchasePriceNet: 120,
		purchaseTax: 23,
	});
	const res = await finvoNode.execute.call(ctx);
	const doc = res[0][0].json;
	assert.ok(doc.id, 'Expected warehouse document ID');
	assert.equal(doc.kind, 'PZ');
	assert.equal(doc.warehouseId, warehouseId);
	return `docId=${doc.id} | kind=${doc.kind} | number=${doc.number || 'auto'}`;
});

await runStep('3.3. Resource: invoice', 'invoice.createEcommerceOrderInvoice (1st call) -> Creates invoice (idempotent === false)', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'createEcommerceOrderInvoice',
		externalSource: 'n8n',
		externalId: 'n8n_ord_101',
		externalOrderNumber: '#N8N-101',
		kind: 'VAT',
		status: 'PAID',
		currency: 'PLN',
		paidAmount: 270.6,
		paymentMethod: 'ONLINE',
		buyerName: 'Kontrahent n8n B2B Updated S.A.',
		buyerTaxNo: clientNip,
		buyerEmail: 'b2b-client@n8n-test.pl',
		buyerStreet: 'ul. Testowa 15',
		buyerPostCode: '30-001',
		buyerCity: 'Kraków',
		buyerCountry: 'PL',
		items: {
			item: [
				{
					name: 'Subskrypcja Finvo Enterprise n8n',
					sku: 'N8N-SKU-01',
					quantity: 1,
					unit: 'szt.',
					priceGross: 246,
					tax: 23,
				},
			],
		},
		shipping: {
			name: 'Kurier InPost',
			priceGross: 24.6,
			tax: 23,
		},
		options: {
			templateId,
			bankAccountId,
			deductWarehouseStock: false,
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const data = res[0][0].json;
	assert.equal(data.idempotent, false, 'Expected idempotent === false on first creation');
	const inv = data.invoice || data;
	assert.ok(inv.id, 'Expected created invoice ID');
	assert.equal(Number(inv.priceGross), 270.6);
	ecommerceInvoiceId = inv.id;
	return `invoiceId=${ecommerceInvoiceId} | number=${inv.number} | priceGross=${inv.priceGross} PLN | idempotent=${data.idempotent}`;
});

await runStep('3.3. Resource: invoice', 'invoice.createEcommerceOrderInvoice (2nd call) -> Idempotent replay (idempotent === true)', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'createEcommerceOrderInvoice',
		externalSource: 'n8n',
		externalId: 'n8n_ord_101',
		externalOrderNumber: '#N8N-101',
		kind: 'VAT',
		status: 'PAID',
		currency: 'PLN',
		paidAmount: 270.6,
		paymentMethod: 'ONLINE',
		buyerName: 'Kontrahent n8n B2B Updated S.A.',
		buyerTaxNo: clientNip,
		buyerEmail: 'b2b-client@n8n-test.pl',
		buyerStreet: 'ul. Testowa 15',
		buyerPostCode: '30-001',
		buyerCity: 'Kraków',
		buyerCountry: 'PL',
		items: {
			item: [
				{
					name: 'Subskrypcja Finvo Enterprise n8n',
					sku: 'N8N-SKU-01',
					quantity: 1,
					unit: 'szt.',
					priceGross: 246,
					tax: 23,
				},
			],
		},
		shipping: {
			name: 'Kurier InPost',
			priceGross: 24.6,
			tax: 23,
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const data = res[0][0].json;
	assert.equal(data.idempotent, true, 'Expected idempotent === true on duplicate call');
	const inv = data.invoice || data;
	assert.equal(inv.id, ecommerceInvoiceId, 'Expected identical invoice ID on idempotent replay');
	return `idempotent=${data.idempotent} | same invoiceId=${inv.id}`;
});

await runStep('3.3. Resource: invoice', 'invoice.createEcommerceOrderRefund (1st & 2nd call) -> Creates CORRECTION (KOR) & idempotent replay', async () => {
	const refundParams = {
		resource: 'invoice',
		operation: 'createEcommerceOrderRefund',
		externalSource: 'n8n',
		externalOrderId: 'n8n_ord_101',
		externalRefundId: 'n8n_ref_101',
		isFullRefund: true,
		reason: 'Zwrot zamówienia n8n_ord_101 (test E2E)',
	};

	const res1 = await finvoNode.execute.call(createLiveExecuteContext(refundParams));
	const data1 = res1[0][0].json;
	assert.equal(data1.idempotent, false, 'Expected idempotent === false on 1st refund call');
	const corr = data1.correctionInvoice || data1.invoice || data1;
	assert.ok(corr.id, 'Expected correction invoice ID');
	assert.equal(corr.kind, 'CORRECTION', 'Expected kind === CORRECTION');
	ecommerceRefundId = corr.id;

	const res2 = await finvoNode.execute.call(createLiveExecuteContext(refundParams));
	const data2 = res2[0][0].json;
	assert.equal(data2.idempotent, true, 'Expected idempotent === true on 2nd refund call');
	const corr2 = data2.correctionInvoice || data2.invoice || data2;
	assert.equal(corr2.id, ecommerceRefundId, 'Expected same correction invoice ID on replay');

	return `correctionId=${ecommerceRefundId} | kind=${corr.kind} | 1st idempotent=${data1.idempotent}, 2nd idempotent=${data2.idempotent}`;
});

await runStep('3.3. Resource: invoice', 'invoice.create -> Create standard sales VAT invoice', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'create',
		kind: 'VAT',
		status: 'ISSUED',
		buyerName: 'Kontrahent n8n B2B Updated S.A.',
		buyerTaxNo: clientNip,
		buyerEmail: 'b2b-client@n8n-test.pl',
		issueDate: '2026-11-02',
		sellDate: '2026-11-02',
		paymentTo: '2026-11-16',
		currency: 'PLN',
		positions: {
			position: [
				{
					name: 'Wdrożenie integracji n8n',
					quantity: 2,
					unit: 'godz.',
					tax: 23,
					priceNet: 150,
				},
			],
		},
		additionalFields: {
			buyerStreet: 'ul. Testowa 15',
			buyerPostCode: '30-001',
			buyerCity: 'Kraków',
			buyerCountry: 'PL',
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const inv = res[0][0].json;
	assert.ok(inv.id, 'Expected standard invoice ID');
	assert.equal(inv.kind, 'VAT');
	assert.equal(Number(inv.priceNet), 300);
	assert.equal(Number(inv.priceGross), 369);
	standardInvoiceId = inv.id;
	return `invoiceId=${standardInvoiceId} | number=${inv.number} | gross=${inv.priceGross} PLN`;
});

await runStep('3.3. Resource: invoice', 'invoice.createExpense -> Create cost/expense invoice', async () => {
	const supplierNip = generateValidNip();
	const ctx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'createExpense',
		number: `FV-KOSZT/${Date.now()}`,
		sellerName: 'Dostawca Chmury Sp. z o.o.',
		sellerTaxNo: supplierNip,
		issueDate: '2026-11-02',
		paymentTo: '2026-11-16',
		currency: 'PLN',
		positions: {
			position: [
				{
					name: 'Serwery VPS pod n8n',
					quantity: 1,
					unit: 'szt.',
					tax: 23,
					priceNet: 100,
				},
			],
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const exp = res[0][0].json;
	assert.ok(exp.id, 'Expected expense invoice ID');
	assert.equal(exp.income, false);
	expenseInvoiceId = exp.id;
	return `expenseInvoiceId=${expenseInvoiceId} | income=${exp.income} | gross=${exp.priceGross} PLN`;
});

await runStep('3.3. Resource: invoice', 'invoice.get & invoice.getAll -> Retrieve invoice by ID and list invoices', async () => {
	const getCtx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'get',
		invoiceId: standardInvoiceId,
	});
	const getRes = await finvoNode.execute.call(getCtx);
	assert.equal(getRes[0][0].json.id, standardInvoiceId);

	const listCtx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'getAll',
		returnAll: false,
		limit: 20,
		filters: {},
	});
	const listRes = await finvoNode.execute.call(listCtx);
	assert.ok(listRes[0].length >= 3, `Expected at least 3 invoices, got ${listRes[0].length}`);
	return `get=OK (${getRes[0][0].json.number}) | getAll count=${listRes[0].length}`;
});

await runStep('3.3. Resource: invoice', 'invoice.downloadPdf -> Download real PDF binary (%PDF- header)', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'downloadPdf',
		invoiceId: standardInvoiceId,
		binaryPropertyName: 'data',
		language: 'pl',
		templateId,
	});
	const res = await finvoNode.execute.call(ctx);
	const item = res[0][0];
	assert.equal(item.json.invoiceId, standardInvoiceId);
	assert.equal(item.json.mimeType, 'application/pdf');
	assert.ok(item.binary?.data, 'Expected binary.data property');
	assert.equal(item.binary.data.mimeType, 'application/pdf');
	const pdfBytes = Buffer.from(item.binary.data.data, 'base64');
	const pdfHeader = pdfBytes.subarray(0, 5).toString('ascii');
	assert.equal(pdfHeader, '%PDF-', `Expected PDF header "%PDF-", got "${pdfHeader}"`);
	assert.ok(pdfBytes.length > 500, `Expected real PDF > 500 bytes, got ${pdfBytes.length}`);
	return `fileName=${item.binary.data.fileName} | size=${pdfBytes.length} bytes | header="${pdfHeader}"`;
});

await runStep('3.3. Resource: invoice', 'invoice.changeStatus -> Change invoice status to PAID', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'invoice',
		operation: 'changeStatus',
		invoiceId: standardInvoiceId,
		status: 'PAID',
		paidAmount: 369,
	});
	const res = await finvoNode.execute.call(ctx);
	const updated = res[0][0].json;
	assert.equal(updated.id, standardInvoiceId);
	assert.equal(updated.status, 'PAID');
	return `invoiceId=${updated.id} | newStatus=${updated.status}`;
});

await runStep('3.4. Resource: payment', 'payment.create -> Create banking payment linked to invoice', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'payment',
		operation: 'create',
		name: 'Wpłata za fakturę n8n',
		price: 369,
		currency: 'PLN',
		paid: true,
		invoiceId: standardInvoiceId,
	});
	const res = await finvoNode.execute.call(ctx);
	const payment = res[0][0].json;
	assert.ok(payment.id, 'Expected created payment ID');
	assert.equal(Number(payment.price), 369);
	createdPaymentId = payment.id;
	return `paymentId=${createdPaymentId} | price=${payment.price} PLN`;
});

await runStep('3.4. Resource: payment', 'payment.getAll -> List banking payments with linked invoices', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'payment',
		operation: 'getAll',
		returnAll: false,
		limit: 20,
		includeInvoices: true,
	});
	const res = await finvoNode.execute.call(ctx);
	assert.ok(res[0].length >= 1, 'Expected at least 1 payment');
	const found = res[0].find((item) => item.json.id === createdPaymentId);
	assert.ok(found, 'Expected created payment in getAll list');
	return `payments count=${res[0].length} | found paymentId=${createdPaymentId}`;
});

await runStep('3.5. Resource: order', 'order.create -> Create sales order', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'order',
		operation: 'create',
		buyerName: 'Kontrahent n8n B2B Updated S.A.',
		buyerTaxNo: clientNip,
		buyerEmail: 'b2b-client@n8n-test.pl',
		currency: 'PLN',
		notes: 'Zamówienie sprzedażowe z n8n E2E',
		positions: {
			position: [
				{
					name: 'Pakiet wsparcia SLA n8n',
					quantity: 1,
					unit: 'szt.',
					tax: 23,
					priceNet: 500,
					totalPriceGross: 615,
				},
			],
		},
	});
	const res = await finvoNode.execute.call(ctx);
	const ord = res[0][0].json;
	assert.ok(ord.id, 'Expected created order ID');
	createdOrderId = ord.id;
	return `orderId=${createdOrderId} | number=${ord.number}`;
});

await runStep('3.5. Resource: order', 'order.convertToInvoice -> Convert order into VAT invoice', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'order',
		operation: 'convertToInvoice',
		orderId: createdOrderId,
		kind: 'VAT',
	});
	const res = await finvoNode.execute.call(ctx);
	const converted = res[0][0].json;
	const inv = converted.invoice || converted;
	assert.ok(inv.id, 'Expected converted invoice ID');
	convertedInvoiceId = inv.id;
	return `convertedInvoiceId=${convertedInvoiceId} | number=${inv.number || 'OK'}`;
});

await runStep('3.6. Resource: accounting', 'accounting.getKpirSummary -> Retrieve KPiR summary for 2026/11', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'accounting',
		operation: 'getKpirSummary',
		year: 2026,
		month: 11,
	});
	const res = await finvoNode.execute.call(ctx);
	const summary = res[0][0].json;
	assert.ok(summary && typeof summary === 'object', 'Expected KPiR summary object');
	assert.ok('sums' in summary || 'year' in summary, 'Expected sums/year in KPiR summary');
	return `year=${summary.year} | month=${summary.month} | col8_revenue=${summary.sums?.col8_revenue}`;
});

await runStep('3.6. Resource: accounting', 'accounting.generateJpkV7 -> Generate JPK_V7 XML declaration for 2026/11', async () => {
	const ctx = createLiveExecuteContext({
		resource: 'accounting',
		operation: 'generateJpkV7',
		year: 2026,
		month: 11,
		purpose: 1,
	});
	const res = await finvoNode.execute.call(ctx);
	const jpk = res[0][0].json;
	assert.ok(jpk && typeof jpk === 'object', 'Expected JPK_V7 output object');
	if (jpk.xml) {
		assert.ok(
			String(jpk.xml).includes('<JPK') || String(jpk.xml).includes('<?xml'),
			'Expected valid JPK XML content',
		);
	}
	return `year=${jpk.year || 2026} | month=${jpk.month || 11} | xmlLength=${jpk.xml ? jpk.xml.length : 'JSON'}`;
});

const triggerStaticData = {};
const targetWebhookUrl = 'https://example.com/n8n-webhook/finvo';
const targetEvents = ['invoice.created', 'invoice.paid'];
const webhookSecret = 'whsec_n8n_live_e2e_secret_2026';

function createLiveHookContext() {
	return {
		getWorkflowStaticData: () => triggerStaticData,
		getNodeWebhookUrl: () => targetWebhookUrl,
		getNodeParameter: (name, fallback) => {
			if (name === 'events') return targetEvents;
			if (name === 'verifySignature') return true;
			if (name === 'secret') return webhookSecret;
			return fallback;
		},
		getCredentials: async () => ({
			baseUrl: BASE_URL,
			apiKey: apiToken,
			companyId: '',
			webhookSecret,
		}),
		getNode: () => ({ name: 'Finvo Trigger', type: 'n8n-nodes-finvo.finvoTrigger', typeVersion: 1 }),
		helpers: {
			httpRequest: createLiveHttpRequestHelper(n8nHttpLog),
		},
	};
}

await runStep('4. FinvoTrigger Live', 'webhookMethods.default.create -> Register webhook in PostgreSQL via POST /api/v1/webhooks', async () => {
	const hookCtx = createLiveHookContext();
	const created = await finvoTriggerNode.webhookMethods.default.create.call(hookCtx);
	assert.equal(created, true, 'Expected webhookMethods.default.create to return true');
	assert.ok(triggerStaticData.webhookId, 'Expected webhookId stored in workflow staticData');

	const verifyRes = await rawHttp('GET', '/api/v1/webhooks', undefined, {
		'X-API-Key': apiToken,
	});
	assert.equal(verifyRes.status, 200);
	const list = Array.isArray(verifyRes.data)
		? verifyRes.data
		: verifyRes.data?.data || verifyRes.data?.webhooks || [];
	const dbWebhook = list.find((w) => w.id === triggerStaticData.webhookId);
	assert.ok(dbWebhook, 'Expected webhook record to exist in PostgreSQL');
	assert.equal(dbWebhook.url, targetWebhookUrl);
	return `webhookId=${triggerStaticData.webhookId} | url=${dbWebhook.url} | events=${dbWebhook.events}`;
});

await runStep('4. FinvoTrigger Live', 'webhookMethods.default.checkExists -> Confirms webhook exists on live backend', async () => {
	const hookCtx = createLiveHookContext();
	const exists = await finvoTriggerNode.webhookMethods.default.checkExists.call(hookCtx);
	assert.equal(exists, true, 'Expected checkExists to return true for active registered webhook');
	return `checkExists=true (webhookId=${triggerStaticData.webhookId})`;
});

await runStep('4. FinvoTrigger Live', 'webhook() -> Verifies HMAC-SHA256 signature and emits event to n8n workflow', async () => {
	const eventPayload = {
		event: 'invoice.paid',
		timestamp: new Date().toISOString(),
		data: {
			invoiceId: standardInvoiceId,
			status: 'PAID',
			priceGross: 369,
		},
	};
	const rawBody = JSON.stringify(eventPayload);
	const ts = Math.floor(Date.now() / 1000);
	const v1Sig = crypto
		.createHmac('sha256', webhookSecret)
		.update(`${ts}.${rawBody}`, 'utf8')
		.digest('hex');

	const webhookRes = await finvoTriggerNode.webhook.call({
		getRequestObject: () => ({ rawBody }),
		getResponseObject: () => ({
			status: (code) => ({
				json: (body) => {
					throw new Error(`Unexpected HTTP ${code}: ${JSON.stringify(body)}`);
				},
			}),
		}),
		getBodyData: () => eventPayload,
		getHeaderData: () => ({
			'x-webhook-signature': `t=${ts},v1=${v1Sig}`,
			'x-webhook-event': 'invoice.paid',
		}),
		getWorkflowStaticData: () => triggerStaticData,
		getNodeParameter: (name, fallback) => {
			if (name === 'verifySignature') return true;
			if (name === 'secret') return webhookSecret;
			return fallback;
		},
		getCredentials: async () => ({
			baseUrl: BASE_URL,
			apiKey: apiToken,
			webhookSecret,
		}),
		helpers: {
			returnJsonArray: (d) => [{ json: d }],
		},
	});

	assert.ok(Array.isArray(webhookRes.workflowData), 'Expected workflowData array');
	const emitted = webhookRes.workflowData[0][0].json;
	assert.equal(emitted.event, 'invoice.paid');
	assert.equal(emitted.data.invoiceId, standardInvoiceId);
	return `HMAC verified (t=${ts},v1=...) | emitted event="${emitted.event}"`;
});

await runStep('4. FinvoTrigger Live', 'webhookMethods.default.delete -> Deletes webhook from PostgreSQL via DELETE /api/v1/webhooks/:id', async () => {
	const deletedWebhookId = triggerStaticData.webhookId;
	const hookCtx = createLiveHookContext();
	const deleted = await finvoTriggerNode.webhookMethods.default.delete.call(hookCtx);
	assert.equal(deleted, true, 'Expected delete() to return true');
	assert.equal(triggerStaticData.webhookId, undefined, 'Expected staticData.webhookId to be cleared');

	const verifyRes = await rawHttp('GET', '/api/v1/webhooks', undefined, {
		'X-API-Key': apiToken,
	});
	assert.equal(verifyRes.status, 200);
	const list = Array.isArray(verifyRes.data)
		? verifyRes.data
		: verifyRes.data?.data || verifyRes.data?.webhooks || [];
	const stillThere = list.find((w) => w.id === deletedWebhookId);
	assert.equal(stillThere, undefined, 'Expected webhook to be removed from database');
	return `deletedWebhookId=${deletedWebhookId} | remainingWebhooks=${list.length}`;
});

console.log('\n================================================================================');
console.log(`  SUMMARY: ${passed} PASSED, ${failed} FAILED | Total n8n HTTP Calls: ${n8nHttpLog.length}`);
console.log('================================================================================');
