from collections.abc import Iterable
from dataclasses import dataclass
from decimal import Decimal

import psycopg

from duellab_worker.duels import LostDuel
from duellab_worker.geometry import ticks_to_ms

CROSSFIRE_WINDOW_MS = 1000

NOT_VISIBLE = "not_visible"
FLASHED = "flashed"
CROSSFIRE = "crossfire"
CROSSHAIR_OFF = "crosshair_off"
SLOW_REACTION = "slow_reaction"
MOVING_SHOT = "moving_shot"


@dataclass(frozen=True)
class Thresholds:
    crosshair_off_deg: float
    moving_shot_speed: float
    slow_reaction_ms: float
    crossfire_enemies: float

    @classmethod
    def from_rows(cls, rows: Iterable[tuple[str, Decimal]]) -> "Thresholds":
        values = {code: float(threshold) for code, threshold in rows}
        missing = {CROSSHAIR_OFF, MOVING_SHOT, SLOW_REACTION, CROSSFIRE} - values.keys()
        if missing:
            raise ValueError(f"diagnosis_types has no threshold for {', '.join(sorted(missing))}")
        return cls(values[CROSSHAIR_OFF], values[MOVING_SHOT], values[SLOW_REACTION], values[CROSSFIRE])


class ThresholdCatalog:
    def __init__(self, connection: psycopg.Connection) -> None:
        self._connection = connection

    def load(self) -> Thresholds:
        rows = self._connection.execute(
            "SELECT code, threshold FROM diagnosis_types WHERE threshold IS NOT NULL"
        ).fetchall()
        return Thresholds.from_rows(rows)


@dataclass(frozen=True)
class Diagnosis:
    code: str
    measured_value: float | None


def diagnose(duel: LostDuel, thresholds: Thresholds) -> tuple[Diagnosis, ...]:
    found = (
        _not_visible(duel),
        _flashed(duel),
        _crossfire(duel, thresholds),
        _crosshair_off(duel, thresholds),
        _slow_reaction(duel, thresholds),
        _moving_shot(duel, thresholds),
    )
    return tuple(diagnosis for diagnosis in found if diagnosis is not None)


def _not_visible(duel: LostDuel) -> Diagnosis | None:
    return Diagnosis(NOT_VISIBLE, None) if duel.contact is None else None


def _flashed(duel: LostDuel) -> Diagnosis | None:
    return Diagnosis(FLASHED, None) if duel.flashed else None


def _crossfire(duel: LostDuel, thresholds: Thresholds) -> Diagnosis | None:
    shooters = {
        hit.attacker_steam_id
        for hit in duel.hits
        if hit.gunfire and hit.attacker_visible and ticks_to_ms(duel.death_tick - hit.tick) <= CROSSFIRE_WINDOW_MS
    }
    return _at_least(CROSSFIRE, len(shooters), thresholds.crossfire_enemies)


def _crosshair_off(duel: LostDuel, thresholds: Thresholds) -> Diagnosis | None:
    if duel.contact is None:
        return None
    return _at_least(CROSSHAIR_OFF, duel.contact.crosshair_offset_deg, thresholds.crosshair_off_deg)


def _slow_reaction(duel: LostDuel, thresholds: Thresholds) -> Diagnosis | None:
    if duel.contact is None:
        return None
    reaction_ms = duel.time_to_damage_ms
    if reaction_ms is None:
        reaction_ms = ticks_to_ms(duel.death_tick - duel.contact.tick)
    return _at_least(SLOW_REACTION, reaction_ms, thresholds.slow_reaction_ms)


def _moving_shot(duel: LostDuel, thresholds: Thresholds) -> Diagnosis | None:
    if duel.speed_at_shot is None:
        return None
    return _at_least(MOVING_SHOT, duel.speed_at_shot, thresholds.moving_shot_speed)


def _at_least(code: str, measured: float, threshold: float) -> Diagnosis | None:
    return Diagnosis(code, measured) if measured >= threshold else None
