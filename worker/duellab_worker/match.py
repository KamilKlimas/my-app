import math
import numbers
from collections.abc import Iterable, Mapping
from dataclasses import dataclass
from typing import Any

from duellab_worker.errors import PARSE_ERROR, DemoRejected
from duellab_worker.geometry import ticks_to_ms

STEAM_ID_MIN = 76561197960265729
STEAM_ID_MAX = 76561202255233023
TEAM_T = 2
TEAM_CT = 3
COACH_PREFIX = "Coach|"

Row = Mapping[str, Any]


@dataclass(frozen=True)
class DemoPlayer:
    steam_id: int
    name: str
    team_number: int
    score_own: int
    score_enemy: int


@dataclass(frozen=True)
class MatchFacts:
    players: tuple[DemoPlayer, ...]
    rounds_played: int
    duration_seconds: int
    start_tick: int


def match_start_tick(announcements: Iterable[Row]) -> int:
    return max((int(row["tick"]) for row in announcements), default=0)


def match_facts(player_info: Iterable[Row], round_ends: Iterable[Row], start_tick: int) -> MatchFacts:
    rounds = sorted((row for row in round_ends if int(row["tick"]) >= start_tick), key=lambda row: int(row["tick"]))
    if not rounds:
        raise DemoRejected(PARSE_ERROR, "no round ended after the match start")
    last = rounds[-1]
    ct_score, t_score = _score(last, "ct_team_rounds_total"), _score(last, "t_team_rounds_total")
    players = tuple(_player(steam_id, row, ct_score, t_score) for steam_id, row in _real_players(player_info).items())
    if not players:
        raise DemoRejected(PARSE_ERROR, "the demo has no players with a Steam ID")
    return MatchFacts(
        players=players,
        rounds_played=len(rounds),
        duration_seconds=ticks_to_ms(int(last["tick"]) - start_tick) // 1000,
        start_tick=start_tick,
    )


def steam_id_of(value: Any) -> int | None:
    try:
        steam_id = int(value)
    except (TypeError, ValueError):
        return None
    return steam_id if STEAM_ID_MIN <= steam_id <= STEAM_ID_MAX else None


def _real_players(player_info: Iterable[Row]) -> dict[int, Row]:
    by_id = {}
    for row in player_info:
        steam_id = steam_id_of(row.get("steamid"))
        name = str(row.get("name") or "")
        if steam_id is None or name.startswith(COACH_PREFIX) or row.get("team_number") not in (TEAM_T, TEAM_CT):
            continue
        by_id[steam_id] = row
    return by_id


def _player(steam_id: int, row: Row, ct_score: int, t_score: int) -> DemoPlayer:
    team = int(row["team_number"])
    own, enemy = (ct_score, t_score) if team == TEAM_CT else (t_score, ct_score)
    return DemoPlayer(
        steam_id=steam_id,
        name=str(row["name"])[:64],
        team_number=team,
        score_own=own,
        score_enemy=enemy,
    )


def _score(row: Row, column: str) -> int:
    value = row.get(column)
    if not isinstance(value, numbers.Real) or math.isnan(value) or value < 0:
        raise DemoRejected(PARSE_ERROR, f"the last round_end has no {column}")
    return int(float(value))
