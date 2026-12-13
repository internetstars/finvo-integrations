import type { INodeProperties } from 'n8n-workflow';

export const productOperations: INodeProperties[] = [
	{
		displayName: 'Operation',
		name: 'operation',
		type: 'options',
		noDataExpression: true,
		displayOptions: {
			show: {
				resource: ['product'],
			},
		},
		options: [
			{
				name: 'Create Product',
				value: 'create',
				description: 'Create a new product or service in the Finvo catalog',
				action: 'Create a product',
			},
			{
				name: 'Update Product',
				value: 'update',
				description: 'Update an existing product by ID',
				action: 'Update a product',
			},
			{
				name: 'Get Product',
				value: 'get',
				description: 'Retrieve a single product by ID',
				action: 'Get a product',
			},
			{
				name: 'List / Search Products',
				value: 'getAll',
				description: 'List or search products in the catalog',
				action: 'List or search products',
			},
			{
				name: 'Adjust Warehouse Stock (PZ / WZ / PW / RW)',
				value: 'adjustStock',
				description:
					'Create a warehouse stock movement document (PZ, WZ, PW, RW) for a product and warehouse',
				action: 'Adjust warehouse stock for a product',
			},
		],
		default: 'create',
	},
];

export const productFields: INodeProperties[] = [
	{
		displayName: 'Product ID',
		name: 'productId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['update', 'get', 'adjustStock'],
			},
		},
		default: '',
		description: 'Unique ID of the product in Finvo',
	},

	{
		displayName: 'Product Name',
		name: 'name',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'Słuchawki bezprzewodowe ANC',
		description: 'Name of the product or service',
	},
	{
		displayName: 'SKU / Product Code',
		name: 'code',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'SKU-ANC-01',
		description: 'Unique SKU or product code used for e-commerce and warehouse matching',
	},
	{
		displayName: 'Net Price',
		name: 'priceNet',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: 0,
		description: 'Unit net price of the product',
	},
	{
		displayName: 'VAT Rate (%)',
		name: 'tax',
		type: 'number',
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: 23,
		description: 'Default VAT rate percentage (e.g. 23, 8, 5, 0)',
	},
	{
		displayName: 'Unit',
		name: 'unit',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: 'szt.',
		placeholder: 'szt.',
		description: 'Unit of measurement (e.g. szt., godz., usł., kg)',
	},
	{
		displayName: 'Currency',
		name: 'currency',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: 'PLN',
		placeholder: 'PLN',
		description: 'ISO 4217 currency code (e.g. PLN, EUR, USD)',
	},
	{
		displayName: 'Description',
		name: 'description',
		type: 'string',
		typeOptions: {
			rows: 3,
		},
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['create'],
			},
		},
		default: '',
		description: 'Optional product description printed on invoices',
	},

	{
		displayName: 'Update Fields',
		name: 'updateFields',
		type: 'collection',
		placeholder: 'Add Field',
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['update'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'Product Name',
				name: 'name',
				type: 'string',
				default: '',
				description: 'Updated name of the product',
			},
			{
				displayName: 'SKU / Product Code',
				name: 'code',
				type: 'string',
				default: '',
				description: 'Updated SKU code',
			},
			{
				displayName: 'Net Price',
				name: 'priceNet',
				type: 'number',
				typeOptions: {
					numberPrecision: 2,
				},
				default: 0,
				description: 'Updated net price',
			},
			{
				displayName: 'VAT Rate (%)',
				name: 'tax',
				type: 'number',
				default: 23,
				description: 'Updated VAT rate percentage',
			},
			{
				displayName: 'Unit',
				name: 'unit',
				type: 'string',
				default: 'szt.',
				description: 'Updated unit of measurement',
			},
			{
				displayName: 'Currency',
				name: 'currency',
				type: 'string',
				default: 'PLN',
				description: 'Updated currency code',
			},
			{
				displayName: 'Description',
				name: 'description',
				type: 'string',
				default: '',
				description: 'Updated description',
			},
		],
	},

	{
		displayName: 'Return All',
		name: 'returnAll',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['product'],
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
				resource: ['product'],
				operation: ['getAll'],
				returnAll: [false],
			},
		},
		typeOptions: {
			minValue: 1,
			maxValue: 500,
		},
		default: 50,
		description: 'Max number of products to return',
	},
	{
		displayName: 'Filters',
		name: 'filters',
		type: 'collection',
		placeholder: 'Add Filter',
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['getAll'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'Name',
				name: 'name',
				type: 'string',
				default: '',
				description: 'Filter by product name (partial match)',
			},
			{
				displayName: 'SKU / Code',
				name: 'code',
				type: 'string',
				default: '',
				description: 'Filter by SKU or product code',
			},
			{
				displayName: 'Is Service',
				name: 'isService',
				type: 'boolean',
				default: false,
				description: 'Whether to filter only services (true) or physical goods (false)',
			},
		],
	},

	{
		displayName: 'Warehouse Name or ID',
		name: 'warehouseId',
		type: 'options',
		typeOptions: {
			loadOptionsMethod: 'getWarehouses',
		},
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['adjustStock'],
			},
		},
		default: '',
		description:
			'Target warehouse for the stock movement. Choose from the list, or specify an ID using an <a href="https://docs.n8n.io/code/expressions/">expression</a>.',
	},
	{
		displayName: 'Warehouse Document Kind',
		name: 'documentKind',
		type: 'options',
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['adjustStock'],
			},
		},
		options: [
			{ name: 'PZ - External Receipt (Przyjęcie Zewnętrzne)', value: 'PZ' },
			{ name: 'WZ - External Issue (Wydanie Zewnętrzne)', value: 'WZ' },
			{ name: 'PW - Internal Receipt (Przyjęcie Wewnętrzne)', value: 'PW' },
			{ name: 'RW - Internal Issue (Rozchód Wewnętrzny)', value: 'RW' },
		],
		default: 'PZ',
		description: 'Type of warehouse movement document to generate',
	},
	{
		displayName: 'Quantity',
		name: 'quantity',
		type: 'number',
		required: true,
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['adjustStock'],
			},
		},
		default: 1,
		description: 'Quantity of product units to receive or issue',
	},
	{
		displayName: 'Purchase Net Price',
		name: 'purchasePriceNet',
		type: 'number',
		typeOptions: {
			numberPrecision: 2,
		},
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['adjustStock'],
			},
		},
		default: 0,
		description: 'Unit net purchase price (for FIFO valuation on PZ/PW)',
	},
	{
		displayName: 'Purchase VAT Rate (%)',
		name: 'purchaseTax',
		type: 'number',
		displayOptions: {
			show: {
				resource: ['product'],
				operation: ['adjustStock'],
			},
		},
		default: 23,
		description: 'VAT rate percentage on the warehouse movement',
	},
];
