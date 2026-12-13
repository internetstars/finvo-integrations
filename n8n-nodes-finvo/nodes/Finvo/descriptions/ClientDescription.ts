import type { INodeProperties } from 'n8n-workflow';

export const clientOperations: INodeProperties[] = [
	{
		displayName: 'Operation',
		name: 'operation',
		type: 'options',
		noDataExpression: true,
		displayOptions: {
			show: {
				resource: ['client'],
			},
		},
		options: [
			{
				name: 'Create Client',
				value: 'create',
				description: 'Create a new client / counterparty in Finvo CRM',
				action: 'Create a client',
			},
			{
				name: 'Update Client',
				value: 'update',
				description: 'Update an existing client by ID',
				action: 'Update a client',
			},
			{
				name: 'Get Client',
				value: 'get',
				description: 'Retrieve a single client by ID',
				action: 'Get a client',
			},
			{
				name: 'List / Search Clients',
				value: 'getAll',
				description: 'Retrieve a list of clients with optional search filters',
				action: 'List or search clients',
			},
			{
				name: 'Lookup Company by NIP (GUS / White List KAS)',
				value: 'lookupByNip',
				description:
					'Lookup company registration and VAT status in Polish GUS REGON and Ministry of Finance White List (Biała Lista KAS) by NIP',
				action: 'Lookup a company by NIP',
			},
		],
		default: 'create',
	},
];

export const clientFields: INodeProperties[] = [
	{
		displayName: 'Client ID',
		name: 'clientId',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['update', 'get'],
			},
		},
		default: '',
		description: 'Unique ID of the client in Finvo',
	},

	{
		displayName: 'Name',
		name: 'name',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'TechCorp Sp. z o.o.',
		description: 'Full name of the company or individual client',
	},
	{
		displayName: 'Tax Number (NIP / EU VAT)',
		name: 'taxNo',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: '5252445767',
		description: 'Polish NIP or EU VAT identification number',
	},
	{
		displayName: 'Email',
		name: 'email',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'biuro@techcorp.pl',
		description: 'Client email address for sending invoices',
	},
	{
		displayName: 'Phone',
		name: 'phone',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: '+48 500 600 700',
		description: 'Client phone number',
	},
	{
		displayName: 'Street',
		name: 'street',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'ul. Marszałkowska 10/5',
		description: 'Street address and building/office number',
	},
	{
		displayName: 'Post Code',
		name: 'postCode',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: '00-001',
		description: 'Postal / ZIP code',
	},
	{
		displayName: 'City',
		name: 'city',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: '',
		placeholder: 'Warszawa',
		description: 'City name',
	},
	{
		displayName: 'Country (ISO-2)',
		name: 'country',
		type: 'string',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: 'PL',
		placeholder: 'PL',
		description: 'Two-letter ISO 3166-1 alpha-2 country code (e.g. PL, DE, GB)',
	},
	{
		displayName: 'Is Company (B2B)',
		name: 'isCompany',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['create'],
			},
		},
		default: true,
		description: 'Whether the client is a business entity (true) or a private consumer (false)',
	},

	{
		displayName: 'Update Fields',
		name: 'updateFields',
		type: 'collection',
		placeholder: 'Add Field',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['update'],
			},
		},
		default: {},
		options: [
			{
				displayName: 'Name',
				name: 'name',
				type: 'string',
				default: '',
				description: 'Updated name of the company or person',
			},
			{
				displayName: 'Tax Number (NIP)',
				name: 'taxNo',
				type: 'string',
				default: '',
				description: 'Updated NIP or EU VAT number',
			},
			{
				displayName: 'Email',
				name: 'email',
				type: 'string',
				default: '',
				description: 'Updated email address',
			},
			{
				displayName: 'Phone',
				name: 'phone',
				type: 'string',
				default: '',
				description: 'Updated phone number',
			},
			{
				displayName: 'Street',
				name: 'street',
				type: 'string',
				default: '',
				description: 'Updated street address',
			},
			{
				displayName: 'Post Code',
				name: 'postCode',
				type: 'string',
				default: '',
				description: 'Updated postal code',
			},
			{
				displayName: 'City',
				name: 'city',
				type: 'string',
				default: '',
				description: 'Updated city',
			},
			{
				displayName: 'Country',
				name: 'country',
				type: 'string',
				default: 'PL',
				description: 'Updated ISO-2 country code',
			},
			{
				displayName: 'Is Company (B2B)',
				name: 'isCompany',
				type: 'boolean',
				default: true,
				description: 'Whether the client is a business entity',
			},
		],
	},

	{
		displayName: 'Return All',
		name: 'returnAll',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['client'],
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
				resource: ['client'],
				operation: ['getAll'],
				returnAll: [false],
			},
		},
		typeOptions: {
			minValue: 1,
			maxValue: 500,
		},
		default: 50,
		description: 'Max number of clients to return',
	},
	{
		displayName: 'Filters',
		name: 'filters',
		type: 'collection',
		placeholder: 'Add Filter',
		displayOptions: {
			show: {
				resource: ['client'],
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
				description: 'Filter by client name (partial match)',
			},
			{
				displayName: 'Tax Number (NIP)',
				name: 'taxNo',
				type: 'string',
				default: '',
				description: 'Filter by client NIP',
			},
			{
				displayName: 'Email',
				name: 'email',
				type: 'string',
				default: '',
				description: 'Filter by client email',
			},
		],
	},

	{
		displayName: 'NIP (Polish Tax ID)',
		name: 'nip',
		type: 'string',
		required: true,
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['lookupByNip'],
			},
		},
		default: '',
		placeholder: '5252445767',
		description: '10-digit Polish NIP number to lookup in GUS REGON and KAS White List',
	},
	{
		displayName: 'Auto-Create Client in Finvo',
		name: 'autoCreate',
		type: 'boolean',
		displayOptions: {
			show: {
				resource: ['client'],
				operation: ['lookupByNip'],
			},
		},
		default: false,
		description: 'Whether to automatically save the looked-up company as a client in Finvo CRM',
	},
];
