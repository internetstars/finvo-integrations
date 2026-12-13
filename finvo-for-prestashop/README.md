# Finvo dla PrestaShop

Oficjalny modul integracji sklepu PrestaShop (1.7.8 / 8.x / 9.0) z platforma fakturowa i KSeF [Finvo](https://finvo.pl).

## Funkcjonalnosci

- Automatyczne wystawianie faktur Proforma, faktur VAT, faktur VAT marza / paragonow (FP) oraz faktur korygujacych (przy dokumentach zwrotu `OrderSlip` lub zmianie statusu zamowienia).
- Obsluga sprzedazy B2B (walidacja NIP PL oraz VAT UE) oraz B2C, w tym oznaczania B2C bez NIP jako Faktura do Paragonu (FP).
- Automatyczne wykrywanie procedury VAT OSS (WSTO_EE) dla wysylek B2C do innych krajow UE.
- Wysylka faktur do KSeF (automatyczna lub reczna z karty zamowienia) wraz z odswiezaniem numeru KSeF.
- Wysylka dokumentow e-mailem do klienta oraz bezpieczne pobieranie PDF zarowno w panelu administratora, jak i w historii zamowien klienta.
- Test polaczenia z API Finvo (`https://api.finvo.pl`) oraz synchronizacja slownikow (szablony PDF, rachunki bankowe).

## Wymagania

- PrestaShop `1.7.8.0` - `9.x`
- PHP `8.0+` z rozszerzeniem `curl` i `json`
- Aktywne konto i klucz API w [Finvo](https://finvo.pl/integracje)

## Instalacja

1. Zbuduj paczke instalacyjna ZIP poleceniem:
   `node integrations/finvo-for-prestashop/scripts/build-zip.mjs`
2. W panelu PrestaShop przejdz do **Moduly -> Menedzer modulow -> Zaladuj modul** i wgraj wygenerowany plik `dist/finvo.zip`.
3. Otworz konfiguracje modulu Finvo, podaj klucz API (`X-API-Key`) oraz opcjonalnie ID firmy (`X-Company-Id`), a nastepnie kliknij **Testuj polaczenie i pobierz slowniki**.
4. Wybierz statusy zamowien dla Proformy, faktury VAT i pelnej korekty oraz zapisz ustawienia.

## Testy

Uruchom pakiet testow jednostkowych i bezpieczenstwa (bez zaleznosci zewnetrznych):

```bash
php integrations/finvo-for-prestashop/tests/run-tests.php
```

## Linki

- Strona glowna: https://finvo.pl
- Integracje: https://finvo.pl/integracje
- Regulamin: https://finvo.pl/regulamin
- Polityka prywatnosci: https://finvo.pl/polityka-prywatnosci
