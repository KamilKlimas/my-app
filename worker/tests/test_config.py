from pathlib import Path

import pytest

from duellab_worker.config import Config, ConfigError

VALID = {
    "DB_HOST": "db",
    "DB_PORT": "5432",
    "DB_NAME": "duellab",
    "DB_USER": "app",
    "DB_PASSWORD": "secret value",
    "STORAGE_ROOT": "/storage",
}


def test_reads_every_value_from_the_environment():
    config = Config.from_environment(VALID)

    assert config.db_host == "db"
    assert config.db_port == 5432
    assert config.storage_root == Path("/storage")


def test_poll_interval_defaults_to_a_few_seconds():
    assert Config.from_environment(VALID).poll_seconds == 3.0


def test_poll_interval_can_be_overridden():
    assert Config.from_environment({**VALID, "POLL_SECONDS": "0.5"}).poll_seconds == 0.5


def test_missing_variable_is_named_in_the_error():
    env = {key: value for key, value in VALID.items() if key != "DB_PASSWORD"}

    with pytest.raises(ConfigError, match="DB_PASSWORD"):
        Config.from_environment(env)


def test_empty_variable_counts_as_missing():
    with pytest.raises(ConfigError, match="STORAGE_ROOT"):
        Config.from_environment({**VALID, "STORAGE_ROOT": ""})


def test_non_numeric_port_is_rejected():
    with pytest.raises(ConfigError):
        Config.from_environment({**VALID, "DB_PORT": "abc"})


def test_non_numeric_poll_interval_is_rejected():
    with pytest.raises(ConfigError):
        Config.from_environment({**VALID, "POLL_SECONDS": "abc"})


def test_non_positive_poll_interval_is_rejected():
    with pytest.raises(ConfigError):
        Config.from_environment({**VALID, "POLL_SECONDS": "0"})


def test_connection_string_quotes_a_password_with_spaces():
    conninfo = Config.from_environment(VALID).conninfo()

    assert "password='secret value'" in conninfo


def test_connection_string_sets_a_connect_timeout():
    assert "connect_timeout=5" in Config.from_environment(VALID).conninfo()
