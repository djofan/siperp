"""Read a cPanel SQL backup as data, never execute its SQL or PHP.

Output contains private donor data. Keep it outside public folders and Git.
"""
import argparse
import hashlib
import json
import re
import tarfile
from pathlib import Path

TABLES = {
    "muzakkis", "incomes", "balances", "fund_types", "programs", "zakat_types",
    "institution_types", "jobs", "countries", "provinces", "regencies",
    "districts", "phone_codes",
}


def rows(text):
    """Parse only MySQL literal VALUES: quoted strings, numbers, NULL."""
    pos = 0
    length = len(text)
    while pos < length:
        while pos < length and text[pos] in " \r\n\t,":
            pos += 1
        if pos >= length or text[pos] == ";":
            return
        if text[pos] != "(":
            raise ValueError("Expected literal row")
        pos += 1
        row = []
        while True:
            while pos < length and text[pos].isspace():
                pos += 1
            if text[pos] == "'":
                pos += 1
                value = []
                while pos < length:
                    char = text[pos]
                    pos += 1
                    if char == "\\":
                        if pos >= length:
                            raise ValueError("Incomplete escape")
                        char = text[pos]
                        pos += 1
                        value.append({"n": "\n", "r": "\r", "t": "\t", "0": "\0", "Z": "\x1a"}.get(char, char))
                    elif char == "'":
                        if pos < length and text[pos] == "'":
                            value.append("'")
                            pos += 1
                        else:
                            break
                    else:
                        value.append(char)
                else:
                    raise ValueError("Unclosed string")
                row.append("".join(value))
            else:
                end = pos
                while end < length and text[end] not in ",)":
                    end += 1
                value = text[pos:end].strip()
                if value.upper() == "NULL":
                    row.append(None)
                elif re.fullmatch(r"-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?", value):
                    row.append(value)
                else:
                    raise ValueError("Nonliteral SQL value")
                pos = end
            while pos < length and text[pos].isspace():
                pos += 1
            if pos >= length:
                raise ValueError("Incomplete row")
            char = text[pos]
            pos += 1
            if char == ")":
                break
            if char != ",":
                raise ValueError("Invalid row delimiter")
        yield row


def statements(sql):
    start = 0
    quoted = False
    escaped = False
    for pos, char in enumerate(sql):
        if quoted:
            if escaped:
                escaped = False
            elif char == "\\":
                escaped = True
            elif char == "'":
                quoted = False
        elif char == "'":
            quoted = True
        elif char == ";":
            yield sql[start:pos + 1]
            start = pos + 1
    if quoted:
        raise ValueError("Unclosed SQL string")


def parse_dump(sql):
    columns = {}
    for match in re.finditer(r"CREATE TABLE `([^`]+)`\s*\((.*?)\) ENGINE=", sql, re.S):
        columns[match[1]] = re.findall(r"^\s*`([^`]+)`\s", match[2], re.M)
    output = {table: [] for table in sorted(TABLES) if table in columns}
    for statement in statements(sql):
        match = re.search(r"(?:^|\n)INSERT INTO `([^`]+)`(?:\s*\(([^)]+)\))?\s+VALUES\s*", statement)
        if not match or match[1] not in output:
            continue
        names = re.findall(r"`([^`]+)`", match[2]) if match[2] else columns[match[1]]
        for values in rows(statement[match.end():]):
            if len(names) != len(values):
                raise ValueError("SQL column count differs")
            output[match[1]].append(dict(zip(names, values)))
    for required in ["muzakkis", "incomes", "fund_types", "zakat_types", "programs"]:
        if required not in output:
            raise ValueError("Missing required table: " + required)
    return output


def prepare(source, destination):
    if destination.exists():
        raise ValueError("Destination already exists; choose a new private filename")
    if source.name.endswith(".sql"):
        raw = source.read_bytes()
    else:
        with tarfile.open(source, "r:gz") as archive:
            candidates = [m for m in archive if m.isfile() and re.fullmatch(r"[^/]+/mysql/sipzakat_laz\.sql", m.name)]
            if len(candidates) != 1 or candidates[0].size > 100 * 1024 * 1024:
                raise ValueError("Expected one SIP Zakat database smaller than 100 MiB")
            raw = archive.extractfile(candidates[0]).read()
    tables = parse_dump(raw.decode("utf-8-sig"))
    payload = {"format": "siperp-sipzakat-v1", "sourceSha256": hashlib.sha256(raw).hexdigest(), "tables": tables}
    destination.parent.mkdir(parents=True, exist_ok=True)
    destination.write_text(json.dumps(payload, ensure_ascii=False), encoding="utf-8")
    destination.chmod(0o600)
    print(json.dumps({"status": "SIPZAKAT_IMPORT_PREPARED", "counts": {k: len(v) for k, v in tables.items()}, "outputSha256": hashlib.sha256(destination.read_bytes()).hexdigest()}))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path)
    parser.add_argument("destination", type=Path)
    args = parser.parse_args()
    try:
        prepare(args.source.resolve(), args.destination.resolve())
    except (ValueError, OSError, tarfile.TarError, UnicodeError) as error:
        raise SystemExit("SIPZAKAT_PREPARE_FAILED: " + type(error).__name__) from None
