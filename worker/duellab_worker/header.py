from dataclasses import dataclass
from pathlib import Path
from typing import Any, Callable

from demoparser2 import DemoParser

from duellab_worker.errors import INVALID_HEADER, PARSE_ERROR, DemoRejected

MAGIC = b"PBDEMS2\x00"
PREFIX_LENGTH = len(MAGIC) + 4


@dataclass(frozen=True)
class DemoHeader:
    map_name: str


def verify_layout(prefix: bytes, size: int) -> None:
    if not prefix.startswith(MAGIC):
        raise DemoRejected(INVALID_HEADER, "the file does not start with PBDEMS2")
    if len(prefix) < PREFIX_LENGTH:
        raise DemoRejected(PARSE_ERROR, f"truncated inside the header: {size} bytes")
    offset = int.from_bytes(prefix[len(MAGIC):PREFIX_LENGTH], "little")
    if not 0 < offset < size:
        raise DemoRejected(PARSE_ERROR, f"truncated: {size} bytes, file info expected at {offset}")


def header_from_fields(fields: dict[str, Any]) -> DemoHeader:
    map_name = fields.get("map_name")
    if not isinstance(map_name, str) or not map_name.strip():
        raise DemoRejected(PARSE_ERROR, "the header has no map name")
    return DemoHeader(map_name=map_name.strip())


class HeaderReader:
    def __init__(self, parser_factory: Callable[[str], Any] = DemoParser) -> None:
        self._parser_factory = parser_factory

    def check_file(self, path: Path) -> None:
        try:
            size = path.stat().st_size
            with path.open("rb") as demo:
                prefix = demo.read(PREFIX_LENGTH)
        except OSError as error:
            raise DemoRejected(PARSE_ERROR, f"cannot read the file: {error.strerror}") from error
        verify_layout(prefix, size)

    def read(self, path: Path) -> DemoHeader:
        try:
            fields = self._parser_factory(str(path)).parse_header()
        except (KeyboardInterrupt, SystemExit):
            raise
        except BaseException as error:
            raise DemoRejected(PARSE_ERROR, f"parser failed: {type(error).__name__}") from error
        return header_from_fields(fields)
