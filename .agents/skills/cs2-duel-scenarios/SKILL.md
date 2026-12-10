---
name: cs2-duel-scenarios
description: CS2 domain knowledge for DuelLab - demo ticks and world coordinates, what counts as a lost and a trainable duel, diagnosis codes and thresholds, converting world positions to radar pixels, and generating deterministic practice .cfg files with setpos, setang and bot_place. Use when working on parser output, duel detection, diagnosis rules, hotspots, radar drawing or training-set export.
---

# CS2 duels and practice scenarios

This file is the specification. Today the worker (`worker/duellab_worker/`) reads only the demo header (the map); there are no duels, diagnoses,
`RadarProjection` or `CfgExporter` yet. The pages show mock data from `DemoController` (duels, metrics, verdict), `HotspotController` (spots, causes, filters)
and `TrainingController` (scenarios, `.cfg` preview). When you replace a mock with real code, follow this file, not the mock.

The M4 decisions D1–D9 are in `docs/todo-m4.md` → T4 until T4 copies them into `docs/architecture.md`; this file cites them by number.
If this file and a decision disagree, the decision wins: fix this file in the same change.

## Data from the parser

The worker uses `demoparser2` 0.41.4 (Python). Known facts (`docs/architecture.md` → Domain calculations):

- `player_death` with `player=["X","Y","Z","pitch","yaw"]` gives `attacker_*` and `user_*` in the units `setpos` uses; its `distance` is in metres.
- Kills from the warm-up are cut off after the last `round_announce_match_start`. Coaches (`Coach|...`) appear in the ticks and must be skipped.
- Visibility: `approximate_spotted_by` on the killer's tick row lists the enemies that see the killer (radar spotting, needs line of sight; D3 below).
- Everything else (per-tick props, flash duration, scores, rounds, duration, memory) is answered by the spike T3 in `architecture.md` → "Parser facts for M4".
  Do not rely on a field before it is listed there.

Units and time:

- Ticks run at 64 per second (1 tick ≈ 15.6 ms). One constant `TICKS_PER_SECOND = 64` and one tick↔ms helper in the worker; never an inline 64.
- Positions are world units. `z` is the player's feet (origin), not the eyes.

## Players and the tracked player (D2)

- The worker stores the demo's players (`demo_players`: SteamID64, name, team, score) and the lost duels of **every** player, not only the user's.
- The tracked player of a demo is `COALESCE(demos.tracked_steam_id, users.steam_id)`: a per-demo override if set, else the account's Steam ID.
  That expression lives only in the view `v_tracked_duels`; PHP code reads duels through it and never repeats the rule.
- A Steam ID only picks the player inside the user's own demos. Ownership always comes from `demos.user_id`.

## Lost duel

A death of a player where the killer is an enemy player. Teamkills, suicides and world deaths are not duels (the worker skips them; a CHECK `victim_steam_id <> killer_steam_id` backs it up).
For each one compute:

- first contact tick: the first tick shortly before the death where the killer was visible to the player. D3: the player's Steam ID is in the killer's `approximate_spotted_by`
  (no field-of-view cone). The flag is checked periodically, so a very short peek can be missed. `NULL` when never visible;
- crosshair offset at first contact, in degrees: the angle between the player's view direction and the vector from the player's eyes to the killer's head;
- the player's horizontal speed at each of their shots during the duel;
- time to damage: from first contact to the player's first damage on the killer, in ms, or `NULL` (never hit);
- flashed: flash duration > 0 at the moment of death;
- enemies involved: how many enemies damaged the player in the last 2 seconds;
- positions and views: at first contact, the spawn (first contact − 48 ticks), the killer at first contact, the death position.

The computations are pure functions from parser output to small frozen dataclasses, so pytest feeds hand-made data, not `.dem` files.

## Diagnosis codes (D1, D9)

Rules run in the worker (`worker/duellab_worker/diagnosis.py`), one small function per rule, and are stored with the duels in the same transaction that sets the demo `ready`.

| Code            | Meaning                                         | Placeholder threshold | Trainable |
|-----------------|-------------------------------------------------|-----------------------|-----------|
| `crosshair_off` | crosshair offset at first contact ≥ threshold   | 8°                    | yes |
| `moving_shot`   | fired above the speed threshold                 | 100 u/s               | yes |
| `slow_reaction` | time to damage ≥ threshold; never hit: contact → death time (a lower bound) ≥ threshold | 400 ms                | yes |
| `flashed`       | blind at the moment of death                    | —                     | no: a utility problem, explained in the UI |
| `not_visible`   | the killer was never visible before the death   | —                     | no: positioning, shown on the map only |
| `crossfire`     | ≥ threshold enemies the player could see hit them with gunfire within 1 s | 2 enemies | no: positioning (two angles at once), shown on the map |

A duel is **trainable** if the killer was visible before the death and the player was not flashed.
A `crossfire` diagnosis does not change that flag; the diagnosis itself is just never a training goal.

- `crossfire` counts an enemy only if the hit was gunfire (`player_hurt` weapon not a grenade or `inferno`) and the enemy was in the player's sight then (`approximate_spotted_by`, D3), so smoke spam is excluded.
  The 1 s window is a named constant in `diagnosis.py` (`CROSSFIRE_WINDOW_MS`), not a threshold. Before trusting it, check on one smoke kill that a smoke clears the spotted flag.
- Severity (primary diagnosis, highest wins): `not_visible` 6, `flashed` 5, `crossfire` 4, `crosshair_off` 3, `slow_reaction` 2, `moving_shot` 1.

- Thresholds live in the database (`diagnosis_types.threshold`, `unit`), read once by the worker, and the PHP pages read the same rows. No threshold literal in the rules.
- The values above are placeholders until T23. They are one global set, not adjusted to the player's skill: do not present diagnoses as facts before T23.
- Change a threshold only with a new migration (`UPDATE diagnosis_types ...`, the reason in a SQL comment), a pytest case at the new boundary and a commit message explaining why
  (e.g. `fix(diagnosis): lower crosshair threshold to 6 deg, tuned against 8 hand-checked duels`).
- Tests per rule: just below the threshold = no, at the threshold = yes; several diagnoses at once; a clean duel gives none.
- Before trusting a new or changed rule, compare its output with 5–10 duels checked by hand in the in-game replay, and write down any mismatches (T23).
- The UI shows each diagnosis with its measured value next to the threshold ("14° (limit 8°)"), through translation keys.

## Hotspots (D4, D5, D7)

- A hotspot is a grid cell of 256 × 256 world units on the death position: `HotspotGrid::CELL_SIZE` in PHP and the same literal, with a comment, in `v_death_hotspots`.
- `v_death_hotspots` sits on `v_tracked_duels`: one row per duel with cell, side, upload date, trainable and primary diagnosis (highest severity). Repositories group it with bound filters.
- The period filter uses `demos.uploaded_at` ("uploaded in the last N days"), because `played_at` is always NULL.

## Radar coordinates (D6)

Each map has `pos_x`, `pos_y` and `scale` from its overview file (`maps`). For a 1024 × 1024 radar image:

```
radar_x = (world_x - pos_x) / scale
radar_y = (pos_y - world_y) / scale
```

`RadarProjection` (PHP, T14) returns fractions 0–1 of the image (`radar_x / 1024`, `radar_y / 1024`), so the canvas and any image size need no other conversion.
Keep the formula in that one class, tested with known points. The canvas (`public/js/radar.js`) gets the fractions from the JSON API, never raw world units.

`maps.scale` only has to be positive in the database; the admin form (M6) accepts 0.1–20, as its mock error says.

## Scenario generation

For each selected trainable duel:

- player spawn: the player's position and view angles at first contact − 48 ticks (0.75 s), so the player relives the moment just before contact, with their own crosshair placement;
- bot: the killer's position at first contact.

Order the set: duels repeated in the same spot across demos first, then the most recent. Default maximum: 5 scenarios per set.

## The `.cfg` file (`CfgExporter`, M5)

```cfg
// DuelLab - de_mirage - 4 scenarios - press N for the next one
sv_cheats 1
bot_kick
bot_add_t
bot_stop 1
sv_infinite_ammo 1
mp_roundtime 60
alias dl_s1 "setpos <bot_x> <bot_y> <bot_z+50>; setang 89 0 0; bot_place; setpos <x> <y> <z>; setang <pitch> <yaw> 0; alias dl_next dl_s2"
alias dl_next dl_s1
bind "n" "dl_next"
```

Placing the bot: `bot_place` puts an existing, living bot where the player's crosshair ray hits the world. The exporter therefore teleports the player 50 units above the killer's
position looking straight down, places the bot, then teleports the player to their own spawn. CS2 has no `wait` command and the line works without one.

Rules:

- The output is deterministic: the same input gives a byte-identical file. Use a fixed, locale-independent number format (`sprintf('%.2f', ...)`), `\n` line endings and stable ordering. Test with exact expected strings.
- `sv_cheats` commands work only in offline or private games; the UI must say so.
- The file rebinds exactly one key (N); the UI must say so too. Generate nothing else that changes the player's settings.

## Open questions (update this section when they are answered)

- `bot_place`: checked in CS2 on de_mirage on 2026-11-12, works without a correction (details in `architecture.md` → Open technical questions). Still open: which way the placed bot faces.
- The Hotspots `issue` filter uses mock values `crosshair`, `moving`, `position`, `flashed`. T20 switches them to the diagnosis codes and decides whether `slow_reaction`
  and `crossfire` get filter options.
- The `.cfg` preview in `TrainingController` is a hand-written mock and doesn't follow the format above (alias `d1_s1`, `bot_add_t 1`, one decimal place, `setang` with two values,
  `bot_place` without the overhead teleport, no `bind`). Once `CfgExporter` exists (M5), the preview must be its real output.
