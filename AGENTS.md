# AGENTS.md — DuelLab

<!-- Canonical instructions for every AI coding agent. Claude Code loads this file through CLAUDE.md.
     Describe the code as it is; planned work gets one line in "Roadmap" until it is built.
     If the code and this file disagree, fix this file in the same change. -->

## Project

DuelLab is a web app for Counter-Strike 2 players. A user uploads a match demo (`.dem`), a worker parses it,
the app finds the duels the user lost, diagnoses why, and generates practice scenarios exported as a CS2 config file (`.cfg`).
Today the pipeline runs as far as "upload, queue, the worker stores the players, lost duels and diagnoses", and `/demos`, `/demos/{id}` and `/hotspots` show them with a canvas radar; training sets and the `.cfg` export come with M5.

Graded university course project (Politechnika Krakowska), built lab by lab:
- **No frameworks.** Routing, controllers and views are our own code.
- **The owner must explain every line at the demo.** Prefer small, readable changes; clever ones are acceptable with an explanation.
- **Build only what the current task needs.** Don't scaffold Roadmap items ahead of time.

## Current state (after M3: demo upload and worker, production files ready; M2: accounts; lab 5: light and dark theme)

- The training and admin pages render hard-coded mock data defined in the controllers; their tables come
  with later milestones. `/hotspots` is real (T20): `HotspotController` reads `?map=&days=&issue=&side=` through `HotspotService::filterFor()` → `HotspotFilter::fromQuery()` (shared with `GET /api/hotspots`; map options = `DemoService::mapNamesFor()`, default the first by name among maps with a tracked death, else the first owned map; period 7/30/90/all, default all; issue `all` or a `DiagnosisCode` (`issue.<code>`); side `both|ct|t`; unknown values fall back, an array → 400) and renders `HotspotService::reportFor()` (`PdoHotspotRepository` over `v_death_hotspots`, calibration from `PdoMapRepository`): every spot (with its main issue) in the "All spots" list under the radar, the first `TABLE_LIMIT` (10) in the table labelled `hotspots.spot` ("Zone (cx, cy)", plus "lower level" for level 1), and the cause meters (they ignore the issue filter). The radar is the T22 canvas (below, JavaScript); the table's spot names are buttons that highlight the spot on it, "Train" a disabled button until M5; no map → `hotspots.empty.no_demos`, no duels for the filter → `hotspots.empty.no_duels`. `/demos` and `/demos/{id}` read the logged-in user's demos from `demos` through `DemoService`. `/demos` is real (T19): the cards are `DuelService::statsFor()` over all the user's `ready` demos, whatever the filters (no data → zeros and `demos.stats.top_issue_empty`; the issue name is `issue.<DiagnosisCode>`), the score column is the tracked player's `own:enemy` (`DemoService::trackedPlayersFor()`, one query over `v_tracked_players`), the lost-duels column one grouped count (`DuelService::lostCountsFor()`, `v_tracked_duels`); both show — without a tracked player. `?outcome=win|loss` filters in SQL on that score (`App\Model\Outcome`; a draw or no tracked player is neither, shown only under `all`), combined with `?map=`. `/demos/{id}` is real (T18): the tracked player's duels through `DuelService` (`?duel=<id>` via `Query::optionalInt()`: not digits → 400, not in this demo's list → 404), each diagnosis as `diagnosis.<code>` with the measured value next to the threshold, non-trainable duels disabled with the reason, "repeats N×" (`DuelService::repeatsFor()`, only N ≥ `MIN_REPEATS` = 2, `demo.repeats`), and a header with rounds, the tracked player's score (`trackedPlayerFor()`, read through `v_tracked_players`) and the match duration in minutes; the training-set button is disabled until M5. Below the duel list a collapsed `<details>` panel (only when the demo has skipped duels) gives the count of all players' `skipped_duels` and lists the tracked player's (round, `skipped.reason.<code>`, the first missing tick; T18a, one query over `v_tracked_players`). When nobody is tracked (`Tracking::NoSteamId` or `NotInDemo`) the page shows "Which player are you?" with a form posting to `POST /demos/{id}/player` (`choosePlayer`, `User`: `steam_id` not a SteamID64 → 400, a player not in the demo or someone else's demo → 404, success 303 back); once a player is tracked the section is gone. `/demos?map=` filters on real data. The list is ordered newest upload first. The header shows the logged-in user from the database: every page controller gets `CurrentUser` through a factory and passes `'user' => $this->currentUser->user()`.
- Login works against the database: `GET /login` (`SecurityController::login`) shows the form, `POST /login` (`authenticate`) checks it
  through `AuthService`. Success: `session_regenerate_id(true)`, `user_id` in the session, a new CSRF token, 303 to `/demos`.
  Failure: the form again with status 422, one generic message and the e-mail kept. An e-mail over 254 characters or a password
  over 72 bytes (bcrypt's limit) fails without a query. The session key is `CurrentUser::SESSION_KEY` (`user_id`).
- Registration: `GET /register` (`SecurityController::register`) and `POST /register` (`createAccount`) through
  `AuthService::register()`, which holds every rule (e-mail, name 3–32, password 8 characters to 72 bytes, matching confirmation, an optional Steam ID through `SteamId::fromOptionalInput()`, error code `steam_<code>`)
  and returns error codes per field; the template translates them (`register.error.<code>`). Errors: 422 with the form, e-mail, name and Steam ID kept.
  Success and a taken e-mail both end with 303 to `/login?registered=1` (no account enumeration); the role is always USER.
  `PdoUserRepository::create()` turns SQLSTATE `23505` into `App\Repository\DuplicateEmail`; there is no `SELECT` before the `INSERT`.
- Account settings: `GET /account` (`AccountController::show`, `User`) shows the saved Steam ID and a form posting to `POST /account/steam` (`changeSteamId`, `User`),
  which goes through `AccountService::changeSteamId()` (a SteamID64 or a `/profiles/<id>` link; empty clears it). Success: 303 to `/account?saved=1` (notice only for `1`);
  an invalid ID: 422 with the typed value and the `register.error.steam_<code>` message (one set of texts for both forms). The user's name in the header's user chip links to `/account`.
  The Steam ID is unverified and not unique (D2). While the account has no Steam ID, `/demos` (above the stats) and `/demos/{id}` (above "Which player are you?") show the banner `partials/steam-id-banner.html.php` (`banner.steam_id.*`, a link to `/account`, not dismissible).
- `POST /logout` (`SecurityController::logout`, the form in the header) runs `Session::destroy()`: empties the session data,
  expires the cookie with the same parameters, `session_destroy()`, then 303 to `/login`. The old session id is dead afterwards.
- Every route declares who may open it: the required last argument of `get()`/`post()` is an `App\Http\Access`
  (`Anyone`, `Guest`, `User`, `Admin`). After a route matches and before its controller is built, `Routing` calls
  `AccessGuard::check()`: a logged-in user on a `Guest` route (`/login`, `/register`) → 303 `/demos`; a guest on a `User`
  or `Admin` route → 303 `/login` (also for ids that don't exist, so a guest learns nothing about them); a USER on an
  `Admin` route (`/admin`) → 403. `POST /logout` and `/` are `Anyone`; `/` (`SecurityController::home`) redirects to `/demos` or `/login`.
  The guard reads the user through `App\Http\CurrentUser`: the id from the session, then `UserRepository::findById()`, once per request.
  An id whose account no longer exists is removed from the session and the request continues as a guest.
- Every request starts a session (`App\Http\Session::start()` in `public/index.php`, before the database): cookie `duellab_session`,
  `HttpOnly`, `SameSite=Lax`, strict mode, `Secure` only with `SESSION_SECURE=1`. It holds the CSRF token, after login the user id (`int`), and the chosen `locale`.
- Every POST is checked for a CSRF token in `public/index.php`, right after the session starts and before the database
  (`App\Http\Csrf::verifyRequest()`): a missing or wrong `_csrf` field renders the 403 `error` page, also for unknown URLs.
  The token (one per session, `bin2hex(random_bytes(32))`) reaches every template as `$csrfToken` from `View::render()`,
  and every POST form includes `partials/csrf-field.html.php`.
- `public/index.php` opens one `PDO` connection per request (`App\Database\ConnectionFactory` from `DatabaseConfig::fromEnvironment(getenv())`),
  and `SecurityController` uses it through `PdoUserRepository` → `AuthService`. If the database is down, every page renders the `error` page with 503 and the cause goes to `docker compose logs php`.
- Demo layers: `App\Model\Demo` and `DemoStatus`, `App\Repository\DemoRepository` with `PdoDemoRepository` (`findForUser()` with an optional `Outcome`, `findOwned()`, `countForUser()`, `mapNamesForUser()`, and for the demo page `countReadyForUser()`, `countTrackedForUser()` (`v_tracked_players` with `in_demo`, the duels-per-match divisor), `playersFor()`, `trackedPlayerFor()`, `trackedPlayersForUser()` (demo id → tracked `DemoPlayer`, for the list), `trackingFor()` (`App\Model\Tracking`: `Tracked`, `NoSteamId`, `NotInDemo`, from `v_tracked_players`) and `setTrackedPlayer()` (the per-demo override; the player must be in the demo, `users.steam_id` is untouched)), `App\Service\DemoService`.
  Ownership is a condition in the SQL (`WHERE d.id = :id AND d.user_id = :user_id`), so a missing id and someone else's id both end as 404.
- Duel layers (T15, used by `/demos/{id}` since T18 and `/demos` since T19): `App\Repository\DuelRepository` with `PdoDuelRepository` (`findForDemo()`: `v_tracked_duels` with the diagnoses in one `LEFT JOIN` query, rows grouped per duel in PHP; `skippedForDemo()`; `primaryCountsForUser()`: `v_death_hotspots` grouped by `primary_code`; `lostCountsForUser()`: `v_tracked_duels` grouped by demo; `findRadar()` for `GET /api/duels/{id}`: one tracked duel of the user (`v_tracked_duels`, `user_id` in SQL), points with `map_level()`, plus the round's other stored lost duels of every player from `duels` (no teamkills, suicides, bomb or skipped deaths) → `App\Model\DuelRadar`, `RadarPoint`, `RoundDeath`; `DuelService::radarFor()` projects them with the map from `MapRepository::findById()`),
  `App\Service\DuelService` (the duel list, `selectDuel()`: the requested id or null, without one the first trainable duel, `choosePlayer()`, `statsFor()` → `App\Model\DuelStats` with per-match (lost duels / demos with the tracked player in them, `$trackedDemos`), trainable percent and the top issue = most frequent primary diagnosis, as a share of all lost duels; `repeatsFor()` over `App\Repository\PatternRepository` (`PdoPatternRepository::repeatsForDemo()`, T17)).
- User layers: `App\Model\User` and `Role`, `App\Repository\UserRepository` with `PdoUserRepository::findByEmail()` (case-insensitive), `findById()`, `create()`, `updateLocale()` and `updateSteamId()`,
  `App\Service\AuthService::authenticate()` and `register()`, and `AccountService::changeLocale()` and `changeSteamId()`. Routes are registered inside the `try` in `public/index.php`, after the services exist,
  because a controller factory (`fn () => new SecurityController(...)`) captures them when it is created.
- The database schema has `users`, `maps`, `demos`, `demo_players`, `diagnosis_types`, `duels`, `duel_diagnoses` and `skipped_duels` (`database/migrations/001_create_users.sql`, `002_create_maps.sql`, `003_seed_maps.sql` with six maps, `004_create_demos.sql`: status CHECK, `error_code` set exactly when failed, `file_path` `demos/<32 hex>.dem`, user CASCADE, map RESTRICT, partial queue index; `005_relax_demos_worker_rules.sql`: a `ready` demo needs `map_id`, `processed_at` and progress 100 but not `played_at`, which stays NULL because a CS2 demo header has no match date; error codes `invalid_header`, `parse_error`, `unknown_map`; `006_create_demo_players.sql`: `demo_players` keyed `(demo_id, steam_id)`, `demos.tracked_steam_id` (a composite FK to a player of that demo, `SET NULL (tracked_steam_id)`), `rounds_played`, `duration_seconds`, and `users.steam_id` (SteamID64 range CHECK, not unique); the worker writes the players, rounds and duration, PHP reads them and writes only `tracked_steam_id`; `007_create_diagnosis_types.sql`: the six diagnosis codes with a unique `severity`, `trainable` and placeholder `threshold`/`unit` (set together), seeded in the migration, read by the worker (thresholds) and PHP (with the diagnoses); `008_create_duels.sql`: the lost duels of every player, composite FKs `(demo_id, victim_steam_id)` and `(demo_id, killer_steam_id)` to `demo_players` (CASCADE, so the worker stores the players first), `UNIQUE (demo_id, victim_steam_id, death_tick)`, contact, spawn and crosshair offset all NULL together when the killer was never visible, `trainable` a generated column (visible and not flashed) the worker never writes; `009_create_duel_diagnoses.sql`: `(duel_id CASCADE, diagnosis_type_id RESTRICT)`, `measured_value` ≥ 0 and NULL only for types without a threshold; 008 and 009 are written by the worker and read by PHP (`PdoDuelRepository`, the views)); views read by `PdoDuelRepository` and `PdoDemoRepository` (T15; hotspots in T16): `010_create_view_v_tracked_duels.sql` (the duels of the tracked player of each `ready` demo with `user_id`, `map_id`, `uploaded_at`; since 016 it joins `v_tracked_players`; neither ID set = no rows; explicit column list) and `011_create_view_v_death_hotspots.sql` (one row per tracked duel with its 256-unit cell, the literal tied to `HotspotGrid::CELL_SIZE`, side, trainable and the highest-severity `primary_code`, not aggregated); `012_add_map_levels.sql`: `maps.lower_level_max_z` (de_nuke −495, NULL = one level) and `lower_radar_image_path` (needs the limit), and `v_death_hotspots` gets `level` at the end (1 below the limit, else 0, D10); `013_set_radar_images.sql`: the six `radar_image_path` values and de_nuke's `lower_radar_image_path`, relative to `public/` (the bundled lossless WebP files in `public/images/radars/`, from the game files); `014_comment_duel_weapons.sql`: only the comments of `victim_weapon` (display name, `AK-47`) and `killer_weapon` (item name, `ak47`), D11; `015_create_skipped_duels.sql`: the lost duels the worker could not measure for missing tick data (`reason` `tick_gap` or `player_missing`, `missing_tick`), same key and player FKs as `duels`, written by the worker, read by `PdoDuelRepository::skippedForDemo()` for the demo page's panel (T18a); `016_create_view_v_tracked_players.sql`: one row per `ready` demo with the tracked `steam_id` and `in_demo`, the only home of "who is me", `COALESCE(demos.tracked_steam_id, users.steam_id)`, and `v_tracked_duels` replaced to join it (same columns); `017_comment_duel_killer_weapon.sql`: `killer_weapon` becomes the display name for gunfire kills (the worker reads the killer's `active_weapon_name`), the item name otherwise or when the killer's row is missing; `018_create_function_map_level.sql`: the SQL function `map_level(z, lower_level_max_z)`, the only home of D10's level rule, called by `v_death_hotspots` (replaced, same columns) and `PdoDuelRepository::findRadar()`; only `PdoDemoRepository` reads `demos`; only `PdoUserRepository` reads and writes `users`, called by `POST /login`, `POST /register`, `POST /locale` and `POST /account/steam`.
  `database/seeds/demo_accounts.sql` inserts two demo accounts (invented Steam IDs, set only when the account is inserted, so a cleared ID stays cleared) and four demos (ready/failed only, fake paths), the ten players of each ready demo, 25 duels (22 of the tracked players, two of them on de_nuke's lower level, 3 of nightowl's teammates that the view leaves out) and their diagnoses, all found by `file_path`, not by id; `bin/migrate.php` runs it only when `APP_ENV=dev` (`ON CONFLICT DO NOTHING`,
  so it can be re-run by hand). It holds only bcrypt hashes; the demo password is in the README.
- PHPUnit 12 is installed as a dev dependency and configured in `phpunit.xml` (suite `tests/Unit`, fails on warnings,
  notices and deprecations). `tests/Unit/RoutingTest.php` covers the router (static, `{id}`, method, query string,
  route order, invalid controller, controller factories, the access check before the controller) through the fixtures `SpyController` and `InjectedController` in `tests/Unit/Fixture/`; `tests/Unit/Http/QueryTest.php`
  covers reading query parameters (`optionalInt()` for ids); `SessionTest.php` covers session access on a plain array and parsing `SESSION_SECURE`; `AccessGuardTest.php` covers every access level for a guest, a USER and an ADMIN; `CurrentUserTest.php` covers reading the user from the session id; `CsrfTest.php` covers the token and the POST check; `HttpExceptionTest.php` and `RedirectTest.php` cover status codes and local-only redirect targets; `ApiPathTest.php`, `JsonResponseTest.php`, `RequestSizeGuardTest.php` and `UploadedFileTest.php` cover the JSON API and the upload input;
  `tests/Unit/Model/SteamIdTest.php` covers accepted Steam IDs and profile links and every rejection code (`not_numeric`, `out_of_range`, `vanity_url`, `not_a_steam_link`, also foreign hosts that contain `steamcommunity.com`);
  `tests/Unit/Database/DatabaseConfigTest.php` covers reading the `DB_*` variables and the DSN;
  `MigrationPlanTest.php` the choice of pending migration files, `tests/Unit/EnvironmentTest.php` `APP_ENV`;
  `tests/Unit/Service/AuthServiceTest.php` covers login checks and registration rules, `AccountServiceTest.php` the stored language and Steam ID, against the in-memory double `Fixture/InMemoryUserRepository.php`; `DemoServiceTest.php` covers listing, the map filter, the owner check, map names and the status payload against `Fixture/InMemoryDemoRepository.php` (not the outcome filter: an SQL rule, the fake throws `LogicException` for it); `DuelServiceTest.php` the duel selection, the player override, the stats sums, the repeats and the radar projection against `Fixture/InMemoryDuelRepository.php`, `tests/Unit/Model/DuelStatsTest.php` the averages (per match over the tracked demos) and the top issue (the SQL rules, who is tracked, the outcome and ownership, are checked on the seed, not with fakes); `HotspotFilterTest.php`, `HotspotServiceTest.php`, `HotspotGridTest.php` and `RadarProjectionTest.php` the hotspot filter, report, cells and projection; `Model/DiagnosisCodeTest.php` and `SteamIdRangeConsistencyTest.php` that the enum and the Steam ID range match the migrations (and the worker); `DemoUploadServiceTest.php` covers every upload rule against `Fixture/FakeDemoStorage.php` and the small `.dem` fixtures.
  The Python worker has its own pytest suite in `worker/tests/` (no database), run in the `test` stage of `worker/Dockerfile` (see Commands).
- JavaScript is plain ES modules in `public/js/`, loaded by the footer partial: `theme.js`; `api.js` (the only code that calls `fetch`: same-origin cookie,
  `X-CSRF-Token` from `<meta name="csrf-token">`, JSON read only for `application/json`, always resolves to `{ok, status, code, data}`; status 0 + code `network` when there was no answer);
  `demo-upload.js` (the upload form posts to `POST /api/demos` without a reload, disables the button while sending, checks extension and size first, shows messages in a `role="status"` element (an error takes focus; 401 and 403 both read as "session expired"), refocuses the file input after a success);
  `demo-status.js` (polls `GET /api/demos/{id}/status` with `setTimeout` every 3 s for rows still `pending`/`processing`, also those present at page load; stops at ready/failed, on 401/403 shows "session expired",
  retries network errors and other failed answers (except 401/403/404) every 10 s up to 5 times, each status request has a 10 s timeout, waits while the tab is hidden). All texts come from `$t` through `data-*` attributes and are inserted with `textContent`.
  `radar.js` (T22, D6): the `<canvas>` of `partials/radar.html.php` inside a `[data-radar]` element (`hidden` until the script runs, so without JS only the lists show: the whole `<section class="duel-radar">` with its heading and weapons line on the demo page, the figure on `/hotspots`), fed by `GET /api/duels/{id}` or `GET /api/hotspots` + the page's own query string;
  map image (a failed load is not cached) or, without one, a plain grid; backing store × `devicePixelRatio`, redrawn by a `ResizeObserver`, a `MutationObserver` on `data-theme` and a `matchMedia('(resolution: Ndppx)')` listener re-registered on each pixel-ratio change; colours are the `--radar-*` tokens (both theme blocks) read with `getComputedStyle`;
  one level at a time, the level buttons only when `map.lowerImage` is set (D10). Demo page: opens on the death's level, the death cross drawn last; a duel link click refetches and redraws, `history.pushState` keeps `?duel=` shareable, `popstate` redraws; a click on the same duel reloads only after a failed load;
  the heading above the canvas is copied from the clicked list item, and each item carries its own metrics (and "lower level"), so nothing duel-specific is rendered only for the selected duel. The selected item is `.duel-item[aria-current="true"]`; after a load the `role="status"` element says which duel is shown (`demo.radar.shown` from the item's `data-radar-announcement`).
  Hotspots: area ∝ deaths, colour = main issue (`--radar-issue-<code>`, else `--radar-neutral`), the circle-size legend in the `figcaption`; hover, focus or click on a table row's spot button rings the spot (click pins it, `aria-pressed`). Loading and errors (404, network, 401/403 "session expired") go to the `role="status"` element; an error hides the canvas.
  Without JS the plain form still posts `POST /demos`. The theme: an inline anti-FOUC script in the header partial picks `data-theme` on `<html>`
  (saved `localStorage` `theme`, else `prefers-color-scheme`), and the module `public/js/theme.js` wires the Theme button.
  A switch cross-fades once via the View Transitions API (instant without support or with `prefers-reduced-motion`).
- Upload: `POST /demos` (`DemoController::upload`, `User`) reads `$_FILES['demo']` into `App\Http\UploadedFile` (a `demo[]` array → 400) and hands it to
  `DemoUploadService::upload()`, which returns an `UploadResult` (the new demo id, or one error code from `DemoUploadService::ERROR_CODES`; `upload.error.<code>`: `file_too_large`, `file_empty`, `no_file`, `upload_failed`,
  `bad_extension`, `bad_type`, `invalid_header`, `too_many_active`). Checks in order: PHP's `UPLOAD_ERR_*`, size 1 byte to 300 MB (`MAX_BYTES`, the one source of the limit),
  extension `.dem`, `finfo` MIME type `application/octet-stream` (the format has no libmagic signature, so it only rejects obvious other types), the first 8 bytes `PBDEMS2\0`
  (the real check), and at most 3 demos `pending` or `processing` per user. Then the file goes through `DemoStorage` (`LocalDemoStorage`: `move_uploaded_file` to
  `storage/demos/<bin2hex(random_bytes(16))>.dem`, `storage/` at the repo root, outside `public/`, created on first use) and only afterwards `INSERT INTO demos (user_id, file_path)`
  (`pending`, path `demos/<hex>.dem`); if the insert fails the file is deleted, so the worker never sees a row without a file. Success: 303 `/demos?uploaded=1` (notice from a whitelist);
  an error: 422 and `/demos` again with the message. Limits in three layers: nginx `client_max_body_size 320m` > PHP `post_max_size 310M` > `upload_max_filesize 305M` > 300 MB in the service,
  so the app, not nginx, answers for everything up to 320 MB. A body larger than `post_max_size` empties `$_POST`, so `RequestSizeGuard` in `public/index.php` compares `CONTENT_LENGTH`
  with it before `Csrf::verifyRequest()` and throws `PayloadTooLarge` (413); only a body above 320 MB gets nginx's own 413 page. `display_startup_errors = Off` in `docker/php/duellab.ini`,
  because PHP's "POST Content-Length exceeds the limit" warning would otherwise be printed before the session starts.
- The queue and the worker: a demo goes `pending → processing → ready | failed`. The worker (`worker/`, `DemoQueue.claim()`) takes the oldest `pending` row in a short transaction
  (`SELECT … FOR UPDATE SKIP LOCKED`, then `UPDATE … 'processing'`, committed at once), so two workers never get the same demo. It parses outside the transaction (`HeaderReader`:
  the `PBDEMS2\0` magic and the file-info offset, then `demoparser2` `parse_header()` for the map), then the whole demo (`DemoReader.read_duels()`) and the diagnoses (`diagnose()`, thresholds loaded per demo by `ThresholdCatalog`).
  `DuelStore.save()` writes the result in one transaction: delete the demo's duels and skipped duels, upsert its players (`ON CONFLICT DO UPDATE`, so a manual `tracked_steam_id` survives a re-parse), delete players no longer in the parse,
  insert duels, diagnoses and skipped duels (a duel whose window lacks tick data is skipped, not the demo: `duels.MissingTickData`, D11), then `UPDATE … 'ready' … WHERE status = 'processing'` with `rounds_played` and `duration_seconds`; 0 rows rolls everything back (`psycopg.Rollback`).
  Progress is coarse: 0, 10 (file checked), 50 (header read), 80 (duels read), 100 (`ready`). `played_at` stays NULL because a CS2 header has no match date.
  Error codes: `invalid_header` (not a demo), `parse_error` (truncated, unreadable, parser failure), `unknown_map` (the map is not in `maps`); each has a `demos.status.failed.<code>` pair in both catalogues
  and a new code needs a migration (the `error_code` CHECK) and those keys. The worker polls every 3 s (`POLL_SECONDS`), stops cleanly on SIGTERM and reconnects to the database every 5 s when the connection drops.
  A worker killed mid-demo leaves it `processing`: nothing takes `processing` rows until the M6 requeue job (by hand: `UPDATE demos SET status = 'pending', progress = 0 WHERE id = … AND status = 'processing'`).
- Production: `compose.production.yaml` (standalone, project `duellab`) runs Caddy (automatic HTTPS) → nginx → PHP-FPM → PostgreSQL plus the worker,
  a named volume `demo-storage` for uploads (php read-write, worker read-only) and only Caddy (and the database on `127.0.0.1`) publishing ports. The files are ready and the stack runs locally with `DOMAIN=localhost`,
  and the procedure for a server is `docs/deployment.md`. **No live deploy is planned:** the instructor accepts the app running locally in Docker on localhost, so the submission is the development stack
  (`docker compose up`); the production files are an optional extra (`docs/roadmap.md` → Decisions).
- Other forms in the templates (`/admin/maps`, delete demo, ...) post to routes that don't exist yet, so with a valid token they get 404.
- `/` only redirects (see route access); `/demos` is "My demos"
  (stats, quick upload, table filtered by `?map=` and `?outcome=`). Unknown URLs render the `error` page (404) with the shared partials;
  a malformed query parameter (`?map[]=x`) renders it with 400. Every error status comes from a thrown `HttpException`
  rendered in one place; `Forbidden` (403) is thrown by the CSRF check and by `AccessGuard`; `PayloadTooLarge` (413) by `RequestSizeGuard`; `Unauthorized` (401) by `AccessGuard` on `/api/*` only; `Redirect` is used by `AccessGuard`, `/`, `POST /login`, `POST /register`, `POST /logout` and `POST /locale`. `ServiceUnavailable` (503) covers a failed database connection.
- JSON API (`/api/*`): `ApiPath::matches()` decides by the path prefix `/api/`, once per request in `public/index.php`; that flag goes to `AccessGuard`
  (a guest gets `Unauthorized` 401 instead of a 303 to `/login`) and to the `catch`, which answers every `HttpException` there (also 400, 403, 404, 413, 503, and an unknown `/api/...` path or `/api/demos/abc/status`)
  through `App\Http\JsonResponse` instead of the HTML error page. Success: `{"data": {...}}`; error: `{"error": {"code": "not_found", "status": 404}}` (a code, never translated text).
  Headers: `Content-Type: application/json; charset=utf-8`, `X-Content-Type-Options: nosniff` (`Cache-Control: no-store` comes from the session).
  `GET /api/demos/{id}/status` (`App\Controller\Api\DemoStatusController`, `Access::User`) returns `status`, `progress`, plus `errorCode` when `failed` and `map` when `ready`;
  someone else's or a missing demo is 404 (`DemoService::statusFor()`).
  The radar API (T21, for the T22 canvas; shapes in README → API radaru): `GET /api/duels/{id}` (`Api\DuelController::show`, `DuelService::radarFor()`; a foreign, missing or untracked player's duel → 404) and
  `GET /api/hotspots?map=&days=&issue=&side=` (`Api\HotspotController::index`, the page's `filterFor()` and `reportFor()`, so the numbers equal `/hotspots`; all spots, the applied `filter`), both `Access::User`.
  Points are 0–1 fractions from `RadarProjection` with a `level`, never world units; the map part (`App\Http\RadarMap`) gives image URL paths (`/` + the `maps` path) and `lowerImage` (null = one level).
  `POST /api/demos` (`App\Controller\Api\DemoUploadController::create`, `Access::User`) answers 202 `{"data": {"id", "status"}}` through `JsonResponse::sendAccepted()`,
  or 422 `{"error": {"code", "status": 422}}` through `JsonResponse::sendRejected()` (the code is an upload error code). A POST under `/api/*` is checked like every POST; the token may come in the `_csrf` field or the `X-CSRF-Token` header.
- Translations: `lang/pl.php` and `lang/en.php` are flat arrays of dotted keys (`login.title`) whose values are ICU MessageFormat
  patterns; `App\I18n\Translator` formats them with `MessageFormatter` (extension `intl`) and `View::render()` passes it to every
  template as the closure `$t('key', ['name' => value])`, next to `$e` and `$lang`. Syntax used: `{name}`,
  `{count, plural, one {…} few {…} many {…} other {…}}` (Polish has three integer forms, English `one`/`other`),
  `{at, date, ::MMMdHHmm}` (a `DateTimeInterface`), `{value, number}` (decimal comma in Polish). Controllers pass keys, codes and
  parameters, never text (`'pageTitle' => 'demos.title'`, tags as `['crosshair_off', ['degrees' => 14]]`). A missing key throws
  `MissingTranslation`, an invalid pattern a `LogicException`; `TranslatorTest` checks equal key sets and that every pattern compiles.
  The language (`App\I18n\Locale::resolve()`): a valid `locale` in the session wins, else `Accept-Language` (Polish preferred → `pl`,
  anything else or no header → `en`). The PL/EN buttons in the header are a form posting to `POST /locale` (`LocaleController::change`, `Anyone`):
  `locale` must be `pl` or `en` (else 400), it goes to the session and, for a logged-in user, to `users.locale` through `AccountService::changeLocale()`;
  then 303 back to the hidden `return_to` (the page's `$currentPath` from `View`), or `/` when it is not a local path.
  Login copies `users.locale` into the session; registration stores the language the form was filled in. Logout clears it with the session.
  Every page is translated; map callouts, weapons, map names, the game mode and the `.cfg` preview stay as data.

## Stack and services

PHP 8.3 (FPM on Alpine, with `intl` and full ICU data) behind nginx, PostgreSQL 17, plain CSS, Docker Compose for everything; no frontend or CSS libraries.
The demo worker is Python 3.13 (`worker/`). On a server Caddy sits in front of nginx (`compose.production.yaml`).
Composer handles PSR-4 autoloading (`App\Tests\` → `tests/` only in `autoload-dev`) and the dev dependency PHPUnit. Allowed packages when needed: `phpunit/phpunit` (dev), `phpmailer/phpmailer`.
The worker's pinned packages are `demoparser2` and `psycopg[binary]` (runtime), `pytest` (test stage only); `worker/constraints.txt` is the exact `pip freeze` of the runtime image.
Any other dependency, in PHP or Python, needs the owner's approval.

| Service         | Purpose                                                           | Local address (default port, `.env` variable) |
|-----------------|-------------------------------------------------------------------|-----------------------------------------------|
| `server`        | nginx; serves `public/`, passes `*.php` to `php:9000`             | http://localhost:8080 (`APP_PORT`)            |
| `php`           | PHP-FPM; runs `composer install` on start if `vendor/` is missing | —                                             |
| `db`            | PostgreSQL 17                                                     | localhost:5433 (`POSTGRES_PORT`)              |
| `worker`        | Python; claims the oldest `pending` demo, parses it, stores players, duels and diagnoses, sets `ready` or `failed` | — |
| `mailpit`       | catches outgoing e-mail                                           | http://localhost:8025 (`MAILPIT_PORT`)        |
| `pgadmin-wdpai` | pgAdmin                                                           | http://localhost:5050 (`PGADMIN_PORT`)        |

- `docker/php/Dockerfile` has two targets: `dev` (used by compose; `php.ini-development`, PHPUnit) and `prod` (`php.ini-production`, `composer install --no-dev`); shared limits live in `docker/php/duellab.ini`.
- The schema lives in `database/migrations/NNN_verb_object.sql` (three digits); a schema change is a new file, never an edit of an
  applied one. `bin/migrate.php` (`App\Database\MigrationRunner`) runs the files not yet in `schema_migrations`, each in its own
  transaction with its row, under `pg_advisory_lock`; `docker/php/entrypoint.sh` calls it before `php-fpm` starts, and a failure stops the container.
  `docker/db` holds only the database Dockerfile. Every FK gets an explicit `ON DELETE` and a comment saying why. Strategy: `docs/architecture.md` → Migrations.
- Database data lives in the named volume `pg-data`, so it survives `docker compose down` and `up`. Because the volume
  is no longer empty, a new migration still runs on the next `php` start (or `docker compose exec -T php php bin/migrate.php`); `docker compose down -v` (wipes the data) is only for a clean start.
- The `php` service gets only `DB_HOST`, `DB_PORT` (fixed: `db`, `5432`) and `DB_NAME`, `DB_USER`, `DB_PASSWORD` (from the `POSTGRES_*`
  values in `.env`), `SESSION_SECURE` (default `0`) and `APP_ENV` (`dev` default, or `prod`; anything else stops the migration run), as an explicit `environment:` list, not `env_file`. It starts only after the `db` healthcheck (`pg_isready`) passes.
- The `worker` service gets its own explicit `environment:` list (`DB_*` as for `php`, `STORAGE_ROOT=/storage`) and `./storage` mounted read-only; it starts after the `db` healthcheck and restarts unless stopped.
  `POLL_SECONDS` (default 3 s) is read by `config.py` but compose does not pass it. Both compose files set `group_add: ["82"]` (the `www-data` group): `php` creates `storage/demos` with mode `0750`, and the worker runs as uid 1000.
  Known gaps and resources: `docs/architecture.md` → Worker.
- Production services (`compose.production.yaml`): `caddy`, `server`, `php`, `worker`, `db`; no Mailpit or pgAdmin. Variables there use `${VAR:?}`, so a missing one stops `up`. `DOMAIN` is the only variable that exists for production alone (in `.env.example`).

## Commands

```bash
docker compose up --build -d                                   # start
docker compose ps                                              # what is running
docker compose exec -T php php -l path/to/File.php             # syntax check, every changed PHP file
docker compose exec -T php composer dump-autoload              # after changing autoload in composer.json
docker compose exec -T php vendor/bin/phpunit                  # unit tests
docker compose exec -T php php bin/migrate.php                # apply pending migrations (also runs on php start)
docker compose logs -f worker                                  # worker log: demo N: claimed / ready / failed (code)
docker compose up -d --scale worker=2                          # a second worker (the queue gives each demo to one)
docker build -q --target test -t duellab-worker-test worker && docker run --rm duellab-worker-test   # worker tests (pytest)
docker compose -f compose.production.yaml config -q           # validate the production file (needs the variables set)
docker compose logs -f php server                              # logs
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'   # SQL shell
curl -i http://localhost:8080/demos/1                          # check a route and its status code
```

Destructive, ask the owner first: `docker compose down -v`, and plain `docker compose down` once the database holds data you need.

## Layout

```
public/index.php              front controller: registers every route, then dispatches
public/views/*.html.php       page templates, one per page
public/views/partials/        header.html.php (doctype, <head>, top bar, nav), footer.html.php,
                              upload-form.html.php (the one demo upload form; $dropzoneClass picks the look),
                              demo-row.html.php (one table row of the demos list; also the template JS clones),
                              csrf-field.html.php (the hidden CSRF field, included by every POST form),
                              radar.html.php (level buttons, canvas and status of the radar; $radarLabel),
                              steam-id-banner.html.php ("Add your Steam ID", renders itself only when `$user->steamId` is null)
public/css/                   stylesheets, linked by the header partial
public/js/                    browser modules: theme.js, demo-upload.js and radar.js are loaded by the footer partial; demo-upload.js imports demo-status.js; they import api.js
src/Routing.php               App\Routing: get()/post() routes, {param} placeholders, dispatch()
src/controllers/              App\Controller\*: AppController (empty base type the router checks) and one controller per area;
                              `Api/` (`App\Controller\Api\*`): JSON controllers, no `View`
src/View/                     App\View\View: renders a template with $e, $t, $lang and $csrfToken; built once in index.php
src/I18n/                     App\I18n\Locale (pl|en, picks the request language), Translator, MissingTranslation
lang/                         pl.php, en.php: translation catalogues, identical key sets
src/Http/                     App\Http\Query (typed $_GET access), Session (starts the session, typed $_SESSION access), Csrf (token, POST check), HttpException + BadRequest/Unauthorized/Forbidden/NotFound/PayloadTooLarge/ServiceUnavailable
                              (400/401/403/404/413/503), ApiPath + JsonResponse (the `/api/` prefix, JSON output), Redirect (303 to a local path), Access (route levels), AccessGuard (checks them),
                              CurrentUser (the logged-in user from the session id), UploadedFile (one `$_FILES` entry as a value object),
                              RequestSizeGuard (413 before the CSRF check), RadarMap (the map part of both radar payloads)
src/Database/                 App\Database\DatabaseConfig (DB_* variables, DSN), ConnectionFactory (PDO), ConnectionFailed,
                              MigrationPlan (pure choice of pending files), MigrationRunner; App\Environment (APP_ENV: dev|prod)
src/Model/                    App\Model\*: User, Demo (readonly), Role (enum USER|ADMIN), DemoStatus (enum), Duel, DuelContact, DuelDiagnosis, DemoPlayer, DuelStats, DuelRadar, RadarPoint, RoundDeath, Map, Hotspot, SkippedDuel; Tracking, Outcome and SkipReason (enums),
                              Position, ViewAngle, DiagnosisCode and Side (enums; DiagnosisCode holds only the codes, the rest comes from diagnosis_types),
                              SteamId (SteamID64 or profile link → 17 digits; InvalidSteamId carries an error code); no SQL
src/Repository/               App\Repository\*: UserRepository, DemoRepository, DuelRepository, HotspotRepository, MapRepository, PatternRepository (interfaces) and their Pdo* implementations; the only place with SQL
src/Service/                  App\Service\*: AuthService (checks e-mail and password), AccountService (account settings), DemoService (a user's demos), DuelService (a demo's duels, the tracked player, stats, the duel radar),
                              HotspotService, HotspotFilter, HotspotGrid (hotspot report, filter, 256-unit cells), RadarProjection (world → image fractions), DemoUploadService (upload rules), UploadResult (demo id or error code), DemoStorage (interface) and LocalDemoStorage (files under `storage/`); depend on repository interfaces
docker/                       Dockerfiles, nginx/ (nginx.conf, image with a dev and a prod target), php/ (Dockerfile, entrypoint, duellab.ini),
                              caddy/Caddyfile (production HTTPS and body limit), db/ (Postgres Dockerfile)
worker/                       Python worker: Dockerfile (stages base, test, runtime), requirements*.txt, constraints.txt,
                              duellab_worker/ (config, demo_queue, errors, header, maps, geometry, match, duels, demo_reader, diagnosis, duel_store, worker, main), tests/ (pytest)
bin/migrate.php               CLI: applies pending migrations (and the demo accounts when APP_ENV=dev)
database/migrations/          NNN_verb_object.sql, run in name order; database/seeds/ holds dev-only data
docker-compose.yaml           development services
compose.production.yaml       production stack (standalone, not an override); how to run it: docs/deployment.md
storage/                      tracked empty dir (`.gitkeep`, so Docker does not create it as root); uploads go to storage/demos/<hex>.dem (gitignored, outside public/), `demos/` is created by LocalDemoStorage
docs/                         product overview, architecture, roadmap, grading criteria, deployment (server setup, update, restore)
public/AGENTS.md, src/AGENTS.md   extra rules for those folders (this file wins if they disagree)
composer.json                 PSR-4: App\Controller\ → src/controllers/, App\ → src/; dev: App\Tests\ → tests/
phpunit.xml                   PHPUnit config: suite tests/Unit, strict failure flags, source src/
```

## How a request works

nginx → `public/index.php` → `Routing::dispatch()` (method + regex) → `AccessGuard::check()` → `new XController()` → action → `View::render()`
→ template in `public/views/` with the partials. No route matched → `public/index.php` throws `NotFound`.
One `try` in `public/index.php` first opens the database connection, then dispatches. It catches `Redirect` (`Location` + 303),
any `HttpException` and `ConnectionFailed` (as `ServiceUnavailable`) → `DefaultController::error()`,
which sets the status and renders the `error` page. Under `/api/` (`ApiPath::matches()`) the same catch answers through `JsonResponse::sendError()`,
and JSON actions end with `JsonResponse::sendData()` instead of `render()`. Throw before `render()`, otherwise part of the page is already sent.

- **Routes:** `$routing->get('/demos/{id}', DemoController::class, 'show', Access::User);` in `public/index.php`. The `Access` argument
  is required, so no route exists without a decision about who may open it. `{name}` matches digits only,
  is cast to `int` and passed as a **named argument**, so the action parameter must have the same name (`show(int $id)`).
  The first matching route wins; keep `/` last.
- **Controllers** extend `AppController` and are registered by class name (the router does `new $class()`) or, when they
  need collaborators (every page controller needs `View`), by a factory closure (`fn () => new XController($service)`), called only for the matched route. They end with
  `$this->render('<template>', [...])`. Usual variables: `pageTitle` (required by the header), `activeNav`
  (`demos|hotspots|training|admin|account`), `user` (`?App\Model\User` from `CurrentUser::user()`, `null` hides the nav).
- **Missing record:** `throw new NotFound();`. A new status gets its own `HttpException` subclass and a title and lead
  in both catalogues (`error.<status>.title`, `error.<status>.lead`). `Redirect` accepts only a local path (`/…`, not `//…` or `/\…`), against open redirects.
- **Query parameters** are read through `new Query($_GET)` in the controller and accepted only from a whitelist,
  with a default (`HotspotFilter::fromQuery()`). A non-string value (`?map[]=x`) throws `BadRequest` → 400; an unknown value
  falls back to the default. Read the query before `render()`, otherwise part of the page is sent before the error page.

## Conventions

**PHP**
- `declare(strict_types=1);` in every class file and `public/index.php` (templates excluded).
- Type every parameter, return value and property. Classes are `final` by default (`AppController` is the abstract base).
- PSR-12 formatting. Short methods (aim for 20 lines or fewer); names describe responsibility.
- No `die()`, `exit`, `var_dump` or `print_r` in committed code; exception: a `bin/` CLI script ends with `exit(1)` on failure so the caller sees a non-zero status.
- Controllers: no SQL, no HTML strings, no business rules. Mock arrays are the accepted exception for a page until the tables behind it exist.
- No duplicated logic: a query, validation rule or HTML fragment has exactly one home (mock-stage exception:
  the `theme` key check in the header's anti-FOUC script and in `theme.js`, because the first must run before any file loads).
- A new namespace needs a directory that matches it (`App\Repository\` → `src/Repository/`) or an explicit PSR-4 entry like
  `App\Controller\`, then `composer dump-autoload`. Linux (deployment) is case-sensitive.
- Comments explain *why*, not *what*; Polish or English, consistent within a file.

**HTML and CSS**
- Semantic HTML. Every input has a `<label>`, images have `alt`, everything works by keyboard, focus is visible.
- DuelLab pages start with `<?php require __DIR__ . '/partials/header.html.php'; ?>`, put content in `<main>`, and end with
  the footer partial. New nav entries go into `$navItems` in the header partial.
- CSS only in `public/css/`, no inline styles; use the tokens from `variables.css`. Files, in the order the header links them:
  `variables` (tokens) → `base` (reset, elements) → `layout` (top bar, header, nav, footer) → `components` → `demos` (demos page) → `radar` (radar canvas, legend, duel metrics; linked on every page, small)
  → `states` (hover, `:focus-visible`, state classes) → `responsive` (breakpoint `max-width: 48rem`).
  Page-specific styles get their own `<page>.css`, linked before `states.css`.
- Colours only through tokens: `:root` holds the dark (default) values, `html[data-theme="light"]` overrides colour and backdrop tokens only (`--backdrop-image`, `--backdrop-veil`: the page photo in `public/images/` and how strongly it fades into the background).
  A new colour token gets a value in both blocks.
- Every view works at 360 px, 768 px and 1440 px without horizontal scrolling.

**HTTP**
- Status codes: malformed input → 400; not logged in → 401 for `/api/*`, redirect to `/login` for pages; logged in but not allowed → 403;
  missing record → 404; a rejected upload or form → 422 (a response, not an exception); body over `post_max_size` → 413; database down → 503. Today 400, 401, 403, 404, 413 and 503 exist as exceptions (401 only for `/api/*`, which answers errors as JSON): `/demos/abc` matches no route,
  `/demos/0` and unknown ids render the 404 error page, a non-string query parameter renders the 400 one.
- After a successful POST, redirect (Post/Redirect/Get) instead of rendering.

**Tests**
- PHPUnit unit tests in `tests/Unit/`: a valid and an invalid case per behaviour, no database in unit tests (playbook `add-unit-test`).
- Worker tests: pytest in `worker/tests/`, no database (the worker's collaborators are `Protocol`s with test doubles), run in the image's `test` stage; no comments in tests either.

## Security (non-negotiable)

- Output: every dynamic value in a template goes through `$e(...)`, the closure `View::render()` passes to each template
  (`htmlspecialchars`, PHP 8 defaults `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8). Integers may be printed with a `(int)` cast.
  In JS insert text with `textContent`, not `innerHTML`.
- Input: cast and whitelist on the server. The client is never a source of user id or role.
- Every route that changes data needs a CSRF token and a server-side authorization check. The token check runs centrally
  for every POST (`Csrf::verifyRequest()` in `public/index.php`, `hash_equals`, 403 on failure); authorization is the route's `Access` level, checked by `AccessGuard` before the controller (ownership of a record comes with the `demos` table).
  Every POST form includes `partials/csrf-field.html.php`. `/api/*` calls (`fetch`) send the token in the `X-CSRF-Token` header; `Csrf::verifyRequest()` accepts the field or the header, with the same check.
- Passwords only via `password_hash()` / `password_verify()`. SQL only as prepared statements with bound parameters;
  identifiers (sort column, direction) only from a whitelist.
- Sessions: `session_regenerate_id(true)` after login; cookie `HttpOnly`, `SameSite=Lax`, `Secure` in production; logout destroys the session.
- Uploads (`DemoUploadService`, see Current state): size limit, real MIME type via `finfo`, extension whitelist, random file name, relative path in the DB;
  demos must start with the `PBDEMS2` header and are stored outside `public/` (`GET /storage/...` is 404). The database CHECK on `file_path` (`^demos/[0-9a-f]{32}\.dem$`) also keeps the worker's path inside the storage root;
  the worker mounts the storage read-only. A user can have at most 3 active demos; there is no per-user disk quota yet.
- Secrets live only in `.env` (gitignored; also in `.dockerignore`, so it never enters an image layer). New variables go into `.env.example` with a safe placeholder. On a server `.env` is created by hand and never committed.
- Production literals: `APP_ENV: prod` and `SESSION_SECURE: "1"` are fixed in `compose.production.yaml`, never read from `.env` (why: `docs/architecture.md` → Production).
- Known issue: templates sit under the web root, so `GET /views/<name>.html.php` runs a template without data and prints
  a PHP warning and stack trace with server paths (`display_errors` is on in the dev image; the prod image has it off and logs errors instead). Fixing it for dev changes nginx or the layout: ask the owner.

## Roadmap (not built yet)

Don't scaffold these ahead of time. The change that builds an item moves its rules into the sections above.

- Database: the remaining tables from `docs/architecture.md` (training sets and their items, password resets, cron runs); Mermaid ERD in the README and a full export in `database/duellab.sql`.
- Training sets and the `.cfg` export (M5) with the same layers (Controller → Service → Repository interface).
- Uploads of map radar images, `cron` jobs (including requeueing stuck `processing` demos), e-mail through PHPMailer and Mailpit.

## Domain glossary

- **Demo:** a recorded CS2 match (`.dem`). **Tick:** one game update, 64 per second.
- **Lost duel:** the tracked player was killed by an enemy. **Trainable:** the killer was visible before the death and the player was not flashed.
- **Diagnosis:** why a duel was lost (`crosshair_off`, `moving_shot`, `slow_reaction`, `flashed`, `not_visible`, `crossfire`).
- **Scenario:** a reconstructed duel (player spawn + bot position). **Training set:** an ordered list of scenarios exported as `.cfg`.
- **Hotspot:** a map area where the player loses duels repeatedly. **Radar calibration:** `pos_x`, `pos_y`, `scale` of a map.

## Skills (task playbooks)

Canonical files: `.agents/skills/<name>/SKILL.md`. Any agent: when a task matches a row below, read that file first and follow it.
A new playbook is added in the change that builds the area it covers.

| Skill       | Use when                                                     |
|-------------|--------------------------------------------------------------|
| `add-route` | adding or changing a page, form endpoint or controller action |
| `add-unit-test` | writing, extending or fixing PHPUnit unit tests              |
| `db-change` | a new or changed table, column, constraint, index, view or seed data |
| `cs2-duel-scenarios` | parser output, duel detection, diagnosis rules, hotspots, radar or `.cfg` export |

## Working rules for agents

- Read the relevant code before editing. Change only what the task needs; don't reformat or rename unrelated code.
- **Ask before:** adding a dependency; starting a Roadmap item; rewriting `src/Routing.php`, `AppController`, `docker-compose.yaml`
  or the Dockerfiles (propose a diff and explain it instead); moving files to a new layout; any destructive command
  (`docker compose down -v`, deleting data, `git reset --hard`, force push).
- **Never:** read or print `.env`; commit secrets; edit `vendor/`; weaken escaping, CSRF or authorization, not even "temporarily"; commit or push unless asked.
- Git history is graded: one logical change per commit, imperative message with a scope, e.g. `feat(css): add hover and focus-visible states`,
  `chore(docker): ...`. Never one big catch-all commit. Work happens directly on `main` (no feature branches);
  every commit still starts with a type (`feat`, `fix`, `chore`, `docs`, `refactor`, `style`, `test`) and a scope.

## Definition of done

1. `php -l` passes for every changed PHP file.
2. Route changes: the URL returns the expected status (`curl -i`); non-numeric and unknown ids return 404.
3. Changed UI checked at 360/768/1440 px and by keyboard.
4. README updated if behaviour, routes or setup changed.
5. Final message: changed files (`git diff --stat`), what was verified, and what the owner should check by hand.
   Before each file's diff, say in one sentence why the change is made and, very briefly, what would break without it.
