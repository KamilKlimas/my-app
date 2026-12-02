# DuelLab: roadmap

Status as of 2026-12-01 (week 5). Plan assumes about 8–10 hours a week. Week 1 starts on 2026-11-02.
<!-- TODO: add the submission deadline and demo date once known. -->

## Done

- Topic chosen: practice scenarios from lost CS2 duels.
- Repository from the course template (`public/index.php`, `src/Routing.php`, `src/controllers/`, Docker).
- AI instruction files and project docs.
- UI prototype (5 web + 5 mobile views), submitted.
- Pages with mock data: "My demos" with `?map=` and `?outcome=` filters, Hotspots, Training, Admin, and the error page
  with the shared layout. `/` only redirects (to `/demos` or `/login`).
- Light and dark theme: colour tokens per theme, saved preference, per-theme backdrop photos (lab 5).
- M1 foundations (weeks 1–2, closed 2026-11-13, on schedule):
  - Router: static route, `{id}` matching digits only, whitelisted query parameters; 404 for unknown paths and ids,
    400 for a query parameter that is not a string.
  - PostgreSQL with data in the `pg-data` volume; migrations `001_create_users`, `002_create_maps` and the seed
    `900_seed_demo_data` loaded on an empty volume (since M3 a runner applies `database/migrations/`).
  - PHPUnit 12 in the `php` container with router and query tests.
  - `bot_place` checked in the game: works without a height correction (`architecture.md` → Open technical questions).
- Open from M1: compare the radar calibration of de_ancient, de_anubis and de_dust2 with the game files (a new migration with `UPDATE`, now that the runner exists).

- M2 accounts (closed 2026-11-15, planned for week 3, so about a week ahead):
  - Registration, login and logout against the database: bcrypt through `password_hash()`/`password_verify()`, one generic
    failure message, equal timing for unknown e-mails, a taken e-mail on registration ends like a success (no account enumeration).
  - Session on every request: cookie `duellab_session` (`HttpOnly`, `SameSite=Lax`, `Secure` through `SESSION_SECURE`),
    id regenerated after login, destroyed on logout; the session holds only the user id, the CSRF token and the language.
  - Roles USER and ADMIN: every route declares an `Access` level, `AccessGuard` checks it before the controller
    (guest → 303 `/login`, USER on `/admin` → 403).
  - CSRF token checked centrally for every POST (403 on failure).
  - PL/EN from catalogues in `lang/` with ICU plurals, dates and numbers; the switch is saved in the session and for a logged-in user in `users.locale`.
  - Layers Controller → Service → Repository interface for users, wired by hand; PHPUnit: 157 tests.
- Open from M2 (the rest was done in M3): an e-mail to the owner of an address someone tried to register again, and a "show password" button (M6);
  the `/forgot-password` link and the planned `/password/forgot` need one address.

- M3 first deploy and upload (closed 2026-12-01 except the live deploy; planned for week 4, so about a week late):
  - Production configuration: PHP image targets `dev` and `prod` (no PHPUnit, `display_errors` off in prod), `.dockerignore`, `compose.production.yaml` with Caddy (HTTPS), nginx, PHP, the worker and PostgreSQL,
    `docs/deployment.md` for the server. Run locally with `DOMAIN=localhost`; not on a server yet.
  - Migration runner (`bin/migrate.php`, `schema_migrations`, a transaction and an advisory lock per run); the demo accounts are a dev-only seed (`APP_ENV=dev`).
  - Table `demos` (status, progress, error code, CHECKs, FK with `ON DELETE`), "My demos" and the demo page read it; the owner is a condition in the SQL.
  - Upload: `POST /demos` (form) and `POST /api/demos` (fetch), size and extension and `finfo` and `PBDEMS2` checks, random name, storage outside `public/`, 413 before the CSRF check, at most 3 active demos per user.
  - JSON API under `/api/`: 401 instead of a redirect, errors as JSON, CSRF in `X-CSRF-Token`, `GET /api/demos/{id}/status`.
  - Browser modules `api.js` (the only `fetch`), `demo-upload.js`, `demo-status.js`: upload without a reload and status polling with loading, success and error states.
  - Worker (Python, `demoparser2`): claims the oldest `pending` demo with `FOR UPDATE SKIP LOCKED`, reads the header (the map), sets `ready` or `failed` with `invalid_header`, `parse_error` or `unknown_map`.
  - Tests: PHPUnit 252, pytest 44.
- Open from M3: the live deploy (a server, a domain, a certificate, the checks in `deployment.md`: first deploy, then the update with uploads and the worker, and a large upload from another network);
  requeueing demos stuck in `processing` (cron, M6); `played_at` stays NULL (a CS2 header has no match date); a healthcheck on `php` before the worker starts;
  worker memory for full parsing (M4); a per-user disk quota; the real client IP behind the proxy before any rate limit; one shared helper for `parse_url` in `Routing` and `ApiPath`.

## Current milestone: M4, analysis (week 5 on)

Exit criteria: see M4 in the table below. It starts with the live deploy from M3, because hosting problems are cheapest to find early.
The first step is the deploy (a server, DNS, HTTPS, then the update with uploads and the worker), then the worker reads the whole demo (duels).

## Next milestones

| Milestone | Weeks | Exit criteria |
|-----------|-------|---------------|
| M4 analysis | 5–7 | the live deploy from M3, lost duels, diagnoses showing the measured value next to the threshold, Hotspots page with the database view, radar view; pattern check on 10 own demos |
| M5 training | 8 | training sets, "Train this spot" from a hotspot, `.cfg` export with the export date stored, tests for the generator |
| M6 admin and background | 9 | maps with radar upload, queue panel, CRON jobs (including requeueing stuck demos), e-mail; before/after rate for each trained pattern |
| M7 polish and docs | 10–11 | WCAG report, responsiveness, Security Bingo table, README with ERD, `.sql` export |
| Buffer | 12 | fixes, demo rehearsal |

M3 ran a week over its plan, so M4 takes a third week and every later milestone moves one week; the buffer shrinks from two weeks to one.
If time runs short, see the cut list below.

## Pending decisions

Hosting for the deployment (`criteria.md` item 36 points here):

- For now the app runs locally in Docker Compose. No paid VPS.
- Later the server moves to the owner's own Raspberry Pi (ARM, so the worker needs an arm64 image), bought when prices drop. Rough cost of a Pi 5 8 GB server: 900–1 400 zł (RAM prices rose four times in 2026).
- Item 36 needs a public address that works outside the owner's computer. Options until the Pi exists: a tunnel from the local machine (Cloudflare Tunnel or Tailscale Funnel), which works only while the machine is on.
- Open: ask the course instructor whether hosting on the owner's own hardware (laptop or Pi) satisfies item 36. Fallback if not: a small VPS (Hetzner, about €5–6 a month, or student credits).
- Open: check which language the worker is written in and whether it has arm64 images. (Answer: Python 3.13 with `demoparser2`; check that the runtime image builds for arm64.)

## If time runs short, cut in this order

1. Writing straight into the game folder (keep the plain download).
2. The weekly summary e-mail (password reset still covers the e-mail criterion).
3. The radar view (keep the duel list and the Hotspots table).

Never cut the core of the app's own framework or the deployment: they carry the most points.
Never cut "Train this spot" or the before/after rate either: they are what other tools don't do.

## What sets DuelLab apart

Other tools replay one death at a time (cs2demo.gg on a local server, Memorin in a browser simulation) or give
generic drills from aggregate stats (Leetify, Refrag). None of them checks whether training changed the next matches.

- **Pattern:** map + hotspot cell + diagnosis. "Train this spot" builds a set (max 5) from the trainable duels in one pattern.
- **Before/after rate:** deaths in the pattern per 100 rounds on that map, before and after the set was exported.
  Below 50 rounds after the export the page shows "not enough data yet"; otherwise it shows both rates and the raw counts,
  without claiming an improvement.
- **Pattern check (M4):** parse 10 own demos. If fewer than a third of the lost duels fall into patterns that repeat
  3 or more times, change the pattern definition (bigger cells, or no diagnosis) before M5.

## Optional, after M7 if time allows

Both only add a new way for demos to reach the existing queue; the worker and the analysis stay the same.

- **Link a Steam account and detect new matches.** Steam OpenID 2.0 adds a "Connect Steam" button to the password
  account (the password login stays, it carries the login criterion) and stores the SteamID64. With the user's Game
  Authentication Code and one match share code, a scheduled job calls `GetNextMatchSharingCode` and lists new Premier
  and Competitive matches. The user still downloads the demo in CS2 and uploads it.
- **Detect new FACEIT matches.** The FACEIT Data API (standard key) finds the player by SteamID64 and lists their matches
  with a link to the match room, where the user downloads the demo and uploads it.

Needs: `demos.source` and a unique `demos.external_match_id`, `STEAM_API_KEY` and `FACEIT_API_KEY` in `.env.example`.
(`users.steam_id` already exists from M4: the player picks themselves in a demo through it, typed in at registration or in the account settings; the OpenID link would only verify it.)

One more idea, not about the queue:

- **Thresholds that follow the player's skill level.** M4 uses one global set of diagnosis thresholds (`diagnosis_types.threshold`), tuned by hand.
  Per-tier or per-user thresholds need data from many players; the table can take an override table later without changing the worker or the views.

## Out of scope this semester

- Valorant: Riot's API needs a production key and player sign-in through Riot.
- Automatic demo download from Steam (needs a bot talking to Valve's game coordinator).
- Automatic demo download from FACEIT: the Downloads API needs an approved application (about 30 days) and has no
  public price; FACEIT moved demo downloads to a paid model in 2024.
- A native mobile app: the web app is responsive instead.
- Comparing players with each other: needs data from many users.
- Rank prediction and generic aim statistics: Leetify already covers them.
- Exporting scenarios as a server plugin profile (only for players running their own server).
- Ranking scenarios by round impact (win-probability change at each death) using the author's win-probability engine. Stretch goal after M7; computed in the worker, stored as one value per duel.
