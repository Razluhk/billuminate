# Przewodnik po Zirpi

[English](guide.md) · [Deutsch](guide.de.md) · [Français](guide.fr.md) · [Español](guide.es.md) · Polski

Najważniejsze informacje po polsku: jak zainstalować Zirpi, odczytać fakturę,
zapłacić ją i przenieść do arkusza kalkulacyjnego. Wszystkie szczegóły są w
[przewodniku po angielsku](guide.md).

## Instalacja Zirpi

Potrzebne są Nextcloud 33 do 35, PHP 8.2 lub nowsze (sam Nextcloud 35 wymaga
PHP 8.3) oraz aplikacja Viewer, która należy do Nextcloud i jest domyślnie
włączona. Zirpi nie dodaje tabel do bazy danych i nie wymaga Javy, dodatkowych programów ani zadań cron.

**Ze sklepu z aplikacjami.** Tak samo w każdym Nextcloud:

1. Zaloguj się jako administrator, kliknij swoje zdjęcie w prawym górnym rogu i
   otwórz **Aplikacje**.
2. Wyszukaj „Zirpi” i kliknij **Pobierz i włącz**.
3. Otwórz **Pliki** i kliknij fakturę XML. To wszystko, niczego nie trzeba
   ustawiać.

<details>
<summary>W wierszu poleceń</summary>

W folderze Nextcloud, tutaj w systemie Debian lub Ubuntu:

```
cd /var/www/nextcloud
sudo -E -u www-data php occ app:install zirpi
```

Użytkownik to ten, z którego korzysta serwer WWW: `www-data` w Debianie i Ubuntu,
`apache` w Fedorze i CentOS, `http` w Archu, `wwwrun` w openSUSE.

</details>

<details>
<summary>Ręcznie, bez sklepu z aplikacjami</summary>

**Bez sklepu z aplikacjami,** gdy serwer nie ma do niego dostępu: pobierz
`zirpi-1.7.0.tar.gz` ze strony
[releases](https://github.com/Razluhk/zirpi/releases) i rozpakuj do folderu
`apps`:

```
cd /var/www/nextcloud
sudo tar -xzf /tmp/zirpi-1.7.0.tar.gz -C apps
sudo chown -R www-data:www-data apps/zirpi
sudo -E -u www-data php occ app:enable zirpi
```

Nie pomijaj wiersza `chown`: bez niego Nextcloud nie będzie mógł później
zaktualizować ani usunąć aplikacji. Jeśli plik `config.php` podaje osobny folder
na dodatkowe aplikacje (`apps_paths`), użyj go zamiast `apps`.

**Bez wiersza poleceń,** na przykład na hostingu współdzielonym: rozpakuj archiwum
na swoim komputerze, prześlij folder `zirpi` do folderu `apps` w Nextcloud, a
potem włącz Zirpi w sekcji **Aplikacje**.

</details>

<details>
<summary>Docker, All-in-One i snap</summary>

Sklep z aplikacjami działa tam tak samo. W wierszu poleceń:

| Twój Nextcloud | Polecenie |
|---|---|
| Obraz Docker | `docker exec -it --user www-data nextcloud php occ app:install zirpi` |
| All-in-One | `sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ app:install zirpi` |
| snap | `sudo nextcloud.occ app:install zirpi` |

W pierwszym wierszu `nextcloud` to nazwa Twojego kontenera; pokazuje ją
`docker ps`. W obrazie Docker ręcznie rozpakowane archiwum trafia do `custom_apps`, a nie do
`apps`.

</details>

### Aktualizacja i usuwanie

- **Aktualizacja:** w sekcji **Aplikacje**, jak każda inna, albo poleceniem
  `occ app:update zirpi`. Instalacja była ręczna? Usuń folder `apps/zirpi`,
  rozpakuj nowe archiwum jak wyżej i uruchom `occ upgrade`.
- **Usuwanie:** w sekcji **Aplikacje** albo poleceniem `occ app:remove zirpi`.
  Faktury pozostają bez zmian.

`occ` oznacza tu dłuższą formę, na przykład `sudo -E -u www-data php occ`.

## Otwieranie faktury

Zirpi nie ma ikony w menu aplikacji. Wszystko odbywa się w sekcji **Pliki**.

- **Faktura XML** (KSeF, Peppol, XRechnung, FatturaPA, ebInterface, Facturae):
  kliknij ją, a otworzy się w czytelnej postaci. Z faktur KSeF odczytywana jest
  struktura FA(3).
- **PDF z fakturą w środku** (Factur-X, ZUGFeRD 2): kliknięcie nadal otwiera PDF.
  Aby odczytać fakturę, otwórz menu pliku (trzy kropki) i wybierz
  **Pokaż e-fakturę**.
- **Link publiczny:** osoba bez konta, na przykład z biura rachunkowego, może
  odczytać fakturę, jeśli link pozwala na pobieranie.

## Czytanie faktury

![Faktura w Zirpi: kwota do zapłaty na ciemnej karcie po prawej, sprzedawca i nabywca obok siebie, pozycje poniżej](screenshots/invoice-light.png)

- **Karta po prawej** pokazuje kwotę do zapłaty i termin płatności. Kliknięcie
  pokazuje, jak kwota została obliczona. Kolorowa kreska mówi, jak wygląda
  sytuacja: czerwona to płatność po terminie, zielona to nota uznaniowa.
- **Sprzedawca i nabywca** rozwijają się po kliknięciu, z adresem i
  identyfikatorami.
- **Zakładki** prowadzą do pozycji, sum i płatności, dalszych informacji i
  załączników.
- **Porównaj z PDF** pokazuje na dużym ekranie PDF obok faktury. Czy oba mówią to
  samo, trzeba sprawdzić samodzielnie.
- **Drukuj** daje przejrzysty wydruk A4. **Prześwietlenie** dodaje do każdego pola
  jego numer z normy europejskiej, co pomaga w rozmowie o konkretnym polu.

## Płacenie

Kliknij **Wypełnij przelew** pod fakturą. Odbiorca, IBAN, BIC, kwota i tytuł
przelewu pojawią się obok, każde w osobnym wierszu. Kliknięcie kopiuje wartość,
wystarczy wkleić ją w aplikacji bankowej.

Dla prostego przelewu w euro Zirpi pokazuje też GiroCode, kod QR, który aplikacje
bankowe odczytują przede wszystkim w Niemczech i Austrii.

**Przed zapłatą zawsze porównaj odbiorcę, IBAN i kwotę z fakturą.** Zirpi pokazuje
to, co jest w fakturze, i nie wie, czy faktura jest prawdziwa.

## Faktury w arkuszu kalkulacyjnym

- **Jedna faktura:** kliknij **Eksportuj CSV** pod otwartą fakturą.
- **Kilka faktur:** zaznacz co najmniej trzy w sekcji **Pliki** i wybierz
  **Eksportuj dane faktury (CSV)** nad listą. Każda faktura to jeden wiersz.

Plik otwiera się w Excelu lub LibreOffice. Nie zastępuje oryginału, dlatego
zachowaj oryginalną fakturę.

## Gdy coś nie działa

**Nie ma opcji „Pokaż e-fakturę” albo kliknięcie pliku XML otwiera edytor
tekstu?**

- Plik nie zawiera e-faktury. Wiele faktur PDF to zwykły PDF bez danych.
- Format nie jest obsługiwany albo plik jest uszkodzony lub zaszyfrowany.
- Plik jest za duży: ponad 20 MB dla XML, ponad 50 MB dla PDF.
- Plik udostępniono bez prawa do pobierania.
- Sprawdzanie jeszcze trwa. Odczekaj minutę i odśwież stronę.
- Nie otwiera się żadna faktura? Być może aplikacja Viewer jest wyłączona.

Faktura wyświetla się źle? Napisz o tym w
[zgłoszeniach](https://github.com/Razluhk/zirpi/issues), najlepiej po angielsku.
**Nigdy nie dołączaj prawdziwej faktury.**

## Warto wiedzieć

- Zirpi tylko czyta. Nie zmienia plików, nie zapisuje treści faktur i niczego nie
  wysyła do usług zewnętrznych.
- Nie sprawdza zgodności faktury z przepisami ani jej podpisu.
- Nie jest archiwum ani doradztwem podatkowym lub prawnym.
