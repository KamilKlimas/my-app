# DuelLab

Aplikacja webowa dla graczy Counter-Strike 2. Użytkownik wgrywa demo meczu (`.dem`), aplikacja znajduje przegrane
pojedynki, diagnozuje ich przyczynę i generuje scenariusze treningowe eksportowane jako plik konfiguracyjny CS2 (`.cfg`).

Projekt semestralny z przedmiotu „Wstęp do aplikacji internetowych” (Politechnika Krakowska), rozwijany laboratorium
po laboratorium, bez frameworków PHP i CSS.

## Stan projektu

Po etapie M3 (upload i worker) oraz M2 (konta) działają rejestracja, logowanie i wylogowanie na danych z bazy, sesja (regenerowane id, ciasteczko
`HttpOnly`, `SameSite=Lax`), role USER i ADMIN, CSRF na każdym POST i tłumaczenia PL/EN. Każda trasa ma poziom dostępu
(akapit „Dostęp” pod tabelą tras), a nagłówek pokazuje zalogowane konto (nazwa i rola z bazy). Strony z
treningami i panelem admina nadal renderują **dane przykładowe** zdefiniowane w kontrolerach: ich tabele powstaną w kolejnych etapach.
Strona hotspotów liczy miejsca śmierci z widoku `v_death_hotspots` dla map zalogowanego użytkownika (filtry: mapa, okres, problem, strona). Radar na `<canvas>` (`public/js/radar.js`, dane z API radaru niżej) rysuje na stronie dema wybrany pojedynek (Ty, linia celowania, przeciwnik, linia wzroku, miejsce śmierci, inne śmierci rundy), a na Hotspots koła o polu proporcjonalnym do liczby śmierci w kolorze głównego problemu; de_nuke ma przełącznik poziomów. Bez JavaScriptu zostają listy i tabela.
Lista „Moje dema” i strona dema czytają dema zalogowanego użytkownika z tabeli `demos` (id cudzego dema → 404). Lista jest posortowana od najnowszego uploadu. Statystyki (ze wszystkich gotowych dem, niezależnie od filtrów), kolumny „wynik” i „przegrane pojedynki” oraz filtr `?outcome=` liczą się z danych śledzonego gracza (`demo_players`, `duels`). Baza ma tabele `users`, `maps`, `demos`, `demo_players`, `diagnosis_types`, `duels`, `duel_diagnoses` i `skipped_duels`, widoki `v_tracked_players`, `v_tracked_duels` i `v_death_hotspots` oraz dane demo (sekcja o migracjach niżej).

Wgrane demo przechodzi `pending → processing → ready | failed`. Osobny kontener `worker` (Python, `demoparser2`) co 3 s bierze z bazy najstarsze demo `pending`
(w transakcji z `FOR UPDATE SKIP LOCKED`, więc dwa workery nigdy nie wezmą tego samego), czyta nagłówek pliku (mapę), potem całe demo: graczy, przegrane pojedynki wszystkich graczy i ich diagnozy, i zapisuje to w jednej transakcji razem ze statusem `ready`.
Błąd to kod: `invalid_header` (to nie jest demo), `parse_error` (plik uszkodzony lub obcięty) albo `unknown_map` (mapy nie ma w tabeli `maps`). Pojedynki pokazują `/demos`, strona dema i `/hotspots`. Status widać na `/demos` i odświeża się sam, bez przeładowania strony.

Aplikacja do oddania działa lokalnie w Dockerze: `docker compose up --build -d`, potem http://localhost:8080 (prowadzący akceptuje uruchomienie na localhost, więc nie ma publicznego adresu).
Opcjonalnie: stos produkcyjny (Caddy z HTTPS → nginx → PHP → PostgreSQL + worker) z `compose.production.yaml` opisuje [docs/deployment.md](docs/deployment.md); sprawdzony lokalnie z `DOMAIN=localhost`.

Upload dema: formularz na `/demos` wysyła `POST /api/demos` przez `fetch` (a bez JS zwykły `POST /demos`). Serwer sprawdza rozszerzenie `.dem`, rozmiar (do 300 MB), typ przez `finfo` i nagłówek `PBDEMS2`, zapisuje plik pod losową nazwą w `storage/demos/` (poza `public/`, katalog jest w `.gitignore`) i dodaje rekord `pending` (w bazie tylko ścieżka względna). Maksymalnie 3 dema naraz w kolejce (`pending` + `processing`) na użytkownika. Przez `fetch` sukces to 202 i nowy wiersz w tabeli bez przeładowania; bez JS to 303 na `/demos?uploaded=1`. Błąd to 422 z kodem i komunikatem, ciało większe niż `post_max_size` to 413. Limity: nginx 320 MB, PHP 310 MB (`docker/php/duellab.ini`), kod 300 MB; po zmianie trzeba przebudować obrazy (`docker compose up --build -d`).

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
| `POST /register`   | `SecurityController::createAccount` | nowe konto z rolą USER (Steam ID opcjonalne) → 303 na `/login?registered=1`; błędne pola → 422 z komunikatem przy polu; zajęty e-mail kończy się tak samo jak sukces (nie zdradza, kto ma konto) |
| `POST /login`      | `SecurityController::authenticate` | logowanie: sukces → 303 na `/demos`, złe dane → 422 z jednym ogólnym komunikatem |
| `POST /logout`     | `SecurityController::logout`   | wylogowanie: niszczy sesję i ciasteczko, 303 na `/login` |
| `/account`         | `AccountController::show`      | ustawienia konta: zapisane Steam ID; `?saved=1` pokazuje komunikat po zapisie |
| `POST /account/steam` | `AccountController::changeSteamId` | zapis Steam ID (SteamID64 albo link `/profiles/<id>`, puste pole usuwa): sukces → 303 na `/account?saved=1`, zły numer → 422 z komunikatem przy polu |
| `POST /locale`     | `LocaleController::change`     | przełącznik PL/EN: język do sesji (zalogowanemu też do konta), 303 z powrotem na stronę; inny język niż `pl`/`en` → 400 |
| `/demos`           | `DemoController::index`        | moje dema z bazy (tylko własne), statystyki, tabela z filtrami `?map=` i `?outcome=` |
| `POST /demos`      | `DemoController::upload`       | upload formularzem (bez JS): sukces → 303 na `/demos?uploaded=1`, błąd walidacji → 422 z komunikatem, ciało większe niż `post_max_size` → 413 |
| `/demos/{id}`      | `DemoController::show`         | przegrane pojedynki śledzonego gracza z diagnozą i progiem, rundy, wynik, czas meczu, „powtarza się N×”; `?duel=<id>` wybiera pojedynek (nie cyfry → 400, cudzy → 404); cudze, nieistniejące lub niegotowe id → 404 |
| `POST /demos/{id}/player` | `DemoController::choosePlayer` | „Którym graczem jesteś?” dla jednego dema (gdy Steam ID z konta nie pasuje albo go brak): sukces → 303 na `/demos/{id}`, zły Steam ID → 400, gracz spoza dema albo cudze demo → 404 |
| `/hotspots`        | `HotspotController::index`     | miejsca na mapie, w których gracz przegrywa (`?map=&days=7\|30\|90\|all&issue=<kod>&side=both\|ct\|t`; nieznana wartość → domyślna, tablica → 400) |
| `/training`        | `TrainingController::index`    | zestawy treningowe                             |
| `/admin`           | `AdminController::index`       | panel administratora                           |
| `POST /api/demos` | `Api\DemoUploadController::create` | upload dla JS (`fetch`): 202 `{id, status}` albo 422 z kodem błędu; gość → 401 JSON |
| `GET /api/demos/{id}/status` | `Api\DemoStatusController::show` | JSON ze statusem i postępem własnego dema; gość → 401 JSON, cudze lub nieistniejące id → 404 JSON |
| `GET /api/duels/{id}` | `Api\DuelController::show` | dane radaru jednego pojedynku (kształt niżej); gość → 401, cudzy, nieistniejący albo nie śledzonego gracza → 404 JSON |
| `GET /api/hotspots` | `Api\HotspotController::index` | dane radaru Hotspots z tymi samymi filtrami co `/hotspots` (kształt niżej); tablica w query → 400 JSON |
| każda inna         | `DefaultController::error`     | strona 404                                     |

Dostęp: `/login` i `/register` (GET i POST) tylko dla gościa (zalogowany → 303 na `/demos`); `/demos`, `/demos/{id}`, `/hotspots`,
`/training`, `POST /demos`, `POST /demos/{id}/player`, `/api/demos…`, `/api/duels/{id}` i `/api/hotspots` dla zalogowanego (gość: strona → 303 na `/login`, `/api` → 401 JSON); `/admin` tylko dla ADMIN (USER → 403, gość → 303 na `/login`);
`/`, `POST /logout` i `POST /locale` dla każdego. Sprawdza to `AccessGuard` przed kontrolerem, więc ukryty link to nie jedyna ochrona.

Ścieżki `/api/*` odpowiadają JSON-em, także błędami: `{"data": {...}}` albo `{"error": {"code": "not_found", "status": 404}}` (401 zamiast przekierowania, 403, 404, 400, 413, 503).
POST pod `/api/*` przyjmuje token CSRF w nagłówku `X-CSRF-Token` (formularze dalej w polu `_csrf`).
Na `/demos` skrypty z `public/js/` (`api.js` to jedyne miejsce z `fetch`) wysyłają demo bez przeładowania (`POST /api/demos`) i co 3 s odpytują o status, aż będzie `ready` albo `failed`; bez JS działa zwykły formularz.
Przykład: `curl -i -b jar http://localhost:8080/api/demos/1/status`.

**API radaru** (dla rysowania na `<canvas>`). Współrzędne to ułamki 0–1 obrazu radaru (`x` od lewej, `y` od góry, z `RadarProjection`), nigdy jednostki świata.
`level`: 0 = poziom domyślny, 1 = dolny (de_nuke, gdy `lowerImage` nie jest `null`; reguła w funkcji SQL `map_level()`). Ścieżki obrazów są od korzenia strony.

```json
GET /api/duels/{id}
{"data": {
  "map": {"name": "de_nuke", "image": "/images/radars/de_nuke.webp", "lowerImage": "/images/radars/de_nuke_lower.webp"},
  "trainable": true,
  "you":    {"x": 0.56, "y": 0.50, "level": 0, "yaw": 170},
  "death":  {"x": 0.57, "y": 0.50, "level": 0},
  "killer": {"x": 0.52, "y": 0.53, "level": 0},
  "otherDeaths": [{"side": "CT", "x": 0.55, "y": 0.56, "level": 0}]
}}
```

- `you`: gracz w chwili pierwszego kontaktu (tam też stoi `killer`), `yaw` w stopniach jak w grze: 0 = w prawo (+x), 90 = w górę radaru (+y), przeciwnie do wskazówek zegara, zakres −180…180.
  Bez kontaktu (zabójca niewidoczny, `trainable: false`) `you` to miejsce śmierci, a `yaw` to `null`.
- `death`: miejsce śmierci (ten sam punkt co w Hotspots); `otherDeaths`: pozostałe zapisane przegrane pojedynki tej rundy, wszystkich graczy (bez teamkilli, samobójstw, śmierci od bomby i pojedynków pominiętych w `skipped_duels`), `side` ofiary `CT` albo `T`.

```json
GET /api/hotspots?map=de_inferno&days=7|30|90|all&issue=<kod>|all&side=both|ct|t
{"data": {
  "map": {"name": "de_inferno", "image": "/images/radars/de_inferno.webp", "lowerImage": null},
  "filter": {"map": "de_inferno", "days": "all", "issue": "all", "side": "both"},
  "totalDeaths": 7,
  "spots": [{"x": 0.80, "y": 0.69, "level": 0, "deaths": 4, "mainIssue": "crossfire"}]
}}
```

- `filter`: wartości faktycznie użyte (nieznana wartość wraca do domyślnej, jak na stronie); `map: null` i `filter.map: ""`, gdy użytkownik nie ma żadnej mapy.
- `spots`: wszystkie miejsca (tabela na stronie pokazuje 10), najwięcej śmierci pierwsze, środek komórki 256 jednostek; `mainIssue`: kod najczęstszej głównej diagnozy albo `null`.
  `totalDeaths` i liczby są te same co na `/hotspots`, bo strona i API wołają to samo zapytanie.

`{id}` dopasowuje tylko cyfry, więc np. `/demos/abc` nie pasuje do żadnej trasy i zwraca 404.
Parametr query podany jako tablica (np. `/demos?map[]=x`) kończy się stroną 400. Każdy błąd (400, 401, 403, 404, 413, 503) to wyjątek `HttpException`, który `public/index.php`
łapie w jednym miejscu i renderuje przez `DefaultController::error`; pod `/api/*` odpowiada JSON-em przez `JsonResponse`.

Filtr na `/demos` to zwykły formularz GET: `map` przyjmuje `all` albo mapę z dem zalogowanego użytkownika, `outcome` przyjmuje
`all`, `win` lub `loss` (wynik drużyny śledzonego gracza). Każda inna wartość wraca do `all`. Remis i dema bez śledzonego gracza
nie są ani wygraną, ani przegraną, więc widać je tylko przy `all`.

## Tech stack

| Warstwa         | Technologie                                          |
|-----------------|------------------------------------------------------|
| Backend         | PHP 8.3 (PHP-FPM), własny router i kontrolery         |
| Frontend        | HTML, czysty CSS                                     |
| Serwer HTTP     | nginx                                                |
| Baza danych     | PostgreSQL 17 (PDO, zapytania przygotowane; osiem tabel i trzy widoki) |
| Worker          | Python 3.13, `demoparser2`, `psycopg` 3 (katalog `worker/`)  |
| Produkcja       | Caddy (HTTPS) przed nginx, `compose.production.yaml`  |
| Narzędzia       | Composer (autoloading PSR-4), PHPUnit 12, pytest (worker), Mailpit, pgAdmin |
| Konteneryzacja  | Docker, Docker Compose                               |

## Szybki start

1. Utwórz plik `.env` (nie jest commitowany) z przykładowej konfiguracji:

   ```bash
   cp .env.example .env
   ```

   Na Linuksie nadaj użytkownikowi PHP prawo zapisu do `storage/`: `sudo chown 82:82 storage` (Docker Desktop na Windows i macOS nie wymaga nic).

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
   | `DOMAIN`                   | tylko `compose.production.yaml` | — (`.env.example` ma `localhost`) |

   `SESSION_SECURE=1` dodaje do ciasteczka sesji flagę `Secure` (tylko HTTPS); w produkcji wymagane, lokalnie `0`.
   `APP_ENV` to `dev` albo `prod` (inna wartość zatrzymuje start): tylko `dev` ładuje konta demo.

2. Uruchom kontenery:

   ```bash
   docker compose up --build -d
   ```

   Pierwsze budowanie trwa dłużej (obraz workera ma około 890 MB: `demoparser2` ciągnie pandas, polars i pyarrow).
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
(`003_seed_maps.sql`), więc są wszędzie. Obrazy radarów (`public/images/radars/`, siedem plików WebP 1024×1024, w tym dolny poziom de_nuke)
to radary z plików gry CS2 (`panorama/images/overheadmaps/<mapa>_radar_psd` w `pak01_dir.vpk`), użyte tylko na potrzeby tego projektu na studia;
migracja `013_set_radar_images.sql` wpisuje ich ścieżki do `maps`. Dwa konta demo (`database/seeds/demo_accounts.sql`) runner ładuje tylko przy
`APP_ENV=dev`; na produkcji ich nie ma. Pierwszego ADMIN-a na serwerze tworzysz ręcznie: zarejestruj konto przez `/register`,
potem `UPDATE users SET role = 'ADMIN' WHERE LOWER(email) = LOWER('<e-mail>');` w `psql`. Konta demo na dev:

| E-mail                 | Hasło      | Rola  | Steam ID (zmyślone)  |
|------------------------|------------|-------|----------------------|
| `nightowl@example.com` | `demo1234` | USER  | `76561198000000101`  |
| `admin@example.com`    | `demo1234` | ADMIN | `76561198000000201`  |

Hasło jest publiczne, więc służy tylko do demo. W bazie leży wyłącznie jego hash.
Seed dodaje też graczy i około 20 przegranych pojedynków z diagnozami do gotowych dem (de_mirage i de_inferno nightowla, de_nuke admina),
żeby widoki `v_tracked_duels` i `v_death_hotspots` miały dane bez prawdziwego parsowania. Steam ID dostaje konto tylko przy tworzeniu,
więc wyczyszczone na `/account` zostaje puste także po restarcie `php` (z powrotem: wpisz je na `/account`).

Szybki sprawdzian po starcie: zaloguj się kontem demo na http://localhost:8080, wgraj plik `.dem` na `/demos`; wiersz pojawi się jako „W kolejce” i po chwili zmieni się na „Gotowe” z nazwą mapy.
Demo weź własne (z folderu `game/csgo/replays` w CS2) albo mecz z HLTV. Plik `tests/Unit/Fixture/valid.dem` przechodzi kontrole uploadu, ale kończy jako „Błąd” (`parse_error`), więc pokazuje ścieżkę porażki.
Wgrane pliki leżą w `storage/demos/` (poza `public/`, w `.gitignore`).

## Przydatne polecenia

```bash
docker compose ps                                   # stan kontenerów
docker compose logs -f php server                   # logi
docker compose logs -f worker                       # co worker robi: demo N: claimed / ready / failed (kod)
docker compose up -d --scale worker=2               # drugi worker (każde demo dostaje tylko jeden)
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT id, status, progress, error_code, map_id FROM demos ORDER BY id"'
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

Worker ma osobne testy (pytest, `worker/tests/`, bez bazy). Uruchamia je etap `test` obrazu workera:

```bash
docker build -q --target test -t duellab-worker-test worker && docker run --rm duellab-worker-test
```

## Wdrożenie

Serwer, pierwszy start, aktualizacja z kopią bazy, przywracanie i uprawnienia do uploadów: [docs/deployment.md](docs/deployment.md).
Produkcja używa osobnego pliku `compose.production.yaml` (`docker compose -f compose.production.yaml up -d --build`) z `APP_ENV=prod`,
więc kont demo tam nie ma; pierwszego ADMIN-a tworzysz ręcznie (opis wyżej i w pliku wdrożeniowym). Stan: pliki gotowe, żywego wdrożenia jeszcze nie było.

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
├── compose.production.yaml # stos produkcyjny: Caddy, nginx, PHP, worker, baza
├── database/
│   ├── migrations/         # NNN_*.sql: schemat i dane referencyjne (mapy)
│   └── seeds/              # demo_accounts.sql: konta ze Steam ID, kilka dem (ready/failed), gracze i pojedynki, tylko APP_ENV=dev
├── docker/
│   ├── caddy/              # Caddyfile: HTTPS i limit rozmiaru ciała (produkcja)
│   ├── db/                 # obraz PostgreSQL
│   ├── nginx/              # obraz i konfiguracja nginx
│   └── php/                # obraz PHP-FPM (cele dev i prod), entrypoint (migracje, composer install), duellab.ini
├── docs/                   # opis produktu, architektura, roadmapa, kryteria oceny, wdrożenie
├── lang/                   # katalogi tłumaczeń pl.php i en.php (te same klucze)
├── public/                 # document root nginx
│   ├── css/                # variables → base → layout → components → demos → radar → states → responsive
│   ├── js/                 # moduły przeglądarki: theme.js, api.js (jedyny fetch), demo-upload.js, demo-status.js, radar.js (radar na canvas)
│   ├── index.php           # front controller, rejestracja tras
│   └── views/              # szablony stron + partials/ (header, footer, upload-form, demo-row, csrf-field, radar, steam-id-banner)
├── src/
│   ├── controllers/        # App\Controller\*: AppController i kontrolery obszarów (Security: logowanie, rejestracja, wylogowanie; Locale: przełącznik PL/EN; Account: Steam ID; Demo: lista, szczegóły, upload, wybór gracza; Hotspot: hotspoty); Api/: kontrolery JSON (upload, status, radar pojedynku i hotspotów)
│   ├── I18n/               # Locale (wybór języka), Translator (klucz → tekst)
│   ├── Http/               # Query (odczyt $_GET i $_POST), Session, Csrf, CurrentUser (zalogowany z sesji), Access i AccessGuard (poziomy dostępu tras), wyjątki HTTP (400/401/403/404/413/503), ApiPath i JsonResponse (odpowiedzi JSON), UploadedFile i RequestSizeGuard (upload), Redirect (303), RadarMap (część mapy w danych radaru)
│   ├── Database/           # DatabaseConfig (zmienne DB_*), ConnectionFactory (PDO), MigrationPlan i MigrationRunner (migracje)
│   ├── Model/              # User, Role, Demo, DemoStatus, Duel, DemoPlayer, DuelStats, DuelRadar, Map, Hotspot i inne: obiekty danych i enumy bez SQL
│   ├── Repository/         # UserRepository, DemoRepository, DuelRepository, HotspotRepository, MapRepository, PatternRepository (interfejsy), ich implementacje Pdo*: jedyne miejsce z SQL
│   ├── Service/            # AuthService, AccountService, DemoService (dema użytkownika, status), DuelService (pojedynki, śledzony gracz, statystyki, radar), HotspotService, HotspotFilter, HotspotGrid, RadarProjection (hotspoty i rzut na radar), DemoUploadService (reguły uploadu), DemoStorage i LocalDemoStorage (pliki w storage/)
│   ├── View/               # View: renderuje szablon z $e, $t, $lang i tokenem CSRF
│   └── Routing.php         # router GET/POST z parametrami {param}, poziom dostępu każdej trasy, kontrolery z klasy albo fabryki
├── storage/                # wgrane dema (storage/demos/<hex>.dem), w .gitignore, poza public/
├── tests/Unit/             # testy PHPUnit (router, Query, Session, Csrf, CurrentUser, AccessGuard, wyjątki HTTP, Redirect, JSON API, upload, DatabaseConfig, MigrationPlan, Environment, AuthService, AccountService, DemoService, DuelService, DuelStats, Hotspot*, RadarProjection, DiagnosisCode, DemoUploadService, Locale, Translator)
├── worker/                 # worker Pythona: Dockerfile, duellab_worker/ (kolejka, nagłówek, pojedynki, diagnozy, zapis), tests/ (pytest)
├── composer.json           # autoloading PSR-4, PHPUnit jako zależność dev
├── docker-compose.yaml     # usługi server, php, db, worker, mailpit, pgadmin-wdpai
├── phpunit.xml             # konfiguracja testów
└── README.md
```

## Autorzy

- Kamil Klimas
