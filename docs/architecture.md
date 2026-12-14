# DuelLab: architecture

Status: target design, last updated 2026-12-15 (M4: real duels, hotspots and the radar; the app is submitted running locally in Docker, there is no live deploy). Parts not in the repository yet are marked *(planned)*.
This file records decisions and their reasons. Coding rules are in the `AGENTS.md` files.

## Why it looks like this

- The course forbids frameworks, so routing, sessions, CSRF, views and translations are our own code.
- The author explains every line at the demo, so simple beats clever.
- The demo parser is the author's own existing code, run as a separate service.

Undecided technical points are listed at the end of this file, in Open technical questions.

## Components

| Service (`docker-compose.yaml`) | Role                                                  | Host port | Status    |
|---------------------------------|-------------------------------------------------------|-----------|-----------|
| `server` (nginx)                | serves `public/`, passes `.php` requests to `php:9000` | 8080      | exists    |
| `php` (PHP 8.3 FPM)             | the web application                                   | —         | exists    |
| `db` (PostgreSQL 17)            | data                                                  | 5433      | exists; data persists in the `pg-data` volume |
| `worker` (Python)               | claims a demo from the queue and parses it, see Worker | —        | exists    |
| `mailpit`                       | catches e-mail locally; SMTP at `mailpit:1025`        | 8025 (UI) | exists    |
| `pgadmin-wdpai`                 | database browser, development only                    | 5050      | exists    |
| cron                            | scheduled jobs                                        | —         | (planned) |

In production (`compose.production.yaml`, see Production below) the services are `caddy` (HTTPS), `server`, `php`, `worker` and `db`.

Services talk over the `pg-network` network (`app-network` in production) by service name, so the app reaches the database at `db:5432`, not
`localhost:5433`. Variables and ports are listed in `.env.example`.

### Worker

- A separate Python container (`worker/`), not PHP: the parser `demoparser2` is a Python package with a Rust core, and a long parse inside PHP-FPM would hold a process
  and run into nginx timeouts. The queue is the `demos` table itself, with no broker (Redis, RabbitMQ): one component fewer, and the status the page shows is the queue state.
- Claiming a demo is a short transaction. Two workers (or one worker twice) must never take the same demo; a plain `SELECT` then `UPDATE` is a check-then-act race
  (the same shape as the e-mail check in registration), and `FOR UPDATE SKIP LOCKED` removes it: the second worker skips a locked row instead of waiting.
  The transaction ends right after the status change, so the parse (seconds, later minutes) never holds a lock or an open transaction:

```mermaid
sequenceDiagram
    participant W as Worker
    participant D as PostgreSQL
    W->>D: BEGIN
    W->>D: SELECT id, file_path FROM demos WHERE status = 'pending' ORDER BY uploaded_at, id LIMIT 1 FOR UPDATE SKIP LOCKED
    W->>D: UPDATE demos SET status = 'processing', progress = 0 WHERE id = ?
    W->>D: COMMIT
    W->>W: check the file, read the header and the whole demo, diagnose (outside any transaction)
    W->>D: BEGIN
    W->>D: DELETE duels and skipped_duels, upsert demo_players, DELETE players no longer present, INSERT duels, duel_diagnoses and skipped_duels
    W->>D: UPDATE demos SET status = 'ready', progress = 100, map_id, processed_at, rounds_played, duration_seconds WHERE id = ? AND status = 'processing'
    W->>D: COMMIT (or ROLLBACK when the UPDATE matched 0 rows)
```

- The result `UPDATE` repeats `AND status = 'processing'`: when someone put the demo back to `pending` by hand meanwhile, the stale result is dropped (and logged) instead of overwriting it.
- The worker reads the header first (the map name, via `parse_header()`), so an unknown map fails before the expensive full parse; then the duels (`DemoReader`) and the diagnoses. The result is one transaction (`DuelStore`):
  a demo is never `ready` with half its duels, and a stale result leaves nothing behind. Measured on a 141 MB de_dust2 demo (6 rounds, 38 duels): the parse about 3 s, the transaction 0.06 s, so the write is not the bottleneck.
  Progress is coarse (0, 10 file checked, 50 header read, 80 duels read, 100 ready): the full parse is one parser call, so finer stages would be invented. `played_at` stays NULL:
  a CS2 header has no match date, and the file's date is the upload date, so a made-up value is worse than none (migration 005 relaxed the `ready` CHECK accordingly).
- Errors become codes, not text: `invalid_header` (no `PBDEMS2\0` magic), `parse_error` (truncated or unreadable file, parser failure, a Rust panic, any unexpected exception in the worker's own code, so the demo never stays `processing` because of a bug),
  `unknown_map` (the map is not in `maps`: `ready` would need a `map_id`, and M4 cannot use a demo without a radar calibration). The page turns each code into text through `demos.status.failed.<code>`.
- A database error (`psycopg.Error`) is not a verdict on the demo: it propagates, the worker reconnects every 5 s and the demo stays `processing`. A worker killed after a claim (OOM, host restart) also leaves `processing`,
  and nothing takes such rows until the requeue job (M6, see Scheduled jobs); by hand, `UPDATE demos SET status = 'pending', progress = 0 WHERE id = ... AND status = 'processing'`
  (a `failed` row also needs `error_code = NULL, processed_at = NULL`, or the CHECKs refuse it).
- Polling every 3 s (`POLL_SECONDS`) instead of `LISTEN/NOTIFY`: simpler, and a 3 s delay is invisible next to the page's own 3 s poll. NOTIFY is a possible improvement.
  SIGTERM sets a flag: the worker finishes the demo it holds and exits (`stop_grace_period: 60s` in production).
- It uses the same database user as `php` (an explicit list of `DB_*`). A separate role limited to `demos` and `maps` would be least privilege but needs a second secret and a role migration; out of scope for M3.
- Resources (measured in T12, 2026-12-10, `DemoReader.read_duels` in the worker image, one CPU, `--memory` equal to `--memory-swap`): the biggest demo the upload accepts (297 MiB, 19 rounds, 128 duels)
  takes 21 s and peaks at 770 MiB RSS (293 MiB: 20.5 s, 733 MiB). RSS includes the demo file the parser maps into memory, which the kernel can drop and read again, so the parse still passes at `512m` (28 s)
  and is killed at `384m`. Production therefore has `mem_limit: 1g` (about twice the kill point) and `memswap_limit: 1g` (a hard kill instead of swapping, which Docker allows by default on a host with swap),
  `stop_grace_period: 60s` (about three times the longest parse, so `docker compose stop` does not leave a demo `processing`) and at most two workers (each up to 1 GiB). The development stack has no limit: Docker Desktop's VM bounds it.
  The runtime image is about 890 MB (`demoparser2` pulls in pandas, polars and pyarrow).
- `HeaderReader` checks the magic and that the file-info offset (int32 right after it) lies inside the file; a demo cut only in its last few bytes still passes, because the header is intact. A demo cut earlier fails this check (`parse_error`), before the full parse: `demoparser2` itself would read such a prefix without an error and return only the rounds in it.
- Known gap: the worker does not wait for `php`, so it may start before the migrations; a missing table only causes a reconnect, but a demo claimed before migration 005 could not be marked `unknown_map`.
  The fix is a healthcheck on `php` plus `depends_on` (not done).

### Production

The files are ready and were run locally (`DOMAIN=localhost`); they are an optional extra, because the instructor accepts the development stack on localhost for the submission (`roadmap.md` → Decisions). Commands and the server setup: `deployment.md`. Decisions that cannot be read from the files:

- A standalone `compose.production.yaml`, not an override of the dev file (the lab's approach, and clearer at the demo); the price is repeated service definitions. Project name fixed (`name: duellab`), so volume names never change.
- Caddy (`caddy:2-alpine`) terminates HTTPS and renews certificates by itself; nginx stays behind it and still serves static files and talks to PHP-FPM. Only Caddy publishes ports (80, 443); the database publishes 5432 on `127.0.0.1` only, for an SSH tunnel.
- `APP_ENV: prod` and `SESSION_SECURE: "1"` are literals in the file, not read from `.env`: a forgotten variable can then never load the demo accounts (public password) or drop the cookie's `Secure` flag.
  Database credentials use `${VAR:?}`, so a missing one stops `up` instead of starting with an empty password.
- Images are immutable: `php` and `server` are built from the `prod` targets, with no bind mount of the source; `php` has no PHPUnit and `display_errors` off. `.dockerignore` keeps `.env`, `storage/` and `notes/` out of the build context.
- Uploads live in the named volume `demo-storage`: `php` writes it (`/app/storage`), `worker` mounts it read-only (`/storage`) and reads as group `www-data` (`group_add: ["82"]`, also in the dev compose file) because `demos/` is created `0750`.
- The upload size limit is a chain, each layer slightly above the previous: PHP 310 MB `post_max_size`, nginx 320 MB, Caddy 330 MiB; the application answers for ordinary oversized files. Exact bytes and the slow-link timeouts: `deployment.md`.
- Behind Caddy and nginx PHP's `REMOTE_ADDR` is the Caddy container, not the visitor. Nothing uses the IP yet; before any login rate limit, nginx needs `set_real_ip_from` (the Docker network) and `real_ip_header X-Forwarded-For`.
- Raw demos are not backed up (a user can upload again, and M6 deletes them after parsing); the database is, by `pg_dump` before each update.

### Database connection

- `php` receives an explicit list of variables (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`), not the whole `.env`,
  so it never sees secrets of other services (least privilege). Host and port are fixed in compose: they are the Docker network
  address, not secrets.
- The app reads them with `getenv()`, not `$_ENV`: `$_ENV` stays empty when `variables_order` lacks `E` (as in `php.ini-production`).
  PHP-FPM passes the container environment because the official image sets `clear_env = no`. A missing or empty variable
  fails at startup with its name, never its value.
- One `PDO` per request, created eagerly in `public/index.php` and passed down by hand (no singleton). One connection per request
  is cheap at this scale; lazy creation would add complexity for no measurable gain.
- Options: `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false` (real server-side prepared statements).
- A `PDOException` while connecting is logged with `error_log()` and replaced by `ConnectionFailed` without `previous`, so the DSN
  never reaches the page. `public/index.php` maps it to 503 (`ServiceUnavailable`): the outage is temporary and on a dependency's side.
  The database layer itself does not know about HTTP.

### Session

- Started on every request by `App\Http\Session::start()` in `public/index.php`, before the database and before any output
  (the cookie is a header). Starting it only on pages that need it would save little at this scale and adds a rule to remember.
- Cookie `duellab_session`, lifetime 0 (ends with the browser), `HttpOnly`, `SameSite=Lax`; `use_strict_mode` rejects ids
  the server never issued (session fixation). PHP also sends `Cache-Control: no-store`, so pages are not cached.
- `Secure` comes from `SESSION_SECURE` (`0`/`1`, compose default `0`), not from detecting HTTPS: behind a proxy `$_SERVER['HTTPS']`
  is unreliable. Any other value fails at startup, so a typo never silently drops `Secure` in production.
- The session holds only the user id (from login on), the CSRF token and the chosen `locale`. Name and role are read from the database on every request,
  so a role change takes effect immediately (lab 9 keeps more in the session; this is a deliberate difference).
- `Session` wraps `$_SESSION` by reference, so unit tests pass a plain array and need no real session.

### CSRF

- Synchronizer token: one random token per session (`bin2hex(random_bytes(32))`), created by `Csrf::ensureToken()` at the start of every
  request in `public/index.php` (before the check, so the 403 page can render) and stored in the session. `Csrf::token()` only reads
  and throws if the token is missing (command–query separation), so `render()` never writes to the session.
  Another site cannot read it (same-origin policy), so it cannot put it into a forged form. `SameSite=Lax` is the first layer, the token the second.
  One token per session, not per form: per-form tokens break the back button and several open tabs. It rotates after login.
- Checked once for every POST in `public/index.php`, right after the session starts and before the database and dispatch
  (`Csrf::verifyRequest()`): "every POST" has no exceptions, and a check inside each action is easy to forget.
  A missing, empty, non-string or wrong token → `Forbidden` (403 page). Compared with `hash_equals()` (constant time), never `===`.
- Templates get the token as `$csrfToken` from `View::render()`, next to `$e`, and print it only through
  `partials/csrf-field.html.php`. Until M2 step 09 the base controller read it through `new Session($_SESSION)`; that hidden dependency
  went away with the translator, which also needs per-request state. Now `View` gets `Csrf` and `Translator` in `public/index.php`
  and every page controller gets `View` through its factory.
- Consequences: a POST to an unknown URL without a token is 403, not 404. An upload larger than `post_max_size` empties `$_POST`,
  which would end as 403 instead of "file too large". Since M3 `RequestSizeGuard` runs first in `public/index.php`: a POST whose `CONTENT_LENGTH`
  exceeds `post_max_size` → `PayloadTooLarge` (413), before the token check.
- `/api/*` (M3): `verifyRequest()` takes the token from the `_csrf` field or, when the field is absent, from the `X-CSRF-Token` header
  (`$_SERVER['HTTP_X_CSRF_TOKEN']`). Same check, same 403, still every POST. A `fetch` with a JSON body has no form field, and a page on another
  origin cannot set a custom header without CORS permission, so the header protects as the field does. A wrong field is not rescued by a valid header.

### Login

- `GET /login` and `POST /login` are two actions (`login()`, `authenticate()`), not one action branching on the method as in lab 9:
  the router already tells GET from POST, and each action keeps one responsibility.
- Wrong credentials re-render the form with status 422, one generic message and the e-mail kept; no redirect. Post/Redirect/Get
  protects a POST that changed something, and a failed login changed nothing. 422 makes the failure visible to curl;
  401 would require a `WWW-Authenticate` header, which a form login has no use for.
- Input limits: an e-mail over 254 characters or a password over 72 bytes fails with the same generic message, before any query.
  bcrypt reads only the first 72 bytes, so a longer password with the right prefix would otherwise pass.
- On success, in this order: `session_regenerate_id(true)` (an id known before login becomes useless: session fixation),
  `user_id` into the session, a new CSRF token (the guest's token stops working), then 303 to `/demos`.
- `password_needs_rehash()` is deferred: PHP 8.3 defaults to bcrypt cost 10, the cost of the seeded hashes, so the branch could
  never run. Add it, with a repository method that stores the new hash, when moving to PHP 8.4 (default cost 12).
- Logout is a POST with the CSRF token (a GET link could be triggered by any `<img>` on another site). `Session::destroy()` empties
  the data, expires the cookie with the parameters it was set with (a cookie only matches when path and domain match) and calls
  `session_destroy()`, which deletes the server-side file, so a copied old id no longer works. Then 303 to `/login`.
  The `time() - 3600` passed to `setcookie()` never reaches the browser: for an empty value PHP sends
  `deleted; expires=Thu, 01 Jan 1970 00:00:01 GMT; Max-Age=0` itself. `Max-Age=0` does not depend on the client's clock
  and wins over `Expires` (RFC 6265, 5.3). We keep the php.net idiom on purpose; any past date would do.

### Registration

- `GET /register` and `POST /register` (`register()`, `createAccount()`). The rules live only in `AuthService::register()`:
  e-mail `FILTER_VALIDATE_EMAIL` and at most 254 characters; name 3–32 letters, digits, space, `.`, `-`, `_` (32 = the column);
  password at least 8 characters with no composition rules (NIST SP 800-63B, 5.1.1) and at most 72 bytes (bcrypt);
  the confirmation field must match. HTML `required`/`minlength` only mirror them for convenience.
- The service returns error codes per field (`email_invalid`, ...), not text, and the template prints
  `$t('register.error.<code>')`. Errors re-render the form with 422; e-mail and name are kept, passwords never.
- The role is always `Role::User`, set in the service; the request's fields are never read for it.
- No `SELECT` before the `INSERT`: two requests could both see the e-mail as free. The unique index on `LOWER(email)` is the only
  guard; `PdoUserRepository::create()` turns SQLSTATE `23505` into `DuplicateEmail` (the only unique constraint on `users`
  besides the generated id).
- A taken e-mail is not revealed: the service swallows `DuplicateEmail` and the request ends exactly like a success,
  303 to `/login?registered=1` with a neutral notice. Timing matches too, because `password_hash()` runs before the `INSERT` in both cases.
  Cost: someone who forgot their account only finds out at login. M6 adds an e-mail to the owner of the address ("someone tried
  to register"), the full fix recommended by OWASP.

### Translations

- Catalogues `lang/pl.php` and `lang/en.php`: flat arrays, dotted keys, identical key sets (a test). Templates call `$t('key', [...])`;
  controllers pass keys and codes, so no user-facing sentence lives in PHP code.
- Values are ICU MessageFormat patterns formatted by `MessageFormatter` (extension `intl`). Polish needs three plural forms for whole
  numbers (Unicode CLDR: `one` = 1, `few` = 2–4 except 12–14, `many` = the rest; so 22 mecze, 12 meczów), dates with Polish month names
  and a decimal comma. ICU ships these rules as data (CLDR), so we write no plural or date code of our own, and one source of language
  rules covers plurals, dates and numbers.
- The image installs `icu-data-full`: Alpine's default ICU package carries English data only, and with it Polish quietly falls back
  to English month names and plural rules instead of failing.
- Times use the 24-hour skeleton (`HHmm`) in both languages; `time, short` would print `9:52 PM` in English.
- A missing key throws `MissingTranslation` and a broken pattern a `LogicException`, so mistakes are loud on the first render.
- The request language: a valid `locale` in the session, else the highest-`q` tag of `Accept-Language` (`pl` → Polish, anything else → English).
  The session gets `locale` from the PL/EN switch (`POST /locale`) and from login (copied from `users.locale`); the switch also saves it
  to `users.locale` for a logged-in user, and registration stores the language of the form. Logout drops it, so the login page
  follows the browser again until the next login. The switch returns to a hidden `return_to` path rather than `Referer`, which
  browsers may strip; a non-local value falls back to `/` instead of failing.
- Game names (callouts such as Top Mid, weapons, maps, the game mode) are data from the demo, not interface text, and stay untranslated.

## Layers

```
public/index.php → src/Routing.php → controller → service → repository interface → PDO → PostgreSQL
                                          ↓
                                   public/views (presentation only)
```

- Routing runs the access check before the controller; the CSRF check runs earlier, in `public/index.php`.
- Route access (M2): every route names an `Access` level (`Anyone`, `Guest`, `User`, `Admin`) as a required argument, so the
  rule sits next to the URL in `public/index.php` and cannot be forgotten in one action (lab 9 calls `requireLogin()` in each action
  and does not check roles). `AccessGuard` runs after the route matches and before the controller exists: a guest on a protected
  URL gets 303 `/login` even for an id that does not exist, so 404 never tells a guest which ids are real. The guard reads the user
  through `CurrentUser` (session id → `findById()`, once per request); an id whose account is gone is dropped from the session
  instead of failing every request. Ownership of a record (`owner` below) is a check on the record, not the route,
  and since M3 is a condition in the demo queries. Protected pages are not cached: the session sends `Cache-Control: no-store` on every page,
  so "back" after logout does not show them.
- Services hold business logic: today `AuthService` (login check, registration), `AccountService` (the stored language and Steam ID), `DemoService` (a user's demos, the status payload), `DuelService` (a demo's duels, the tracked player, stats, the duel radar), `HotspotService` (the hotspot filter and report, with `HotspotFilter`, `HotspotGrid` and `RadarProjection`) and `DemoUploadService` (upload checks; it takes `UploadedFile` (App/Http), a pure value object built from one `$_FILES` entry, so the service never touches a superglobal and stays unit-testable); planned: scenario generation,
  `.cfg` export, e-mail. Diagnosis is not a PHP service: it runs in the worker (D1), and PHP only reads the stored results.
- Repositories are the only place with SQL, each behind an interface (today `UserRepository` → `PdoUserRepository`, `DemoRepository` → `PdoDemoRepository`, `DuelRepository` → `PdoDuelRepository`, `HotspotRepository` → `PdoHotspotRepository`, `MapRepository` → `PdoMapRepository`, `PatternRepository` → `PdoPatternRepository`).
  Services depend on the interface, so unit tests swap in an in-memory double and need no database.
  Rows are mapped to `readonly` models by hand, which keeps types explicit and works with `readonly` (unlike `FETCH_CLASS`).
- Objects are wired by hand in `public/index.php`. No DI container, because it is easier to explain at the demo.
  A controller with collaborators is registered with a factory closure (`fn () => new DemoController($view, $currentUser)`),
  which the router calls only for the matched route, so unrelated controllers are never built. The alternative, `new` inside
  the controller, hides the dependency and is a service locator in practice.
  Routes are registered inside the `try` in `public/index.php`, after the services exist: an arrow function captures variables
  by value when it is created, so a factory defined earlier would capture undefined variables.
- Equal login timing (M2): for an unknown e-mail `AuthService` still runs `password_verify()` against a fixed bcrypt hash
  of the same cost. Otherwise the missing bcrypt work makes the answer measurably faster and reveals which e-mails have accounts.
- Layers for users and demos (M2, M3, M4): only `/training` and `/admin` keep mock data until the milestones that build their data. Ownership of a demo is a condition in the SQL (`WHERE d.id = :id AND d.user_id = :user_id`), so a missing and a foreign id both end as 404. That SQL is verified by curl with two accounts; unit tests cover `DemoService` against an in-memory double, and there are no database integration tests.
- Malformed vs unknown query input (M1): a parameter that is not a string (`?map[]=x`, PHP turns it into an array)
  cannot be interpreted, so it is 400. A string outside the whitelist (`?map=foo`) falls back to the default, so an
  old or hand-edited link still opens the page. `BadRequest` is one of the `HttpException` subclasses.
- HTTP errors as exceptions (M2): an action, and later a guard or the CSRF check, stops the request by throwing
  `BadRequest`, `Forbidden` or `NotFound`; `public/index.php` catches `HttpException` once and renders the error page.
  A redirect is a thrown `Redirect` (303 See Other, local path only), because `exit` is banned and cannot be tested.
  Returning a response object instead would change every action and the router. `Unauthorized` (401) exists since M3 step 06 and is thrown only
  for `/api/*`, since pages redirect to `/login`.
- Upload from JS (M3): a separate `POST /api/demos` instead of content negotiation on `POST /demos`: one answer per route (a form gets PRG, a script gets JSON), and both call `DemoUploadService`, which returns an `UploadResult` (demo id or error code). 422 is the one JSON error that carries a domain code (`JsonResponse::sendRejected()`), the others carry the HTTP-level codes. No upload progress bar: `fetch` cannot report upload progress (only `XMLHttpRequest` can), so the page shows "sending…". The script checks only extension and size before sending; the `PBDEMS2` header stays a server-only rule so there is one copy of it.
- Demo row in JS (M3): the `<tr>` markup has one home, `partials/demo-row.html.php`, used by the list and once more inside `<template data-demo-row-template>` with a placeholder pending demo; `demo-status.js` clones it. Deliberate, accepted duplication: the status and action cells for the states ready, processing and failed are rebuilt in JS (`renderStatus`, `renderAction`) with the same classes as the partial (`status`, `status--*`, `progress progress--inline`, `table__detail`, `table__action`, `table__action--muted`, `map-name--*`, `table__row--*`), because a polled answer changes only these cells and a second template per state would cost more than it saves.
- Texts with a parameter in `data-*` (M3): the `{progress}` placeholder of `demos.status.processing` is passed to `$t` as the plain argument `'{progress}'` and replaced literally by JS. Keep it a plain `{progress}` (no `plural`, `number` or other ICU form), otherwise the replace finds nothing.
- 401 and 403 in JS (M3): after a logout or a re-login in another tab the CSRF check answers 403 before the access guard can answer 401, so the upload form and the status poller treat both as "session expired".
- JSON API (M3): one rule, the path prefix `/api/` (`ApiPath::matches()`), evaluated once in `public/index.php`. It is a flag handed to `AccessGuard`
  (401 instead of the redirect: `fetch` follows a 303 silently, lands on the HTML login page with 200 and the script thinks the session is alive)
  and used by the `catch`, so every `HttpException` under `/api/` (also an unknown path, 413, 503) becomes JSON. A new `Access` level or a flag per route
  would multiply cases; `Routing` did not change. `JsonResponse` is the only place with `json_encode` (`JSON_THROW_ON_ERROR`), the headers and the
  status-to-code table. Success `{"data": {...}}`, error `{"error": {"code": "not_found", "status": 404}}`; the text for the user is chosen by JS from `data-*`,
  so translations stay in `lang/` and the HTML error page needs no `error.401.*` keys (it never shows a 401). Someone else's demo is 404, as on the pages.
  The 401 carries no `WWW-Authenticate` header on purpose: the cookie session is not an HTTP auth scheme, and the client is our own JS reacting to the status.
  It is 401, not 403, because the meaning is "not authenticated". The login form rejected 401 for the opposite reason (see the login section: it would need that header
  and a form has no use for it), so forms and the API differ: a form shows a page, the API tells a script what happened. The API never redirects: a logged-in user on a `Guest` route gets 403.

## Request flows

Uploading a demo:

```mermaid
sequenceDiagram
    participant B as Browser
    participant A as PHP app
    participant D as PostgreSQL
    participant W as Worker
    B->>A: JS: POST /api/demos (file + X-CSRF-Token); without JS the form posts POST /demos
    A->>A: check size, extension, finfo, header "PBDEMS2"; store outside public/ with a random name
    A->>D: INSERT demo (status = pending)
    A-->>B: JS: 202 {"data": {"id": 42, "status": "pending"}} or 422 {"error": {"code": "invalid_header", "status": 422}}; form: 303 /demos?uploaded=1
    loop every few seconds, until ready or failed
        B->>A: GET /api/demos/42/status
        A-->>B: {"data": {"status": "processing", "progress": 40}} (401 JSON for a guest, 404 JSON for a foreign id)
    end
    W->>D: claim one pending demo (transaction, FOR UPDATE SKIP LOCKED)
    W->>D: read the header and the whole demo; store players, duels, diagnoses, skipped duels and status = ready in one transaction (or failed + error_code)
```

The limit of 3 `pending`/`processing` demos per user throttles the worker queue, not total disk use: a user can still keep any number of finished demos. A hard quota would need `pg_advisory_xact_lock(user_id)` around a size sum plus the insert (future work; it would also close the small race that lets two parallel uploads exceed the limit by one).

Saving a training set: `POST /api/training-sets` with JSON `{name, duelIds}` → the service checks that every duel
belongs to the user, is trainable and is on the same map (max 5) → the set and its items are inserted in one
transaction → `201` with the new id.

## Routes

"Mock" means the page exists and renders hard-coded data from its controller. `owner` routes use the route level `user`;
the record check is a condition in the query of `PdoDemoRepository::findOwned` (`demos.user_id` = the current user), so a foreign and a missing id both end as 404.

| Method | Path | Access | Purpose | Status |
|--------|------|--------|---------|--------|
| GET | `/` | all | redirect to `/demos` or `/login` | exists |
| GET, POST | `/login`, `/register` | guest | forms | exists |
| POST | `/logout` | all | ends the session; a guest just gets a fresh session | exists |
| GET, POST | `/password/forgot` | guest | send a reset link | planned (M6; the login page already links to `/forgot-password`, unify the address then) |
| GET, POST | `/password/reset/{token:[a-f0-9]{64}}` | guest | set a new password | planned |
| GET | `/account` | user | account settings (the Steam ID) | exists |
| POST | `/account/steam` | user | save or clear the Steam ID (303 `/account?saved=1`; 422 with the error) | exists |
| GET | `/demos` | user | list and upload page | exists (the list from `demos`; stats, score, lost-duels column and `?outcome=` from the tracked player's data) |
| POST | `/demos` | user | upload (form, 303 `/demos?uploaded=1`; 422 with the error; 413 for a body over `post_max_size`) | exists |
| POST | `/api/demos` | user | the same upload for `fetch` (`Api\DemoUploadController`, same `DemoUploadService`): 202 `{"data": {"id", "status": "pending"}}`, 422 `{"error": {"code": <upload error code>, "status": 422}}`, 413 JSON | exists |
| GET | `/demos/{id:\d+}` | owner | lost duels and radar | exists (the tracked player's duels from `v_tracked_duels`, owner in SQL; `?duel=` digits, else 400) |
| POST | `/demos/{id:\d+}/player` | owner | "Which player are you?": the per-demo override (303 back; bad Steam ID 400, player not in the demo 404) | exists |
| GET | `/api/demos/{id:\d+}/status` | owner | JSON `{"data": {"status", "progress", "errorCode"?, "map"?}}` for polling; guest 401, foreign or missing id 404 (JSON) | exists |
| GET | `/api/duels/{id:\d+}` | owner | JSON radar of one tracked duel (shape in README); guest 401, foreign, missing or untracked duel 404 (JSON) | exists |
| GET | `/hotspots?map=&days=&issue=&side=` | user | filtered hotspots | exists (from `v_death_hotspots`) |
| GET | `/api/hotspots?map=&days=&issue=&side=` | user | JSON radar of the same report as the page; an array parameter 400 (JSON) | exists |
| GET | `/training` | user | the user's training sets | exists (mock) |
| POST | `/api/training-sets` | user | JSON, create a set | planned |
| GET | `/training-sets/{id:\d+}` | owner | the set | planned |
| GET | `/training-sets/{id:\d+}/cfg` | owner | download `.cfg` | planned |
| POST | `/training-sets/{id:\d+}/email` | owner | send `.cfg` by e-mail | planned |
| POST | `/locale` | all | switch PL/EN | exists |
| GET | `/admin` | ADMIN | admin start page | exists (mock) |
| GET, POST | `/admin/maps`, `/admin/maps/{id:\d+}` | ADMIN | maps and radar upload | planned |
| GET | `/admin/queue` | ADMIN | processing status | planned |
| POST | `/admin/queue/{id:\d+}/retry` | ADMIN | retry a failed demo | planned |

## Data model *(`users`, `maps`, `demos`, `demo_players`, `diagnosis_types`, `duels`, `duel_diagnoses` and `skipped_duels` exist, the rest is planned)*

| Table | Holds | Foreign keys (ON DELETE, reason) |
|-------|-------|----------------------------------|
| `users` *(exists)* | email, name, password hash, role (USER/ADMIN), locale, weekly-summary opt-in, `steam_id` (SteamID64, NULL until the user adds it, CHECK on the SteamID64 range, deliberately not unique, see D2; migration 006) | — |
| `maps` *(exists)* | name, radar image path, `pos_x`, `pos_y`, `scale`, lower-level limit `lower_level_max_z` and `lower_radar_image_path` (D10; the image needs the limit, CHECK) | — |
| `demos` *(exists)* | `file_path` (`demos/<32 hex>.dem`, relative to the storage root, unique), `status` (CHECK pending/processing/ready/failed), `progress` 0-100, `error_code` (set exactly when failed: `invalid_header`, `parse_error` or `unknown_map`), `played_at` (NULL: a CS2 demo header has no match date, so a `ready` demo needs only `map_id`, `processed_at` and progress 100, migration 005), `uploaded_at`, `processed_at`; raw-file-deleted time comes with the cleanup job; partial index on `uploaded_at` for the queue; `tracked_steam_id` (manual override of the tracked player, D2), `rounds_played`, `duration_seconds` (D8), all NULL until set or parsed (migration 006) | `user_id` CASCADE (a demo means nothing without its owner); `map_id` RESTRICT (a map with demos cannot disappear), NULL until parsed; `(id, tracked_steam_id)` → `demo_players` SET NULL (`tracked_steam_id`) only: the override must be a player of this very demo, and if that row goes the demo falls back to the account's Steam ID |
| `demo_players` *(exists)* | the players of a demo: Steam ID (SteamID64 range, so bots with ID 0 are skipped by the worker), name, team number (2 = T, 3 = CT, the side at the end), own and enemy team score; key `(demo_id, steam_id)`. The score belongs to the team and repeats on its five rows, accepted so the tracked player's row reads "mine : theirs" without knowing which side they ended on | `demo_id` CASCADE (players belong to their demo) |
| `duels` *(exists)* | round, ticks, victim and killer Steam ID, victim side (`CT`/`T` in that round), position and view at first contact, spawn (contact − 48 ticks), killer position, death position, weapons, measured values (crosshair offset, speed at shot, time to damage, enemies involved), flashed; lost duels of **every** player of the demo (D2). No contact (never visible) = `first_contact_tick`, contact, spawn and crosshair offset all NULL together (`duels_contact_all_or_none`). `trainable` is a generated column (`first_contact_tick IS NOT NULL AND NOT flashed`), so the glossary rule has one home and the worker never writes it. `UNIQUE (demo_id, victim_steam_id, death_tick)` makes re-runs idempotent and its index serves lookups by demo; CHECKs: no self kill, contact ≤ death, angle and value ranges (migration 008) | `demo_id` CASCADE (duels come from the demo); `(demo_id, victim_steam_id)` and `(demo_id, killer_steam_id)` → `demo_players` CASCADE (a duel without its player means nothing; the key also makes both players of this very demo) |
| `diagnosis_types` *(exists)* | code (CHECK on the six codes, unique; the translation key follows from it), severity (unique, so the primary diagnosis never ties), trainable, `threshold` (NUMERIC > 0, NULL for yes/no rules) and `unit` (`deg`, `u/s`, `ms`, `enemies`), set together or not at all (D9); the six rows are seeded by migration 007 | — |
| `duel_diagnoses` *(exists)* | measured value per diagnosis, in the type's unit, ≥ 0; NULL exactly for types without a threshold (`flashed`, `not_visible`), kept by the worker because a CHECK cannot read `diagnosis_types`; key `(duel_id, diagnosis_type_id)` (migration 009) | `duel_id` CASCADE; `diagnosis_type_id` RESTRICT (a type in use cannot be deleted) |
| `skipped_duels` *(exists)* | lost duels the worker could not measure because tick data in their window was missing (D11): round, death tick, victim and killer Steam ID, `reason` (CHECK `tick_gap`: no player has a row on that tick; `player_missing`: the tick exists without this player) and `missing_tick` (the first tick the measurement needed, ≤ death); key `(demo_id, victim_steam_id, death_tick)` like `duels_one_death`; no self kill (migration 015). Read by `PdoDuelRepository::skippedForDemo()` for the collapsed panel on the demo page | `demo_id` CASCADE; `(demo_id, victim_steam_id)` and `(demo_id, killer_steam_id)` → `demo_players` CASCADE, as in `duels` |
| `training_sets` | name, created time | `user_id` CASCADE; `map_id` RESTRICT |
| `training_set_items` | position in the set | `training_set_id` CASCADE; `duel_id` CASCADE (a scenario without its duel is empty) |
| `password_resets` | token hash, expiry, used time | `user_id` CASCADE |
| `cron_runs` | job name, start, end, status, message | — |

- Views (D4), three, all exist (migrations 010, 011 and 016, `level` added by 012); `PdoDuelRepository` and `PdoDemoRepository` read them (T15), `PdoHotspotRepository` reads `v_death_hotspots` (T16):
  - `v_tracked_players` (016): one row per `ready` demo with its owner, the tracked Steam ID and `in_demo`. The only place that knows who "me" is: `COALESCE(demos.tracked_steam_id, users.steam_id)`.
    `DemoRepository::trackingFor()` reads it to tell "no Steam ID" from "Steam ID not in this demo" (the fallback form), so that answer and the duel list follow the same rule.
  - `v_tracked_duels`: the duels of the tracked player of each `ready` demo (`JOIN v_tracked_players`), with the demo's user, map and upload time. The duel list of one demo reads it (`PdoDuelRepository`, diagnoses joined in the same query).
  - `v_death_hotspots`: on top of it, **one row per duel** with grid cell (256 units, D7), side, upload date, trainable, primary diagnosis (highest severity) and map level (D10: 1 when `death_z < maps.lower_level_max_z`, else 0, from the SQL function `map_level()` (018), which the radar API also calls for its points, so the rule has one home; a point exactly on the limit counts as upper, which the game file does not settle and real floor heights never hit). It is not pre-aggregated:
    the repositories group it with `GROUP BY` and bound filters, because an aggregated view cannot be filtered by issue or period afterwards. It feeds the Hotspots page (`PdoHotspotRepository`, T16, rules in D12).
- Transactions: claiming a demo from the queue (done, the worker; see Worker), and saving a training set with its items (planned).
- Referential actions in use: `demos.user_id` CASCADE (deleting an account removes its demos), `demos.map_id` RESTRICT (a map that has demos cannot be deleted), `demo_players.demo_id` CASCADE,
  and `demos_tracked_player_fk` with `ON DELETE SET NULL (tracked_steam_id)`: the column list (PostgreSQL 15+) clears only the override; a plain SET NULL would also try to null `demos.id`.
  `duels.demo_id`, `duels_victim_fk` and `duels_killer_fk` CASCADE (deleting a demo removes its players and duels along both paths; RESTRICT, checked at once, could block that depending on the order),
  `duel_diagnoses.duel_id` CASCADE, `duel_diagnoses.diagnosis_type_id` RESTRICT, `skipped_duels` CASCADE on all three, like `duels`. Each FK has its reason in a comment in the migration.
- `demos` carries the status rules as CHECKs: progress 0-100, `failed` exactly when `error_code` is set, `ready` needs `map_id`, `processed_at` and progress 100, and `file_path` must match `demos/<32 hex>.dem`.
  The queue index is partial (`uploaded_at` WHERE `status = 'pending'`), so the worker's `ORDER BY` stays cheap while the table grows.
- Migrations so far: `001_create_users`, `002_create_maps`, `003_seed_maps`, `004_create_demos`, `005_relax_demos_worker_rules`, `006_create_demo_players`, `007_create_diagnosis_types`, `008_create_duels`, `009_create_duel_diagnoses`, `010_create_view_v_tracked_duels`, `011_create_view_v_death_hotspots`, `012_add_map_levels`, `013_set_radar_images`, `014_comment_duel_weapons`, `015_create_skipped_duels`, `016_create_view_v_tracked_players`, `017_comment_duel_killer_weapon`, `018_create_function_map_level`.

This table is the source for the graded Mermaid ERD in `README.md`, written once the schema exists.

### Migrations

- The schema is a set of numbered files `database/migrations/NNN_verb_object.sql` (three digits, so name order equals number order).
  `bin/migrate.php` (`MigrationRunner`) runs the ones missing from the `schema_migrations` table, so a schema change needs
  no `down -v` and works on a server with data. It is a PHP class, not a `psql` script, so the choice of pending files
  (`MigrationPlan::pending()`) is a pure function covered by unit tests.
- Each file runs in its own transaction together with its `schema_migrations` row (Postgres has transactional DDL), so a broken
  file leaves the schema as it was and the run stops. `pg_advisory_lock` serialises two runners. The php entrypoint runs it
  before `php-fpm`, so a deploy applies migrations by restarting the container.
- A migration file contains no `BEGIN`/`COMMIT` and nothing that cannot run in a transaction (`CREATE INDEX CONCURRENTLY`); the runner wraps every file.
- A migration that was applied is never edited; a missing applied file or a name outside `NNN_name.sql` stops the run.
  There is no baseline: a database created by the old init scripts is recreated with `down -v`.
- E-mail uniqueness ignores case through a unique index on `LOWER(email)`, so lookups must compare `LOWER(email)` to use it.
  Role and locale are `CHECK` lists, not lookup tables: two fixed values each, which no screen edits.
- `maps.scale` only has to be positive (radar coordinates are divided by it). The 0.1–20 range belongs to the admin form.
- Maps are reference data every environment needs, so they are a migration (`003_seed_maps.sql`); it runs once, recorded in `schema_migrations`.
  Demo accounts (public password) live in `database/seeds/demo_accounts.sql`, which the runner executes after the migrations
  only when `APP_ENV=dev`; it is idempotent and not recorded in `schema_migrations`. `APP_ENV` must be `dev` or `prod`
  (like `SESSION_SECURE`, an unknown value stops the start). `docker-compose.yaml` is the dev file and defaults to `dev`; the production compose file must set `APP_ENV: prod` as a literal value, not from `.env` and not inherited from the dev file, so a forgotten variable can never load the demo accounts. The first production ADMIN is made by hand: register, then `UPDATE users SET role = 'ADMIN'`.

## Domain calculations

- Radar position for a 1024 px radar image: `x = (world_x − pos_x) / scale`, `y = (pos_y − world_y) / scale`; scale linearly for other sizes.
- Demos run at 64 ticks per second. The scenario spawn is the player's position and view at first contact minus 48 ticks (0.75 s); the bot stands where the killer was at first contact.
- `.cfg` placement uses `bot_place`, which puts an existing, living bot where the player's crosshair ray hits the world. Each scenario is one line: `setpos x y z+50; setang 89 0 0; bot_place; setpos <spawn>; setang <view>`, where `x y z` is the killer's position from the demo (feet, same units as `getpos`). CS2 has no `wait` command, and the line works without one: the server applies the teleport before `bot_place` traces. Requires `sv_cheats 1`, so offline or private games only.
- The `.cfg` export is deterministic: the same training set always gives a byte-identical file, so it can be tested with exact expected output.

## Parser facts for M4

`demoparser2` 0.41.4, measured in M4 task T3 (2026-12-03) on two ESL demos (Mirage 270 MiB for everything, Ancient 392 MiB, the biggest available, for memory) in the worker image.
The scratch scripts are in `worker/spike/` (gitignored).
`p = DemoParser(path)`; every call returns a pandas DataFrame. Steam IDs are strings in events and `uint64` in ticks.

1. **Events.**
   - `p.parse_event("player_death", player=["X", "Y", "Z", "pitch", "yaw", "team_num"])` gives `tick`, `attacker_steamid`, `attacker_name`,
     `user_steamid` (the victim), `weapon` (`ak47`, without `weapon_`), `headshot`, `hitgroup`, `distance` (metres), `penetrated`, `thrusmoke`, `attackerblind`, `attackerinair`,
     `assister_*`, `assistedflash`, and `attacker_*` and `user_*` for every requested player prop. Positions are in the units `setpos` uses; `*_team_num` is the side at that tick (2 = T, 3 = CT).
     A world or self kill has an empty or equal attacker: skip it.
   - `weapon_fire` gives `tick`, `user_*`, `weapon` (`weapon_ak47`, with the prefix), `silenced`. `player_hurt` gives `tick`, `attacker_*`, `user_*`, `weapon`, `dmg_health`, `health`, `hitgroup`.
   - **`player_blind` does not exist** in these demos (`parse_event` returns an empty list, not a DataFrame). Being flashed comes from the tick prop `flash_duration` (see 2); it exists, but T3 only saw `0.0`, and T9 confirmed it on a de_dust2 demo: it holds the full duration of the last flash from the hit until the white-out has faded, then drops to `0.0`.
     So "flashed at death" is `flash_duration > 0` on the tick before the death; a nearly faded flash still counts (tune in T23).
   - **`round_start` and `round_end` are not in `list_game_events()`**, but the parser builds them from entity state when asked:
     `p.parse_event("round_end", other=["team_rounds_total"])` → `tick`, `round`, `winner` (`T`/`CT`), `reason` (`ct_killed`, `bomb_exploded`, …), `ct_team_rounds_total`, `t_team_rounds_total`.
     `round_freeze_end` and `round_announce_match_start` are real events. Without `other=["team_rounds_total"]` the score columns are missing (KeyError).
   - From M1: warm-up kills are cut off after the last `round_announce_match_start`; coaches (`Coach|...`) appear in the ticks and must be skipped.
2. **Per-tick props.** `p.parse_ticks(["X", "Y", "Z", "pitch", "yaw", "velocity_X", "velocity_Y", "flash_duration", "spotted", "approximate_spotted_by", "active_weapon_name", "team_num", "is_alive", "health"], ticks=[...])`
   returns one row per player and tick with `tick`, `steamid`, `name` and every prop. `active_weapon_name` is a display name (`AK-47`), unlike the events.
   - `velocity_*` is derived from the position difference to the previous **requested** tick: the first tick of a window is NaN, sparse ticks give nonsense (−3291 u/s at a 16-tick step),
     and a respawn teleport gives spikes (max 146 000 u/s). Request contiguous ticks and ignore values above about 300 u/s (p95 was 231).
   - **Visibility: yes, a real flag exists.** `approximate_spotted_by` on player K's row lists the Steam IDs of the enemies that see K (`spotted` is true when the list is not empty).
     The game sets it for the radar, which needs line of sight, so walls block it. Over 106 kills on Mirage the victim had the killer in that list during the last 2 s in 45 % of the kills;
     a 45° field-of-view cone without walls matched 92 %, and every "spotted" kill was also inside the cone. It is "approximate": checked periodically, not every tick, so a peek of a few ticks can be missed.
     ```python
     victim_saw_killer = victim_steamid in [int(s) for s in killer_row["approximate_spotted_by"]]
     ```
3. **Memory and time** (one CPU, peak RSS of the process via `resource.getrusage`):

   | Demo | File | M4 plan: events + ticks in 2 s windows before each death | Worst case: 5 props on every tick |
   |------|------|-----------------------------------------------------------|-----------------------------------|
   | Mirage (normal) | 270 MiB | 28 s, 552 MiB (2.0× the file) | 31 s, 919 MiB (3.4×) |
   | Ancient (biggest) | 392 MiB | 42 s, 731 MiB (1.9×) | 44 s, 1 250 MiB (3.2×) |

   Time is roughly the file read and does not depend on how many ticks are requested; memory does. At the 300 MB upload limit the M4 plan stays under 1 GiB.
4. **Match facts.**
   - Score and rounds: the last row of `round_end` (with `other=["team_rounds_total"]`): Mirage 16 rounds, 13 : 3. The totals belong to the team, so they survive the half-time side swap;
     `ct_` and `t_` mean the side at the end.
   - Duration: **the header has no playback ticks or duration** (only `map_name`, `server_name`, `patch_version`, `demo_version_*`, …), so it is
     `(last round_end tick − round_announce_match_start tick) / 64`: `(143014 − 1276) / 64` = 36.9 min on Mirage. (`cs_win_panel_match` ends 193 ticks later.)
   - Players: `p.parse_player_info()` → `steamid`, `name`, `team_number`, ten rows on the T3 demos, but **an empty table** on the de_dust2 demo used in T9.
     So the worker takes the players from `p.parse_ticks(["team_num"], ticks=[last round_end tick])` (`steamid`, `name`, `team_num`), which is the side at the **end** of the match; the side per round comes from `*_team_num` in the events.
   - Round of a death: `parse_event("player_death", other=["total_rounds_played"])`; the round number is that value + 1.

## Decisions for M4

Decided with the owner on 2026-12-02 (D3 changed on 2026-12-03 after the parser spike). The task list that builds them is `todo-m4.md`.

- **D1. Diagnosis runs in the Python worker** (`diagnosis.py`). The worker is the only writer after parsing, and `ready` must be set in the same transaction as the duels, so a demo is never `ready` without its diagnoses.
  Running the rules in PHP would need a second trigger after the worker (a new demo status plus a PHP CLI loop). The thresholds live in the database (D9), so the worker and the PHP pages read the same number.
  The rules are tested with pytest (a valid and an invalid case per rule).
- **D2. The tracked player comes from the account's Steam ID** (`users.steam_id`, SteamID64), so nobody picks a player per demo. The worker stores every player (`demo_players`) and the lost duels of **all** of them;
  the tracked player of a demo is `COALESCE(demos.tracked_steam_id, users.steam_id)` (a manual override for one demo, else the account's ID). That expression lives only in the view `v_tracked_players` (since migration 016; `v_tracked_duels` joins it),
  so changing the Steam ID re-targets every old demo with no re-parse.
  - Input: an optional field at registration and the account page `/account`; a SteamID64 or a `steamcommunity.com/profiles/<id>` link. A vanity link (`/id/<name>`) is rejected, because resolving it needs a Steam Web API key.
  - No Steam ID, or one that is not among the demo's players: a banner links to `/account`, and the demo page offers "Which player are you?" for that one demo (sets `demos.tracked_steam_id`).
  - The ID is not verified and not unique, on purpose: it only picks a player inside demos the user uploaded, so claiming someone else's ID shows nothing of theirs, and a UNIQUE would let a squatter lock the real owner out.
    Steam OpenID login that proves the ID is an optional extra (T22a).
  - A re-parse upserts `demo_players` instead of deleting them, so a manual `tracked_steam_id` survives; it falls back to NULL only when that player is no longer in the parse (owner, 2026-12-10).
    Duels are deleted and inserted again, so their ids change on a re-parse: M5 training sets must not depend on `duels.id` surviving it.
- **D3. Visibility uses `approximate_spotted_by`.** The killer is visible to the player in a tick when the player's Steam ID is in the killer's list (radar spotting, which needs line of sight, so walls block it).
  First contact is the first such tick shortly before the death; `not_visible` means the killer was never in the list. It replaces the earlier field-of-view and range rule: on Mirage it marked 45 % of the kills as seen, a 45° cone without walls 92 % (Parser facts, 2).
  Limit, also for the help text in the UI: the game updates it periodically, so a peek of a few ticks can be missed and first contact can come slightly late.
- **D4. Two views**, `v_tracked_duels` and `v_death_hotspots` (see Data model). Each layer is short enough to read aloud at the demo; grouping and filters stay in the repositories.
- **D5. The period filter uses `demos.uploaded_at`**, because `played_at` is always NULL (a CS2 header has no date). The label says "uploaded in the last N days", so it is honest.
- **D6. The radar is a `<canvas>` drawn by `public/js/radar.js`**, fed through `api.js` by `GET /api/duels/{id}` and `GET /api/hotspots`. PHP converts world positions to fractions 0–1 of the image (`RadarProjection`), so the canvas size is free.
  `RadarProjection` returns the fractions unclamped (the canvas clips; a wrong calibration stays visible instead of sticking to the edge) and rejects a non-finite calibration, because PostgreSQL's `'NaN'` passes `CHECK (scale > 0)`.
  The duel list and the spots table stay server-rendered: they are the text alternative and work without JS. The six radar images (and de_nuke's lower level) ship with the repo in M4 as lossless WebP 1024 × 1024, extracted from the game's `pak01_dir.vpk` with the Source 2 Viewer CLI; the admin upload (M6) replaces them.
  Calibration check (2026-12-10): the spawn entities of each map (`maps/<map>.vpk`, `default_ents`) projected with `pos_x`, `pos_y`, `scale` land inside the spawn zones drawn on the radar on all six maps.
  The loading-screen icon fractions in the overview files (`CTSpawn_x` …) are not a reference: on de_anubis they miss by up to 168 px, on de_ancient the CT icon by 74 px, while the projected spawns sit in the drawn zones.
- **D7. Grid cell: 256 world units**, one constant in PHP (`HotspotGrid::CELL_SIZE`) and the same literal with a comment in the view. The pattern check on 10 demos (T24) decides whether it changes.
- **D8. Demo page facts.** The game mode and "parsed in N s" are dropped (the header carries neither). The page shows rounds, score and the match duration, which the worker computes as
  `(last round_end tick − round_announce_match_start tick) / 64` (Parser facts, 4: the header has no playback ticks and there is no `round_start` event). "Repeats N×" comes from the pattern query; the training-set button stays disabled until M5.
- **D9. Thresholds are columns on `diagnosis_types`** (`threshold NUMERIC NULL`, `unit`), seeded by a migration and changed only by a new migration with the reason in a SQL comment.
  Starting values are placeholders until they are tuned against hand-checked duels (T23): crosshair offset 8°, speed 100 u/s, reaction 400 ms, crossfire 2 enemies in 1 s.
  Severity picks the primary diagnosis when several apply (highest wins): `not_visible` 6, `flashed` 5, `crossfire` 4, `crosshair_off` 3, `slow_reaction` 2, `moving_shot` 1;
  a cause that explains the loss better outranks an aim mistake.
  **`crossfire` (changed by the owner on 2026-12-04):** counts only enemies who hit the player with gunfire (no grenades or fire) while the player had them in sight (`approximate_spotted_by`, D3),
  so a T-side peek into two defenders still counts but spam through a smoke does not; the 1 s window is part of the rule, a named constant in `diagnosis.py`. It is **not trainable**
  (a decision about where to peek, not aim), so it shows on the duel list and the Hotspots page but has no scenario. Checked in T9: of 5 kills through smoke (`thrusmoke`) on a de_dust2 demo, 4 had the killer never visible and the fifth was seen before the smoke, so a smoke clears the flag.
  **`slow_reaction` without a hit (owner, 2026-12-10):** when the victim saw the killer but never damaged them, the reaction time is measured from first contact to the death, a lower bound;
  at or above the threshold it is `slow_reaction` with that value, below it the victim had no time and gets no diagnosis.
  **PHP keeps only the list of codes (T13, owner, 2026-12-10):** `App\Model\DiagnosisCode` mirrors the six codes, because the pages branch on them (filter whitelist, translation keys);
  trainable, severity, threshold and unit are read from `diagnosis_types`, never repeated in PHP. `DiagnosisCodeTest` fails when the enum and migration 007 disagree.
  One global set, not adapted to the player's skill: that needs data from many players; a per-user or per-tier table later would not change the worker's or the views' shape (idea in `roadmap.md` → Optional).
- **D10. A map level is data on `maps`** (decided by the owner on 2026-12-10). A radar is a view from above that drops z, so on a map with floors one (x, y) is two places: de_nuke's game overview file
  switches to a second radar image (`de_nuke_lower`) below z = −495, and B site lies almost under A. Ignoring it would merge deaths from both floors into one grid cell (false patterns) and draw lower deaths on the upper image.
  - `maps` gets a lower-level limit (z below it = lower level; −495 for de_nuke, NULL = one level) and a lower radar image path. Data, not `if de_nuke` in code, for the reason of D9: one home for the number,
    read by the view and PHP, and the M6 admin map form can set it for another map with floors.
    Checked 2026-12-10 on 19 real Nuke demos (2910 deaths), each projected onto both radar images: of the 1258 deaths drawn on only one image, any limit from −600 to −425 misassigns 9–21 (−495: 11, the best −515: 9, noise at ramp and drawing edges), while −415 cuts into the upper floor (916). So −495 stays; 99.4 % of all deaths land on drawn pixels, which also confirms the calibration.
    The other five maps have no `verticalsections` in the game files; in their real demos only de_dust2 (0.9 % of deaths) and de_inferno (1.1 %) have floors stacked within one 64-unit cell, which the game's radar marks with hatching instead of a second image, so they stay one level (known limitation, decided by the owner 2026-12-10).
  - Every point gets its own level from its own z (`death_z`, `killer_z`, `contact_z`), because the killer can stand on the other floor. `v_death_hotspots` adds a `level` column from `death_z`,
    and a hotspot is a (cell, level) pair. `RadarProjection` stays 2D: both images of a map share `pos_x`, `pos_y` and `scale`, so only the image changes, not the formula.
  - The radar canvas draws one level at a time with a level switch shown only for maps with two levels; the server-rendered list and table name the level, so they stay a full text alternative.
- **D11. Duel details from the parser (T9, agreed with the owner on 2026-12-10).**
  - First contact is searched in the last 2 s before the death (`CONTACT_WINDOW_SECONDS`); a killer seen for longer gets contact at the window start. The worker asks the parser only for the ticks of those windows plus the 0.75 s spawn lead (176 ticks per death).
  - Crosshair offset is measured feet to feet: the eye and head heights (about 64 units each) cancel out. Crouching (eyes about 46) is ignored; T23 checks whether that matters.
  - `victim_weapon` is the display name of the weapon in hand on the tick before the death (`AK-47`), because `player_death` names only the killer's weapon; `killer_weapon` is the display name of the killer's weapon on the same tick, but only for a gunfire kill (`is_gunfire` on the event's item); a grenade, fire or knife kill, or an empty prop, keeps the event's item name (`hegrenade`).
    The killer's weapon on the tick before a gunfire death is the one that fired (a hitscan shot, no switch on the same tick), so no item-to-name table is needed. The contact search stops at the first contact, so the killer's row on that tick may be missing; then the event's item name is kept instead of skipping the duel.
    Both names are cut to the column length (`WEAPON_NAME_MAX_LENGTH = 32`, `VARCHAR(32)` from 008), so an overlong value from a demo never fails the insert and leaves the demo stuck in `processing`.
    Migration 014 commented the columns, 017 the new `killer_weapon` rule; rows parsed before 017 keep `ak47` until the demo is parsed again.
  - Flashed = `flash_duration > 0` on the tick before the death (Parser facts, 1). It also counts a nearly faded flash; T23 decides whether to require more.
  - Missing tick data in a duel window skips **that duel only** (owner, 2026-12-10, T12a; until then it failed the whole demo as `parse_error`). The demo still becomes `ready`, and the duel goes to `skipped_duels`
    with a reason code and the first missing tick, so nothing disappears silently and a later expert panel can show it without cluttering the page. Any row the measurement needs counts (contact search, spawn, shots, hits, the victim's weapon and flash before the death):
    nothing is filled in from neighbouring ticks, because an invented contact or speed would look like a measurement. `tick_gap` = no player has a row on that tick (a server hitch: `ks-vs-mana-m1-dust2.dem` lacks ticks 65583–65632, one of 117 duels skipped);
    `player_missing` = the tick exists without this player. There is no demo-level limit: a demo with most ticks missing becomes `ready` with most duels skipped, and the skipped list says why.
  - The SteamID64 range lives in three languages (migration 006, `SteamId`, `match.py`); `SteamIdRangeConsistencyTest` fails when they differ. The worker needs it to skip bots (ID 0) before the CHECK would refuse the whole save.
- **D12. Hotspot filter and counting (T16, decided by the owner on 2026-12-10).**
  - Defaults: the period is all time, because the seed demos were uploaded on 2026-10-07 and a 30- or 90-day default would hide them (90 days drops them on 2027-01-05, possibly before the demo);
    the map is the user's first map by name, and a map the user has no demos on falls back to it, as other unknown filter values do (an old link still opens the page). No map at all gives an empty report.
  - One query returns every (cell, level) of the filtered deaths, most deaths first with the cell as a fixed tie order; the service takes the first `HotspotService::TABLE_LIMIT` (10) for the table,
    and the radar (T21) gets all of them. A map has at most a few hundred cells, so a separate `LIMIT` and a `countSpots` query would cost more than they save.
  - The cause meters ignore the issue filter: with it they would always show 100 % of the chosen issue. Shares are of all filtered deaths, undiagnosed ones included, so they may add up to less than 100 %.
    The rule sits in the type: `HotspotRepository::causeCounts()` has no issue parameter.
  - A spot's main issue is `mode() WITHIN GROUP (ORDER BY primary_code)`: the most frequent primary diagnosis, NULLs skipped, a tie goes to the first code by name.
    Known weakness: a 4-death spot with four different causes shows "crossfire 25 %", and a tie can put a lower severity first. T24 counts ties on real demos and decides (keep, severity wins, or "mixed").
  - Calibration and the radar image paths come from `MapRepository::findByName()`; the hotspot SQL does not read `maps`. The repository takes plain `?int $days, ?DiagnosisCode, ?Side`
    instead of `HotspotFilter`, so `App\Repository` never imports a service class. A spot's radar point is the centre of its cell (`HotspotGrid::centre()`, D7) projected by `RadarProjection`.

## Scheduled jobs *(planned)*

| Job | When | What | Safe to re-run because |
|-----|------|------|------------------------|
| clean raw demos | daily | deletes `.dem` files of processed demos older than N days, keeps the parsed data | skips demos already marked as deleted |
| requeue stuck demos | every 10 min | returns demos stuck in processing to pending | only touches rows past the timeout |
| clean expired resets | daily | removes expired password-reset tokens | deleting nothing is fine |
| weekly summary | Mondays | e-mails opted-in users their top hotspots | records the send in `cron_runs`, skips users already sent this week |

Each run is logged in `cron_runs`.

## Open technical questions

- **`bot_place` accuracy and height offset:** checked in CS2 on de_mirage (2026-11-12): works, no correction needed. Bot feet vs target height: crate 0.1, plank on a crate 0.1, flat ground 1.5, stairs 3.7 units (the hull rests on the higher step). Horizontally the bot lands under the crosshair; the theoretical error is about 3 units, because pitch stops at 89°. Open: which way the placed bot faces. `setpos_player` and `ent_setang` exist but were not needed. `getpos` inside the same `.cfg` still prints the old position, so measure by hand afterwards.
- **Writing into the CS2 folder:** Chrome may block writing to the Steam folder; the fallback is a normal download.