# Finvo - Official Make.com Verified App (`integrations/make-finvo-app`)

Kompletna aplikacja **Make.com (dawniej Integromat)** dla systemu **Finvo - Faktury, KSeF 2.0, Magazyn i Księgowość**, zbudowana w standardzie **Make Apps SDK v2 / IMLJSON**, w 100% zgodna 1:1 z kontrolerami i DTO backendu NestJS (`/api/v1/...`).

---

## 1. Architektura i zawartość paczki

```text
integrations/make-finvo-app/
├── app.json                                                    # Manifest aplikacji Make.com
├── base.imljson                                                # Bazowa konfiguracja HTTP, nagłówki, obsługa błędów i log.sanitize
├── connections/
│   └── finvo-api-key.imljson                                   # Połączenie kluczem API (GET /api/v1/integrations/ping)
├── webhooks/
│   └── finvo-webhook.imljson                                   # Natywny REST Hook (attach POST /webhooks, detach DELETE /webhooks/:id)
├── rpcs/
│   ├── rpcListTemplates.imljson                                # Dynamiczna lista szablonów faktur
│   ├── rpcListNumberingPatterns.imljson                        # Dynamiczna lista serii numeracji
│   ├── rpcListWarehouses.imljson                               # Dynamiczna lista magazynów
│   ├── rpcListBankAccounts.imljson                             # Dynamiczna lista rachunków bankowych
│   └── rpcListSupportedEvents.imljson                          # Dynamiczna lista 15 zdarzeń webhooków
├── modules/
│   ├── triggers/
│   │   ├── watchInvoicesInstant.imljson                        # Instant Trigger: utworzenie/opłacenie/KSeF/zmiana statusu faktury
│   │   ├── watchPaymentsInstant.imljson                        # Instant Trigger: nowa płatność (payment.created)
│   │   ├── watchStockInstant.imljson                           # Instant Trigger: niski stan i ruchy magazynowe
│   │   └── watchNewInvoicesPolling.imljson                     # Polling Trigger: nowe faktury wg issueDate (order=issuedate.desc)
│   ├── actions/
│   │   ├── createEcommerceOrderInvoice.imljson                 # Idempotentne fakturowanie zamówień e-commerce (gross->net, OSS, SKU, WZ)
│   │   ├── createEcommerceOrderRefund.imljson                  # Idempotentne faktury korygujące (KOR) do zwrotów e-commerce
│   │   ├── createInvoice.imljson                               # Standardowe wystawianie faktury sprzedaży
│   │   ├── downloadInvoicePdf.imljson                          # Pobieranie binarnego bufora PDF (GET /invoices/:id.pdf)
│   │   ├── sendInvoiceToKsef.imljson                           # Wysyłka faktury do KSeF 2.0 (POST /invoices/:id/ksef/send)
│   │   ├── sendInvoiceEmail.imljson                            # Wysyłka faktury e-mailem (POST /invoices/:id/send_by_email)
│   │   ├── changeInvoiceStatus.imljson                         # Zmiana statusu faktury (POST /invoices/:id/change_status)
│   │   ├── createOrUpdateClient.imljson                        # Tworzenie kontrahenta w katalogu Finvo (POST /clients)
│   │   ├── lookupCompanyByNip.imljson                          # Weryfikacja NIP w CEIDG/KRS/GUS oraz Białej Liście KAS
│   │   └── makeApiCall.imljson                                 # Uniwersalny moduł Make an API Call
│   └── searches/
│       ├── searchInvoices.imljson                              # Wyszukiwanie faktur (GET /invoices)
│       ├── searchClients.imljson                               # Wyszukiwanie kontrahentów (GET /clients)
│       └── searchProducts.imljson                              # Wyszukiwanie produktów w katalogu (GET /products)
├── blueprints/
│   ├── ecommerce-order-to-invoice-pdf-email.blueprint.json     # Blueprint: Zamówienie e-commerce -> Faktura -> PDF -> E-mail
│   ├── ecommerce-refund-to-correction.blueprint.json           # Blueprint: Zwrot e-commerce -> Korekta KOR -> PDF -> E-mail
│   └── ksef-instant-webhook-notifications.blueprint.json       # Blueprint: Webhook KSeF / Overdue -> Powiadomienie E-mail
└── test/
    ├── validate-make-app.mjs                                   # Statyczny walidator IMLJSON i kontraktów DTO/endpointów
    ├── local-e2e-make.mjs                                      # Samowystarczalny lokalny test HTTP E2E (127.0.0.1:0)
    └── live-e2e-make.mjs                                       # Test E2E przeciwko uruchomionej instancji Finvo
```

---

## 2. Instrukcja wdrożenia w Make Developer Hub (VS Code Make Apps SDK)

1. Zainstaluj oficjalne rozszerzenie **Make Apps SDK** (`integromat.apps-sdk`) w Visual Studio Code.
2. Wygeneruj klucz API dewelopera w Make.com (**Profile -> API Access -> Tokens** z uprawnieniami `sdk-apps:read` oraz `sdk-apps:write`) i skonfiguruj go w rozszerzeniu VS Code.
3. Utwórz nową aplikację w Make Developer Hub lub zaimportuj strukturę z katalogu `integrations/make-finvo-app/`:
   - **Base**: skopiuj zawartość `base.imljson`.
   - **Connections**: utwórz połączenie `finvo-api-key` z `connections/finvo-api-key.imljson` (klucze Finvo zaczynają się od `api_...`).
   - **Webhooks**: utwórz webhook `finvo-webhook` (`type: web`) z `webhooks/finvo-webhook.imljson`.
   - **RPCs**: dodaj 5 procedur zdalnych z katalogu `rpcs/*.imljson`.
   - **Modules**: dodaj moduły z katalogów `modules/triggers/`, `modules/actions/` oraz `modules/searches/`.

### Zgodność ze standardem Make Apps SDK v2 i wymogami recenzji Make Verified App
- **Standard Make Apps SDK v2 (`expect` / `undefined` / `metadata` / `epoch`)**:
  - Wszystkie moduły akcji i wyszukiwań definiują parametry mapowalne w tablicy `expect` (zamiast przestarzałego `mappableParameters`).
  - Wszystkie opcjonalne pola w żądaniach używają `{{ifempty(..., undefined)}}` (zamiast przestarzałego słowa kluczowego `omit`), dzięki czemu puste wartości są bezpiecznie pomijane przed wysłaniem do API.
  - Połączenie `connections/finvo-api-key.imljson` zwraca `response.valid`, `response.uid` oraz `response.metadata` (`type` + `value`) zamiast starszego `response.info`.
  - Trigger pollingowy `watchNewInvoicesPolling.imljson` używa obiektu `epoch` (`"type": "date"` / `"response"`) zamiast stringa.
  - Moduły e-commerce `createEcommerceOrderInvoice` oraz `createEcommerceOrderRefund` obsługują m.in. `magento` (Magento 2 / Adobe Commerce) w `externalSource`.
- **Normalizacja `baseUrl` (`/api/v1`)**: `base.imljson` oraz `connections/finvo-api-key.imljson` normalizują podany w połączeniu `connection.baseUrl` (usuwają końcowe `/` oraz ewentualny sufiks `/api/v1` przed doklejeniem `/api/v1`), więc zarówno `https://api.finvo.pl`, jak i `https://api.finvo.pl/api/v1` działają bez podwójnego `/api/v1/api/v1`.
- **Maskowanie sekretów (`log.sanitize`)**: `base.imljson`, `finvo-api-key.imljson` oraz `finvo-webhook.imljson` maskują `request.headers.X-API-Key`, `request.headers.Authorization` oraz `request.body.secret` / `response.body.secret`.
- **Automatyczny retry przy przeciążeniach i błędach sieci**: kody `401` rzucają `InvalidAccessTokenError`, `429` rzucają `RateLimitError`, a `500/502/503/504` rzucają `ConnectionError`, dzięki czemu Make automatycznie ponawia próbę z backoffem.
- **Natywny REST Hook (`attach` / `detach`) i weryfikacja HMAC-SHA256**: włączenie scenariusza w Make rejestruje webhook w Finvo (`POST /api/v1/webhooks`) i zapisuje zarówno `externalHookId`, jak i `secret` w `attach.response.data`, a wyłączenie usuwa go (`DELETE /api/v1/webhooks/:id`). Finvo podpisuje dostawy nagłówkiem `X-Webhook-Signature` (`t=<ts>,v1=<hmac_sha256>`) nad `${ts}.${rawBody}` i wysyła strukturę `{ event, payload, delivered_at }`, którą `webhooks/finvo-webhook.imljson` weryfikuje za pomocą `sha256` i `rawBody`.

---

## 3. Gotowe szablony scenariuszy Make.com (Blueprints)

Gotowe do bezpośredniego zaimportowania pliki JSON znajdują się w `integrations/make-finvo-app/blueprints/`:

1. [`ecommerce-order-to-invoice-pdf-email.blueprint.json`](blueprints/ecommerce-order-to-invoice-pdf-email.blueprint.json) - Zamówienie ze sklepu -> `createEcommerceOrderInvoice` (idempotentnie, z opcją `autoCreateClient`, `autoMatchProductsBySku`, `deductWarehouseStock`) -> `downloadInvoicePdf` (`{{2.id}}`) -> `sendInvoiceEmail` (`{{2.id}}`, kwota `{{2.priceGross}} {{2.currency}}`).
2. [`ecommerce-refund-to-correction.blueprint.json`](blueprints/ecommerce-refund-to-correction.blueprint.json) - Zwrot ze sklepu -> `createEcommerceOrderRefund` (KOR z `refundedQuantity` / `refundedGrossAmount`) -> `downloadInvoicePdf` (`{{2.id}}`) -> `sendInvoiceEmail`.
3. [`ksef-instant-webhook-notifications.blueprint.json`](blueprints/ksef-instant-webhook-notifications.blueprint.json) - `watchInvoicesInstant` (`invoice.ksef_accepted`, `invoice.overdue`, `invoice.paid`) -> Router -> automatyczna wysyłka powiadomienia z numerem `{{1.payload.number}}`, kwotą `{{1.payload.priceGross}} {{1.payload.currency}}` oraz numerem KSeF `{{1.payload.ksefNumber}}`.

---

## 4. Walidacja i testy lokalne

1. Walidacja statyczna wszystkich plików `.json` / `.imljson` / blueprints:
```bash
node integrations/make-finvo-app/test/validate-make-app.mjs
```

2. Samowystarczalny lokalny test E2E HTTP (uruchamia serwer na `127.0.0.1:0` zgodny 1:1 z kontrolerami/DTO NestJS i wykonuje wszystkie moduły, RPC i webhooki przez interpreter IMLJSON):
```bash
node integrations/make-finvo-app/test/local-e2e-make.mjs
```
