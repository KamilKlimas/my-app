from collections.abc import Sequence
from typing import Any

import psycopg

from duellab_worker.demo_reader import ParsedDemo
from duellab_worker.diagnosis import Diagnosis
from duellab_worker.duels import LostDuel, SkippedDuel
from duellab_worker.match import DemoPlayer, MatchFacts

DUEL_COLUMNS = (
    "demo_id", "round_number", "victim_steam_id", "killer_steam_id", "victim_side",
    "first_contact_tick", "death_tick",
    "contact_x", "contact_y", "contact_z", "contact_pitch", "contact_yaw",
    "spawn_x", "spawn_y", "spawn_z", "spawn_pitch", "spawn_yaw",
    "killer_x", "killer_y", "killer_z", "death_x", "death_y", "death_z",
    "victim_weapon", "killer_weapon", "crosshair_offset_deg", "speed_at_shot",
    "time_to_damage_ms", "flashed", "enemies_involved",
)
INSERT_DUEL = (
    f"INSERT INTO duels ({', '.join(DUEL_COLUMNS)}) "
    f"VALUES ({', '.join(f'%({column})s' for column in DUEL_COLUMNS)}) RETURNING id"
)
UPSERT_PLAYER = (
    "INSERT INTO demo_players (demo_id, steam_id, name, team_number, score_own, score_enemy) "
    "VALUES (%s, %s, %s, %s, %s, %s) "
    "ON CONFLICT (demo_id, steam_id) DO UPDATE SET name = EXCLUDED.name, team_number = EXCLUDED.team_number, "
    "score_own = EXCLUDED.score_own, score_enemy = EXCLUDED.score_enemy"
)
INSERT_DIAGNOSIS = (
    "INSERT INTO duel_diagnoses (duel_id, diagnosis_type_id, measured_value) "
    "SELECT %s, id, %s FROM diagnosis_types WHERE code = %s"
)
INSERT_SKIPPED = (
    "INSERT INTO skipped_duels (demo_id, round_number, victim_steam_id, killer_steam_id, death_tick, reason, missing_tick) "
    "VALUES (%s, %s, %s, %s, %s, %s, %s)"
)


def skipped_row(demo_id: int, skipped: SkippedDuel) -> tuple[Any, ...]:
    return (
        demo_id, skipped.round_number, skipped.victim_steam_id, skipped.killer_steam_id,
        skipped.death_tick, skipped.reason, skipped.missing_tick,
    )


def player_row(demo_id: int, player: DemoPlayer) -> tuple[Any, ...]:
    return (demo_id, player.steam_id, player.name, player.team_number, player.score_own, player.score_enemy)


def duel_row(demo_id: int, duel: LostDuel) -> dict[str, Any]:
    contact = duel.contact
    row = {
        "demo_id": demo_id,
        "round_number": duel.round_number,
        "victim_steam_id": duel.victim_steam_id,
        "killer_steam_id": duel.killer_steam_id,
        "victim_side": duel.victim_side,
        "first_contact_tick": None if contact is None else contact.tick,
        "death_tick": duel.death_tick,
        "killer_x": duel.killer_position.x,
        "killer_y": duel.killer_position.y,
        "killer_z": duel.killer_position.z,
        "death_x": duel.death_position.x,
        "death_y": duel.death_position.y,
        "death_z": duel.death_position.z,
        "victim_weapon": duel.victim_weapon,
        "killer_weapon": duel.killer_weapon,
        "crosshair_offset_deg": None if contact is None else contact.crosshair_offset_deg,
        "speed_at_shot": duel.speed_at_shot,
        "time_to_damage_ms": duel.time_to_damage_ms,
        "flashed": duel.flashed,
        "enemies_involved": duel.enemies_involved,
    }
    for prefix, view in (("contact", None if contact is None else contact.victim),
                         ("spawn", None if contact is None else contact.spawn)):
        row[f"{prefix}_x"] = None if view is None else view.position.x
        row[f"{prefix}_y"] = None if view is None else view.position.y
        row[f"{prefix}_z"] = None if view is None else view.position.z
        row[f"{prefix}_pitch"] = None if view is None else view.pitch
        row[f"{prefix}_yaw"] = None if view is None else view.yaw
    return row


class DuelStore:
    def __init__(self, connection: psycopg.Connection) -> None:
        self._connection = connection

    def save(
        self, demo_id: int, map_id: int, parsed: ParsedDemo, diagnoses: Sequence[tuple[Diagnosis, ...]]
    ) -> bool:
        with self._connection.transaction():
            self._connection.execute("DELETE FROM duels WHERE demo_id = %s", (demo_id,))
            self._connection.execute("DELETE FROM skipped_duels WHERE demo_id = %s", (demo_id,))
            self._replace_players(demo_id, parsed.facts.players)
            for duel, found in zip(parsed.duels, diagnoses, strict=True):
                self._insert_duel(demo_id, duel, found)
            with self._connection.cursor() as cursor:
                cursor.executemany(INSERT_SKIPPED, [skipped_row(demo_id, skipped) for skipped in parsed.skipped])
            if self._mark_ready(demo_id, map_id, parsed.facts):
                return True
            raise psycopg.Rollback()
        return False

    def _replace_players(self, demo_id: int, players: Sequence[DemoPlayer]) -> None:
        with self._connection.cursor() as cursor:
            cursor.executemany(UPSERT_PLAYER, [player_row(demo_id, player) for player in players])
        self._connection.execute(
            "DELETE FROM demo_players WHERE demo_id = %s AND NOT steam_id = ANY(%s)",
            (demo_id, [player.steam_id for player in players]),
        )

    def _insert_duel(self, demo_id: int, duel: LostDuel, found: tuple[Diagnosis, ...]) -> None:
        duel_id = self._connection.execute(INSERT_DUEL, duel_row(demo_id, duel)).fetchone()[0]
        for diagnosis in found:
            cursor = self._connection.execute(INSERT_DIAGNOSIS, (duel_id, diagnosis.measured_value, diagnosis.code))
            if cursor.rowcount != 1:
                raise LookupError(f"diagnosis_types has no code {diagnosis.code!r}")

    def _mark_ready(self, demo_id: int, map_id: int, facts: MatchFacts) -> bool:
        cursor = self._connection.execute(
            "UPDATE demos SET status = 'ready', progress = 100, map_id = %s, processed_at = now(), "
            "rounds_played = %s, duration_seconds = %s WHERE id = %s AND status = 'processing'",
            (map_id, facts.rounds_played, facts.duration_seconds, demo_id),
        )
        return cursor.rowcount == 1
