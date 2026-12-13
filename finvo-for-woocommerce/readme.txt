=== Finvo for WooCommerce ===
Contributors: jmatysiak
Tags: woocommerce, faktury, ksef, nip, vat oss
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatyczne wystawianie faktur VAT, proform i korekt w Finvo z obsluga KSeF 2.0, walidacja NIP/VAT UE, JPK_V7 (FP) i VAT OSS.

== Description ==

Finvo for WooCommerce integruje sklep WooCommerce z systemem fakturowania i ksiegowosci Finvo.

Najwazniejsze funkcje:

* Automatyczne wystawianie faktur Proforma, faktur VAT, paragonow oraz faktur korygujacych (KOR) przy zwrotach pelnych i czesciowych.
* Idempotentne przesylanie zamowien i zwrotow do Finvo API bez ryzyka duplikatow dokumentow.
* Integracja z KSeF 2.0: automatyczna lub reczna wysylka faktur do KSeF, odswiezanie statusu oraz zapis numeru KSeF w zamowieniu.
* Walidacja numeru NIP (PL) i numeru VAT UE na stronie zamowienia oraz opcjonalny checkbox "Chce fakture VAT".
* Obsluga sprzedazy B2B oraz B2C, w tym oznaczanie faktur do paragonu (FP) dla JPK_V7 oraz automatyczna detekcja procedury VAT OSS (WSTO_EE).
* Dopasowywanie produktow po kodzie SKU, automatyczne tworzenie kontrahentow oraz opcjonalne generowanie dokumentow magazynowych WZ.
* Pelna zgodnosc z WooCommerce High-Performance Order Storage (HPOS) oraz klasycznym zapisem zamowien.
* Metabox w edycji zamowienia, kolumna "Finvo / KSeF" na liscie zamowien oraz akcja masowego wystawiania faktur VAT.
* Bezpieczne pobieranie faktury PDF przez klienta w Moje konto, na stronie podziekowania oraz z linku w e-mailach WooCommerce (z weryfikacja uprawnien i klucza zamowienia).

== External services ==

This plugin connects to the Finvo API to issue sales documents, send invoices to KSeF, and retrieve PDF files.

Service URL: https://api.finvo.pl (or a custom Finvo API base URL configured in WooCommerce -> Settings -> Finvo).

What data is sent:
* Connection test: API key and optional company ID in request headers to fetch company metadata and dictionaries (PDF templates, bank accounts, warehouses).
* Invoice issuance: order ID, order number, dates, currency, payment method, line items (name, SKU, quantity, unit price, VAT rate), shipping cost, and buyer billing/shipping details (name, company name, NIP or EU VAT number, address, email, phone).
* Refund correction: order ID, refund ID, reason, refunded items, and refunded amounts.
* KSeF, email, and PDF actions: Finvo invoice identifier.

When data is sent:
* When the administrator tests the API connection or syncs dictionaries in plugin settings.
* Automatically on configured WooCommerce order status changes and order refunds.
* Manually when the administrator uses order metabox buttons or bulk actions.
* When an authorized administrator or customer downloads an invoice PDF through the plugin proxy endpoint.

Service policies:
* Terms of Service: https://finvo.pl/regulamin
* Privacy Policy: https://finvo.pl/polityka-prywatnosci

== Installation ==

1. Przeslij folder `finvo-for-woocommerce` do katalogu `/wp-content/plugins/` lub zainstaluj archiwum ZIP w menu Wtyczki -> Dodaj wtyczke.
2. Aktywuj wtyczke w panelu WordPress.
3. Przejdz do WooCommerce -> Ustawienia -> Finvo.
4. Wklej klucz API wygenerowany w panelu Finvo (Ustawienia -> Klucze API) i kliknij "Testuj polaczenie i pobierz slowniki".
5. Wybierz reguly automatyzacji, szablon PDF, rachunek bankowy oraz ustawienia formularza zamowienia i zapisz zmiany.

== Frequently Asked Questions ==

= Czy wtyczka obsluguje WooCommerce HPOS? =

Tak. Wtyczka korzysta z obiektowego API zamowien WooCommerce oraz rejestruje metabox, kolumne i akcje masowe zarowno dla HPOS, jak i dla starszego zapisu w tabeli postow.

= Czy wtyczka wysyla faktury do KSeF 2.0? =

Tak. Mozesz wlaczyc automatyczna wysylke do KSeF po wystawieniu faktury lub wysylac dokumenty i odswiezac ich status recznie w widoku zamowienia.

= W jaki sposob klient pobiera fakture PDF? =

Pobieranie odbywa sie przez posredniczacy punkt koncowy WordPress (`admin-post.php`), ktory sprawdza uprawnienia uzytkownika lub klucz zamowienia (`order_key`) oraz weryfikuje, czy dokument nalezy do wskazanego zamowienia. Klucz API Finvo nigdy nie jest ujawniany po stronie przegladarki.

== Changelog ==

= 1.0.0 =
* Pierwsze wydanie wtyczki Finvo for WooCommerce.
* Automatyczne wystawianie faktur VAT, Proforma oraz korekt do zwrotow.
* Obsluga KSeF 2.0, walidacji NIP/VAT UE, JPK_V7 (FP) i VAT OSS.
* Pelna obsluga HPOS, akcji masowych oraz bezpiecznego pobierania PDF dla klienta.

== Upgrade Notice ==

= 1.0.0 =
Pierwsze wydanie produkcyjne Finvo for WooCommerce.
