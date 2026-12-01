# DuelLab

Aplikacja webowa dla graczy Counter-Strike 2. Użytkownik wgrywa demo meczu (`.dem`), aplikacja znajduje przegrane
pojedynki, diagnozuje ich przyczynę i generuje scenariusze treningowe eksportowane jako plik konfiguracyjny CS2 (`.cfg`).

Projekt semestralny z przedmiotu „Wstęp do aplikacji internetowych” (Politechnika Krakowska), rozwijany laboratorium
po laboratorium, bez frameworków PHP i CSS.

## Stan projektu

Po etapie M2 (konta) działają rejestracja, logowanie i wylogowanie na danych z bazy, sesja (regenerowane id, ciasteczko
`HttpOnly`, `SameSite=Lax`), role USER i ADMIN, CSRF na każdym POST i tłumaczenia PL/EN. Każda trasa ma poziom dostępu
(akapit „Dostęp” pod tabelą tras), a nagłówek pokazuje zalogowane konto (nazwa i rola z bazy). Strony z demami, hotspotami,
treningami i panelem admina nadal renderują **dane przykładowe** zdefiniowane w kontrolerach: ich tabele powstaną w kolejnych etapach.
Lista „Moje dema” i strona dema czytają dema zalogowanego użytkownika z tabeli `demos` (id cudzego dema → 404). Lista jest posortowana od najnowszego uploadu. Statystyki, kolumny „wynik” i „przegrane pojedynki”, filtr `?outcome=` i lista pojedynków na stronie dema to nadal dane przykładowe do M4 (zależą od tabeli `duels`). Baza ma schemat (`users`, `maps`, `demos`) i dane demo.

Upload dema: formularz na `/demos` wysyła `POST /demos`. Serwer sprawdza rozszerzenie `.dem`, rozmiar (do 300 MB), typ przez `finfo` i nagłówek `PBDEMS2`, zapisuje plik pod losową nazwą w `storage/demos/` (poza `public/`, katalog jest w `.gitignore`) i dodaje rekord `pending` (w bazie tylko ścieżka względna). Maksymalnie 3 dema naraz w kolejce (`pending` + `processing`) na użytkownika. Sukces to przekierowanie na `/demos?uploaded=1`, błąd to 422 z komunikatem, ciało większe niż `post_max_size` to 413. Limity: nginx 320 MB, PHP 310 MB (`docker/php/duellab.ini`), kod 300 MB; po zmianie trzeba przebudować obrazy (`docker compose up --build -d`).

**Motyw jasny i ciemny:** przycisk w nagłówku przełącza `data-theme` na `<html>`, a wybór zapisuje się w `localStorage`
(klucz `theme`). Bez zapisanego wyboru obowiązuje ustawienie systemu (`prefers-color-scheme`). Powrót do ustawienia
systemowego: w konsoli `localStorage.removeItem('theme'); location.reload();`. Pozostałe formularze (panel admina, usuwanie dema) wysyłają żądania
do tras, które jeszcze nie istnieją, więc kończą się odpowiedzią 404. Każdy POST bez poprawnego tokenu CSRF (ukryte pole `_csrf`) dostaje 403.

**Język (PL/EN):** teksty pochodzą z katalogów `lang/pl.php` i `lang/en.php`. Przyciski PL/EN w nagłówku zmieniają język
(zalogowanemu zapisują go w koncie, więc wraca po ponownym logowaniu). Bez wyboru język wybiera przeglądarka (`Accept-Language`):
polski → PL, każdy inny albo brak nagłówka → EN. Przetłumaczone są wszystkie strony, łącznie z liczbą mnogą, datami i ułamkami
(rozszerzenie PHP `intl`, składnia ICU MessageFormat). Nazwy z gry (callouty, bronie, mapy) zostają po angielsku. Test: `curl -H 'Accept-Language: pl' http://localhost:8080/login`. Rozszerzenie `intl` wchodzi do obrazu PHP, więc po
zmianie `docker/php/Dockerfile` trzeba przebudować obraz: `docker compose up --build -d php`.

## Funkcje

| Trasa              | Kontroler i akcja              | Co pokazuje                                    |
|--------------------|--------------------------------|------------------------------------------------|
| `/`                | `SecurityController::home`     | przekierowanie: zalogowany → `/demos`, gość → `/login` |
| `/login`           | `SecurityController::login`    | formularz logowania; `?registered=1` pokazuje komunikat po rejestracji |
| `/register`        | `SecurityController::register` | formularz rejestracji                          |
| `POST /register`   | `SecurityController::createAccount` | nowe konto z rolą USER → 303 na `/login?registered=1`; błędne pola → 422 z komunikatem przy polu; zajęty e-mail kończy się tak samo jak sukces (nie zdradza, kto ma konto) |
| `POST /login`      | `SecurityController::authenticate` | logowanie: sukces → 303 na `/demos`, złe dane → 422 z jednym ogólnym komunikatem |
| `POST /logout`     | `SecurityController::logout`   | wylogowanie: niszczy sesję i ciasteczko, 303 na `/login` |
| `POST /locale`     | `LocaleController::change`     | przełącznik PL/EN: język do sesji (zalogowanemu też do konta), 303 z powrotem na stronę; inny język niż `pl`/`en` → 400 |
| `/demos`           | `DemoController::index`        | moje dema z bazy (tylko własne), tabela z filtrem `?map=`; statystyki i `?outcome=` na razie przykładowe |
| `/demos/{id}`      | `DemoController::show`         | szczegóły gotowego dema; cudze, nieistniejące lub niegotowe id → 404 |
| `/hotspots`        | `HotspotController::index`     | miejsca na mapie, w których gracz przegrywa    |
| `/training`        | `TrainingController::index`    | zestawy treningowe                             |
| `/admin`           | `AdminController::index`       | panel administratora                           |
| `POST /api/demos` | `Api\DemoUploadController::create` | upload dla JS (`fetch`): 202 `{id, status}` albo 422 z kodem błędu; gość → 401 JSON |
| `GET /api/demos/{id}/status` | `Api\DemoStatusController::show` | JSON ze statusem i postępem własnego dema; gość → 401 JSON, cudze lub nieistniejące id → 404 JSON |
| każda inna         | `DefaultController::error`     | strona 404                                     |

Dostęp: `/login` i `/register` (GET i POST) tylko dla gościa (zalogowany → 303 na `/demos`); `/demos`, `/demos/{id}`, `/hotspots`,
`/training` dla zalogowanego (gość → 303 na `/login`); `/admin` tylko dla ADMIN (USER → 403, gość → 303 na `/login`);
`/`, `POST /logout` i `POST /locale` dla każdego. Sprawdza to `AccessGuard` przed kontrolerem, więc ukryty link to nie jedyna ochrona.

Ścieżki `/api/*` odpowiadają JSON-em, także błędami: `{"data": {...}}` albo `{"error": {"code": "not_found", "status": 404}}` (401 zamiast przekierowania, 403, 404, 400, 413, 503).
POST pod `/api/*` przyjmuje token CSRF w nagłówku `X-CSRF-Token` (formularze dalej w polu `_csrf`).
Na `/demos` skrypty z `public/js/` (`api.js` to jedyne miejsce z `fetch`) wysyłają demo bez przeładowania (`POST /api/demos`) i co 3 s odpytują o status, aż będzie `ready` albo `failed`; bez JS działa zwykły formularz.
Przykład: `curl -i -b jar http://localhost:8080/api/demos/1/status`.

`{id}` dopasowuje tylko cyfry, więc np. `/demos/abc` nie pasuje do żadnej trasy i zwraca 404.
Parametr query podany jako tablica (np. `/demos?map[]=x`) kończy się stroną 400. Każdy błąd (400, 401, 403, 404, 413, 503) to wyjątek `HttpException`, który `public/index.php`
łapie w jednym miejscu i renderuje przez `DefaultController::error`; pod `/api/*` odpowiada JSON-em przez `JsonResponse`.

Filtr na `/demos` to zwykły formularz GET: `map` przyjmuje `all` albo mapę z dem zalogowanego użytkownika, `outcome` przyjmuje
`all`, `win` lub `loss` (do M4 bez efektu: tabela `demos` nie ma jeszcze wyniku meczu). Każda inna wartość wraca do `all`. Dema bez wyniku
nie są ani wygraną, ani przegraną.

## Tech stack

| Warstwa         | Technologie                                          |
|-----------------|------------------------------------------------------|
| Backend         | PHP 8.3 (PHP-FPM), własny router i kontrolery         |
| Frontend        | HTML, czysty CSS                                     |
| Serwer HTTP     | nginx                                                |
| Baza danych     | PostgreSQL 17 (PDO, zapytania przygotowane; dziś tabele `users` i `maps`) |
| Narzędzia       | Composer (autoloading PSR-4), PHPUnit 12, Mailpit, pgAdmin |
| Konteneryzacja  | Docker, Docker Compose                               |

## Szybki start

1. Utwórz plik `.env` (nie jest commitowany) z przykładowej konfiguracji:

   ```bash
   cp .env.example .env
   ```

   Wartości z przykładu wystarczą do pracy lokalnej. Zmienne:

   | Zmienna                    | Wymagana | Domyślnie  |
   |----------------------------|----------|------------|
   | `POSTGRES_DB`              | tak      | —          |
   | `POSTGRES_USER`            | tak      | —          |
   | `POSTGRES_PASSWORD`        | tak      | —          |
   | `PGADMIN_DEFAULT_EMAIL`    | tak      | —          |
   | `PGADMIN_DEFAULT_PASSWORD` | tak      | —          |
   | `APP_PORT`                 | nie      | `8080`     |
   | `POSTGRES_PORT`            | nie      | `5433`     |
   | `MAILPIT_PORT`             | nie      | `8025`     |
   | `PGADMIN_PORT`             | nie      | `5050`     |
   | `SESSION_SECURE`           | nie      | `0`        |
   | `APP_ENV`                  | nie      | `dev`      |

   `SESSION_SECURE=1` dodaje do ciasteczka sesji flagę `Secure` (tylko HTTPS); w produkcji wymagane, lokalnie `0`.
   `APP_ENV` to `dev` albo `prod` (inna wartość zatrzymuje start): tylko `dev` ładuje konta demo.

2. Uruchom kontenery:

   ```bash
   docker compose up --build -d
   ```

   Przy pierwszym starcie kontener `php` sam wykona `composer install`, jeśli brakuje katalogu `vendor/`.
   Kontener `php` startuje dopiero, gdy baza przejdzie healthcheck (`pg_isready`). Dostaje z `.env` tylko dane bazy
   (`POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` jako `DB_NAME`, `DB_USER`, `DB_PASSWORD`), `SESSION_SECURE` i `APP_ENV`. Gdy baza nie działa,
   każda strona zwraca 503, a przyczyna trafia do `docker compose logs php`.
   Compose buduje etap `dev` z `docker/php/Dockerfile` (błędy na stronie, PHPUnit). Obraz produkcyjny:
   `docker build -f docker/php/Dockerfile --target prod -t duellab-php-prod .` (`display_errors` wyłączone, błędy w logach, bez dev-zależności).

| Usługa      | Adres                     |
|-------------|---------------------------|
| Aplikacja   | http://localhost:8080     |
| Mailpit     | http://localhost:8025     |
| pgAdmin     | http://localhost:5050     |
| PostgreSQL  | `localhost:5433`          |

Dane bazy leżą w nazwanym wolumenie `pg-data`, więc przeżywają `docker compose down` i ponowne `up`. Schemat tworzą migracje
`database/migrations/NNN_*.sql` (trzy cyfry, kolejność nazw). Runner `bin/migrate.php` zapisuje wykonane pliki w tabeli
`schema_migrations` i przy każdym starcie kontenera `php` robi tylko brakujące, więc nowa migracja działa na bazie z danymi,
bez `down -v`. Każdy plik idzie w osobnej transakcji razem z wpisem w `schema_migrations`; błąd cofa cały plik i zatrzymuje start.
Ręcznie: `docker compose exec -T php php bin/migrate.php`.

Mapy `de_ancient`, `de_anubis`, `de_dust2`, `de_inferno`, `de_mirage` i `de_nuke` z kalibracją radaru to zwykła migracja
(`003_seed_maps.sql`), więc są wszędzie. Dwa konta demo (`database/seeds/demo_accounts.sql`) runner ładuje tylko przy
`APP_ENV=dev`; na produkcji ich nie ma. Pierwszego ADMIN-a na serwerze tworzysz ręcznie: zarejestruj konto przez `/register`,
potem `UPDATE users SET role = 'ADMIN' WHERE LOWER(email) = LOWER('<e-mail>');` w `psql`. Konta demo na dev:

| E-mail                 | Hasło      | Rola  |
|------------------------|------------|-------|
| `nightowl@example.com` | `demo1234` | USER  |
| `admin@example.com`    | `demo1234` | ADMIN |

Hasło jest publiczne, więc służy tylko do demo. W bazie leży wyłącznie jego hash.

## Przydatne polecenia

```bash
docker compose ps                                   # stan kontenerów
docker compose logs -f php server                   # logi
docker compose exec -T php php -l src/Routing.php   # sprawdzenie składni pliku PHP
docker compose exec -T php composer dump-autoload   # po zmianie autoloadingu
curl -i http://localhost:8080/demos/1               # sprawdzenie trasy i kodu odpowiedzi
```

## Testy

Testy jednostkowe (PHPUnit 12) leżą w `tests/Unit/`, a konfiguracja w `phpunit.xml`. Uruchamia się je w kontenerze `php`:

```bash
docker compose exec -T php vendor/bin/phpunit
```

Test kończy się porażką także wtedy, gdy kod wywoła warning, notice albo deprecation PHP.

## Zasady developmentu

- Nazwy techniczne w kodzie po angielsku; tekst interfejsu tylko przez `$t('klucz')`, nowy klucz w obu plikach `lang/`.
- Każda wartość dynamiczna w szablonie przechodzi przez `$e(...)` (`htmlspecialchars`).
- Sekrety tylko w `.env`, którego nie commitujemy.
- Jeden commit = jedna logiczna zmiana, np. `feat(css): add hover and focus-visible states`.
- Praca bezpośrednio na `main`; każdy commit zaczyna się od typu i zakresu (`feat`, `fix`, `chore`, `docs`, ...).

Pełne konwencje i zasady dla agentów AI: [AGENTS.md](AGENTS.md).

## Struktura projektu

```text
.
├── bin/                    # migrate.php: uruchamia migracje
├── database/
│   ├── migrations/         # NNN_*.sql: schemat i dane referencyjne (mapy)
│   └── seeds/              # demo_accounts.sql: konta i kilka dem (ready/failed), tylko APP_ENV=dev
├── docker/
│   ├── db/                 # obraz PostgreSQL
│   ├── nginx/              # obraz i konfiguracja nginx
│   └── php/                # obraz PHP-FPM, entrypoint (composer install)
├── docs/                   # opis produktu, architektura, roadmapa, kryteria oceny
├── lang/                   # katalogi tłumaczeń pl.php i en.php (te same klucze)
├── public/                 # document root nginx
│   ├── css/                # variables → base → layout → components → demos → states → responsive
│   ├── js/                 # moduły przeglądarki (theme.js)
│   ├── index.php           # front controller, rejestracja tras
│   └── views/              # szablony stron + partials/ (header, footer, upload-form, csrf-field)
├── src/
│   ├── controllers/        # App\Controller\*: AppController i kontrolery obszarów (Security: logowanie, rejestracja, wylogowanie; Locale: przełącznik PL/EN)
│   ├── I18n/               # Locale (wybór języka), Translator (klucz → tekst)
│   ├── Http/               # Query (odczyt $_GET i $_POST), Session, Csrf, CurrentUser (zalogowany z sesji), Access i AccessGuard (poziomy dostępu tras), wyjątki HTTP (400/403/404/503), Redirect (303)
│   ├── Database/           # DatabaseConfig (zmienne DB_*), ConnectionFactory (PDO), MigrationPlan i MigrationRunner (migracje)
│   ├── Model/              # User, Role: obiekty danych bez SQL
│   ├── Repository/         # UserRepository (interfejs), PdoUserRepository: jedyne miejsce z SQL
│   ├── Service/            # AuthService (logowanie, reguły rejestracji), AccountService (język konta)
│   ├── View/               # View: renderuje szablon z $e, $t, $lang i tokenem CSRF
│   └── Routing.php         # router GET/POST z parametrami {param}, poziom dostępu każdej trasy, kontrolery z klasy albo fabryki
├── tests/Unit/             # testy PHPUnit (router, Query, Session, Csrf, CurrentUser, AccessGuard, wyjątki HTTP, Redirect, DatabaseConfig, MigrationPlan, Environment, AuthService, AccountService, Locale, Translator)
├── composer.json           # autoloading PSR-4, PHPUnit jako zależność dev
├── docker-compose.yaml     # usługi server, php, db, mailpit, pgadmin-wdpai
├── phpunit.xml             # konfiguracja testów
└── README.md
```

## Autorzy

- Kamil Klimas
