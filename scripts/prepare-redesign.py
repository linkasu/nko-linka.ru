#!/usr/bin/env python3
"""Print the 14-page editorial bundle; never read donation sources.

Usage: python3 scripts/prepare-redesign.py content/pages > /private/backup/pages.json
       python3 scripts/prepare-redesign.py --self-test
"""
import json
from pathlib import Path
import re
import subprocess
import sys

PATHS = (
    "about", "contacts", "programs", "programs/type", "programs/play",
    "programs/looks", "programs/show", "programs/paperboard", "programs/gridmath",
    "articles", "articles/eye-tracker-basics", "articles/eye-tracker-assessment",
    "publications", "requisites",
)


def convert(text):
    match = re.match(r"\A# ([^\n]+)\n(?:\n|$)", text)
    if not match:
        raise ValueError("Expected a single leading '# Title' and a blank line")
    title = match[1].strip()
    body = text[match.end():]
    if re.search(r"^# ", body, re.M):
        raise ValueError("An extra H1 would duplicate the WordPress title")
    html = subprocess.run(
        ["pandoc", "--from=markdown", "--to=html5", "--wrap=none"],
        input=body, text=True, capture_output=True, check=True,
    ).stdout
    if re.search(r"<(?:script|iframe|form|input|h1)\b|\[[A-Za-z_][\w-]*(?:\s|/|\])",
                 html, re.I):
        raise ValueError("Active HTML, H1 or shortcode in editorial content")
    if re.search(r'(?:href|src)=["\'][^"\']*\.md(?:[#"\'?])', html, re.I):
        raise ValueError("Replace Markdown links with public URLs")
    if not title or not html.strip():
        raise ValueError("Empty title or content")
    return {"title": title, "content": html}


def main():
    if sys.argv[1:] == ["--self-test"]:
        page = convert("# Заголовок\n\n[Сборы](/fundraising/)\n\n## Раздел\n")
        assert page["title"] == "Заголовок" and 'href="/fundraising/"' in page["content"]
        for bad in ("No title", "# Title\n\n# Duplicate\n", "# Title\n\n[donation_form]"):
            try:
                convert(bad)
            except ValueError:
                pass
            else:
                raise AssertionError(bad)
        assert len(PATHS) == len(set(PATHS)) == 14
        print("prepare-redesign self-test: OK")
        return
    if len(sys.argv) != 2:
        raise ValueError(__doc__)
    root = Path(sys.argv[1]).resolve(strict=True)
    pages = {}
    for path in PATHS:
        source = (root / (path + ".md")).resolve(strict=True)
        if not source.is_relative_to(root):
            raise ValueError("Source escapes content directory: " + path)
        pages[path] = convert(source.read_text(encoding="utf-8"))
    print(json.dumps({"version": 1, "pages": pages}, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, subprocess.CalledProcessError) as error:
        sys.exit(str(error))
