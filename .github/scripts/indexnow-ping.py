#!/usr/bin/env python3
"""Notify IndexNow after a production deploy when public sitemap pages change.

Detects:
  - new or removed URLs in sitemap.xml
  - HTML/PHP content changes for URLs that stay in the sitemap
    (compares page files between a base git commit and the working tree)

Base commit (multi-commit pushes / deploy concurrency):
  Prefer INDEXNOW_BASE / --base / github.event.before (the tip before this
  push). That covers every commit in the push, unlike HEAD^.
  Limitation: with concurrency cancel-in-progress=false, a waiting deploy can
  be replaced by a newer push. The newer run then diffs against its own
  event.before, so URL changes that lived only in the skipped intermediate
  push may not be pinged until a later change. Workflow_dispatch without
  before falls back to HEAD^.

Never fails the deploy: network/API errors warn and exit 0 unless --strict.

Usage (CI, after production verify):
  INDEXNOW_BASE=${{ github.event.before }} python3 .github/scripts/indexnow-ping.py

Local dry-run / mock (no real ping):
  python3 .github/scripts/indexnow-ping.py --base <sha> --dry-run
  python3 .github/scripts/indexnow-ping.py --base <sha> --mock-http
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
EMPTY_BEFORE = "0" * 40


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


def git_ok(repo: Path, *args: str) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        ["git", *args],
        cwd=repo,
        check=False,
        capture_output=True,
        text=True,
    )


def git_show(repo: Path, rev: str, path: str) -> str | None:
    result = git_ok(repo, "show", f"{rev}:{path}")
    if result.returncode != 0:
        return None
    return result.stdout


def resolve_base(repo: Path, explicit: str | None) -> str | None:
    """Pick the git revision to diff against (before this deploy's commits)."""
    candidates: list[str] = []
    if explicit:
        candidates.append(explicit.strip())
    env_base = (os.environ.get("INDEXNOW_BASE") or "").strip()
    if env_base:
        candidates.append(env_base)
    # github.event.before is often exported only via INDEXNOW_BASE in the workflow;
    # keep a direct fallback for local experiments.
    event_before = (os.environ.get("GITHUB_EVENT_BEFORE") or "").strip()
    if event_before:
        candidates.append(event_before)

    for cand in candidates:
        if not cand or cand == EMPTY_BEFORE or set(cand) == {"0"}:
            continue
        probe = git_ok(repo, "rev-parse", "--verify", f"{cand}^{{commit}}")
        if probe.returncode == 0:
            return probe.stdout.strip()
        print(f"Waarschuwing: basis-commit {cand} niet in checkout; volgende fallback.", file=sys.stderr)

    fallback = git_ok(repo, "rev-parse", "--verify", "HEAD^")
    if fallback.returncode == 0:
        sha = fallback.stdout.strip()
        print(f"IndexNow: fallback basis HEAD^ ({sha[:12]}).")
        return sha

    print("Waarschuwing: geen basis-commit beschikbaar; IndexNow overgeslagen.", file=sys.stderr)
    return None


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


def page_relpath(repo: Path, url: str) -> str | None:
    page = local_page_path(repo, url)
    if page is None:
        return None
    try:
        return page.relative_to(repo).as_posix()
    except ValueError:
        return None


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


def content_changed(repo: Path, base: str, url: str) -> bool:
    """True when the public page file differs from the base commit."""
    rel = page_relpath(repo, url)
    if rel is None:
        return False
    previous = git_show(repo, base, rel)
    page = local_page_path(repo, url)
    if page is None or not page.exists():
        # Still listed in sitemap but file gone — treat as change.
        return previous is not None
    current = page.read_text(encoding="utf-8", errors="replace")
    if previous is None:
        # File is new on disk while URL was already in the old sitemap.
        return True
    return previous != current


def collect_changed_urls(
    repo: Path,
    base: str,
    previous: dict[str, str | None],
    current: dict[str, str | None],
) -> list[str]:
    changed: set[str] = set()

    for loc in current:
        if loc not in previous:
            changed.add(loc)
            print(f"IndexNow: nieuw in sitemap: {loc}")

    for loc in previous:
        if loc not in current:
            changed.add(loc)
            print(f"IndexNow: verwijderd uit sitemap: {loc}")

    for loc in current:
        if loc not in previous:
            continue
        if content_changed(repo, base, loc):
            changed.add(loc)
            print(f"IndexNow: inhoud gewijzigd: {loc}")

    return sorted(changed)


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
    parser = argparse.ArgumentParser(
        description="Ping IndexNow for changed public sitemap pages."
    )
    parser.add_argument(
        "--current",
        default=str(ROOT / "sitemap.xml"),
        help="Path to the current sitemap.xml (default: repo root).",
    )
    parser.add_argument(
        "--previous-sitemap",
        default=None,
        help="Optional path to a previous sitemap.xml (default: git show BASE:sitemap.xml).",
    )
    parser.add_argument(
        "--base",
        default=None,
        help="Git commit to diff page content against (default: INDEXNOW_BASE / event.before / HEAD^).",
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
    if event == "pull_request" or (
        ref and ref != "refs/heads/main" and not args.dry_run and not args.mock_http
    ):
        print("IndexNow overgeslagen: alleen productie op main (of --dry-run/--mock-http).")
        return 0

    try:
        key, key_path = discover_key(ROOT)
    except SystemExit as exc:
        print(f"Waarschuwing: {exc}", file=sys.stderr)
        return 1 if args.strict else 0

    key_location = f"https://{HOST}/{key_path.name}"

    base = resolve_base(ROOT, args.base)
    if base is None:
        return 0
    print(f"IndexNow: basis-commit {base}")

    current_text = Path(args.current).read_text(encoding="utf-8")
    current = parse_sitemap(current_text)

    if args.previous_sitemap:
        previous_text = Path(args.previous_sitemap).read_text(encoding="utf-8")
    else:
        previous_text = git_show(ROOT, base, "sitemap.xml")
        if previous_text is None:
            print(
                f"Waarschuwing: sitemap.xml ontbreekt op basis {base[:12]}; IndexNow overgeslagen.",
                file=sys.stderr,
            )
            return 0
    previous = parse_sitemap(previous_text)

    candidates = collect_changed_urls(ROOT, base, previous, current)
    if not candidates:
        print("IndexNow: geen sitemap- of pagina-inhoudswijzigingen; geen ping.")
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
