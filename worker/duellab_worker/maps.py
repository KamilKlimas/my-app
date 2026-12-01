import psycopg


class MapCatalog:
    def __init__(self, connection: psycopg.Connection) -> None:
        self._connection = connection

    def find_id(self, name: str) -> int | None:
        row = self._connection.execute("SELECT id FROM maps WHERE name = %s", (name,)).fetchone()
        return None if row is None else row[0]
