#!/usr/bin/env python3
"""Notify IndexNow of sitemap URL changes after a production deploy.

Compares the current sitemap.xml with a previous version and POSTs only
new, changed (lastmod), or deleted public URLs. Never fails the deploy:
network/API errors print a warning and exit 0 unless --strict is set.

Usage (CI, after production verify):
  python3 .github/scripts/indexnow-ping.py

Local dry-run / mock (no real ping):
  python3 .github/scripts/indexnow-ping.py --dry-run
  python3 .github/scripts/indexnow-ping.py --mock-http
  python3 .github/scripts/indexnow-ping.py --previous /tmp/old-sitemap.xml --dry-run
"""

from __future__ import annotations

import argparse
import json
import os
import re
import subprocess
import sys
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import urlsplit

HOST = "jpwebcreation.nl"
ENDPOINT = "https://api.indexnow.org/indexnow"
SITEMAP_NS = {"s": "http://www.sitemaps.org/schemas/sitemap/0.9"}
ROOT = Path(__file__).resolve().parents[2]
KEY_RE = re.compile(r"^[0-9a-fA-F]{32}$")


class RobotsMeta(HTMLParser):
    def __init__(self) -> None:
        super().__init__()
        self.robots: list[str] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        if tag != "meta":
            return
        a = {k: (v or "") for k, v in attrs}
        name = a.get("name", "").lower()
        if name == "robots":
            self.robots.append(a.get("content", ""))


def discover_key(repo: Path) -> tuple[str, Path]:
    matches = sorted(
        p
        for p in repo.glob("*.txt")
        if KEY_RE.fullmatch(p.stem) and p.read_text(encoding="utf-8").strip() == p.stem
    )
    if len(matches) != 1:
        raise SystemExit(
            f"Expected exactly one IndexNow key file /<32-hex>.txt in webroot, found {len(matches)}."
        )
    key_path = matches[0]
    return key_path.stem, key_path


def parse_sitemap(text: str) -> dict[str, str | None]:
    """Return {loc: lastmod_or_None} for every <url> entry."""
    root = ET.fromstring(text)
    out: dict[str, str | None] = {}
    for url_el in root.findall("s:url", SITEMAP_NS):
        loc_el = url_el.find("s:loc", SITEMAP_NS)
        if loc_el is None or not (loc_el.text or "").strip():
            continue
        loc = loc_el.text.strip()
        lastmod_el = url_el.find("s:lastmod", SITEMAP_NS)
        lastmod = (lastmod_el.text or "").strip() if lastmod_el is not None else None
        out[loc] = lastmod or None
    return out


def load_previous_sitemap(repo: Path, previous_path: str | None) -> str | None:
    if previous_path:
        return Path(previous_path).read_text(encoding="utf-8")

    try:
        result = subprocess.run(
            ["git", "show", "HEAD^:sitemap.xml"],
            cwd=repo,
            check=False,
            capture_output=True,
            text=True,
        )
    except FileNotFoundError:
        print("Waarschuwing: git niet beschikbaar; IndexNow overgeslagen.", file=sys.stderr)
        return None

    if result.returncode != 0:
        msg = (result.stderr or result.stdout or "").strip() or "onbekende git-fout"
        print(f"Waarschuwing: vorige sitemap niet gevonden ({msg}); IndexNow overgeslagen.", file=sys.stderr)
        return None
    return result.stdout


def local_page_path(repo: Path, url: str) -> Path | None:
    u = urlsplit(url)
    if u.scheme != "https" or u.netloc != HOST:
        return None
    path = repo / u.path.lstrip("/")
    if u.path.endswith("/"):
        html = path / "index.html"
        php = path / "index.php"
        if html.exists():
            return html
        if php.exists():
            return php
        return html
    if path.exists():
        return path
    return path


def is_noindex(repo: Path, url: str) -> bool:
    page = local_page_path(repo, url)
    if page is None or not page.exists():
        # Deleted URLs have no local page; still eligible for IndexNow.
        return False
    try:
        html = page.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return False
    parser = RobotsMeta()
    parser.feed(html)
    return any("noindex" in value.lower() for value in parser.robots)


def diff_urls(
    previous: dict[str, str | None],
    current: dict[str, str | None],
) -> list[str]:
    changed: list[str] = []
    for loc, lastmod in current.items():
        if loc not in previous:
            changed.append(loc)
        elif previous[loc] != lastmod:
            changed.append(loc)
    for loc in previous:
        if loc not in current:
            changed.append(loc)
    return sorted(set(changed))


def filter_public(repo: Path, urls: list[str]) -> list[str]:
    kept: list[str] = []
    for url in urls:
        u = urlsplit(url)
        if u.scheme != "https" or u.netloc != HOST:
            print(f"IndexNow: sla niet-publieke host over: {url}")
            continue
        if is_noindex(repo, url):
            print(f"IndexNow: sla noindex-URL over: {url}")
            continue
        kept.append(url)
    return kept


def post_indexnow(
    *,
    key: str,
    key_location: str,
    url_list: list[str],
    dry_run: bool,
    mock_http: bool,
) -> int:
    payload = {
        "host": HOST,
        "key": key,
        "keyLocation": key_location,
        "urlList": url_list,
    }
    body = json.dumps(payload, ensure_ascii=False).encode("utf-8")

    if dry_run:
        print("IndexNow dry-run — geen HTTP-request:")
        print(json.dumps(payload, ensure_ascii=False, indent=2))
        return 0

    if mock_http:
        print("IndexNow mock-http — payload geaccepteerd zonder netwerk:")
        print(json.dumps(payload, ensure_ascii=False, indent=2))
        print("Mock response: HTTP 200")
        return 0

    request = urllib.request.Request(
        ENDPOINT,
        data=body,
        method="POST",
        headers={"Content-Type": "application/json; charset=utf-8"},
    )
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            status = response.getcode()
            print(f"IndexNow response: HTTP {status}")
            if status not in (200, 202):
                print(f"Waarschuwing: onverwachte IndexNow-status {status}.", file=sys.stderr)
                return 1
            return 0
    except urllib.error.HTTPError as exc:
        detail = exc.read().decode("utf-8", errors="replace")[:500]
        print(f"Waarschuwing: IndexNow HTTP {exc.code}: {detail}", file=sys.stderr)
        return 1
    except urllib.error.URLError as exc:
        print(f"Waarschuwing: IndexNow netwerkfout: {exc}", file=sys.stderr)
        return 1


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Ping IndexNow for sitemap URL changes.")
    parser.add_argument(
        "--current",
        default=str(ROOT / "sitemap.xml"),
        help="Path to the current sitemap.xml (default: repo root).",
    )
    parser.add_argument(
        "--previous",
        default=None,
        help="Path to previous sitemap.xml (default: git HEAD^:sitemap.xml).",
    )
    parser.add_argument(
        "--dry-run",
        action="store_true",
        help="Print the payload and skip the HTTP request.",
    )
    parser.add_argument(
        "--mock-http",
        action="store_true",
        help="Pretend the IndexNow endpoint returned 200 without sending.",
    )
    parser.add_argument(
        "--strict",
        action="store_true",
        help="Exit non-zero on ping failure (default: warn and exit 0).",
    )
    args = parser.parse_args(argv)

    # Safety: never ping from a test/PR context even if someone calls the script.
    ref = os.environ.get("GITHUB_REF", "")
    event = os.environ.get("GITHUB_EVENT_NAME", "")
    if event == "pull_request" or (ref and ref != "refs/heads/main" and not args.dry_run and not args.mock_http):
        print("IndexNow overgeslagen: alleen productie op main (of --dry-run/--mock-http).")
        return 0

    try:
        key, key_path = discover_key(ROOT)
    except SystemExit as exc:
        print(f"Waarschuwing: {exc}", file=sys.stderr)
        return 1 if args.strict else 0

    key_location = f"https://{HOST}/{key_path.name}"
    current_text = Path(args.current).read_text(encoding="utf-8")
    current = parse_sitemap(current_text)

    previous_text = load_previous_sitemap(ROOT, args.previous)
    if previous_text is None:
        return 0
    previous = parse_sitemap(previous_text)

    candidates = diff_urls(previous, current)
    if not candidates:
        print("IndexNow: geen sitemap-wijzigingen; geen ping.")
        return 0

    url_list = filter_public(ROOT, candidates)
    if not url_list:
        print("IndexNow: na noindex-filter geen URL's over; geen ping.")
        return 0

    print(f"IndexNow: {len(url_list)} URL(s) te melden (key={key_path.name}).")
    status = post_indexnow(
        key=key,
        key_location=key_location,
        url_list=url_list,
        dry_run=args.dry_run,
        mock_http=args.mock_http,
    )
    if status != 0 and not args.strict:
        print("Waarschuwing: IndexNow-ping mislukt; deploy blijft groen.", file=sys.stderr)
        return 0
    return status


if __name__ == "__main__":
    sys.exit(main())
