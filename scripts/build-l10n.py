"""One-off helper: regenerate the POT template and compile the zh_CN MO file.

Usage: python build-l10n.py
Reads languages/post-translations-zh_CN.po, writes:
  - languages/post-translations.pot  (same msgids, empty msgstr)
  - languages/post-translations-zh_CN.mo (compiled binary catalog)
"""

import os
import struct
import re

HERE = os.path.dirname(os.path.abspath(__file__))
LANG_DIR = os.path.normpath(os.path.join(HERE, "..", "languages"))
PO_PATH = os.path.join(LANG_DIR, "post-translations-zh_CN.po")

ENTRY_RE = re.compile(
    r'(?:#\.[^\n]*\n)*'                     # extractor comments (skipped)
    r'(?:#: [^\n]*\n)*'                     # references (skipped)
    r'(?:msgid ""\n(?:(?:"[^\n]*"\n)+)\n?)' # header block handled separately
    r'|(?:msgid (?P<msgid>"(?:[^"\\]|\\.)*"\n(?:\s*"(?:[^"\\]|\\.)*"\n)*)\n?'
    r'msgstr (?P<msgstr>"(?:[^"\\]|\\.)*"\n(?:\s*"(?:[^"\\]|\\.)*"\n)*))',
    re.M,
)

STRING_RE = re.compile(r'"((?:[^"\\]|\\.)*)"')


def unquote(block: str) -> str:
    parts = STRING_RE.findall(block)
    return "".join(p.encode("utf-8").decode("unicode_escape").encode("latin-1").decode("utf-8") for p in parts)


def parse_po(text: str):
    header = None
    entries = []
    for m in ENTRY_RE.finditer(text):
        msgid = unquote(m.group("msgid") or "")
        msgstr = unquote(m.group("msgstr") or "")
        if msgid == "" and header is None:
            header = msgstr
            continue
        entries.append((msgid, msgstr))
    return header, entries


def write_pot(header: str, entries) -> None:
    out = [
        'msgid ""\nmsgstr ""\n'
        '"Project-Id-Version: Post Translations 1.6.0\\n"\n'
        '"MIME-Version: 1.0\\n"\n'
        '"Content-Type: text/plain; charset=UTF-8\\n"\n'
        '"Content-Transfer-Encoding: 8bit\\n"\n'
        '"Plural-Forms: nplurals=1; plural=0;\\n"\n'
        '"X-Generator: manual\\n"\n'
    ]
    for msgid, _ in entries:
        out.append(f'\nmsgid "{msgid}"\nmsgstr ""\n')
    with open(os.path.join(LANG_DIR, "post-translations.pot"), "w", encoding="utf-8") as fh:
        fh.write("".join(out))


def write_mo(header: str, entries) -> None:
    # MO format: magic, version, N, O, S, T, then tables of (len, offset) pairs.
    keys, vals = [], []
    # Header entry (msgid "") carries the charset declaration; gettext relies on it.
    keys.append(b"")
    vals.append(
        (
            "Project-Id-Version: Post Translations 1.6.0\n"
            "MIME-Version: 1.0\n"
            "Content-Type: text/plain; charset=UTF-8\n"
            "Content-Transfer-Encoding: 8bit\n"
            "Plural-Forms: nplurals=1; plural=0;\n"
        ).encode("utf-8")
    )
    for msgid, msgstr in entries:
        keys.append(msgid.encode("utf-8"))
        vals.append(msgstr.encode("utf-8"))

    n = len(keys)
    keystart = 7 * 4 + 16 * n
    valuestart = keystart + sum(len(k) + 1 for k in keys)

    koffsets, voffsets = [], []
    kdata, vdata = b"", b""
    offset = keystart
    for k in keys:
        koffsets.append((len(k), offset))
        kdata += k + b"\x00"
        offset += len(k) + 1
    offset = valuestart
    for v in vals:
        voffsets.append((len(v), offset))
        vdata += v + b"\x00"
        offset += len(v) + 1

    output = struct.pack("Iiiiiii", 0x950412DE, 0, n, 7 * 4, 7 * 4 + n * 8, 0, 0)
    for length, off in koffsets:
        output += struct.pack("ii", length, off)
    for length, off in voffsets:
        output += struct.pack("ii", length, off)
    output += kdata + vdata

    with open(os.path.join(LANG_DIR, "post-translations-zh_CN.mo"), "wb") as fh:
        fh.write(output)


def main() -> None:
    with open(PO_PATH, encoding="utf-8") as fh:
        text = fh.read()
    header, entries = parse_po(text)
    print(f"parsed {len(entries)} entries; header={'ok' if header else 'missing'}")
    write_pot(header, entries)
    write_mo(header, entries)
    print("wrote post-translations.pot and post-translations-zh_CN.mo")


if __name__ == "__main__":
    main()
