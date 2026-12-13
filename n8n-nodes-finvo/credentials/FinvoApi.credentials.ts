import type {
  IAuthenticateGeneric,
  ICredentialTestRequest,
  ICredentialType,
  INodeProperties,
} from 'n8n-workflow';

export class FinvoApi implements ICredentialType {
  name = 'finvoApi';

  displayName = 'Finvo API';

  documentationUrl = 'https://finvo.pl/integracje';

  properties: INodeProperties[] = [
    {
      displayName: 'Base URL',
      name: 'baseUrl',
      type: 'string',
      default: 'https://api.finvo.pl',
      required: true,
      placeholder: 'https://api.finvo.pl',
      description:
        'URL serwera API Finvo (możliwość zmiany na środowisko lokalne lub staging, np. http://localhost:3000)',
    },
    {
      displayName: 'API Key',
      name: 'apiKey',
      type: 'string',
      typeOptions: {
        password: true,
      },
      default: '',
      required: true,
      placeholder: 'api_...',
      description:
        'Klucz API wygenerowany w panelu Finvo w sekcji Ustawienia -> Klucze API',
    },
    {
      displayName: 'Company ID (x-company-id)',
      name: 'companyId',
      type: 'string',
      default: '',
      required: false,
      placeholder: 'cmk...',
      description:
        'Opcjonalne ID firmy (nagłówek x-company-id) - jeśli klucz API jest bezpośrednio przypisany do firmy, pole może pozostać puste',
    },
    {
      displayName: 'Webhook Secret (HMAC-SHA256)',
      name: 'webhookSecret',
      type: 'string',
      typeOptions: {
        password: true,
      },
      default: '',
      required: false,
      placeholder: 'whsec_...',
      description:
        'Opcjonalny sekret HMAC-SHA256 do weryfikacji podpisów przychodzących webhooków (X-Webhook-Signature)',
    },
  ];

  authenticate: IAuthenticateGeneric = {
    type: 'generic',
    properties: {
      headers: {
        'X-API-Key': '={{$credentials.apiKey}}',
        'x-company-id': '={{$credentials.companyId || undefined}}',
      },
    },
  };

  test: ICredentialTestRequest = {
    request: {
      baseURL: '={{$credentials.baseUrl.replace(/\\/+$/, "").replace(/\\/api\\/v1$/i, "")}}',
      url: '/api/v1/integrations/ping',
      method: 'GET',
    },
  };
}
