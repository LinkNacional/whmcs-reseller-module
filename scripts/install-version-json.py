#!/usr/bin/env python3
"""Atomically publish a newer module manifest under a per-file lock."""
import fcntl
import json
import os
import re
import sys
from pathlib import Path


def load_manifest(path: Path):
    raw = path.read_bytes()
    data = json.loads(raw)
    version = data.get('version') if isinstance(data, dict) else None
    changes = data.get('changes') if isinstance(data, dict) else None
    if not isinstance(version, str) or not re.fullmatch(r'[0-9]+(?:\.[0-9]+)+', version):
        raise ValueError(f'Invalid version in {path}')
    if not isinstance(changes, list) or not changes or not all(isinstance(item, str) and item.strip() for item in changes):
        raise ValueError(f'Invalid changes in {path}')
    return raw, data, tuple(int(part) for part in version.split('.'))


def install(incoming: Path, target: Path):
    if incoming.parent != target.parent:
        raise ValueError('Incoming manifest and target must share a directory for atomic replace')
    with open(str(target) + '.lock', 'a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        raw, candidate, version = load_manifest(incoming)
        if target.exists():
            _, current, current_version = load_manifest(target)
            if version < current_version:
                print(f"Skipped older release {candidate['version']}; current is {current['version']}")
                incoming.unlink()
                return
            if version == current_version:
                if candidate != current:
                    raise ValueError('Existing version has different changes; refusing overwrite')
                print(f"Already published {candidate['version']}")
                incoming.unlink()
                return
        os.replace(incoming, target)
        if target.read_bytes() != raw:
            raise RuntimeError('Manifest read-back mismatch')
        print(f"Published and verified {candidate['version']} at {target}")


if __name__ == '__main__':
    try:
        if len(sys.argv) != 3:
            raise ValueError('Usage: install-version-json.py <incoming> <target>')
        install(Path(sys.argv[1]), Path(sys.argv[2]))
    except (OSError, ValueError, RuntimeError, json.JSONDecodeError) as exc:
        print(f'Version publication error: {exc}', file=sys.stderr)
        sys.exit(1)
