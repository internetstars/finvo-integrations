import type {
	IDataObject,
	IExecuteFunctions,
	ILoadOptionsFunctions,
	INodeExecutionData,
	INodePropertyOptions,
	INodeType,
	INodeTypeDescription,
} from 'n8n-workflow';
import { NodeConnectionType } from 'n8n-workflow';
import {
	cleanObject,
	finvoApiRequest,
	finvoApiRequestAllItems,
} from './GenericFunctions';
import { invoiceFields, invoiceOperations } from './descriptions/InvoiceDescription';
import { clientFields, clientOperations } from './descriptions/ClientDescription';
import { productFields, productOperations } from './descriptions/ProductDescription';
import { paymentFields, paymentOperations } from './descriptions/PaymentDescription';
import { orderFields, orderOperations } from './descriptions/OrderDescription';
import { accountingFields, accountingOperations } from './descriptions/AccountingDescription';

function extractFixedCollectionArray(
	raw: unknown,
	collectionKey: string,
): IDataObject[] {
	if (Array.isArray(raw)) {
		return raw as IDataObject[];
	}
	if (raw && typeof raw === 'object') {
		const obj = raw as IDataObject;
		if (Array.isArray(obj[collectionKey])) {
			return obj[collectionKey] as IDataObject[];
		}
		for (const val of Object.values(obj)) {
			if (Array.isArray(val)) {
				return val as IDataObject[];
			}
		}
	}
	return [];
}

function extractListResponseItems(responseData: any, fallbackKey?: string): IDataObject[] {
	if (Array.isArray(responseData)) {
		return responseData as IDataObject[];
	}
	if (!responseData || typeof responseData !== 'object') {
		return [];
	}
	const keys = [
		...(fallbackKey ? [fallbackKey] : []),
		'items',
		'data',
		'results',
		'invoices',
		'clients',
		'products',
		'payments',
		'orders',
	];
	for (const key of keys) {
		if (Array.isArray(responseData[key])) {
			return responseData[key] as IDataObject[];
		}
	}
	return [responseData as IDataObject];
}

async function fetchPaginatedList(
	ctx: IExecuteFunctions,
	endpoint: string,
	qs: IDataObject,
	returnAll: boolean,
	limit: number,
	fallbackKey: string,
): Promise<IDataObject[]> {
	if (returnAll) {
		return finvoApiRequestAllItems.call(ctx, 'GET', endpoint, {}, qs);
	}
	const targetLimit = Math.max(1, Math.floor(limit || 50));
	if (targetLimit <= 100) {
		const res = await finvoApiRequest.call(ctx, 'GET', endpoint, {}, {
			...qs,
			page: 1,
			per_page: targetLimit,
		});
		return extractListResponseItems(res, fallbackKey).slice(0, targetLimit);
	}
	const collected: IDataObject[] = [];
	for (let page = 1; collected.length < targetLimit && page <= 50; page++) {
		const perPage = Math.min(100, targetLimit - collected.length);
		const res = await finvoApiRequest.call(ctx, 'GET', endpoint, {}, {
			...qs,
			page,
			per_page: perPage,
		});
		const pageItems = extractListResponseItems(res, fallbackKey);
		collected.push(...pageItems);
		const total = Number(res?.total ?? 0);
		if (pageItems.length === 0 || pageItems.length < perPage || (total > 0 && collected.length >= total)) {
			break;
		}
	}
	return collected.slice(0, targetLimit);
}

export class Finvo implements INodeType {
	description: INodeTypeDescription = {
		displayName: 'Finvo',
		name: 'finvo',
		icon: 'file:finvo.svg',
		group: ['transform'],
		version: 1,
		subtitle: '={{$parameter["operation"] + ": " + $parameter["resource"]}}',
		description:
			'Automate Polish invoicing, KSeF 2.0 (FA(3)), e-commerce orders & refunds (VAT OSS), CRM clients (GUS/KAS lookup), warehouse (WMS), banking payments, and JPK_V7/KPiR accounting in Finvo',
		defaults: {
			name: 'Finvo',
		},
		inputs: [NodeConnectionType.Main],
		outputs: [NodeConnectionType.Main],
		usableAsTool: true,
		credentials: [
			{
				name: 'finvoApi',
				required: true,
			},
		],
		properties: [
			{
				displayName: 'Resource',
				name: 'resource',
				type: 'options',
				noDataExpression: true,
				options: [
					{
						name: 'Invoice',
						value: 'invoice',
						description:
							'Create sales, expense, and idempotent e-commerce invoices/refunds, download PDFs, and submit to KSeF',
					},
					{
						name: 'Client',
						value: 'client',
						description:
							'Manage CRM counterparties and lookup Polish companies in GUS REGON & KAS White List by NIP',
					},
					{
						name: 'Product',
						value: 'product',
						description: 'Manage product catalog and adjust warehouse stock levels (PZ, WZ, PW, RW)',
					},
					{
						name: 'Payment',
						value: 'payment',
						description: 'Record and list incoming/outgoing banking payments linked to invoices',
					},
					{
						name: 'Order',
						value: 'order',
						description: 'Create sales orders and convert them into invoices',
					},
					{
						name: 'Accounting',
						value: 'accounting',
						description: 'Retrieve monthly KPiR ledger summaries and generate JPK_V7 XML declarations',
					},
				],
				default: 'invoice',
			},
			...invoiceOperations,
			...invoiceFields,
			...clientOperations,
			...clientFields,
			...productOperations,
			...productFields,
			...paymentOperations,
			...paymentFields,
			...orderOperations,
			...orderFields,
			...accountingOperations,
			...accountingFields,
		],
	};

	methods = {
		loadOptions: {
			async getTemplates(this: ILoadOptionsFunctions): Promise<INodePropertyOptions[]> {
				const response = await finvoApiRequest.call(this, 'GET', '/integrations/ping');
				const templates = Array.isArray(response?.templates) ? response.templates : [];
				return templates.map((tpl: IDataObject) => ({
					name: tpl.isDefault ? `${tpl.name} (Default)` : String(tpl.name || tpl.id),
					value: String(tpl.id),
				}));
			},

			async getNumberingPatterns(this: ILoadOptionsFunctions): Promise<INodePropertyOptions[]> {
				const response = await finvoApiRequest.call(this, 'GET', '/integrations/ping');
				const patterns = Array.isArray(response?.numberingPatterns)
					? response.numberingPatterns
					: [];
				return patterns.map((pat: IDataObject) => ({
					name: `${pat.pattern || pat.prefix || pat.id}${pat.invoiceKind ? ` (${pat.invoiceKind})` : ''}`,
					value: String(pat.id),
				}));
			},

			async getWarehouses(this: ILoadOptionsFunctions): Promise<INodePropertyOptions[]> {
				const response = await finvoApiRequest.call(this, 'GET', '/integrations/ping');
				const warehouses = Array.isArray(response?.warehouses) ? response.warehouses : [];
				return warehouses.map((wh: IDataObject) => ({
					name: wh.kind ? `${wh.name} (${wh.kind})` : String(wh.name || wh.id),
					value: String(wh.id),
				}));
			},

			async getBankAccounts(this: ILoadOptionsFunctions): Promise<INodePropertyOptions[]> {
				const response = await finvoApiRequest.call(this, 'GET', '/integrations/ping');
				const bankAccounts = Array.isArray(response?.bankAccounts) ? response.bankAccounts : [];
				return bankAccounts.map((acc: IDataObject) => ({
					name: `${acc.name || 'Account'} - ${acc.accountNumber || acc.id}${acc.currency ? ` (${acc.currency})` : ''}`,
					value: String(acc.id),
				}));
			},
		},
	};

	async execute(this: IExecuteFunctions): Promise<INodeExecutionData[][]> {
		const items = this.getInputData();
		const returnData: INodeExecutionData[] = [];

		for (let i = 0; i < items.length; i++) {
			try {
				const resource = this.getNodeParameter('resource', i) as string;
				const operation = this.getNodeParameter('operation', i) as string;
				let responseData: any;

				if (resource === 'invoice') {
					if (operation === 'createEcommerceOrderInvoice') {
						const externalSource = this.getNodeParameter('externalSource', i) as string;
						const externalId = this.getNodeParameter('externalId', i) as string;
						const externalOrderNumber = this.getNodeParameter(
							'externalOrderNumber',
							i,
							'',
						) as string;
						const kind = this.getNodeParameter('kind', i, 'VAT') as string;
						const status = this.getNodeParameter('status', i, 'PAID') as string;
						const currency = this.getNodeParameter('currency', i, 'PLN') as string;
						const paidAmount = this.getNodeParameter('paidAmount', i, 0) as number;
						const paymentMethod = this.getNodeParameter('paymentMethod', i, 'ONLINE') as string;

						const buyerName = this.getNodeParameter('buyerName', i, '') as string;
						const buyerTaxNo = this.getNodeParameter('buyerTaxNo', i, '') as string;
						const buyerEmail = this.getNodeParameter('buyerEmail', i, '') as string;
						const buyerStreet = this.getNodeParameter('buyerStreet', i, '') as string;
						const buyerPostCode = this.getNodeParameter('buyerPostCode', i, '') as string;
						const buyerCity = this.getNodeParameter('buyerCity', i, '') as string;
						const buyerCountry = this.getNodeParameter('buyerCountry', i, 'PL') as string;

						const rawItems = this.getNodeParameter('items', i, {}) as IDataObject;
						const orderItems = extractFixedCollectionArray(rawItems, 'item').map((item) =>
							cleanObject({
								name: item.name,
								sku: item.sku,
								quantity: Number(item.quantity ?? 1),
								unit: item.unit || 'szt.',
								priceGross:
									item.priceGross !== undefined && Number(item.priceGross) !== 0
										? Number(item.priceGross)
										: undefined,
								priceNet:
									item.priceNet !== undefined && Number(item.priceNet) !== 0
										? Number(item.priceNet)
										: undefined,
								tax: item.tax !== undefined ? Number(item.tax) : 23,
							}),
						);

						const rawShipping = this.getNodeParameter('shipping', i, {}) as IDataObject;
						const shippingObj =
							rawShipping &&
							typeof rawShipping === 'object' &&
							rawShipping.priceGross !== undefined &&
							Number(rawShipping.priceGross) > 0
								? cleanObject({
										name: rawShipping.name || 'Koszt dostawy',
										priceGross: Number(rawShipping.priceGross),
										tax: rawShipping.tax !== undefined ? Number(rawShipping.tax) : 23,
									})
								: undefined;

						const optionsParam = this.getNodeParameter('options', i, {}) as IDataObject;
						const useOss =
							optionsParam.useOss !== undefined ? Boolean(optionsParam.useOss) : undefined;
						const autoDetectOss =
							optionsParam.autoDetectOss !== undefined
								? Boolean(optionsParam.autoDetectOss)
								: undefined;
						const b2cWithoutNipAsFp =
							optionsParam.b2cWithoutNipAsFp !== undefined
								? Boolean(optionsParam.b2cWithoutNipAsFp)
								: undefined;
						const deductWarehouseStock =
							optionsParam.deductWarehouseStock !== undefined
								? Boolean(optionsParam.deductWarehouseStock)
								: undefined;
						const templateId = (optionsParam.templateId as string) || '';
						const bankAccountId = (optionsParam.bankAccountId as string) || '';

						const body: IDataObject = cleanObject({
							externalSource,
							externalId,
							externalOrderNumber,
							kind,
							status,
							currency,
							paidAmount: paidAmount > 0 ? paidAmount : undefined,
							paymentMethod,
							useOss,
							autoDetectOss,
							notes: optionsParam.notes,
							buyer: cleanObject({
								name: buyerName,
								taxNo: buyerTaxNo,
								email: buyerEmail,
								street: buyerStreet,
								postCode: buyerPostCode,
								city: buyerCity,
								country: buyerCountry || 'PL',
								isCompany: Boolean(buyerTaxNo && String(buyerTaxNo).trim().length > 0),
							}),
							items: orderItems,
							shipping: shippingObj,
							options: cleanObject({
								b2cWithoutNipAsFp,
								deductWarehouseStock,
								templateId,
								bankAccountId,
							}),
						});

						responseData = await finvoApiRequest.call(
							this,
							'POST',
							'/integrations/orders/invoice',
							body,
						);
					} else if (operation === 'createEcommerceOrderRefund') {
						const externalSource = this.getNodeParameter('externalSource', i) as string;
						const externalOrderId = this.getNodeParameter('externalOrderId', i) as string;
						const externalRefundId = this.getNodeParameter('externalRefundId', i) as string;
						const isFullRefund = this.getNodeParameter('isFullRefund', i, true) as boolean;
						const reason = this.getNodeParameter('reason', i, '') as string;
						const refundShippingGross = this.getNodeParameter(
							'refundShippingGross',
							i,
							0,
						) as number;
						const rawRefundedItems = this.getNodeParameter('refundedItems', i, {}) as IDataObject;
						const refundedItems = extractFixedCollectionArray(rawRefundedItems, 'item').map(
							(item) =>
								cleanObject({
									name: item.name,
									sku: item.sku,
									refundedQuantity:
										item.refundedQuantity !== undefined ? Number(item.refundedQuantity) : 1,
									refundedGrossAmount:
										item.refundedGrossAmount !== undefined &&
										Number(item.refundedGrossAmount) > 0
											? Number(item.refundedGrossAmount)
											: undefined,
								}),
						);

						const body: IDataObject = cleanObject({
							externalSource,
							externalOrderId,
							externalRefundId,
							isFullRefund,
							reason,
							refundShippingGross: refundShippingGross > 0 ? refundShippingGross : undefined,
							refundedItems: refundedItems.length > 0 ? refundedItems : undefined,
						});

						responseData = await finvoApiRequest.call(
							this,
							'POST',
							'/integrations/orders/refund',
							body,
						);
					} else if (operation === 'create') {
						const kind = this.getNodeParameter('kind', i, 'VAT') as string;
						const status = this.getNodeParameter('status', i, 'ISSUED') as string;
						const buyerName = this.getNodeParameter('buyerName', i) as string;
						const buyerTaxNo = this.getNodeParameter('buyerTaxNo', i, '') as string;
						const buyerEmail = this.getNodeParameter('buyerEmail', i, '') as string;
						const issueDate = this.getNodeParameter('issueDate', i, '') as string;
						const sellDate = this.getNodeParameter('sellDate', i, '') as string;
						const paymentTo = this.getNodeParameter('paymentTo', i, '') as string;
						const currency = this.getNodeParameter('currency', i, 'PLN') as string;
						const paidAmount = this.getNodeParameter('paidAmount', i, 0) as number;
						const rawPositions = this.getNodeParameter('positions', i, {}) as IDataObject;
						const additionalFields = this.getNodeParameter(
							'additionalFields',
							i,
							{},
						) as IDataObject;

						const positions = extractFixedCollectionArray(rawPositions, 'position').map((pos) =>
							cleanObject({
								name: pos.name,
								quantity: Number(pos.quantity ?? 1),
								unit: pos.unit || 'szt.',
								tax: Number(pos.tax ?? 23),
								priceNet:
									pos.priceNet !== undefined && Number(pos.priceNet) !== 0
										? Number(pos.priceNet)
										: undefined,
								priceGross:
									pos.priceGross !== undefined && Number(pos.priceGross) !== 0
										? Number(pos.priceGross)
										: undefined,
							}),
						);

						const body: IDataObject = cleanObject({
							kind,
							status,
							buyerName,
							buyerTaxNo,
							buyerEmail,
							issueDate,
							sellDate,
							paymentTo,
							currency,
							paidAmount: paidAmount > 0 ? paidAmount : undefined,
							positions,
							...additionalFields,
						});

						responseData = await finvoApiRequest.call(this, 'POST', '/invoices', body);
					} else if (operation === 'createExpense') {
						const number = this.getNodeParameter('number', i) as string;
						const sellerName = this.getNodeParameter('sellerName', i) as string;
						const sellerTaxNo = this.getNodeParameter('sellerTaxNo', i, '') as string;
						const issueDate = this.getNodeParameter('issueDate', i, '') as string;
						const paymentTo = this.getNodeParameter('paymentTo', i, '') as string;
						const currency = this.getNodeParameter('currency', i, 'PLN') as string;
						const rawPositions = this.getNodeParameter('positions', i, {}) as IDataObject;

						const positions = extractFixedCollectionArray(rawPositions, 'position').map((pos) =>
							cleanObject({
								name: pos.name,
								quantity: Number(pos.quantity ?? 1),
								unit: pos.unit || 'szt.',
								tax: Number(pos.tax ?? 23),
								priceNet:
									pos.priceNet !== undefined && Number(pos.priceNet) !== 0
										? Number(pos.priceNet)
										: undefined,
								priceGross:
									pos.priceGross !== undefined && Number(pos.priceGross) !== 0
										? Number(pos.priceGross)
										: undefined,
							}),
						);

						const body: IDataObject = cleanObject({
							kind: 'VAT',
							income: false,
							number,
							sellerName,
							supplierName: sellerName,
							sellerTaxNo,
							supplierTaxNo: sellerTaxNo,
							issueDate,
							paymentTo,
							currency,
							positions,
						});

						responseData = await finvoApiRequest.call(this, 'POST', '/invoices/expense', body);
					} else if (operation === 'get') {
						const invoiceId = this.getNodeParameter('invoiceId', i) as string;
						responseData = await finvoApiRequest.call(this, 'GET', `/invoices/${invoiceId}`);
					} else if (operation === 'getAll') {
						const returnAll = this.getNodeParameter('returnAll', i, false) as boolean;
						const limit = returnAll ? 100 : (this.getNodeParameter('limit', i, 50) as number);
						const filters = this.getNodeParameter('filters', i, {}) as IDataObject;
						const qs: IDataObject = cleanObject({
							status: filters.status,
							kind: filters.kind,
							income: filters.income,
							search: filters.search,
							date_from: filters.dateFrom,
							date_to: filters.dateTo,
						});

						responseData = await fetchPaginatedList(
							this,
							'/invoices',
							qs,
							returnAll,
							limit,
							'invoices',
						);
					} else if (operation === 'downloadPdf') {
						const invoiceId = this.getNodeParameter('invoiceId', i) as string;
						const binaryPropertyName = this.getNodeParameter(
							'binaryPropertyName',
							i,
							'data',
						) as string;
						const language = this.getNodeParameter('language', i, 'pl') as string;
						const templateId = this.getNodeParameter('templateId', i, '') as string;

						const qs: IDataObject = cleanObject({
							lang: language,
							templateId,
						});

						const pdfBuffer = await finvoApiRequest.call(
							this,
							'GET',
							`/invoices/${invoiceId}.pdf`,
							{},
							qs,
							{ encoding: 'arraybuffer' },
						);

						const fileName = `invoice-${invoiceId}.pdf`;
						const binaryData = await this.helpers.prepareBinaryData(
							Buffer.from(pdfBuffer),
							fileName,
							'application/pdf',
						);

						returnData.push({
							json: {
								invoiceId,
								fileName,
								language,
								mimeType: 'application/pdf',
							},
							binary: {
								[binaryPropertyName]: binaryData,
							},
							pairedItem: { item: i },
						});
						continue;
					} else if (operation === 'changeStatus') {
						const invoiceId = this.getNodeParameter('invoiceId', i) as string;
						const status = this.getNodeParameter('status', i) as string;
						const paidAmount = this.getNodeParameter('paidAmount', i, 0) as number;
						const body: IDataObject = cleanObject({
							status,
							paidAmount: paidAmount > 0 ? paidAmount : undefined,
						});

						responseData = await finvoApiRequest.call(
							this,
							'POST',
							`/invoices/${invoiceId}/change_status`,
							body,
						);
					} else if (operation === 'sendToKsef') {
						const invoiceId = this.getNodeParameter('invoiceId', i) as string;
						const offlineMode = this.getNodeParameter('offlineMode', i, false) as boolean;
						responseData = await finvoApiRequest.call(
							this,
							'POST',
							`/invoices/${invoiceId}/ksef/send`,
							{ offlineMode },
						);
					} else if (operation === 'sendEmail') {
						const invoiceId = this.getNodeParameter('invoiceId', i) as string;
						const email = this.getNodeParameter('email', i) as string;
						const subject = this.getNodeParameter('subject', i, '') as string;
						const message = this.getNodeParameter('message', i, '') as string;

						const body: IDataObject = cleanObject({
							email_to: email,
							email_subject: subject,
							email_body: message,
						});

						responseData = await finvoApiRequest.call(
							this,
							'POST',
							`/invoices/${invoiceId}/send_by_email`,
							body,
						);
					} else {
						throw new Error(`Unsupported invoice operation: ${operation}`);
					}
				}

				else if (resource === 'client') {
					if (operation === 'create') {
						const body: IDataObject = cleanObject({
							name: this.getNodeParameter('name', i) as string,
							taxNo: this.getNodeParameter('taxNo', i, '') as string,
							email: this.getNodeParameter('email', i, '') as string,
							phone: this.getNodeParameter('phone', i, '') as string,
							street: this.getNodeParameter('street', i, '') as string,
							postCode: this.getNodeParameter('postCode', i, '') as string,
							city: this.getNodeParameter('city', i, '') as string,
							country: this.getNodeParameter('country', i, 'PL') as string,
							isCompany: this.getNodeParameter('isCompany', i, true) as boolean,
						});
						responseData = await finvoApiRequest.call(this, 'POST', '/clients', body);
					} else if (operation === 'update') {
						const clientId = this.getNodeParameter('clientId', i) as string;
						const updateFields = this.getNodeParameter('updateFields', i, {}) as IDataObject;
						responseData = await finvoApiRequest.call(
							this,
							'PUT',
							`/clients/${clientId}`,
							cleanObject(updateFields),
						);
					} else if (operation === 'get') {
						const clientId = this.getNodeParameter('clientId', i) as string;
						responseData = await finvoApiRequest.call(this, 'GET', `/clients/${clientId}`);
					} else if (operation === 'getAll') {
						const returnAll = this.getNodeParameter('returnAll', i, false) as boolean;
						const limit = returnAll ? 100 : (this.getNodeParameter('limit', i, 50) as number);
						const filters = this.getNodeParameter('filters', i, {}) as IDataObject;
						const qs: IDataObject = cleanObject({
							name: filters.name,
							tax_no: filters.taxNo,
							email: filters.email,
						});

						responseData = await fetchPaginatedList(
							this,
							'/clients',
							qs,
							returnAll,
							limit,
							'clients',
						);
					} else if (operation === 'lookupByNip') {
						const rawNip = this.getNodeParameter('nip', i) as string;
						const nip = String(rawNip).replace(/[\s-]/g, '').trim();
						const autoCreate = this.getNodeParameter('autoCreate', i, false) as boolean;
						responseData = await finvoApiRequest.call(
							this,
							'GET',
							`/clients/lookup/nip/${encodeURIComponent(nip)}`,
							{},
							{ auto_create: autoCreate },
						);
					} else {
						throw new Error(`Unsupported client operation: ${operation}`);
					}
				}

				else if (resource === 'product') {
					if (operation === 'create') {
						const body: IDataObject = cleanObject({
							name: this.getNodeParameter('name', i) as string,
							code: this.getNodeParameter('code', i, '') as string,
							priceNet: Number(this.getNodeParameter('priceNet', i, 0)),
							tax: Number(this.getNodeParameter('tax', i, 23)),
							unit: this.getNodeParameter('unit', i, 'szt.') as string,
							currency: this.getNodeParameter('currency', i, 'PLN') as string,
							description: this.getNodeParameter('description', i, '') as string,
						});
						responseData = await finvoApiRequest.call(this, 'POST', '/products', body);
					} else if (operation === 'update') {
						const productId = this.getNodeParameter('productId', i) as string;
						const updateFields = this.getNodeParameter('updateFields', i, {}) as IDataObject;
						responseData = await finvoApiRequest.call(
							this,
							'PUT',
							`/products/${productId}`,
							cleanObject(updateFields),
						);
					} else if (operation === 'get') {
						const productId = this.getNodeParameter('productId', i) as string;
						responseData = await finvoApiRequest.call(this, 'GET', `/products/${productId}`);
					} else if (operation === 'getAll') {
						const returnAll = this.getNodeParameter('returnAll', i, false) as boolean;
						const limit = returnAll ? 100 : (this.getNodeParameter('limit', i, 50) as number);
						const filters = this.getNodeParameter('filters', i, {}) as IDataObject;
						const qs: IDataObject = cleanObject({
							name: filters.name,
							code: filters.code,
							isService: filters.isService,
						});

						responseData = await fetchPaginatedList(
							this,
							'/products',
							qs,
							returnAll,
							limit,
							'products',
						);
					} else if (operation === 'adjustStock') {
						const warehouseId = this.getNodeParameter('warehouseId', i) as string;
						const productId = this.getNodeParameter('productId', i) as string;
						const documentKind = this.getNodeParameter('documentKind', i, 'PZ') as string;
						const quantity = Number(this.getNodeParameter('quantity', i, 1));
						const purchasePriceNet = Number(this.getNodeParameter('purchasePriceNet', i, 0));
						const purchaseTax = Number(this.getNodeParameter('purchaseTax', i, 23));

						const body: IDataObject = {
							kind: documentKind,
							warehouseId,
							warehouseActions: [
								cleanObject({
									productId,
									quantity,
									purchasePriceNet: purchasePriceNet > 0 ? purchasePriceNet : undefined,
									purchaseTax,
								}),
							],
						};

						responseData = await finvoApiRequest.call(
							this,
							'POST',
							'/warehouse-documents',
							body,
						);
					} else {
						throw new Error(`Unsupported product operation: ${operation}`);
					}
				}

				else if (resource === 'payment') {
					if (operation === 'create') {
						const invoiceId = this.getNodeParameter('invoiceId', i, '') as string;
						const body: IDataObject = cleanObject({
							name: this.getNodeParameter('name', i) as string,
							price: Number(this.getNodeParameter('price', i, 0)),
							currency: this.getNodeParameter('currency', i, 'PLN') as string,
							paid: this.getNodeParameter('paid', i, true) as boolean,
							invoiceIds: invoiceId ? [invoiceId] : undefined,
						});
						responseData = await finvoApiRequest.call(this, 'POST', '/banking/payments', body);
					} else if (operation === 'getAll') {
						const returnAll = this.getNodeParameter('returnAll', i, false) as boolean;
						const limit = returnAll ? 100 : (this.getNodeParameter('limit', i, 50) as number);
						const includeInvoices = this.getNodeParameter('includeInvoices', i, true) as boolean;
						const qs: IDataObject = cleanObject({
							include: includeInvoices ? 'invoices' : undefined,
						});

						responseData = await fetchPaginatedList(
							this,
							'/banking/payments',
							qs,
							returnAll,
							limit,
							'payments',
						);
					} else {
						throw new Error(`Unsupported payment operation: ${operation}`);
					}
				}

				else if (resource === 'order') {
					if (operation === 'create') {
						const buyerName = this.getNodeParameter('buyerName', i) as string;
						const buyerTaxNo = this.getNodeParameter('buyerTaxNo', i, '') as string;
						const buyerEmail = this.getNodeParameter('buyerEmail', i, '') as string;
						const currency = this.getNodeParameter('currency', i, 'PLN') as string;
						const notes = this.getNodeParameter('notes', i, '') as string;
						const rawPositions = this.getNodeParameter('positions', i, {}) as IDataObject;

						const positions = extractFixedCollectionArray(rawPositions, 'position').map((pos) =>
							cleanObject({
								name: pos.name,
								quantity: Number(pos.quantity ?? 1),
								unit: pos.unit || 'szt.',
								tax: Number(pos.tax ?? 23),
								priceNet:
									pos.priceNet !== undefined && Number(pos.priceNet) !== 0
										? Number(pos.priceNet)
										: undefined,
								totalPriceGross:
									pos.totalPriceGross !== undefined && Number(pos.totalPriceGross) !== 0
										? Number(pos.totalPriceGross)
										: undefined,
							}),
						);

						const body: IDataObject = cleanObject({
							buyerName,
							buyerTaxNo,
							buyerEmail,
							currency,
							notes,
							positions,
						});

						responseData = await finvoApiRequest.call(this, 'POST', '/orders', body);
					} else if (operation === 'convertToInvoice') {
						const orderId = this.getNodeParameter('orderId', i) as string;
						const kind = this.getNodeParameter('kind', i, 'VAT') as string;
						responseData = await finvoApiRequest.call(
							this,
							'POST',
							`/orders/${orderId}/convert-to-invoice`,
							{},
							{ kind },
						);
					} else {
						throw new Error(`Unsupported order operation: ${operation}`);
					}
				}

				else if (resource === 'accounting') {
					if (operation === 'getKpirSummary') {
						const year = Number(this.getNodeParameter('year', i));
						const month = Number(this.getNodeParameter('month', i));
						responseData = await finvoApiRequest.call(
							this,
							'GET',
							'/kpir/summary',
							{},
							{ year, month },
						);
					} else if (operation === 'generateJpkV7') {
						const year = Number(this.getNodeParameter('year', i));
						const month = Number(this.getNodeParameter('month', i));
						const purpose = Number(this.getNodeParameter('purpose', i, 1));
						const correctionNumber = purpose === 2 ? 1 : 0;
						const rawJpk = await finvoApiRequest.call(this, 'POST', '/jpk-v7/generate', {
							year,
							month,
							celZlozenia: purpose,
							correctionNumber,
						});
						const xmlText = Buffer.isBuffer(rawJpk)
							? rawJpk.toString('utf8')
							: typeof rawJpk === 'string'
								? rawJpk
								: undefined;
						responseData =
							xmlText !== undefined
								? {
										year,
										month,
										celZlozenia: purpose,
										purpose,
										correctionNumber,
										xml: xmlText,
									}
								: rawJpk;
					} else {
						throw new Error(`Unsupported accounting operation: ${operation}`);
					}
				} else {
					throw new Error(`Unsupported resource: ${resource}`);
				}

				const executionData = this.helpers.constructExecutionMetaData(
					this.helpers.returnJsonArray(responseData as IDataObject | IDataObject[]),
					{ itemData: { item: i } },
				);
				returnData.push(...executionData);
			} catch (error: any) {
				if (this.continueOnFail()) {
					returnData.push({
						json: {
							error: error?.message || String(error),
						},
						pairedItem: { item: i },
					});
					continue;
				}
				throw error;
			}
		}

		return [returnData];
	}
}
