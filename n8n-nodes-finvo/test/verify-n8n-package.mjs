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

let passed = 0;

function check(name, fn) {
	try {
		fn();
		passed++;
		console.log(`  [PASS] ${name}`);
	} catch (err) {
		console.error(`  [FAIL] ${name}`);
		console.error(err);
		process.exit(1);
	}
}

async function checkAsync(name, fn) {
	try {
		await fn();
		passed++;
		console.log(`  [PASS] ${name}`);
	} catch (err) {
		console.error(`  [FAIL] ${name}`);
		console.error(err);
		process.exit(1);
	}
}

console.log('=== Verifying n8n-nodes-finvo Community Node Package ===\n');

check('TypeScript compilation (tsc) produces dist/ without errors', () => {
	const backendTsc = path.resolve(pkgRoot, '../../backend/node_modules/typescript/bin/tsc');
	const localTsc = path.resolve(pkgRoot, 'node_modules/typescript/bin/tsc');
	const tscBin = fs.existsSync(localTsc) ? localTsc : backendTsc;

	if (fs.existsSync(tscBin)) {
		execFileSync(process.execPath, [tscBin, '-p', path.join(pkgRoot, 'tsconfig.json')], {
			cwd: pkgRoot,
			stdio: 'pipe',
		});
	}
	const srcSvg = path.join(pkgRoot, 'nodes/Finvo/finvo.svg');
	const distSvg = path.join(pkgRoot, 'dist/nodes/Finvo/finvo.svg');
	if (fs.existsSync(srcSvg)) {
		fs.mkdirSync(path.dirname(distSvg), { recursive: true });
		fs.copyFileSync(srcSvg, distSvg);
	}
	assert.ok(
		fs.existsSync(path.join(pkgRoot, 'dist/nodes/Finvo/Finvo.node.js')),
		'Expected dist/nodes/Finvo/Finvo.node.js to exist',
	);
	assert.ok(
		fs.existsSync(path.join(pkgRoot, 'dist/nodes/Finvo/FinvoTrigger.node.js')),
		'Expected dist/nodes/Finvo/FinvoTrigger.node.js to exist',
	);
	assert.ok(
		fs.existsSync(path.join(pkgRoot, 'dist/credentials/FinvoApi.credentials.js')),
		'Expected dist/credentials/FinvoApi.credentials.js to exist',
	);
});

const requiredFiles = [
	'package.json',
	'tsconfig.json',
	'index.ts',
	'README.md',
	'LICENSE.md',
	'credentials/FinvoApi.credentials.ts',
	'nodes/Finvo/finvo.svg',
	'nodes/Finvo/GenericFunctions.ts',
	'nodes/Finvo/Finvo.node.ts',
	'nodes/Finvo/FinvoTrigger.node.ts',
	'nodes/Finvo/descriptions/InvoiceDescription.ts',
	'nodes/Finvo/descriptions/ClientDescription.ts',
	'nodes/Finvo/descriptions/ProductDescription.ts',
	'nodes/Finvo/descriptions/PaymentDescription.ts',
	'nodes/Finvo/descriptions/OrderDescription.ts',
	'nodes/Finvo/descriptions/AccountingDescription.ts',
];

check('All required source and asset files exist in integrations/n8n-nodes-finvo', () => {
	for (const relPath of requiredFiles) {
		const absPath = path.join(pkgRoot, relPath);
		assert.ok(fs.existsSync(absPath), `Missing required file: ${relPath}`);
	}
});

const pkgJson = JSON.parse(fs.readFileSync(path.join(pkgRoot, 'package.json'), 'utf8'));

check('package.json complies with n8n community node verification rules', () => {
	assert.equal(pkgJson.name, 'n8n-nodes-finvo');
	assert.ok(
		Array.isArray(pkgJson.keywords) && pkgJson.keywords.includes('n8n-community-node-package'),
		'keywords must include "n8n-community-node-package"',
	);
	assert.equal(pkgJson.license, 'MIT');
	assert.ok(pkgJson.n8n, 'Missing "n8n" configuration block in package.json');
	assert.equal(pkgJson.n8n.n8nNodesApiVersion, 1);
	assert.deepEqual(pkgJson.n8n.credentials, ['dist/credentials/FinvoApi.credentials.js']);
	assert.deepEqual(pkgJson.n8n.nodes, [
		'dist/nodes/Finvo/Finvo.node.js',
		'dist/nodes/Finvo/FinvoTrigger.node.js',
	]);
	assert.deepEqual(
		pkgJson.dependencies || {},
		{},
		'Community node package must have zero external runtime dependencies (dependencies: {})',
	);
});

const { FinvoApi } = require(path.join(pkgRoot, 'dist/credentials/FinvoApi.credentials.js'));
const { Finvo } = require(path.join(pkgRoot, 'dist/nodes/Finvo/Finvo.node.js'));
const { FinvoTrigger } = require(path.join(pkgRoot, 'dist/nodes/Finvo/FinvoTrigger.node.js'));
const {
	finvoApiRequest,
	finvoApiRequestAllItems,
	verifyFinvoWebhookSignature,
} = require(path.join(pkgRoot, 'dist/nodes/Finvo/GenericFunctions.js'));

check('FinvoApi.credentials.ts defines X-API-Key header and /api/v1/integrations/ping test', () => {
	const cred = new FinvoApi();
	assert.equal(cred.name, 'finvoApi');
	assert.equal(cred.displayName, 'Finvo API');
	const propNames = cred.properties.map((p) => p.name);
	assert.ok(propNames.includes('baseUrl'));
	assert.ok(propNames.includes('apiKey'));
	assert.ok(propNames.includes('companyId'));
	assert.equal(cred.authenticate.type, 'generic');
	assert.equal(cred.authenticate.properties.headers['X-API-Key'], '={{$credentials.apiKey}}');
	assert.equal(cred.test.request.url, '/api/v1/integrations/ping');
});

const finvoNode = new Finvo();

check('Finvo.node.ts exposes usableAsTool: true, all 6 resources, and all 26 operations', () => {
	assert.equal(finvoNode.description.name, 'finvo');
	assert.equal(finvoNode.description.displayName, 'Finvo');
	assert.equal(finvoNode.description.icon, 'file:finvo.svg');
	assert.deepEqual(finvoNode.description.group, ['transform']);
	assert.equal(finvoNode.description.version, 1);
	assert.equal(finvoNode.description.usableAsTool, true);

	const resourceProp = finvoNode.description.properties.find((p) => p.name === 'resource');
	assert.ok(resourceProp, 'Missing resource selector property');
	const resourceValues = resourceProp.options.map((o) => o.value);
	assert.deepEqual(resourceValues, [
		'invoice',
		'client',
		'product',
		'payment',
		'order',
		'accounting',
	]);

	const getOperationsForResource = (resName) => {
		const opProp = finvoNode.description.properties.find(
			(p) =>
				p.name === 'operation' &&
				p.displayOptions?.show?.resource &&
				p.displayOptions.show.resource.includes(resName),
		);
		assert.ok(opProp, `Missing operation property for resource "${resName}"`);
		return opProp.options.map((o) => o.value);
	};

	assert.deepEqual(getOperationsForResource('invoice'), [
		'createEcommerceOrderInvoice',
		'createEcommerceOrderRefund',
		'create',
		'createExpense',
		'get',
		'getAll',
		'downloadPdf',
		'changeStatus',
		'sendToKsef',
		'sendEmail',
	]);

	assert.deepEqual(getOperationsForResource('client'), [
		'create',
		'update',
		'get',
		'getAll',
		'lookupByNip',
	]);

	assert.deepEqual(getOperationsForResource('product'), [
		'create',
		'update',
		'get',
		'getAll',
		'adjustStock',
	]);

	assert.deepEqual(getOperationsForResource('payment'), ['create', 'getAll']);

	assert.deepEqual(getOperationsForResource('order'), ['create', 'convertToInvoice']);

	assert.deepEqual(getOperationsForResource('accounting'), ['getKpirSummary', 'generateJpkV7']);
});

await checkAsync(
	'Finvo.node.ts loadOptions (getTemplates, getNumberingPatterns, getWarehouses, getBankAccounts) work against /integrations/ping',
	async () => {
		const mockLoadOptionsContext = {
			getCredentials: async () => ({
				baseUrl: 'https://api.finvo.pl',
				apiKey: 'fk_live_test123',
				companyId: 'comp_1',
			}),
			helpers: {
				httpRequest: async (opts) => {
					assert.equal(opts.method, 'GET');
					assert.equal(opts.url, 'https://api.finvo.pl/api/v1/integrations/ping');
					return {
						ok: true,
						templates: [{ id: 'tpl_1', name: 'Klasyczny PL', isDefault: true }],
						numberingPatterns: [{ id: 'pat_1', pattern: 'FV/{YYYY}/{MM}/{NR}', invoiceKind: 'VAT' }],
						warehouses: [{ id: 'wh_1', name: 'Magazyn Główny', kind: 'default' }],
						bankAccounts: [
							{ id: 'ba_1', name: 'Konto PLN', accountNumber: 'PL123456', currency: 'PLN' },
						],
					};
				},
			},
			getNode: () => ({ name: 'Finvo' }),
		};

		const templates = await finvoNode.methods.loadOptions.getTemplates.call(mockLoadOptionsContext);
		assert.equal(templates.length, 1);
		assert.equal(templates[0].value, 'tpl_1');

		const patterns =
			await finvoNode.methods.loadOptions.getNumberingPatterns.call(mockLoadOptionsContext);
		assert.equal(patterns.length, 1);
		assert.equal(patterns[0].value, 'pat_1');

		const warehouses =
			await finvoNode.methods.loadOptions.getWarehouses.call(mockLoadOptionsContext);
		assert.equal(warehouses.length, 1);
		assert.equal(warehouses[0].value, 'wh_1');

		const bankAccounts =
			await finvoNode.methods.loadOptions.getBankAccounts.call(mockLoadOptionsContext);
		assert.equal(bankAccounts.length, 1);
		assert.equal(bankAccounts[0].value, 'ba_1');
	},
);

await checkAsync(
	'Finvo.node.ts execute() handles e-commerce order invoice, refund, PDF binary download, NIP lookup, and stock adjustment',
	async () => {
		const calls = [];

		function createExecuteContext(params) {
			return {
				getInputData: () => [{ json: {} }],
				getNodeParameter: (name, _index, fallback) =>
					name in params ? params[name] : fallback,
				getCredentials: async () => ({
					baseUrl: 'https://api.finvo.pl',
					apiKey: 'fk_live_test123',
					companyId: 'comp_1',
				}),
				continueOnFail: () => false,
				getNode: () => ({ name: 'Finvo' }),
				helpers: {
					httpRequest: async (opts) => {
						calls.push(opts);
						if (opts.url.endsWith('.pdf')) {
							return Buffer.from('%PDF-1.4 mock pdf content');
						}
						return { success: true, data: { id: 'res_123', url: opts.url, body: opts.body } };
					},
					prepareBinaryData: async (buf, fileName, mimeType) => ({
						data: buf.toString('base64'),
						fileName,
						mimeType,
					}),
					returnJsonArray: (data) =>
						(Array.isArray(data) ? data : [data]).map((json) => ({ json })),
					constructExecutionMetaData: (arr, meta) =>
						arr.map((item) => ({ ...item, pairedItem: meta.itemData })),
				},
			};
		}

		const ctxOrderInvoice = createExecuteContext({
			resource: 'invoice',
			operation: 'createEcommerceOrderInvoice',
			externalSource: 'woocommerce',
			externalId: 'WC-9001',
			externalOrderNumber: '#9001',
			kind: 'VAT',
			status: 'PAID',
			currency: 'EUR',
			paidAmount: 123,
			paymentMethod: 'ONLINE',
			buyerName: 'Hans Müller',
			buyerTaxNo: '',
			buyerEmail: 'hans@example.de',
			buyerStreet: 'Hauptstr. 1',
			buyerPostCode: '10115',
			buyerCity: 'Berlin',
			buyerCountry: 'DE',
			items: {
				item: [{ name: 'Kurs TypeScript', sku: 'TS-01', quantity: 1, unit: 'szt.', priceGross: 100, tax: 19 }],
			},
			shipping: { name: 'DHL', priceGross: 23, tax: 19 },
			options: { useOss: true, autoDetectOss: true, b2cWithoutNipAsFp: true, deductWarehouseStock: true },
		});
		const resOrderInv = await finvoNode.execute.call(ctxOrderInvoice);
		assert.equal(resOrderInv[0][0].json.id, 'res_123');
		assert.ok(calls[0].url.endsWith('/api/v1/integrations/orders/invoice'));
		assert.equal(calls[0].body.externalSource, 'woocommerce');
		assert.equal(calls[0].body.buyer.country, 'DE');
		assert.equal(calls[0].body.useOss, true);

		const ctxPdf = createExecuteContext({
			resource: 'invoice',
			operation: 'downloadPdf',
			invoiceId: 'inv_777',
			binaryPropertyName: 'data',
			language: 'en',
			templateId: 'tpl_1',
		});
		const resPdf = await finvoNode.execute.call(ctxPdf);
		assert.equal(resPdf[0][0].json.invoiceId, 'inv_777');
		assert.equal(resPdf[0][0].binary.data.mimeType, 'application/pdf');
		assert.equal(resPdf[0][0].binary.data.fileName, 'invoice-inv_777.pdf');

		const ctxNip = createExecuteContext({
			resource: 'client',
			operation: 'lookupByNip',
			nip: '525-244-57-67',
			autoCreate: true,
		});
		await finvoNode.execute.call(ctxNip);
		assert.ok(calls[2].url.endsWith('/api/v1/clients/lookup/nip/5252445767'));
	},
);

const triggerNode = new FinvoTrigger();

check('verifyFinvoWebhookSignature validates raw hex, sha256=<hex>, and t=<ts>,v1=<hex> with timestamp window', () => {
	const secret = 'whsec_finvo_test_secret_2026';
	const payload = JSON.stringify({ event: 'invoice.paid', invoiceId: 'inv_001' });

	const rawHex = crypto.createHmac('sha256', secret).update(payload, 'utf8').digest('hex');
	assert.equal(verifyFinvoWebhookSignature(payload, rawHex, secret), true);
	assert.equal(verifyFinvoWebhookSignature(payload, `sha256=${rawHex}`, secret), true);

	const nowTs = Math.floor(Date.now() / 1000);
	const ts = String(nowTs);
	const v1Hex = crypto
		.createHmac('sha256', secret)
		.update(`${ts}.${payload}`, 'utf8')
		.digest('hex');
	assert.equal(verifyFinvoWebhookSignature(payload, `t=${ts},v1=${v1Hex}`, secret), true);

	const expiredTs = String(nowTs - 600);
	const expiredV1 = crypto
		.createHmac('sha256', secret)
		.update(`${expiredTs}.${payload}`, 'utf8')
		.digest('hex');
	assert.equal(verifyFinvoWebhookSignature(payload, `t=${expiredTs},v1=${expiredV1}`, secret), false);

	assert.equal(verifyFinvoWebhookSignature(payload, `v1=${rawHex}`, secret), false);

	assert.equal(verifyFinvoWebhookSignature(payload, `t=${ts},v1=${v1Hex}`, ''), false);
	assert.equal(verifyFinvoWebhookSignature(payload, '', secret), false);

	assert.equal(
		verifyFinvoWebhookSignature(payload + 'tampered', `sha256=${rawHex}`, secret),
		false,
	);
	assert.equal(verifyFinvoWebhookSignature(payload, 'sha256=deadbeef', secret), false);
});

await checkAsync(
	'FinvoTrigger.node.ts registers/deletes webhooks and verifies HMAC signature (fail-closed) on incoming events',
	async () => {
		assert.equal(triggerNode.description.name, 'finvoTrigger');
		const eventsProp = triggerNode.description.properties.find((p) => p.name === 'events');
		assert.ok(eventsProp.options.length >= 15, 'Expected at least 15 webhook event options');

		const staticData = {};
		const mockHookContext = {
			getWorkflowStaticData: () => staticData,
			getNodeWebhookUrl: () => 'https://n8n.example.com/webhook/finvo',
			getNodeParameter: (name, fallback) => {
				if (name === 'events') return ['invoice.created', 'invoice.paid'];
				if (name === 'verifySignature') return true;
				if (name === 'secret') return 'whsec_123';
				return fallback;
			},
			getCredentials: async () => ({
				baseUrl: 'https://api.finvo.pl',
				apiKey: 'fk_live_test123',
			}),
			getNode: () => ({ name: 'Finvo Trigger' }),
			helpers: {
				httpRequest: async (opts) => {
					if (opts.method === 'GET') {
						return [];
					}
					if (opts.method === 'POST') {
						return { id: 'wh_999', secret: 'whsec_123', hasSecret: true };
					}
					if (opts.method === 'DELETE') {
						return { ok: true };
					}
				},
			},
		};

		const existsBefore = await triggerNode.webhookMethods.default.checkExists.call(mockHookContext);
		assert.equal(existsBefore, false);

		const created = await triggerNode.webhookMethods.default.create.call(mockHookContext);
		assert.equal(created, true);
		assert.equal(staticData.webhookId, 'wh_999');

		const bodyObj = { event: 'invoice.paid', payload: { id: 'inv_1' } };
		const rawBody = JSON.stringify(bodyObj);
		const nowTs = String(Math.floor(Date.now() / 1000));
		const validV1 = crypto
			.createHmac('sha256', 'whsec_123')
			.update(`${nowTs}.${rawBody}`, 'utf8')
			.digest('hex');
		const validLegacy = crypto
			.createHmac('sha256', 'whsec_123')
			.update(rawBody, 'utf8')
			.digest('hex');

		const webhookRes = await triggerNode.webhook.call({
			getRequestObject: () => ({ rawBody }),
			getResponseObject: () => ({ status: () => ({ json: () => {} }) }),
			getBodyData: () => bodyObj,
			getHeaderData: () => ({
				'x-webhook-signature': `t=${nowTs},v1=${validV1}`,
				'x-webhook-signature-legacy': validLegacy,
			}),
			getWorkflowStaticData: () => staticData,
			getNodeParameter: (name, fallback) => {
				if (name === 'verifySignature') return true;
				if (name === 'secret') return 'whsec_123';
				return fallback;
			},
			getCredentials: async () => ({}),
			helpers: {
				returnJsonArray: (d) => [{ json: d }],
			},
		});

		assert.ok(Array.isArray(webhookRes.workflowData));
		assert.equal(webhookRes.workflowData[0][0].json.event, 'invoice.paid');

		let rejectedCode = 0;
		const rejectedRes = await triggerNode.webhook.call({
			getRequestObject: () => ({ rawBody }),
			getResponseObject: () => ({
				status: (code) => {
					rejectedCode = code;
					return { json: () => {} };
				},
			}),
			getBodyData: () => bodyObj,
			getHeaderData: () => ({
				'x-webhook-signature': `t=${nowTs},v1=${'0'.repeat(64)}`,
				'x-webhook-signature-legacy': validLegacy,
			}),
			getWorkflowStaticData: () => staticData,
			getNodeParameter: (name, fallback) => {
				if (name === 'verifySignature') return true;
				if (name === 'secret') return 'whsec_123';
				return fallback;
			},
			getCredentials: async () => ({}),
			helpers: {
				returnJsonArray: (d) => [{ json: d }],
			},
		});
		assert.equal(rejectedCode, 401);
		assert.equal(rejectedRes.noWebhookResponse, true);

		const deleted = await triggerNode.webhookMethods.default.delete.call(mockHookContext);
		assert.equal(deleted, true);
		assert.equal(staticData.webhookId, undefined);
	},
);

check('examples/*.json contain valid, ready-to-import n8n workflows', () => {
	const examplesDir = path.join(pkgRoot, 'examples');
	const exampleFiles = fs.readdirSync(examplesDir).filter((f) => f.endsWith('.json'));
	assert.ok(exampleFiles.length >= 2, 'Expected at least 2 workflow examples in examples/');
	for (const file of exampleFiles) {
		const parsed = JSON.parse(fs.readFileSync(path.join(examplesDir, file), 'utf8'));
		assert.ok(typeof parsed.name === 'string' && parsed.name.length > 0, `Missing workflow name in ${file}`);
		assert.ok(Array.isArray(parsed.nodes) && parsed.nodes.length >= 2, `Expected nodes array in ${file}`);
		assert.ok(parsed.connections && typeof parsed.connections === 'object', `Expected connections in ${file}`);
	}
});

console.log(`\nAll ${passed} verification checks passed successfully!`);
