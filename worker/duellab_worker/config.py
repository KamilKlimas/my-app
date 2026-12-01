from collections.abc import Mapping
from dataclasses import dataclass
from pathlib import Path

from psycopg.conninfo import make_conninfo

DEFAULT_POLL_SECONDS = 3.0
REQUIRED = ("DB_HOST", "DB_PORT", "DB_NAME", "DB_USER", "DB_PASSWORD", "STORAGE_ROOT")


class ConfigError(Exception):
    pass


@dataclass(frozen=True)
class Config:
    db_host: str
    db_port: int
    db_name: str
    db_user: str
    db_password: str
    storage_root: Path
    poll_seconds: float

    @classmethod
    def from_environment(cls, env: Mapping[str, str]) -> "Config":
        missing = [key for key in REQUIRED if not env.get(key)]
        if missing:
            raise ConfigError("Missing environment variables: " + ", ".join(missing))
        try:
            port = int(env["DB_PORT"])
            poll_seconds = float(env.get("POLL_SECONDS") or DEFAULT_POLL_SECONDS)
        except ValueError as error:
            raise ConfigError("DB_PORT and POLL_SECONDS must be numbers") from error
        if poll_seconds <= 0:
            raise ConfigError("POLL_SECONDS must be positive")
        return cls(
            db_host=env["DB_HOST"],
            db_port=port,
            db_name=env["DB_NAME"],
            db_user=env["DB_USER"],
            db_password=env["DB_PASSWORD"],
            storage_root=Path(env["STORAGE_ROOT"]),
            poll_seconds=poll_seconds,
        )

    def conninfo(self) -> str:
        return make_conninfo(
            host=self.db_host,
            port=self.db_port,
            dbname=self.db_name,
            user=self.db_user,
            password=self.db_password,
            connect_timeout=5,
        )
