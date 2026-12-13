import type {
  IDataObject,
  IHookFunctions,
  INodeType,
  INodeTypeDescription,
  IWebhookFunctions,
  IWebhookResponseData,
} from 'n8n-workflow';
import { NodeConnectionType } from 'n8n-workflow';
import {
  finvoApiRequest,
  verifyFinvoWebhookSignature,
} from './GenericFunctions';

export class FinvoTrigger implements INodeType {
  description: INodeTypeDescription = {
    displayName: 'Finvo Trigger',
    name: 'finvoTrigger',
    icon: 'file:finvo.svg',
    group: ['trigger'],
    version: 1,
    subtitle: '={{$parameter["events"].join(", ")}}',
    description:
      'Uruchamia przepływ n8n po wystąpieniu zdarzeń w Finvo (faktury, KSeF, płatności, zamówienia, klienci, magazyn)',
    defaults: {
      name: 'Finvo Trigger',
    },
    inputs: [],
    outputs: [NodeConnectionType.Main],
    credentials: [
      {
        name: 'finvoApi',
        required: true,
      },
    ],
    webhooks: [
      {
        name: 'default',
        httpMethod: 'POST',
        responseMode: 'onReceived',
        path: 'webhook',
      },
    ],
    properties: [
      {
        displayName: 'Events',
        name: 'events',
        type: 'multiOptions',
        required: true,
        default: ['invoice.created', 'invoice.paid'],
        description:
          'Zdarzenia domenowe Finvo, które mają uruchamiać przepływ (webhook)',
        options: [
          {
            name: 'Wszystkie Zdarzenia (*)',
            value: '*',
            description: 'Subskrybuj wszystkie zdarzenia domenowe w Finvo',
          },
          {
            name: 'Invoice Created (invoice.created)',
            value: 'invoice.created',
            description: 'Wystawiono nową fakturę w Finvo',
          },
          {
            name: 'Invoice Paid (invoice.paid)',
            value: 'invoice.paid',
            description: 'Faktura została w pełni opłacona',
          },
          {
            name: 'Invoice Status Changed (invoice.status_changed)',
            value: 'invoice.status_changed',
            description: 'Zmienił się status faktury (np. DRAFT -> SENT -> PAID)',
          },
          {
            name: 'Invoice Overdue (invoice.overdue)',
            value: 'invoice.overdue',
            description: 'Upłynął termin płatności faktury (faktura przeterminowana)',
          },
          {
            name: 'Invoice KSeF Sent (invoice.ksef_sent)',
            value: 'invoice.ksef_sent',
            description: 'Faktura została wysłana do Krajowego Systemu e-Faktur (KSeF)',
          },
          {
            name: 'Invoice KSeF Accepted (invoice.ksef_accepted)',
            value: 'invoice.ksef_accepted',
            description: 'Faktura została przyjęta przez KSeF i otrzymała numer KSeF',
          },
          {
            name: 'Invoice KSeF Error (invoice.ksef_error)',
            value: 'invoice.ksef_error',
            description: 'Wystąpił błąd podczas wysyłki lub walidacji faktury w KSeF',
          },
          {
            name: 'Invoice KSeF Status Updated (invoice.ksef_status_updated)',
            value: 'invoice.ksef_status_updated',
            description: 'Zaktualizowano status przetwarzania faktury w KSeF',
          },
          {
            name: 'Payment Created (payment.created)',
            value: 'payment.created',
            description: 'Zarejestrowano nową płatność przychodzącą lub wychodzącą',
          },
          {
            name: 'Order Created (order.created)',
            value: 'order.created',
            description: 'Utworzono nowe zamówienie sprzedażowe',
          },
          {
            name: 'Order Status Changed (order.status_changed)',
            value: 'order.status_changed',
            description: 'Zmienił się status zamówienia sprzedażowego',
          },
          {
            name: 'Client Created (client.created)',
            value: 'client.created',
            description: 'Dodano nowego kontrahenta w bazie CRM Finvo',
          },
          {
            name: 'Client Updated (client.updated)',
            value: 'client.updated',
            description: 'Zaktualizowano dane kontrahenta w bazie Finvo',
          },
          {
            name: 'Product Stock Low (product.stock_low)',
            value: 'product.stock_low',
            description: 'Stan magazynowy produktu spadł poniżej progu minimalnego',
          },
          {
            name: 'Warehouse Stock Changed (warehouse.stock_changed)',
            value: 'warehouse.stock_changed',
            description: 'Zmienił się stan magazynowy (PZ, WZ, RW, PW, MM, INW)',
          },
        ],
      },
      {
        displayName: 'Verify HMAC Signature',
        name: 'verifySignature',
        type: 'boolean',
        default: false,
        description:
          'Whether to verify the incoming X-Webhook-Signature header using HMAC-SHA256',
      },
      {
        displayName: 'Webhook Secret Override',
        name: 'secret',
        type: 'string',
        typeOptions: {
          password: true,
        },
        default: '',
        placeholder: 'whsec_...',
        displayOptions: {
          show: {
            verifySignature: [true],
          },
        },
        description:
          'Opcjonalny sekret HMAC-SHA256. Jeśli puste, użyty zostanie sekret zwrócony przy rejestracji webhooka lub sekret z poświadczeń Finvo API.',
      },
    ],
  };

  webhookMethods = {
    default: {
      async checkExists(this: IHookFunctions): Promise<boolean> {
        const webhookData = this.getWorkflowStaticData('node');
        const webhookUrl = this.getNodeWebhookUrl('default');
        const events = (this.getNodeParameter('events', []) as string[]) || [];
        const expectedEventsCsv = events
          .map((e) => e.trim())
          .filter(Boolean)
          .sort()
          .join(',');

        const response = await finvoApiRequest.call(this, 'GET', '/webhooks');
        const webhooksList: IDataObject[] = Array.isArray(response)
          ? response
          : Array.isArray(response?.webhooks)
            ? response.webhooks
            : Array.isArray(response?.items)
              ? response.items
              : Array.isArray(response?.data)
                ? response.data
                : [];

        for (const item of webhooksList) {
          const itemUrl = String(item.url || '').trim();
          const isActive = item.isActive !== false;
          const itemEvents = Array.isArray(item.events)
            ? item.events
                .map((e: unknown) => String(e).trim())
                .filter(Boolean)
                .sort()
                .join(',')
            : String(item.events || '')
                .split(',')
                .map((e) => e.trim())
                .filter(Boolean)
                .sort()
                .join(',');

          if (
            isActive &&
            itemUrl === webhookUrl &&
            (itemEvents === expectedEventsCsv || itemEvents === '*')
          ) {
            webhookData.webhookId = item.id;
            if (item.secret && typeof item.secret === 'string') {
              webhookData.webhookSecret = item.secret;
            }
            return true;
          }
        }

        return false;
      },

      async create(this: IHookFunctions): Promise<boolean> {
        const webhookData = this.getWorkflowStaticData('node');
        const webhookUrl = this.getNodeWebhookUrl('default');
        const events = (this.getNodeParameter('events', []) as string[]) || [];
        const verifySignature = this.getNodeParameter(
          'verifySignature',
          false,
        ) as boolean;
        const nodeSecret = verifySignature
          ? String(this.getNodeParameter('secret', '') || '').trim()
          : '';

        let secret = nodeSecret;
        if (!secret) {
          try {
            const credentials = await this.getCredentials('finvoApi');
            if (credentials?.webhookSecret) {
              secret = String(credentials.webhookSecret).trim();
            }
          } catch {
          }
        }

        const body: IDataObject = {
          url: webhookUrl,
          events: events.join(','),
          isActive: true,
        };

        if (secret) {
          body.secret = secret;
        }

        const response = await finvoApiRequest.call(
          this,
          'POST',
          '/webhooks',
          body,
        );

        if (!response || !response.id) {
          return false;
        }

        webhookData.webhookId = response.id;
        webhookData.webhookSecret = response.secret || secret || '';
        return true;
      },

      async delete(this: IHookFunctions): Promise<boolean> {
        const webhookData = this.getWorkflowStaticData('node');

        if (webhookData.webhookId) {
          try {
            await finvoApiRequest.call(
              this,
              'DELETE',
              `/webhooks/${webhookData.webhookId}`,
            );
          } catch {
            delete webhookData.webhookId;
            delete webhookData.webhookSecret;
            return false;
          }
          delete webhookData.webhookId;
          delete webhookData.webhookSecret;
        }

        return true;
      },
    },
  };

  async webhook(this: IWebhookFunctions): Promise<IWebhookResponseData> {
    const req = this.getRequestObject();
    const res = this.getResponseObject();
    const bodyData = (this.getBodyData() || {}) as IDataObject;
    const headerData = (this.getHeaderData() || {}) as IDataObject;
    const webhookData = this.getWorkflowStaticData('node');

    const getHeaderCaseInsensitive = (name: string): string | undefined => {
      const target = name.toLowerCase();
      for (const [k, v] of Object.entries(headerData)) {
        if (k.toLowerCase() === target && v !== undefined && v !== null) {
          return Array.isArray(v) ? String(v[0]) : String(v);
        }
      }
      return undefined;
    };

    const primarySignatureHeader = getHeaderCaseInsensitive('x-webhook-signature');
    const legacySignatureHeader = getHeaderCaseInsensitive('x-webhook-signature-legacy');
    const eventHeader = getHeaderCaseInsensitive('x-webhook-event');

    const verifySignature = this.getNodeParameter(
      'verifySignature',
      false,
    ) as boolean;

    const nodeSecret = String(this.getNodeParameter('secret', '') || '').trim();
    const staticSecret = String(webhookData.webhookSecret || '').trim();
    let credentialSecret = '';

    try {
      const credentials = await this.getCredentials('finvoApi');
      credentialSecret = String(credentials?.webhookSecret || '').trim();
    } catch {
    }

    const effectiveSecret = nodeSecret || staticSecret || credentialSecret;
    const hasConfiguredSecret = Boolean(nodeSecret || credentialSecret);

    if (verifySignature || hasConfiguredSecret) {
      const rawBody =
        typeof req?.rawBody === 'string'
          ? req.rawBody
          : Buffer.isBuffer(req?.rawBody)
            ? req.rawBody.toString('utf8')
            : typeof req?.body === 'string'
              ? req.body
              : JSON.stringify(bodyData);

      const signatureToVerify =
        primarySignatureHeader !== undefined
          ? primarySignatureHeader
          : legacySignatureHeader;

      const isValid = verifyFinvoWebhookSignature(
        rawBody,
        signatureToVerify,
        effectiveSecret,
        { toleranceSeconds: 300 },
      );

      if (!isValid) {
        if (res && typeof res.status === 'function') {
          res.status(401).json({
            statusCode: 401,
            error: 'Unauthorized',
            message: 'Invalid Finvo webhook HMAC-SHA256 signature',
          });
        }
        return {
          noWebhookResponse: true,
        };
      }
    }

    const outputPayload: IDataObject = {
      ...(eventHeader && !bodyData.event ? { event: eventHeader } : {}),
      ...bodyData,
    };

    return {
      workflowData: [this.helpers.returnJsonArray(outputPayload)],
    };
  }
}
