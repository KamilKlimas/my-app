import math
from collections import defaultdict
from collections.abc import Iterable, Mapping
from dataclasses import dataclass
from typing import Any

from duellab_worker.geometry import (
    Point,
    crosshair_offset_deg,
    horizontal_speed,
    normalise_yaw,
    seconds_to_ticks,
    ticks_to_ms,
)
from duellab_worker.match import TEAM_CT, TEAM_T, steam_id_of

CONTACT_WINDOW_SECONDS = 2.0
SPAWN_LEAD_SECONDS = 0.75
DAMAGE_WINDOW_SECONDS = 2.0
MAX_PLAUSIBLE_SPEED = 300.0
NOT_GUNFIRE = frozenset(
    {"", "world", "c4", "hegrenade", "flashbang", "smokegrenade", "molotov", "incgrenade", "decoy", "inferno"}
)
SIDES = {TEAM_T: "T", TEAM_CT: "CT"}
TICK_GAP = "tick_gap"
PLAYER_MISSING = "player_missing"
WEAPON_NAME_MAX_LENGTH = 32  # duels.victim_weapon and killer_weapon are VARCHAR(32)

Row = Mapping[str, Any]


class MissingTickData(Exception):
    def __init__(self, tick: int, reason: str) -> None:
        super().__init__(f"{reason} at tick {tick}")
        self.tick = tick
        self.reason = reason


@dataclass(frozen=True)
class View:
    position: Point
    pitch: float
    yaw: float


@dataclass(frozen=True)
class Contact:
    tick: int
    victim: View
    spawn: View
    crosshair_offset_deg: float


@dataclass(frozen=True)
class Hit:
    tick: int
    attacker_steam_id: int
    gunfire: bool
    attacker_visible: bool


@dataclass(frozen=True)
class LostDuel:
    round_number: int
    death_tick: int
    victim_steam_id: int
    killer_steam_id: int
    victim_side: str
    death_position: Point
    killer_position: Point
    victim_weapon: str
    killer_weapon: str
    contact: Contact | None
    speed_at_shot: float | None
    time_to_damage_ms: int | None
    flashed: bool
    hits: tuple[Hit, ...]

    @property
    def enemies_involved(self) -> int:
        return len({self.killer_steam_id} | {hit.attacker_steam_id for hit in self.hits})


@dataclass(frozen=True)
class SkippedDuel:
    round_number: int
    death_tick: int
    victim_steam_id: int
    killer_steam_id: int
    reason: str
    missing_tick: int


@dataclass(frozen=True)
class DuelScan:
    duels: tuple[LostDuel, ...]
    skipped: tuple[SkippedDuel, ...]


def lookback_ticks() -> int:
    return seconds_to_ticks(CONTACT_WINDOW_SECONDS + SPAWN_LEAD_SECONDS)


def is_gunfire(weapon: str) -> bool:
    name = weapon.removeprefix("weapon_")
    return name not in NOT_GUNFIRE and not name.startswith(("knife", "bayonet"))


class TickIndex:
    def __init__(self, rows: Iterable[Row]) -> None:
        self._rows = {(int(row["tick"]), int(row["steamid"])): row for row in rows}
        self._ticks = {tick for tick, _ in self._rows}

    def get(self, tick: int, steam_id: int) -> Row:
        row = self._rows.get((tick, steam_id))
        if row is None:
            raise MissingTickData(tick, PLAYER_MISSING if tick in self._ticks else TICK_GAP)
        return row

    def sees(self, tick: int, watcher: int, target: int) -> bool:
        spotted_by = self.get(tick, target).get("approximate_spotted_by")
        return watcher in {int(steam_id) for steam_id in (spotted_by if spotted_by is not None else ())}


def lost_duels(
    deaths: Iterable[Row],
    ticks: TickIndex,
    fires: Iterable[Row],
    hurts: Iterable[Row],
    players: frozenset[int],
    start_tick: int,
) -> DuelScan:
    fires_by_player = _group_by_player(fires, "user_steamid")
    hurts_by_victim = _group_by_player(hurts, "user_steamid")
    duels, skipped = [], []
    for death in sorted(deaths, key=lambda row: int(row["tick"])):
        if not _is_duel(death, players, start_tick):
            continue
        try:
            duels.append(_lost_duel(death, ticks, fires_by_player[int(death["user_steamid"])], hurts_by_victim))
        except MissingTickData as missing:
            skipped.append(_skipped(death, missing))
    return DuelScan(tuple(duels), tuple(skipped))


def _is_duel(death: Row, players: frozenset[int], start_tick: int) -> bool:
    victim, killer = steam_id_of(death.get("user_steamid")), steam_id_of(death.get("attacker_steamid"))
    return (
        int(death["tick"]) >= start_tick
        and victim in players
        and killer in players
        and victim != killer
        and death.get("user_team_num") != death.get("attacker_team_num")
    )


def _lost_duel(death: Row, ticks: TickIndex, fires: list[Row], hurts_by_victim: Mapping[int, list[Row]]) -> LostDuel:
    tick, victim, killer = int(death["tick"]), int(death["user_steamid"]), int(death["attacker_steamid"])
    contact_tick = _first_contact(ticks, tick, victim, killer)
    contact = None if contact_tick is None else _contact(ticks, contact_tick, victim, killer)
    killer_position = _point(death, "attacker_") if contact_tick is None else _point(ticks.get(contact_tick, killer))
    duel_start = tick - seconds_to_ticks(CONTACT_WINDOW_SECONDS) if contact_tick is None else contact_tick
    return LostDuel(
        round_number=int(death["total_rounds_played"]) + 1,
        death_tick=tick,
        victim_steam_id=victim,
        killer_steam_id=killer,
        victim_side=SIDES[int(death["user_team_num"])],
        death_position=_point(death, "user_"),
        killer_position=killer_position,
        victim_weapon=weapon_name(ticks.get(tick - 1, victim).get("active_weapon_name")),
        killer_weapon=_killer_weapon(death, ticks, tick, killer),
        contact=contact,
        speed_at_shot=_speed_at_shot(ticks, fires, victim, duel_start, tick),
        time_to_damage_ms=_time_to_damage(hurts_by_victim[killer], victim, contact_tick, tick),
        flashed=float(ticks.get(tick - 1, victim).get("flash_duration") or 0.0) > 0.0,
        hits=_hits(ticks, hurts_by_victim[victim], victim, tick),
    )


def weapon_name(value: object) -> str:
    return str(value or "")[:WEAPON_NAME_MAX_LENGTH]


def _killer_weapon(death: Row, ticks: TickIndex, death_tick: int, killer: int) -> str:
    item = str(death["weapon"])
    try:
        held = ticks.get(death_tick - 1, killer).get("active_weapon_name") if is_gunfire(item) else None
    except MissingTickData:
        held = None
    return weapon_name(held or item)


def _skipped(death: Row, missing: MissingTickData) -> SkippedDuel:
    return SkippedDuel(
        round_number=int(death["total_rounds_played"]) + 1,
        death_tick=int(death["tick"]),
        victim_steam_id=int(death["user_steamid"]),
        killer_steam_id=int(death["attacker_steamid"]),
        reason=missing.reason,
        missing_tick=missing.tick,
    )


def _first_contact(ticks: TickIndex, death_tick: int, victim: int, killer: int) -> int | None:
    for tick in range(death_tick - seconds_to_ticks(CONTACT_WINDOW_SECONDS), death_tick + 1):
        if ticks.sees(tick, victim, killer):
            return tick
    return None


def _contact(ticks: TickIndex, contact_tick: int, victim: int, killer: int) -> Contact:
    view = _view(ticks.get(contact_tick, victim))
    killer_feet = _point(ticks.get(contact_tick, killer))
    return Contact(
        tick=contact_tick,
        victim=view,
        spawn=_view(ticks.get(contact_tick - seconds_to_ticks(SPAWN_LEAD_SECONDS), victim)),
        crosshair_offset_deg=crosshair_offset_deg(view.position, view.pitch, view.yaw, killer_feet),
    )


def _speed_at_shot(ticks: TickIndex, fires: list[Row], victim: int, start: int, end: int) -> float | None:
    speeds = []
    for fire in fires:
        tick = int(fire["tick"])
        if start <= tick <= end and is_gunfire(str(fire["weapon"])):
            row = ticks.get(tick, victim)
            speed = horizontal_speed(float(row["velocity_X"]), float(row["velocity_Y"]))
            if math.isfinite(speed) and speed <= MAX_PLAUSIBLE_SPEED:
                speeds.append(speed)
    return max(speeds, default=None)


def _time_to_damage(hurts_on_killer: list[Row], victim: int, contact_tick: int | None, death_tick: int) -> int | None:
    if contact_tick is None:
        return None
    ticks = [
        int(hurt["tick"])
        for hurt in hurts_on_killer
        if steam_id_of(hurt.get("attacker_steamid")) == victim and contact_tick <= int(hurt["tick"]) <= death_tick
    ]
    return ticks_to_ms(min(ticks) - contact_tick) if ticks else None


def _hits(ticks: TickIndex, hurts: list[Row], victim: int, death_tick: int) -> tuple[Hit, ...]:
    start, victim_team = death_tick - seconds_to_ticks(DAMAGE_WINDOW_SECONDS), ticks.get(death_tick - 1, victim)["team_num"]
    hits = []
    for hurt in hurts:
        tick, attacker = int(hurt["tick"]), steam_id_of(hurt.get("attacker_steamid"))
        if attacker is None or attacker == victim or not start <= tick <= death_tick:
            continue
        if ticks.get(tick, attacker)["team_num"] == victim_team:
            continue
        hits.append(Hit(tick, attacker, is_gunfire(str(hurt["weapon"])), ticks.sees(tick, victim, attacker)))
    return tuple(hits)


def _group_by_player(rows: Iterable[Row], column: str) -> defaultdict[int, list[Row]]:
    grouped: defaultdict[int, list[Row]] = defaultdict(list)
    for row in rows:
        steam_id = steam_id_of(row.get(column))
        if steam_id is not None:
            grouped[steam_id].append(row)
    return grouped


def _point(row: Row, prefix: str = "") -> Point:
    return Point(float(row[prefix + "X"]), float(row[prefix + "Y"]), float(row[prefix + "Z"]))


def _view(row: Row) -> View:
    return View(_point(row), float(row["pitch"]), normalise_yaw(float(row["yaw"])))
