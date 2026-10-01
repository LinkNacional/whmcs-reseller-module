#!/usr/bin/env python3
"""Render the release changelog as a small machine-readable version manifest."""
import json
import re
import sys
from pathlib import Path


def build_manifest(tag: str, changelog: str) -> dict:
    if not re.fullmatch(r'v[0-9]+(?:\.[0-9]+)+', tag):
        raise ValueError('Expected a numeric release tag such as v6.9')
    lines = changelog.splitlines()
    headings = [line.strip() for line in lines if line.startswith('# ')]
    if headings != [f'# {tag}']:
        raise ValueError('Changelog must contain exactly one release heading matching the tag')
    changes = [line[2:].strip() for line in lines if line.startswith('- ')]
    if not changes or not all(changes):
        raise ValueError('Changelog must contain nonempty change bullets')
    return {'version': tag[1:], 'changes': changes}


def main() -> None:
    if len(sys.argv) != 3:
        raise ValueError('Usage: build-version-json.py <tag> <changelog-path>')
    manifest = build_manifest(sys.argv[1], Path(sys.argv[2]).read_text(encoding='utf-8'))
    print(json.dumps(manifest, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    try:
        main()
    except (ValueError, OSError) as exc:
        print(f'Version manifest error: {exc}', file=sys.stderr)
        sys.exit(1)
