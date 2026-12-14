# DuelLab: M4 TODO (analysis, weeks 5–7)

Based on `origin/main` at `eadd529` (2026-12-01, "after closing M3"); the local repo was fast-forwarded to it on 2026-12-02. Exit criteria from `roadmap.md` (M4):
lost duels, diagnoses that show the measured value next to the threshold,
a Hotspots page backed by a database view, a radar view, and a pattern check on 10 own demos.

How to use this file:
- Work top to bottom. One task = one agent session = one or a few small commits. Tick the box when "Done when" holds.
- Start every agent session with: "Read `AGENTS.md`, `docs/todo-m4.md` and the skill named in the task. Do task T<n> only."
- **[ASK]** = the agent proposes a diff and waits for the owner (schema, `docker/`, `compose*.yaml`, `src/Routing.php`, new dependency).
- Commit format `type(scope): imperative message`, directly on `main`, e.g. `feat(db): add duels table`.
- Conventions that already exist and must be followed (details in `AGENTS.md`):
  layers `controller → Service → Repository interface → Pdo…Repository`; models are `final readonly` classes in `src/Model/`;
  controllers are built by factory closures in `public/index.php` and every route declares an `Access` level;
  errors are thrown `HttpException`s (`NotFound`, `BadRequest`, …); migrations are `database/migrations/NNN_verb_object.sql`
  (next free number: **019**) with an explicit `ON DELETE` and a `COMMENT` per foreign key; controllers pass translation *keys*,
  never text, and every key goes into **both** `lang/pl.php` and `lang/en.php` (`TranslatorTest` checks they match);
  JavaScript only through `public/js/api.js`; PHPUnit tests use `tests/Unit/Fixture/InMemory…` fakes, no database, no comments in tests (skill `add-unit-test`).

---

## Phase 0: sync and housekeeping

### T0. Bring the local repo up to date
- [x] Done 2026-12-02: local `main` was 41 commits behind and is now fast-forwarded to `origin/main` (`eadd529`). `docs/roadmap.md` is the origin version plus your
  local "Pending decisions" (hosting) section, which was not on origin; that change is uncommitted, so commit it (`docs(roadmap): add pending hosting decisions`) or drop it.
- [x] Done 2026-12-02: roadmap committed as two changes (`7cdaaaf` hosting decisions, `98e8fe1` Steam ID and skill-based thresholds ideas).
- [x] Done 2026-12-02: stack up, migrations 001–005 applied; PHPUnit **252 tests green**, worker pytest **44 passed**.
  Gotcha: the local `vendor/` was an October leftover with `autoload.php` but no packages, so the entrypoint (it only checks `autoload.php`) skipped `composer install`
  and `vendor/bin/phpunit` was missing; fixed by hand with `docker compose exec -T php composer install`.
- [x] Done 2026-12-02: logged in as `nightowl@example.com` (303 → `/demos`); `/demos`, `/demos/1`, `/hotspots` → 200; `/demos/abc`, `/demos/999999` → 404; guest `/demos` → 303 `/login`.
- **Done when:** the app runs, both test suites are green, `git status` is clean except this file.

### T1. The live deploy: dropped
- [x] Dropped 2026-12-02: the instructor accepts the app running locally in Docker on localhost, so the submission is the development stack (`docker compose up`).
  No server, DNS or public URL. The production files stay as an optional extra. Recorded in `roadmap.md` → Decisions, `criteria.md` item 36, AGENTS.md and README.

### T2. Restore the playbooks M4 needs
- [x] Done 2026-12-02: `db-change` (`aa3e54c`) and `cs2-duel-scenarios` restored, rewritten to the code and D1–D9, listed in AGENTS.md and CLAUDE.md.
- [x] Follow `CLAUDE.local.md` → "Draft playbooks": restore `db-change` and `cs2-duel-scenarios` now, `security-check` at T25.
  Update each to the real code (migrations are in `database/migrations/`, not `docker/db/` or `database/init/`; models, not `Domain/`; Python worker), keep the
  description identical in `.agents/skills/` and `.claude/skills/`, add a row to the AGENTS.md Skills table and the CLAUDE.md bullet. One commit per skill.
- **Done when:** both skills load and the tables list them.

---

## Phase 1: spike and decisions

### T3. Spike: what can `demoparser2` 0.41.4 give us?  (no production code)
- [x] Done 2026-12-03 on two ESL demos (Mirage, Ancient): answers in `architecture.md` → "Parser facts for M4", scripts in `worker/spike/` (gitignored).
  Visibility: **yes**, `approximate_spotted_by` (line-of-sight radar flag); it replaces the field-of-view rule in D3 (owner, 2026-12-03). `player_blind` does not exist (use `flash_duration`); the header has no duration.
- With 1–2 of your own demos in a scratch script (not committed, or under `worker/spike/`), answer and write down in `architecture.md` → "Parser facts for M4":
  1. Events and fields: `player_death` (attacker/victim ids, weapon, headshot, tick), `weapon_fire`, `player_hurt`, `player_blind`/flash duration, `round_start`/`round_end`, team scores.
  2. Per-tick props via `parse_ticks`: position `X/Y/Z`, `pitch`, `yaw`, velocity (or speed), flash duration, **spotted/visibility flags if they exist**, active weapon, team/side.
  3. Peak memory and time on a normal demo (the docs estimate about 2× the file size, up to 1.4 GiB) and on the biggest one you have.
  4. How to get the demo's final score and the number of rounds, the match duration (does the header or file info expose playback ticks, or is it `(last round_end tick − first round_start tick) / 64`?), and the player list (steamid, name, team).
- **Done when:** each of the four has an answer with a code snippet; the visibility question has a yes/no.

### T4. Record the decisions  (write into `architecture.md`, delete the question from "Open technical questions")
- [x] Done 2026-12-03: `architecture.md` → "Decisions for M4" (D1–D9, D8 with the duration formula from T3); "Data model" updated (`demo_players`, Steam ID columns, `diagnosis_types` thresholds, the two views);
  "Where diagnosis runs" and "Visibility data" removed from the open questions; worker memory left open until T12.
All nine were decided with the owner on 2026-12-02. This task is only copying them into `architecture.md` (and deleting the answered questions there).

- [x] **D1. Where diagnosis runs: decided, the Python worker.** The worker is the only writer after parsing, and "ready" must be atomic with the duels, so the rules run there, in one module `diagnosis.py`.
  Thresholds live in the database (`diagnosis_types.threshold`, D9), not in code, so the worker and the PHP pages read the same number. Rules are unit-tested with pytest
  (valid and invalid case per rule); the PHP side is tested for everything it does. (The PHP alternative would need a second trigger after the worker: a new demo status plus a PHP CLI loop.)
- [x] **D2. Which player is "me"?** A demo has about 10 players; the app needs the user's. **Decided by the owner: the account carries a Steam ID** (`users.steam_id`, SteamID64),
  so nobody picks a player per demo. The worker stores the player list (`demo_players`) and **all** lost duels of every player; the tracked player of a demo is
  `COALESCE(demos.tracked_steam_id, users.steam_id)`: a manual override if one was set, else the account's Steam ID. That expression lives in **one** place, the view `v_tracked_duels` (D4),
  so editing the Steam ID in the account settings immediately re-targets every old demo (nothing is stored per demo, nothing needs re-parsing).
  How the ID gets in (recommended, in this order):
  1. **Registration field, optional**, and an **account settings page** `/account` where it can be added or changed. Accepts a SteamID64 (17 digits) or a
     `https://steamcommunity.com/profiles/<id>` link. A vanity link (`/id/<name>`) cannot be resolved without a Steam Web API key, so it is rejected with a hint to use the
     profile link that contains digits (a key and `STEAM_API_KEY` in `.env.example` would be a later upgrade). Make it **required** at registration only if you prefer
     (one rule in `AuthService::register`); optional keeps the existing demo accounts and the tests valid.
  2. No Steam ID yet (or it is not among the demo's players): the demo page and `/demos` show a banner "Add your Steam ID" linking to `/account`, and the demo page offers
     the fallback "Which player are you?" form for that one demo (sets `demos.tracked_steam_id`).
  3. **Optional upgrade (T22a):** "Link through Steam" (Steam OpenID 2.0) proves that the ID is yours. The typed ID is unverified, which is acceptable here: it only decides which
     duels *you* see among demos *you* uploaded, so claiming someone else's ID gives no access to their data. Do not make the ID unique for that reason (squatting would lock the real owner out).
- [x] **D3. Visibility: decided, the `approximate_spotted_by` flag** (changed by the owner on 2026-12-03 after T3; the earlier field-of-view + range rule is dropped).
  The killer is visible to the player in a tick when the player's Steam ID is in the killer's `approximate_spotted_by` (the game's radar spotting, which needs line of sight, so walls block it).
  First contact = the first such tick shortly before the death; `not_visible` means "never in that list". On Mirage this marked 45 % of the kills as seen, a 45° cone without walls 92 %.
  Limit, for the UI help text: the game checks it periodically, so a peek of a few ticks can be missed and first contact can come slightly late.
- [x] **D4. Views: decided, two views.** Two layers, each readable at the demo. `v_tracked_duels`: the duels of the tracked player (D2), joined with demo, user and map. `v_death_hotspots`: on top of it,
  one row per duel with grid cell, side, upload date, trainable and primary diagnosis. The repositories group it with `GROUP BY` and bound filters
  (a pre-aggregated view cannot be filtered by issue or period afterwards). The duel list of one demo reads `v_tracked_duels` too, so the "who am I" rule has one home.
- [x] **D5. "Period" filter column: confirmed by the owner.** `demos.played_at` is always NULL (a CS2 header has no date), so the filter uses `demos.uploaded_at`.
  Say "uploaded in the last N days" in the label (`hotspots.period.*` keys) so it is honest.
- [x] **D6. Radar: decided, a `<canvas>` drawn by a JS module** (`public/js/radar.js`), fed by `fetch` from the JSON API (`GET /api/duels/{id}`, `GET /api/hotspots?map=&days=&issue=&side=`) through `api.js`.
  PHP converts world positions to fractions 0–1 with `RadarProjection` (T14), so the canvas size is free. The duel list and the spots table stay server-rendered HTML as the text alternative (WCAG).
  The map image is needed in M4 (T8a bundles the six radar images; the M6 admin upload replaces them). Details in T21 (API) and T22 (canvas).
- [x] **D7. Grid cell size: decided, 256 world units.** One constant in PHP (`HotspotGrid::CELL_SIZE`) and the same literal, with a SQL comment, in the view; T24 (pattern check) tells whether it needs changing.
- [x] **D8. Mock leftovers on the demo page: decided.** Drop the game mode (`match.mode`, "Premier": the header does not carry it) and "parsed in N s". Show the **match duration** instead,
  computed from ticks by the worker (`demos.duration_seconds`, T5, T9: `(last round_end tick − first round_start tick) / 64`, or the playback ticks if T3 finds them). Keep rounds and score (T9 stores them),
  compute "repeats" from the pattern query (T17), keep the training-set button but disabled until M5. Remove the lang keys only the dropped fields used, in both languages.
- [x] **D9. Thresholds: decided, columns on `diagnosis_types`** (`threshold NUMERIC NULL`, `unit`), seeded by a migration, changed only by a new migration (with the reason in a SQL comment).
  Starting values are placeholders until T23: crosshair offset 8°, speed 100 u/s, reaction 400 ms, crossfire 2 enemies in 1 s (changed 2026-12-04: visible enemies and gunfire only, not trainable; `architecture.md` D9). **Not adaptive in M4:** one global set tuned by hand.
  Thresholds that follow the player's skill level need data from many players; the table keeps the door open (a later per-user override table or per-tier rows next to `threshold`
  would not change the worker's or the views' shape). Recorded as an idea in `roadmap.md` → Optional.
- **Done when:** the nine answers are in `architecture.md`.

---

## Phase 2: database  (skill: `db-change`; every migration is **[ASK]**)

Each file is its own commit. `bin/migrate.php` applies new files on container start; no `docker compose down -v` is needed (that command deletes data: ask first anyway).
Do not edit migrations 001–005. Keep `database/seeds/demo_accounts.sql` idempotent (`ON CONFLICT DO NOTHING`) and dev-only.

### T5. `006_create_demo_players.sql` and tracked player columns
- [x] Done 2026-12-03: applied on the existing volume and on an empty database (`migrate_check`); composite FK used, with `ON DELETE SET NULL (tracked_steam_id)`;
  extra CHECKs: `demo_players.steam_id` in the SteamID64 range (bots are skipped by the worker), `team_number IN (2, 3)`, scores and `rounds_played` ≥ 0. Every CHECK, the PK and the FK tried by hand and rejected.
- [x] `demo_players(demo_id FK CASCADE "players belong to their demo", steam_id BIGINT, name VARCHAR(64), team_number SMALLINT, score_own SMALLINT, score_enemy SMALLINT, PRIMARY KEY (demo_id, steam_id))`.
- [x] `ALTER TABLE demos ADD tracked_steam_id BIGINT NULL` (manual override only, see D2), `rounds_played SMALLINT NULL` and `duration_seconds INTEGER NULL CHECK (duration_seconds >= 0)` (D8). Enforce "the override is a player of this demo" with a composite FK
  `(id, tracked_steam_id) → demo_players(demo_id, steam_id)` if it is not awkward (needs a `UNIQUE (demo_id, steam_id)` target, which the primary key already is); otherwise in the repository, and record why.
- [x] `ALTER TABLE users ADD steam_id BIGINT NULL CHECK (steam_id IS NULL OR steam_id BETWEEN 76561197960265729 AND 76561202255233023)` (SteamID64 range; `BIGINT` holds it).
  **No UNIQUE** (D2: unverified ID, squatting must not lock anyone out). Index not needed (the view joins on `users.id`).
- **Done when:** the runner applies it on a fresh volume and on an existing one; `\d demo_players` and `\d users` show keys, the CHECK and comments.

### T5a. `SteamId` value object  (PHPUnit, no database)
- [x] Done 2026-12-03: `SteamId` holds the 17-digit string (`$value`), `MIN`/`MAX` match the CHECK of migration 006; empty input → `not_numeric` (T5b treats empty as "no Steam ID" before calling it).
  33 tests (12 accepted, 20 rejected incl. a subdomain, user info and a host with a steam suffix), full suite 285 green.
- [x] `App\Model\SteamId` (`final readonly`, holds the 17-digit string/int): `SteamId::fromInput(string): self` accepts a SteamID64 or a
  `https://steamcommunity.com/profiles/<id>[/]` link (trim, optional `http`, `www`, trailing slash and query); everything else throws `InvalidSteamId` with a **code** (`not_numeric`, `out_of_range`, `vanity_url`, `not_a_steam_link`), never text.
- [x] Tests, valid and invalid: bare ID, profile link with and without slash, link with whitespace; letters, 16 digits, an ID just below and above the valid range, `/id/someone`, a link on another host (`evil.example/profiles/765…` must be rejected), empty string.
- **Done when:** green; `php -l` clean.

### T5b. Steam ID in registration and in account settings  (skills: `add-route`, `add-unit-test`; new routes are **[ASK]**)
- [x] Done 2026-12-03 except the banner: `ce25293` (layers, tests) and the page commit; `SteamId::fromOptionalInput()` holds "empty = none"; the account form reuses the `register.error.steam_*` texts;
  the header link is the user's name in the user chip. curl: every status in "Done when" checked; the seed Steam IDs came with T8 (2026-12-10).
- [x] `UserRepository`: `updateSteamId(int $userId, ?SteamId): void`; `User` gets `?string $steamId` (map it in `PdoUserRepository` and `InMemoryUserRepository`).
- [x] `AuthService::register()` takes an optional Steam field, validates it with `SteamId::fromInput` and returns the error code per field like the other fields (`register.error.steam_<code>`); empty = no Steam ID.
  `AccountService::changeSteamId(int $userId, string $input)`: same validation, empty input clears it (so the user can remove it).
- [x] Routes (`public/index.php`, factory closure like the others): `GET /account` and `POST /account/steam`, both `Access::User`; success → 303 to `/account?saved=1` (notice from a whitelist, as `/demos?uploaded=1`),
  validation error → 422 with the form and the typed value kept. Template `public/views/account.html.php` with the shared partials, the CSRF field partial, a `<label>`, a help text explaining where to find the profile link, and the current value.
  A link to `/account` in the header partial (`$navItems` or the user menu), a field in `register.html.php`.
- [x] All texts as keys in `lang/pl.php` and `lang/en.php` (`account.*`, `register.steam*`, `register.error.steam_*`); `TranslatorTest` stays green.
- [x] Banner "Add your Steam ID" (a partial, shown on `/demos` and on the demo page when `steamId` is null), translated.
- [x] Done 2026-12-14: `partials/steam-id-banner.html.php` checks `$user->steamId === null` itself; on `/demos` above the stats, on `/demos/{id}` above "Which player are you?"
  (also when an override tracks a player, since the next demo still needs it); the section keeps only "pick the player you were" and the form (`demo.player.add_steam_id` dropped).
  Minimal token styles: `.banner` (components.css), `.player-pick` and the skipped-duels `<details>` `.skipped` (demos.css). curl as nightowl: banner absent with the Steam ID, present on `/demos` and `/demos/1`
  after clearing it (POST /account/steam 303), absent again after restoring it; PHPUnit 378 green. Not checked by the agent: 360/768/1440 px, keyboard, both themes.
- [x] Tests (in-memory repository): register with a valid ID stores it; register with an invalid ID returns the error code and creates nothing; register without one still works; change, clear, and reject invalid.
- **Done when (curl, with session cookie and token):** `GET /account` 200 (guest: 303 `/login`); valid POST 303 and the value shows on the page; `https://evil.example/profiles/76561198000000000` and a vanity link give 422; a POST without a CSRF token gives 403; the demo accounts in the seed get Steam IDs that match players in the seeded duels (T8).

### T6. `007_create_diagnosis_types.sql`
- [x] Done 2026-12-04: applied on the existing volume and on an empty database (`migrate_check`); six rows; severity `not_visible` 6 … `moving_shot` 1, UNIQUE; extra CHECKs: threshold > 0, unit whitelist,
  threshold and unit set together. Unknown code, duplicate code and severity, severity 0, threshold 0, threshold without unit and the reverse, unit `km` tried by hand and rejected; PHPUnit 300 green.
- [x] `diagnosis_types(id, code UNIQUE CHECK (code IN (six codes)), severity SMALLINT, trainable BOOLEAN, threshold NUMERIC NULL, unit VARCHAR(8) NULL)`; seed the six codes from `product.md`
  (`trainable`: crosshair_off, moving_shot, slow_reaction = true; flashed, not_visible, crossfire = false), the severities and the placeholder thresholds (D9).
- **Done when:** `SELECT code, threshold, unit FROM diagnosis_types` returns six rows.

### T7. `008_create_duels.sql` and `009_create_duel_diagnoses.sql`
- [x] Done 2026-12-04: applied on the existing volume and on an empty database (`migrate_check`). Beyond the plan: composite FKs from victim and killer to `demo_players` (CASCADE),
  no separate `demo_id` index (the UNIQUE key starts with it), contact/spawn/crosshair offset all-or-none (`num_nulls`), contact ≤ death, `trainable` a **generated** column (so T10 does not return it),
  `measured_value` NULL only for types without a threshold (worker rule). Every CHECK, the UNIQUE key, the FKs, the RESTRICT and writing `trainable` tried by hand and rejected; demo delete cascades.
- [x] `duels`: `id`, `demo_id` (FK CASCADE "duels come from the demo"), `round_number`, `victim_steam_id`, `killer_steam_id`, `victim_side` (`'CT'|'T'` CHECK),
  `first_contact_tick` (NULL when never visible), `death_tick`, victim position and view at contact (`contact_x/y/z`, `contact_pitch/yaw`), spawn position and view
  (`spawn_x/y/z`, `spawn_pitch/yaw`, 48 ticks before contact), killer position (`killer_x/y/z`), death position (`death_x/y/z`), `victim_weapon`, `killer_weapon`,
  raw measurements `crosshair_offset_deg`, `speed_at_shot`, `time_to_damage_ms` (NULL = never hit), `flashed`, `enemies_involved`, `trainable`.
  `DOUBLE PRECISION` for coordinates like `maps`; `UNIQUE (demo_id, victim_steam_id, death_tick)` (idempotent re-runs); index on `(demo_id)`; CHECKs on ranges.
- [x] `duel_diagnoses(duel_id FK CASCADE, diagnosis_type_id FK RESTRICT "a type in use cannot be deleted", measured_value NUMERIC, PRIMARY KEY (duel_id, diagnosis_type_id))`.
- [x] Teamkills and world deaths are not duels: the worker skips them, a CHECK `victim_steam_id <> killer_steam_id` backs it up.
- **Done when:** invalid rows (bad side, duplicate death, negative scale of anything) are rejected by hand in `psql`.

### T8. `010_create_view_v_tracked_duels.sql` and `011_create_view_v_death_hotspots.sql`
- [x] Done 2026-12-10 except 012: both views applied on the existing volume and on an empty database (`migrate_check`); the GROUP BY below gives 9 cells, the largest with 4 deaths;
  the 3 teammate deaths are left out; in a rolled-back transaction an override shows the teammate's duel and an account without a Steam ID shows none; the seed re-runs without new rows; PHPUnit 300 green.
  `primary_code` orders by `severity` alone (UNIQUE, so `c.id` is not needed); the view does not join `maps` (`map_id` is enough).
- [x] Draft (adapt to the real column names). The first view is the only place that knows who "me" is (D2):
  ```sql
  CREATE VIEW v_tracked_duels AS
  SELECT d.*, dm.user_id, dm.map_id, dm.uploaded_at
  FROM duels d
  JOIN demos dm ON dm.id = d.demo_id
  JOIN users u  ON u.id  = dm.user_id
  WHERE dm.status = 'ready'
    AND d.victim_steam_id = COALESCE(dm.tracked_steam_id, u.steam_id);   -- override first, then the account's Steam ID
  ```
  (An explicit column list instead of `d.*`: views freeze `*` at creation time.)
  ```sql
  CREATE VIEW v_death_hotspots AS
  SELECT t.id AS duel_id, t.user_id, t.map_id, t.uploaded_at, t.victim_side AS side, t.trainable,
         floor(t.death_x / 256)::int AS cell_x,   -- 256 = HotspotGrid::CELL_SIZE in PHP
         floor(t.death_y / 256)::int AS cell_y,
         t.death_x, t.death_y,
         (SELECT c.code FROM duel_diagnoses x JOIN diagnosis_types c ON c.id = x.diagnosis_type_id
           WHERE x.duel_id = t.id ORDER BY c.severity DESC, c.id LIMIT 1) AS primary_code
  FROM v_tracked_duels t;
  ```
  The period filter uses `uploaded_at` (D5).
- [x] Extend `database/seeds/demo_accounts.sql` (or a second dev seed) with players, a tracked player and ~20 duels with diagnoses on two of the seed demos, so the pages have data without a real parse.
  Done: three ready demos (de_mirage, de_inferno of nightowl, de_nuke of admin), 10 players each, 23 duels, 28 diagnoses; Steam IDs `76561198000000101` and `…201`.
  The seed demos were uploaded on 2026-10-07, so a "last 30 days" period filter (T16/T20) shows nothing for them: keep that in mind when choosing the default period.
- [x] Map calibration checked 2026-12-10, **no `012` needed**: `pos_x`, `pos_y`, `scale` in `003` equal the game's `resource/overviews/<map>.txt` for all six maps.
  In CS2 those files are not on disk but inside `game/csgo/pak01_dir.vpk` (read with a throwaway VPK script outside the repo, or Source 2 Viewer).
  The files also give bombsite and spawn markers as 0–1 fractions of the image (for the T8a check) and two levels for de_nuke (see T8b).
- **Done when:** `SELECT user_id, map_id, cell_x, cell_y, count(*) FROM v_death_hotspots GROUP BY 1,2,3,4` returns plausible clusters; the view is something you can read aloud at the demo (criterion 25).

### T8a. Bundle the six radar images  (D6; the migration is **[ASK]**)
- [x] Done 2026-12-10: seven lossless WebP files (native 1024 × 1024, 504 KiB together) extracted from `pak01_dir.vpk` on this machine with the Source 2 Viewer CLI 21.2 (scratchpad, not in the repo);
  `013` applied on the existing volume and on an empty database; all seven served with 200 `image/webp`, a missing one 404. Calibration: the spawn entities of every map land in the spawn zones drawn on the radar
  (the overview icon fractions are off by up to 168 px on de_anubis, so they are not a reference; `architecture.md` → D6).
- [x] The canvas radar (T22) needs a map image in M4, but the admin upload is M6 (criterion 34), so for now the images ship with the repo:
  `public/images/radars/de_ancient.webp`, `de_anubis`, `de_dust2`, `de_inferno`, `de_mirage`, `de_nuke` (WebP, **1024 × 1024**, the radar from the game's overview files, used for this coursework; say so in the README).
- [x] Migration `013_set_radar_images.sql`: `UPDATE maps SET radar_image_path = 'images/radars/<name>.webp' WHERE name = '<name>'` for the six maps (path relative to `public/`, no leading slash;
  M6's admin upload may store its files elsewhere, so keep the column's meaning "relative to `public/`" in a `COMMENT`).
  D10: a seventh image `de_nuke_lower.webp`, and the same migration sets `maps.lower_radar_image_path` for de_nuke.
- [x] Check each image against its calibration (`pos_x`, `pos_y`, `scale`, formula in T14) with one known in-game position (for example a bombsite marker) before trusting it; a wrong value needs a new migration.
- **Done when:** `SELECT name, radar_image_path FROM maps` shows six paths, each file is served by nginx (`curl -I /images/radars/de_mirage.webp` → 200), and a known spot lands where it should.

### T8b. Fixes from the review after T8  (2026-12-10)
- [x] de_nuke has two radar levels: the overview file switches to `de_nuke_lower` below z = −495 (`verticalsections`). Decided 2026-12-10 (D10): the level is data on `maps`,
  each point gets its level from its own z, a hotspot is a (cell, level) pair, the canvas has a level switch. Built by the next three items and noted in T8a, T16, T22.
- [x] Done 2026-12-10 (`6d01b0a`): applied on the existing volume and on an empty database; the CHECK rejects a lower image without a limit; in a rolled-back transaction z −750 gives level 1, −495 and −415 give 0.
  **[ASK]** Migration `012_add_map_levels.sql` (skill `db-change`): `maps` gets `lower_level_max_z DOUBLE PRECISION NULL` and `lower_radar_image_path TEXT NULL`
  (a CHECK that the image path needs the limit), `UPDATE` de_nuke to −495, and `CREATE OR REPLACE VIEW v_death_hotspots` with a `level` column at the end
  (0 = default, 1 = lower; `death_z < lower_level_max_z`, so the view joins `maps`). Comments say where −495 comes from.
- [x] Done 2026-12-10 (`c59fa13`): rounds 5 and 11, z −750, cell (2, −3) under round 3; the GROUP BY splits that cell into level 0 and level 1 (2 + 2); 25 duels, 31 diagnoses.
  Seed: at least two de_nuke deaths of admin on the lower level (z about −750, under the upper-level cell of an existing death), so the split is visible without a real parse.
- **Done when (D10):** `SELECT map_id, cell_x, cell_y, level, count(*) FROM v_death_hotspots GROUP BY 1,2,3,4` shows the lower deaths in their own group; other maps all have level 0.
- [x] Done 2026-12-10 in T11 (`70cfa52`): the owner chose to upsert `demo_players` (`ON CONFLICT DO UPDATE`) and delete only players no longer in the parse, so the override survives
  and falls back to NULL only when that player is gone; checked in a rolled-back transaction. Recorded in `architecture.md` → D2.
  Re-parse keeps the manual player choice: `demos_tracked_player_fk` is `ON DELETE SET NULL`, so T11's "delete the demo's players, insert again" silently clears `demos.tracked_steam_id`.
  Decide in T11 (keep the value and set it again in the same transaction, or accept the loss) and record it in `architecture.md`.
- [x] Done 2026-12-10 (`6721cc0`): the Steam IDs are part of the accounts' `INSERT` (`ON CONFLICT DO NOTHING`), the `UPDATE` is gone; a cleared ID stays empty after a `php` restart.
  The dev seed puts the Steam IDs back on every `php` start (`UPDATE … WHERE steam_id IS NULL`): clearing the ID on `/account` to show the "no Steam ID" state lasts only until a restart.
  Either say so in the README or change the seed so it sets the IDs only once (for example only together with the demo rows).
- [x] Done 2026-12-10 (`32e5781`): `register()` parses the Steam input once and passes that value to `create()`; `validateRegistration()` checks only the four other fields.
  Registration parses the Steam input twice: `validateRegistration()` discards the result and `register()` parses again under a "cannot throw" comment.
  Let the validation hand back the parsed `?SteamId`, so the second call and the comment go; add the missing blank line before that `try`.
- [x] Done 2026-12-10: `User::$steamId` is a required `?SteamId`; `PdoUserRepository::mapRow()` rebuilds it with `SteamId::fromInput()` (the CHECK of 006 guarantees it passes),
  the fixture passes it as is, every `new User(...)` in the tests names it; `/account` shows, clears and restores the ID against the real database.
  `User::$steamId` has a default `= null`: a new repository or fixture that forgets to map it compiles and silently shows "no Steam ID". Remove the default and pass it everywhere.
  Consider `?SteamId` instead of `?string` in the model, so the user and the repository use one type.
- [x] Docs: the header of this file said the next free migration number is 008 (fixed to 012).

---

## Phase 3: the worker parses the whole demo  (Python, `worker/`, its own pytest suite, `AGENTS.md` → worker rules)

Today `Worker._parse()` reads the header and `mark_ready()` sets `map_id`. M4 adds: events and ticks → duels → diagnoses → one transaction with `ready`.
Keep the existing structure (`Queue`, `Maps`, `Reader` protocols, `DemoRejected` error codes) and add new protocols rather than growing `Worker`.

### T9. Reader for events and ticks
- [x] Done 2026-12-10 (`c8f2bd7` pure computations, `f106dc5` the reader, `3927078` docs): `match.py` (players, scores, rounds, duration), `duels.py` (lost duels), `geometry.py` (angles, tick↔ms),
  `demo_reader.py` (`DemoReader.read_duels`); checked on a real de_dust2 demo. Decisions in `architecture.md` → D11 and Parser facts.
- [x] `duellab_worker/duels.py` (or `events.py`): `DemoReader.read_duels(path) -> ParsedDemo` (players, scores, rounds, raw lost duels). Pure functions from parser output (DataFrames/dicts) to small frozen dataclasses,
  so tests feed hand-made data, not `.dem` files. No SQL here.
- [x] Per lost duel compute: first contact tick (D3), view angles and position then, crosshair offset in degrees (angle between the view vector and the vector to the killer's head),
  speed at each shot, time from contact to first damage, flashed at death, enemies that damaged the player in the last 2 s, spawn = contact − 48 ticks (`TICKS_PER_SECOND = 64`, one helper for tick↔ms).
- [x] Per demo also: rounds played, the final score of each player's team, and `duration_seconds` from ticks (D8; the same `TICKS_PER_SECOND` helper, never an inline 64).
- [x] Failures map to the existing codes: truncated or unreadable → `parse_error`; do not add a code unless needed (a new code needs a migration for the CHECK and `demos.status.failed.<code>` in both lang files).
- [x] pytest: valid and invalid case per computation (angle 0° and 90°, no shots, never visible, teamkill ignored, truncated data → `DemoRejected`).
- **Done when:** `pytest` is green and one real demo prints a sensible list of duels from a throwaway call.

### T10. Diagnosis rules  (D1)
- [x] Done 2026-12-10 (`31a83ef`, docs `b24c830`): `diagnose(LostDuel, Thresholds) -> tuple[Diagnosis, ...]` in severity order; `Thresholds.from_rows` raises `ValueError` when a rule has no row;
  `ThresholdCatalog` is not wired in until T11. `slow_reaction` without a hit uses contact → death as a lower bound (owner, `architecture.md` D9). The "flashed and not_visible are not trainable" test
  is not in the worker: `trainable` is a generated column (T7) and the per-type flag is seeded by 007. Worker pytest 170 green.
- [x] `duellab_worker/diagnosis.py`: reads thresholds once from `diagnosis_types` (a `Thresholds` dataclass built by a small `ThresholdCatalog` like `MapCatalog`), one small function per rule, returns `[(code, measured_value)]`
  (`trainable` is a generated column of `duels` since T7, so the worker neither computes nor writes it).
- [x] pytest: every code at the boundary (just below = no, at threshold = yes); flashed and not_visible are not trainable; several diagnoses at once; clean duel → none;
  crossfire ignores a hit by an enemy the player could not see, a grenade or fire hit, and a hit outside the 1 s window.
- **Done when:** green; no number literal in the rules (only the loaded thresholds). *If D1 = PHP:* put this in `src/Service/DiagnosisService.php` with PHPUnit instead and add the trigger task to Phase 4.

### T11. Persist in one transaction
- [x] Done 2026-12-10 (`70cfa52`): `duel_store.py` (`DuelStore.save` → `bool`, pure `duel_row`/`player_row`); the `ready` UPDATE moved there from `DemoQueue` and also sets `rounds_played` and `duration_seconds`;
  0 rows → `psycopg.Rollback`. Players are upserted, not deleted (T8b). `Worker` reads the header first (unknown map fails before the full parse), then `read_duels`, progress 80, thresholds per demo, `save`.
  Real de_dust2 demo (141 MB, re-queued demo 5): 38 duels parsed and stored, parse about 3 s, transaction 0.06 s. Worker pytest 181, PHPUnit 303 green.
  Open: an upload through the browser to `ready` (only the re-parse was checked). A missing threshold row marks every demo `parse_error` (a config error blamed on the file); left as is.
- [x] `DuelStore.save(demo_id, ParsedDemo, diagnoses)` in `duellab_worker/`: inside one transaction delete the demo's previous duels and players (re-runs are idempotent), insert players, duels, diagnoses,
  then the existing `mark_ready` conditional `UPDATE … WHERE status = 'processing'`; if it affects 0 rows, roll back everything.
  Deleting the players clears `demos.tracked_steam_id` through its FK: apply the T8b decision here.
- [x] **[ASK]** Migration `014`: `COMMENT ON COLUMN duels.victim_weapon` says it is the display name of the weapon in hand (`AK-47`), not the item name (D11).
  Done as `014_comment_duel_weapons.sql`, which also comments `killer_weapon` (item name), because the old `victim_weapon` comment carried that fact.
- [x] Progress stages beyond 50 (for example 60 events read, 80 duels computed, 100 ready) and a matching update in the docs; the status page already polls them.
  Done with one stage, 80 (duels read): the full parse is one parser call, so a 60 would be invented.
- [x] Tests with a fake connection/queue like `test_worker.py` does: success stores everything and marks ready; a `DemoRejected` stores nothing; a database error propagates without a verdict.
- **Done when:** upload a real demo in the browser, watch it reach `ready`, and `SELECT count(*) FROM duels WHERE demo_id = …` matches the parsed count.

### T12. Resources  **[ASK]**
- [x] Done 2026-12-10 (`9caff99`): `DemoReader.read_duels` on the biggest accepted demo (297 MiB) takes 21 s on one CPU; RSS 770 MiB includes the mapped file, the parse passes at 512m and is killed at 384m.
  Production: `mem_limit: 1g`, `memswap_limit: 1g`, `stop_grace_period: 60s`, at most two workers (documented, compose has no cap); dev stays without a limit. Numbers in `architecture.md` → Worker, `deployment.md` → RAM.
  Checked with `docker run --memory 1g`, not with the whole production stack. Found the missing-ticks bug (T12a).
- [x] Production `mem_limit` of the worker is 256 m and `stop_grace_period` is short (M3 sized them for the header only). Set them from the T3 numbers (reference: up to about 1.4 GiB, so `mem_limit: 2g`)
  in `compose.production.yaml` and note the dev setting; cap the number of worker replicas at 1–2. Record the numbers in `architecture.md` → Worker → Resources.
- **Done when:** the biggest demo you have parses in the production-like container without being OOM-killed.

### T12a. A demo with missing ticks must not fail as a whole
- [x] Done 2026-12-10 (`14cc4e0`): migration `015_create_skipped_duels.sql` applied on the existing volume and on an empty database; every CHECK, the key and the player FK tried by hand and rejected, a demo delete cascades.
  `ks-vs-mana-m1-dust2.dem` queued as demo 52 (inserted into `demos` by hand, not uploaded through the browser): `ready`, 116 duels, 130 diagnoses, 1 skipped (`tick_gap`, round 11, missing tick 65583), 17 rounds. Worker pytest 188, PHPUnit 303 green.
  Open: the browser upload of that file. Gotcha: after a worker code change run `docker compose up -d --build worker` before queueing, or the old container takes the demo.
- [x] Found in T12 (2026-12-10): `ks-vs-mana-m1-dust2.dem` (a real ESL demo) ends as `parse_error` ("no tick data for a player at tick 65583").
  The file is fine: the recording lacks **whole ticks**, no player has a row there, while the ticks around are complete (14 empty of about 17 500 requested ticks, all in round 11, ticks 65583–65632, about 0.8 s;
  no partial ticks, no disconnect events; most likely a server hitch). `faze-vs-spirit-m1-dust2.dem` has none. `TickIndex.get` raises `DemoRejected` for a missing row, so one gap rejects the whole match.
- [x] Decided by the owner (2026-12-10): a duel whose window lacks any tick row it needs is **skipped**, not filled in from neighbouring ticks, and the demo still becomes `ready` (no demo-level limit).
  Every skipped duel is stored with a reason code (`tick_gap`, `player_missing`) and the first missing tick in a new table `skipped_duels` (**[ASK]** migration `015`), for a later expert panel (T18a). Recorded in `architecture.md` → D11.
- [x] pytest: a tick recorded for nobody skips the duel as `tick_gap`; a player absent from a recorded tick as `player_missing`; the first missing tick is named; a gap before the contact window skips nothing; other duels survive; the reader still returns the demo.
- **Done when:** `ks-vs-mana-m1-dust2.dem` reaches `ready` with sensible duels; worker pytest green.

---

## Phase 4: PHP model, repositories and services  (tests: skill `add-unit-test`)

Interfaces in `src/Repository/`, `Pdo…Repository` next to them, in-memory twins in `tests/Unit/Fixture/`. Explicit column lists, no `SELECT *`. Ownership is a condition in the SQL (`user_id = :user_id`), as in `PdoDemoRepository::findOwned`.

### T13. Models and enums
- [x] Done 2026-12-10 (`1ffa85a`): `DiagnosisCode` and `Side` (enums), `Position`, `ViewAngle`, `DuelContact` (the all-or-none contact fields as one `?DuelContact`), `DuelDiagnosis`, `Duel` (the whole `v_tracked_duels` row except owner, map and upload time), `DemoPlayer`;
  Steam IDs are `SteamId` everywhere; `Demo` gets required `trackedSteamId` and `roundsPlayed`. PHPUnit 307 green; the tracked ID mapping checked in a rolled-back transaction.
  Changed by the owner: `DiagnosisCode` has **no** `isTrainable()`; trainable, severity, threshold and unit come from `diagnosis_types` into `DuelDiagnosis` (one source, `architecture.md` → D9).
- [x] `App\Model\DiagnosisCode` (backed enum, six cases, `isTrainable()`), `Duel`, `DuelDiagnosis` (code, measured value, threshold, unit), `DemoPlayer`; all `final readonly`.
- [x] Extend `Demo` with `trackedSteamId`, `roundsPlayed` (update `PdoDemoRepository::mapRow` and the in-memory fixture).
- **Done when:** `php -l` clean; a unit test proves `DiagnosisCode::tryFrom('nope')` is null and the cases equal the codes in the CHECK and the INSERT of migration 007.

### T14. `RadarProjection`  (pure, PHPUnit)
- [x] Done 2026-12-10 (`6a04830`): fractions are returned unclamped (the canvas clips, a wrong calibration stays visible); the constructor also rejects a non-finite argument, because `'NaN'` passes `CHECK (scale > 0)`. PHPUnit 318 green.
- [x] `App\Service\RadarProjection(float $posX, float $posY, float $scale)`; `project(worldX, worldY): array{x, y}` as fractions 0–1 of the image
  (`x = (wx − pos_x) / scale / 1024`, `y = (pos_y − wy) / scale / 1024`), so the template needs no size and any image resolution works. Constructor rejects `scale <= 0`.
- [x] Tests with known points (origin → (0,0), a point 1024·scale away → (1,…)), a negative coordinate, invalid scale.
- **Done when:** green; `grep pos_x src/` finds only this class and the map mapping.

### T15. `DuelRepository` and `DuelService`
- [x] Done 2026-12-10: decided with the owner: "who is me" moved into a new view `v_tracked_players` (migration 016, `v_tracked_duels` joins it, same 22 rows on the seed), so `DemoRepository::trackingFor()` (`Tracking`: `Tracked`, `NoSteamId`, `NotInDemo`) follows the same rule;
  players and the override live on `DemoRepository` (it owns `demos`); stats are `DuelService::statsFor()` → `DuelStats` (top issue = most frequent primary diagnosis, share of all lost duels), not on `DemoService`; the page wiring and `issue.*` keys stay in T18/T19.
  Unit tests cover only PHP logic (selection, stats); the SQL rules were checked on the seed in rolled-back transactions (counts equal psql, foreign user → empty, override and `NotInDemo`/`NoSteamId`). PHPUnit 338 green.
- [x] `findForDemo(userId, demoId): list<Duel>` (reads `v_tracked_duels`, so only the tracked player's duels; ordered by round and tick, diagnoses joined in one query, no N+1), `findOwned(userId, duelId): ?Duel` (removed 2026-12-15 with `DuelService::findDuel()`: no caller, the radar reads `findRadar()`),
  `playersForDemo(userId, demoId)`, `setTrackedPlayer(userId, demoId, steamId): bool` (the manual override for one demo; the player must belong to the demo; it does **not** touch `users.steam_id`).
- [x] `DuelService` wraps them (listing, the selected duel with fallback, the "pick your player" action) and `DemoService` gets real stats (`demosAnalysed`, `lostDuels`, `trainableDuels`, top issue, duels per match) replacing `DemoController::STATS` and `ISSUES`.
- [x] Tests against in-memory fakes: owner sees own duels; another user's demo or duel → null; a player that is not in the demo is rejected; no tracked player (no Steam ID, no override) → empty list, not an error;
  an override wins over the account's Steam ID; a Steam ID that is not among the demo's players → empty list plus a flag the page uses for the fallback form.
- **Done when:** green; `docker compose exec -T db psql` queries return the same numbers as the service on the seed.

### T16. `HotspotRepository`, `HotspotFilter`, `HotspotService`
- [x] Done 2026-12-10 (`d63c95c`): decided with the owner: default period is all time (the seed is 64 days old), default map is the user's first map by name (an unknown one falls back to it, no map → empty report; changed in T20: first by name among maps with a tracked death),
  calibration comes from a new `MapRepository::findByName()` (`Map` also carries the image paths and the level limit for T21), one query returns every (cell, level) and the service takes the first `TABLE_LIMIT` (10) for the table,
  so `countSpots` and `LIMIT` are gone and the radar gets all spots; the cause meters ignore the issue filter (`causeCounts()` has no issue parameter) and count undiagnosed deaths in the whole; the main issue is `mode()` (tie: first code by name, revisited in T24);
  `HotspotFilter` lives in `Service/` and the repository takes plain `?int $days, ?DiagnosisCode, ?Side`, so `Repository` does not import a service class. `HotspotGrid::CELL_SIZE` (D7) now exists.
  Not wired to the page yet (T20: issue options become `DiagnosisCode` values, side stays `both|ct|t`). Checked on the seed: every filter changes the counts, 30 days is empty, 90 days and all time give 10 on nightowl's de_mirage,
  nightowl on de_nuke gets nothing, admin's de_nuke (2, −3) splits into level 0 and 1; equal to a hand-written `GROUP BY`. PHPUnit 363 green.
- [x] `HotspotFilter` (value object): `map`, `days` (7|30|90|null), `issue` (`DiagnosisCode|null`), `side` (`CT|T|null`), built by `HotspotFilter::fromQuery(Query, list<string> ownedMaps)`; invalid values fall back to the default
  (current behaviour), a non-string value stays a 400 through `Query::string`.
- [x] `findSpots(userId, filter, limit)`: `SELECT cell_x, cell_y, count(*) AS deaths, mode() WITHIN GROUP (ORDER BY primary_code) AS main_issue, …
  FROM v_death_hotspots WHERE user_id = :u AND map_id = … [AND uploaded_at >= now() - make_interval(days => :d)] [AND primary_code = :i] [AND side = :s] GROUP BY cell_x, cell_y ORDER BY deaths DESC LIMIT :n`;
  optional WHERE parts come from a fixed list, never from user text. `findCauseShares(userId, filter)` for the meters; `countSpots` for "showing 4 of 12".
  D10: group by `cell_x, cell_y, level`, so a spot carries its level.
- [x] `HotspotService` turns cells into view data: cell centre → `RadarProjection` → x/y fractions; a spot label "Zone (cx, cy)" for now (named callouts need a table: later, M6 admin maps).
- [x] Tests: filter parsing (valid, invalid, default), service output from a fake repository, empty result.
- **Done when:** on the seed, each filter changes the counts and another user's data never appears.

### T17. Pattern query  (feeds "repeats N×" on the demo page, M5's "Train this spot" and the pattern check)
- [x] Done 2026-12-10 (`83b47f9`): decided with the owner: `PatternRepository::repeatsForDemo(userId, demoId)` (the demo page is the only caller, no int[] binding; M5 needs its own query for the duels of one pattern),
  N is the group size **including** the duel itself (the same measure as T24's "3 or more"), duels without a diagnosis form no pattern (no key in the result),
  the window is `PatternRepository::WINDOW_DAYS` (30) by `uploaded_at`, counted back from **this** demo's upload (`[upload − 30 days, upload]`), so N never changes over time, a duel always counts itself and later demos do not count.
  `v_death_hotspots` has no `demo_id`, so the demo filter joins `v_tracked_duels` (no migration). No fake and no wiring yet (T18). Checked on the seed: equal to a hand-written `GROUP BY` (all 1, demo 4's de_nuke (2, −3) level 1 pair 2),
  undiagnosed duels absent, foreign demo `[]`; in a rolled-back transaction two demos on one map: the later one counts 2, the earlier 1, and 1 again after moving the earlier one 31 days back. PHPUnit 363 green.
- [x] `PatternRepository::repeatsFor(userId, duelIds)`: for each duel, how many tracked lost duels share its (map, cell, level, primary diagnosis). One query.
- **Done when:** the number next to a duel equals a hand-written `psql` count.

---

## Phase 5: pages  (skill: `add-route`; register services and controllers in `public/index.php`)

### T18. `/demos/{id}` with real duels
- [x] Done 2026-12-10 in four commits (`9df3221` duels, `538ac17` header, `2278d06` repeats, `3bf477c` player form); decided with the owner:
  each diagnosis is one key per code (`diagnosis.<code>`, value and limit only for codes with a threshold; the `unit` column does not reach the text), the match duration is whole minutes (`demo.duration`),
  the score is the tracked player's, read through `v_tracked_players` (`DemoRepository::trackedPlayerFor()`, so PHP never repeats the COALESCE; T19 reuses it), "repeats" shows from `DuelService::MIN_REPEATS` (2) in a new key `demo.repeats`
  ("… up to this upload"; `tag.repeats` stays for the `/training` mock), `?duel=` is read by `Query::optionalInt()`. The "Which player are you?" form shows for both `NoSteamId` (plus a link to `/account`) and `NotInDemo`, and disappears once a player is tracked.
  Dropped from the mock: positions line (no callouts yet), verdict, game mode, "parsed in", "time left"; the training-set button is disabled until M5. Killer weapon stays the raw item name (`ak47`), see the new item below.
  curl: own 200, `abc`/foreign/failed/unknown 404, `?duel=abc` 400, foreign `?duel=` 404, counts and repeats equal psql; POST player: no token 403, bad id 400, player not in demo / foreign / failed 404, valid 303. PHPUnit 376 green.
  Not checked by the agent: 360/768/1440 px and keyboard; the player section has no styles yet.
- [x] Show the killer weapon as a display name (`ak47` → `AK-47`), in the worker (preferred, one source) or a PHP map; today the line reads "AK-47 vs ak47" (D11).
  Done 2026-12-14 in the worker: for a gunfire kill `killer_weapon` is the killer's `active_weapon_name` on the tick before the death (already parsed: the window covers every player); a grenade, fire or knife kill or an empty prop keeps the item name.
  No plausibility check against the item name: it would need the item-to-name table this change avoids, and the weapon held on the tick before a hitscan kill is the one that fired. A missing killer row on that tick falls back to the item name (2026-12-15; the contact search stops at the first contact, so it need not read that tick).
  Migration 017 rewrites the `killer_weapon` comment (and drops the "compare only through a mapping" sentence from `victim_weapon`); the seed now has display names for both weapons. Existing rows in the dev DB are not migrated: seeded rows stay until `down -v` (the seed is `ON CONFLICT DO NOTHING`), parsed demos until they are parsed again. No PHP change.
  Checks: worker pytest 193 passed, PHPUnit green, migration 017 applied. Not checked: a real demo re-parsed end to end.
- [x] Replace the mock block in `DemoController::renderDemo` with `DuelService`. Missing, foreign or non-`ready` demo stays 404.
- [x] Normal case: the account has a Steam ID that is among the demo's players, the duels simply appear, nobody picks anything.
  No Steam ID on the account → the banner from T5b. Steam ID set but not in this demo (a friend's demo, an old account) → a short explanation and the fallback form "Which player are you?"
  (`POST /demos/{id}/player`, CSRF field partial, `Access::User`, 303 back; malformed id → 400, a player not in this demo → 404, another user's demo → 404), which sets only the override for this demo.
- [x] The selected duel moves from `?round=` to `?duel=` (digits; non-numeric → 400; unknown id or one from another demo → 404). Tags show the diagnosis with its measured value **next to the threshold**
  ("14° (limit 8°)"), built from `DuelDiagnosis` and the lang keys; non-trainable duels are listed but disabled with the reason (existing keys).
- [x] "Repeats N×" from `PatternRepository::repeatsForDemo()` (T17), shown only when N ≥ 2; `days` in `tag.repeats` is `PatternRepository::WINDOW_DAYS`, and the text should say the window ends at this demo's upload, not today.
  Register `PdoPatternRepository` in `public/index.php` and add `InMemoryPatternRepository` with the service that uses it.
- [x] Remove the mock `match`, `verdict`, `metrics` constants per D8: the header line shows rounds, score and **match duration** (`demos.duration_seconds`, formatted with the ICU number/duration the translator already offers or a small helper),
  no game mode and no "parsed in". Delete the lang keys only the dropped fields used, in both files; every new text is a key in both lang files.
- **Done when (curl with a session cookie):** own demo 200; `/demos/abc` 404; someone else's 404; processing/failed 404; `?duel=abc` 400; `?duel=<foreign id>` 404; counts equal `SELECT count(*)`.

### T18a. Expert panel: skipped duels  (optional, after T18)
- [x] Done 2026-12-10 (`ea0c1a3`): one query, `DuelRepository::skippedForDemo()`, returns every player's skipped duels of the demo with a `tracked` flag (`COALESCE(victim = tp.steam_id, false)`),
  joined to `v_tracked_players`, so ownership, `ready` and "who is me" keep their one home; the controller splits own list and total. `SkippedDuel` model, `SkipReason` enum (like `DiagnosisCode`).
  The panel shows only when the demo has at least one skipped duel; the tick is printed without grouping (`::group-off`). Seed: 3 rows on nightowl's de_mirage (2 own, 1 teammate).
  curl: `/demos/1` 200 with the panel (3 total, 2 listed), `/demos/2` 200 without, foreign 404. PHPUnit 378 green. Not checked by the agent: keyboard, 360/768/1440 px, English, the "none yours" case; no styles.
- [x] A collapsed panel on `/demos/{id}` (`<details>`, so it stays out of the way) listing `skipped_duels` of the tracked player: round, reason (`skipped.reason.<code>` in both lang files) and the missing tick,
  plus a count of skipped duels of all players. Read through the duel repository with the same ownership condition. Owner's wish (2026-12-10): hidden from a casual user, there for the curious one.

### T19. `/demos` stats and outcome filter
- [x] Done 2026-12-14: decided with the owner: the cards are `DuelService::statsFor()` over all `ready` demos, independent of the filters (no data → zeros and `demos.stats.top_issue_empty`);
  issue names are `issue.<DiagnosisCode>` for all six codes in both lang files (`issue.blind_angle`, `issue.weapon_matchup` deleted; the `/hotspots` mock keys stay for T20); `?outcome=` is `App\Model\Outcome`,
  an `EXISTS` over `v_tracked_players` + `demo_players` inside `findForUser()` (a draw or no tracked player is neither); the score column comes from `DemoRepository::trackedPlayersForUser()` (same join as `trackedPlayerFor()`, one query),
  the lost-duels column from `DuelRepository::lostCountsForUser()` (one `GROUP BY demo_id` over `v_tracked_duels`); both show — without a tracked player (also the NotInDemo dust2 demos). Card notes reworded ("all time" instead of "last 30 days").
  Also fixed: `/demos` died with a fatal error at the JS `<template>` row (placeholder `Demo` built with 10 of 13 arguments).
  Checks: cards 5/17/12 (71%), top issue crosshair_off 24% (4 of 17), rows 13:16/10 and 13:9/7 equal psql for nightowl; `?outcome=win` → demo 2, `loss` → demo 1, `x` → all 6, `outcome[]=x` 400, `map=de_mirage&outcome=win` empty. PHPUnit 387 green.
  Not checked: 360/768/1440 px, keyboard, an account with no ready demos in the browser (covered by `DuelStats` tests).
  Changed 2026-12-15 (review): duels per match divides by the ready demos with the tracked player in them (`DemoRepository::countTrackedForUser()`, `DuelStats::$trackedDemos`), so nightowl's card reads 17/2 = 8.5;
  the outcome tests on the in-memory fake were removed (they tested the fake's copy of the rule; the fake now throws for an outcome), the SQL rule stays checked on the seed.
- [x] Stats cards from `DemoService` (T15); `?outcome=` becomes real through `demo_players.score_own/score_enemy` of the tracked player; demos without a tracked player or score are neither win nor loss (as today).
  The lost-duels column in the table comes from a count query, not a per-row query.
- **Done when:** the cards equal the SQL; the filter still falls back to `all` on bad values.

### T20. `/hotspots` with real data
- [x] Done 2026-12-14: decided with the owner: issue options are `all` plus all six `DiagnosisCode` values (`issue.<code>`; the mock keys `issue.moving`, `issue.crosshair`, `issue.position` deleted), side `both|ct|t`, period 7/30/90/all (default all),
  map options are `DemoService::mapNamesFor()`; the filter turns back into query values through the new `HotspotFilter::queryValues()` (one home for `all`/`both`/`ct`/`t`). Spot label `hotspots.spot` ("Zone (cx, cy)", ", lower level" for level 1) in the table and in the radar's fallback list
  (every spot, with `data-x`/`data-y` fractions and `data-level`); a spot without a diagnosis says `hotspots.issue_none`; "Train" is a disabled button; the meters get a note that they ignore the issue filter. Empty states: no map → `hotspots.empty.no_demos` with a link to `/demos`, no duels → `hotspots.empty.no_duels`.
  Checks: nightowl de_mirage 10 deaths in 4 spots (4/3/2/1), CT 5 and T 5, `crosshair_off` 3, 30 days empty, 90 days 10, de_inferno 7; CT meters 40/20/20 %; admin de_nuke (2, −3) twice, once "lower level"; all equal a hand-written `GROUP BY` on `v_death_hotspots`.
  nightowl `?map=de_nuke` and admin `?map=de_mirage` fall back to their own first map; `?map[]=x` and `?issue[]=x` 400; `map=xx&days=14&issue=zzz&side=CT` falls back to the defaults; guest 303. PHPUnit 390 green before the default-map change.
  Default map changed (owner, 2026-12-14): the first map by name among maps with at least one tracked death (`HotspotRepository::firstMapWithDeaths()`, one `LIMIT 1` query on `v_death_hotspots`, `user_id` in SQL), else the first owned map; the dropdown still lists every owned map.
  An unknown `?map=` falls back to that default. Checked: nightowl opens on de_inferno (not de_dust2, where she is not tracked), admin on de_nuke, equal to `min(name)` per user in psql; PHPUnit 396 green.
  Not checked: 360/768/1440 px, keyboard, English texts in the browser, the no-demos state with a real account.
- [x] `HotspotController::index` uses `HotspotService`; issue options are `DiagnosisCode` values (the mock keys `crosshair`, `moving`, `position` are replaced, `issue.*` keys updated in both lang files; decide whether `slow_reaction` and `crossfire` get options).
  The map list is the user's maps (`DemoService::mapNamesFor`), not a constant.
- [x] Empty state for a filter with no duels. "Train" link per spot stays disabled until M5.
- **Done when:** each filter changes the numbers; the page shows only the logged-in user's data; the caption that names `v_death_hotspots` is true.

### T21. JSON API for the radar  (D6; skill `add-route`; new routes are **[ASK]**)
- [x] Done 2026-12-14: D10's level rule has one home, the SQL function `map_level(z, lower_level_max_z)` (migration 018), called by `v_death_hotspots` (replaced, same columns, groups unchanged) and by `PdoDuelRepository::findRadar()`;
  PHP never compares z. The duel payload reads `v_tracked_duels` (the tracked player's duel of the user's ready demo) with the round's other stored lost duels (every player, from `duels`: no teamkills, suicides, bomb or skipped deaths) in a second query gated by the same condition;
  "you" stands at first contact with `contact_yaw` (the killer is stored at first contact too), at the death with `yaw: null` when there was no contact, and `death` is sent separately (T22 opens on its level).
  `HotspotService::filterFor()` is the one filter reading for the page and the API. Shapes are in the README (API). curl: own duel 200 (duel 11: 1 other death = psql), foreign/missing/untracked duel 404, `abc` 404, guest 401 on both,
  `?map[]=x` 400, unknown filter values fall back, hotspot counts equal the page and a hand-written `GROUP BY` (inferno 4/2/1, mirage `crosshair_off` 3; admin's de_nuke (2, −3) split into levels 0 and 1). PHPUnit 402 green; migration also run on an empty database.
  Not checked: the payload in a browser (T22).
- [x] `src/controllers/Api/DuelController::show` → `GET /api/duels/{id}` and `Api/HotspotController::index` → `GET /api/hotspots?map=&days=&issue=&side=`, both `Access::User`,
  factory closures in `public/index.php` like `DemoStatusController`, answers through `JsonResponse` (`{"data": …}`; errors `{"error": {"code", "status"}}`).
- [x] They reuse `DuelService` (T15) and `HotspotService`/`HotspotFilter` (T16), so the HTML page and the API run **one** query. Payloads carry fractions 0–1 from `RadarProjection` (T14), never raw world units,
  plus the data the canvas draws: duel → you (x, y, yaw), killer (x, y), other deaths in the round; hotspots → spots (x, y, deaths, main issue), map image path and name.
  D10: every point carries its `level`, and the map part carries the lower image path (NULL = one level).
- [x] Status rules: guest 401; someone else's or missing duel 404; `/api/duels/abc` 404 (router, digits only); a non-string query parameter 400; an unknown filter value falls back to the default as on the page.
- [x] Tests (fakes): payload shape, ownership, filter fallback; `ApiPath` already routes `/api/*` errors to JSON.
- **Done when (curl with a session cookie):** own duel 200 with `{"data": …}`; foreign 404; guest 401; `?map[]=x` 400; the numbers equal the HTML page's.

### T22. Radar canvas  (D6)
- [x] Done 2026-12-14: `public/js/radar.js` + `partials/radar.html.php` + `radar.css` (linked globally like `demos.css`; the module is loaded on every page and does nothing without `[data-radar]`, like `demo-upload.js`).
  One source of truth on the demo page: the metrics moved from the selected-duel block into every list item, the radar heading is copied from the clicked item, so a click only refetches the canvas (`pushState`/`popstate`);
  `Duel::$deathLevel` (`map_level()` in `PdoDuelRepository`'s SELECT) puts "lower level" in the list. Hotspots: the table's spot name is a button (disabled until the payload loads) that rings the spot on hover, focus and click (pinned, `aria-pressed`);
  the "All spots" list also names the main issue. The figure is `hidden` until the script runs, so without JS only the lists and table show. Checked: PHPUnit 402 green, `php -l`, `node --check` on the JS,
  curl as nightowl and admin: `/demos/1`, `/demos/2`, `/demos/4`, `/hotspots` 200 without PHP warnings and with the markup, `/demos/3` 404, `/api/duels/<admin duel>` as nightowl 404 JSON, `/js/radar.js` and `/css/radar.css` 200.
  Not checked by the agent (no browser): the drawing itself, positions against the in-game overview, both themes, 360/768/1440 px, keyboard order.
- [x] Done 2026-12-15 (review fixes, `8f17bcb`, `7cd640d`, `f005ba6`): worker: weapon names cut to `VARCHAR(32)` (`WEAPON_NAME_MAX_LENGTH`), a missing killer row gives the item name; radar: the death cross drawn last (no longer hidden under "you"),
  `[data-radar]` on the whole demo-page section, selected duel highlighted (`.duel-item[aria-current]`), the status announces the shown duel (`demo.radar.shown`), a click on the same duel retries after an error, failed images not cached,
  redraw on a `devicePixelRatio` change, joined texts became keys (`demo.weapons`, `common.score`, `hotspots.spot_summary`); PHP: duels per match over demos with the tracked player, dead `findOwned()`/`findDuel()`/`DuelRadar::$duelId`/`Map::$lowerLevelMaxZ` removed,
  `RadarMap` moved to `App\Http`, outcome tests on the fake removed.
- [x] `public/js/radar.js` (ES module, loaded by the footer partial on the two pages; all network calls through `api.js`): fetches the payload from T21, loads the map image (`maps.radar_image_path` from T8a; a plain grid when it is NULL),
  draws on a `<canvas>`: you, the killer, the line of sight, the aim line from your yaw, other deaths (demo page) and circles with area ∝ deaths (Hotspots page).
  D10: one level at a time; a level switch (real buttons, so it works by keyboard) only when the map has a lower image; the demo page opens on the level of the victim's death.
  The list and the table name the level ("lower level") so they stay a full text alternative.
- [x] Rendering rules: scale the backing store by `devicePixelRatio`; redraw on resize (360/768/1440 px, no horizontal scrolling); read colours from the CSS custom properties with `getComputedStyle` and redraw when `data-theme` changes
  (new colour tokens in **both** theme blocks of `variables.css`); `public/css/radar.css` linked before `states.css`.
- [x] Accessibility: `<canvas role="img" aria-label="…">` with fallback content; the **duel list and the spots table stay server-rendered** and are the text alternative; selecting a duel is a normal link/button, so keyboard use never needs the canvas.
- [x] Behaviour: clicking a duel (or a spot row) refetches and redraws without a page load; loading and error states shown in a `role="status"` element as in `demo-status.js`; texts come from `$t` through `data-*` attributes and are inserted with `textContent`; 401/403 reads as "session expired".
  Without JS the page still works with the list and table.
- **Done when:** a known death lands on the right place compared with the in-game overview; dark and light theme both readable; a foreign or deleted duel shows the error state, not a blank canvas; keyboard order sane.

### T22a. (optional, after T18–T22) Link the Steam ID through Steam OpenID 2.0
- [ ] Proves the ID is the user's (the roadmap lists it as a later extra and keeps the password login, which carries the login criteria). No new dependency: the flow is two HTTP calls.
  1. `GET /account/steam/link` (`Access::User`) redirects to `https://steamcommunity.com/openid/login` with `openid.mode=checkid_setup`, `openid.ns`, `openid.identity` and `openid.claimed_id` set to
     `http://specs.openid.net/auth/2.0/identifier_select`, `openid.return_to` and `openid.realm` built from the app's own base URL (a new `APP_URL` variable in `.env.example`; **[ASK]**).
  2. Steam redirects to `GET /account/steam/callback` with `openid.*`. The service sends the same parameters back to Steam with `openid.mode=check_authentication` and accepts only the answer `is_valid:true`;
     it also checks that `openid.return_to` is our own callback and that `openid.claimed_id` matches `^https://steamcommunity\.com/openid/id/(\d{17})$`. Then it stores the ID (marked verified, e.g. `users.steam_id_verified BOOLEAN`, a migration **[ASK]**).
  3. The HTTP call sits behind an `OpenIdVerifier` interface (a fake in tests: valid answer, `is_valid:false`, wrong `return_to`, claimed id on another host, missing parameters). Use the `state`-like protection of the existing session (store a one-time nonce, compare it in the callback).
- **Done when:** the unit tests above are green and a real round trip on `localhost` links the account; a manual edit of a verified ID clears the verified flag.

---

## Phase 6: quality gate (this is what gets graded)

### T23. Tune the thresholds against reality
- [ ] Replay 5–10 duels in the game, write the real numbers and the diagnosis you would give, compare with the app, adjust with a **new migration** `UPDATE diagnosis_types …`
  (commit message: `fix(diagnosis): lower crosshair threshold to 6 deg, tuned against 8 hand-checked duels`) and a test at the new boundary. Keep the table in `cs2-duel-scenarios`.

### T24. Pattern check on 10 own demos (roadmap exit criterion)
- [ ] Upload 10 own demos. Query: share of tracked lost duels that fall into (map, cell, diagnosis) groups with 3 or more members. If below one third, change the pattern definition
  (bigger cells or no diagnosis) **before M5**. Record the numbers and the decision in `docs/` (e.g. `docs/pattern-check.md`).
- [ ] Decide (through plan mode, with the owner) how a spot's main issue breaks ties. Since T16, `PdoHotspotRepository::findSpots()` uses `mode() WITHIN GROUP (ORDER BY primary_code)`,
  so a tie goes to the alphabetically first code. On the seed this shows "crossfire 25%" on a 4-death spot where every death has a different cause, and `crosshair_off` beats `not_visible` on de_nuke (2, −3) level 0
  although `not_visible` has the higher severity. Options: keep it, let the higher `diagnosis_types.severity` win, or show "mixed" when no code has a majority. Count how often ties happen on the 10 demos first.

### T25. Security check  (skill: `security-check`, restore it now)
- [ ] Every read filters by `user_id` or ownership; another user's demo, duel and player ids give 404 (try by hand with the second demo account).
- [ ] All SQL prepared; filter and sort values from whitelists; SVG and `data-*` attributes are numbers cast in the template; every dynamic string through `$e()`.
- [ ] The new POSTs (`/account/steam`, `/demos/{id}/player`) have CSRF and an access level; the Steam input is validated server-side (`SteamId`) and printed only through `$e()`; add Security Bingo evidence rows.
- [ ] A user can never read another user's duels through someone else's Steam ID: ownership comes from `demos.user_id`, the Steam ID only picks the player inside the user's own demos. Try it with the two demo accounts set to the same ID.

### T26. Tests, docs, finish
- [ ] `php -l` on every changed PHP file, `phpunit` green, `pytest` green. Coverage includes: radar projection, hotspot filter, services with fakes, worker computations and diagnosis rules (valid and invalid each).
- [ ] No duplicated query or HTML fragment; no `var_dump`/`die`; methods ≤ 20 lines.
- [ ] Update `README.md` (routes, schema/ERD for the new tables, how to run both test suites, screenshots of the two real pages), `docs/architecture.md` (mark planned items done, remove answered questions),
  `docs/roadmap.md` (move M4 to Done, move the open items), and AGENTS.md "Current state" (same commit as the code, per its own rule).
- [ ] Re-check at 360/768/1440 px, dark and light theme, keyboard only. Last agent message: `git diff --stat`, what was verified, what to check by hand.

---

## Order and sizing

| Week | Tasks | Result |
|------|-------|--------|
| 5 | T0, T2–T8a incl. T5a–T5b | synced repo, spike done, decisions copied to `architecture.md`, schema + views + seed + radar images, Steam ID on the account |
| 6 | T9–T12, T13–T14 | the worker stores real duels with diagnoses; models and radar math tested |
| 7 | T15–T22, T23–T26 (T22a if time) | real data on both pages, JSON API, canvas radar, tuning, pattern check, security, docs |

If time runs short, cut in this order: T22a, the `crossfire` rule, named spot callouts, then the radar canvas (T22; T21's API can stay for later): keep the duel list and the Hotspots table, as the roadmap says.
Never cut T25 or the ownership checks.

## Open risks to watch

- Visibility is the game's periodic spotting flag (D3): a very short peek can be missed, so `not_visible` and first contact are approximate; say so in the UI.
- Full parsing is heavy (memory, time): the 3-demos-per-user queue limit and a single worker keep it bounded; a demo killed mid-parse stays `processing` until the M6 requeue job.
- Thresholds are guesses until T23; do not present diagnoses as facts before that. They are one global set, not adjusted to the player's skill (D9).
- The bundled radar images come from the game's files (T8a): fine for coursework, mention it in the README; a wrong calibration shows as points in the wrong place, so check every map once.
- The canvas is the one part that is not usable without JS or by screen reader alone: keep the list and the table complete, because they are the accessible version.
- Hotspots need many demos: the pattern check (T24) is the first honest test of the product idea.
