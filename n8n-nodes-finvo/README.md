# n8n-nodes-finvo

Oficjalny pakiet węzłów **n8n Community Node** dla platformy **[Finvo](https://finvo.pl)** - systemu fakturowania, KSeF 2.0 (`FA(3)`), magazynu (WMS), płatności bankowych, księgowości (KPiR / JPK_V7) oraz automatyzacji e-commerce (VAT OSS) dla polskich firm.

Pakiet został zaprojektowany zgodnie z wymaganiami **n8n Verified Community Nodes**:
- **Zero zewnętrznych zależności runtime (`"dependencies": {}`)** - wykorzystuje natywne helpery HTTP n8n oraz wbudowany moduł `crypto` dla weryfikacji podpisów HMAC-SHA256.
- **Dwa wyspecjalizowane węzły**:
  - **Finvo** (`finvo`, `usableAsTool: true`) - 6 zasobów i 26 operacji obejmujących faktury (sprzedażowe, kosztowe, e-commerce z idempotentnością i VAT OSS, KSeF, PDF, e-mail), kontrahentów (CRM, wyszukiwanie po NIP w GUS REGON / KRS / CEIDG / Białej Liście KAS), produkty i stany magazynowe WMS (`PZ`/`WZ`/`PW`/`RW`), płatności bankowe, zamówienia sprzedażowe oraz księgowość (`KPiR`, `JPK_V7M`/`JPK_V7K`).
  - **Finvo Trigger** (`finvoTrigger`) - automatyczna rejestracja, sprawdzanie istnienia i usuwanie webhooków Finvo (`POST/GET/DELETE /api/v1/webhooks`) dla 15 zdarzeń domenowych (lub `*`) z weryfikacją podpisu kryptograficznego `X-Webhook-Signature` (`t=...,v1=...` wraz z ochroną przed atakami replay) oraz `X-Webhook-Signature-Legacy` (`HMAC-SHA256`).

---

## Spis treści

1. [Instalacja](#instalacja)
2. [Konfiguracja poświadczeń (Finvo API)](#konfiguracja-poświadczeń-finvo-api)
3. [Węzeł Finvo Trigger (Webhooki)](#węzeł-finvo-trigger-webhooki)
4. [Węzeł Finvo - Obsługiwane zasoby i operacje](#węzeł-finvo---obsługiwane-zasoby-i-operacje)
5. [Przykładowe scenariusze automatyzacji (Workflows)](#przykładowe-scenariusze-automatyzacji-workflows)
6. [Weryfikacja podpisu HMAC-SHA256](#weryfikacja-podpisu-hmac-sha256)
7. [Budowanie i testy lokalne](#budowanie-i-testy-lokalne)
8. [Licencja](#licencja)

---

## Instalacja

### Instalacja przez panel GUI n8n (Community Nodes)

1. Otwórz swój panel n8n i przejdź do **Settings -> Community Nodes**.
2. Kliknij **Install a community node**.
3. W polu **npm Package Name** wpisz:
   ```text
   n8n-nodes-finvo
   ```
4. Zaakceptuj ostrzeżenie dotyczące węzłów społecznościowych i kliknij **Install**.

### Instalacja w środowisku własnym / Docker / CLI

```bash
npm install n8n-nodes-finvo
```

---

## Konfiguracja poświadczeń (Finvo API)

Aby połączyć n8n z kontem Finvo, utwórz nowe poświadczenia typu **Finvo API** (`finvoApi`):

| Pole | Wymagane | Domyślnie | Opis |
| :--- | :---: | :--- | :--- |
| **Base URL** | Tak | `https://api.finvo.pl` | Adres serwera API Finvo (możliwość zmiany na instancję on-premise, staging lub `http://localhost:3000`). |
| **API Key** | Tak | - | Klucz API (`api_...`) wygenerowany w aplikacji Finvo w zakładce **Ustawienia -> Klucze API**. Przesyłany w nagłówku `X-API-Key`. |
| **Company ID (`x-company-id`)** | Nie | `""` | Opcjonalny identyfikator firmy dla kont wielofirmowych (biura rachunkowe, holdingi). Jeśli klucz API jest przypisany bezpośrednio do firmy, pozostaw puste. |
| **Webhook Secret (HMAC-SHA256)** | Nie | `""` | Opcjonalny domyślny sekret (`whsec_...`) wykorzystywany do weryfikacji podpisu `X-Webhook-Signature` w węźle `Finvo Trigger`. |

Po kliknięciu **Save** n8n automatycznie przetestuje połączenie poprzez wywołanie `GET /api/v1/integrations/ping`.

---

## Węzeł Finvo Trigger (Webhooki)

Węzeł **Finvo Trigger** (`finvoTrigger`) automatycznie zarządza cyklem życia subskrypcji webhooka w Finvo:
- przy aktywacji workflow sprawdza (`checkExists` -> `GET /api/v1/webhooks`), czy aktywny webhook dla danego URL i zdarzeń już istnieje,
- jeśli nie istnieje - rejestruje go (`create` -> `POST /api/v1/webhooks` z `events` jako listą rozdzieloną przecinkami; backend zwraca jednorazowo `secret`, który zapisywany jest w `workflowStaticData`),
- przy dezaktywacji workflow automatycznie usuwa webhook (`delete` -> `DELETE /api/v1/webhooks/:id`).

### Dostępne zdarzenia domenowe (15 zdarzeń + `*`)

- `*` - Wszystkie zdarzenia domenowe
- `invoice.created` - Wystawiono nową fakturę
- `invoice.paid` - Faktura została w pełni opłacona
- `invoice.status_changed` - Zmiana statusu faktury (`DRAFT`, `ISSUED`, `SENT`, `PAID`, `PARTIAL`, `REJECTED`, `CANCELLED`)
- `invoice.overdue` - Faktura przeterminowana (upłynął termin płatności)
- `invoice.ksef_sent` - Faktura została wysłana do KSeF
- `invoice.ksef_accepted` - Faktura została przyjęta przez KSeF i otrzymała numer KSeF
- `invoice.ksef_error` - Błąd walidacji lub wysyłki faktury do KSeF
- `invoice.ksef_status_updated` - Zmiana statusu przetwarzania KSeF
- `payment.created` - Zarejestrowano nową płatność
- `order.created` - Utworzono nowe zamówienie sprzedażowe
- `order.status_changed` - Zmiana statusu zamówienia
- `client.created` - Dodano nowego kontrahenta w CRM
- `client.updated` - Zaktualizowano dane kontrahenta
- `product.stock_low` - Stan magazynowy produktu spadł poniżej progu minimalnego
- `warehouse.stock_changed` - Zmiana stanu magazynowego (`PZ`, `WZ`, `RW`, `PW`, `MM`, `INW`)

---

## Węzeł Finvo - Obsługiwane zasoby i operacje

### 1. Faktury (`invoice`)
- **Create E-Commerce Order Invoice (Idempotent)** (`POST /api/v1/integrations/orders/invoice`) - idempotentne wystawienie faktury (`VAT`, `PROFORMA`, `RECEIPT`, `ADVANCE`, `VAT_MARGIN`) z zamówienia sklepowego, z obsługą B2B/B2C, procedury VAT OSS (`WSTO_EE`), oznaczenia `FP` w `JPK_V7`, kosztów dostawy oraz opcjonalnej redukcji stanów magazynowych (`WZ`)
- **Create E-Commerce Order Refund / Correction (KOR)** (`POST /api/v1/integrations/orders/refund`) - idempotentne wystawienie faktury korygującej (`CORRECTION`) do pełnego lub częściowego zwrotu zamówienia
- **Create Sales Invoice** (`POST /api/v1/invoices`) - wystawienie standardowej faktury sprzedażowej (`VAT`, `PROFORMA`, `ADVANCE`, `FINAL`, `VAT_MARGIN`)
- **Create Expense Invoice** (`POST /api/v1/invoices/expense`) - rejestracja faktury kosztowej / zakupowej (`income: false`)
- **Get Invoice** (`GET /api/v1/invoices/:id`) - pobranie szczegółów faktury po ID
- **List / Search Invoices** (`GET /api/v1/invoices`) - lista faktur z filtrowaniem (`status`, `kind`, `income`, `search`, `date_from`, `date_to`) oraz paginacją (`page`, `per_page`, `returnAll`)
- **Download Invoice PDF** (`GET /api/v1/invoices/:id.pdf?lang=...&templateId=...`) - pobranie pliku PDF faktury (`pl`, `en`, `de`, `fr`, `ua`) jako danych binarnych n8n (`IBinaryData`)
- **Change Invoice Status** (`POST /api/v1/invoices/:id/change_status`) - zmiana statusu faktury (`ISSUED`, `SENT`, `PAID`, `PARTIAL`, `CANCELLED`) i opcjonalnie `paidAmount`
- **Send Invoice to KSeF** (`POST /api/v1/invoices/:id/ksef/send`) - wysyłka faktury ustrukturyzowanej `FA(3)` do KSeF (opcjonalnie z `offlineMode: true`)
- **Send Invoice by Email** (`POST /api/v1/invoices/:id/send_by_email`) - wysyłka faktury PDF na adres e-mail nabywcy (`email_to`, `email_subject`, `email_body`)

### 2. Kontrahenci (`client`)
- **Create Client** (`POST /api/v1/clients`) - utworzenie kontrahenta w CRM
- **Update Client** (`PUT /api/v1/clients/:id`) - aktualizacja kontrahenta
- **Get Client** (`GET /api/v1/clients/:id`) - pobranie kontrahenta po ID
- **List / Search Clients** (`GET /api/v1/clients`) - lista i filtrowanie kontrahentów (`name`, `tax_no`, `email`, `page`, `per_page`)
- **Lookup Company by NIP** (`GET /api/v1/clients/lookup/nip/:nip?auto_create=...`) - wyszukanie danych firmy po NIP w rejestrach publicznych (CEIDG v3, KRS Open API, Biała Lista MF / KAS, GUS REGON) z opcją automatycznego zapisu w CRM

### 3. Produkty i Magazyn WMS (`product`)
- **Create Product** (`POST /api/v1/products`) - utworzenie produktu lub usługi (SKU `code`, `priceNet`, `tax`, `unit`, `currency`)
- **Update Product** (`PUT /api/v1/products/:id`) - aktualizacja produktu
- **Get Product** (`GET /api/v1/products/:id`) - pobranie produktu po ID
- **List / Search Products** (`GET /api/v1/products`) - lista produktów z filtrowaniem (`name`, `code`, `isService`, `page`, `per_page`)
- **Adjust Warehouse Stock** (`POST /api/v1/warehouse-documents`) - utworzenie dokumentu ruchu magazynowego (`PZ`, `WZ`, `PW`, `RW`) dla wybranego magazynu (`warehouseActions`)

### 4. Płatności (`payment`)
- **Create Payment** (`POST /api/v1/banking/payments`) - rejestracja płatności (`name`, `price`, `currency`, `paid`, `invoiceIds`) i rozliczenie z fakturą
- **List Payments** (`GET /api/v1/banking/payments`) - lista płatności z opcjonalnym dołączeniem powiązanych faktur (`include=invoices`)

### 5. Zamówienia (`order`)
- **Create Order** (`POST /api/v1/orders`) - utworzenie zamówienia sprzedażowego (`buyerName`, `buyerTaxNo`, `buyerEmail`, `currency`, `notes`, `positions`)
- **Convert Order to Invoice** (`POST /api/v1/orders/:id/convert-to-invoice?kind=...`) - konwersja zamówienia na fakturę (`VAT`, `PROFORMA`, `ADVANCE`)

### 6. Księgowość (`accounting`)
- **Get KPiR Summary** (`GET /api/v1/kpir/summary?year=...&month=...`) - miesięczne podsumowanie kolumn KPiR (1-17)
- **Generate JPK_V7M / JPK_V7K** (`POST /api/v1/jpk-v7/generate`) - wygenerowanie pliku XML deklaracji i ewidencji VAT (`year`, `month`, `celZlozenia`, `correctionNumber`)

---

## Przykładowe scenariusze automatyzacji (Workflows)

Gotowe do zaimportowania pliki JSON znajdują się w katalogu [`examples/`](examples/):

1. [`examples/01-ecommerce-order-to-ksef-invoice.json`](examples/01-ecommerce-order-to-ksef-invoice.json) - **Webhook Zamówienia E-Commerce -> Wystawienie faktury w Finvo -> Wysyłka do KSeF -> Pobranie PDF**:
   - Odbiera payload zamówienia przez `Webhook`.
   - Wystawia idempotentną fakturę VAT przez `Finvo` (`invoice` -> `createEcommerceOrderInvoice`).
   - Wysyła fakturę do KSeF (`invoice` -> `sendToKsef`).
   - Pobiera wyrenderowany PDF faktury (`invoice` -> `downloadPdf`).

2. [`examples/02-invoice-paid-trigger-email-notification.json`](examples/02-invoice-paid-trigger-email-notification.json) - **Trigger `invoice.paid` -> Pobranie faktury -> Wysłanie potwierdzenia e-mail**:
   - Nasłuchuje zdarzenia `invoice.paid` w `Finvo Trigger` z włączoną weryfikacją podpisu `HMAC-SHA256`.
   - Pobiera aktualne dane faktury (`invoice` -> `get`).
   - Sprawdza obecność `buyerEmail` i wysyła potwierdzenie z załącznikiem PDF (`invoice` -> `sendEmail`).

---

## Weryfikacja podpisu HMAC-SHA256

Finvo podpisuje każde wychodzące powiadomienie webhooka przy użyciu sekretu (`whsec_...`) i algorytmu `HMAC-SHA256`:
- Nagłówek `X-Webhook-Signature` zawiera podpis w formacie `t=<unix_timestamp>,v1=<hex>`, gdzie `v1 = HMAC_SHA256(secret, "${t}.${rawBody}")`.
- Nagłówek `X-Webhook-Signature-Legacy` zawiera podpis `HMAC_SHA256(secret, rawBody)` (kompatybilność wsteczna; obsługiwany także format `sha256=<hex>`).
- Węzeł **Finvo Trigger** używa `crypto.timingSafeEqual`, weryfikuje okno czasowe znacznika `t` (domyślnie ±300 s przeciwko atakom replay) oraz działa w trybie **fail-closed** - odrzuca żądania kodem `401 Unauthorized` w przypadku błędnego podpisu, wygasłego `t`, braku nagłówka podpisu lub pustego sekretu przy włączonej weryfikacji / skonfigurowanym sekrecie.

---

## Budowanie i testy lokalne

```bash
# Sprawdzenie typów TypeScript (bez emisji plików)
npm run lint

# Kompilacja TypeScript do katalogu dist/ oraz skopiowanie ikony finvo.svg
npm run build

# Uruchomienie testów weryfikacyjnych pakietu n8n
npm test

# Uruchomienie lokalnych testów E2E względem wbudowanego serwera HTTP 127.0.0.1:0
node test/local-e2e-n8n.mjs
```

---

## Licencja

[MIT](LICENSE.md) © Finvo
