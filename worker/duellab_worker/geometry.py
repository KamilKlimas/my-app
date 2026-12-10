import math
from dataclasses import dataclass

TICKS_PER_SECOND = 64


@dataclass(frozen=True)
class Point:
    x: float
    y: float
    z: float


def ticks_to_ms(ticks: int) -> int:
    return round(ticks * 1000 / TICKS_PER_SECOND)


def seconds_to_ticks(seconds: float) -> int:
    return round(seconds * TICKS_PER_SECOND)


def normalise_yaw(yaw: float) -> float:
    wrapped = math.fmod(yaw + 180.0, 360.0)
    if wrapped < 0:
        wrapped += 360.0
    return wrapped - 180.0


def view_direction(pitch: float, yaw: float) -> tuple[float, float, float]:
    p, y = math.radians(pitch), math.radians(yaw)
    return (math.cos(p) * math.cos(y), math.cos(p) * math.sin(y), -math.sin(p))


def crosshair_offset_deg(feet: Point, pitch: float, yaw: float, target_feet: Point) -> float:
    to_target = (target_feet.x - feet.x, target_feet.y - feet.y, target_feet.z - feet.z)
    length = math.sqrt(sum(c * c for c in to_target))
    if length == 0:
        return 0.0
    view = view_direction(pitch, yaw)
    cosine = sum(v * t for v, t in zip(view, to_target)) / length
    return math.degrees(math.acos(max(-1.0, min(1.0, cosine))))


def horizontal_speed(velocity_x: float, velocity_y: float) -> float:
    return math.hypot(velocity_x, velocity_y)
