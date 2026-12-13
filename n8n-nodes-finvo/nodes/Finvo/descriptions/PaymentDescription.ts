import type { INodeProperties } from 'n8n-workflow';

export const paymentOperations: INodeProperties[] = [
	{
		displayName: 'Operation',
		name: 'operation',
		type: 'options',
		noDataExpression: true,
		displayOptions: {
			show: {
				resource: ['payment'],
			},
		},
		options: [
			{
				name: 'Create Payment',
				value: 'create',
				description: 'Register a new incoming or outgoing payment and optionally link it to an invoice',
				action: 'Create a payment',
			},
			{
				name: 'List Payments',
				value: 'getAll',
				description: 'Retrieve a list of banking payments',
				action: 'List payments',
			},
		],
		default: 'create',
	},
];

export const paymentFields: INodeProperties[] = [
	{
		displayName: 'Payment Title / Name',
		name: 'name',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['payment'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'Płatność za fakturę FV/2026/11/001',
		description: 'Title or description of the payment transaction',
	},
	{
		displayName: 'Amount (Price)',
		name: 'price',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		required: true,
		displayOptions: {
			show: {
				resource: ['payment'],
				operation: ['create'],
			},
		},
		default: 0,
		description: 'Gross payment amount',
	},
	{
		displayName: 'Currency',
		name: 'currency',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['payment'],
				operation: ['create'],
			},
		},
		default: 'PLN',
		placeholder: 'PLN',
		description: 'ISO 4217 currency code of the payment (e.g. PLN, EUR, USD)',
	},
	{
		displayName: 'Paid (Completed)',
		name: 'paid',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['payment'],
				operation: ['create'],
			},
		},
		default: true,
		description: 'Whether the payment has been settled',
	},
	{
		displayName: 'Invoice ID',
		name: 'invoiceId',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['payment'],
				operation: ['create'],
			},
		},
		default: '',
		description: 'Optional Invoice ID to automatically reconcile with this payment',
	},

	{
		displayName: 'Return All',
		name: 'returnAll',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['payment'],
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
				resource: ['payment'],
				operation: ['getAll'],
				returnAll: [false],
			},
		},
		typeOptions: {
			minValue: 1,
			maxValue: 500,
		},
		default: 50,
		description: 'Max number of payments to return',
	},
	{
		displayName: 'Include Linked Invoices',
		name: 'includeInvoices',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['payment'],
				operation: ['getAll'],
			},
		},
		default: true,
		description: 'Whether to include linked invoice records in the response',
	},
];
