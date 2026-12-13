import type { INodeProperties } from 'n8n-workflow';

export const orderOperations: INodeProperties[] = [
	{
		displayName: 'Operation',
		name: 'operation',
		type: 'options',
		noDataExpression: true,
		displayOptions: {
			show: {
				resource: ['order'],
			},
		},
		options: [
			{
				name: 'Create Order',
				value: 'create',
				description: 'Create a new sales order in Finvo',
				action: 'Create an order',
			},
			{
				name: 'Convert Order to Invoice',
				value: 'convertToInvoice',
				description: 'Convert an existing order into a sales invoice (VAT, Proforma, Advance)',
				action: 'Convert an order to an invoice',
			},
		],
		default: 'create',
	},
];

export const orderFields: INodeProperties[] = [
	{
		displayName: 'Buyer Name',
		name: 'buyerName',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'Klient Sp. z o.o.',
		description: 'Name of the buyer placing the order',
	},
	{
		displayName: 'Buyer Tax Number (NIP)',
		name: 'buyerTaxNo',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: '5252445767',
		description: 'Buyer Polish NIP or EU VAT ID',
	},
	{
		displayName: 'Buyer Email',
		name: 'buyerEmail',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'zamowienia@klient.pl',
		description: 'Buyer email address',
	},
	{
		displayName: 'Currency',
		name: 'currency',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['create'],
			},
		},
		default: 'PLN',
		placeholder: 'PLN',
		description: 'ISO 4217 currency code of the order',
	},
	{
		displayName: 'Order Positions',
		name: 'positions',
		type: 'fixedCollection',
		typeOptions: {
			multipleValues: true,
		},
		required: true,
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['create'],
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
						description: 'Ordered quantity',
					},
					{
						displayName: 'Unit',
						name: 'unit',
						type: 'string',
						default: 'szt.',
						description: 'Unit of measurement',
					},
					{
						displayName: 'VAT Rate (%)',
						name: 'tax',
						type: 'number',
						required: true,
						default: 23,
						description: 'VAT percentage rate',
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
						displayName: 'Total Price Gross',
						name: 'totalPriceGross',
						type: 'number',
						typeOptions: {
							numberPrecision: 2,
						},
						default: 0,
						description: 'Total gross price of the line item',
					},
				],
			},
		],
		description: 'Line items included in the order',
	},
	{
		displayName: 'Notes',
		name: 'notes',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['create'],
			},
		},
		default: '',
		description: 'Optional remarks on the order',
	},

	{
		displayName: 'Order ID',
		name: 'orderId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['convertToInvoice'],
			},
		},
		default: '',
		description: 'ID of the order to convert into an invoice',
	},
	{
		displayName: 'Target Invoice Kind',
		name: 'kind',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['order'],
				operation: ['convertToInvoice'],
			},
		},
		options: [
			{ name: 'VAT Invoice (FV)', value: 'VAT' },
			{ name: 'Proforma Invoice', value: 'PROFORMA' },
			{ name: 'Advance Invoice', value: 'ADVANCE' },
		],
		default: 'VAT',
		description: 'Kind of invoice to generate from the order',
	},
];
