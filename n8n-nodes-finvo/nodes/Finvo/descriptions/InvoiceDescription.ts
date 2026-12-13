import type { INodeProperties } from 'n8n-workflow';

export const invoiceOperations: INodeProperties[] = [
	{
		displayName: 'Operation',
		name: 'operation',
		type: 'options',
		noDataExpression: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
			},
		},
		options: [
			{
				name: 'Create E-Commerce Order Invoice (Idempotent)',
				value: 'createEcommerceOrderInvoice',
				description:
					'Create an invoice (VAT, PROFORMA, RECEIPT, ADVANCE, VAT_MARGIN) from an e-commerce order with idempotency, VAT OSS, and shipping support',
				action: 'Create an e-commerce order invoice',
			},
			{
				name: 'Create E-Commerce Order Refund / Correction (KOR)',
				value: 'createEcommerceOrderRefund',
				description:
					'Idempotently create a correction invoice (KOR) for a full or partial e-commerce order refund',
				action: 'Create an e-commerce order refund correction invoice',
			},
			{
				name: 'Create Sales Invoice',
				value: 'create',
				description: 'Create a standard sales invoice (VAT, Proforma, Advance, Final, Margin)',
				action: 'Create a sales invoice',
			},
			{
				name: 'Create Expense Invoice',
				value: 'createExpense',
				description: 'Create a cost / purchase expense invoice',
				action: 'Create an expense invoice',
			},
			{
				name: 'Get Invoice',
				value: 'get',
				description: 'Retrieve a single invoice by ID',
				action: 'Get an invoice',
			},
			{
				name: 'List / Search Invoices',
				value: 'getAll',
				description: 'List or search invoices with filters',
				action: 'List or search invoices',
			},
			{
				name: 'Download Invoice PDF',
				value: 'downloadPdf',
				description: 'Download rendered invoice PDF as a binary stream',
				action: 'Download an invoice PDF',
			},
			{
				name: 'Change Invoice Status',
				value: 'changeStatus',
				description: 'Update invoice payment status (ISSUED, SENT, PAID, PARTIAL, CANCELLED)',
				action: 'Change invoice status',
			},
			{
				name: 'Send Invoice to KSeF',
				value: 'sendToKsef',
				description: 'Submit invoice to Polish National e-Invoicing System (KSeF 2.0 FA(3))',
				action: 'Send an invoice to KSeF',
			},
			{
				name: 'Send Invoice by Email',
				value: 'sendEmail',
				description: 'Send invoice with PDF attachment to buyer email',
				action: 'Send an invoice by email',
			},
		],
		default: 'createEcommerceOrderInvoice',
	},
];

export const invoiceFields: INodeProperties[] = [
	{
		displayName: 'External Source',
		name: 'externalSource',
		type: 'options',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice', 'createEcommerceOrderRefund'],
			},
		},
		options: [
			{ name: 'WooCommerce', value: 'woocommerce' },
			{ name: 'Shopify', value: 'shopify' },
			{ name: 'PrestaShop', value: 'prestashop' },
			{ name: 'Magento 2', value: 'magento' },
			{ name: 'BaseLinker', value: 'baselinker' },
			{ name: 'Allegro', value: 'allegro' },
			{ name: 'n8n', value: 'n8n' },
			{ name: 'Custom', value: 'custom' },
		],
		default: 'woocommerce',
		description: 'Source e-commerce platform identifier used for idempotency',
	},
	{
		displayName: 'External Order ID',
		name: 'externalId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: '10045',
		description: 'Unique order ID in the external store (idempotency key)',
	},
	{
		displayName: 'External Order Number',
		name: 'externalOrderNumber',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: '#WC-10045',
		description: 'Human-readable order number displayed on the invoice (OID)',
	},
	{
		displayName: 'Document Kind',
		name: 'kind',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		options: [
			{ name: 'VAT Invoice (FV)', value: 'VAT' },
			{ name: 'Proforma Invoice', value: 'PROFORMA' },
			{ name: 'Fiscal Receipt (Paragon)', value: 'RECEIPT' },
			{ name: 'Advance Invoice (Zaliczkowa)', value: 'ADVANCE' },
			{ name: 'VAT Margin Invoice (VAT Marża)', value: 'VAT_MARGIN' },
		],
		default: 'VAT',
		description: 'Type of accounting document to issue',
	},
	{
		displayName: 'Payment Status',
		name: 'status',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		options: [
			{ name: 'Paid (Opłacona)', value: 'PAID' },
			{ name: 'Issued / Unpaid (Wystawiona)', value: 'ISSUED' },
		],
		default: 'PAID',
		description: 'Initial payment status of the generated invoice',
	},
	{
		displayName: 'Currency',
		name: 'currency',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		options: [
			{ name: 'PLN - Polish Złoty', value: 'PLN' },
			{ name: 'EUR - Euro', value: 'EUR' },
			{ name: 'USD - US Dollar', value: 'USD' },
			{ name: 'GBP - British Pound', value: 'GBP' },
			{ name: 'CZK - Czech Koruna', value: 'CZK' },
			{ name: 'CHF - Swiss Franc', value: 'CHF' },
			{ name: 'NOK - Norwegian Krone', value: 'NOK' },
			{ name: 'SEK - Swedish Krona', value: 'SEK' },
			{ name: 'DKK - Danish Krone', value: 'DKK' },
		],
		default: 'PLN',
		description: 'ISO 4217 currency code of the order',
	},
	{
		displayName: 'Paid Amount',
		name: 'paidAmount',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: 0,
		description: 'Amount already paid by the customer (leave 0 to auto-fill when status is PAID)',
	},
	{
		displayName: 'Payment Method',
		name: 'paymentMethod',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		options: [
			{ name: 'Bank Transfer (Przelew)', value: 'TRANSFER' },
			{ name: 'Online Payment (Przelewy24 / PayU / Stripe)', value: 'ONLINE' },
			{ name: 'Payment Card (Karta)', value: 'CARD' },
			{ name: 'BLIK', value: 'BLIK' },
			{ name: 'Cash (Gotówka)', value: 'CASH' },
			{ name: 'Cash on Delivery (Pobranie)', value: 'COD' },
		],
		default: 'ONLINE',
		description: 'Payment method used for the order',
	},
	{
		displayName: 'Buyer Name / Full Name',
		name: 'buyerName',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: 'TechCorp Sp. z o.o. / Jan Kowalski',
		description: 'Company name (B2B) or full name of the customer (B2C)',
	},
	{
		displayName: 'Buyer Tax Number (NIP / EU VAT)',
		name: 'buyerTaxNo',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: '5252445767',
		description: 'Buyer Polish NIP or EU VAT ID (leave empty for B2C consumer orders)',
	},
	{
		displayName: 'Buyer Email',
		name: 'buyerEmail',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: 'klient@sklep.pl',
		description: 'Customer email address',
	},
	{
		displayName: 'Buyer Street',
		name: 'buyerStreet',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: 'ul. Marszałkowska 10/5',
		description: 'Buyer street and building/apartment number',
	},
	{
		displayName: 'Buyer Post Code',
		name: 'buyerPostCode',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: '00-001',
		description: 'Buyer postal / ZIP code',
	},
	{
		displayName: 'Buyer City',
		name: 'buyerCity',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: '',
		placeholder: 'Warszawa',
		description: 'Buyer city',
	},
	{
		displayName: 'Buyer Country (ISO-2)',
		name: 'buyerCountry',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: 'PL',
		placeholder: 'PL',
		description: 'Two-letter ISO 3166-1 alpha-2 country code (e.g. PL, DE, CZ, FR)',
	},
	{
		displayName: 'Order Line Items',
		name: 'items',
		type: 'fixedCollection',
		typeOptions: {
			multipleValues: true,
		},
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: {},
		placeholder: 'Add Order Line Item',
		options: [
			{
				name: 'item',
				displayName: 'Item',
				values: [
					{
						displayName: 'Product Name',
						name: 'name',
						type: 'string',
						required: true,
						default: '',
						description: 'Name of the product or service on the invoice',
					},
					{
						displayName: 'SKU Code',
						name: 'sku',
						type: 'string',
						default: '',
						description: 'Product SKU code for warehouse catalog matching',
					},
					{
						displayName: 'Quantity',
						name: 'quantity',
						type: 'number',
						required: true,
						default: 1,
						description: 'Quantity of units sold',
					},
					{
						displayName: 'Unit',
						name: 'unit',
						type: 'string',
						default: 'szt.',
						description: 'Unit of measurement (e.g. szt., usł., kg)',
					},
					{
						displayName: 'Unit Price Gross',
						name: 'priceGross',
						type: 'number',
						typeOptions: {
							numberPrecision: 2,
						},
						default: 0,
						description: 'Gross unit price (including VAT)',
					},
					{
						displayName: 'Unit Price Net',
						name: 'priceNet',
						type: 'number',
						typeOptions: {
							numberPrecision: 2,
						},
						default: 0,
						description: 'Net unit price (optional if Unit Price Gross is provided)',
					},
					{
						displayName: 'VAT Rate (%)',
						name: 'tax',
						type: 'number',
						default: 23,
						description: 'VAT percentage rate (e.g. 23, 8, 5, 0)',
					},
				],
			},
		],
		description: 'Products ordered by the customer',
	},
	{
		displayName: 'Shipping Cost',
		name: 'shipping',
		type: 'collection',
		placeholder: 'Add Shipping Cost',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'Shipping Name',
				name: 'name',
				type: 'string',
				default: 'Koszt dostawy',
				description: 'Label for the shipping line item on the invoice',
			},
			{
				displayName: 'Shipping Price Gross',
				name: 'priceGross',
				type: 'number',
				typeOptions: {
					numberPrecision: 2,
				},
				default: 0,
				description: 'Gross shipping cost (if > 0, added as a line item on the invoice)',
			},
			{
				displayName: 'Shipping VAT Rate (%)',
				name: 'tax',
				type: 'number',
				default: 23,
				description: 'VAT percentage rate for shipping',
			},
		],
		description: 'Optional shipping cost added to the order invoice',
	},
	{
		displayName: 'Options',
		name: 'options',
		type: 'collection',
		placeholder: 'Add Option',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderInvoice'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'Use VAT OSS (WSTO_EE)',
				name: 'useOss',
				type: 'boolean',
				default: false,
				description: 'Whether to force EU VAT OSS (WSTO_EE) procedure on this invoice',
			},
			{
				displayName: 'Auto-Detect VAT OSS',
				name: 'autoDetectOss',
				type: 'boolean',
				default: true,
				description:
					'Whether to automatically detect EU cross-border B2C sales as VAT OSS (WSTO_EE)',
			},
			{
				displayName: 'Mark B2C Without NIP as FP in JPK_V7',
				name: 'b2cWithoutNipAsFp',
				type: 'boolean',
				default: true,
				description:
					'Whether to mark B2C invoices without a tax number as Receipt Invoice (FP) in JPK_V7',
			},
			{
				displayName: 'Deduct Warehouse Stock (Generate WZ)',
				name: 'deductWarehouseStock',
				type: 'boolean',
				default: false,
				description:
					'Whether to automatically deduct stock levels and generate a WZ warehouse document',
			},
			{
				displayName: 'PDF Template Name or ID',
				name: 'templateId',
				type: 'options',
				typeOptions: {
					loadOptionsMethod: 'getTemplates',
				},
				default: '',
				description:
					'Invoice PDF template to use. Choose from the list, or specify an ID using an <a href="https://docs.n8n.io/code/expressions/">expression</a>.',
			},
			{
				displayName: 'Bank Account Name or ID',
				name: 'bankAccountId',
				type: 'options',
				typeOptions: {
					loadOptionsMethod: 'getBankAccounts',
				},
				default: '',
				description:
					'Bank account displayed on the invoice. Choose from the list, or specify an ID using an <a href="https://docs.n8n.io/code/expressions/">expression</a>.',
			},
			{
				displayName: 'Notes',
				name: 'notes',
				type: 'string',
				default: '',
				description: 'Additional notes printed on the invoice',
			},
		],
		description: 'Additional e-commerce automation and compliance options',
	},

	{
		displayName: 'External Order ID',
		name: 'externalOrderId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderRefund'],
			},
		},
		default: '',
		placeholder: '10045',
		description: 'Original order ID in the e-commerce store',
	},
	{
		displayName: 'External Refund ID',
		name: 'externalRefundId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderRefund'],
			},
		},
		default: '',
		placeholder: 'ref_552',
		description: 'Unique refund ID in the e-commerce store (idempotency key for correction)',
	},
	{
		displayName: 'Is Full Refund',
		name: 'isFullRefund',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderRefund'],
			},
		},
		default: true,
		description: 'Whether the refund covers 100% of the original order',
	},
	{
		displayName: 'Correction Reason',
		name: 'reason',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderRefund'],
			},
		},
		default: 'Zwrot towaru w ramach odstąpienia od umowy',
		description: 'Reason printed on the correction invoice (KOR)',
	},
	{
		displayName: 'Refunded Shipping Gross Amount',
		name: 'refundShippingGross',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderRefund'],
			},
		},
		default: 0,
		description: 'Gross shipping amount to refund (for partial refunds)',
	},
	{
		displayName: 'Refunded Items',
		name: 'refundedItems',
		type: 'fixedCollection',
		typeOptions: {
			multipleValues: true,
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createEcommerceOrderRefund'],
			},
		},
		default: {},
		placeholder: 'Add Refunded Item',
		options: [
			{
				name: 'item',
				displayName: 'Refunded Item',
				values: [
					{
						displayName: 'Product Name',
						name: 'name',
						type: 'string',
						default: '',
						description: 'Name of the refunded product (matched against original invoice)',
					},
					{
						displayName: 'SKU Code',
						name: 'sku',
						type: 'string',
						default: '',
						description: 'SKU of the refunded product',
					},
					{
						displayName: 'Refunded Quantity',
						name: 'refundedQuantity',
						type: 'number',
						default: 1,
						description: 'Quantity of units returned by the customer',
					},
					{
						displayName: 'Refunded Gross Amount',
						name: 'refundedGrossAmount',
						type: 'number',
						typeOptions: {
							numberPrecision: 2,
						},
						default: 0,
						description: 'Optional total gross amount refunded for this line item',
					},
				],
			},
		],
		description: 'List of returned items (used when Is Full Refund is false)',
	},

	{
		displayName: 'Invoice Kind',
		name: 'kind',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		options: [
			{ name: 'VAT Invoice (Faktura VAT)', value: 'VAT' },
			{ name: 'Proforma Invoice (Proforma)', value: 'PROFORMA' },
			{ name: 'Advance Invoice (Faktura Zaliczkowa)', value: 'ADVANCE' },
			{ name: 'Final Invoice (Faktura Końcowa)', value: 'FINAL' },
			{ name: 'VAT Margin Invoice (Faktura VAT Marża)', value: 'VAT_MARGIN' },
		],
		default: 'VAT',
		description: 'Type of sales invoice to create',
	},
	{
		displayName: 'Status',
		name: 'status',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		options: [
			{ name: 'Issued (Wystawiona)', value: 'ISSUED' },
			{ name: 'Paid (Opłacona)', value: 'PAID' },
			{ name: 'Sent (Wysłana)', value: 'SENT' },
			{ name: 'Partially Paid (Częściowo opłacona)', value: 'PARTIAL' },
		],
		default: 'ISSUED',
		description: 'Status of the invoice',
	},
	{
		displayName: 'Buyer Name',
		name: 'buyerName',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'Kontrahent Sp. z o.o.',
		description: 'Full name of the buyer company or person',
	},
	{
		displayName: 'Buyer Tax Number (NIP)',
		name: 'buyerTaxNo',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: '5252445767',
		description: 'Buyer Polish NIP or EU VAT number',
	},
	{
		displayName: 'Buyer Email',
		name: 'buyerEmail',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'biuro@kontrahent.pl',
		description: 'Buyer email address',
	},
	{
		displayName: 'Issue Date',
		name: 'issueDate',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create', 'createExpense'],
			},
		},
		default: '',
		placeholder: '2026-11-02',
		description: 'Invoice issue date (YYYY-MM-DD, defaults to today if empty)',
	},
	{
		displayName: 'Sell Date',
		name: 'sellDate',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: '2026-11-02',
		description: 'Sale / service completion date (YYYY-MM-DD)',
	},
	{
		displayName: 'Payment Due Date',
		name: 'paymentTo',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create', 'createExpense'],
			},
		},
		default: '',
		placeholder: '2026-11-16',
		description: 'Payment due date (YYYY-MM-DD)',
	},
	{
		displayName: 'Currency',
		name: 'currency',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create', 'createExpense'],
			},
		},
		default: 'PLN',
		placeholder: 'PLN',
		description: 'ISO 4217 currency code (e.g. PLN, EUR, USD)',
	},
	{
		displayName: 'Paid Amount',
		name: 'paidAmount',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		default: 0,
		description: 'Amount already paid towards the invoice',
	},
	{
		displayName: 'Invoice Positions',
		name: 'positions',
		type: 'fixedCollection',
		typeOptions: {
			multipleValues: true,
		},
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create', 'createExpense'],
			},
		},
		default: {},
		placeholder: 'Add Position',
		options: [
			{
				name: 'position',
				displayName: 'Position',
				values: [
					{
						displayName: 'Name',
						name: 'name',
						type: 'string',
						required: true,
						default: '',
						description: 'Product or service name',
					},
					{
						displayName: 'Quantity',
						name: 'quantity',
						type: 'number',
						required: true,
						default: 1,
						description: 'Quantity of units',
					},
					{
						displayName: 'Unit',
						name: 'unit',
						type: 'string',
						default: 'szt.',
						description: 'Unit of measurement (e.g. szt., godz., usł.)',
					},
					{
						displayName: 'VAT Rate (%)',
						name: 'tax',
						type: 'number',
						required: true,
						default: 23,
						description: 'VAT rate percentage (23, 8, 5, 0)',
					},
					{
						displayName: 'Unit Price Net',
						name: 'priceNet',
						type: 'number',
						typeOptions: {
							numberPrecision: 2,
						},
						default: 0,
						description: 'Net unit price',
					},
					{
						displayName: 'Unit Price Gross',
						name: 'priceGross',
						type: 'number',
						typeOptions: {
							numberPrecision: 2,
						},
						default: 0,
						description: 'Gross unit price (optional if Net Price is set)',
					},
				],
			},
		],
		description: 'Line items on the invoice',
	},
	{
		displayName: 'Additional Fields',
		name: 'additionalFields',
		type: 'collection',
		placeholder: 'Add Field',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['create'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'PDF Template Name or ID',
				name: 'templateId',
				type: 'options',
				typeOptions: {
					loadOptionsMethod: 'getTemplates',
				},
				default: '',
				description:
					'PDF template for rendering the invoice. Choose from the list, or specify an ID using an <a href="https://docs.n8n.io/code/expressions/">expression</a>.',
			},
			{
				displayName: 'Bank Account Name or ID',
				name: 'bankAccountId',
				type: 'options',
				typeOptions: {
					loadOptionsMethod: 'getBankAccounts',
				},
				default: '',
				description:
					'Bank account ID to link to the invoice. Choose from the list, or specify an ID using an <a href="https://docs.n8n.io/code/expressions/">expression</a>.',
			},
			{
				displayName: 'Notes',
				name: 'notes',
				type: 'string',
				default: '',
				description: 'Additional remarks on the invoice',
			},
			{
				displayName: 'Use Prices From Price Lists',
				name: 'usePricesFromPriceLists',
				type: 'boolean',
				default: false,
				description: 'Whether to apply custom client price lists automatically',
			},
			{
				displayName: 'Buyer Street',
				name: 'buyerStreet',
				type: 'string',
				default: '',
				description: 'Buyer street address',
			},
			{
				displayName: 'Buyer Post Code',
				name: 'buyerPostCode',
				type: 'string',
				default: '',
				description: 'Buyer postal code',
			},
			{
				displayName: 'Buyer City',
				name: 'buyerCity',
				type: 'string',
				default: '',
				description: 'Buyer city',
			},
			{
				displayName: 'Buyer Country',
				name: 'buyerCountry',
				type: 'string',
				default: 'PL',
				description: 'Buyer ISO-2 country code',
			},
		],
	},

	{
		displayName: 'Expense Invoice Number',
		name: 'number',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createExpense'],
			},
		},
		default: '',
		placeholder: 'FV/ZAKUP/2026/01',
		description: 'Supplier invoice number',
	},
	{
		displayName: 'Seller / Supplier Name',
		name: 'sellerName',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createExpense'],
			},
		},
		default: '',
		placeholder: 'Dostawca Sp. z o.o.',
		description: 'Name of the supplier / vendor',
	},
	{
		displayName: 'Seller / Supplier Tax Number (NIP)',
		name: 'sellerTaxNo',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['createExpense'],
			},
		},
		default: '',
		placeholder: '5252445767',
		description: 'Supplier Polish NIP or EU VAT ID',
	},

	{
		displayName: 'Invoice ID',
		name: 'invoiceId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['get', 'downloadPdf', 'changeStatus', 'sendToKsef', 'sendEmail'],
			},
		},
		default: '',
		description: 'Unique ID of the invoice in Finvo',
	},

	{
		displayName: 'Return All',
		name: 'returnAll',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['getAll'],
			},
		},
		default: false,
		description: 'Whether to return all results or only up to a given limit',
	},
	{
		displayName: 'Limit',
		name: 'limit',
		type: 'number',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['getAll'],
				returnAll: [false],
			},
		},
		typeOptions: {
			minValue: 1,
			maxValue: 500,
		},
		default: 50,
		description: 'Max number of results to return',
	},
	{
		displayName: 'Filters',
		name: 'filters',
		type: 'collection',
		placeholder: 'Add Filter',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['getAll'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'Status',
				name: 'status',
				type: 'options',
				options: [
					{ name: 'Issued', value: 'ISSUED' },
					{ name: 'Sent', value: 'SENT' },
					{ name: 'Paid', value: 'PAID' },
					{ name: 'Partial', value: 'PARTIAL' },
					{ name: 'Rejected', value: 'REJECTED' },
					{ name: 'Cancelled', value: 'CANCELLED' },
				],
				default: 'ISSUED',
				description: 'Filter by invoice payment status',
			},
			{
				displayName: 'Kind',
				name: 'kind',
				type: 'options',
				options: [
					{ name: 'VAT', value: 'VAT' },
					{ name: 'Proforma', value: 'PROFORMA' },
					{ name: 'Correction (KOR)', value: 'CORRECTION' },
					{ name: 'Advance', value: 'ADVANCE' },
					{ name: 'Final', value: 'FINAL' },
					{ name: 'Receipt', value: 'RECEIPT' },
					{ name: 'VAT Margin', value: 'VAT_MARGIN' },
				],
				default: 'VAT',
				description: 'Filter by invoice kind',
			},
			{
				displayName: 'Income (Sales vs Expense)',
				name: 'income',
				type: 'options',
				options: [
					{ name: 'Sales Invoices (Income)', value: 'yes' },
					{ name: 'Expense Invoices (Cost)', value: 'no' },
				],
				default: 'yes',
				description: 'Filter by sales (yes) or expense (no) documents',
			},
			{
				displayName: 'Search Query',
				name: 'search',
				type: 'string',
				default: '',
				description: 'Search by invoice number, buyer name, NIP, or external order ID (OID)',
			},
			{
				displayName: 'Date From',
				name: 'dateFrom',
				type: 'string',
				default: '',
				placeholder: '2026-01-01',
				description: 'Start date filter (YYYY-MM-DD)',
			},
			{
				displayName: 'Date To',
				name: 'dateTo',
				type: 'string',
				default: '',
				placeholder: '2026-12-31',
				description: 'End date filter (YYYY-MM-DD)',
			},
		],
	},

	{
		displayName: 'Put Output File in Field',
		name: 'binaryPropertyName',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['downloadPdf'],
			},
		},
		default: 'data',
		description: 'Name of the binary property to which to write the PDF file',
	},
	{
		displayName: 'Language',
		name: 'language',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['downloadPdf'],
			},
		},
		options: [
			{ name: 'Polish (PL)', value: 'pl' },
			{ name: 'English (EN)', value: 'en' },
			{ name: 'German (DE)', value: 'de' },
			{ name: 'French (FR)', value: 'fr' },
			{ name: 'Ukrainian (UA)', value: 'ua' },
		],
		default: 'pl',
		description: 'Language used to render the PDF invoice',
	},
	{
		displayName: 'PDF Template Name or ID',
		name: 'templateId',
		type: 'options',
		typeOptions: {
			loadOptionsMethod: 'getTemplates',
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['downloadPdf'],
			},
		},
		default: '',
		description:
			'Optional PDF template override. Choose from the list, or specify an ID using an <a href="https://docs.n8n.io/code/expressions/">expression</a>.',
	},

	{
		displayName: 'New Status',
		name: 'status',
		type: 'options',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['changeStatus'],
			},
		},
		options: [
			{ name: 'Issued (Wystawiona)', value: 'ISSUED' },
			{ name: 'Sent (Wysłana)', value: 'SENT' },
			{ name: 'Paid (Opłacona)', value: 'PAID' },
			{ name: 'Partially Paid (Częściowo opłacona)', value: 'PARTIAL' },
			{ name: 'Cancelled (Anulowana)', value: 'CANCELLED' },
		],
		default: 'PAID',
		description: 'New status to set on the invoice',
	},
	{
		displayName: 'Paid Amount',
		name: 'paidAmount',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['changeStatus'],
			},
		},
		default: 0,
		description: 'Optional paid amount (used especially for PARTIAL or PAID status)',
	},

	{
		displayName: 'Offline Mode (Tryb Offline24 / Awaryjny)',
		name: 'offlineMode',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['sendToKsef'],
			},
		},
		default: false,
		description: 'Whether to generate offline KSeF QR codes (KOD I + KOD II) before submission',
	},

	{
		displayName: 'Recipient Email',
		name: 'email',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['sendEmail'],
			},
		},
		default: '',
		placeholder: 'klient@firma.pl',
		description: 'Recipient email address to send the invoice PDF to',
	},
	{
		displayName: 'Email Subject',
		name: 'subject',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['sendEmail'],
			},
		},
		default: '',
		placeholder: 'Faktura VAT z firmy Finvo',
		description: 'Optional custom email subject',
	},
	{
		displayName: 'Email Message',
		name: 'message',
		type: 'string',
		typeOptions: {
			rows: 4,
		},
		displayOptions: {
			show: {
				resource: ['invoice'],
				operation: ['sendEmail'],
			},
		},
		default: '',
		description: 'Optional custom message body included in the email',
	},
];
