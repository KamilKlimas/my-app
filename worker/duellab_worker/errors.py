INVALID_HEADER = "invalid_header"
PARSE_ERROR = "parse_error"
UNKNOWN_MAP = "unknown_map"


class DemoRejected(Exception):
    def __init__(self, code: str, reason: str) -> None:
        super().__init__(reason)
        self.code = code
        self.reason = reason
