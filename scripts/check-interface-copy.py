#!/usr/bin/env python3
"""Find literal copy in public Blade text, visible attributes and direct JS writes."""

import re
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BRAND = {"Shrang", "Shrang ·", "shrang.com"}
SERVER_SECTIONS = re.compile(
    r"{{--.*?--}}|@php\b.*?@endphp|{{.*?}}|{!!.*?!!}|<!--.*?-->",
    re.DOTALL,
)
SCRIPTS_AND_STYLES = re.compile(r"<(script|style)\b[^>]*>.*?</\1\s*>", re.DOTALL | re.I)
DIRECTIVE = re.compile(r"(?<![\w@])@[A-Za-z][A-Za-z0-9_]*(?:[ \t]*\()?")
TAG = re.compile(r"""</?[A-Za-z][\w:-]*(?:"[^"]*"|'[^']*'|[^>"'])*>""")
TEXT = re.compile(r"(?m)(?:^|(?<=\x00))[ \t]*([^\n\x00@]*?[A-Za-z][^\n\x00@]*?)[ \t\r]*(?=$|\x00)")
VISIBLE_ATTRIBUTE = re.compile(
    r"""\b(?:aria-label|title|placeholder|alt|data-[\w-]+-(?:label|text|message|error|title|hint))=(["'])([^\x00]*?)\1"""
)
JS_COPY = re.compile(
    r"""(?:\.(?:textContent|innerText|placeholder)\s*=|\b(?:alert|confirm|setCustomValidity)\()"""
    r"""\s*(?P<quote>['"`])(?P<value>[A-Za-z][^\r\n]*?)(?P=quote)"""
)
PUBLIC_SCRIPTS = (
    "create-language-detector.js", "generation-progress.js", "google-password-reminder.js",
    "help-helper.js", "workspace.js", "shrang-ui.js", "song-covers.js",
)


def mask_match(match):
    return "\0" * len(match[0])


def argument_end(source, start):
    """Return the end of a Blade directive, respecting strings and nested calls."""
    depth = 1
    index = start
    delimiter = None
    while index < len(source) and depth:
        char = source[index]
        if delimiter:
            if char == "\\":
                index += 1
            elif char == delimiter:
                delimiter = None
        elif char in ("'", '"'):
            delimiter = char
        elif char == "(":
            depth += 1
        elif char == ")":
            depth -= 1
        index += 1
    return index if depth == 0 else start


def public_view(path):
    relative = path.relative_to(ROOT / "resources/views")
    return "admin" not in relative.parts and relative.name not in {
        "admin.blade.php", "owner-alert.blade.php", "support-owner.blade.php", "sitemap.blade.php",
    }


def is_copy(text):
    return len(text) > 1 and text not in BRAND and not any(char in text for char in "<>$")


def blade_copy(source):
    masked = SCRIPTS_AND_STYLES.sub(mask_match, SERVER_SECTIONS.sub(mask_match, source))
    parts = list(masked)
    for match in DIRECTIVE.finditer(masked):
        end = argument_end(masked, match.end()) if match[0].endswith("(") else match.end()
        parts[match.start():end] = ["\0"] * (end - match.start())

    masked = "".join(parts)
    position = 0
    for tag in TAG.finditer(masked):
        for match in TEXT.finditer(masked[position:tag.start()]):
            text = match[1].strip()
            if is_copy(text):
                yield position + match.start(1), text
        for attribute in VISIBLE_ATTRIBUTE.finditer(tag[0]):
            value = attribute[2]
            if is_copy(value) and re.search("[A-Za-z]", value) and not value.startswith(("#", "@", "http")):
                yield tag.start() + attribute.start(2), value
        position = tag.end()


def javascript_copy(source, offset=0):
    for match in JS_COPY.finditer(source):
        if is_copy(match["value"]):
            yield offset + match.start("value"), match["value"]


def report(path, source, findings):
    total = 0
    for start, value in findings:
        line = source.count("\n", 0, start) + 1
        print(f"{path.relative_to(ROOT)}:{line}: hard-coded copy: {value}")
        total += 1
    return total


def main():
    total = 0
    for path in sorted((ROOT / "resources/views").rglob("*.blade.php")):
        if public_view(path):
            source = path.read_text()
            total += report(path, source, blade_copy(source))
            for script in SCRIPTS_AND_STYLES.finditer(source):
                if script[1].lower() == "script":
                    code = SERVER_SECTIONS.sub(mask_match, script[0])
                    total += report(path, source, javascript_copy(code, script.start()))

    for filename in PUBLIC_SCRIPTS:
        path = ROOT / "public/js" / filename
        source = path.read_text()
        total += report(path, source, javascript_copy(source))
    return bool(total)


if __name__ == "__main__":
    raise SystemExit(main())
