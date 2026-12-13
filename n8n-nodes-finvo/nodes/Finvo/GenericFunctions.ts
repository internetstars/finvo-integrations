import { createHmac, timingSafeEqual } from 'crypto';
import type {
  IDataObject,
  IExecuteFunctions,
  IHookFunctions,
  IHttpRequestMethods,
  IHttpRequestOptions,
  ILoadOptionsFunctions,
  IWebhookFunctions,
  JsonObject,
} from 'n8n-workflow';

export type FinvoApiContext =
  | IExecuteFunctions
  | ILoadOptionsFunctions
  | IHookFunctions
  | IWebhookFunctions;

const HTTP_METHODS = new Set([
  'GET',
  'POST',
  'PUT',
  'PATCH',
  'DELETE',
  'HEAD',
  'OPTIONS',
]);

export async function finvoApiRequest(
  this: FinvoApiContext,
  method: IHttpRequestMethods,
  endpoint: string,
  body: IDataObject = {},
  qs: IDataObject = {},
  options: IDataObject = {},
): Promise<any> {
  const credentials = await this.getCredentials('finvoApi');

  const rawBaseUrl = String(credentials?.baseUrl || 'https://api.finvo.pl').trim();
  const baseUrl = rawBaseUrl.replace(/\/+$/, '').replace(/\/api\/v1$/i, '');
  const apiKey = String(credentials?.apiKey || '').trim();
  const companyId = String(credentials?.companyId || '').trim();

  const normalizedEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
  const fullUrl = normalizedEndpoint.startsWith('/api/v1')
    ? `${baseUrl}${normalizedEndpoint}`
    : `${baseUrl}/api/v1${normalizedEndpoint}`;

  const headers: IDataObject = {
    Accept: 'application/json',
    'User-Agent': 'n8n-nodes-finvo/1.0.0',
    ...(apiKey ? { 'X-API-Key': apiKey } : {}),
    ...(companyId ? { 'x-company-id': companyId } : {}),
    ...((options.headers as IDataObject) || {}),
  };

  const requestOptions: IHttpRequestOptions = {
    method,
    url: fullUrl,
    qs,
    body,
    json: options.encoding === 'arraybuffer' ? false : true,
    ...options,
    headers,
  };

  if (
    method === 'GET' ||
    method === 'HEAD' ||
    (body && typeof body === 'object' && !Buffer.isBuffer(body) && Object.keys(body).length === 0)
  ) {
    delete requestOptions.body;
  }

  if (qs && Object.keys(qs).length === 0) {
    delete requestOptions.qs;
  }

  try {
    let response: any;
    if (
      this.helpers &&
      typeof this.helpers.httpRequestWithAuthentication === 'function'
    ) {
      response = await this.helpers.httpRequestWithAuthentication.call(
        this,
        'finvoApi',
        requestOptions,
      );
    } else if (this.helpers && typeof this.helpers.httpRequest === 'function') {
      response = await this.helpers.httpRequest(requestOptions);
    } else {
      throw new Error('Brak dostępnego helpera HTTP w kontekście n8n');
    }

    if (options.encoding === 'arraybuffer' || options.returnFullResponse) {
      return response;
    }

    if (
      response &&
      typeof response === 'object' &&
      !Buffer.isBuffer(response) &&
      !Array.isArray(response) &&
      'success' in response &&
      'data' in response &&
      response.data !== undefined
    ) {
      return response.data;
    }

    return response;
  } catch (error: any) {
    try {
      const n8nWorkflow = require('n8n-workflow');
      if (n8nWorkflow && typeof n8nWorkflow.NodeApiError === 'function') {
        throw new n8nWorkflow.NodeApiError(this.getNode(), error as JsonObject);
      }
    } catch (wrappedError: any) {
      if (
        wrappedError &&
        wrappedError !== error &&
        (wrappedError.name === 'NodeApiError' ||
          wrappedError.constructor?.name === 'NodeApiError')
      ) {
        throw wrappedError;
      }
    }
    throw error;
  }
}

export async function finvoApiRequestAllItems(
  this: FinvoApiContext,
  methodOrProperty: IHttpRequestMethods | string,
  endpointOrMethod: string,
  bodyOrEndpoint: IDataObject | string = {},
  qsOrBody: IDataObject = {},
  extraQs: IDataObject = {},
): Promise<any[]> {
  let propertyName: string | undefined;
  let method: IHttpRequestMethods;
  let endpoint: string;
  let body: IDataObject;
  let qs: IDataObject;

  if (
    typeof endpointOrMethod === 'string' &&
    HTTP_METHODS.has(endpointOrMethod.toUpperCase()) &&
    typeof bodyOrEndpoint === 'string'
  ) {
    propertyName = methodOrProperty;
    method = endpointOrMethod.toUpperCase() as IHttpRequestMethods;
    endpoint = bodyOrEndpoint;
    body = qsOrBody || {};
    qs = extraQs || {};
  } else {
    method = (
      HTTP_METHODS.has(String(methodOrProperty).toUpperCase())
        ? String(methodOrProperty).toUpperCase()
        : 'GET'
    ) as IHttpRequestMethods;
    endpoint = endpointOrMethod;
    body =
      typeof bodyOrEndpoint === 'object' && bodyOrEndpoint !== null
        ? bodyOrEndpoint
        : {};
    qs = qsOrBody || {};
  }

  const returnData: any[] = [];
  const requestedLimit = Number(qs.per_page ?? qs.limit);
  const pageSize =
    Number.isFinite(requestedLimit) && requestedLimit > 0
      ? Math.min(100, Math.floor(requestedLimit))
      : 100;
  const query: IDataObject = {
    ...qs,
    per_page: pageSize,
    page: 1,
  };
  delete query.limit;

  const maxPages = 500;
  const candidateKeys = [
    ...(propertyName ? [propertyName] : []),
    'items',
    'data',
    'results',
    'invoices',
    'clients',
    'products',
    'expenses',
    'orders',
    'payments',
    'webhooks',
    'warehouses',
    'documents',
    'deliveries',
  ];

  for (let currentPage = 1; currentPage <= maxPages; currentPage++) {
    query.page = currentPage;
    const responseData = await finvoApiRequest.call(
      this,
      method,
      endpoint,
      body,
      query,
    );

    if (Array.isArray(responseData)) {
      returnData.push(...responseData);
      if (responseData.length < pageSize) {
        break;
      }
      continue;
    }

    if (!responseData || typeof responseData !== 'object') {
      break;
    }

    let pageItems: any[] | undefined;
    for (const key of candidateKeys) {
      if (Array.isArray(responseData[key])) {
        pageItems = responseData[key];
        break;
      }
    }

    if (!pageItems) {
      returnData.push(responseData);
      break;
    }

    returnData.push(...pageItems);

    const effectivePageSize = Number(
      responseData.per_page ??
        responseData.perPage ??
        responseData.meta?.perPage ??
        pageSize,
    );
    const totalPages = Number(
      responseData.totalPages ??
        responseData.pages ??
        responseData.meta?.totalPages ??
        responseData.pagination?.totalPages ??
        0,
    );
    const totalItems = Number(
      responseData.total ??
        responseData.totalCount ??
        responseData.meta?.total ??
        responseData.pagination?.total ??
        0,
    );

    if (pageItems.length === 0) {
      break;
    }
    if (totalItems > 0 && returnData.length >= totalItems) {
      break;
    }
    if (totalPages > 0 && currentPage >= totalPages) {
      break;
    }
    if (totalItems === 0 && totalPages === 0 && pageItems.length < effectivePageSize) {
      break;
    }
  }

  return returnData;
}

export interface VerifyWebhookSignatureOptions {
  toleranceSeconds?: number;
  nowSeconds?: number;
}

export const DEFAULT_WEBHOOK_TIMESTAMP_TOLERANCE_SECONDS = 300;

export function verifyFinvoWebhookSignature(
  rawBody: string,
  signatureHeader: string | undefined,
  secret: string,
  options: VerifyWebhookSignatureOptions = {},
): boolean {
  if (!signatureHeader || !secret) {
    return false;
  }

  const trimmedHeader = String(signatureHeader).trim();
  const trimmedSecret = String(secret).trim();
  if (!trimmedHeader || !trimmedSecret) {
    return false;
  }

  const toleranceSeconds =
    options.toleranceSeconds !== undefined
      ? options.toleranceSeconds
      : DEFAULT_WEBHOOK_TIMESTAMP_TOLERANCE_SECONDS;
  const nowSeconds =
    options.nowSeconds !== undefined
      ? options.nowSeconds
      : Math.floor(Date.now() / 1000);

  if (trimmedHeader.includes('v1=') || trimmedHeader.includes('t=')) {
    const parts = trimmedHeader.split(',').map((p) => p.trim());
    const timestampPart = parts.find((p) => p.startsWith('t='));
    const v1Part = parts.find((p) => p.startsWith('v1='));
    const timestampStr = timestampPart ? timestampPart.slice(2).trim() : '';
    const providedHex = v1Part ? v1Part.slice(3).trim() : '';

    if (!timestampStr || !/^\d+$/.test(timestampStr) || !providedHex) {
      return false;
    }

    const timestampNum = Number(timestampStr);
    if (!Number.isSafeInteger(timestampNum)) {
      return false;
    }

    if (
      Number.isFinite(toleranceSeconds) &&
      toleranceSeconds >= 0 &&
      Math.abs(nowSeconds - timestampNum) > toleranceSeconds
    ) {
      return false;
    }

    const expectedWithTimestamp = createHmac('sha256', trimmedSecret)
      .update(`${timestampStr}.${rawBody}`, 'utf8')
      .digest('hex');

    return safeCompareHex(expectedWithTimestamp, providedHex);
  }

  const normalizedSignature = trimmedHeader.toLowerCase().startsWith('sha256=')
    ? trimmedHeader.slice(7).trim()
    : trimmedHeader;

  const expectedSignature = createHmac('sha256', trimmedSecret)
    .update(rawBody, 'utf8')
    .digest('hex');

  return safeCompareHex(expectedSignature, normalizedSignature);
}

function safeCompareHex(expectedHex: string, candidateHex: string): boolean {
  try {
    if (!/^[0-9a-f]{64}$/i.test(expectedHex) || !/^[0-9a-f]{64}$/i.test(candidateHex)) {
      return false;
    }
    const expectedBuffer = Buffer.from(expectedHex.toLowerCase(), 'utf8');
    const candidateBuffer = Buffer.from(candidateHex.toLowerCase(), 'utf8');
    if (
      expectedBuffer.length === 0 ||
      expectedBuffer.length !== candidateBuffer.length
    ) {
      return false;
    }
    return timingSafeEqual(expectedBuffer, candidateBuffer);
  } catch {
    return false;
  }
}

export function cleanObject(obj: IDataObject): IDataObject {
  const cleaned: IDataObject = {};
  for (const [key, value] of Object.entries(obj || {})) {
    if (value !== undefined && value !== null && value !== '') {
      cleaned[key] = value;
    }
  }
  return cleaned;
}

export function parseJsonParameter<T = any>(
  value: unknown,
  fallback?: T,
): T {
  if (value === undefined || value === null || value === '') {
    return (fallback !== undefined ? fallback : {}) as T;
  }
  if (typeof value === 'string') {
    const trimmed = value.trim();
    if (!trimmed) {
      return (fallback !== undefined ? fallback : {}) as T;
    }
    return JSON.parse(trimmed) as T;
  }
  return value as T;
}
