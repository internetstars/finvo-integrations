import type { INodeProperties } from 'n8n-workflow';

export const accountingOperations: INodeProperties[] = [
	{
		displayName: 'Operation',
		name: 'operation',
		type: 'options',
		noDataExpression: true,
		displayOptions: {
			show: {
				resource: ['accounting'],
			},
		},
		options: [
			{
				name: 'Get KPiR Summary',
				value: 'getKpirSummary',
				description:
					'Retrieve monthly Polish Tax Revenue and Expense Ledger (KPiR columns 1-17) summary',
				action: 'Get KPiR monthly summary',
			},
			{
				name: 'Generate JPK_V7M / JPK_V7K',
				value: 'generateJpkV7',
				description: 'Generate Polish VAT register & declaration XML file (JPK_V7M / JPK_V7K)',
				action: 'Generate JPK_V7 report',
			},
		],
		default: 'getKpirSummary',
	},
];

export const accountingFields: INodeProperties[] = [
	{
		displayName: 'Tax Year',
		name: 'year',
		type: 'number',
		required: true,
		displayOptions: {
			show: {
				resource: ['accounting'],
				operation: ['getKpirSummary', 'generateJpkV7'],
			},
		},
		typeOptions: {
			minValue: 2020,
			maxValue: 2100,
		},
		default: 2026,
		description: 'Tax year for the accounting period (e.g. 2026)',
	},
	{
		displayName: 'Tax Month',
		name: 'month',
		type: 'number',
		required: true,
		displayOptions: {
			show: {
				resource: ['accounting'],
				operation: ['getKpirSummary', 'generateJpkV7'],
			},
		},
		typeOptions: {
			minValue: 1,
			maxValue: 12,
		},
		default: 11,
		description: 'Tax month (1-12)',
	},

	{
		displayName: 'Submission Purpose (Cel Złożenia)',
		name: 'purpose',
		type: 'options',
		displayOptions: {
			show: {
				resource: ['accounting'],
				operation: ['generateJpkV7'],
			},
		},
		options: [
			{ name: '1 - Initial Submission (Złożenie pierwotne)', value: 1 },
			{ name: '2 - Correction (Korekta deklaracji)', value: 2 },
		],
		default: 1,
		description: 'Submission purpose code according to Ministry of Finance JPK_V7 schema',
	},
];
