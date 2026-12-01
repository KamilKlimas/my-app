import pytest

from duellab_worker.errors import INVALID_HEADER, PARSE_ERROR, DemoRejected
from duellab_worker.header import MAGIC, DemoHeader, HeaderReader, header_from_fields, verify_layout


def prefix_with_offset(offset: int) -> bytes:
    return MAGIC + offset.to_bytes(4, "little")


def rejection_code(call) -> str:
    with pytest.raises(DemoRejected) as raised:
        call()
    return raised.value.code


def test_layout_accepts_an_offset_inside_the_file():
    verify_layout(prefix_with_offset(900), size=1000)


def test_layout_rejects_a_file_without_the_magic():
    assert rejection_code(lambda: verify_layout(b"MZ" + bytes(10), size=1000)) == INVALID_HEADER


def test_layout_rejects_an_empty_file_as_invalid_header():
    assert rejection_code(lambda: verify_layout(b"", size=0)) == INVALID_HEADER


def test_layout_rejects_an_offset_past_the_end_as_truncated():
    assert rejection_code(lambda: verify_layout(prefix_with_offset(5000), size=1000)) == PARSE_ERROR


def test_layout_rejects_a_zero_offset():
    assert rejection_code(lambda: verify_layout(prefix_with_offset(0), size=1000)) == PARSE_ERROR


def test_layout_rejects_a_prefix_shorter_than_the_header_before_reading_the_offset():
    assert rejection_code(lambda: verify_layout(MAGIC + b"\x01\x00", size=2000)) == PARSE_ERROR


def test_layout_rejects_a_file_cut_inside_the_prefix():
    assert rejection_code(lambda: verify_layout(MAGIC + b"\x01", size=9)) == PARSE_ERROR


def test_fields_give_the_map_name():
    assert header_from_fields({"map_name": "de_dust2"}) == DemoHeader(map_name="de_dust2")


def test_fields_trim_the_map_name():
    assert header_from_fields({"map_name": " de_dust2 "}).map_name == "de_dust2"


def test_fields_without_a_map_name_are_rejected():
    assert rejection_code(lambda: header_from_fields({})) == PARSE_ERROR


def test_fields_with_a_blank_map_name_are_rejected():
    assert rejection_code(lambda: header_from_fields({"map_name": "  "})) == PARSE_ERROR


class FakeParser:
    def __init__(self, path: str, fields=None, failure: BaseException | None = None) -> None:
        self.path = path
        self._fields = fields
        self._failure = failure

    def parse_header(self):
        if self._failure is not None:
            raise self._failure
        return self._fields


def test_reader_returns_the_header_from_the_parser(tmp_path):
    reader = HeaderReader(lambda path: FakeParser(path, fields={"map_name": "de_mirage"}))

    assert reader.read(tmp_path / "x.dem").map_name == "de_mirage"


def test_reader_turns_a_parser_exception_into_parse_error(tmp_path):
    reader = HeaderReader(lambda path: FakeParser(path, failure=ValueError("boom")))

    assert rejection_code(lambda: reader.read(tmp_path / "x.dem")) == PARSE_ERROR


def test_reader_turns_a_base_exception_panic_into_parse_error(tmp_path):
    class Panic(BaseException):
        pass

    reader = HeaderReader(lambda path: FakeParser(path, failure=Panic()))

    assert rejection_code(lambda: reader.read(tmp_path / "x.dem")) == PARSE_ERROR


def test_reader_lets_a_keyboard_interrupt_through(tmp_path):
    reader = HeaderReader(lambda path: FakeParser(path, failure=KeyboardInterrupt()))

    with pytest.raises(KeyboardInterrupt):
        reader.read(tmp_path / "x.dem")


def test_check_file_accepts_a_file_with_a_valid_prefix(tmp_path):
    demo = tmp_path / "ok.dem"
    demo.write_bytes(prefix_with_offset(20) + bytes(30))

    HeaderReader().check_file(demo)


def test_check_file_rejects_a_text_file(tmp_path):
    text = tmp_path / "notes.dem"
    text.write_bytes(b"hello world, definitely not a demo")

    assert rejection_code(lambda: HeaderReader().check_file(text)) == INVALID_HEADER


def test_check_file_rejects_a_missing_file(tmp_path):
    assert rejection_code(lambda: HeaderReader().check_file(tmp_path / "gone.dem")) == PARSE_ERROR


def test_check_file_rejects_a_file_cut_before_the_file_info_offset(tmp_path):
    full = prefix_with_offset(1000) + bytes(990)
    cut = tmp_path / "cut.dem"
    cut.write_bytes(full[:500])

    assert rejection_code(lambda: HeaderReader().check_file(cut)) == PARSE_ERROR


def test_check_file_rejects_a_file_cut_inside_the_prefix(tmp_path):
    cut = tmp_path / "tiny.dem"
    cut.write_bytes(MAGIC + b"")

    assert rejection_code(lambda: HeaderReader().check_file(cut)) == PARSE_ERROR


def test_reader_passes_the_path_as_a_string_to_the_parser_factory(tmp_path):
    seen = []

    def factory(path):
        seen.append(path)
        return FakeParser(path, fields={"map_name": "de_mirage"})

    HeaderReader(factory).read(tmp_path / "x.dem")

    assert seen == [str(tmp_path / "x.dem")]
